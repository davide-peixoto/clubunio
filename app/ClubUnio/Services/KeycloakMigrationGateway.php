<?php

namespace App\ClubUnio\Services;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

final class KeycloakMigrationGateway
{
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
            'emailVerified' => false, 'requiredActions' => ['VERIFY_EMAIL', 'UPDATE_PASSWORD', 'CONFIGURE_TOTP'],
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
    public function inviteApplicant(string $subject, string $email, string $locale): void
    {
        app(MessageDeliveryGate::class)->assertAllowed();
        $configuration = $this->applicantConfiguration($locale);
        $this->assertApplicantEmail($email);
        if (!$this->applicantSubject($subject)) {
            throw new RuntimeException('Invalid Keycloak applicant subject.');
        }
        [$http, $url, $user] = $this->recipient($subject, $email);
        $actions = ['UPDATE_PASSWORD', 'CONFIGURE_TOTP'];
        if (($user['emailVerified'] ?? false) !== true) {
            array_unshift($actions, 'VERIFY_EMAIL');
        }
        // Locale belongs to the newly created profile; resends never overwrite user preferences.
        $query = http_build_query(['lifespan' => 604800, 'client_id' => $configuration['client'],
            'redirect_uri' => $configuration['origin'].'/vereinslogin/oidc/start'], '', '&', PHP_QUERY_RFC3986);
        if ($http->put($url.'/execute-actions-email?'.$query, $actions)->status() !== 204) {
            throw new RuntimeException('Keycloak applicant invitation failed.');
        }
    }

    public function create(string $email, array $names = []): ?string
    {
        [$http, $users] = $this->users();
        $existing = $http->get($users, ['email' => $email, 'exact' => 'true'])->throw()->json();
        if ($existing !== []) {
            return null;
        }
        $response = $http->post($users, ['username' => $email, 'email' => $email, 'enabled' => true,
            'emailVerified' => false, 'requiredActions' => ['VERIFY_EMAIL', 'UPDATE_PASSWORD', 'CONFIGURE_TOTP']]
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

    public function invite(string $subject, string $email, array $names = []): void
    {
        app(MessageDeliveryGate::class)->assertAllowed();
        [$http, $url, $user] = $this->recipient($subject, $email);
        $this->fillMissingNames($http, $url, $user, $names);
        $actions = ['UPDATE_PASSWORD', 'CONFIGURE_TOTP'];
        if (($user['emailVerified'] ?? false) !== true) {
            array_unshift($actions, 'VERIFY_EMAIL');
        }
        $status = $http->put($url.'/execute-actions-email?lifespan=604800', $actions)->status();
        if ($status !== 204) {
            Log::warning('keycloak.migration.invite_rejected', ['http_status' => $status]);
            throw new RuntimeException('Keycloak invitation failed.');
        }
    }

    public function refreshNames(string $subject, string $email, array $names): void
    {
        [$http, $url, $user] = $this->recipient($subject, $email);
        $this->fillMissingNames($http, $url, $user, $names);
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

    private function fillMissingNames(PendingRequest $http, string $url, array $user, array $names): void
    {
        $profile = array_intersect_key($user, array_flip(['username', 'email', 'firstName', 'lastName', 'attributes']));
        $changed = false;
        foreach (['firstName', 'lastName'] as $key) {
            if (trim((string) ($profile[$key] ?? '')) === '' && trim((string) ($names[$key] ?? '')) !== '') {
                $profile[$key] = $names[$key];
                $changed = true;
            }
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
