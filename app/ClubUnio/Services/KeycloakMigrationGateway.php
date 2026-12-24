<?php

namespace App\ClubUnio\Services;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

final class KeycloakMigrationGateway
{
    /** Only new App-requested identities. Never reset/adopt an existing user. */
    public function createAppAccount(string $email, array $names, string $password, string $locale): ?string
    {
        abort_unless(app(\App\ClubUnio\Mobile\MobileKeycloakRegistration::class)->configured(), 503);
        $this->applicantConfiguration($locale);
        $this->assertApplicantEmail($email);
        abort_unless(mb_strlen($password) >= 12 && strlen($password) <= 72, 422);
        [$http, $users] = $this->users();
        if ($http->get($users, ['email' => $email, 'exact' => 'true'])->throw()->json() !== []) return null;
        $response = $http->post($users, ['username' => $email, 'email' => $email, 'enabled' => true,
            'emailVerified' => false, 'requiredActions' => ['VERIFY_EMAIL'],
            'credentials' => [['type' => 'password', 'value' => $password, 'temporary' => false]],
            'attributes' => ['locale' => [$locale]]]
            + array_intersect_key($names, array_flip(['firstName', 'lastName'])));
        if ($response->status() === 409) return null;
        $location = (string) $response->header('Location');
        $subject = str_starts_with($location, $users.'/') ? substr($location, strlen($users) + 1) : '';
        if ($response->status() !== 201 || !$this->applicantSubject($subject)) {
            throw new RuntimeException('Keycloak app registration outcome requires review.');
        }
        return $subject;
    }

    /** Only called once by the claimed App request, never by a general invitation job. */
    public function verifyAppAccount(string $requestId): void
    {
        abort_unless(app(\App\ClubUnio\Mobile\MobileKeycloakRegistration::class)->configured(), 503);
        $db = \Illuminate\Support\Facades\DB::connection('clubunio');
        $claim = $db->table('clubora.mobile_identity_challenges')->where('id',$requestId)->where('purpose','register')
            ->where('state','pending')->where('delivery_state','sending')->where('expires_at','>',now()->toIso8601String())->first();
        abort_unless($claim && $claim->account_id && $claim->payload_encrypted, 409);
        $data = json_decode(\Illuminate\Support\Facades\Crypt::decryptString($claim->payload_encrypted),true,32,JSON_THROW_ON_ERROR);
        abort_unless(($data['mode'] ?? null) === 'keycloak_app',409);
        ['subject'=>$subject,'email'=>$email,'locale'=>$locale] = $data;
        $tenant = \App\ClubUnio\Models\Tenant::findOrFail($claim->tenant_id);
        $policy = app(\App\ClubUnio\Mobile\MobilePublicIdentityPolicy::class);
        $policy->authorize($tenant,'registration');
        abort_unless(hash_equals($claim->email_hash,app(\App\ClubUnio\Mobile\MobileIdentityChallenges::class)->emailHash($email))
            && $db->table('clubora.keycloak_account_links')->where('issuer',config('clubunio-verein-oidc.issuer'))
                ->where('subject',$subject)->where('account_id',$claim->account_id)->exists(),409);
        $configuration = $this->applicantConfiguration($locale);
        if ($data['origin'] !== $configuration['origin']) {
            $domain = $policy->keycloakRegistrationDomain($data['origin']);
            abort_unless($domain && $domain['tenant']->is($tenant), 409);
            $configuration = $domain;
        }
        $this->assertApplicantEmail($email);
        if (!$this->applicantSubject($subject)) throw new RuntimeException('Invalid app account subject.');
        [$http, $url, $user] = $this->recipient($subject, $email);
        if (($user['emailVerified'] ?? null) !== false) throw new RuntimeException('App account verification state changed.');
        // Reuse the exact already approved client callback. A bare return is
        // navigation only; OIDC callbacks with parameters keep full validation.
        $query = http_build_query(['lifespan' => 86400, 'client_id' => $configuration['client'],
            'redirect_uri'=>$configuration['origin'].'/vereinslogin/oidc/callback'], '', '&', PHP_QUERY_RFC3986);
        if ($http->put($url.'/send-verify-email?'.$query)->status() !== 204) {
            throw new RuntimeException('Keycloak app verification outcome requires review.');
        }
    }

    public function createApplicant(string $email, array $names, string $locale): ?string
    {
        $this->applicantConfiguration($locale);
        $this->assertApplicantEmail($email);
        [$http, $users] = $this->users();
        $existing = $http->get($users, ['email' => $email, 'exact' => 'true'])->throw()->json();
        if ($existing !== []) {
            return null;
        }
        $response = $http->post($users, ['username' => $email, 'email' => $email, 'enabled' => true,
            'emailVerified' => false, 'requiredActions' => ['VERIFY_EMAIL', 'UPDATE_PASSWORD'],
            'attributes' => ['locale' => [$locale]]]
            + array_intersect_key($names, array_flip(['firstName', 'lastName'])));
        if ($response->status() === 409) {
            return null;
        }
        $location = (string) $response->header('Location');
        $subject = str_starts_with($location, $users.'/') ? substr($location, strlen($users) + 1) : '';
        if ($response->status() !== 201 || !$this->applicantSubject($subject)) {
            throw new RuntimeException('Keycloak applicant provisioning failed.');
        }

        return $subject;
    }

    /** The caller must supply the subject persisted by createApplicant, never an email lookup. */
    public function inviteApplicant(string $subject, string $email, string $locale, ?int $invitingTenant = null): void
    {
        app(MessageDeliveryGate::class)->assertAllowed();
        $configuration = $this->applicantConfiguration($locale);
        $this->assertApplicantEmail($email);
        if (!$this->applicantSubject($subject)) {
            throw new RuntimeException('Invalid Keycloak applicant subject.');
        }
        [$http, $url, $user] = $this->recipient($subject, $email);
        $this->updateInvitationProfile($http, $url, $user, [], removeTotp: true);
        $actions = ['UPDATE_PASSWORD'];
        if (($user['emailVerified'] ?? false) !== true) {
            array_unshift($actions, 'VERIFY_EMAIL');
        }
        // Locale belongs to the newly created profile; resends never overwrite user preferences.
        $route = app(KeycloakInvitationRoute::class)->forTenant($invitingTenant);
        $query = http_build_query(['lifespan' => 604800] + $route + ['client_id' => $configuration['client'],
            'redirect_uri' => $configuration['origin'].'/vereinslogin/oidc/start'], '', '&', PHP_QUERY_RFC3986);
        if ($http->put($url.'/execute-actions-email?'.$query, $actions)->status() !== 204) {
            throw new RuntimeException('Keycloak applicant invitation failed.');
        }
    }

    public function create(string $email, array $names = [], bool $requireTotp = true): ?string
    {
        [$http, $users] = $this->users();
        $existing = $http->get($users, ['email' => $email, 'exact' => 'true'])->throw()->json();
        if ($existing !== []) {
            return null;
        }
        $response = $http->post($users, ['username' => $email, 'email' => $email, 'enabled' => true,
            'emailVerified' => false, 'requiredActions' => ['VERIFY_EMAIL', ...$this->passwordSetupActions($requireTotp)]]
            + array_intersect_key($names, array_flip(['firstName', 'lastName'])));
        if ($response->status() === 409) {
            return null;
        }
        $location = (string) $response->header('Location');
        if ($response->status() !== 201 || !preg_match('~/users/([a-f0-9-]{36})$~D', $location, $match)) {
            throw new RuntimeException('Keycloak provisioning failed.');
        }

        return $match[1];
    }

    public function invite(string $subject, string $email, array $names = [], bool $requireTotp = true, ?int $invitingTenant = null): void
    {
        app(MessageDeliveryGate::class)->assertAllowed();
        [$http, $url, $user] = $this->recipient($subject, $email);
        $this->updateInvitationProfile($http, $url, $user, $names, removeTotp: ! $requireTotp);
        $actions = $this->passwordSetupActions($requireTotp);
        if (($user['emailVerified'] ?? false) !== true) {
            array_unshift($actions, 'VERIFY_EMAIL');
        }
        $query = http_build_query(['lifespan' => 604800] + app(KeycloakInvitationRoute::class)->forTenant($invitingTenant),
            '', '&', PHP_QUERY_RFC3986);
        $status = $http->put($url.'/execute-actions-email?'.$query, $actions)->status();
        if ($status !== 204) {
            Log::warning('keycloak.migration.invite_rejected', ['http_status' => $status]);
            throw new RuntimeException('Keycloak invitation failed.');
        }
    }

    public function refreshNames(string $subject, string $email, array $names): void
    {
        [$http, $url, $user] = $this->recipient($subject, $email);
        $this->updateInvitationProfile($http, $url, $user, $names);
    }

    private function recipient(string $subject, string $email): array
    {
        [$http, $users] = $this->users();
        $url = $users.'/'.rawurlencode($subject);
        $user = $http->get($url)->throw()->json();
        if (($user['id'] ?? null) !== $subject || ($user['email'] ?? null) !== $email || ($user['enabled'] ?? null) !== true) {
            throw new RuntimeException('Keycloak recipient changed.');
        }
        return [$http, $url, $user];
    }

    private function passwordSetupActions(bool $requireTotp): array
    {
        return $requireTotp ? ['UPDATE_PASSWORD', 'CONFIGURE_TOTP'] : ['UPDATE_PASSWORD'];
    }

    private function updateInvitationProfile(PendingRequest $http, string $url, array $user, array $names, bool $removeTotp = false): void
    {
        $profile = array_intersect_key($user, array_flip(['username', 'email', 'firstName', 'lastName', 'attributes']));
        $changed = false;
        foreach (['firstName', 'lastName'] as $key) {
            if (trim((string) ($profile[$key] ?? '')) === '' && trim((string) ($names[$key] ?? '')) !== '') {
                $profile[$key] = $names[$key];
                $changed = true;
            }
        }
        $requiredActions = $user['requiredActions'] ?? [];
        if ($removeTotp && in_array('CONFIGURE_TOTP', $requiredActions, true)) {
            $profile['requiredActions'] = array_values(array_diff($requiredActions, ['CONFIGURE_TOTP']));
            $changed = true;
        }
        // Keycloak replaces profile attributes on PUT; preserve all existing attributes.
        if ($changed && ($http->put($url, $profile)->status() !== 204)) {
            throw new RuntimeException('Keycloak profile update failed.');
        }
    }

    private function applicantSubject(string $subject): bool
    {
        return preg_match('/\A[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\z/i', $subject) === 1;
    }

    private function assertApplicantEmail(string $email): void
    {
        if (strlen($email) > 254 || !filter_var($email, FILTER_VALIDATE_EMAIL)
            || $email !== mb_strtolower(trim($email))) {
            throw new RuntimeException('Invalid Keycloak applicant email.');
        }
    }

    private function applicantConfiguration(string $locale): array
    {
        $origin = config('clubunio-registration-onboarding.origin');
        $client = config('clubunio-registration-onboarding.client');
        $issuer = config('clubunio-verein-oidc.issuer');
        if (!array_key_exists($locale, (array) config('clubunio-languages.enabled'))
            || !is_string($origin) || !$this->httpsOrigin($origin)
            || !is_string($client) || !preg_match('/\A[a-zA-Z0-9._-]{1,255}\z/', $client)
            || !is_string($issuer) || !preg_match('~\A(https://[^/]+)/realms/[a-zA-Z0-9_-]+\z~', $issuer, $match)
            || !$this->httpsOrigin($match[1])) {
            throw new RuntimeException('Invalid Keycloak applicant configuration.');
        }

        return compact('origin', 'client');
    }

    private function httpsOrigin(string $origin): bool
    {
        $parts = parse_url($origin);
        return is_array($parts) && ($parts['scheme'] ?? null) === 'https'
            && isset($parts['host']) && filter_var($parts['host'], FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)
            && $origin === 'https://'.$parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : '')
            && (!isset($parts['port']) || $parts['port'] === 443);
    }

    /** @return array{PendingRequest, string} */
    private function users(): array
    {
        $issuer = config('clubunio-verein-oidc.issuer');
        if (!preg_match('~^https://[^/]+/realms/([a-zA-Z0-9_-]+)$~D', $issuer, $m)) {
            throw new RuntimeException('Invalid Keycloak issuer.');
        }
        $http = Http::acceptJson()->withoutRedirecting()->connectTimeout(3)->timeout(6);
        $token = (clone $http)->asForm()->withBasicAuth(config('clubunio-keycloak-migration.client'),
            config('clubunio-keycloak-migration.secret'))->post($issuer.'/protocol/openid-connect/token',
            ['grant_type' => 'client_credentials'])->throw()->json('access_token');
        if (!is_string($token) || $token === '') {
            throw new RuntimeException('Keycloak service authentication failed.');
        }

        return [$http->withToken($token), strstr($issuer, '/realms/', true).'/admin/realms/'.$m[1].'/users'];
    }
}
