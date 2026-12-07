<?php

namespace Tests\Feature;

use App\ClubUnio\Mobile\{MalwareScanner, MobileExpenseReceipts, MobileExpenseSharedReceipts, SharedExpenseMail};
use App\ClubUnio\Models\{Account, Expense, Tenant};
use App\ClubUnio\Services\{ExpenseService, TenantDocumentStorage};
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\{Crypt, DB, Http};
use Illuminate\Support\Str;
use Mockery;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Tests\TestCase;

class MobileExpenseSharedReceiptsTest extends TestCase
{
    private $db;
    private Account $actor;
    private Tenant $tenant;
    private object $scanner;

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.connections.clubunio' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''], 'clubunio-mobile.uploads_enabled' => true]);
        DB::purge('clubunio');
        $this->db = DB::connection('clubunio');
        $this->db->statement("ATTACH DATABASE ':memory:' AS clubora");
        $this->db->unprepared(<<<'SQL'
CREATE TABLE clubora.mobile_expense_receipts (
 id text PRIMARY KEY,tenant_id integer,account_id integer,client_id text,filename_encrypted text,bytes_encrypted text,
 sha256 text,byte_count integer,mime_type text,state text,scanner_version text,scanned_at text,expires_at text,
 bound_line_id integer,bound_upload_id integer,binding_fingerprint text,revision integer DEFAULT 1,
 source_kind text,source_sha256 text,UNIQUE(tenant_id,account_id,client_id)
);
CREATE TABLE clubora.expense_lines(id integer PRIMARY KEY,tenant_id integer,expense_id integer,active boolean);
CREATE TABLE clubora.expenses(id integer PRIMARY KEY,tenant_id integer,active boolean);
SQL);
        $service = Mockery::mock(ExpenseService::class);
        $service->shouldReceive('portalAllowed')->andReturn(true);
        app()->instance(ExpenseService::class, $service);
        $storage = Mockery::mock(TenantDocumentStorage::class);
        $storage->shouldReceive('canUpload')->andReturn(true);
        app()->instance(TenantDocumentStorage::class, $storage);
        $this->scanner = new class implements MalwareScanner {
            public int $calls = 0;
            public array $verdict = ['clean' => true, 'version' => 'synthetic-scanner'];
            public bool $fails = false;
            public function scan(string $bytes): array { $this->calls++; if ($this->fails) abort(503); return $this->verdict; }
        };
        app()->instance(MalwareScanner::class, $this->scanner);
        $this->actor = (new Account)->forceFill(['id' => 10]);
        $this->tenant = (new Tenant)->forceFill(['id' => 20]);
        Http::preventStrayRequests();
    }

    protected function tearDown(): void
    {
        DB::purge('clubunio');
        parent::tearDown();
    }

    private function input(?string $clientId = null, string $text = "Spiel: Club A - Club B (144128)\nBetrag: CHF 50.00"): array
    {
        return ['client_id' => $clientId ?? (string) Str::uuid(), 'kind' => 'text', 'subject' => 'Synthetic SFV receipt', 'from' => 'sfv@example.invalid', 'text' => $text];
    }

    private function stage(array $input, ?Account $actor = null, ?Tenant $tenant = null, ?UploadedFile $file = null): array
    {
        return $this->db->transaction(fn () => app(MobileExpenseSharedReceipts::class)->stage($actor ?? $this->actor, $tenant ?? $this->tenant, $input, $file));
    }

    private function assertStatusFailure(callable $action, int $status): void
    {
        try { $action(); $this->fail('Request unexpectedly accepted'); }
        catch (HttpExceptionInterface $error) { $this->assertSame($status, $error->getStatusCode()); }
    }

    public function test_identical_source_retry_reuses_scanned_encrypted_pdf_without_scanning_or_retaining_twice(): void
    {
        $input = $this->input();
        $first = $this->stage($input);
        $this->travel(3)->seconds();
        try { $again = $this->stage($input); } finally { $this->travelBack(); }
        $this->assertSame($first['receiptToken'], $again['receiptToken']);
        $this->assertSame($first['sourceSha256'], $again['sourceSha256']);
        $this->assertSame(144128, $first['suggestion']->sfv_match_id);
        $this->assertSame(1, $this->scanner->calls);
        $this->assertSame(1, $this->db->table('clubora.mobile_expense_receipts')->count());
        $row = $this->db->table('clubora.mobile_expense_receipts')->sole();
        $this->assertStringNotContainsString('%PDF', $row->bytes_encrypted);
        $this->assertStringStartsWith('%PDF-', Crypt::decryptString($row->bytes_encrypted));
        $this->assertSame('application/pdf', $first['contentType']);
        $this->assertTrue(Http::recorded()->isEmpty());
    }

    public function test_same_client_with_different_body_or_headers_is_a_conflict_and_keeps_original(): void
    {
        $input = $this->input(); $first = $this->stage($input);
        $bytes = $this->db->table('clubora.mobile_expense_receipts')->value('bytes_encrypted');
        $this->assertStatusFailure(fn () => $this->stage(array_replace($input, ['text' => 'Different source'])), 409);
        $this->assertStatusFailure(fn () => $this->stage(array_replace($input, ['from' => 'other@example.invalid'])), 409);
        $this->assertSame($bytes, $this->db->table('clubora.mobile_expense_receipts')->value('bytes_encrypted'));
        $this->assertSame($first['receiptToken'], $this->stage($input)['receiptToken']);
        $this->assertSame(1, $this->scanner->calls);
    }

    public function test_scanner_rejects_and_uncertain_verdict_fail_closed_without_retaining_a_blob(): void
    {
        $this->scanner->verdict = ['clean' => false, 'version' => 'synthetic-scanner'];
        $this->assertStatusFailure(fn () => $this->stage($this->input()), 422);
        foreach ([[], ['clean' => true], ['clean' => 1, 'version' => 'synthetic-scanner'], ['clean' => true, 'version' => '']] as $uncertain) {
            $this->scanner->verdict = $uncertain;
            $this->assertStatusFailure(fn () => $this->stage($this->input()), 503);
        }
        $this->scanner->fails = true;
        $this->assertStatusFailure(fn () => $this->stage($this->input()), 503);
        $this->assertSame(0, $this->db->table('clubora.mobile_expense_receipts')->count());
    }

    public function test_client_ids_are_account_and_tenant_scoped_and_tokens_do_not_cross_boundaries(): void
    {
        $input = $this->input(); $first = $this->stage($input);
        $other = (new Account)->forceFill(['id' => 11]); $otherTenant = (new Tenant)->forceFill(['id' => 21]);
        $second = $this->stage($input, $other);
        $third = $this->stage($input, tenant: $otherTenant);
        $this->assertNotSame($first['receiptToken'], $second['receiptToken']);
        $this->assertNotSame($first['receiptToken'], $third['receiptToken']);
        foreach ([[$other, $this->tenant], [$this->actor, $otherTenant]] as [$actor, $tenant]) {
            try { app(MobileExpenseReceipts::class)->owned($actor, $tenant, $first['receiptToken']); $this->fail('Foreign token exposed'); }
            catch (\Illuminate\Database\RecordNotFoundException) { $this->addToAssertionCount(1); }
        }
        $this->assertSame(3, $this->db->table('clubora.mobile_expense_receipts')->count());
    }

    public function test_expiry_and_discard_remove_cipherbytes_and_do_not_resurrect_on_retry(): void
    {
        $expired = $this->input(); $expiredRow = $this->stage($expired);
        $discarded = $this->input(); $discardedRow = $this->stage($discarded);
        $drafts = app(MobileExpenseReceipts::class);
        $drafts->discard($this->actor, $this->tenant, $discardedRow['receiptToken']);
        $drafts->discard($this->actor, $this->tenant, $discardedRow['receiptToken']);
        $this->assertStatusFailure(fn () => $this->stage($discarded), 409);
        $this->travel(25)->hours();
        try {
            $this->assertSame(1, $drafts->expire($this->tenant));
            $this->assertStatusFailure(fn () => $this->stage($expired), 409);
        } finally { $this->travelBack(); }
        $this->assertNull($this->db->table('clubora.mobile_expense_receipts')->where('id', $expiredRow['receiptToken'])->value('bytes_encrypted'));
        $this->assertNull($this->db->table('clubora.mobile_expense_receipts')->where('id', $discardedRow['receiptToken'])->value('bytes_encrypted'));
    }

    public function test_access_and_storage_gates_precede_parsing_scanning_and_retention(): void
    {
        $denied = Mockery::mock(ExpenseService::class); $denied->shouldReceive('portalAllowed')->andReturn(false); app()->instance(ExpenseService::class, $denied);
        $this->assertStatusFailure(fn () => $this->stage($this->input()), 403);
        $allowed = Mockery::mock(ExpenseService::class); $allowed->shouldReceive('portalAllowed')->andReturn(true); app()->instance(ExpenseService::class, $allowed);
        config(['clubunio-mobile.uploads_enabled' => false]);
        $this->assertStatusFailure(fn () => $this->stage($this->input()), 503);
        $this->assertSame(0, $this->scanner->calls);
        $this->assertSame(0, $this->db->table('clubora.mobile_expense_receipts')->count());
    }

    public function test_arbitrary_file_cannot_spoof_shared_mail_source_via_an_attacker_chosen_filename(): void
    {
        $input = $this->input();
        $mail = app(SharedExpenseMail::class)->parse('text', $input['text'], $input);
        $file = UploadedFile::fake()->createWithContent('mail-'.$mail['sha256'].'.pdf', "%PDF-1.4\nDifferent receipt contents\n%%EOF\n");
        $staged = app(MobileExpenseReceipts::class)->stage($this->actor, $this->tenant, $input['client_id'], $file);
        $this->assertStatusFailure(fn () => $this->stage($input), 409);
        $this->assertSame($staged['receiptToken'], $this->db->table('clubora.mobile_expense_receipts')->value('id'));
        $this->assertNull($this->db->table('clubora.mobile_expense_receipts')->value('source_kind'));
    }

    public function test_bound_file_and_mail_retries_recheck_current_line_and_header_visibility(): void
    {
        $service = Mockery::mock(ExpenseService::class);
        $service->shouldReceive('portalAllowed')->andReturn(true);
        $service->shouldReceive('visible')->andReturnUsing(fn () => Expense::withoutGlobalScopes()->whereRaw('1=0'));
        app()->instance(ExpenseService::class, $service);
        $this->db->table('clubora.expense_lines')->insert(['id' => 1, 'tenant_id' => 20, 'expense_id' => 1, 'active' => true]);
        $this->db->table('clubora.expenses')->insert(['id' => 1, 'tenant_id' => 20, 'active' => true]);
        foreach (['text', 'file'] as $kind) {
            $input = $this->input();
            $file = $kind === 'file' ? UploadedFile::fake()->createWithContent('receipt.pdf', "%PDF-1.4\nSynthetic receipt\n%%EOF\n") : null;
            $input['kind'] = $kind;
            $row = $this->stage($input, file: $file);
            $this->db->table('clubora.mobile_expense_receipts')->where('id', $row['receiptToken'])->update(['state' => 'bound', 'bytes_encrypted' => null, 'bound_line_id' => 1, 'bound_upload_id' => 1]);
            try { $this->stage($input, file: $file); $this->fail('Revoked header access exposed a bound receipt'); }
            catch (\Illuminate\Database\Eloquent\ModelNotFoundException) { $this->addToAssertionCount(1); }
        }
    }
}
