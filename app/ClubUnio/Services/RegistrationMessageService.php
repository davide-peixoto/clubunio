<?php

namespace App\ClubUnio\Services;

use App\ClubUnio\Models\Account;
use App\ClubUnio\Models\Registration;
use App\ClubUnio\Models\Tenant;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RegistrationMessageService
{
    public function record(Tenant $tenant, Registration $r, string $event): void
    {
        $payload = $this->prepare($tenant, $r, $event);
        $db = DB::connection('clubunio');
        $id = $db->table('clubora.registration_events')->insertGetId([
            'tenant_id' => $tenant->id, 'registration_id' => $r->id, 'revision' => $r->revision,
            'event_key' => $event, 'team_season_id' => $r->team_season_id, 'technical_lead_member_id' => $r->technical_lead_member_id,
            'delivery_state' => $payload ? 'ready' : 'held',
            'payload_encrypted' => $payload ? Crypt::encryptString(json_encode($payload, JSON_THROW_ON_ERROR)) : null,
        ]);
        $messageValues = [
            'verein' => $tenant->name, 'mitglied' => trim($r->first_name.' '.$r->last_name),
            'mannschaft' => $db->table('clubora.team_seasons')->where('tenant_id', $tenant->id)->where('id', $r->team_season_id)->value('label') ?? '',
        ];
        $accounts = $db->table('clubora.tenant_accounts as ta')->join('clubora.accounts as a', 'a.id', '=', 'ta.account_id')
            ->where('ta.tenant_id', $tenant->id)->where('a.active', true);
        $processRecipient = str_starts_with($event, 'registration.process.')
            || (in_array($event, ['registration.review', 'registration.created'], true) && app(RegistrationProcessService::class)->managed($r));
        if (in_array($event, ['registration.created', 'registration.process.recommend', 'registration.process.license'], true)) {
            $accounts->whereIn('ta.role', $processRecipient ? ['office', 'admin', 'profile'] : ['office', 'admin']);
        } else {
            $members = app(MemberAccessService::class)->activeMembers($tenant);
            if (in_array($event, ['registration.review', 'registration.process.feedback'], true)) {
                $members->whereKey($r->technical_lead_member_id ?? -1);
                $accounts->whereIn('ta.role', $processRecipient ? ['technical_lead', 'profile'] : ['technical_lead']);
            } elseif (str_starts_with($event, 'registration.staff.') && $r->team_season_id) {
                $members->whereIn('id', $db->table('clubora.team_staff')->where('tenant_id', $tenant->id)->where('team_season_id', $r->team_season_id)->where('active', true)->select('member_id'));
            } else {
                return;
            }
            $accounts->where('ta.portal_enabled', true)->whereIn('ta.account_id', $db->table('clubora.account_member_links')
                ->where('tenant_id', $tenant->id)->where('kind', 'self')->where('state', 'approved')
                ->whereIn('member_id', $members->select('clubora.members.id'))->select('account_id'));
        }
        foreach ($accounts->distinct()->pluck('ta.account_id') as $account) {
            if ($processRecipient) {
                $recipient = Account::whereKey($account)->first();
                if (! $recipient) continue;
                $permissions = app(ModulePermissionService::class);
                $allowed = in_array($event, ['registration.review', 'registration.process.feedback'], true)
                    ? app(RegistrationProcessService::class)->allows($recipient, $tenant, $r, 'recommend')
                    : ($permissions->allows($recipient, $tenant, 'registrations', 'accept')
                        || ($event === 'registration.process.license' && $permissions->allows($recipient, $tenant, 'registrations', 'view')
                            && $permissions->allows($recipient, $tenant, 'contributions', 'approve')));
                if (! $allowed || ! app(RegistrationProcessService::class)->visible($recipient, $tenant)->whereKey($r->id)->exists()) continue;
            }
            $message = app(MessageTemplateService::class)->renderForAccount($tenant, $event, 'push', $messageValues, $account);
            if (! $message) {
                continue;
            }
            $db->table('clubora.notifications')->insert(['tenant_id' => $tenant->id, 'account_id' => $account,
                'registration_event_id' => $id, 'title' => $message['title'], 'body' => $message['body'],
                'object_type' => 'registration', 'object_id' => $r->id]);
        }
    }

    public function prepare(Tenant $tenant, Registration $r, string $event): ?array
    {
        if (! in_array($event, ['registration.received', 'registration.trial', 'registration.accepted', 'registration.rejected', 'registration.pool'], true)) {
            return null;
        }
        $values = app(RegistrationDataService::class)->values($r);
        $db = DB::connection('clubunio');
        if (app(MemberBillingRecipientService::class)->enabled($tenant)) {
            try {
                if ($r->accepted_at) {
                    $member = \App\ClubUnio\Models\Member::withoutGlobalScopes()->where('tenant_id', $tenant->id)->whereNull('archived_at')->find($r->member_id);
                    if (! $member) return null;
                    $to = app(MemberBillingRecipientService::class)->identity($member)['email'];
                } else {
                    $rows = app(RepresentativeService::class)->intake($tenant, $values);
                    $selection = app(MemberBillingRecipientService::class)->validateIntake($tenant, $values, $rows);
                    $to = $selection === 'self' ? $values['email'] : collect($rows)
                        ->firstWhere('client_key', substr($selection, strlen('representative:')))['email'];
                }
            } catch (ValidationException) {
                // An unavailable nomination holds delivery; never fall back to legacy/self email.
                return null;
            }
        } else {
            $field = $db->table('clubora.billing_recipients')->where('tenant_id', $tenant->id)->where('id', $values['billing_recipient_id'] ?? null)->value('email_field') ?? 'email';
            $to = trim((string) ($values[$field] ?? ''));
        }
        if (! filter_var($to, FILTER_VALIDATE_EMAIL)) {
            return null;
        }
        $cc = [];
        if ($event === 'registration.trial' && $r->team_season_id) {
            $cc = app(MemberAccessService::class)->activeMembers($tenant)->whereIn('id', $db->table('clubora.team_staff')
                ->where('tenant_id', $tenant->id)->where('team_season_id', $r->team_season_id)->where('active', true)->select('member_id'))
                ->pluck('email')->map(fn ($email) => mb_strtolower(trim($email ?? '')))
                ->filter(fn ($email) => filter_var($email, FILTER_VALIDATE_EMAIL) && $email !== mb_strtolower($to))->unique()->values()->all();
        }
        $messageValues = [
            'verein' => $tenant->name, 'mitglied' => trim($r->first_name.' '.$r->last_name),
            'mannschaft' => $db->table('clubora.team_seasons')->where('tenant_id', $tenant->id)->where('id', $r->team_season_id)->value('label') ?? '',
        ];
        $templates = app(MessageTemplateService::class);
        $message = $templates->renderForEmail($tenant, $event, $messageValues, $to);
        if (! $message) {
            return null;
        }
        $deliveries = [$message + ['intended_to' => $to, 'intended_cc' => []]];
        foreach ($cc as $email) {
            $copy = $templates->renderForEmail($tenant, $event, $messageValues, $email);
            if ($copy) {
                $deliveries[] = $copy + ['intended_to' => [], 'intended_cc' => [$email]];
            }
        }

        return $message + ['intended_to' => $to, 'intended_cc' => $cc, 'deliveries' => $deliveries];
    }

    public function dispatch(int $limit = 20): array
    {
        return app(TestOutboxDispatcher::class)->dispatch('registration_events', $limit);
    }

    public function dispatchOne(Account $actor, Tenant $tenant, int $registration, int $event): array
    {
        app(ModulePermissionService::class)->authorize($actor, $tenant, 'registrations', 'send');
        abort_unless(DB::connection('clubunio')->table('clubora.registration_events')->where('tenant_id', $tenant->id)
            ->where('registration_id', $registration)->where('id', $event)->where('delivery_state', 'ready')->exists(), 404);
        DB::connection('clubunio')->table('clubora.object_changes')->insert(['tenant_id' => $tenant->id, 'actor_id' => $actor->id,
            'object_type' => 'registration_events', 'object_id' => $event,
            'after_value' => json_encode(['operation' => 'test_mail_requested', 'registration_id' => $registration], JSON_THROW_ON_ERROR)]);

        return app(TestOutboxDispatcher::class)->dispatch('registration_events', 1, $tenant->id, $event);
    }
}
