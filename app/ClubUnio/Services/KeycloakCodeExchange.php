<?php

namespace App\ClubUnio\Services;

use Firebase\JWT\{JWK, JWT};
use Illuminate\Support\Facades\Http;

final class KeycloakCodeExchange
{
    private ?array $webTokens = null;

    public function webTokens(): ?array { return $this->webTokens; }

    public function verify(array $config, string $code, string $verifier, string $nonce): \stdClass
    {
        $this->webTokens = null;
        $endpoint = $config['issuer'].'/protocol/openid-connect/';
        try {
            $http = Http::acceptJson()->withoutRedirecting()->connectTimeout(3)->timeout(8);
            $exchange = (clone $http)->asForm();
            $client = empty($config['secret'])
                ? ['client_id' => $config['client']]
                : [];
            if ($client === []) {
                $exchange->withBasicAuth($config['client'], $config['secret']);
            }
            $response = $exchange->post($endpoint.'token', $client + [
                'grant_type' => 'authorization_code', 'code' => $code, 'code_verifier' => $verifier,
                'redirect_uri' => $config['callback'],
            ])->throw()->json();
            $token = $response['id_token'] ?? null;
            if (!is_string($token) || strlen($token) > 16384) throw new \UnexpectedValueException;
            $keys = (clone $http)->get($endpoint.'certs')->throw()->json();
            $claims = self::decodeSignedToken($token, $keys);
        } catch (\Throwable) {
            abort(403);
        }
        $audience = (array) ($claims->aud ?? []);
        abort_unless(($claims->iss ?? null) === $config['issuer'] && in_array($config['client'], $audience, true)
            && (count($audience) === 1 || isset($claims->azp)) && ($claims->azp ?? $config['client']) === $config['client']
            && ($claims->nonce ?? null) === $nonce && is_int($claims->exp ?? null) && $claims->exp > time()
            && is_int($claims->iat ?? null) && $claims->iat >= time() - 300 && $claims->iat <= time() + 10
            && is_string($claims->sub ?? null) && $claims->sub !== '', 403);

        $refresh = $response['refresh_token'] ?? null;
        if (is_string($refresh) && $refresh !== '' && strlen($refresh) <= 16384) {
            $this->webTokens = ['refresh' => $refresh, 'nonce' => $nonce, 'subject' => $claims->sub,
                'acr' => $claims->acr ?? null, 'client' => $config['client'], 'issuer' => $config['issuer'], 'last_refreshed' => time()];
            $this->webTokens['social_provider'] = $claims->{KeycloakWebSocialLogin::CLAIM} ?? null;
        }
        return $claims;
    }

    public function refreshWeb(array $config, #[\SensitiveParameter] array $tokens): array
    {
        abort_unless(($tokens['client'] ?? null) === $config['client'] && ($tokens['issuer'] ?? null) === $config['issuer'], 403);
        $http = Http::acceptJson()->withoutRedirecting()->connectTimeout(3)->timeout(8);
        $exchange = (clone $http)->asForm();
        if (!empty($config['secret'])) $exchange->withBasicAuth($config['client'], $config['secret']);
        $response = $exchange->post($config['issuer'].'/protocol/openid-connect/token', [
            'grant_type' => 'refresh_token', 'refresh_token' => $tokens['refresh'],
        ] + (empty($config['secret']) ? ['client_id' => $config['client']] : []))->throw()->json();
        $keys = (clone $http)->get($config['issuer'].'/protocol/openid-connect/certs')->throw()->json();
        $claims = self::decodeSignedToken($response['id_token'] ?? '', $keys);
        $audience = (array) ($claims->aud ?? []);
        abort_unless(($claims->iss ?? null) === $config['issuer'] && ($claims->sub ?? null) === $tokens['subject']
            && ($claims->acr ?? null) === ($tokens['acr'] ?? null)
            && ($claims->{KeycloakWebSocialLogin::CLAIM} ?? null) === ($tokens['social_provider'] ?? null)
            && in_array($config['client'], $audience, true) && (count($audience) === 1 || isset($claims->azp))
            && ($claims->azp ?? $config['client']) === $config['client']
            && (!isset($claims->nonce) || $claims->nonce === $tokens['nonce'])
            && is_int($claims->iat ?? null) && $claims->iat >= time() - 300 && $claims->iat <= time() + 10
            && is_int($claims->exp ?? null) && $claims->exp > time(), 403);
        $refresh = $response['refresh_token'] ?? null;
        abort_unless(is_string($refresh) && $refresh !== '' && strlen($refresh) <= 16384, 403);
        return array_replace($tokens, ['refresh' => $refresh, 'last_refreshed' => time()]);
    }

    /** Same restricted signing algorithm for ID tokens and backchannel logout. */
    public static function decodeSignedToken(#[\SensitiveParameter] string $token, array $keys): \stdClass
    {
        if (strlen($token) > 16384) throw new \UnexpectedValueException;
        $rsa = array_values(array_filter($keys['keys'] ?? [], fn ($key) => is_array($key)
            && ($key['kty'] ?? null) === 'RSA' && ($key['alg'] ?? 'RS256') === 'RS256'
            && ($key['use'] ?? 'sig') === 'sig'));

        return JWT::decode($token, JWK::parseKeySet(['keys' => $rsa], 'RS256'));
    }
}
