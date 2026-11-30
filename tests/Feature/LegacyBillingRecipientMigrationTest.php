<?php

namespace Tests\Feature;

use App\ClubUnio\Models\{Account, CanonicalContact, Member, MemberRepresentative, Tenant};
use App\ClubUnio\Services\{BackofficeReadContext, LegacyBillingRecipientMigrationService, RepresentativeService};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB, Http, Mail, Notification, Queue};
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

final class LegacyBillingRecipientMigrationTest extends TestCase
{
    private $db;
    private Account $actor;
    private Tenant $tenant;
    private LegacyBillingRecipientMigrationService $service;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.key' => 'base64:synthetic-billing-migration-key-not-a-secret',
            'clubunio-representatives.enabled' => false, 'clubunio-representatives.tenant_ids' => [],
            'database.connections.clubunio' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']]);
        DB::purge('clubunio'); $this->db = DB::connection('clubunio');
        $this->db->statement("ATTACH DATABASE ':memory:' AS clubora");
        $this->db->unprepared(<<<'SQL'
CREATE TABLE clubora.tenants(id integer PRIMARY KEY, name text, slug text);
CREATE TABLE clubora.accounts(id integer PRIMARY KEY, active boolean, api_only boolean);
CREATE TABLE clubora.tenant_accounts(tenant_id integer, account_id integer, role text, access_profile_id integer, PRIMARY KEY(tenant_id,account_id));
CREATE TABLE clubora.members(id integer PRIMARY KEY, tenant_id integer, first_name text, last_name text, company text, birth_date text, email text,
 mother_name text, mother_email text, mother_mobile text, father_name text, father_email text, father_mobile text,
 billing_recipient_id integer, billing_recipient_mode text NOT NULL DEFAULT 'legacy', billing_representative_id integer,
 billing_recipient_revision integer NOT NULL DEFAULT 1, archived_at text, bexio_contact_id text, billing_bexio_contact_id text, updated_at text);
CREATE TABLE clubora.billing_recipients(id integer PRIMARY KEY, tenant_id integer, name text, active boolean, email_field text);
CREATE TABLE clubora.representative_relation_types(id integer PRIMARY KEY, tenant_id integer, code text, active boolean, revision integer DEFAULT 1);
CREATE TABLE clubora.canonical_contacts(id integer PRIMARY KEY, tenant_id integer, kind text, name text, contact_name text, email text,
 login_email text, mobile text, revision integer DEFAULT 1, created_at text, updated_at text);
CREATE TABLE clubora.member_representatives(id integer PRIMARY KEY, tenant_id integer, member_id integer, contact_id integer, relation_type_id integer,
 state text, is_legal boolean, login_enabled boolean DEFAULT true, right_view boolean DEFAULT true, right_schedule boolean DEFAULT true,
 right_documents boolean DEFAULT true, right_billing boolean DEFAULT true, right_update boolean DEFAULT true, right_future boolean DEFAULT true,
 valid_from text, valid_until text, approved_by integer, approved_at text, revision integer DEFAULT 1, created_at text, updated_at text);
CREATE TABLE clubora.representative_billing_migrations(id integer PRIMARY KEY, tenant_id integer, member_id integer, source_hash text, state text,
 reason text, selected_representative_id integer, actor_id integer, revision integer DEFAULT 1, created_at text, updated_at text, UNIQUE(tenant_id,member_id));
CREATE TABLE clubora.object_changes(id integer PRIMARY KEY, tenant_id integer, actor_id integer, object_type text, object_id integer, before_value text, after_value text);
CREATE TABLE clubora.invoices(id integer PRIMARY KEY, tenant_id integer, member_id integer, snapshot text, bexio_invoice_id text);
CREATE TABLE clubora.account_member_links(id integer PRIMARY KEY, tenant_id integer, member_id integer, account_id integer, representative_id integer);
CREATE TABLE clubora.sync_work(id integer PRIMARY KEY, tenant_id integer, payload text);
SQL);
        $this->db->table('clubora.tenants')->insert([['id' => 1, 'name' => 'Synthetic club', 'slug' => 'fixture'], ['id' => 2, 'name' => 'Other club', 'slug' => 'other']]);
        foreach ([1 => 'office', 2 => 'admin', 3 => 'trainer', 4 => 'profile', 5 => 'office', 6 => 'office', 7 => 'office'] as $id => $role) {
            $this->db->table('clubora.accounts')->insert(['id' => $id, 'active' => $id !== 6, 'api_only' => $id === 7]);
            $this->db->table('clubora.tenant_accounts')->insert(['tenant_id' => $id === 5 ? 2 : 1, 'account_id' => $id, 'role' => $role]);
        }
        foreach ([1 => 'email', 2 => 'mother_email', 3 => 'father_email', 4 => 'unknown', 5 => 'mother_email', 6 => 'mother_email'] as $id => $field) {
            $this->db->table('clubora.billing_recipients')->insert(['id' => $id, 'tenant_id' => $id === 6 ? 2 : 1,
                'name' => 'Misleading label is never an authority', 'active' => $id !== 5, 'email_field' => $field]);
        }
        foreach ([10 => 'mother', 11 => 'father', 12 => 'authorized_contact'] as $id => $code) {
            $this->db->table('clubora.representative_relation_types')->insert(['id' => $id, 'tenant_id' => 1, 'code' => $code, 'active' => true]);
        }
        $this->tenant = Tenant::findOrFail(1); $this->actor = Account::findOrFail(1);
        $this->service = app(LegacyBillingRecipientMigrationService::class);
        $this->travelTo(\Carbon\Carbon::parse('2026-11-30 12:00:00', 'Europe/Zurich'));
        Http::preventStrayRequests(); Mail::fake(); Notification::fake(); Queue::fake();
    }

    protected function tearDown(): void { DB::purge('clubunio'); parent::tearDown(); }

    private function member(array $extra = []): int
    {
        return $this->db->table('clubora.members')->insertGetId($extra + ['tenant_id' => 1, 'first_name' => 'Private child', 'last_name' => 'Synthetic family',
            'birth_date' => '2018-05-10', 'email' => 'private.child@example.invalid', 'mother_name' => 'Private Mother',
            'mother_email' => 'private.mother@example.invalid', 'mother_mobile' => '+41 000 111', 'father_name' => 'Private Father',
            'father_email' => 'private.father@example.invalid', 'father_mobile' => '+41 000 222', 'billing_recipient_id' => 2,
            'bexio_contact_id' => 'member-provider-1', 'billing_bexio_contact_id' => 'legacy-provider-2', 'updated_at' => '2026-01-01 00:00:00']);
    }

    private function rep(int $member, array $rep = [], array $contact = []): int
    {
        $id = $this->db->table('clubora.canonical_contacts')->insertGetId($contact + ['tenant_id' => 1, 'kind' => 'person',
            'name' => 'Private Mother', 'email' => 'private.mother@example.invalid', 'login_email' => 'private.mother@example.invalid',
            'revision' => 4, 'created_at' => '2026-01-01', 'updated_at' => '2026-01-02']);
        return $this->db->table('clubora.member_representatives')->insertGetId($rep + ['tenant_id' => 1, 'member_id' => $member,
            'contact_id' => $id, 'relation_type_id' => 10, 'state' => 'approved', 'is_legal' => true, 'login_enabled' => true,
            'approved_by' => 2, 'approved_at' => '2026-01-01', 'revision' => 3, 'created_at' => '2026-01-01', 'updated_at' => '2026-01-02']);
    }

    private function preview(int $after = 0, int $limit = 100): array { return $this->service->preview($this->actor, $this->tenant, $after, $limit); }
    private function apply(array $plan): array { return $this->service->apply($this->actor, $this->tenant, $plan['plan_hash'], $plan['scope']['after_id'], $plan['scope']['limit']); }
    private function table(string $name): array { return $this->db->table('clubora.'.$name)->orderBy('id')->get()->map(fn ($row) => (array) $row)->all(); }

    private function noDelivery(): void
    {
        Http::assertNothingSent(); Mail::assertNothingSent(); Notification::assertNothingSent(); Queue::assertNothingPushed();
        self::assertSame(0, $this->db->table('clubora.sync_work')->count());
        self::assertFalse(app(RepresentativeService::class)->enabled($this->tenant));
    }

    public function test_preview_is_bounded_pii_free_and_writes_nothing_including_ledger(): void
    {
        $ids = [$this->member(), $this->member(['billing_recipient_id' => 3]), $this->member(['billing_recipient_id' => 1, 'birth_date' => '1990-01-01'])];
        $before = $this->table('members');
        $plan = $this->preview(limit: 2);
        self::assertSame(array_slice($ids, 0, 2), array_column($plan['rows'], 'member_id'));
        self::assertSame(2, $plan['counts']['copy']); self::assertTrue($plan['has_more']);
        self::assertSame($ids[1], $plan['next_after_id']); self::assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $plan['plan_hash']);
        $json = json_encode($plan);
        foreach (['Private Mother', 'Private Father', 'Private child', '@example.invalid', '+41', 'member-provider-1'] as $pii) self::assertStringNotContainsString($pii, $json);
        self::assertSame($before, $this->table('members'));
        foreach (['representative_billing_migrations', 'canonical_contacts', 'member_representatives', 'object_changes'] as $table) self::assertSame([], $this->table($table));
        self::assertSame([$ids[2]], array_column($this->preview($ids[1])['rows'], 'member_id'));
        $this->noDelivery();
    }

    public function test_apply_copies_only_nominated_parent_with_every_right_false_and_preserves_billing_history(): void
    {
        $mother = $this->member(); $father = $this->member(['billing_recipient_id' => 3]);
        $self = $this->member(['billing_recipient_id' => 1, 'birth_date' => '1990-01-01']);
        $before = $this->table('members');
        $this->db->table('clubora.invoices')->insert(['id' => 1, 'tenant_id' => 1, 'member_id' => $mother, 'snapshot' => 'Original historic snapshot', 'bexio_invoice_id' => 'immutable-remote-id']);
        $this->db->table('clubora.account_member_links')->insert(['id' => 1, 'tenant_id' => 1, 'member_id' => $mother, 'account_id' => 3]);
        $invoices = $this->table('invoices'); $links = $this->table('account_member_links');
        Member::saving(fn () => throw new \LogicException('Migration must bypass generic member workflows'));
        CanonicalContact::created(fn () => throw new \LogicException('No model contact workflow'));
        MemberRepresentative::created(fn () => throw new \LogicException('No login synchronization workflow'));
        $result = $this->apply($this->preview());
        self::assertSame(3, $result['changed']); self::assertSame(3, $result['ledger_created']);
        self::assertSame('self', $this->db->table('clubora.members')->where('id', $self)->value('billing_recipient_mode'));
        self::assertCount(2, $this->table('member_representatives'));
        foreach ($this->table('member_representatives') as $rep) {
            foreach ($rep as $key => $value) if (str_starts_with($key, 'right_') || $key === 'login_enabled') self::assertSame(0, $value, $key);
            self::assertSame(1, $rep['is_legal']); self::assertSame('approved', $rep['state']); self::assertSame(1, $rep['approved_by']);
        }
        $selectedMother = $this->db->table('clubora.member_representatives')->where('member_id', $mother)->sole();
        $selectedFather = $this->db->table('clubora.member_representatives')->where('member_id', $father)->sole();
        self::assertSame(10, $selectedMother->relation_type_id); self::assertSame(11, $selectedFather->relation_type_id);
        foreach ($this->table('canonical_contacts') as $contact) self::assertNull($contact['login_email']);
        foreach ($this->table('members') as $i => $after) {
            foreach (['billing_recipient_mode', 'billing_representative_id', 'billing_recipient_revision'] as $field) { unset($after[$field], $before[$i][$field]); }
            self::assertSame($before[$i], $after);
        }
        self::assertSame($invoices, $this->table('invoices')); self::assertSame($links, $this->table('account_member_links'));
        $audit = json_encode($this->table('object_changes'));
        foreach (['Private Mother', 'Private Father', '@example.invalid', '+41'] as $pii) self::assertStringNotContainsString($pii, $audit);
        $this->noDelivery();
    }

    public function test_existing_unique_representatives_are_reused_without_changing_contact_login_or_rights(): void
    {
        $id = $this->member(); $rep = $this->rep($id);
        $before = [$this->table('member_representatives'), $this->table('canonical_contacts')];
        $plan = $this->preview(); self::assertSame('reuse', $plan['rows'][0]['action']);
        self::assertSame($rep, $plan['rows'][0]['selected_representative_id']);
        $this->apply($plan);
        self::assertSame($before, [$this->table('member_representatives'), $this->table('canonical_contacts')]);
        self::assertSame($rep, $this->db->table('clubora.members')->where('id', $id)->value('billing_representative_id'));
        self::assertSame(1, $this->preview()['counts']['already_migrated']); $this->noDelivery();
    }

    public function test_minor_explicit_self_is_review_and_never_falls_back_to_a_valid_parent(): void
    {
        $minor = $this->member(['billing_recipient_id' => 1]); $this->rep($minor);
        $adult = $this->member(['billing_recipient_id' => 1, 'birth_date' => '2008-11-30']);
        $plan = $this->preview();
        self::assertSame('minor_self', $plan['rows'][0]['reason']); self::assertSame('self', $plan['rows'][1]['action']);
        $this->apply($plan);
        self::assertSame('legacy', $this->db->table('clubora.members')->where('id', $minor)->value('billing_recipient_mode'));
        self::assertNull($this->db->table('clubora.members')->where('id', $minor)->value('billing_representative_id'));
        self::assertSame('self', $this->db->table('clubora.members')->where('id', $adult)->value('billing_recipient_mode'));
        self::assertSame('review', $this->db->table('clubora.representative_billing_migrations')->where('member_id', $minor)->value('state'));
    }

    public function test_company_without_birth_date_requires_valid_explicit_self_and_migrates_idempotently(): void
    {
        $ids = [];
        foreach ([null, '', '1990-01-01'] as $birth) {
            $ids[] = $this->member(['company' => 'Synthetic Company', 'birth_date' => $birth, 'billing_recipient_id' => 1]);
        }
        $ids[] = $this->member(['company' => null, 'birth_date' => '1990-01-01', 'billing_recipient_id' => 1]);
        $before = $this->table('members');
        $plan = $this->preview();
        self::assertSame(4, $plan['counts']['self']);
        self::assertSame(['self'], array_values(array_unique(array_column($plan['rows'], 'reason'))));
        self::assertSame($before, $this->table('members'));
        $result = $this->apply($plan);
        self::assertSame(4, $result['changed']); self::assertSame(4, $result['ledger_created']);
        foreach ($ids as $id) {
            $member = $this->db->table('clubora.members')->where('id', $id)->sole();
            self::assertSame('self', $member->billing_recipient_mode);
            self::assertNull($member->billing_representative_id);
            self::assertSame(2, $member->billing_recipient_revision);
        }
        $ledger = $this->table('representative_billing_migrations'); $audit = $this->table('object_changes');
        self::assertSame($plan['plan_hash'], $this->preview()['plan_hash']);
        $repeat = $this->apply($plan);
        self::assertSame(0, $repeat['changed']); self::assertSame(0, $repeat['ledger_created']);
        self::assertSame(4, $repeat['counts']['already_migrated']);
        self::assertSame($ledger, $this->table('representative_billing_migrations'));
        self::assertSame($audit, $this->table('object_changes'));
        self::assertSame([], $this->table('canonical_contacts')); self::assertSame([], $this->table('member_representatives'));
        $this->noDelivery();
    }

    public function test_company_missing_birth_date_exception_never_bypasses_selection_identity_or_known_age_checks(): void
    {
        $cases = [
            [['company' => null], 'invalid_birth_date'],
            [['company' => '   '], 'missing_name'],
            [['company' => "Invalid\nCompany"], 'missing_name'],
            [['company' => str_repeat('x', 256)], 'missing_name'],
            [['email' => null], 'invalid_email'],
            [['email' => 'invalid'], 'invalid_email'],
            [['billing_recipient_id' => null], 'missing_billing_recipient'],
            [['billing_recipient_id' => 4], 'invalid_email_field'],
            [['billing_recipient_id' => 5], 'missing_billing_recipient'],
            [['billing_recipient_id' => 2, 'mother_email' => null], 'invalid_email'],
            [['birth_date' => '2030-01-01'], 'invalid_birth_date'],
            [['birth_date' => '2026-02-30'], 'invalid_birth_date'],
            [['birth_date' => ' '], 'invalid_birth_date'],
            [['birth_date' => '2008-12-01'], 'minor_self'],
        ];
        $expected = [];
        foreach ($cases as [$extra, $reason]) {
            $id = $this->member($extra + ['company' => 'Synthetic Company', 'birth_date' => null, 'billing_recipient_id' => 1]);
            $expected[$id] = $reason;
        }
        $before = $this->table('members');
        $plan = $this->preview();
        self::assertSame(count($cases), $plan['counts']['review']);
        foreach ($plan['rows'] as $row) {
            self::assertSame('review', $row['action']);
            self::assertSame($expected[$row['member_id']], $row['reason']);
        }
        $result = $this->apply($plan);
        self::assertSame(0, $result['changed']);
        self::assertSame($before, $this->table('members'));
        self::assertSame([], $this->table('canonical_contacts')); self::assertSame([], $this->table('member_representatives'));
        $this->noDelivery();
    }

    public function test_company_with_historical_missing_birth_date_review_ledger_is_not_remigrated(): void
    {
        $id = $this->member(['company' => 'Synthetic Company', 'birth_date' => null, 'billing_recipient_id' => 1]);
        $source = $this->preview()['rows'][0]['source_hash'];
        $this->db->table('clubora.representative_billing_migrations')->insert(['tenant_id' => 1, 'member_id' => $id,
            'source_hash' => $source, 'state' => 'review', 'reason' => 'invalid_birth_date', 'selected_representative_id' => null,
            'actor_id' => 1, 'revision' => 1, 'created_at' => '2026-11-30 10:00:00', 'updated_at' => '2026-11-30 10:00:00']);
        $before = [$this->table('members'), $this->table('representative_billing_migrations'), $this->table('object_changes')];
        $plan = $this->preview();
        self::assertSame(1, $plan['counts']['ledger_review']);
        self::assertSame('invalid_birth_date', $plan['rows'][0]['reason']);
        $result = $this->apply($plan);
        self::assertSame(0, $result['changed']); self::assertSame(0, $result['ledger_created']);
        self::assertSame($before, [$this->table('members'), $this->table('representative_billing_migrations'), $this->table('object_changes')]);
        $this->noDelivery();
    }

    public function test_ambiguous_invalid_revoked_and_already_canonical_sources_record_review_only(): void
    {
        $expected = [];
        $add = function ($extra, $reason) use (&$expected) { $id = $this->member($extra); $expected[$id] = $reason; return $id; };
        $add(['mother_name' => ''], 'missing_name'); $add(['mother_email' => 'invalid'], 'invalid_email');
        $add(['father_name' => ' Private Mother '], 'ambiguous_legacy_parents');
        $add(['billing_recipient_id' => 1, 'birth_date' => null], 'invalid_birth_date');
        $add(['billing_recipient_id' => 1, 'birth_date' => '2026-02-30'], 'invalid_birth_date');
        $add(['billing_recipient_id' => 1, 'birth_date' => '2030-01-01'], 'invalid_birth_date');
        $add(['billing_recipient_id' => 4], 'invalid_email_field'); $add(['billing_recipient_id' => 5], 'missing_billing_recipient');
        $add(['billing_recipient_id' => 6], 'missing_billing_recipient');
        $add(['billing_recipient_mode' => 'self'], 'already_canonical'); $add(['archived_at' => '2026-01-01'], 'archived_member');
        $id = $add([], 'ambiguous_representatives'); $this->rep($id); $this->rep($id);
        $id = $add([], 'representative_conflict'); $this->rep($id, [], ['name' => 'Different person']);
        foreach ([['state' => 'revoked'], ['state' => 'pending'], ['is_legal' => false], ['valid_until' => '2026-11-29'], ['valid_from' => '2026-12-01']] as $extra) {
            $id = $add([], 'representative_conflict'); $this->rep($id, $extra);
        }
        $id = $add([], 'relation_conflict'); $this->rep($id, ['relation_type_id' => 11]);
        $before = [$this->table('members'), $this->table('canonical_contacts'), $this->table('member_representatives')];
        $plan = $this->preview(); self::assertSame(count($expected), $plan['counts']['review']);
        foreach ($plan['rows'] as $row) self::assertSame($expected[$row['member_id']], $row['reason']);
        $result = $this->apply($plan); self::assertSame(0, $result['changed']);
        self::assertSame($before, [$this->table('members'), $this->table('canonical_contacts'), $this->table('member_representatives')]);
        self::assertSame(count($expected), $this->db->table('clubora.representative_billing_migrations')->where('state', 'review')->count());
        $this->noDelivery();
    }

    public function test_father_selection_is_explicit_not_the_first_contact_or_a_matching_email_only(): void
    {
        $id = $this->member(['billing_recipient_id' => 3]); $this->rep($id);
        $father = $this->rep($id, ['relation_type_id' => 11], ['name' => 'Private Father', 'email' => 'private.father@example.invalid']);
        $plan = $this->preview(); self::assertSame($father, $plan['rows'][0]['selected_representative_id']);
        $this->apply($plan); self::assertSame($father, $this->db->table('clubora.members')->where('id', $id)->value('billing_representative_id'));
    }

    public function test_original_plan_replays_without_a_second_ledger_or_copy_and_source_drift_is_conflict(): void
    {
        $id = $this->member(); $plan = $this->preview(); $this->apply($plan);
        $before = [$this->table('members'), $this->table('canonical_contacts'), $this->table('member_representatives'), $this->table('representative_billing_migrations'), $this->table('object_changes')];
        self::assertSame($plan['plan_hash'], $this->preview()['plan_hash']);
        $repeat = $this->apply($plan); self::assertSame(0, $repeat['changed']); self::assertSame(0, $repeat['ledger_created']);
        self::assertSame(1, $repeat['counts']['already_migrated']);
        self::assertSame($before, [$this->table('members'), $this->table('canonical_contacts'), $this->table('member_representatives'), $this->table('representative_billing_migrations'), $this->table('object_changes')]);
        $this->db->table('clubora.members')->where('id', $id)->update(['mother_email' => 'changed@example.invalid']);
        $new = $this->preview(); self::assertSame('ledger_source_changed', $new['rows'][0]['reason']); self::assertSame(1, $new['counts']['conflict']);
        $result = $this->apply($new); self::assertSame(0, $result['ledger_created']);
        self::assertSame($before[3], $this->table('representative_billing_migrations'));
        $this->expectException(ValidationException::class); $this->apply($plan);
    }

    public function test_copied_representative_changes_and_canonical_revision_changes_never_rerun(): void
    {
        $id = $this->member(); $plan = $this->preview(); $this->apply($plan);
        $this->db->table('clubora.member_representatives')->update(['right_billing' => true]);
        self::assertSame('ledger_canonical_changed', $this->preview()['rows'][0]['reason']);
        $this->db->table('clubora.member_representatives')->update(['right_billing' => false]);
        $this->db->table('clubora.members')->where('id', $id)->update(['billing_recipient_revision' => 3]);
        self::assertSame('ledger_source_changed', $this->preview()['rows'][0]['reason']);
        self::assertCount(1, $this->table('member_representatives'));
    }

    public function test_stale_preview_rejects_the_whole_batch_before_any_ledger_or_contact_write(): void
    {
        $this->member(); $second = $this->member(['billing_recipient_id' => 3]); $plan = $this->preview();
        $this->db->table('clubora.members')->where('id', $second)->update(['father_name' => 'Changed since preview']);
        try { $this->apply($plan); self::fail('Stale source must reject apply'); } catch (ValidationException) { self::assertTrue(true); }
        foreach (['representative_billing_migrations', 'canonical_contacts', 'member_representatives', 'object_changes'] as $table) self::assertSame([], $this->table($table));
        self::assertSame(0, $this->db->table('clubora.members')->where('billing_recipient_mode', '!=', 'legacy')->count());
    }

    public function test_existing_contact_or_relation_mutation_invalidates_preview(): void
    {
        $id = $this->member(); $this->rep($id); $plan = $this->preview();
        $this->db->table('clubora.canonical_contacts')->update(['email' => 'changed@example.invalid']);
        $this->expectException(ValidationException::class); $this->apply($plan);
    }

    public function test_review_ledger_is_immutable_even_if_legacy_data_is_later_completed(): void
    {
        $id = $this->member(['mother_email' => null]); $plan = $this->preview(); $this->apply($plan);
        self::assertSame($plan['plan_hash'], $this->preview()['plan_hash']);
        self::assertSame(0, $this->apply($plan)['ledger_created']);
        $ledger = $this->table('representative_billing_migrations');
        $this->db->table('clubora.members')->where('id', $id)->update(['mother_email' => 'private.mother@example.invalid']);
        $new = $this->preview(); self::assertSame(1, $new['counts']['conflict']); $this->apply($new);
        self::assertSame($ledger, $this->table('representative_billing_migrations')); self::assertSame([], $this->table('canonical_contacts'));
    }

    public function test_authorization_is_tenant_office_active_non_api_and_fresh_despite_render_snapshot(): void
    {
        $this->member();
        foreach ([3, 4, 5, 6, 7] as $account) {
            try { $this->service->preview(Account::findOrFail($account), $this->tenant); self::fail('Unauthorized account '.$account); }
            catch (\Symfony\Component\HttpKernel\Exception\HttpException $error) { self::assertSame(403, $error->getStatusCode()); }
        }
        $plan = $this->preview();
        $request = Request::create('/livewire/update', 'POST');
        $snapshot = ['account' => 1, 'tenants' => collect([$this->tenant]), 'permissionCache' => []];
        $request->attributes->set(BackofficeReadContext::class, $snapshot); $request->attributes->set('other', 'preserved');
        $this->app->instance('request', $request);
        $this->db->table('clubora.tenant_accounts')->where('account_id', 1)->update(['role' => 'trainer']);
        try { $this->apply($plan); self::fail('Stale render role must not authorize'); }
        catch (\Symfony\Component\HttpKernel\Exception\HttpException $error) { self::assertSame(403, $error->getStatusCode()); }
        self::assertSame($snapshot, request()->attributes->get(BackofficeReadContext::class));
        self::assertSame('preserved', request()->attributes->get('other')); self::assertSame([], $this->table('representative_billing_migrations'));
    }

    public function test_hash_is_bound_to_actor_scope_day_and_unchanged_member_set(): void
    {
        $this->member(); $plan = $this->preview(limit: 1);
        try { $this->service->apply(Account::findOrFail(2), $this->tenant, $plan['plan_hash'], 0, 1); self::fail('Actor binding required'); }
        catch (ValidationException) { self::assertTrue(true); }
        $this->member();
        try { $this->apply($plan); self::fail('Scope set must be unchanged'); }
        catch (ValidationException) { self::assertTrue(true); }
        $current = $this->preview(); $this->travelTo(now()->addDay());
        $this->expectException(ValidationException::class); $this->apply($current);
    }

    public function test_missing_schema_and_invalid_scope_are_fail_closed_without_enabling_feature(): void
    {
        try { $this->preview(limit: 101); self::fail('Bound must be enforced'); } catch (ValidationException) { self::assertTrue(true); }
        $this->db->statement('DROP TABLE clubora.representative_billing_migrations');
        $this->expectException(ValidationException::class); $this->preview();
    }

    public function test_command_defaults_to_preview_and_apply_requires_explicit_matching_hash(): void
    {
        $this->member();
        $this->artisan('clubunio:legacy-billing-recipients', ['tenant' => 1, 'account' => 1])->assertExitCode(0);
        self::assertSame([], $this->table('representative_billing_migrations'));
        $this->artisan('clubunio:legacy-billing-recipients', ['tenant' => 1, 'account' => 1, '--apply' => true])->assertExitCode(2);
        self::assertSame([], $this->table('representative_billing_migrations'));
        $plan = $this->preview();
        $this->artisan('clubunio:legacy-billing-recipients', ['tenant' => 1, 'account' => 1, '--apply' => true, '--plan-hash' => $plan['plan_hash']])->assertExitCode(0);
        self::assertCount(1, $this->table('representative_billing_migrations')); $this->noDelivery();
    }

    public function test_write_failure_rolls_back_contacts_selection_and_ledger_and_logs_no_raw_payload(): void
    {
        $this->member(); $plan = $this->preview(); $before = $this->table('members');
        $this->db->unprepared("CREATE TRIGGER clubora.synthetic_ledger_failure BEFORE INSERT ON representative_billing_migrations BEGIN SELECT RAISE(ABORT, 'private.mother@example.invalid secret SQL payload'); END;");
        try { $this->apply($plan); self::fail('Synthetic ledger failure must roll back all writes'); }
        catch (\Illuminate\Database\QueryException) { self::assertTrue(true); }
        self::assertSame($before, $this->table('members'));
        foreach (['canonical_contacts', 'member_representatives', 'representative_billing_migrations', 'object_changes'] as $table) self::assertSame([], $this->table($table));
        \Illuminate\Support\Facades\Log::spy();
        $this->artisan('clubunio:legacy-billing-recipients', ['tenant' => 1, 'account' => 1, '--apply' => true, '--plan-hash' => $plan['plan_hash']])->assertExitCode(1);
        \Illuminate\Support\Facades\Log::shouldHaveReceived('warning')->once()->withArgs(function ($message, $data) {
            self::assertSame('clubunio.billing_recipient_migration.failed', $message);
            self::assertSame(['reference', 'tenant_id', 'account_id', 'exception'], array_keys($data));
            self::assertMatchesRegularExpression('/^[a-f0-9-]{36}$/', $data['reference']);
            self::assertStringNotContainsString('@', json_encode($data)); self::assertStringNotContainsString('SQL payload', json_encode($data));
            return true;
        });
        self::assertSame($before, $this->table('members')); $this->noDelivery();
    }

    public function test_cross_tenant_canonical_references_and_inactive_types_never_become_candidates(): void
    {
        $first = $this->member(); $this->rep($first, [], ['tenant_id' => 2]);
        self::assertSame('invalid_representative_reference', $this->preview()['rows'][0]['reason']);
        $this->db->table('clubora.representative_relation_types')->where('id', 10)->update(['active' => false]);
        self::assertSame('missing_relation_type', $this->preview()['rows'][0]['reason']);
        $this->apply($this->preview());
        self::assertSame('legacy', $this->db->table('clubora.members')->where('id', $first)->value('billing_recipient_mode'));
    }
}
