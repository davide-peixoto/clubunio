<?php

namespace Tests\Feature;

use App\ClubUnio\Models\Tenant;
use App\ClubUnio\Services\BexioConnectionService;
use App\ClubUnio\Services\BexioSandboxFixtureService;
use App\ClubUnio\Services\ContributionBexioAdjustmentClient;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class ContributionBexioAdjustmentClientTest extends TestCase
{
    private Tenant $tenant;

    private ContributionBexioAdjustmentClient $client;

    private string $hash;

    private int $expires;

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'clubunio', 'database.connections' => ['clubunio' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']],
            'clubunio-contribution-adjustments.enabled' => true, 'clubunio-contribution-adjustments.tenant_ids' => [1],
            'clubunio-contribution-adjustments.sandbox_only' => true]);
        DB::purge('clubunio');
        $db = DB::connection('clubunio');
        $db->statement("ATTACH DATABASE ':memory:' AS clubora");
        $db->statement('CREATE TABLE clubora.tenants(id INTEGER PRIMARY KEY,accounting_provider TEXT)');
        $db->table('clubora.tenants')->insert(['id' => 1, 'accounting_provider' => 'bexio']);
        $this->tenant = (new Tenant)->forceFill(['id' => 1]);
        $this->hash = hash('sha256', 'synthetic connection');
        $this->expires = time() + 3600;
        $connection = \Mockery::mock(BexioConnectionService::class);
        $connection->shouldReceive('configuration')->andReturn(['fingerprint' => 'synthetic config']);
        $connection->shouldReceive('connection')->andReturnUsing(fn () => ['fingerprint' => 'synthetic config', 'access_token' => 'synthetic-token', 'expires_at' => $this->expires]);
        $connection->shouldNotReceive('accessToken');
        $this->app->instance(BexioConnectionService::class, $connection);
        $binding = \Mockery::mock(BexioSandboxFixtureService::class);
        $binding->shouldReceive('connectionHash')->andReturn($this->hash);
        $this->app->instance(BexioSandboxFixtureService::class, $binding);
        $this->client = new ContributionBexioAdjustmentClient;
        Http::preventStrayRequests();
    }

    private function denied(callable $action): void
    {
        try {
            $action();
            self::fail('Unsafe provider access accepted');
        } catch (ValidationException $e) {
            self::assertNotEmpty($e->errors());
        }
    }

    private function body(): array
    {
        return ['amount' => '1.000000', 'amount_reserved' => '1.000000', 'amount_open' => '1.000000', 'amount_completed' => '0.000000',
            'unit_id' => 3, 'account_id' => 99, 'tax_id' => 2, 'discount_in_percent' => '0.000000',
            'unit_price' => '230.00', 'text' => 'Synthetic contribution'];
    }

    public function test_read_verifies_sandbox_and_fresh_chf_currency_without_refresh_or_write(): void
    {
        Http::fake(['api.bexio.com/2.0/company_profile' => Http::response([['id' => 1, 'name' => 'SVS Api Test']]),
            'api.bexio.com/2.0/kb_invoice/123' => Http::response(['id' => 123, 'currency_id' => 5]),
            'api.bexio.com/3.0/currencies*' => Http::response([['id' => 5, 'name' => 'CHF']])]);
        self::assertSame(123, $this->client->read($this->tenant, '123', $this->hash)['id']);
        Http::assertSentCount(3);
        Http::assertNotSent(fn ($r) => $r->method() !== 'GET');
        Http::assertSent(fn ($r) => $r->hasHeader('Authorization', 'Bearer synthetic-token') && $r->url() === 'https://api.bexio.com/2.0/kb_invoice/123');
    }

    #[DataProvider('currencies')]
    public function test_unknown_non_chf_or_ambiguous_currency_is_blocked(array $currencies): void
    {
        Http::fake(['api.bexio.com/2.0/company_profile' => Http::response([['id' => 1, 'name' => 'SVS Api Test']]),
            'api.bexio.com/2.0/kb_invoice/123' => Http::response(['id' => 123, 'currency_id' => 5]),
            'api.bexio.com/3.0/currencies*' => Http::response($currencies)]);
        $this->denied(fn () => $this->client->read($this->tenant, '123', $this->hash));
        Http::assertNotSent(fn ($r) => $r->method() !== 'GET');
    }

    public static function currencies(): array
    {
        return [[[]], [[['id' => 5, 'name' => 'USD']]], [[['id' => 6, 'name' => 'CHF']]], [[['id' => 5, 'name' => 'CHF'], ['id' => 5, 'name' => 'CHF']]]];
    }

    #[DataProvider('types')]
    public function test_only_fixed_position_post_with_sandbox_verification(string $type, string $route): void
    {
        Http::fake(['api.bexio.com/2.0/company_profile' => Http::response([['id' => 1, 'name' => 'SVS Api Test']]),
            'api.bexio.com/2.0/kb_invoice/123/'.$route.'/77' => Http::response(['id' => 77])]);
        $body = $this->body();
        if ($type === 'KbPositionArticle') {
            $body['article_id'] = 14;
        }
        $this->client->update($this->tenant, '123', '77', $type, $body, $this->hash);
        Http::assertSentCount(2);
        Http::assertSent(fn ($r) => $r->method() === 'POST' && $r->url() === 'https://api.bexio.com/2.0/kb_invoice/123/'.$route.'/77' && $r->data() === $body);
    }

    public static function types(): array
    {
        return [['KbPositionCustom', 'kb_position_custom'], ['KbPositionArticle', 'kb_position_article']];
    }

    public function test_wrong_sandbox_identity_blocks_every_post(): void
    {
        Http::fake(['api.bexio.com/2.0/company_profile' => Http::response([['id' => 1, 'name' => 'NOT the sandbox']])]);
        try {
            $this->client->update($this->tenant, '123', '77', 'KbPositionCustom', $this->body(), $this->hash);
            self::fail('Wrong identity accepted');
        } catch (\RuntimeException $e) {
            self::assertSame(409, $e->getCode());
        }
        Http::assertSentCount(1);
        Http::assertNotSent(fn ($r) => $r->method() === 'POST');
    }

    public function test_expired_token_and_open_transaction_never_trigger_token_refresh(): void
    {
        $this->expires = time();
        $this->denied(fn () => $this->client->read($this->tenant, '123', $this->hash));
        $this->expires = time() + 3600;
        DB::connection('clubunio')->beginTransaction();
        try {
            $this->denied(fn () => $this->client->update($this->tenant, '123', '77', 'KbPositionCustom', $this->body(), $this->hash));
        } finally {
            DB::connection('clubunio')->rollBack();
        }
        Http::assertNothingSent();
    }

    #[DataProvider('failures')]
    public function test_http_errors_and_redirects_have_exactly_one_post_no_retry(int $status): void
    {
        Http::fake(['api.bexio.com/2.0/company_profile' => Http::response([['id' => 1, 'name' => 'SVS Api Test']]),
            'api.bexio.com/2.0/kb_invoice/123/kb_position_custom/77' => Http::response(['private' => 'never persisted'], $status, ['Location' => 'https://example.invalid'])]);
        $this->denied(fn () => $this->client->update($this->tenant, '123', '77', 'KbPositionCustom', $this->body(), $this->hash));
        Http::assertSentCount(2);
    }

    public static function failures(): array
    {
        return [[302], [401], [422], [429], [500], [504]];
    }

    public function test_transport_timeout_does_not_retry(): void
    {
        $posts = 0;
        Http::fake(function ($r) use (&$posts) {
            if ($r->method() === 'GET') {
                return Http::response([['id' => 1, 'name' => 'SVS Api Test']]);
            }
            $posts++;
            throw new ConnectionException('Synthetic timeout');
        });
        try {
            $this->client->update($this->tenant, '123', '77', 'KbPositionCustom', $this->body(), $this->hash);
            self::fail('Timeout ignored');
        } catch (ConnectionException) {
            self::assertSame(1, $posts);
        }
    }

    public function test_disabled_gate_and_invalid_path_or_extra_financial_fields_never_send(): void
    {
        config(['clubunio-contribution-adjustments.enabled' => false]);
        $this->denied(fn () => $this->client->read($this->tenant, '123', $this->hash));
        config(['clubunio-contribution-adjustments.enabled' => true]);
        $this->denied(fn () => $this->client->update($this->tenant, '../payment', '77', 'KbPositionCustom', $this->body(), $this->hash));
        $this->denied(fn () => $this->client->update($this->tenant, '123', '77', 'KbPositionCustom', array_replace($this->body(), ['amount' => '999']), $this->hash));
        config(['clubunio-contribution-adjustments.sandbox_only' => false]);
        $this->denied(fn () => $this->client->read($this->tenant, '123', $this->hash));
        Http::assertNothingSent();
    }

    #[DataProvider('requiredFields')]
    public function test_incomplete_three_field_or_missing_required_body_is_rejected_before_http(string $field): void
    {
        $body = $this->body();
        unset($body[$field]);
        $this->denied(fn () => $this->client->update($this->tenant, '123', '77', 'KbPositionCustom', $body, $this->hash));
        Http::assertNothingSent();
    }

    public static function requiredFields(): array
    {
        return [['amount'], ['unit_id'], ['account_id'], ['tax_id'], ['discount_in_percent'], ['text'], ['unit_price']];
    }
}
