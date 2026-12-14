<?php

namespace App\ClubUnio\Services;

use App\ClubUnio\Models\Account;

/** Web MFA must not depend on enabling app login or issuing invitations. */
final class KeycloakWebAssurance
{
    public const BASIC_LEVEL = 'clubunio-single-factor-v1';

    public static function maxAge(): int
    {
        return config('clubunio-web-sso.enabled', false) ? 36000 : 300;
    }

    public static function lifetime(): int
    {
        return config('clubunio-web-sso.enabled', false) ? 3600 : 1800;
    }

    public static function acceptsAuthentication(\stdClass $claims, ?string $level = null): bool
    {
        return ($level === null || ($claims->acr ?? null) === $level)
            && is_int($claims->auth_time ?? null) && $claims->auth_time >= time() - self::maxAge()
            && $claims->auth_time <= time() + 10;
    }

    public static function expires(\stdClass $claims): int
    {
        return min($claims->exp + self::lifetime(), time() + self::lifetime());
    }

    public static function requiresMfa(Account $actor, bool $platform = false): bool
    {
        return $platform || ! app(RoleMfaPolicy::class)->enabled() || app(AccountSecurity::class)->requiresStrongLogin($actor);
    }

    public static function acceptsClaims(Account $actor, \stdClass $claims, bool $platform = false): bool
    {
        if (KeycloakWebSocialLogin::accepts($claims)) return true;
        if (self::requiresMfa($actor, $platform)) {
            return ($level = self::level($platform)) !== null && self::acceptsAuthentication($claims, $level);
        }

        return self::acceptsAuthentication($claims);
    }

    public static function level(bool $platform = false): ?string
    {
        $level = config($platform ? 'clubunio-platform-oidc.mfa_acr' : 'clubunio-verein-oidc.web_mfa_acr');
        // Retain the explicitly configured pre-existing ACR during upgrades.
        $level ??= config('clubunio-verein-oidc.mobile_mfa_acr');

        return is_string($level) && preg_match('/\A[A-Za-z][A-Za-z0-9_.:-]{2,80}\z/', $level) ? $level : null;
    }

    public static function requiredLevel(bool $platform = false): string
    {
        $level = self::level($platform);
        abort_if($level === null, 503);

        return $level;
    }

    public static function proof(Account $actor, \stdClass $claims, bool $platform = false): array
    {
        $level = self::requiredLevel($platform);
        return \Illuminate\Support\Facades\DB::connection('clubunio')->transaction(function () use ($actor, $claims, $level, $platform) {
            $fresh = Account::whereKey($actor->id)->lockForUpdate()->firstOrFail();
            abort_unless($fresh->active && !$fresh->api_only && self::acceptsClaims($fresh, $claims, $platform)
                && KeycloakLogoutState::accepts($fresh, $claims), 403);

            $social = KeycloakWebSocialLogin::accepts($claims);
            return ['id' => (int) $fresh->id, 'level' => $social ? KeycloakWebSocialLogin::LEVEL : (self::acceptsAuthentication($claims, $level) ? $level : self::BASIC_LEVEL),
                'social' => $social ? KeycloakWebSocialLogin::proof($claims) : null, 'auth_time' => $claims->auth_time,
                'issued_at' => time(), 'stamp' => app(AccountSecurity::class)->stamp($fresh)];
        });
    }

    public static function acceptsSession(Account $actor, mixed $proof, bool $platform = false): bool
    {
        $level = self::level($platform);
        return $actor->active && !$actor->api_only && $level !== null && is_array($proof)
            && ($proof['id'] ?? null) === (int) $actor->id
            && (($proof['level'] ?? null) === $level
                || (($proof['level'] ?? null) === KeycloakWebSocialLogin::LEVEL && KeycloakWebSocialLogin::acceptsProof($proof['social'] ?? null))
                || (! self::requiresMfa($actor, $platform) && ($proof['level'] ?? null) === self::BASIC_LEVEL))
            && is_int($proof['issued_at'] ?? null) && $proof['issued_at'] <= time() + 10 && (config('clubunio-web-sso.enabled', false) || $proof['issued_at'] > time() - self::lifetime())
            && is_int($proof['auth_time'] ?? null) && $proof['auth_time'] >= $proof['issued_at'] - self::maxAge()
            && (! config('clubunio-web-sso.enabled', false) || (is_int($proof['last_seen'] ?? $proof['issued_at'])
                && ($proof['last_seen'] ?? $proof['issued_at']) > time() - self::lifetime()
                && ($proof['last_seen'] ?? $proof['issued_at']) <= time() + 10))
            && $proof['auth_time'] <= $proof['issued_at'] + 10 && is_string($proof['stamp'] ?? null)
            && hash_equals(app(AccountSecurity::class)->stamp($actor), $proof['stamp']);
    }
}
