<?php

namespace Tests\Feature;

use App\ClubUnio\Models\Tenant;
use App\ClubUnio\Services\BexioConnectionService;
use App\ClubUnio\Services\BexioContactClient;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class BexioContactClientTest extends TestCase
{
    private Tenant $tenant;

    private BexioConnectionService $connection;

    private BexioContactClient $client;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        config(['clubunio-bexio-contacts.allow_writes' => false]);
        $this->tenant = (new Tenant)->forceFill(['id' => 17]);
        $this->connection = \Mockery::mock(BexioConnectionService::class);
        $this->connection->shouldReceive('accessToken')->with($this->tenant)->andReturn('synthetic-token');
        $this->client = new BexioContactClient($this->connection);
    }

    private function fails(callable $action, int $code): \RuntimeException
    {
        try {
            $action();
            $this->fail('Expected a closed failure');
        } catch (\RuntimeException $exception) {
            $this->assertSame($code, $exception->getCode());
            $this->assertNull($exception->getPrevious());

            return $exception;
        }
    }

    public function test_read_uses_tenant_auth_and_fixed_origin_with_writes_disabled(): void
    {
        Http::fake(['api.bexio.com/*' => Http::response(['id' => 12, 'nr' => '42'])]);
        $this->assertSame(12, $this->client->get($this->tenant, 12)['id']);
        Http::assertSent(fn ($r) => $r->url() === 'https://api.bexio.com/2.0/contact/12'
            && $r->method() === 'GET' && $r->hasHeader('Authorization', 'Bearer synthetic-token')
            && $r->hasHeader('Accept', 'application/json'));
        Http::assertSentCount(1);
    }

    public function test_only_get_404_returns_null(): void
    {
        Http::fakeSequence()->push(['private' => 'do not expose'], 404)->push([], 403);
        $this->assertNull($this->client->get($this->tenant, 12));
        $this->fails(fn () => $this->client->get($this->tenant, 12), 403);
    }

    public static function failures(): array
    {
        return [[401], [403], [422], [429], [500], [503], [302]];
    }

    #[DataProvider('failures')]
    public function test_read_failures_are_not_absence_and_do_not_leak_bodies(int $status): void
    {
        Http::fake(['*' => Http::response(['mail' => 'private@example.invalid', 'token' => 'private-token'], $status)]);
        $e = $this->fails(fn () => $this->client->get($this->tenant, 12), $status);
        $this->assertStringNotContainsString('private', (string) $e);
        Http::assertSentCount(1);
    }

    public static function invalidContacts(): array
    {
        return [[[]], [['id' => 0]], [['id' => -1]], [['id' => true]],
            [['id' => '12x']], [['id' => 2147483648]], [['id' => 13]], ['not-json']];
    }

    #[DataProvider('invalidContacts')]
    public function test_invalid_or_mismatched_read_identity_is_rejected(mixed $body): void
    {
        Http::fake(['*' => Http::response($body)]);
        $this->fails(fn () => $this->client->get($this->tenant, 12), 502);
    }

    public function test_float_json_id_is_not_accepted_as_an_integer_identity(): void
    {
        Http::fake(['*' => Http::response('{"id":12.0}', 200, ['Content-Type' => 'application/json'])]);
        $this->fails(fn () => $this->client->get($this->tenant, 12), 502);
    }

    public function test_search_checks_both_exact_forms_and_filters_partial_matches(): void
    {
        Http::fakeSequence()
            ->push([['id' => 11, 'nr' => '420'], ['id' => 12, 'nr' => '000042']])
            ->push([['id' => 12, 'nr' => '000042']]);
        $this->assertSame(12, $this->client->findByNumber($this->tenant, ' 000042 ')['id']);
        $requests = Http::recorded()->pluck(0);
        $this->assertSame([['field' => 'nr', 'value' => '42', 'criteria' => '=']], $requests[0]->data());
        $this->assertSame([['field' => 'nr', 'value' => '000042', 'criteria' => '=']], $requests[1]->data());
        Http::assertSent(fn ($r) => $r->method() === 'POST'
            && str_starts_with($r->url(), 'https://api.bexio.com/2.0/contact/search?'));
        Http::assertSentCount(2);
    }

    public function test_search_ambiguity_across_equivalent_forms_throws(): void
    {
        Http::fakeSequence()->push([['id' => 11, 'nr' => '42']])->push([['id' => 12, 'nr' => '000042']]);
        $this->fails(fn () => $this->client->findByNumber($this->tenant, '42'), 409);
    }

    public function test_empty_search_is_null_but_search_404_is_not(): void
    {
        Http::fakeSequence()->push([])->push([])->push([], 404);
        $this->assertNull($this->client->findByNumber($this->tenant, '42'));
        $this->fails(fn () => $this->client->findByNumber($this->tenant, '42'), 404);
    }

    public function test_search_paginates_before_concluding_uniqueness(): void
    {
        $rows = array_map(fn ($id) => ['id' => $id, 'nr' => '42'], range(1, 500));
        // Nonmatching rows may still be returned by a provider with permissive comparison.
        $rows = array_map(fn ($row) => array_replace($row, ['nr' => '420']), $rows);
        Http::fakeSequence()->push($rows)->push([['id' => 501, 'nr' => '42']])->push([]);
        $this->assertSame(501, $this->client->findByNumber($this->tenant, '42')['id']);
        Http::assertSent(fn ($r) => str_contains($r->url(), 'offset=500'));
        Http::assertSentCount(3);
    }

    public function test_invalid_number_and_input_id_never_reach_provider(): void
    {
        Http::fake();
        foreach (['', '0', '42%', '42 OR 1', '-1'] as $nr) {
            $this->fails(fn () => $this->client->findByNumber($this->tenant, $nr), 422);
        }
        $this->fails(fn () => $this->client->get($this->tenant, 0), 502);
        Http::assertNothingSent();
    }

    public function test_writes_are_disabled_by_default_before_authentication(): void
    {
        config(['clubunio-bexio-contacts' => []]);
        $connection = \Mockery::mock(BexioConnectionService::class);
        $connection->shouldNotReceive('accessToken');
        $client = new BexioContactClient($connection);
        Http::fake();
        $this->fails(fn () => $client->create($this->tenant, []), 403);
        $this->fails(fn () => $client->update($this->tenant, 12, []), 403);
        Http::assertNothingSent();
    }

    public function test_create_and_update_use_post_and_pass_the_callers_merged_payload(): void
    {
        config(['clubunio-bexio-contacts.allow_writes' => true]);
        $payload = ['name_1' => 'Synthetic', 'remarks' => 'Parent-preserved', 'contact_group_ids' => '7'];
        Http::fakeSequence()->push(['id' => 12], 201)->push(['id' => '12']);
        $this->assertSame(12, $this->client->create($this->tenant, $payload)['id']);
        $this->assertSame('12', $this->client->update($this->tenant, 12, $payload)['id']);
        Http::assertSent(fn ($r) => $r->method() === 'POST' && $r->url() === 'https://api.bexio.com/2.0/contact/12'
            && $r->data() === $payload);
        Http::assertSentCount(2);
    }

    #[DataProvider('failures')]
    public function test_write_failure_is_never_retried(int $status): void
    {
        config(['clubunio-bexio-contacts.allow_writes' => true]);
        Http::fake(['*' => Http::response(['error' => 'private'], $status)]);
        $this->fails(fn () => $this->client->create($this->tenant, ['mail' => 'fixture@example.invalid']), $status);
        Http::assertSentCount(1);
    }

    public function test_write_ids_are_validated_including_update_identity(): void
    {
        config(['clubunio-bexio-contacts.allow_writes' => true]);
        Http::fakeSequence()->push(['id' => 0])->push(['id' => 13])->push([], 404);
        $this->fails(fn () => $this->client->create($this->tenant, []), 502);
        $this->fails(fn () => $this->client->update($this->tenant, 12, []), 502);
        $this->fails(fn () => $this->client->update($this->tenant, 12, []), 404);
    }

    public function test_transport_exceptions_do_not_expose_tokens_or_pii_or_retry_writes(): void
    {
        config(['clubunio-bexio-contacts.allow_writes' => true]);
        $calls = 0;
        Http::fake(function () use (&$calls) {
            $calls++;
            throw new ConnectionException('synthetic-token private@example.invalid');
        });
        $e = $this->fails(fn () => $this->client->create($this->tenant, []), 502);
        $this->assertStringNotContainsString('synthetic-token', (string) $e);
        $this->assertStringNotContainsString('private@example.invalid', (string) $e);
        $this->assertSame(1, $calls);
    }

    public function test_auth_exceptions_are_sanitized(): void
    {
        $connection = \Mockery::mock(BexioConnectionService::class);
        $connection->shouldReceive('accessToken')->once()->with($this->tenant)
            ->andThrow(new \RuntimeException('private-token', 401));
        Http::fake();
        $e = $this->fails(fn () => (new BexioContactClient($connection))->get($this->tenant, 12), 401);
        $this->assertStringNotContainsString('private-token', (string) $e);
        Http::assertNothingSent();
    }

    public function test_countries_are_read_ungated_with_provider_iso_field_and_tenant_auth(): void
    {
        $other = (new Tenant)->forceFill(['id' => 18]);
        $this->connection->shouldReceive('accessToken')->with($other)->once()->andReturn('other-token');
        Http::fake(['*' => Http::response([['id' => 91, 'iso3166_alpha2' => 'CH', 'name_short' => 'not-used']])]);
        $this->assertSame('CH', $this->client->countries($this->tenant)[0]['iso3166_alpha2']);
        $this->client->countries($other);
        Http::assertSent(fn ($r) => $r->method() === 'GET'
            && str_starts_with($r->url(), 'https://api.bexio.com/2.0/country?')
            && $r->hasHeader('Authorization', 'Bearer other-token'));
    }

    public function test_countries_reject_malformed_list_and_ids(): void
    {
        Http::fakeSequence()->push(['error' => 'private'])->push([['id' => 0]])->push('not-json');
        for ($i = 0; $i < 3; $i++) {
            $this->fails(fn () => $this->client->countries($this->tenant), 502);
        }
    }

    public function test_country_catalog_paginates_without_reusing_another_tenants_catalog(): void
    {
        $rows = array_map(fn ($id) => ['id' => $id, 'iso3166_alpha2' => 'XX'], range(1, 500));
        Http::fakeSequence()->push($rows)->push([['id' => 501, 'iso3166_alpha2' => 'CH']]);
        $countries = $this->client->countries($this->tenant);
        $this->assertCount(501, $countries);
        $this->assertSame(501, $countries[500]['id']);
        Http::assertSent(fn ($r) => str_contains($r->url(), 'offset=500'));
        Http::assertSentCount(2);
    }

    public function test_transport_has_bounded_timeouts_and_disables_redirects(): void
    {
        Http::fake(['*' => Http::response(['id' => 12])]);
        $checked = false;
        Http::globalMiddleware(function ($handler) use (&$checked) {
            return function ($request, $options) use ($handler, &$checked) {
                $checked = true;
                $this->assertSame(5, $options['connect_timeout']);
                $this->assertSame(25, $options['timeout']);
                $this->assertFalse($options['allow_redirects']);

                return $handler($request, $options);
            };
        });
        $this->client->get($this->tenant, 12);
        $this->assertTrue($checked);
    }
}
