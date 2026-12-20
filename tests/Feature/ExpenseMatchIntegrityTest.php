<?php

namespace Tests\Feature;

use App\ClubUnio\Models\{Account, Expense, ExpenseLine, Tenant};
use App\ClubUnio\Services\{ExpenseMatchIntegrity, ExpenseService};
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Mockery;
use Tests\TestCase;

class ExpenseMatchIntegrityTest extends TestCase
{
    private $db;
    private ExpenseService $service;
    private Tenant $tenant;
    private Account $actor;

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.connections.clubunio' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']]);
        DB::purge('clubunio');
        $this->db = DB::connection('clubunio');
        $this->db->statement("ATTACH DATABASE ':memory:' AS clubora");
        $this->db->unprepared(<<<'SQL'
CREATE TABLE clubora.tenants(id integer PRIMARY KEY, active boolean);
CREATE TABLE clubora.expense_types(id integer PRIMARY KEY, tenant_id integer, active boolean, match_category text, amount_source text);
CREATE TABLE clubora.expense_statuses(id integer PRIMARY KEY, tenant_id integer, active boolean, code text);
CREATE TABLE clubora.expenses(id integer PRIMARY KEY,released_on text,tenant_id integer,member_id integer,season_id integer,team_season_id integer,status_id integer,active boolean,revision integer,updated_at text);
CREATE TABLE clubora.expense_lines(id integer PRIMARY KEY AUTOINCREMENT,legacy_id integer,tenant_id integer,expense_id integer,expense_type_id integer,game_type_id integer,opponent text,amount numeric,notes text,active boolean,revision integer,suggested_amount numeric,suggestion_accepted boolean,sfv_match_id integer,match_category text,match_exception_kind text,match_exception_label text,match_exception_reason text,created_at text,updated_at text);
CREATE TABLE clubora.game_types(id integer PRIMARY KEY,tenant_id integer,active boolean,code text);
CREATE TABLE clubora.expense_match_claims(tenant_id integer,sfv_match_id integer,category text,expense_line_id integer,PRIMARY KEY(tenant_id,sfv_match_id,category),UNIQUE(tenant_id,expense_line_id));
CREATE TABLE clubora.seasons(id integer PRIMARY KEY,tenant_id integer,active boolean,starts_on text,ends_on text);
CREATE TABLE clubora.team_seasons(id integer PRIMARY KEY,tenant_id integer,season_id integer,team_id integer,active boolean);
CREATE TABLE clubora.teams(id integer PRIMARY KEY,tenant_id integer,active boolean,sfv_team_id integer);
CREATE TABLE clubora.sfv_schedule(id integer PRIMARY KEY,tenant_id integer,match_id integer,match_number integer,title text,starts_at text,team_a_id integer,team_b_id integer,host_name text,guest_name text,match_type text);
CREATE TABLE clubora.object_changes(tenant_id integer,actor_id integer,object_type text,object_id integer,before_value text,after_value text);
SQL);
        $this->db->table('clubora.tenants')->insert(['id' => 1, 'active' => true]);
        $this->db->table('clubora.expense_types')->insert([
            ['id' => 1, 'tenant_id' => 1, 'active' => true, 'match_category' => 'referee', 'amount_source' => 'manual'],
            ['id' => 2, 'tenant_id' => 1, 'active' => true, 'match_category' => 'laundry', 'amount_source' => 'manual'],
            ['id' => 3, 'tenant_id' => 1, 'active' => true, 'match_category' => null, 'amount_source' => 'manual'],
        ]);
        $this->db->table('clubora.expense_statuses')->insert([['id' => 1, 'tenant_id' => 1, 'active' => true, 'code' => 'O'], ['id' => 2, 'tenant_id' => 1, 'active' => true, 'code' => 'R'], ['id' => 3, 'tenant_id' => 1, 'active' => true, 'code' => 'B']]);
        foreach ([1, 2] as $id) $this->db->table('clubora.expenses')->insert(['id' => $id, 'tenant_id' => 1, 'member_id' => $id, 'season_id' => 10, 'team_season_id' => 20, 'status_id' => 1, 'active' => true, 'revision' => 1]);
        $this->db->table('clubora.seasons')->insert(['id' => 10, 'tenant_id' => 1, 'active' => true, 'starts_on' => '2026-07-01', 'ends_on' => '2027-06-30']);
        $this->db->table('clubora.teams')->insert(['id' => 30, 'tenant_id' => 1, 'active' => true, 'sfv_team_id' => 40]);
        $this->db->table('clubora.team_seasons')->insert(['id' => 20, 'tenant_id' => 1, 'active' => true, 'season_id' => 10, 'team_id' => 30]);
        $this->db->table('clubora.sfv_schedule')->insert([
            ['id' => 1, 'tenant_id' => 1, 'match_id' => 123456, 'title' => 'Club A – Club B', 'starts_at' => '2026-12-07T18:00:00+01:00', 'team_a_id' => 40, 'team_b_id' => 99],
            ['id' => 2, 'tenant_id' => 1, 'match_id' => 222222, 'title' => 'Other team', 'starts_at' => '2026-12-07T18:00:00+01:00', 'team_a_id' => 98, 'team_b_id' => 99],
            ['id' => 3, 'tenant_id' => 2, 'match_id' => 333333, 'title' => 'Other club', 'starts_at' => '2026-12-07T18:00:00+01:00', 'team_a_id' => 40, 'team_b_id' => 99],
            ['id' => 4, 'tenant_id' => 1, 'match_id' => 444444, 'title' => 'Old season', 'starts_at' => '2025-12-07T18:00:00+01:00', 'team_a_id' => 40, 'team_b_id' => 99],
        ]);
        $this->tenant = (new Tenant)->forceFill(['id' => 1]);
        $this->actor = (new Account)->forceFill(['id' => 51]);
        $this->service = Mockery::mock(ExpenseService::class)->makePartial();
        $this->service->shouldReceive('visible')->andReturnUsing(fn () => Expense::withoutGlobalScopes()->where('tenant_id', 1));
        $this->service->shouldReceive('editable')->andReturn(true);
        app()->instance(ExpenseService::class, $this->service);
    }

    protected function tearDown(): void
    {
        DB::purge('clubunio');
        parent::tearDown();
    }

    private function save(int $header = 1, int $type = 1, array $fields = []): ExpenseLine
    {
        return $this->service->saveLine($this->actor, $this->tenant, $header, null, $fields + [
            'expense_revision' => (int) $this->db->table('clubora.expenses')->where('id', $header)->value('revision'),
            'expense_type_id' => $type, 'sfv_match_id' => 123456, 'amount' => '50.00', 'active' => true,
        ]);
    }

    private function rejected(callable $action, string $field = 'sfv_match_id'): void
    {
        try { $action(); $this->fail('Expected validation failure'); }
        catch (ValidationException $e) { $this->assertArrayHasKey($field, $e->errors()); }
    }

    public function test_pending_receipt_allows_only_its_own_laundry_and_preserves_retry_proof(): void
    {
        $this->db->statement('ALTER TABLE clubora.expense_types ADD COLUMN receipt_required boolean DEFAULT false');
        $this->db->statement('CREATE TABLE clubora.document_uploads(id integer PRIMARY KEY,tenant_id integer,created_by integer,kind text,state text,object_id integer,encrypted_metadata text)');
        $ref = $this->save();
        $uploads = $this->db->table('clubora.document_uploads');
        $proof = ['revision' => 1, 'expense_revision' => 2, 'storage_fingerprint' => 'fixture'];
        $uploads->insert(['id'=>1,'tenant_id'=>1,'created_by'=>51,'kind'=>'expense','state'=>'pending','object_id'=>$ref->id,
            'encrypted_metadata'=>encrypt(json_encode($proof), false)]);
        $add = app(\App\ClubUnio\Mobile\PendingRefereeLaundry::class);
        $input = ['expense_revision'=>2,'expense_type_id'=>2,'sfv_match_id'=>123456,'amount'=>'30.00'];
        foreach ([['expense_revision'=>1], ['expense_type_id'=>3], ['sfv_match_id'=>999], ['actor'=>52]] as $change) {
            try {
                $actor = isset($change['actor']) ? (new Account)->forceFill(['id'=>52]) : $this->actor;
                $add->add($actor, $this->tenant, 1, $change + $input);
                $this->fail('Unexpected pending upload bypass');
            } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
                $this->assertSame(409, $e->getStatusCode());
            }
        }
        $this->assertSame(1, $this->db->table('clubora.expense_lines')->count());
        $line = $add->add($this->actor, $this->tenant, 1, $input);
        $this->assertSame('laundry', $line->match_category);
        $this->assertSame(2, $this->db->table('clubora.expense_match_claims')->count());
        $proof['expense_revision'] = 3;
        $input['expense_revision'] = 3;
        $this->rejected(fn () => $add->add($this->actor, $this->tenant, 1, $input));
        $this->assertSame(2, $this->db->table('clubora.expense_lines')->count());
        $this->assertSame($proof, json_decode(decrypt($uploads->value('encrypted_metadata'), false), true));
        $this->assertSame(3, (int) $this->db->table('clubora.expenses')->where('id', 1)->value('revision'));
        $this->assertSame('pending', $uploads->value('state'));
    }

    public function test_only_unchanged_pre_sfv_imports_can_pass_payment_approval_without_a_fixture(): void
    {
        $guard = app(ExpenseMatchIntegrity::class);
        $expense = Expense::findOrFail(1);
        $expense->released_on = '2026-12-03';
        $lines = $this->db->table('clubora.expense_lines');
        $legacy = ['tenant_id' => 1, 'expense_id' => 1, 'expense_type_id' => 2, 'active' => true,
            'legacy_id' => 42, 'revision' => 1, 'created_at' => '2026-12-04', 'updated_at' => '2026-12-04'];
        $lines->insert($legacy);
        $this->rejected(fn () => $guard->validateLines($this->tenant, $expense));
        $guard->validateLines($this->tenant, $expense, true);
        $guard->sync($this->tenant, $expense, true, true);
        $this->assertNull($lines->value('match_category'));
        foreach ([['revision' => 2], ['legacy_id' => null], ['updated_at' => '2026-12-05'],
            ['created_at' => '2026-12-07', 'updated_at' => '2026-12-07']] as $change) {
            $lines->update($change + $legacy);
            $this->rejected(fn () => $guard->validateLines($this->tenant, $expense, true));
        }
        $lines->update($legacy);
        $expense->released_on = '2026-12-07';
        $this->rejected(fn () => $guard->validateLines($this->tenant, $expense, true));
    }

    public function test_duplicate_across_people_and_headers_rolls_back_and_independent_category_is_allowed(): void
    {
        $first = $this->save();
        $this->rejected(fn () => $this->save(2));
        $this->assertSame(1, $this->db->table('clubora.expense_lines')->count());
        $this->assertSame(1, $this->db->table('clubora.expenses')->where('id', 2)->value('revision'));
        $this->save(2, 2);
        $this->assertSame(2, $this->db->table('clubora.expense_match_claims')->count());
        $this->assertSame(1, $this->db->table('clubora.expense_match_claims')->where('category', 'referee')->value('expense_line_id'));
        $this->assertSame($first->id, 1);
    }

    public function test_external_match_identity_and_fresh_team_season_scope_are_required(): void
    {
        foreach ([1, 222222, 333333, 444444] as $match) $this->rejected(fn () => $this->save(fields: ['sfv_match_id' => $match]));
        $this->db->table('clubora.teams')->where('id', 30)->update(['active' => false]);
        $this->rejected(fn () => $this->save());
        $this->assertSame(0, $this->db->table('clubora.expense_lines')->count());
    }

    public function test_required_match_exceptions_need_event_and_reason_and_cannot_mix_modes(): void
    {
        $this->rejected(fn () => $this->save(fields: ['sfv_match_id' => null]));
        $this->rejected(fn () => $this->save(fields: ['sfv_match_id' => null, 'match_exception_kind' => 'tournament', 'match_exception_label' => 'Winter cup', 'match_exception_reason' => 'short']));
        $this->rejected(fn () => $this->save(fields: ['match_exception_kind' => 'other', 'match_exception_label' => 'Other game', 'match_exception_reason' => 'No SFV fixture is available.']));
        $line = $this->save(fields: ['sfv_match_id' => null, 'match_exception_kind' => 'tournament', 'match_exception_label' => 'Winter cup 07.12.2026', 'match_exception_reason' => 'Several games at a tournament.']);
        $this->assertSame('tournament', $line->match_exception_kind);
        $this->assertSame(0, $this->db->table('clubora.expense_match_claims')->count());
        $this->assertStringContainsString('Winter cup', $this->db->table('clubora.object_changes')->value('after_value'));
    }

    public function test_deactivation_releases_and_restore_cannot_steal_another_staff_claim(): void
    {
        $first = $this->save();
        $this->service->saveLine($this->actor, $this->tenant, 1, $first->id, ['expense_revision' => 2, 'revision' => 1, 'active' => false]);
        $this->assertSame(0, $this->db->table('clubora.expense_match_claims')->count());
        $this->save(2);
        $this->rejected(fn () => $this->service->saveLine($this->actor, $this->tenant, 1, $first->id, ['expense_revision' => 3, 'revision' => 2, 'active' => true]));
        $this->assertFalse((bool) $first->fresh()->active);
    }

    public function test_rejected_headers_release_paid_headers_keep_and_reopening_reacquires_atomically(): void
    {
        $this->save();
        $integrity = app(ExpenseMatchIntegrity::class);
        $this->db->table('clubora.expenses')->where('id', 1)->update(['status_id' => 3]);
        $integrity->sync($this->tenant, Expense::find(1));
        $this->rejected(fn () => $this->save(2));
        $this->db->table('clubora.expenses')->where('id', 1)->update(['status_id' => 2]);
        $integrity->sync($this->tenant, Expense::find(1));
        $this->save(2);
        $this->rejected(fn () => $this->db->transaction(function () use ($integrity) {
            $this->db->table('clubora.expenses')->where('id', 1)->update(['status_id' => 1]);
            $integrity->sync($this->tenant, Expense::find(1), true);
        }));
        $this->assertSame(2, $this->db->table('clubora.expenses')->where('id', 1)->value('status_id'));
    }

    public function test_search_is_team_scoped_reports_occupied_without_exposing_other_members(): void
    {
        $this->save(2);
        $matches = app(ExpenseMatchIntegrity::class)->games($this->actor, $this->tenant, 1, '123456')['matches'];
        $this->assertCount(1, $matches);
        $this->assertSame(123456, $matches[0]['sfv_match_id']);
        $this->assertSame(['referee' => true, 'laundry' => false], $matches[0]['occupied']);
        $this->assertArrayNotHasKey('member_id', $matches[0]);
        $this->assertCount(0, app(ExpenseMatchIntegrity::class)->games($this->actor, $this->tenant, 1, '333333')['matches']);
    }

    public function test_printed_number_resolves_away_fixture_and_preserves_claim_identity(): void
    {
        $this->db->table('clubora.game_types')->insert(['id' => 1, 'tenant_id' => 1, 'active' => true, 'code' => 'M']);
        $rows = $this->db->table('clubora.sfv_schedule');
        $rows->update(['match_number' => 144139]); // Same number elsewhere must not widen visibility.
        $rows->where('id', 1)->update(['match_id' => 4358407, 'team_a_id' => 99, 'team_b_id' => 40,
            'title' => 'SC Binningen b - SV Sissach a', 'host_name' => 'SC Binningen b', 'guest_name' => 'SV Sissach a',
            'starts_at' => '2026-10-24T14:30:00+02:00', 'match_type' => '1']);
        $lookup = fn ($q) => app(ExpenseMatchIntegrity::class)->games($this->actor, $this->tenant, 1, $q)['matches'];
        $matches = $lookup('144139');
        $this->assertCount(1, $matches);
        $this->assertSame(4358407, $matches[0]['sfv_match_id']);
        $this->assertSame(144139, $matches[0]['match_number']);
        $this->assertSame('2026-10-24', $matches[0]['match_date']);
        $this->assertSame('SC Binningen b', $matches[0]['opponent']);
        $this->assertSame('M', $matches[0]['game_type_code']);
        $this->assertSame($matches, $lookup('4358407'));
    }

    public function test_confirmable_match_uses_the_other_team_and_an_active_game_catalog_code(): void
    {
        $this->db->table('clubora.game_types')->insert([
            ['id' => 1, 'tenant_id' => 1, 'active' => true, 'code' => 'M'],
            ['id' => 2, 'tenant_id' => 2, 'active' => true, 'code' => 'C'],
        ]);
        $schedule = $this->db->table('clubora.sfv_schedule')->where('id', 1);
        $schedule->update(['host_name' => 'SC Binningen b', 'guest_name' => 'SV Sissach a', 'team_a_id' => 99, 'team_b_id' => 40, 'match_type' => 'Meisterschaft']);
        $integrity = app(ExpenseMatchIntegrity::class);
        $match = $integrity->games($this->actor, $this->tenant, 1, '123456')['matches'][0];
        $this->assertSame('SC Binningen b', $match['opponent']);
        $this->assertSame('M', $match['game_type_code']);
        $schedule->update(['team_a_id' => 40, 'team_b_id' => 99, 'match_type' => 'Cup']);
        $match = $integrity->games($this->actor, $this->tenant, 1, '123456')['matches'][0];
        $this->assertSame('SV Sissach a', $match['opponent']);
        $this->assertNull($match['game_type_code']);
    }

    public function test_old_clients_keep_unrelated_types_and_existing_match_guard_survives_catalogue_edit(): void
    {
        $other = $this->save(type: 3, fields: ['sfv_match_id' => null]);
        $this->assertNull($other->match_category);
        $line = $this->save();
        $this->db->table('clubora.expense_types')->where('id', 1)->update(['match_category' => null]);
        $this->service->saveLine($this->actor, $this->tenant, 1, $line->id, ['expense_revision' => 3, 'revision' => 1, 'amount' => '51']);
        $this->assertSame('referee', $line->fresh()->match_category);
        $this->assertSame(1, $this->db->table('clubora.expense_match_claims')->count());
    }

    public function test_database_unique_guard_rejects_competing_claim_even_without_the_application_precheck(): void
    {
        $this->save();
        try {
            $this->db->table('clubora.expense_match_claims')->insert(['tenant_id' => 1, 'sfv_match_id' => 123456, 'category' => 'referee', 'expense_line_id' => 999]);
            $this->fail('Database must reject a second claim');
        } catch (\Illuminate\Database\UniqueConstraintViolationException $error) {
            $this->assertSame('23000', (string) $error->getCode());
        }
        $this->assertSame(1, $this->db->table('clubora.expense_match_claims')->count());
    }

    public function test_stale_header_and_line_versions_never_write_or_release_a_claim(): void
    {
        $line = $this->save();
        $this->rejected(fn () => $this->save(fields: ['expense_revision' => 1]), 'revision');
        $this->rejected(fn () => $this->service->saveLine($this->actor, $this->tenant, 1, $line->id, ['expense_revision' => 2, 'revision' => 99, 'active' => false]), 'revision');
        $this->assertTrue($line->fresh()->active);
        $this->assertSame(1, $this->db->table('clubora.expense_match_claims')->count());
    }
}
