<?php

namespace Tests\Feature;

use App\ClubUnio\Services\KeycloakCodeExchange;
use Firebase\JWT\JWT;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Http;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

final class KeycloakCodeExchangeTest extends TestCase
{
    private const ISSUER = 'https://idp.test/realms/synthetic';

    private function fakeProvider(array $overrides = []): void
    {
        $options = [];
        $config = dirname(PHP_BINARY).'/extras/ssl/openssl.cnf';
        if (is_file($config)) $options['config'] = $config;
        $key = openssl_pkey_new($options + ['private_key_type' => OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 2048]);
        $this->assertNotFalse($key, 'Synthetic RSA key generation must succeed');
        $rsa = openssl_pkey_get_details($key)['rsa'];
        $token = JWT::encode($overrides + [
            'iss' => self::ISSUER, 'aud' => 'app-test', 'sub' => 'synthetic-subject',
            'nonce' => 'synthetic-nonce', 'iat' => time(), 'exp' => time() + 60,
        ], $key, 'RS256', 'synthetic-key');
        $base64url = fn (string $value) => rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
        Http::swap(new Factory);
        Http::fake([
            self::ISSUER.'/protocol/openid-connect/token' => Http::response(['id_token' => $token, 'refresh_token' => 'synthetic-refresh']),
            self::ISSUER.'/protocol/openid-connect/certs' => Http::response(['keys' => [[
                'kty' => 'RSA', 'alg' => 'RS256', 'kid' => 'synthetic-key',
                'n' => $base64url($rsa['n']), 'e' => $base64url($rsa['e']),
            ]]]),
        ]);
    }

    public function test_public_client_exchanges_a_code_with_pkce_and_no_secret(): void
    {
        $this->fakeProvider();
        $claims = $this->exchange();
        $this->assertSame('synthetic-subject', $claims->sub);
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/token')
            && ! $r->hasHeader('Authorization') && $r['client_id'] === 'app-test'
            && $r['code_verifier'] === 'synthetic-verifier');
    }

    public function test_confidential_client_authenticates_without_changing_the_exchange(): void
    {
        $this->fakeProvider();
        $this->assertSame('synthetic-subject', $this->exchange('synthetic-secret')->sub);
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/token')
            && $r->hasHeader('Authorization', 'Basic '.base64_encode('app-test:synthetic-secret')));
    }

    public function test_claims_from_another_flow_cannot_login(): void
    {
        foreach ([['nonce' => 'other'], ['iss' => 'https://other.test'], ['aud' => 'another-client'],
            ['aud' => ['app-test', 'another-client']], ['azp' => 'another-client'], ['sub' => ''],
            ['exp' => time() - 60], ['iat' => time() - 360]] as $invalid) {
            $this->fakeProvider($invalid);
            try {
                $this->exchange();
                $this->fail('Unexpectedly accepted invalid identity claims.');
            } catch (HttpException $error) {
                $this->assertSame(403, $error->getStatusCode());
            }
        }
    }

    public function test_refresh_is_bound_to_client_subject_nonce_and_original_assurance(): void
    {
        $config = ['issuer' => self::ISSUER, 'client' => 'app-test', 'secret' => 'synthetic-secret'];
        $tokens = ['issuer' => self::ISSUER, 'client' => 'app-test', 'subject' => 'synthetic-subject',
            'nonce' => 'synthetic-nonce', 'acr' => 'synthetic-mfa', 'refresh' => 'synthetic-old-refresh'];
        $this->fakeProvider(['acr' => 'synthetic-mfa']);
        $result = app(KeycloakCodeExchange::class)->refreshWeb($config, $tokens);
        $this->assertSame('synthetic-refresh', $result['refresh']);
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/token')
            && $r['grant_type'] === 'refresh_token' && $r['refresh_token'] === 'synthetic-old-refresh'
            && $r->hasHeader('Authorization', 'Basic '.base64_encode('app-test:synthetic-secret')));
        $this->fakeProvider(['acr' => 'synthetic-mfa', 'nonce' => null]);
        $this->assertSame('synthetic-refresh', app(KeycloakCodeExchange::class)->refreshWeb($config, $tokens)['refresh']);
        foreach ([['sub' => 'another-user'], ['acr' => '1'], ['nonce' => 'another-flow'],
            ['aud' => 'another-client'], ['iat' => time() - 360], ['iss' => 'https://other.test']] as $bad) {
            $this->fakeProvider($bad + ['acr' => 'synthetic-mfa']);
            try {
                app(KeycloakCodeExchange::class)->refreshWeb($config, $tokens);
                $this->fail('Accepted mismatched refreshed identity');
            } catch (HttpException $error) {
                $this->assertSame(403, $error->getStatusCode());
            }
        }
    }

    private function exchange(?string $secret = null): \stdClass
    {
        return app(KeycloakCodeExchange::class)->verify([
            'issuer' => self::ISSUER, 'client' => 'app-test',
            'callback' => 'https://club.test/callback', 'secret' => $secret,
        ], 'synthetic-code', 'synthetic-verifier', 'synthetic-nonce');
    }

    public function test_refresh_cannot_add_change_or_remove_the_signed_social_provider(): void
    {
        $config = ['issuer' => self::ISSUER, 'client' => 'app-test', 'secret' => 'synthetic-secret'];
        $tokens = ['issuer' => self::ISSUER, 'client' => 'app-test', 'subject' => 'synthetic-subject',
            'nonce' => 'synthetic-nonce', 'acr' => '0', 'refresh' => 'synthetic-refresh', 'social_provider' => 'microsoft'];
        $claim = \App\ClubUnio\Services\KeycloakWebSocialLogin::CLAIM;
        $this->fakeProvider(['acr' => '0', $claim => 'microsoft']);
        $this->assertSame('microsoft', app(KeycloakCodeExchange::class)->refreshWeb($config, $tokens)['social_provider']);
        foreach (['google', null, ['microsoft']] as $wrong) {
            $this->fakeProvider(['acr' => '0', $claim => $wrong]);
            try {
                app(KeycloakCodeExchange::class)->refreshWeb($config, $tokens);
                $this->fail('Refreshed social provenance changed');
            } catch (HttpException $error) { $this->assertSame(403, $error->getStatusCode()); }
        }
        $tokens['social_provider'] = null;
        $this->fakeProvider(['acr' => '0', $claim => 'microsoft']);
        try {
            app(KeycloakCodeExchange::class)->refreshWeb($config, $tokens);
            $this->fail('Refresh upgraded a password session to social login');
        } catch (HttpException $error) { $this->assertSame(403, $error->getStatusCode()); }
    }
}
