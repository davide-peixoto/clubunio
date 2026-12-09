<?php

namespace Tests\Feature;

use App\ClubUnio\Services\KeycloakMigrationGateway;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

final class KeycloakApplicantGatewayTest extends TestCase
{
    private const USERS = 'https://keycloak.test/admin/realms/test/users';
    private const TOKEN = 'https://keycloak.test/realms/test/protocol/openid-connect/token';
    private const ID = '12345678-1234-1234-1234-123456789abc';
    private const EMAIL = 'applicant@example.invalid';

    protected function setUp(): void
    {
        parent::setUp();
        config(['clubunio-verein-oidc.issuer' => 'https://keycloak.test/realms/test',
            'clubunio-keycloak-migration.client' => 'synthetic-service',
            'clubunio-keycloak-migration.secret' => 'synthetic-secret',
            'clubunio-registration-onboarding.origin' => 'https://club.test',
            'clubunio-registration-onboarding.client' => 'synthetic-club',
            'clubunio-languages.enabled' => ['de' => 'Deutsch', 'en' => 'English']]);
        Http::preventStrayRequests();
    }

    public static function languages(): array
    {
        return [['de'], ['en']];
    }

    #[DataProvider('languages')]
    public function test_new_applicant_has_only_safe_names_locale_and_setup_actions(string $locale): void
    {
        Http::fake([self::TOKEN => Http::response(['access_token' => 'synthetic']),
            self::USERS.'?*' => Http::response([]),
            self::USERS => Http::response(null, 201, ['Location' => self::USERS.'/'.self::ID])]);
        $subject = app(KeycloakMigrationGateway::class)->createApplicant(self::EMAIL, [
            'firstName' => 'Ana', 'lastName' => 'Silva', 'enabled' => false,
            'attributes' => ['admin' => ['true']], 'credentials' => [['value' => 'unsafe']],
        ], $locale);
        $this->assertSame(self::ID, $subject);
        Http::assertSent(fn ($r) => $r->method() === 'GET' && $r->url() === self::USERS.'?email=applicant%40example.invalid&exact=true');
        Http::assertSent(fn ($r) => $r->method() === 'POST' && $r->url() === self::USERS && $r->data() === [
            'username' => self::EMAIL, 'email' => self::EMAIL, 'enabled' => true, 'emailVerified' => false,
            'requiredActions' => ['VERIFY_EMAIL', 'UPDATE_PASSWORD', 'CONFIGURE_TOTP'],
            'attributes' => ['locale' => [$locale]], 'firstName' => 'Ana', 'lastName' => 'Silva',
        ]);
        Http::assertSentCount(3);
    }

    public static function conflicts(): array
    {
        return ['enabled identity' => [[['id' => self::ID, 'enabled' => true]], 2],
            'disabled identity' => [[['id' => self::ID, 'enabled' => false]], 2],
            'ambiguous identities' => [[['id' => self::ID], ['id' => 'other']], 2],
            'malformed response' => [null, 2], 'creation race' => [[], 3]];
    }

    #[DataProvider('conflicts')]
    public function test_existing_identity_or_creation_race_is_never_adopted(?array $existing, int $requests): void
    {
        Http::fake([self::TOKEN => Http::response(['access_token' => 'synthetic']),
            self::USERS.'?*' => Http::response($existing), self::USERS => Http::response(null, 409)]);
        $this->assertNull(app(KeycloakMigrationGateway::class)->createApplicant(self::EMAIL, [], 'de'));
        Http::assertSentCount($requests);
        Http::assertNotSent(fn ($r) => $r->method() === 'PUT');
    }

    public static function locations(): array
    {
        return [['https://foreign.test/users/'.self::ID], [self::USERS.'/not-a-uuid'],
            [self::USERS.'/'.self::ID.'?extra=1'], [self::USERS.'/'.self::ID.'/'],
            [self::USERS.'/------------------------------------']];
    }

    #[DataProvider('locations')]
    public function test_created_subject_requires_exact_admin_location_and_uuid(string $location): void
    {
        Http::fake([self::TOKEN => Http::response(['access_token' => 'synthetic']),
            self::USERS.'?*' => Http::response([]),
            self::USERS => Http::response(null, 201, ['Location' => $location])]);
        $this->expectException(RuntimeException::class);
        app(KeycloakMigrationGateway::class)->createApplicant(self::EMAIL, [], 'en');
    }

    #[DataProvider('languages')]
    public function test_invitation_pins_configured_client_redirect_and_preserves_profile(string $locale): void
    {
        Http::fake([self::TOKEN => Http::response(['access_token' => 'synthetic']),
            self::USERS.'/'.self::ID => Http::response(['id' => self::ID, 'email' => self::EMAIL,
                'enabled' => true, 'emailVerified' => false, 'attributes' => ['locale' => ['de'], 'other' => ['preserved']]]),
            self::USERS.'/'.self::ID.'/execute-actions-email?*' => Http::response(null, 204)]);
        app(KeycloakMigrationGateway::class)->inviteApplicant(self::ID, self::EMAIL, $locale);
        Http::assertSent(function ($r) {
            parse_str(parse_url($r->url(), PHP_URL_QUERY) ?? '', $query);
            return $r->method() === 'PUT' && parse_url($r->url(), PHP_URL_PATH) === '/admin/realms/test/users/'.self::ID.'/execute-actions-email'
                && $query === ['lifespan' => '604800', 'client_id' => 'synthetic-club',
                    'redirect_uri' => 'https://club.test/vereinslogin/oidc/start']
                && $r->data() === ['VERIFY_EMAIL', 'UPDATE_PASSWORD', 'CONFIGURE_TOTP'];
        });
        Http::assertSentCount(3);
    }

    public function test_verified_recipient_does_not_repeat_email_verification(): void
    {
        Http::fake([self::TOKEN => Http::response(['access_token' => 'synthetic']),
            self::USERS.'/'.self::ID => Http::response(['id' => self::ID, 'email' => self::EMAIL, 'enabled' => true, 'emailVerified' => true]),
            self::USERS.'/'.self::ID.'/execute-actions-email?*' => Http::response(null, 204)]);
        app(KeycloakMigrationGateway::class)->inviteApplicant(self::ID, self::EMAIL, 'de');
        Http::assertSent(fn ($r) => $r->method() === 'PUT' && $r->data() === ['UPDATE_PASSWORD', 'CONFIGURE_TOTP']);
    }

    public static function unsafeRecipients(): array
    {
        return [[['enabled' => false]], [['enabled' => null]], [['enabled' => 'true']],
            [['id' => 'changed']], [['email' => 'changed@example.invalid']]];
    }

    #[DataProvider('unsafeRecipients')]
    public function test_applicant_and_migration_operations_reject_disabled_or_changed_recipients(array $change): void
    {
        foreach (['inviteApplicant', 'invite', 'refreshNames'] as $method) {
            Http::fake([self::TOKEN => Http::response(['access_token' => 'synthetic']),
                self::USERS.'/'.self::ID => Http::response(array_replace([
                    'id' => self::ID, 'email' => self::EMAIL, 'enabled' => true,
                ], $change))]);
            try {
                app(KeycloakMigrationGateway::class)->{$method}(self::ID, self::EMAIL, $method === 'inviteApplicant' ? 'en' : ['lastName' => 'Name']);
                $this->fail('Unsafe recipient accepted.');
            } catch (RuntimeException $error) {
                $this->assertSame('Keycloak recipient changed.', $error->getMessage());
            }
            Http::assertNotSent(fn ($r) => $r->method() === 'PUT');
        }
    }

    public static function invalidConfiguration(): array
    {
        $cases = [];
        foreach (['http://club.test', 'https://user:pass@club.test', 'https://club.test/',
            'https://club.test/path', 'https://club.test?next=evil', 'https://club.test#fragment',
            'https://club.test:8443', 'https://club.test\\@evil.test', '', null] as $origin) {
            $cases[] = ['clubunio-registration-onboarding.origin', $origin];
        }
        foreach (['', null, "client\r\nInjected", 'client&redirect_uri=https://evil.test'] as $client) {
            $cases[] = ['clubunio-registration-onboarding.client', $client];
        }
        foreach (['http://keycloak.test/realms/test', 'https://user:pass@keycloak.test/realms/test',
            'https://keycloak.test/realms/test?extra=1', null] as $issuer) {
            $cases[] = ['clubunio-verein-oidc.issuer', $issuer];
        }
        return $cases;
    }

    #[DataProvider('invalidConfiguration')]
    public function test_bad_configuration_fails_before_any_http_request(string $key, mixed $value): void
    {
        config([$key => $value]);
        $this->assertNoHttpFailure(fn () => app(KeycloakMigrationGateway::class)->createApplicant(self::EMAIL, [], 'de'));
        $this->assertNoHttpFailure(fn () => app(KeycloakMigrationGateway::class)->inviteApplicant(self::ID, self::EMAIL, 'en'));
    }

    public function test_invalid_locale_email_or_subject_fails_before_any_http_request(): void
    {
        $gateway = app(KeycloakMigrationGateway::class);
        $this->assertNoHttpFailure(fn () => $gateway->createApplicant(self::EMAIL, [], 'fr'));
        $this->assertNoHttpFailure(fn () => $gateway->inviteApplicant(self::ID, self::EMAIL, 'fr'));
        $this->assertNoHttpFailure(fn () => $gateway->createApplicant('Invalid Email', [], 'en'));
        $this->assertNoHttpFailure(fn () => $gateway->inviteApplicant(self::ID, ' Applicant@example.invalid ', 'en'));
        $this->assertNoHttpFailure(fn () => $gateway->inviteApplicant('../users', self::EMAIL, 'en'));
    }

    public function test_invitation_failure_is_not_reported_as_success(): void
    {
        Http::fake([self::TOKEN => Http::response(['access_token' => 'synthetic']),
            self::USERS.'/'.self::ID => Http::response(['id' => self::ID, 'email' => self::EMAIL, 'enabled' => true]),
            self::USERS.'/'.self::ID.'/execute-actions-email?*' => Http::response(null, 500)]);
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Keycloak applicant invitation failed.');
        app(KeycloakMigrationGateway::class)->inviteApplicant(self::ID, self::EMAIL, 'en');
    }

    private function assertNoHttpFailure(callable $operation): void
    {
        Http::fake();
        try {
            $operation();
            $this->fail('Unsafe input accepted.');
        } catch (RuntimeException) {
            Http::assertNothingSent();
        }
    }
}
