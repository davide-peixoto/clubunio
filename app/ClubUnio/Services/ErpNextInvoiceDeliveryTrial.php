<?php

namespace App\ClubUnio\Services;

use App\ClubUnio\Integrations\Accounting\ErpNextSites;
use App\ClubUnio\Models\Account;
use App\ClubUnio\Models\Invoice;
use App\ClubUnio\Models\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Mail\Transport\ArrayTransport;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Mime\Email;

final class ErpNextInvoiceDeliveryTrial
{
    public static function enabled(): bool
    {
        return ErpNextSites::enabled() && config('clubunio-erpnext.qrr_enabled')
            && rtrim((string) config('app.url'), '/') === 'https://dev.clubunio.ch';
    }

    public function deliver(Account $actor, Tenant $tenant, int $id, int $revision, bool $reminder): void
    {
        abort_unless(self::enabled(), 404);
        $db = DB::connection('clubunio');

        $db->transaction(function () use ($db, $actor, $tenant, $id, $revision, $reminder): void {
            Tenant::whereKey($tenant->id)->lockForUpdate()->firstOrFail();
            $permissions = app(ModulePermissionService::class);
            $permissions->authorize($actor, $tenant, 'invoices', 'send');
            $permissions->authorize($actor, $tenant, 'invoices', 'download');
            AccountingProvider::require($tenant, AccountingProvider::ERPNEXT);
            $invoice = app(InvoiceAccessService::class)->visible($actor, $tenant)->lockForUpdate()->findOrFail($id);
            abort_unless((int) $invoice->revision === $revision, 409, trans('erpnext.errors.release'));
            $transfer = app(ErpNextInvoiceTransferService::class)->refresh($actor, $tenant, $id);
            abort_unless(in_array($transfer->state, ['open', 'part_paid'], true) && ($transfer->credit_requested_on ?? null) === null,
                409, trans('erpnext.errors.delivery_state'));

            app(ErpNextInvoiceTransferService::class)->assertDeliveryRecipient($tenant, $invoice);
            $recipient = $this->recipient($tenant, $invoice);
            $hash = hash_hmac('sha256', json_encode($recipient, JSON_THROW_ON_ERROR), config('app.key'));
            $attempts = $db->table('clubora.erpnext_invoice_delivery_trials')
                ->where('tenant_id', $tenant->id)->where('invoice_id', $id);
            $last = (clone $attempts)->orderByDesc('attempt')->first();
            if (!$reminder && $last) {
                abort_unless(hash_equals($last->recipient_hash, $hash), 409, trans('erpnext.errors.delivery_recipient'));

                return;
            }
            $now = CarbonImmutable::now('Europe/Zurich');
            if ($reminder) {
                abort_unless($last && (int) $last->attempt < 3 && hash_equals($last->recipient_hash, $hash)
                    && $transfer->balance_remaining_cents > 0
                    && $transfer->balance_due_on && CarbonImmutable::parse($transfer->balance_due_on, 'Europe/Zurich')->lt($now->startOfDay()),
                    409, trans('erpnext.errors.delivery_state'));
                if (CarbonImmutable::parse($last->accepted_at)->setTimezone('Europe/Zurich')->addDays(7)->gt($now)) {
                    return;
                }
            }
            $attempt = $reminder ? (int) $last->attempt + 1 : 0;
            $pdf = app(InvoicePdfService::class)->openErpNext($actor, $tenant, $id, download: true)->getContent();
            $this->capture($tenant, $recipient, $transfer->remote_id, $pdf, $attempt);
            $attempts->insert([
                'tenant_id' => $tenant->id, 'invoice_id' => $id, 'attempt' => $attempt,
                'recipient_hash' => $hash, 'pdf_sha256' => hash('sha256', $pdf), 'accepted_at' => now(),
            ]);
        });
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

    private function capture(Tenant $tenant, array $recipient, string $number, string $pdf, int $attempt): void
    {
        $locale = app(MessageLanguageService::class)->email($tenant, $recipient['email']);
        $label = $attempt === 0 ? 'invoice' : 'reminder';
        $message = (new Email)->from('clubunio-dev@example.invalid')->to($recipient['email'])
            ->subject(trans('erpnext.delivery.'.$label.'_subject', ['reference' => $number, 'number' => $attempt], $locale))
            ->text(trans('erpnext.delivery.'.$label.'_body', ['name' => $recipient['name'], 'reference' => $number], $locale))
            ->attach($pdf, $number.'.pdf', 'application/pdf');

        (new ArrayTransport)->send($message);
    }
}
