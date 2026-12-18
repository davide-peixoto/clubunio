<?php

namespace Tests\Feature;

use App\ClubUnio\Mobile\{MalwareScanner, MobileExpenseOcr, MobileExpenseOcrProvenance, OpenAiExpenseOcrProvider, OpenAiExpenseOcrWork};
use App\ClubUnio\Models\{Account, Tenant};
use App\ClubUnio\Services\{ExpenseService, MemberAccessService, OpenAiModels, TenantAiGateway};
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Crypt, DB, Http};
use Illuminate\Support\Str;
use Mockery;
use Tests\TestCase;

class OpenAiExpenseOcrWorkTest extends TestCase
{
    private $db;
    private Account $actor;
    private Tenant $tenant;
    private string $receipt;
    private string $session;
    private bool $access = true;
    private string $bytes;
    private int $responseAttempts = 0;

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.connections.clubunio' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''],
            'clubunio-tenant-ai.enabled' => true, 'clubunio-mobile.native_expenses_enabled' => true,
            'clubunio-expense-ocr.provider' => 'openai', 'clubunio-expense-ocr.openai_enabled' => true,
            'clubunio-expense-ocr.dispatch_after_response' => false, 'clubunio-expense-provenance.enabled' => true,
            'clubunio-security.enabled' => false, 'clubunio-role-mfa.enabled' => false]);
        DB::purge('clubunio'); $this->db = DB::connection('clubunio');
        $this->db->statement("ATTACH DATABASE ':memory:' AS clubora");
        $this->db->unprepared(<<<'SQL'
CREATE TABLE clubora.tenants(id integer PRIMARY KEY,slug text);
CREATE TABLE clubora.accounts(id integer PRIMARY KEY,active boolean,api_only boolean);
CREATE TABLE clubora.mobile_sessions(id text PRIMARY KEY,account_id integer,token_hash text,expires_at text,revoked_at text,security_stamp text);
CREATE TABLE clubora.mobile_expense_receipts(id text PRIMARY KEY,tenant_id integer,account_id integer,state text,revision integer,bytes_encrypted text,sha256 text,byte_count integer,mime_type text,expires_at text,scanner_version text,scanned_at text);
CREATE TABLE clubora.mobile_ai_work(id text PRIMARY KEY,tenant_id integer,account_id integer,request_key text,fingerprint text,provider text,operation text,state text,revision integer,reserved_microusd integer,actual_microusd integer,model text,result_encrypted text,input_tokens integer,output_tokens integer,created_at text DEFAULT CURRENT_TIMESTAMP,UNIQUE(tenant_id,account_id,request_key));
CREATE TABLE clubora.tenant_ai_connections(tenant_id integer PRIMARY KEY,project_id text,encrypted_key text,key_hash text,mode text,enabled boolean,privacy_reviewed boolean,verified_fingerprint text,revision integer,monthly_limit_microusd integer);
CREATE TABLE clubora.tenant_ai_usage(id text PRIMARY KEY,tenant_id integer,task text,mode text,project_id text,model text,reserved_microusd integer,actual_microusd integer,state text DEFAULT 'running',input_tokens integer,output_tokens integer,search_calls integer,error_code text,created_at text DEFAULT CURRENT_TIMESTAMP);
SQL);
        $this->db->table('clubora.tenants')->insert(['id' => 1, 'slug' => 'synthetic-club']);
        $this->db->table('clubora.accounts')->insert(['id' => 10, 'active' => true, 'api_only' => false]);
        $this->actor = Account::find(10); $this->tenant = Tenant::find(1);
        $key = 'sk-synthetic-fixture-not-a-real-key'; $project = 'proj_synthetic_fixture'; $hash = hash('sha256', $key);
        $this->db->table('clubora.tenant_ai_connections')->insert(['tenant_id' => 1, 'project_id' => $project, 'encrypted_key' => Crypt::encryptString($key),
            'key_hash' => $hash, 'mode' => 'own', 'enabled' => true, 'privacy_reviewed' => true,
            'verified_fingerprint' => hash('sha256', $project.'|'.$hash), 'revision' => 1, 'monthly_limit_microusd' => 1_000_000]);
        $this->session = (string) Str::uuid(); $secret = str_repeat('a',64);
        $this->db->table('clubora.mobile_sessions')->insert(['id' => $this->session, 'account_id' => 10, 'token_hash' => hash('sha256', $secret), 'expires_at' => now()->addDay()->toIso8601String()]);
        $request = Request::create('/synthetic-ocr', 'POST', server: ['HTTP_AUTHORIZATION' => 'Bearer '.$this->session.'.'.$secret, 'HTTP_X_CLUBUNIO_MOBILE_FEATURES' => 'expense-ocr-v1,expense-ocr-v2']);
        $request->attributes->set('mobile.session', $this->db->table('clubora.mobile_sessions')->first());
        app()->instance('request', $request);
        $access = Mockery::mock(MemberAccessService::class); $access->shouldReceive('canEnter')->andReturnUsing(fn () => $this->access); app()->instance(MemberAccessService::class, $access);
        $expense = Mockery::mock(ExpenseService::class); $expense->shouldReceive('portalAllowed')->andReturnUsing(fn () => $this->access); app()->instance(ExpenseService::class, $expense);
        app()->instance(MalwareScanner::class, new class implements MalwareScanner { public function scan(string $bytes): array { return ['clean' => true, 'version' => 'synthetic-scanner']; } });
        $pdf = new \FPDF; $pdf->AddPage(); $pdf->SetFont('Helvetica','',12); $pdf->Cell(40,10,'CHF 50.00 synthetic receipt'); $pdf->AddPage(); $pdf->Cell(40,10,'Ignored second page'); $this->bytes = $pdf->Output('S');
        $this->receipt = (string) Str::uuid();
        $this->db->table('clubora.mobile_expense_receipts')->insert(['id' => $this->receipt, 'tenant_id' => 1, 'account_id' => 10, 'state' => 'clean', 'revision' => 1,
            'bytes_encrypted' => Crypt::encryptString($this->bytes), 'sha256' => hash('sha256', $this->bytes), 'byte_count' => strlen($this->bytes), 'mime_type' => 'application/pdf',
            'expires_at' => now()->addDay()->toIso8601String(), 'scanner_version' => 'synthetic-scanner', 'scanned_at' => now()->toIso8601String()]);
        Http::preventStrayRequests(); $this->fake();
    }

    protected function tearDown(): void { DB::purge('clubunio'); parent::tearDown(); }

    private function body(array $override = []): array
    {
        $value = $override + ['amount' => '50.00', 'currency' => 'CHF', 'description' => 'Synthetic referee', 'opponent' => 'Club B', 'date' => '2026-12-07', 'sfv_match_id' => 144128, 'confidence' => .9];
        return ['status' => 'completed', 'model' => OpenAiExpenseOcrProvider::MODEL, 'usage' => ['input_tokens' => 100, 'output_tokens' => 50],
            'output' => [['type' => 'message', 'role' => 'assistant', 'content' => [['type' => 'output_text', 'text' => json_encode($value)]]]]];
    }

    private function fake(?callable $response = null): void
    {
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::preventStrayRequests();
        Http::fake(function ($request) use ($response) {
            if ($request->method() === 'POST' && $request->url() === 'https://api.openai.com/v1/files') return Http::response(['id' => 'file_fixture']);
            if ($request->method() === 'DELETE' && $request->url() === 'https://api.openai.com/v1/files/file_fixture') return Http::response(['deleted' => true]);
            if ($request->method() === 'POST' && $request->url() === 'https://api.openai.com/v1/responses') { $this->responseAttempts++; return $response ? $response($request) : Http::response($this->body()); }
            throw new \LogicException('Unexpected provider URL');
        });
    }

    private function input(?string $key = null): array { return ['request_key' => $key ?? (string) Str::uuid(), 'draft_revision' => 1, 'consent' => true]; }
    private function enqueue(?array $input = null): array { return app(MobileExpenseOcr::class)->execute($this->actor, $this->tenant, $this->receipt, $input ?? $this->input()); }
    private function work(): object { return $this->db->table('clubora.mobile_ai_work')->sole(); }

    public function test_enqueue_is_immediate_then_one_paid_attempt_uses_central_project_budget_and_source_provenance(): void
    {
        $input = $this->input(); $this->assertSame('pending', $this->enqueue($input)['state']); Http::assertNothingSent();
        $work = $this->work(); $this->assertSame(0, $work->reserved_microusd);
        $this->assertSame('pending', $this->enqueue($input)['state']);
        app(OpenAiExpenseOcrWork::class)->process($work->id);
        app(OpenAiExpenseOcrWork::class)->process($work->id);
        $result = $this->enqueue($input);
        $this->assertSame('succeeded', $result['state']); $this->assertSame(50, $result['suggestion']['Betrag']);
        $this->assertNull($result['suggestion']['Gegner']);
        $provider = app(OpenAiExpenseOcrProvider::class);
        $this->assertSame('referee', $provider->suggestion($this->body(['description' => 'Schiedsrichter Spesen Quittung']))['suggestion']['match_category']);
        $this->assertNull($provider->suggestion($this->body(['description' => 'Schiedsrichter Spesen Quittung', 'sfv_match_id' => null]))['suggestion']['match_category']);
        $fixture = $provider->suggestion($this->body(['description' => 'Schiedsrichter Spesen Quittung · Club B - Club A', 'game_type' => 'M']));
        $this->assertSame(['opponent' => 'Club B', 'game_type' => 'M'], $fixture['suggestion']['fixture_hint']);
        $this->assertNull($result['suggestion']['Spieltyp']);
        $this->assertNull($result['suggestion']['SpesenTypID']);
        $this->assertSame(['provider' => 'openai', 'model' => OpenAiExpenseOcrProvider::MODEL, 'pages' => 1, 'schema' => OpenAiExpenseOcrProvider::SCHEMA, 'mode' => 'own'], $result['meta']);
        $this->assertSame(hash('sha256', $this->bytes), $result['provenance']['source_sha256']);
        $usage = $this->db->table('clubora.tenant_ai_usage')->sole();
        $this->assertSame($work->id, $usage->id); $this->assertSame('expense', $usage->task); $this->assertSame('completed', $usage->state);
        $this->assertSame(OpenAiModels::cost(OpenAiExpenseOcrProvider::MODEL, 100, 50), $usage->actual_microusd);
        $this->assertSame($usage->actual_microusd, $this->work()->actual_microusd);
        Http::assertSentCount(3);
        Http::assertSent(fn ($r) => $r->url() === 'https://api.openai.com/v1/responses' && $r->hasHeader('X-Client-Request-Id', $work->id)
            && $r->hasHeader('OpenAI-Project', 'proj_synthetic_fixture') && $r['store'] === false && $r['input'][0]['content'][1]['file_id'] === 'file_fixture'
            && str_contains($r['input'][0]['content'][0]['text'], 'YYYY-MM-DD')
            && str_contains($r['input'][0]['content'][0]['text'], 'printed match number')
            && in_array('game_type', $r['text']['format']['schema']['required'], true)
            && $r['text']['format']['schema']['properties']['date']['pattern'] === '^[0-9]{4}-[0-9]{2}-[0-9]{2}$');
        $claim = app(MobileExpenseOcrProvenance::class)->claim($this->actor, $this->tenant, ['receipt_token' => $this->receipt, 'receipt_revision' => 1,
            'ocr_source_revision' => 1, 'ocr_work_id' => $work->id, 'ai_suggested_amount' => '50.00']);
        $this->assertSame('50.0000', $claim['suggested_amount']);
    }

    public function test_timeout_is_attention_and_retries_never_repeat_a_paid_call_or_reservation(): void
    {
        $this->fake(fn () => throw new ConnectionException('Synthetic timeout'));
        $input = $this->input(); $this->enqueue($input); $id = $this->work()->id;
        app(OpenAiExpenseOcrWork::class)->process($id);
        $this->assertSame('attention', $this->work()->state);
        $this->assertSame('attention', $this->db->table('clubora.tenant_ai_usage')->value('state'));
        app(OpenAiExpenseOcrWork::class)->process($id);
        try { $this->enqueue($input); $this->fail('Uncertain work must not restart'); } catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e) { $this->assertSame(409, $e->getStatusCode()); }
        Http::assertSentCount(2); $this->assertSame(1, $this->responseAttempts); $this->assertSame(1, $this->db->table('clubora.tenant_ai_usage')->count());
    }

    public function test_old_client_and_missing_consent_make_no_provider_calls_or_work_rows(): void
    {
        request()->headers->set('X-ClubUnio-Mobile-Features', 'expense-ocr-v1');
        $this->assertFalse(app(MobileExpenseOcr::class)->available($this->tenant));
        try { $this->enqueue(); $this->fail('Old client accepted'); } catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e) { $this->assertSame(503, $e->getStatusCode()); }
        request()->headers->set('X-ClubUnio-Mobile-Features', 'expense-ocr-v2');
        try { $this->enqueue(['request_key' => (string) Str::uuid(), 'draft_revision' => 1, 'consent' => false]); $this->fail('Missing consent accepted'); } catch (\Illuminate\Validation\ValidationException) { $this->addToAssertionCount(1); }
        Http::assertNothingSent(); $this->assertSame(0, $this->db->table('clubora.mobile_ai_work')->count());
    }

    public function test_revoked_access_or_changed_configuration_before_worker_prevents_all_uploads_and_charges(): void
    {
        $this->enqueue(); $id = $this->work()->id;
        $this->access = false;
        app(OpenAiExpenseOcrWork::class)->process($id);
        $this->assertSame('rejected', $this->work()->state); Http::assertNothingSent();
        $this->assertSame(0, $this->db->table('clubora.tenant_ai_usage')->count());
    }

    public function test_central_budget_exhaustion_is_pre_provider_and_does_not_invent_a_second_budget(): void
    {
        $this->db->table('clubora.tenant_ai_connections')->update(['monthly_limit_microusd' => 1]);
        $this->enqueue(); app(OpenAiExpenseOcrWork::class)->process($this->work()->id);
        $this->assertSame('rejected', $this->work()->state); Http::assertNothingSent();
        $this->assertSame(0, $this->db->table('clubora.tenant_ai_usage')->count());
    }

    public function test_first_pdf_page_only_and_no_unknown_model_provider_or_unverified_financial_result(): void
    {
        $provider = app(OpenAiExpenseOcrProvider::class); $doc = $provider->document($this->bytes, 'application/pdf', (string) Str::uuid());
        $reader = new \setasign\Fpdi\PdfReader\PdfReader(new \setasign\Fpdi\PdfParser\PdfParser(\setasign\Fpdi\PdfParser\StreamReader::createByString($doc['bytes'])));
        $this->assertSame(1, $reader->getPageCount());
        foreach ([['currency' => 'EUR'], ['amount' => 'unclear'], ['confidence' => .5]] as $override) $this->assertNull($provider->suggestion($this->body($override))['suggestion']['Betrag']);
        $valid = (object) ['provider' => OpenAiExpenseOcrProvider::WORK_PROVIDER, 'model' => OpenAiExpenseOcrProvider::MODEL.'@'.OpenAiExpenseOcrProvider::SCHEMA];
        $meta = $provider->suggestion($this->body())['meta'] + ['mode' => 'own'];
        $this->assertTrue(MobileExpenseOcrProvenance::providerMatches($valid, $meta));
        $this->assertFalse(MobileExpenseOcrProvenance::providerMatches((object) ['provider' => 'untrusted', 'model' => $valid->model], $meta));
        $this->assertFalse(MobileExpenseOcrProvenance::providerMatches($valid, array_replace($meta, ['model' => 'unknown'])));
    }

    public function test_configuration_changes_or_revoked_session_before_worker_are_not_sent(): void
    {
        $this->enqueue(); $id = $this->work()->id;
        $this->db->table('clubora.tenant_ai_connections')->update(['revision' => 2]);
        app(OpenAiExpenseOcrWork::class)->process($id);
        $this->assertSame('rejected', $this->work()->state); Http::assertNothingSent();
        $this->db->table('clubora.mobile_ai_work')->delete();
        $this->enqueue(); $id = $this->work()->id;
        $this->db->table('clubora.mobile_sessions')->update(['revoked_at' => now()->toIso8601String()]);
        app(OpenAiExpenseOcrWork::class)->process($id);
        $this->assertSame('rejected', $this->work()->state); Http::assertNothingSent();
    }

    public function test_revocation_during_paid_call_hides_result_and_still_deletes_uploaded_file(): void
    {
        $this->fake(function () { $this->access = false; return Http::response($this->body()); });
        $input = $this->input(); $this->enqueue($input); app(OpenAiExpenseOcrWork::class)->process($this->work()->id);
        $this->assertSame('attention', $this->work()->state);
        $this->assertSame('completed', $this->db->table('clubora.tenant_ai_usage')->value('state'));
        $payload = json_decode(Crypt::decryptString($this->work()->result_encrypted), true);
        $this->assertArrayNotHasKey('suggestion', $payload);
        Http::assertSentCount(3);
        Http::assertSent(fn ($r) => $r->method() === 'DELETE');
    }

    public function test_observed_synthetic_swiss_date_response_replays_without_another_provider_call(): void
    {
        $response = json_decode(file_get_contents(base_path('tests/Fixtures/openai-expense-swiss-date.json')), true, 16, JSON_THROW_ON_ERROR);
        $result = app(OpenAiExpenseOcrProvider::class)->suggestion($response);
        $this->assertSame(42.3, $result['suggestion']['Betrag']);
        $this->assertSame('2026-12-07', $result['suggestion']['SpielDatum']);
        $this->assertSame(123456, $result['suggestion']['SFVMatchID']);
        $this->assertSame(1.0, $result['confidence']);
        $this->assertNull($result['suggestion']['Gegner']);
        $this->assertSame('openai', $result['meta']['provider']);
        Http::assertNothingSent();
    }

    public function test_dotted_dates_are_calendar_checked_and_ambiguous_or_invalid_dates_are_not_guessed(): void
    {
        $provider = app(OpenAiExpenseOcrProvider::class);
        foreach (['7.12.2026' => '2026-12-07', '29.2.2028' => '2028-02-29', '2026-12-07' => '2026-12-07'] as $input => $expected) {
            $this->assertSame($expected, $provider->suggestion($this->body(['date' => $input]))['suggestion']['SpielDatum']);
        }
        foreach (['31.02.2026', '29.2.2026', '2026-02-31', '03/04/2026', '12.07.26', '7.12.', 'unknown'] as $invalid) {
            try { $provider->suggestion($this->body(['date' => $invalid])); $this->fail('Invalid or ambiguous date accepted'); }
            catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $error) { $this->assertSame(502, $error->getStatusCode()); }
        }
        Http::assertNothingSent();
    }
}
