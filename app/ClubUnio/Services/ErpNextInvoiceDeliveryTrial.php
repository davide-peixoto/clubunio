<?php

namespace App\ClubUnio\Services;

use App\ClubUnio\Integrations\Accounting\ErpNextSites;
use App\ClubUnio\Models\Account;
use App\ClubUnio\Models\Invoice;
use App\ClubUnio\Models\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Mail\Transport\ArrayTransport;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\Mime\Email;

final class ErpNextInvoiceDeliveryTrial
{
    public static function enabled(): bool
    {
        return ErpNextSites::enabled() && config('clubunio-erpnext.qrr_enabled')
            && rtrim((string) config('app.url'), '/') === 'https://dev.clubunio.ch';
    }

    public static function canDeliverState(object $transfer): bool
    {
        $creditConfirmed = is_string($transfer->credit_remote_id ?? null) && $transfer->credit_remote_id !== '';
        if (($transfer->credit_requested_on ?? null) !== null && ! $creditConfirmed) {
            return false;
        }

        return in_array($transfer->state, ['open', 'part_paid'], true)
            || ($transfer->state === 'part_credited' && $creditConfirmed && ($transfer->balance_remaining_cents ?? 0) > 0);
    }

    public function deliver(Account $actor, Tenant $tenant, int $id, int $revision, bool $reminder): void
    {
        abort_unless(self::enabled(), 404);
        $db = DB::connection('clubunio');

        $db->transaction(function () use ($actor, $tenant, $id, $revision, $reminder): void {
            [$transfer, $recipient, $hash] = $this->deliveryContext($actor, $tenant, $id, $revision);
            $attempts = $this->attempts($tenant, $id);
            $attempt = $this->nextAttempt($attempts, $transfer, $hash, $reminder);
            if ($attempt === null) {
                return;
            }
            $pdf = app(InvoicePdfService::class)->openErpNext($actor, $tenant, $id, download: true)->getContent();
            (new ArrayTransport)->send($this->message($tenant, $recipient, $transfer->remote_id, $pdf, $attempt));
            $attempts->insert([
                'tenant_id' => $tenant->id, 'invoice_id' => $id, 'attempt' => $attempt,
                'recipient_hash' => $hash, 'pdf_sha256' => hash('sha256', $pdf), 'accepted_at' => now(),
            ]);
        });
    }

    public function deliverSmtp(Account $actor, Tenant $tenant, int $id, int $revision, bool $reminder): void
    {
        $sink = app(ErpNextInvoiceSmtpSink::class);
        $sink->assertAvailable();
        $db = DB::connection('clubunio');
        // The reservation must be durable before the SMTP socket can open.
        abort_unless($db->transactionLevel() === 0, 409, trans('erpnext.errors.delivery_state'));
        $messageId = (string) Str::uuid();

        $claim = $db->transaction(function () use ($sink, $actor, $tenant, $id, $revision, $reminder, $messageId): ?array {
            [$transfer, $recipient, $hash] = $this->deliveryContext($actor, $tenant, $id, $revision);
            abort_unless($recipient['email'] === ErpNextInvoiceSmtpSink::RECIPIENT, 409, trans('erpnext.errors.smtp_recipient'));
            $attempts = $this->attempts($tenant, $id, smtp: true);
            $attempt = $this->nextAttempt($attempts, $transfer, $hash, $reminder);
            if ($attempt === null) {
                return null;
            }
            $pdf = app(InvoicePdfService::class)->openErpNext($actor, $tenant, $id, download: true)->getContent();
            $message = $this->message($tenant, $recipient, $transfer->remote_id, $pdf, $attempt);
            $message->getHeaders()->addIdHeader('Message-ID', $messageId.'@erpnext-smtp.example.invalid');
            abort_unless($sink->allows($message), 409, trans('erpnext.errors.smtp_recipient'));
            $attempts->insert([
                'tenant_id' => $tenant->id, 'invoice_id' => $id, 'attempt' => $attempt, 'message_id' => $messageId,
                'recipient_hash' => $hash, 'pdf_sha256' => hash('sha256', $pdf), 'state' => 'sending',
            ]);

            return ['message' => $message, 'recipient_hash' => $hash, 'remote_id' => $transfer->remote_id,
                'remaining_cents' => $transfer->balance_remaining_cents ?? null, 'due_on' => $transfer->balance_due_on ?? null];
        });
        if ($claim === null) {
            return;
        }

        $reservation = $this->attempts($tenant, $id, smtp: true)->where('message_id', $messageId)->where('state', 'sending');
        try {
            $db->transaction(function () use ($sink, $actor, $tenant, $id, $revision, $reservation, $claim): void {
                [$transfer, , $hash] = $this->deliveryContext($actor, $tenant, $id, $revision);
                abort_unless(hash_equals($claim['recipient_hash'], $hash) && $claim['remote_id'] === $transfer->remote_id,
                    409, trans('erpnext.errors.delivery_recipient'));
                abort_unless(($transfer->balance_remaining_cents ?? null) === $claim['remaining_cents']
                    && ($transfer->balance_due_on ?? null) === $claim['due_on']
                    && (clone $reservation)->lockForUpdate()->first(), 409, trans('erpnext.errors.delivery_state'));
                $sink->send($claim['message']);
                abort_unless($reservation->update(['state' => 'accepted', 'accepted_at' => now()]) === 1,
                    409, trans('erpnext.errors.smtp_uncertain'));
            });
        } catch (\Throwable) {
            // After reserving, even a lost final SMTP response must block retransmission.
            $reservation->update(['state' => 'uncertain']);
            Log::warning('clubunio.erpnext_smtp_delivery_uncertain', [
                'tenant_id' => $tenant->id, 'invoice_id' => $id, 'message_id' => $messageId,
            ]);
            abort(409, trans('erpnext.errors.smtp_uncertain'));
        }
    }

    private function deliveryContext(Account $actor, Tenant $tenant, int $id, int $revision): array
    {
        Tenant::whereKey($tenant->id)->lockForUpdate()->firstOrFail();
        $permissions = app(ModulePermissionService::class);
        $permissions->authorize($actor, $tenant, 'invoices', 'send');
        $permissions->authorize($actor, $tenant, 'invoices', 'download');
        AccountingProvider::require($tenant, AccountingProvider::ERPNEXT);
        $invoice = app(InvoiceAccessService::class)->visible($actor, $tenant)->lockForUpdate()->findOrFail($id);
        abort_unless((int) $invoice->revision === $revision, 409, trans('erpnext.errors.release'));
        $service = app(ErpNextInvoiceTransferService::class);
        $transfer = $service->refresh($actor, $tenant, $id);
        abort_unless(self::canDeliverState($transfer), 409, trans('erpnext.errors.delivery_state'));
        $service->assertDeliveryRecipient($tenant, $invoice);
        $recipient = $this->recipient($tenant, $invoice);
        $hash = hash_hmac('sha256', json_encode($recipient, JSON_THROW_ON_ERROR), config('app.key'));

        return [$transfer, $recipient, $hash];
    }

    private function attempts(Tenant $tenant, int $id, bool $smtp = false): Builder
    {
        $table = $smtp ? 'erpnext_invoice_smtp_attempts' : 'erpnext_invoice_delivery_trials';

        return DB::connection('clubunio')->table('clubora.'.$table)->where('tenant_id', $tenant->id)->where('invoice_id', $id);
    }

    private function nextAttempt(Builder $attempts, object $transfer, string $hash, bool $reminder): ?int
    {
        $last = (clone $attempts)->orderByDesc('attempt')->first();
        abort_unless(($last->state ?? 'accepted') === 'accepted', 409, trans('erpnext.errors.smtp_uncertain'));
        if (! $reminder) {
            abort_unless($last === null || hash_equals($last->recipient_hash, $hash), 409, trans('erpnext.errors.delivery_recipient'));

            return $last === null ? 0 : null;
        }
        $now = CarbonImmutable::now('Europe/Zurich');
        abort_unless($last && (int) $last->attempt < 3 && hash_equals($last->recipient_hash, $hash)
            && $transfer->balance_remaining_cents > 0
            && $transfer->balance_due_on && CarbonImmutable::parse($transfer->balance_due_on, 'Europe/Zurich')->lt($now->startOfDay()),
            409, trans('erpnext.errors.delivery_state'));

        return CarbonImmutable::parse($last->accepted_at)->setTimezone('Europe/Zurich')->addDays(7)->gt($now)
            ? null : (int) $last->attempt + 1;
    }

    private function recipient(Tenant $tenant, Invoice $invoice): array
    {
        $member = $invoice->member;
        abort_unless($member && (int) $member->tenant_id === (int) $tenant->id && !$member->archived_at,
            409, trans('erpnext.errors.delivery_recipient'));
        $service = app(MemberBillingRecipientService::class);
        if ($service->enabled($tenant)) {
            return $service->identity($member);
        }
        abort_unless(($member->billing_recipient_mode ?? 'self') === 'self'
            && !$member->billing_recipient_id && !$member->billing_representative_id
            && filter_var($member->email, FILTER_VALIDATE_EMAIL), 409, trans('erpnext.errors.delivery_recipient'));

        return ['email' => $member->email, 'name' => trim((string) ($member->company ?: $member->first_name.' '.$member->last_name))];
    }

    private function message(Tenant $tenant, array $recipient, string $number, string $pdf, int $attempt): Email
    {
        $locale = app(MessageLanguageService::class)->email($tenant, $recipient['email']);
        $label = $attempt === 0 ? 'invoice' : 'reminder';
        return (new Email)->from(ErpNextInvoiceSmtpSink::SENDER)->to($recipient['email'])
            ->subject(trans('erpnext.delivery.'.$label.'_subject', ['reference' => $number, 'number' => $attempt], $locale))
            ->text(trans('erpnext.delivery.'.$label.'_body', ['name' => $recipient['name'], 'reference' => $number], $locale))
            ->attach($pdf, $number.'.pdf', 'application/pdf');
    }
}
