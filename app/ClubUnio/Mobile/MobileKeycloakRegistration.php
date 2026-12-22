<?php

namespace App\ClubUnio\Mobile;

use App\ClubUnio\Models\{Account, Tenant};
use App\ClubUnio\Services\KeycloakMigrationGateway;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Crypt, DB, Hash, RateLimiter};
use Illuminate\Support\Str;

/** A user-requested authentication operation; no general mail/outbox release. */
final class MobileKeycloakRegistration
{
    public function configured(): bool
    {
        return config('clubunio-verein-oidc.only') === true
            && config('clubunio-verein-oidc.enabled') === true
            && config('clubunio-mobile.public_identity.keycloak_registration_enabled') === true
            && is_string(config('clubunio-keycloak-migration.client')) && config('clubunio-keycloak-migration.client') !== ''
            && is_string(config('clubunio-keycloak-migration.secret')) && config('clubunio-keycloak-migration.secret') !== ''
            && config('clubunio-registration-onboarding.origin') === config('clubunio-verein-oidc.origin')
            && config('clubunio-registration-onboarding.client') === config('clubunio-verein-oidc.client');
    }

    private function table() { return DB::connection('clubunio')->table('clubora.mobile_identity_challenges'); }
    private function rate(string $key, int $limit, int $seconds): void
    {
        abort_if(RateLimiter::tooManyAttempts($key, $limit), 429);
        RateLimiter::hit($key, $seconds);
    }

    public function register(Request $request): array
    {
        if ($request->headers->has('Accept-Language')) {
            $languages = app(\App\ClubUnio\Services\LanguagePreferences::class);
            app()->setLocale($languages->resolve($request->getPreferredLanguage(array_keys($languages->enabled()))));
        }
        $tenant = $request->attributes->get('mobile.public.tenant');
        $origin = $request->attributes->get('mobile.public.origin');
        abort_unless($tenant instanceof Tenant && $this->configured(), 503);
        app(MobilePublicIdentityPolicy::class)->authorizeOrigin($origin);
        $policy = app(MobilePublicIdentityPolicy::class);
        if ($origin !== config('clubunio-verein-oidc.origin')) {
            $domain = $policy->keycloakRegistrationDomain($origin);
            abort_unless($domain && $domain['tenant']->is($tenant), 503);
        }
        abort_unless(app(MobilePublicIdentityPolicy::class)->tenant($origin, (int) $tenant->id)->is($tenant), 404);
        app(MobilePublicIdentityPolicy::class)->authorize($tenant, 'registration');
        app(MobileBootstrapState::class)->authorizeLogin($request);
        abort_if(array_diff(array_keys($request->all()), ['email','first_name','last_name','password','request_key']), 422);
        $data = $request->validate(['email'=>'required|email:rfc|max:254', 'first_name'=>'required|string|min:2|max:120',
            'last_name'=>'required|string|min:2|max:120', 'password'=>'required|string|min:12|max:72', 'request_key'=>'required|uuid']);
        abort_if(strlen($data['password']) > 72, 422);
        foreach (['email','first_name','last_name'] as $field) $data[$field] = trim($data[$field]);
        abort_if(mb_strlen($data['first_name']) < 2 || mb_strlen($data['last_name']) < 2, 422);
        $data['email'] = mb_strtolower($data['email']);
        $automatic = app(\App\ClubUnio\Services\AutomaticClubIdentity::class);
        if ($automatic->enabled($tenant) && $automatic->candidates($tenant,$data['email'],$data['first_name'],$data['last_name']) === null) {
            // Same acknowledgement for unknown/conflicting identities; no account or mail.
            return ['accepted'=>true,'message'=>trans('identity_registration.automatic_accepted')];
        }
        $locale = app()->getLocale();
        if (!array_key_exists($locale, config('clubunio-languages.enabled', []))) $locale = config('clubunio-languages.default', 'de');
        $emailHash = app(MobileIdentityChallenges::class)->emailHash($data['email']);
        $fingerprint = hash_hmac('sha256', json_encode([$origin,$locale,$data], JSON_THROW_ON_ERROR), config('app.key'));
        $this->rate('keycloak-registration-ip:'.hash('sha256', $origin.'|'.$request->ip()), 10, 60);
        $id = DB::connection('clubunio')->transaction(function () use ($tenant,$origin,$data,$emailHash,$fingerprint,$locale) {
            Tenant::whereKey($tenant->id)->lockForUpdate()->firstOrFail();
            app(MobilePublicIdentityPolicy::class)->authorize($tenant, 'registration');
            $old = $this->table()->where('tenant_id',$tenant->id)->where('purpose','register')->where('request_key',$data['request_key'])->first();
            if ($old) { abort_unless(hash_equals($old->request_fingerprint,$fingerprint),409); return null; }
            $this->rate('keycloak-registration-email:'.$emailHash, 3, 3600);
            if (Account::whereRaw('lower(username) = ?',[$data['email']])->exists()) return null;
            if ($this->table()->where('purpose','register')->where('email_hash',$emailHash)
                ->where('state','pending')->where('expires_at','>',now()->toIso8601String())->exists()) return null;
            $id = (string) Str::uuid();
            // No cleartext password or reusable hash is persisted. This is a claim, not an email proof.
            $payload = ['mode'=>'keycloak_app','origin'=>$origin,'locale'=>$locale,'email'=>$data['email'],
                'first_name'=>$data['first_name'],'last_name'=>$data['last_name']];
            $this->table()->insert(['id'=>$id,'tenant_id'=>$tenant->id,'purpose'=>'register','request_key'=>$data['request_key'],
                'request_fingerprint'=>$fingerprint,'email_hash'=>$emailHash,'secret_hash'=>hash('sha256',random_bytes(32)),
                'state'=>'pending','delivery_state'=>'sending','payload_encrypted'=>Crypt::encryptString(json_encode($payload,JSON_THROW_ON_ERROR)),
                'expires_at'=>now()->addDay()->toIso8601String()]);
            return $id;
        });
        if ($id !== null) {
            try {
                $gateway = app(KeycloakMigrationGateway::class);
                $subject = $gateway->createAppAccount($data['email'], ['firstName'=>$data['first_name'],'lastName'=>$data['last_name']], $data['password'], $locale);
                unset($data['password']);
                if ($subject === null) {
                    $this->table()->where('id',$id)->update(['state'=>'invalidated','delivery_state'=>'skipped','payload_encrypted'=>null]);
                } else {
                    $row = $this->table()->where('id',$id)->first();
                    $payload = json_decode(Crypt::decryptString($row->payload_encrypted),true,32,JSON_THROW_ON_ERROR);
                    $payload['subject'] = $subject;
                    // Persist exact provider identity before local creation or mail; ambiguous outcomes are never retried.
                    $this->table()->where('id',$id)->update(['payload_encrypted'=>Crypt::encryptString(json_encode($payload,JSON_THROW_ON_ERROR))]);
                    DB::connection('clubunio')->transaction(function () use ($tenant,$id,$payload) {
                        Tenant::whereKey($tenant->id)->lockForUpdate()->firstOrFail();
                        app(MobilePublicIdentityPolicy::class)->authorize($tenant,'registration');
                        $row = $this->table()->where('id',$id)->where('state','pending')->where('delivery_state','sending')->lockForUpdate()->firstOrFail();
                        abort_if(Account::whereRaw('lower(username) = ?',[$payload['email']])->exists(),409);
                        $account = new Account;
                        // No usable local password; access waits for the configured verified-identity policy.
                        $account->forceFill(['username'=>$payload['email'],'display_name'=>trim($payload['first_name'].' '.$payload['last_name']),
                            'password'=>Hash::make(Str::random(72)),'active'=>false,'api_only'=>false])->save();
                        DB::connection('clubunio')->table('clubora.tenant_accounts')->insert(['tenant_id'=>$tenant->id,'account_id'=>$account->id,'role'=>'member','portal_enabled'=>false]);
                        DB::connection('clubunio')->table('clubora.keycloak_account_links')->insert(['issuer'=>config('clubunio-verein-oidc.issuer'),'subject'=>$payload['subject'],'account_id'=>$account->id]);
                        DB::connection('clubunio')->table('clubora.object_changes')->insert(['tenant_id'=>$tenant->id,'actor_id'=>$account->id,
                            'object_type'=>'accounts','object_id'=>$account->id,'after_value'=>json_encode(['event'=>'keycloak_app_registration',
                                'active'=>false,'portal_enabled'=>false,'access'=>'identity_verification_required'],JSON_THROW_ON_ERROR)]);
                        $this->table()->where('id',$id)->update(['account_id'=>$account->id]);
                    });
                    app(MobilePublicIdentityPolicy::class)->authorize($tenant,'registration');
                    $gateway->verifyAppAccount($id);
                    $this->table()->where('id',$id)->update(['state'=>'completed','delivery_state'=>'sent','completed_at'=>now(), 'payload_encrypted'=>null]);
                }
            } catch (\Throwable) {
                // Keep encrypted identity/claim evidence for explicit support review. Never log provider messages or retry a POST.
                $this->table()->where('id',$id)->where('state','pending')->update(['delivery_state'=>'attention']);
            }
        }
        return ['accepted'=>true,'message'=>trans($automatic->enabled($tenant) ? 'identity_registration.automatic_accepted' : 'identity_registration.accepted')];
    }
}
