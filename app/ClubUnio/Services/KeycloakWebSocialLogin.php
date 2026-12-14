<?php

namespace App\ClubUnio\Services;

/** Explicit web login policy; social authentication is not an MFA assertion. */
final class KeycloakWebSocialLogin
{
    public const CLAIM = 'clubunio_login_provider';
    public const LEVEL = 'clubunio-social-login-v1';

    public static function configured(string $issuer, string $client, string $provider): bool
    {
        return config('clubunio-web-sso.social_login_enabled') === true
            && $issuer === config('clubunio-verein-oidc.issuer')
            && in_array($provider, ['microsoft', 'google', 'facebook'], true)
            && $client !== '' && in_array($client, config('clubunio-web-sso.social_login_clients', []), true);
    }

    /** Only call with ID claims verified by KeycloakCodeExchange. */
    public static function accepts(\stdClass $claims): bool
    {
        $provider = $claims->{self::CLAIM} ?? null;
        $aud = (array) ($claims->aud ?? []);
        $client = $claims->azp ?? (count($aud) === 1 ? $aud[0] : null);

        return is_string($provider) && is_string($claims->iss ?? null) && is_string($client)
            && in_array($client, $aud, true) && self::configured($claims->iss, $client, $provider)
            && KeycloakWebAssurance::acceptsAuthentication($claims);
    }

    public static function proof(\stdClass $claims): array
    {
        return ['provider' => $claims->{self::CLAIM}, 'issuer' => $claims->iss,
            'client' => $claims->azp ?? ((array) $claims->aud)[0]];
    }

    public static function acceptsProof(mixed $proof): bool
    {
        return is_array($proof) && is_string($proof['issuer'] ?? null)
            && is_string($proof['client'] ?? null) && is_string($proof['provider'] ?? null)
            && self::configured($proof['issuer'], $proof['client'], $proof['provider']);
    }
}
