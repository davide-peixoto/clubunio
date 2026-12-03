<?php

namespace Tests\Feature;

use App\ClubUnio\Models\{Account, CanonicalContact, Member, MemberRepresentative, Tenant};
use App\ClubUnio\Services\{BexioContactSyncService, MemberBillingRecipientService, MemberService, WorkGuidedCapture};
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\{DB, Http, Mail};
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

final class MemberBillingRecipientTest extends TestCase
{
    private Tenant $tenant;
    private Account $office;
    private Member $child;
    private Member $adult;

    protected function setUp(): void
    {
        parent::setUp();
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-11-30 12:00', 'Europe/Zurich'));
        config(['clubunio-representatives.enabled' => true, 'clubunio-representatives.tenant_ids' => [1],
            'clubunio-parent-access.enabled' => false,
            'database.connections.clubunio' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']]);
        DB::purge('clubunio');
        $db = DB::connection('clubunio');
        $db->statement("ATTACH DATABASE ':memory:' AS clubora");
        $db->unprepared(<<<'SQL'
CREATE TABLE clubora.tenants(id integer primary key,slug text,name text,created_at text,updated_at text);
CREATE TABLE clubora.accounts(id integer primary key,username text,display_name text,active integer,api_only integer,created_at text,updated_at text);
CREATE TABLE clubora.tenant_accounts(tenant_id integer,account_id integer,role text,portal_enabled integer);
CREATE TABLE clubora.members(id integer primary key,tenant_id integer,member_number integer,company text,first_name text,last_name text,email text,birth_date text,archived_at text,billing_recipient_mode text default 'legacy',billing_representative_id integer,billing_recipient_revision integer default 1,created_at text,updated_at text);
CREATE TABLE clubora.canonical_contacts(id integer primary key,tenant_id integer,kind text,name text,contact_name text,email text,login_email text,mobile text,revision integer default 1,created_at text,updated_at text);
CREATE TABLE clubora.representative_relation_types(id integer primary key,tenant_id integer,code text,name_de text,name_en text,active integer,revision integer default 1,created_at text,updated_at text);
CREATE TABLE clubora.member_representatives(id integer primary key,tenant_id integer,member_id integer,contact_id integer,relation_type_id integer,is_legal integer,login_enabled integer,state text,valid_from text,valid_until text,right_view integer,right_schedule integer,right_documents integer,right_billing integer,right_update integer,revision integer default 1,approved_by integer,approved_at text,created_at text,updated_at text);
CREATE TABLE clubora.object_changes(id integer primary key,tenant_id integer,actor_id integer,object_type text,object_id integer,before_value text,after_value text);
CREATE TABLE clubora.account_member_links(id integer primary key,tenant_id integer,member_id integer,kind text,source text,reviewed_by integer,revision integer,updated_at text);
CREATE TABLE clubora.member_statuses(id integer primary key,tenant_id integer,active integer,ends_membership integer,restores_membership integer);
CREATE TABLE clubora.member_types(id integer primary key,tenant_id integer,active integer);
CREATE TABLE clubora.countries(id integer primary key,tenant_id integer,active integer);
CREATE TABLE clubora.genders(id integer primary key,tenant_id integer,active integer);
CREATE TABLE clubora.billing_recipients(id integer primary key,tenant_id integer,active integer,email_field text);
SQL);
        $columns = $db->getSchemaBuilder()->getColumnListing('clubora.members');
        $db->statement('ALTER TABLE clubora.member_representatives ADD COLUMN registration_id integer');
        foreach (MemberService::FIELDS as $field) {
            if (! in_array($field, $columns, true)) $db->statement('ALTER TABLE clubora.members ADD COLUMN "'.$field.'" text');
        }
        $db->table('clubora.member_statuses')->insert(['id' => 1, 'tenant_id' => 1, 'active' => true, 'ends_membership' => false, 'restores_membership' => true]);
        $db->table('clubora.member_types')->insert(['id' => 1, 'tenant_id' => 1, 'active' => true]);
        $this->tenant = new Tenant;
        $this->tenant->forceFill(['id' => 1, 'slug' => 'test', 'name' => 'Fixture'])->save();
        $this->office = new Account;
        $this->office->forceFill(['id' => 1, 'username' => 'office@example.invalid', 'active' => true, 'api_only' => false])->save();
        $db->table('clubora.tenant_accounts')->insert(['tenant_id' => 1, 'account_id' => 1, 'role' => 'office', 'portal_enabled' => true]);
        $this->child = new Member;
        $this->child->forceFill(['id' => 1, 'tenant_id' => 1, 'first_name' => 'Child', 'last_name' => 'Fixture', 'birth_date' => '2018-01-01',
            'email' => 'child@example.invalid', 'billing_recipient_mode' => 'legacy', 'billing_recipient_revision' => 1])->save();
        $this->adult = new Member;
        $this->adult->forceFill(['id' => 2, 'tenant_id' => 1, 'first_name' => 'Adult', 'last_name' => 'Fixture', 'birth_date' => '2008-11-30',
            'email' => 'adult@example.invalid', 'billing_recipient_mode' => 'legacy', 'billing_recipient_revision' => 1])->save();
        $db->table('clubora.representative_relation_types')->insert(['id' => 1, 'tenant_id' => 1, 'code' => 'grandmother', 'name_de' => 'Grossmutter', 'name_en' => 'Grandmother', 'active' => true]);
        $this->mock(BexioContactSyncService::class)->shouldReceive('remember')->andReturnNull();
        Http::preventStrayRequests();
        Mail::fake();
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        DB::purge('clubunio');
        parent::tearDown();
    }

    private function service(): MemberBillingRecipientService { return app(MemberBillingRecipientService::class); }

    private function representative(array $changes = []): MemberRepresentative
    {
        $contact = new CanonicalContact;
        $contact->forceFill(['tenant_id' => 1, 'kind' => 'person', 'name' => 'Guardian', 'email' => 'guardian@example.invalid', 'revision' => 1])->save();
        $row = new MemberRepresentative;
        $row->forceFill(array_replace(['tenant_id' => 1, 'member_id' => 1, 'contact_id' => $contact->id, 'relation_type_id' => 1,
            'is_legal' => true, 'login_enabled' => false, 'state' => 'approved', 'right_view' => false, 'right_schedule' => false,
            'right_documents' => false, 'right_billing' => false, 'right_update' => false, 'revision' => 1,
            'approved_by' => 1, 'approved_at' => '2026-11-29 10:00:00'], $changes))->save();
        return $row;
    }

    private function nominate(string $key, ?Member $member = null): Member
    {
        $member ??= $this->child;
        return $this->service()->save($this->office, $this->tenant, $member->id,
            ['billing_recipient_key' => $key, 'version' => $this->service()->version($member)]);
    }

    public function test_dropdown_always_includes_self_and_only_eligible_legal_contacts(): void
    {
        $row = $this->representative();
        $this->representative(['is_legal' => false]);
        $this->representative(['member_id' => 2]);
        $this->assertSame(['self' => trans('billing_recipients.self'), 'representative:'.$row->id => 'Guardian (Grossmutter)'], $this->service()->options($this->child));
        $this->assertArrayHasKey('self', $this->service()->options($this->adult));
    }

    public function test_nomination_is_a_delivery_choice_not_a_login_or_billing_grant(): void
    {
        $row = $this->representative();
        $member = $this->nominate('representative:'.$row->id);
        $this->assertSame('representative', $member->billing_recipient_mode);
        $identity = $this->service()->identity($member);
        $this->assertSame('guardian@example.invalid', $identity['email']);
        $this->assertSame('representative', $identity['field']);
        $this->assertFalse($row->fresh()->right_billing);
        $this->assertFalse($row->fresh()->login_enabled);
        $this->assertSame('child@example.invalid', $member->email);
        Http::assertNothingSent(); Mail::assertNothingSent();
    }

    public function test_same_selection_does_not_increment_or_create_duplicate_audit(): void
    {
        $row = $this->representative();
        $first = $this->nominate('representative:'.$row->id);
        $second = $this->nominate('representative:'.$row->id);
        $this->assertSame($first->billing_recipient_revision, $second->billing_recipient_revision);
        $this->assertSame(1, DB::connection('clubunio')->table('clubora.object_changes')->count());
    }

    public function test_self_selection_is_available_on_eighteenth_birthday(): void
    {
        $member = $this->nominate('self', $this->adult);
        $this->assertSame('self', $member->billing_recipient_mode);
        $this->assertNull($member->billing_representative_id);
        $this->assertSame('adult@example.invalid', $this->service()->identity($member)['email']);
    }

    public function test_minor_can_select_self_and_uses_own_email(): void
    {
        $member = $this->nominate('self');
        $this->assertSame('self', $member->billing_recipient_mode);
        $this->assertSame('child@example.invalid', $this->service()->identity($member)['email']);
    }

    public function test_empty_recipient_defaults_to_self_for_missing_birth_date_and_keeps_email_validation(): void
    {
        $this->child->forceFill(['birth_date' => null])->save();
        $this->assertSame('self', $this->service()->selection($this->child));
        $this->assertArrayHasKey('self', $this->service()->options($this->child));
        foreach ([null, '', '   '] as $selection) {
            $this->assertSame('self', $this->service()->validateIntake($this->tenant,
                ['billing_recipient_key' => $selection, 'email' => 'fixture@example.invalid'], []));
        }
        $this->expectException(ValidationException::class);
        $this->service()->validateIntake($this->tenant, ['billing_recipient_key' => 'self', 'email' => null], []);
    }

    public function test_foreign_member_representative_cannot_be_nominated(): void
    {
        $row = $this->representative(['member_id' => 2]);
        $this->expectException(ValidationException::class);
        $this->nominate('representative:'.$row->id);
    }

    public static function invalidFacts(): array
    {
        return [['state', 'pending'], ['state', 'revoked'], ['is_legal', false], ['valid_from', '2026-12-01'],
            ['valid_until', '2026-11-29'], ['approved_by', null], ['approved_at', null]];
    }

    #[DataProvider('invalidFacts')]
    public function test_stale_or_ineligible_grants_fail_closed(string $field, mixed $value): void
    {
        $row = $this->representative();
        $member = $this->nominate('representative:'.$row->id);
        $row->forceFill([$field => $value])->save();
        $this->assertSame(['self' => trans('billing_recipients.self')], $this->service()->options($this->child));
        $this->expectException(ValidationException::class);
        $this->service()->identity($member);
    }

    public function test_contact_edit_invalidates_pending_recipient_confirmation(): void
    {
        $row = $this->representative();
        $member = $this->nominate('representative:'.$row->id);
        $version = $this->service()->version($member);
        $row->contact->forceFill(['email' => 'changed@example.invalid', 'revision' => 2])->save();
        $this->assertNotSame($version, $this->service()->version($member));
        try {
            $this->service()->save($this->office, $this->tenant, $member->id, ['billing_recipient_key' => 'representative:'.$row->id, 'version' => $version]);
            $this->fail('A stale confirmation must be rejected');
        } catch (HttpException $e) { $this->assertSame(409, $e->getStatusCode()); }
    }

    public function test_changing_a_not_yet_selected_contact_also_invalidates_the_dropdown_version(): void
    {
        $first = $this->representative();
        $second = $this->representative();
        $member = $this->nominate('representative:'.$first->id);
        $version = $this->service()->version($member);
        $second->contact->forceFill(['email' => 'different@example.invalid', 'revision' => 2])->save();
        try {
            $this->service()->save($this->office, $this->tenant, $member->id,
                ['billing_recipient_key' => 'representative:'.$second->id, 'version' => $version]);
            $this->fail('A changed target option must require another review');
        } catch (HttpException $e) { $this->assertSame(409, $e->getStatusCode()); }
        $this->assertSame((int) $first->id, (int) $member->fresh()->billing_representative_id);
    }

    public function test_legacy_selection_requires_migration_instead_of_guessing_from_email(): void
    {
        $this->representative();
        $this->expectException(ValidationException::class);
        $this->service()->identity($this->child);
    }

    public function test_intake_key_is_stable_when_rows_are_reordered_and_removed(): void
    {
        $rows = [['client_key' => '00000000-0000-4000-8000-000000000001', 'name' => 'One', 'email' => 'one@example.invalid', 'is_legal' => true],
            ['client_key' => '00000000-0000-4000-8000-000000000002', 'name' => 'Two', 'email' => 'two@example.invalid', 'is_legal' => true]];
        $values = ['birth_date' => '2018-01-01', 'billing_recipient_key' => 'representative:'.$rows[1]['client_key']];
        $this->assertSame($values['billing_recipient_key'], $this->service()->validateIntake($this->tenant, $values, array_reverse($rows)));
        $this->expectException(ValidationException::class);
        $this->service()->validateIntake($this->tenant, $values, [$rows[0]]);
    }

    public function test_intake_rejects_duplicate_keys_and_never_uses_first_contact_as_default(): void
    {
        $row = ['client_key' => '00000000-0000-4000-8000-000000000001', 'name' => 'One', 'email' => 'one@example.invalid', 'is_legal' => true];
        $this->assertSame(['self' => trans('billing_recipients.self')], $this->service()->intakeOptions($this->tenant, [$row, $row], '2018-01-01'));
        $this->expectException(ValidationException::class);
        $this->service()->validateIntake($this->tenant, ['billing_recipient_key' => 'representative:'.$row['client_key']], [$row, $row]);
    }

    public function test_guided_capture_preserves_canonical_fields_and_drops_old_default(): void
    {
        $result = app(WorkGuidedCapture::class)->validateStep('member', ['status_id' => 1, 'type_id' => 1,
            'billing_recipient_id' => 99, 'billing_recipient_key' => 'self', 'representatives' => [], 'email' => 'adult@example.invalid'], 2, $this->tenant);
        $this->assertSame('self', $result['billing_recipient_key']);
        $this->assertArrayNotHasKey('billing_recipient_id', $result);
    }

    public function test_additive_schema_has_same_member_fk_and_does_not_rewrite_invoices_or_contacts(): void
    {
        $sql = (require base_path('database/clubunio/2026_11_30_020070_representative_billing.php'))->sql();
        $this->assertStringContainsString('FOREIGN KEY(tenant_id,id,billing_representative_id)', $sql);
        $this->assertStringContainsString("DEFAULT 'legacy'", $sql);
        $this->assertStringContainsString('UNIQUE(tenant_id,member_id)', $sql);
        $this->assertDoesNotMatchRegularExpression('/\b(?:UPDATE|DELETE|TRUNCATE)\s+clubora\.(?:members|invoices|canonical_contacts)/i', $sql);
    }

    private function createInput(): array
    {
        $key = '00000000-0000-4000-8000-000000000003';
        return ['first_name' => 'New', 'last_name' => 'Child', 'company' => null, 'birth_date' => '2018-01-01',
            'status_id' => 1, 'type_id' => 1, 'billing_recipient_key' => 'representative:'.$key,
            'representatives' => [['client_key' => $key, 'kind' => 'person', 'name' => 'Legal Contact', 'contact_name' => null,
                'email' => 'legal@example.invalid', 'login_email' => null, 'mobile' => null, 'relation_type_id' => 1,
                'is_legal' => true, 'login_enabled' => false, 'valid_from' => null, 'valid_until' => null]]];
    }

    public function test_normal_member_create_persists_contact_and_selected_recipient_atomically(): void
    {
        $member = app(MemberService::class)->create($this->office, $this->tenant, $this->createInput());
        $this->assertSame('representative', $member->billing_recipient_mode);
        $this->assertSame('legal@example.invalid', $this->service()->identity($member)['email']);
        $this->assertNull($member->billing_recipient_id);
        $this->assertSame(1, MemberRepresentative::where('member_id', $member->id)->count());
        $this->assertSame(0, DB::connection('clubunio')->table('clubora.account_member_links')->count());
    }

    public function test_normal_member_create_cannot_fall_back_to_old_lookup_or_first_contact(): void
    {
        $input = $this->createInput();
        unset($input['billing_recipient_key']);
        try { app(MemberService::class)->create($this->office, $this->tenant, $input); $this->fail('Explicit nomination required'); }
        catch (ValidationException $e) { $this->assertArrayHasKey('billing_recipient_key', $e->errors()); }
        $this->assertSame(2, Member::count());
        $this->assertSame(0, CanonicalContact::count());
        $this->assertSame(0, MemberRepresentative::count());
    }

    public function test_member_edit_uses_same_billing_policy_and_preserves_legacy_parent_values(): void
    {
        $row = $this->representative(['member_id' => 2]);
        $member = $this->nominate('self', $this->adult);
        $member->forceFill(['mother_email' => 'old@example.invalid'])->save();
        $result = app(MemberService::class)->update($this->office, $this->tenant, $member->id,
            ['_version' => MemberService::version($member), 'billing_recipient_key' => 'representative:'.$row->id]);
        $this->assertSame((int) $row->id, (int) $result->billing_representative_id);
        $this->assertSame('old@example.invalid', $result->mother_email);
    }

    public function test_corrected_adult_birth_date_and_explicit_self_nomination_save_together(): void
    {
        $member = $this->child->fresh();
        $member->forceFill(['birth_date' => '2028-02-02'])->save();
        $updated = app(MemberService::class)->update($this->office, $this->tenant, $member->id,
            ['_version' => MemberService::version($member), 'birth_date' => '1980-02-02', 'billing_recipient_key' => 'self']);
        $this->assertSame('1980-02-02', $updated->fresh()->birth_date->toDateString());
        $this->assertSame('self', $updated->fresh()->billing_recipient_mode);
        $this->assertNull($updated->fresh()->billing_representative_id);
    }

    public static function displayLocales(): array { return [['de'], ['en']]; }

    #[DataProvider('displayLocales')]
    public function test_dossier_refreshes_existing_display_record_and_loaded_relations_after_edit(string $locale): void
    {
        app()->setLocale($locale);
        \Filament\Facades\Filament::setCurrentPanel(\Filament\Facades\Filament::getPanel('clubunio'));
        \Filament\Facades\Filament::setTenant($this->tenant, isQuiet: true);
        $this->actingAs($this->office, 'clubunio');
        $db = DB::connection('clubunio');
        $db->statement('ALTER TABLE clubora.member_statuses ADD COLUMN name text');
        $db->table('clubora.member_statuses')->insert(['id' => 9, 'tenant_id' => 1, 'name' => 'Updated status', 'active' => 1, 'ends_membership' => 0, 'restores_membership' => 0]);
        $displayRecord = $this->adult->fresh()->load('status');
        $page = new \App\ClubUnio\Resources\MemberResource\Pages\ViewMember;
        $page->record = $displayRecord;
        $infolist = \App\ClubUnio\Resources\MemberResource::infolist(\Filament\Schemas\Schema::make($page)->record($displayRecord));
        $birth = $infolist->getComponent(fn ($c) => $c instanceof \Filament\Infolists\Components\TextEntry && $c->getName() === 'birth_date', withHidden: true);
        $before = $birth->getState();
        $edit = collect((new \ReflectionMethod($page, 'getHeaderActions'))->invoke($page))
            ->first(fn ($a) => $a instanceof \Filament\Actions\EditAction)->livewire($page)->record($displayRecord);
        $updated = app(MemberService::class)->update($this->office, $this->tenant, $displayRecord->id,
            ['_version' => MemberService::version($displayRecord), 'birth_date' => '1980-02-02', 'first_name' => 'Updated', 'status_id' => 9, 'billing_recipient_key' => 'self']);
        $this->assertNotSame($updated, $displayRecord);
        $edit->callAfter();
        $this->assertSame($displayRecord, $page->getRecord());
        $this->assertSame('1980-02-02', $page->getRecord()->birth_date->toDateString());
        $this->assertNotEquals($before, $birth->getState());
        $this->assertSame('Updated status', $page->getRecord()->status->name);
        $this->assertStringContainsString('Updated', $page->getTitle());
        $this->assertSame('self', $page->getRecord()->billing_recipient_mode);
        $this->assertSame(MemberService::version($updated->fresh()), MemberService::version($page->getRecord()));
        app(MemberService::class)->update($this->office, $this->tenant, $displayRecord->id,
            ['_version' => MemberService::version($page->getRecord()), 'city' => 'Second edit', 'billing_recipient_key' => 'self']);
        $edit->callAfter();
        $this->assertSame('Second edit', $page->getRecord()->city);
    }

    public function test_guided_capture_validated_payload_creates_the_same_canonical_nomination(): void
    {
        $input = $this->createInput();
        $wizard = app(WorkGuidedCapture::class);
        $first = $wizard->validateStep('member', $input, 1, $this->tenant);
        $second = $wizard->validateStep('member', $input, 2, $this->tenant);
        $member = app(MemberService::class)->create($this->office, $this->tenant, $first + $second + ['company' => null]);
        $this->assertSame('legal@example.invalid', $this->service()->identity($member)['email']);
        $this->assertSame('representative', $member->billing_recipient_mode);
    }
}
