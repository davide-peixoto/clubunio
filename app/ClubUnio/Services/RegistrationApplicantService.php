<?php

namespace App\ClubUnio\Services;

use App\ClubUnio\Models\{Account, Registration, Tenant};
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\{Crypt, DB, Hash};
use Illuminate\Support\Str;

/** Application-only ownership is deliberately independent of member and parent rights. */
class RegistrationApplicantService
{
    public function enabled(?Tenant $tenant = null): bool
    {
        return config('clubunio-registration-onboarding.enabled') === true
            && config('clubunio-registration-onboarding.tenant_ids', []) !== []
            && ($tenant === null || in_array((int) $tenant->id, config('clubunio-registration-onboarding.tenant_ids', []), true));
    }

    public function table() { return DB::connection('clubunio')->table('clubora.registration_applicant_invitations'); }

    public function isApplicantOnly(Account $actor): bool
    {
        if ($actor->tenants()->exists()) return false;
        // Revocation or disabling onboarding must never turn a restricted identity into an auto-parent candidate.
        return DB::connection('clubunio')->getSchemaBuilder()->hasTable('clubora.registration_applicant_invitations')
            && $this->table()->where('account_id', $actor->id)->exists();
    }

    private function emailHash(string $email): string
    {
        return hash_hmac('sha256', mb_strtolower(trim($email)), (string) config('app.key'));
    }

    private function audience(Tenant $tenant, Registration $registration): array
    {
        $values = app(RegistrationDataService::class)->values($registration);
        $birth = $values['birth_date'] ?? null;
        $adult = $birth && CarbonImmutable::parse($birth)->addYearsNoOverflow(18)->toDateString() <= now('Europe/Zurich')->toDateString();
        $rows = [];
        if ($adult && filter_var($values['email'] ?? null, FILTER_VALIDATE_EMAIL)) {
            $rows[] = ['email' => $values['email'], 'name' => trim($registration->first_name.' '.$registration->last_name), 'kind' => 'self'];
        } elseif (!$adult && app(RepresentativeService::class)->enabled($tenant)) {
            $today = now('Europe/Zurich')->toDateString();
            foreach (app(RepresentativeService::class)->intake($tenant, $values) as $row) {
                if ($row['kind'] !== 'person' || !$row['is_legal'] || !$row['login_enabled']
                    || !filter_var($row['login_email'] ?? null, FILTER_VALIDATE_EMAIL)
                    || (!empty($row['valid_from']) && $row['valid_from'] > $today)
                    || (!empty($row['valid_until']) && $row['valid_until'] < $today)) continue;
                $rows[] = ['email' => $row['login_email'], 'name' => $row['name'], 'kind' => 'representative'];
            }
        }
        $result = [];
        foreach ($rows as $row) {
            $row['email'] = mb_strtolower(trim($row['email']));
            $row['birth_date'] = $birth ? CarbonImmutable::parse($birth)->toDateString() : null;
            $row['applicant'] = trim($registration->first_name.' '.$registration->last_name);
            $result[$this->emailHash($row['email'])] = $row;
        }
        return $result;
    }

    private function fingerprint(array $data): string
    {
        ksort($data);
        return hash('sha256', json_encode($data, JSON_THROW_ON_ERROR));
    }

    public function enqueue(Tenant $tenant, Registration $registration): void
    {
        if (!$this->enabled($tenant)) return;
        abort_unless((int) $registration->tenant_id === (int) $tenant->id, 404);
        foreach ($this->audience($tenant, $registration) as $hash => $recipient) {
            $this->table()->insertOrIgnore([
                'tenant_id' => $tenant->id, 'registration_id' => $registration->id, 'recipient_hash' => $hash,
                'audience_hash' => $this->fingerprint($recipient), 'payload_encrypted' => Crypt::encryptString(json_encode($recipient, JSON_THROW_ON_ERROR)),
                'locale' => app()->getLocale(), 'state' => $recipient['kind'] === 'self' ? 'ready' : 'review',
            ]);
        }
    }

    private function current(object $row): bool
    {
        $tenant = Tenant::find($row->tenant_id);
        $registration = Registration::withoutGlobalScopes()->where('tenant_id', $row->tenant_id)->where('active', true)->find($row->registration_id);
        if (!$tenant || !$registration || !$this->enabled($tenant)) return false;
        try { $recipient = $this->audience($tenant, $registration)[$row->recipient_hash] ?? null; }
        catch (\Illuminate\Validation\ValidationException) { return false; }
        return $recipient && hash_equals($row->audience_hash, $this->fingerprint($recipient));
    }

    public function approve(Account $actor, Tenant $tenant, int $registration, int $invitation): void
    {
        DB::connection('clubunio')->transaction(function () use ($actor, $tenant, $registration, $invitation) {
            $this->authorizeOffice($actor, $tenant, $registration);
            $row = $this->table()->where('tenant_id', $tenant->id)->where('registration_id', $registration)->where('id', $invitation)->lockForUpdate()->first();
            abort_unless($row && $row->state === 'review' && $this->current($row), 409);
            $this->table()->where('id', $row->id)->update(['state' => 'ready', 'approved_by' => $actor->id, 'approved_at' => now()]);
            DB::connection('clubunio')->table('clubora.object_changes')->insert(['tenant_id' => $tenant->id, 'actor_id' => $actor->id,
                'object_type' => 'registration_applicant_invitations', 'object_id' => $row->id,
                'after_value' => json_encode(['operation' => 'approve_status_access', 'registration_id' => $registration], JSON_THROW_ON_ERROR)]);
        });
    }

    public function linkExisting(Account $actor, Tenant $tenant, int $registration, int $invitation, int $accountId): void
    {
        DB::connection('clubunio')->transaction(function () use ($actor, $tenant, $registration, $invitation, $accountId) {
            $this->authorizeOffice($actor, $tenant, $registration);
            $row = $this->table()->where('tenant_id', $tenant->id)->where('registration_id', $registration)->where('id', $invitation)->lockForUpdate()->first();
            abort_unless($row && in_array($row->state, ['review', 'attention'], true) && $this->current($row), 409);
            $account = Account::whereKey($accountId)->lockForUpdate()->first();
            abort_unless($account?->active && !$account->api_only
                && ($account->tenants()->whereKey($tenant->id)->exists() || $this->applications($account, $tenant) !== [])
                && hash_equals($row->recipient_hash, $this->emailHash($account->username)), 403);
            $links = DB::connection('clubunio')->table('clubora.keycloak_account_links')->where('account_id', $account->id)
                ->where('issuer', config('clubunio-verein-oidc.issuer'))->get();
            abort_unless($links->count() === 1, 409);
            $this->table()->where('id', $row->id)->update(['state' => 'claimed', 'issue' => null,
                'issuer' => $links[0]->issuer, 'subject' => $links[0]->subject, 'account_id' => $account->id,
                'approved_by' => $actor->id, 'approved_at' => now(), 'claimed_at' => now()]);
            DB::connection('clubunio')->table('clubora.object_changes')->insert(['tenant_id' => $tenant->id, 'actor_id' => $actor->id,
                'object_type' => 'registration_applicant_invitations', 'object_id' => $row->id,
                'after_value' => json_encode(['operation' => 'link_existing_status_access', 'registration_id' => $registration, 'account_id' => $account->id], JSON_THROW_ON_ERROR)]);
        });
    }

    private function authorizeOffice(Account $actor, Tenant $tenant, int $registration): void
    {
        // Same tenant-first order as account/profile administration, before authorization or invitation locks.
        Tenant::whereKey($tenant->id)->lockForUpdate()->firstOrFail();
        $fresh = Account::whereKey($actor->id)->lockForUpdate()->first();
        abort_unless($fresh?->active && !$fresh->api_only && $this->enabled($tenant), 403);
        abort_if(request()->attributes->get('clubunio_impersonation') !== null
            || (request()->hasSession() && request()->session()->has(ImpersonationService::KEY)), 403);
        app(ModulePermissionService::class)->authorize($fresh, $tenant, 'registrations', 'accept');
        app(RegistrationReviewService::class)->visible($fresh, $tenant)->findOrFail($registration);
    }

    public function revoke(Account $actor, Tenant $tenant, int $registration, int $invitation): void
    {
        DB::connection('clubunio')->transaction(function () use ($actor, $tenant, $registration, $invitation) {
            $this->authorizeOffice($actor, $tenant, $registration);
            $row = $this->table()->where('tenant_id', $tenant->id)->where('registration_id', $registration)->where('id', $invitation)->lockForUpdate()->first();
            abort_unless($row, 404);
            $this->table()->where('id', $row->id)->update(['state' => 'revoked', 'dispatch_key' => null]);
            DB::connection('clubunio')->table('clubora.object_changes')->insert(['tenant_id' => $tenant->id, 'actor_id' => $actor->id,
                'object_type' => 'registration_applicant_invitations', 'object_id' => $row->id,
                'after_value' => json_encode(['operation' => 'revoke_status_access', 'registration_id' => $registration], JSON_THROW_ON_ERROR)]);
        });
    }

    /** Explicit command invocation only; ambiguous external outcomes never auto-retry. */
    public function dispatch(int $limit = 20): array
    {
        if (!$this->enabled() || config('clubunio-registration-onboarding.send_enabled', false) !== true) return ['sent' => 0, 'attention' => 0];
        $counts = ['sent' => 0, 'attention' => 0];
        foreach ($this->table()->whereIn('state', ['ready', 'provisioned'])->orderBy('id')->limit(min(50, max(1, $limit)))->pluck('id') as $id) {
            $row = DB::connection('clubunio')->transaction(function () use ($id) {
                $row = $this->table()->where('id', $id)->lockForUpdate()->first();
                if (!$row || !in_array($row->state, ['ready', 'provisioned'], true)) return null;
                if (!$this->current($row)) { $this->attention($id, 'audience_changed'); return false; }
                $data = json_decode(Crypt::decryptString($row->payload_encrypted), true, 32, JSON_THROW_ON_ERROR);
                if ((!app()->environment('production') || config('clubunio-registration-onboarding.test_only', true))
                    && !in_array($data['email'], config('clubunio-registration-onboarding.test_recipients', []), true)) return null;
                $row->dispatch_key = (string) Str::uuid();
                $this->table()->where('id', $id)->update(['state' => $row->state === 'ready' ? 'provisioning' : 'sending', 'dispatch_key' => $row->dispatch_key]);
                return [$row, $data];
            });
            if ($row === false) { $counts['attention']++; continue; }
            if (!$row) continue;
            [$row, $data] = $row;
            try {
                if ($row->state === 'ready') {
                    // Existing local identities require an explicit ownership/linking review, never email adoption.
                    if (Account::whereRaw('lower(username) = ?', [$data['email']])->exists()) {
                        $this->attention($id, 'existing_account', $row->dispatch_key); $counts['attention']++; continue;
                    }
                    $names = preg_split('/\s+/', trim($data['name']), 2);
                    $subject = app(KeycloakMigrationGateway::class)->createApplicant($data['email'], ['firstName' => $names[0], 'lastName' => $names[1] ?? ''], $row->locale);
                    if (!$subject) { $this->attention($id, 'existing_identity', $row->dispatch_key); $counts['attention']++; continue; }
                    // Retain the in-flight claim until sending: a second worker must not invite the same identity.
                    if (!$this->work($id, $row->dispatch_key)->where('state', 'provisioning')
                        ->update(['subject' => $subject, 'issuer' => config('clubunio-verein-oidc.issuer')])) {
                        // Keep orphan identity evidence for cleanup without reviving a cancelled grant.
                        $this->table()->where('id', $id)->where('state', 'revoked')->whereNull('subject')
                            ->update(['subject' => $subject, 'issuer' => config('clubunio-verein-oidc.issuer')]);
                        continue;
                    }
                    $row->subject = $subject;
                }
                $fresh = $this->work($id, $row->dispatch_key)->whereIn('state', ['provisioning', 'sending'])->first();
                if (!$fresh) continue;
                if (!$this->current($fresh)) { $this->attention($id, 'audience_changed', $row->dispatch_key); $counts['attention']++; continue; }
                if (!$this->work($id, $row->dispatch_key)->where('state', $fresh->state)->update(['state' => 'sending'])) continue;
                app(KeycloakMigrationGateway::class)->inviteApplicant($row->subject, $data['email'], $row->locale, invitingTenant: (int) $row->tenant_id);
                if ($this->work($id, $row->dispatch_key)->where('state', 'sending')
                    ->update(['state' => 'sent', 'sent_at' => now(), 'expires_at' => now()->addDays(7), 'dispatch_key' => null])) $counts['sent']++;
            } catch (\Throwable) {
                // Provider exception messages may contain tokens or personal data; retain only a safe reason.
                $this->attention($id, 'provider_outcome_unknown', $row->dispatch_key); $counts['attention']++;
            }
        }
        return $counts;
    }

    private function work(int $id, string $key) { return $this->table()->where('id', $id)->where('dispatch_key', $key); }

    private function attention(int $id, string $issue, ?string $key = null): void
    {
        $this->table()->where('id', $id)->when($key, fn ($q) => $q->where('dispatch_key', $key))
            ->where('state', '!=', 'revoked')->update(['state' => 'attention', 'issue' => $issue, 'dispatch_key' => null]);
    }

    public function activate(object $claims, ?Tenant $bound = null): ?int
    {
        if (!$this->enabled($bound) || ($claims->email_verified ?? false) !== true || !is_string($claims->email ?? null)
            || !is_string($claims->sub ?? null) || ($claims->iss ?? null) !== config('clubunio-verein-oidc.issuer')) return null;
        return DB::connection('clubunio')->transaction(function () use ($claims, $bound) {
            $row = $this->table()->where('issuer', $claims->iss)->where('subject', $claims->sub)->where('state', 'sent')
                ->where('expires_at', '>', now())->when($bound, fn ($q) => $q->where('tenant_id', $bound->id))->lockForUpdate()->first();
            if (!$row || !$this->current($row) || !hash_equals($row->recipient_hash, $this->emailHash($claims->email))) return null;
            $data = json_decode(Crypt::decryptString($row->payload_encrypted), true, 32, JSON_THROW_ON_ERROR);
            if (Account::whereRaw('lower(username) = ?', [$data['email']])->exists()
                || app(KeycloakAccountLinks::class)->accountId($claims->iss, $claims->sub) !== null
                || array_key_exists($claims->sub, (array) config('clubunio-verein-oidc.subjects'))) return null;
            $account = new Account;
            $account->forceFill(['username' => $data['email'], 'display_name' => $data['name'], 'password' => Hash::make(Str::random(72)), 'active' => true, 'api_only' => false])->save();
            DB::connection('clubunio')->table('clubora.keycloak_account_links')->insert(['issuer' => $claims->iss, 'subject' => $claims->sub, 'account_id' => $account->id]);
            $this->table()->where('id', $row->id)->update(['state' => 'claimed', 'account_id' => $account->id, 'claimed_at' => now()]);
            return (int) $account->id;
        });
    }

    public function applications(Account $actor, ?Tenant $bound = null): array
    {
        if (!$this->enabled($bound)) return [];
        $rows = $this->table()->where('account_id', $actor->id)->where('state', 'claimed')
            ->when($bound, fn ($q) => $q->where('tenant_id', $bound->id))->orderByDesc('id')->limit(50)->get();
        if ($rows->isEmpty()) return [];
        $fresh = $actor->fresh();
        if (!$fresh?->active || $fresh->api_only) return [];
        $result = [];
        foreach ($rows as $row) {
            if (!$this->current($row) || !DB::connection('clubunio')->table('clubora.keycloak_account_links')
                ->where('issuer', $row->issuer)->where('subject', $row->subject)->where('account_id', $actor->id)->exists()) continue;
            $r = Registration::withoutGlobalScopes()->where('tenant_id', $row->tenant_id)->find($row->registration_id);
            $status = DB::connection('clubunio')->table('clubora.registration_statuses')->where('tenant_id', $row->tenant_id)->where('id', $r->status_id)->first();
            $result[] = ['tenant_id' => (int) $row->tenant_id, 'club' => Tenant::find($row->tenant_id)->name,
                'applicant' => trim($r->first_name.' '.$r->last_name),
                'status' => $status ? app(LookupTranslations::class)->label('registration_statuses', (array) $status, tenant: $row->tenant_id) : '',
                'submitted_at' => $r->submitted_at?->toIso8601String()];
        }
        return $result;
    }
}
