<?php

namespace Tests\Feature;

use App\ClubUnio\Assistant\{AssistantBexioCompanyClient, AssistantBexioEnvironment};
use App\ClubUnio\Models\Tenant;
use App\ClubUnio\Services\BexioSandboxFixtureService;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\{DB, Http};
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class AssistantBexioProductionTest extends TestCase
{
    private string $binding;
    private array $profile;
    private Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->binding = str_repeat('a', 64);
        $this->profile = ['id' => 1, 'name' => 'Synthetic approved production company', 'address' => ['city' => 'Synthetic', 'postcode' => '0000']];
        $this->tenant = (new Tenant)->forceFill(['id' => 12]);
        config(['app.url' => 'https://app.clubunio.com', 'clubunio-assistant-bexio.production_enabled' => true,
            'clubunio-assistant-bexio.production_companies' => [12 => ['connection_hash' => $this->binding,
                'profile_sha256' => AssistantBexioCompanyClient::profileHash($this->profile)]]]);
        DB::shouldReceive('connection')->with('clubunio')->andReturn(new Connection(null, 'clubunio_prod', '', ['driver' => 'pgsql']));
        $this->mock(BexioSandboxFixtureService::class)->shouldReceive('connectionHash')->andReturnUsing(fn () => $this->binding);
    }

    public function test_release_flag_and_per_club_pin_are_both_required(): void
    {
        $guard = app(AssistantBexioEnvironment::class);
        self::assertTrue($guard->allows($this->tenant));
        self::assertFalse($guard->allows((new Tenant)->forceFill(['id' => 13])));
        config(['clubunio-assistant-bexio.production_enabled' => false]);
        self::assertFalse($guard->enabled());
        self::assertFalse($guard->allows($this->tenant));
        Http::assertNothingSent();
    }

    public function test_approved_profile_is_checked_before_one_invoice_draft_post(): void
    {
        Http::fake(['api.bexio.com/2.0/company_profile' => Http::response([$this->profile]),
            'api.bexio.com/2.0/kb_invoice' => Http::response(['id' => 99], 201)]);
        $client = app(AssistantBexioEnvironment::class)->client($this->tenant);
        self::assertInstanceOf(AssistantBexioCompanyClient::class, $client);
        self::assertSame('accepted', $client->send('synthetic-token', 'invoice', ['contact_id' => 40])['state']);
        Http::assertSentCount(2);
        Http::assertSent(fn ($r) => $r->method() === 'POST' && $r->url() === 'https://api.bexio.com/2.0/kb_invoice');
    }

    public function test_changed_company_with_same_profile_id_never_posts(): void
    {
        $changed = $this->profile; $changed['name'] = 'Other company';
        Http::fake(['api.bexio.com/2.0/company_profile' => Http::response([$changed])]);
        try {
            app(AssistantBexioEnvironment::class)->client($this->tenant)->send('synthetic-token', 'invoice', ['contact_id' => 40]);
            self::fail('Unapproved company was accepted');
        } catch (HttpException $e) {
            self::assertSame(409, $e->getStatusCode());
        }
        Http::assertSentCount(1);
        Http::assertNotSent(fn ($r) => $r->method() === 'POST');
    }

    public function test_reauthorization_after_client_creation_blocks_before_http(): void
    {
        $client = app(AssistantBexioEnvironment::class)->client($this->tenant);
        $this->binding = str_repeat('b', 64);
        self::assertFalse(app(AssistantBexioEnvironment::class)->allows($this->tenant));
        try {
            $client->send('synthetic-token', 'invoice', ['contact_id' => 40]);
            self::fail('Changed connection was accepted');
        } catch (HttpException $e) {
            self::assertSame(409, $e->getStatusCode());
        }
        Http::assertNothingSent();
    }

    public function test_expenses_and_uploads_are_not_enabled_by_invoice_release(): void
    {
        foreach (['expense', 'upload'] as $kind) {
            try {
                app(AssistantBexioEnvironment::class)->client($this->tenant)->send('synthetic-token', $kind);
                self::fail('Non-invoice transport was accepted');
            } catch (HttpException $e) {
                self::assertSame(403, $e->getStatusCode());
            }
        }
        Http::assertNothingSent();
    }

    public function test_profile_hash_ignores_object_key_order_but_preserves_all_values(): void
    {
        $reordered = ['address' => ['postcode' => '0000', 'city' => 'Synthetic'], 'name' => $this->profile['name'], 'id' => 1];
        self::assertSame(AssistantBexioCompanyClient::profileHash($this->profile), AssistantBexioCompanyClient::profileHash($reordered));
        $reordered['address']['city'] = 'Changed';
        self::assertNotSame(AssistantBexioCompanyClient::profileHash($this->profile), AssistantBexioCompanyClient::profileHash($reordered));
    }

    public function test_sandbox_contact_and_article_creation_are_forbidden_in_production_client(): void
    {
        $client = app(AssistantBexioEnvironment::class)->client($this->tenant);
        foreach ([fn () => $client->createTestRecipient('synthetic-token', 1, 'synthetic'),
            fn () => $client->createTestArticle('synthetic-token', []),
            fn () => $client->invoiceAction('synthetic-token', '1', 'issue'),
            fn () => $client->invoiceAction('synthetic-token', '1', 'cancel'),
            fn () => $client->financialAction('synthetic-token', 'invoice', '1', 'payment_full', 1000, 1, '2026-12-07', 'synthetic')
        ] as $create) {
            try { $create(); self::fail('Sandbox write was accepted'); }
            catch (HttpException $e) { self::assertSame(403, $e->getStatusCode()); }
        }
        Http::assertNothingSent();
    }
}
