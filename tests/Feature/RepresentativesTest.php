<?php

namespace Tests\Feature;

use App\ClubUnio\Models\{Account, Member, MemberRepresentative, Registration, Tenant};
use App\ClubUnio\Services\{MemberService, ParentAccessPolicy, ParentAccessService, RegistrationDataService, RegistrationMessageService, RegistrationParentService, RegistrationReviewService, RepresentativeService, TenantDomainService};
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\{Crypt, DB, Http, Mail};
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

final class RepresentativesTest extends TestCase
{
    private Tenant $tenant;
    private Account $office;
    private Account $parent;
    private Member $child;

    protected function setUp(): void
    {
        parent::setUp();
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-11-30 12:00:00', 'Europe/Zurich'));
        config(['clubunio-representatives.enabled' => true, 'clubunio-parent-access.enabled' => true,
            'clubunio-representatives.tenant_ids' => [1],
            'clubunio-verein-oidc.issuer' => 'https://identity.example.invalid',
            'database.connections.clubunio' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']]);
        DB::purge('clubunio');
        $db = DB::connection('clubunio');
        $db->statement("ATTACH DATABASE ':memory:' AS clubora");
        $db->unprepared(<<<'SQL'
CREATE TABLE clubora.tenants(id integer primary key,slug text,name text,created_at text,updated_at text);
CREATE TABLE clubora.accounts(id integer primary key,username text,display_name text,password text,active integer default 1,api_only integer default 0,created_at text,updated_at text);
CREATE TABLE clubora.tenant_accounts(tenant_id integer,account_id integer,role text,portal_enabled integer default 1);
CREATE TABLE clubora.members(id integer primary key,tenant_id integer,member_number integer,company text,first_name text,last_name text,email text,birth_date text,mother_email text,father_email text,status_id integer,exit_date text,archived_at text,billing_recipient_mode text default 'legacy',billing_representative_id integer,billing_recipient_revision integer default 0,created_at text,updated_at text);
CREATE TABLE clubora.member_statuses(id integer primary key,tenant_id integer,ends_membership integer,active integer,restores_membership integer);
CREATE TABLE clubora.member_types(id integer primary key,tenant_id integer,active integer);
CREATE TABLE clubora.account_member_links(id integer primary key,tenant_id integer,account_id integer,member_id integer,kind text,state text,source text,representative_id integer,revision integer default 1,reviewed_by integer,reviewed_at text,adult_consent_at text,adult_consent_by integer,adult_consent_source text,created_at text,updated_at text);
CREATE TABLE clubora.account_parent_email_proofs(account_id integer primary key,email text,verified_at text,issuer_hash text);
CREATE TABLE clubora.object_changes(id integer primary key,tenant_id integer,actor_id integer,object_type text,object_id integer,before_value text,after_value text);
CREATE TABLE clubora.representative_relation_types(id integer primary key,tenant_id integer,code text,name_de text,name_en text,active integer default 1,revision integer default 1,created_at text,updated_at text);
CREATE TABLE clubora.canonical_contacts(id integer primary key,tenant_id integer,kind text,name text,contact_name text,email text,login_email text,mobile text,revision integer default 1,created_at text,updated_at text);
CREATE TABLE clubora.member_representatives(id integer primary key,tenant_id integer,member_id integer,contact_id integer,relation_type_id integer,is_legal integer,login_enabled integer,state text,valid_from text,valid_until text,right_view integer default 1,right_schedule integer default 0,right_documents integer default 0,right_billing integer default 0,right_update integer default 0,revision integer default 1,approved_by integer,approved_at text,registration_id integer,created_at text,updated_at text);
CREATE TABLE clubora.registrations(id integer primary key,tenant_id integer,first_name text,last_name text,email text,birth_date text,city text,status_id integer,active integer,revision integer,details_complete integer,applicant_encrypted text,submitted_at text,created_at text,updated_at text);
CREATE TABLE clubora.registration_statuses(id integer primary key,tenant_id integer,active integer,workflow_key text);
CREATE TABLE clubora.countries(id integer primary key,tenant_id integer,active integer);
CREATE TABLE clubora.genders(id integer primary key,tenant_id integer,active integer);
CREATE TABLE clubora.billing_recipients(id integer primary key,tenant_id integer,active integer,email_field text);
CREATE TABLE clubora.public_registration_submissions(request_id text,tenant_id integer,registration_id integer);
SQL);
        $this->tenant = new Tenant;
        $this->tenant->forceFill(['id' => 1, 'slug' => 'fixture', 'name' => 'Fixture'])->save();
        $this->office = $this->account(1, 'office');
        $this->parent = $this->account(2, 'member');
        $this->child = new Member;
        $this->child->forceFill(['id' => 1, 'tenant_id' => 1, 'first_name' => 'Child', 'birth_date' => '2018-01-01'])->save();
        $db->table('clubora.representative_relation_types')->insert(['id' => 1, 'tenant_id' => 1, 'code' => 'mother', 'name_de' => 'Mutter', 'name_en' => 'Mother', 'active' => 1]);
        foreach (['countries', 'genders', 'billing_recipients', 'registration_statuses'] as $table) {
            $extra = match ($table) { 'billing_recipients' => ['email_field' => 'email'], 'registration_statuses' => ['workflow_key' => 'submitted'], default => [] };
            $db->table('clubora.'.$table)->insert(['id' => 1, 'tenant_id' => 1, 'active' => 1] + $extra);
        }
        $db->table('clubora.member_statuses')->insert(['id' => 1, 'tenant_id' => 1, 'active' => 1, 'restores_membership' => 1, 'ends_membership' => 0]);
        $db->table('clubora.member_types')->insert(['id' => 1, 'tenant_id' => 1, 'active' => 1]);
        Http::preventStrayRequests(); Mail::fake();
        $this->mock(\App\ClubUnio\Services\BexioContactSyncService::class)->shouldReceive('remember')->andReturnNull();
        app(\App\ClubUnio\Services\BexioContactSyncService::class)->shouldReceive('rememberContact')->byDefault()->andReturn([]);
    }

    protected function tearDown(): void { CarbonImmutable::setTestNow(); DB::purge('clubunio'); parent::tearDown(); }

    private function account(int $id, string $role): Account
    {
        $account = new Account;
        $account->forceFill(['id' => $id, 'username' => 'account'.$id.'@example.invalid', 'display_name' => 'Fixture', 'active' => true, 'api_only' => false])->save();
        DB::connection('clubunio')->table('clubora.tenant_accounts')->insert(['tenant_id' => 1, 'account_id' => $id, 'role' => $role, 'portal_enabled' => 1]);
        return $account;
    }

    private function contact(array $extra = []): array
    {
        return array_replace(['client_key' => 'dd6a39a8-579b-4b07-973e-130ee6e44330', 'kind' => 'person', 'name' => 'Guardian', 'contact_name' => null,
            'email' => 'guardian@example.invalid', 'login_email' => 'guardian@example.invalid', 'mobile' => null,
            'relation_type_id' => 1, 'is_legal' => true, 'login_enabled' => true, 'valid_from' => null, 'valid_until' => null], $extra);
    }

    private function officeInput(array $extra = []): array
    {
        return array_replace(array_diff_key($this->contact(), ['client_key' => true]), ['revision' => 0, 'state' => 'approved', 'right_view' => true,
            'right_schedule' => false, 'right_documents' => false, 'right_billing' => false, 'right_update' => false], $extra);
    }

    private function save(array $extra = [], ?int $id = null): MemberRepresentative
    {
        return app(RepresentativeService::class)->save($this->office, $this->tenant, $this->child, $id, $this->officeInput($extra));
    }

    public function test_verified_minor_parent_repair_preserves_other_rights_and_is_idempotent(): void
    {
        $this->parent->forceFill(['username' => 'guardian@example.invalid'])->save();
        $this->child->forceFill(['mother_email' => 'guardian@example.invalid'])->save();
        DB::connection('clubunio')->table('clubora.account_parent_email_proofs')->insert(['account_id' => $this->parent->id,
            'email' => 'guardian@example.invalid', 'verified_at' => now(), 'issuer_hash' => 'fixture']);
        $rep = $this->save(['login_enabled' => false, 'login_email' => null, 'right_view' => false]);
        // The older fixture predates the native membership primary key.
        DB::connection('clubunio')->statement('ALTER TABLE clubora.tenant_accounts ADD COLUMN id integer');
        DB::connection('clubunio')->table('clubora.tenant_accounts')->update(['id' => 1]);
        DB::connection('clubunio')->table('clubora.tenant_accounts')->where('account_id', $this->parent->id)->update(['id' => 2, 'portal_enabled' => false]);
        $repair = app(\App\ClubUnio\Services\VerifiedMinorParentRepair::class);
        $this->assertTrue($repair->repair($this->office, $this->tenant, $this->parent, $this->child, $rep->id, 1)['changed']);
        $this->assertTrue(app(\App\ClubUnio\Services\MemberAccessService::class)->represented($this->parent, $this->tenant, false, 'schedule')->whereKey($this->child->id)->exists());
        $this->assertFalse($rep->fresh()->right_billing);
        $this->assertFalse($rep->fresh()->right_documents);
        $this->assertFalse($rep->fresh()->right_update);
        $before = DB::connection('clubunio')->table('clubora.object_changes')->count();
        $this->assertFalse($repair->repair($this->office, $this->tenant, $this->parent, $this->child, $rep->id, 1)['changed']);
        $this->assertSame($before, DB::connection('clubunio')->table('clubora.object_changes')->count());
    }

    public function test_minor_parent_repair_requires_an_existing_verified_email_proof(): void
    {
        $this->parent->forceFill(['username' => 'guardian@example.invalid'])->save();
        $this->child->forceFill(['mother_email' => 'guardian@example.invalid'])->save();
        $rep = $this->save(['login_enabled' => false, 'login_email' => null]);
        try {
            app(\App\ClubUnio\Services\VerifiedMinorParentRepair::class)->repair($this->office, $this->tenant, $this->parent, $this->child, $rep->id, 1);
            $this->fail('An unverified parent must not gain access');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            $this->assertSame(409, $e->getStatusCode());
            $this->assertFalse($rep->fresh()->login_enabled);
        }
    }

    public function test_minor_parent_login_preserves_a_different_existing_business_contact(): void
    {
        DB::connection('clubunio')->statement('ALTER TABLE clubora.members ADD COLUMN mother_name text');
        $this->parent->forceFill(['username' => 'guardian@example.invalid', 'display_name' => 'Guardian'])->save();
        $this->child->forceFill(['mother_email' => 'guardian@example.invalid', 'mother_name' => 'Guardian'])->save();
        DB::connection('clubunio')->table('clubora.account_parent_email_proofs')->insert(['account_id' => $this->parent->id,
            'email' => 'guardian@example.invalid', 'verified_at' => now(), 'issuer_hash' => 'fixture']);
        $rep = $this->save(['email' => 'work@example.invalid', 'login_enabled' => false, 'login_email' => null]);
        $before = $rep->contact->getAttributes();
        $repair = app(\App\ClubUnio\Services\VerifiedMinorParentRepair::class);
        $result = $repair->repair($this->office, $this->tenant, $this->parent, $this->child, $rep->id, 1);
        $this->assertNotSame($rep->id, $result['representative']);
        $this->assertSame($before, $rep->contact()->first()->getAttributes());
        $this->assertFalse($rep->fresh()->login_enabled);
        $this->assertFalse($repair->repair($this->office, $this->tenant, $this->parent, $this->child, $rep->id, 1)['changed']);
        $this->assertSame(2, MemberRepresentative::count());
    }

    public function test_minor_parent_repair_cannot_approve_an_adult_child(): void
    {
        $this->child->forceFill(['birth_date' => '2000-01-01'])->save();
        $rep = $this->save(['login_enabled' => false, 'login_email' => null]);
        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        app(\App\ClubUnio\Services\VerifiedMinorParentRepair::class)->repair($this->office, $this->tenant, $this->parent, $this->child, $rep->id, 1);
    }

    public function test_representative_tab_uses_the_real_scoped_table_query(): void
    {
        \Filament\Facades\Filament::setCurrentPanel(\Filament\Facades\Filament::getPanel('clubunio'));
        $this->actingAs($this->office, 'clubunio');
        \Filament\Facades\Filament::setTenant($this->tenant);
        $representative = $this->save();
        $db = DB::connection('clubunio');
        $foreign = (array) $db->table('clubora.member_representatives')->where('id', $representative->id)->first();
        $db->table('clubora.member_representatives')->insert(array_replace($foreign, ['id'=>9001,'tenant_id'=>99]));
        $otherMember = array_replace($foreign, ['id'=>9002,'member_id'=>99]);
        $db->table('clubora.member_representatives')->insert($otherMember);
        $manager = new \App\ClubUnio\Resources\Relations\RepresentativesRelationManager;
        $manager->ownerRecord = $this->child;
        $manager->pageClass = \App\ClubUnio\Resources\MemberResource\Pages\ViewMember::class;
        foreach (['de','en'] as $locale) {
            app()->setLocale($locale);
            $table = $manager->table(\Filament\Tables\Table::make($manager)->relationship(fn () => $this->child->representatives()));
            $rows = $table->getQuery()->get();
            $this->assertSame([$representative->id], $rows->pluck('id')->all());
            $this->assertTrue($rows->sole()->relationLoaded('contact'));
            $this->assertTrue($rows->sole()->relationLoaded('relationType'));
            $this->assertSame('Guardian', $rows->sole()->contact->name);
            \Livewire\Livewire::test(\App\ClubUnio\Resources\Relations\RepresentativesRelationManager::class,
                ['ownerRecord'=>$this->child, 'pageClass'=>\App\ClubUnio\Resources\MemberResource\Pages\ViewMember::class])
                ->assertStatus(200)->assertSee('Guardian')->assertSee(trans('representatives.add'));
        }
        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        $this->actingAs($this->parent, 'clubunio');
        $manager->table(\Filament\Tables\Table::make($manager));
    }

    private function verify(?Account $account = null, string $email = 'guardian@example.invalid'): void
    {
        app(ParentAccessService::class)->verifiedLogin($account ?? $this->parent, (object) [
            'email' => $email, 'email_verified' => true, 'iss' => 'https://identity.example.invalid'], $this->tenant);
    }

    private function link(): object { return DB::connection('clubunio')->table('clubora.account_member_links')->where('account_id', 2)->sole(); }

    private function billingIntake(array $extra = []): array
    {
        return array_replace(['first_name' => 'Applicant', 'last_name' => 'Fixture', 'email' => null,
            'birth_date' => '2018-01-01', 'city' => 'Town', 'street' => 'Street', 'postal_code' => '1234',
            'country_id' => 1, 'nationality_id' => 1, 'gender_id' => 1,
            'billing_recipient_key' => 'representative:'.$this->contact()['client_key'],
            'representatives' => [$this->contact(['login_enabled' => false, 'login_email' => null])]], $extra);
    }

    public function test_representative_save_refreshes_recipient_outbox_after_contact_and_audit_persist(): void
    {
        app(\App\ClubUnio\Services\BexioContactSyncService::class)->shouldReceive('rememberContact')->once()
            ->withArgs(function ($actor, $tenant, $contactId) {
                $this->assertSame($this->office, $actor);
                $this->assertSame($this->tenant, $tenant);
                $row = MemberRepresentative::where('contact_id', $contactId)->sole();
                $this->assertSame('Changed email', $row->contact->name);
                $this->assertSame(1, $row->revision);
                $this->assertSame(1, DB::connection('clubunio')->table('clubora.object_changes')->where('object_type', 'member_representatives')->count());
                $this->assertGreaterThan(0, DB::connection('clubunio')->transactionLevel());
                return true;
            })->andReturn([]);
        $this->save(['name' => 'Changed email']);
        Http::assertNothingSent(); Mail::assertNothingSent();
    }

    private function billingRegistration(array $extra = []): Registration
    {
        $values = $this->billingIntake($extra);
        $r = new Registration;
        $r->forceFill(array_intersect_key($values, array_flip(RegistrationDataService::CORE)) + ['tenant_id' => 1,
            'active' => true, 'revision' => 1, 'details_complete' => true,
            'applicant_encrypted' => Crypt::encryptString(json_encode(array_diff_key($values, array_flip(RegistrationDataService::CORE)), JSON_THROW_ON_ERROR))])->save();
        return $r;
    }

    public function test_empty_canonical_intake_defaults_to_self_and_never_picks_a_parent(): void
    {
        $this->mock(RegistrationMessageService::class)->shouldReceive('record')->twice();
        $r=app(RegistrationDataService::class)->save($this->office,$this->tenant,null,
            $this->billingIntake(['billing_recipient_key'=>null,'billing_recipient_id'=>1,'email'=>'self@example.invalid']));
        $this->assertSame('self',app(RegistrationDataService::class)->values($r)['billing_recipient_key']);
        $this->assertSame(0,MemberRepresentative::count());
    }

    public function test_billing_selection_is_encrypted_and_does_not_require_a_child_email_or_login(): void
    {
        $this->mock(RegistrationMessageService::class)->shouldReceive('record')->twice();
        $r = app(RegistrationDataService::class)->save($this->office, $this->tenant, null, $this->billingIntake());
        $values = app(RegistrationDataService::class)->values($r);
        $this->assertSame($this->billingIntake()['billing_recipient_key'], $values['billing_recipient_key']);
        $this->assertNull($r->email);
        $this->assertArrayNotHasKey('billing_recipient_id', $values);
        $this->assertStringNotContainsString('representative:', $r->applicant_encrypted);
        $this->assertSame(0, MemberRepresentative::count());
        $this->verify();
        $this->assertSame(0, DB::connection('clubunio')->table('clubora.account_member_links')->count());
        Http::assertNothingSent(); Mail::assertNothingSent();
    }

    public function test_billing_self_is_allowed_for_minors_and_adults(): void
    {
        $this->mock(RegistrationMessageService::class)->shouldReceive('record')->times(4);
        $minor=app(RegistrationDataService::class)->save($this->office,$this->tenant,null,
            $this->billingIntake(['billing_recipient_key'=>'self','email'=>'self@example.invalid']));
        $this->assertSame('self',app(RegistrationDataService::class)->values($minor)['billing_recipient_key']);
        $r = app(RegistrationDataService::class)->save($this->office, $this->tenant, null,
            $this->billingIntake(['birth_date' => '2008-11-30', 'billing_recipient_key' => 'self',
                'email' => 'self@example.invalid', 'representatives' => [], 'mother_name' => 'Legacy data retained']));
        $values = app(RegistrationDataService::class)->values($r);
        $this->assertSame('self', $values['billing_recipient_key']);
        $this->assertSame([], $values['representatives']);
        $this->assertSame('Legacy data retained', $values['mother_name']);
    }

    public function test_intake_client_keys_are_optional_but_if_present_must_be_unique_uuids(): void
    {
        $service = app(RepresentativeService::class);
        $withoutKey = array_diff_key($this->contact(), ['client_key' => true]);
        $this->assertArrayNotHasKey('client_key', $service->intake($this->tenant, ['representatives' => [$withoutKey]])[0]);
        foreach ([[$this->contact(['client_key' => 'not-a-uuid'])],
            [$this->contact(), $this->contact(['client_key' => strtoupper($this->contact()['client_key'])])]] as $rows) {
            try { $service->intake($this->tenant, ['representatives' => $rows]); $this->fail('Invalid client key accepted'); }
            catch (ValidationException $e) { $this->assertNotEmpty($e->errors()); }
        }
        $this->assertSame(0, MemberRepresentative::count());
    }

    public function test_billing_never_selects_a_nonlegal_expired_future_or_emailless_contact(): void
    {
        $legal = $this->contact(['client_key' => 'dd6a39a8-579b-4b07-973e-130ee6e44331']);
        foreach ([['is_legal' => false], ['valid_until' => '2026-11-29'], ['valid_from' => '2026-12-01'],
            ['email' => null, 'login_enabled' => false]] as $change) {
            try {
                app(RegistrationDataService::class)->save($this->office, $this->tenant, null,
                    $this->billingIntake(['representatives' => [$this->contact($change), $legal]]));
                $this->fail('Ineligible nominee accepted');
            } catch (ValidationException $e) { $this->assertArrayHasKey('billing_recipient_key', $e->errors()); }
        }
        $this->assertSame(0, Registration::count());
    }

    public function test_intake_billing_options_use_only_legal_current_rows_without_login_requirements(): void
    {
        $service = app(\App\ClubUnio\Services\MemberBillingRecipientService::class);
        $rows = $this->billingIntake()['representatives'];
        $this->assertSame(['self'=>trans('billing_recipients.self'),$this->billingIntake()['billing_recipient_key'] => 'Guardian'], $service->intakeOptions($this->tenant, $rows, '2018-01-01'));
        $this->assertArrayHasKey('self', $service->intakeOptions($this->tenant, $rows, '2008-11-30'));
        $this->assertSame(['self'=>trans('billing_recipients.self')], $service->intakeOptions($this->tenant, [$this->contact(['is_legal' => false])], '2018-01-01'));
        $this->assertSame(['self'=>trans('billing_recipients.self')], $service->intakeOptions($this->tenant, [$this->contact(['valid_until' => '2026-11-29'])], '2018-01-01'));
    }

    public function test_office_member_creation_returns_map_without_saving_client_keys_or_nominating_billing(): void
    {
        $service = app(RepresentativeService::class);
        $rows = $service->intake($this->tenant, $this->billingIntake());
        $map = DB::connection('clubunio')->transaction(fn () => $service->createForMember($this->office, $this->tenant, $this->child, $rows));
        $row = MemberRepresentative::sole();
        $this->assertSame([$rows[0]['client_key'] => $row->id], $map);
        $this->assertArrayNotHasKey('client_key', $row->getAttributes());
        $this->assertArrayNotHasKey('client_key', $row->contact->getAttributes());
        $this->assertNull($row->registration_id);
        $this->assertFalse($row->login_enabled);
        $this->assertFalse($row->right_billing);
        $this->assertSame('legacy', $this->child->fresh()->billing_recipient_mode);
        $this->assertNull($this->child->fresh()->billing_representative_id);
        $this->assertSame(0, DB::connection('clubunio')->table('clubora.account_member_links')->count());
    }

    public function test_empty_creation_for_existing_member_does_not_synthesize_legacy_contacts(): void
    {
        $this->child->forceFill(['mother_email' => 'legacy@example.invalid'])->save();
        $map = DB::connection('clubunio')->transaction(fn () => app(RepresentativeService::class)
            ->createForMember($this->office, $this->tenant, $this->child, []));
        $this->assertSame([], $map);
        $this->assertSame(0, MemberRepresentative::count());
        $this->assertSame('legacy@example.invalid', $this->child->fresh()->mother_email);
        $this->assertSame(0, DB::connection('clubunio')->table('clubora.object_changes')->count());
    }

    public function test_nonoffice_cannot_use_member_creation_helper(): void
    {
        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        DB::connection('clubunio')->transaction(fn () => app(RepresentativeService::class)
            ->createForMember($this->parent, $this->tenant, $this->child, $this->billingIntake()['representatives']));
    }

    public function test_acceptance_rejects_missing_nomination_before_member_or_document_sideeffects(): void
    {
        $r = $this->billingRegistration(['billing_recipient_key' => null, 'billing_recipient_id' => 1]);
        $this->mock(RegistrationReviewService::class)->shouldReceive('canReview')->andReturnTrue();
        $this->mock(MemberService::class)->shouldNotReceive('fromRegistration');
        try {
            DB::connection('clubunio')->transaction(fn () => app(\App\ClubUnio\Services\RegistrationAcceptanceService::class)
                ->accept($this->office, $this->tenant, $r, []));
            $this->fail('Legacy registration was silently nominated');
        } catch (ValidationException $e) { $this->assertArrayHasKey('billing_recipient_key', $e->errors()); }
        $this->assertSame(0, MemberRepresentative::count());
        $this->assertSame('legacy', $this->child->fresh()->billing_recipient_mode);
    }

    public function test_approval_uses_the_new_form_uuid_selection_and_not_the_old_member_or_lookup_id(): void
    {
        $db = DB::connection('clubunio');
        $db->unprepared('CREATE TABLE clubora.document_uploads(tenant_id integer,kind text,object_id integer,state text); CREATE TABLE clubora.registration_documents(tenant_id integer,registration_id integer,active integer,kind text);');
        $second = $this->contact(['client_key' => 'dd6a39a8-579b-4b07-973e-130ee6e44331',
            'name' => 'Explicit new nominee', 'email' => 'new@example.invalid', 'login_enabled' => false, 'login_email' => null]);
        $r = $this->billingRegistration(['representatives' => [$this->billingIntake()['representatives'][0], $second], 'billing_recipient_id' => 1]);
        $this->mock(RegistrationReviewService::class)->shouldReceive('canReview')->andReturnTrue();
        $this->mock(MemberService::class)->shouldReceive('fromRegistration')->once()->withArgs(function ($actor, $tenant, $registration) use ($second) {
            $values = app(RegistrationDataService::class)->values($registration);
            $this->assertSame('representative:'.$second['client_key'], $values['billing_recipient_key']);
            $this->assertArrayNotHasKey('billing_recipient_id', $values);
            return true;
        })->andReturn($this->child);
        $member = $db->transaction(fn () => app(\App\ClubUnio\Services\RegistrationAcceptanceService::class)->accept($this->office, $this->tenant, $r,
            ['member_type_id' => 1, 'billing_recipient_key' => 'representative:'.$second['client_key']]));
        $this->assertSame('representative', $member->billing_recipient_mode);
        $this->assertSame('new@example.invalid', $member->fresh()->billingRepresentative->contact->email);
        $this->assertSame(2, MemberRepresentative::count());
        $this->assertFalse($member->fresh()->billingRepresentative->right_billing);
        $this->assertFalse($member->fresh()->billingRepresentative->login_enabled);
        Http::assertNothingSent(); Mail::assertNothingSent();
    }

    public function test_invalid_or_stale_registration_nomination_holds_messages_without_legacy_fallback(): void
    {
        $r = $this->billingRegistration(['billing_recipient_key' => 'representative:dd6a39a8-579b-4b07-973e-130ee6e44339',
            'email' => 'must-not-fallback@example.invalid', 'billing_recipient_id' => 1]);
        $this->assertNull(app(RegistrationMessageService::class)->prepare($this->tenant, $r, 'registration.received'));
        Http::assertNothingSent(); Mail::assertNothingSent();
    }

    public function test_accepted_registration_messages_recheck_current_contact_and_revocation_not_the_snapshot(): void
    {
        DB::connection('clubunio')->unprepared('CREATE TABLE clubora.team_seasons(id integer,tenant_id integer,label text);');
        $row = $this->save(['email' => 'current@example.invalid', 'login_email' => null, 'login_enabled' => false]);
        $this->child->forceFill(['billing_recipient_mode' => 'representative', 'billing_representative_id' => $row->id,
            'email' => 'must-not-fallback@example.invalid'])->save();
        $r = $this->billingRegistration();
        $r->forceFill(['member_id' => $this->child->id, 'accepted_at' => now()]);
        $this->mock(\App\ClubUnio\Services\MessageTemplateService::class)->shouldReceive('renderForEmail')->once()
            ->with($this->tenant, 'registration.accepted', \Mockery::type('array'), 'current@example.invalid')
            ->andReturn(['title' => 'Fixture', 'body' => 'Fixture']);
        $service = app(RegistrationMessageService::class);
        $this->assertSame('current@example.invalid', $service->prepare($this->tenant, $r, 'registration.accepted')['intended_to']);
        DB::connection('clubunio')->table('clubora.member_representatives')->where('id', $row->id)->update(['state' => 'revoked']);
        $this->assertNull($service->prepare($this->tenant, $r, 'registration.accepted'));
        Http::assertNothingSent(); Mail::assertNothingSent();
    }

    public function test_registration_message_uses_explicit_recipient_without_login_or_financial_rights(): void
    {
        DB::connection('clubunio')->unprepared('CREATE TABLE clubora.team_seasons(id integer,tenant_id integer,label text);');
        $r = $this->billingRegistration(['email' => 'child@example.invalid', 'mother_email' => 'old@example.invalid']);
        $this->mock(\App\ClubUnio\Services\MessageTemplateService::class)->shouldReceive('renderForEmail')->once()
            ->with($this->tenant, 'registration.received', \Mockery::type('array'), 'guardian@example.invalid')
            ->andReturn(['title' => 'Fixture', 'body' => 'Fixture']);
        $payload = app(RegistrationMessageService::class)->prepare($this->tenant, $r, 'registration.received');
        $this->assertSame('guardian@example.invalid', $payload['intended_to']);
        $this->assertSame(0, MemberRepresentative::count());
        $this->assertSame(0, DB::connection('clubunio')->table('clubora.account_member_links')->count());
    }

    public function test_feature_off_keeps_legacy_intake_and_creates_no_canonical_rows(): void
    {
        config(['clubunio-representatives.enabled' => false]);
        $this->mock(RegistrationMessageService::class)->shouldReceive('record')->twice();
        $values = array_diff_key($this->billingIntake(['email' => 'legacy@example.invalid', 'billing_recipient_id' => 1]),
            ['billing_recipient_key' => true, 'representatives' => true]);
        $r = app(RegistrationDataService::class)->save($this->office, $this->tenant, null, $values);
        $saved = app(RegistrationDataService::class)->values($r);
        $this->assertSame(1, $saved['billing_recipient_id']);
        $this->assertArrayNotHasKey('billing_recipient_key', $saved);
        $this->assertSame(0, MemberRepresentative::count());
    }

    public function test_public_complete_intake_accepts_one_explicit_legal_recipient_without_legacy_parents(): void
    {
        $this->mock(\App\ClubUnio\Services\PublicWebService::class)->shouldReceive('authorize')->andReturnNull();
        $this->mock(RegistrationMessageService::class)->shouldReceive('record')->twice();
        $values = $this->billingIntake(['house_number' => '1', 'birth_place' => 'Town', 'mobile' => '0780000000', 'has_previous_club' => 'N']);
        $r = app(RegistrationDataService::class)->submitPublic($this->tenant, $values, 'dd6a39a8-579b-4b07-973e-130ee6e44332', '7561234567890');
        $stored = app(RegistrationDataService::class)->values($r);
        $this->assertSame($values['billing_recipient_key'], $stored['billing_recipient_key']);
        $this->assertSame('7561234567890', $stored['ahv']);
        $this->assertCount(1, $stored['representatives']);
        $this->assertSame(0, MemberRepresentative::count());
        $this->assertSame(0, DB::connection('clubunio')->table('clubora.account_member_links')->count());
        $this->assertArrayNotHasKey('ahv', app(RegistrationDataService::class)->formValues($r));
    }

    public function test_public_intake_also_rejects_a_missing_legal_contact_server_side(): void
    {
        $this->mock(\App\ClubUnio\Services\PublicWebService::class)->shouldReceive('authorize')->andReturnNull();
        $values = $this->billingIntake(['house_number' => '1', 'birth_place' => 'Town', 'mobile' => '0780000000', 'has_previous_club' => 'N',
            'representatives' => [$this->contact(['is_legal' => false])], 'billing_recipient_key' => 'self', 'email' => 'child@example.invalid']);
        try {
            app(RegistrationDataService::class)->submitPublic($this->tenant, $values, 'dd6a39a8-579b-4b07-973e-130ee6e44332', '7561234567890');
            $this->fail('Public U18 legal requirement bypassed');
        } catch (ValidationException $e) { $this->assertArrayHasKey('representatives', $e->errors()); }
        $this->assertSame(0, Registration::count());
        $this->assertSame(0, DB::connection('clubunio')->table('clubora.public_registration_submissions')->count());
    }

    public function test_web_canonical_billing_picker_renders_translated_without_legacy_inputs_or_preselection(): void
    {
        $this->mock(TenantDomainService::class)->shouldReceive('brand')->andReturnNull();
        request()->setLaravelSession(session()->driver());
        foreach (['de', 'en'] as $locale) {
            app()->setLocale($locale);
            session()->flashInput(['birth_date' => '2018-01-01', 'representatives' => [$this->contact()]]);
            $html = $this->view('clubunio.public.registration', ['tenant' => $this->tenant, 'form' => ['id' => 'fixture'],
                'errors' => new \Illuminate\Support\ViewErrorBag, 'representativesEnabled' => true, 'canonicalBillingEnabled' => true,
                'representativeRelations' => app(RepresentativeService::class)->relationOptions($this->tenant),
                'choices' => array_fill_keys(['gender_id','nationality_id','country_id','billing_recipient_id'], [])]);
            $html->assertSee(trans('billing_recipients.label'))->assertSee(trans('billing_recipients.choose'))
                ->assertSee('name="billing_recipient_key"', false)->assertSee('name="representatives[0][client_key]"', false)
                ->assertDontSee('name="billing_recipient_id"', false)->assertDontSee('name="mother_email"', false)
                ->assertSee('value="self"', false)->assertDontSee('billing_recipients.', false);
            $this->assertDoesNotMatchRegularExpression('/<option[^>]*value="representative:[^"]*"[^>]*selected/', (string) $html);
        }
    }

    public function test_filament_canonical_applicant_uses_shared_intake_selector_without_legacy_sources(): void
    {
        \Filament\Facades\Filament::setCurrentPanel(\Filament\Facades\Filament::getPanel('clubunio'));
        $this->actingAs($this->office, 'clubunio');
        \Filament\Facades\Filament::setTenant($this->tenant);
        $fields = \App\ClubUnio\Resources\RegistrationFields::applicant();
        $names = array_map(fn ($field) => $field->getName(), $fields);
        $this->assertContains('representatives', $names);
        $this->assertContains('billing_recipient_key', $names);
        foreach (['billing_recipient_id','mother_name','mother_email','father_name','father_email'] as $legacy) $this->assertNotContains($legacy, $names);
        $select = \App\ClubUnio\Resources\RepresentativeFields::intakeBilling($this->tenant);
        $this->assertSame('self',$select->getDefaultState());
        $this->assertSame(trans('billing_recipients.label'), $select->getLabel());
        config(['clubunio-representatives.enabled' => false]);
        $legacy = array_map(fn ($field) => $field->getName(), \App\ClubUnio\Resources\RegistrationFields::applicant());
        $this->assertContains('billing_recipient_id', $legacy);
        $this->assertContains('mother_email', $legacy);
        $this->assertNotContains('billing_recipient_key', $legacy);
    }

    public function test_u18_requires_one_legal_contact_but_not_both_parents_and_adults_are_optional(): void
    {
        $service = app(RepresentativeService::class);
        $rows = $service->intake($this->tenant, ['birth_date' => '2018-01-01', 'representatives' => [$this->contact()]]);
        $this->assertCount(1, $rows);
        try { $service->intake($this->tenant, ['birth_date' => '2018-01-01', 'mother_name' => 'Mother']); $this->fail('Legacy parent was silently copied'); }
        catch (ValidationException $e) { $this->assertArrayHasKey('representatives', $e->errors()); }
        $this->assertSame([], $service->intake($this->tenant, ['birth_date' => '2008-11-30', 'representatives' => []]));
        $this->expectException(ValidationException::class);
        $service->intake($this->tenant, ['birth_date' => '2008-12-01', 'representatives' => [$this->contact(['is_legal' => false])]]);
    }

    public function test_registration_service_enforces_u18_for_backend_and_private_api_save(): void
    {
        $this->expectException(ValidationException::class);
        app(RegistrationDataService::class)->save($this->office, $this->tenant, null, ['first_name' => 'New', 'last_name' => 'Child',
            'email' => 'child@example.invalid', 'birth_date' => '2018-01-01', 'city' => 'Fixture', 'street' => 'Fixture', 'postal_code' => '1234',
            'country_id' => 1, 'nationality_id' => 1, 'gender_id' => 1, 'billing_recipient_id' => 1, 'representatives' => []]);
    }

    public function test_submission_is_encrypted_and_never_grants_pending_registration_access(): void
    {
        $this->mock(RegistrationMessageService::class)->shouldReceive('record')->twice();
        $r = app(RegistrationDataService::class)->save($this->office, $this->tenant, null, ['first_name' => 'New', 'last_name' => 'Child',
            'email' => 'child@example.invalid', 'birth_date' => '2018-01-01', 'city' => 'Fixture', 'street' => 'Fixture', 'postal_code' => '1234',
            'country_id' => 1, 'nationality_id' => 1, 'gender_id' => 1, 'billing_recipient_key' => 'representative:'.$this->contact()['client_key'], 'representatives' => [$this->contact()]]);
        $this->assertStringNotContainsString('guardian@example.invalid', $r->applicant_encrypted);
        $this->assertCount(1, app(RegistrationDataService::class)->formValues($r)['representatives']);
        $this->verify();
        $this->assertSame(0, DB::connection('clubunio')->table('clubora.member_representatives')->count());
        $this->assertSame(0, DB::connection('clubunio')->table('clubora.account_member_links')->count());
        Http::assertNothingSent(); Mail::assertNothingSent();
    }

    public function test_approved_contact_and_independent_verified_login_activate_without_second_approval(): void
    {
        $row = $this->save();
        $this->assertSame(0, DB::connection('clubunio')->table('clubora.account_member_links')->count());
        $this->verify(); $link = $this->link();
        $this->assertSame('approved', $link->state);
        $this->assertSame($row->id, $link->representative_id);
        $this->assertTrue(app(ParentAccessPolicy::class)->effective($link, $this->child, 'view'));
        foreach (['schedule','documents','billing','update','legacy'] as $right) $this->assertTrue(app(ParentAccessPolicy::class)->effective($link, $this->child, $right));
        $this->verify();
        $this->assertSame(1, DB::connection('clubunio')->table('clubora.account_member_links')->count());
    }

    public function test_verified_login_before_approval_is_synchronized_when_office_approves(): void
    {
        $this->verify();
        $row = $this->save();
        $this->assertSame($row->id, $this->link()->representative_id);
        $this->assertSame('approved', $this->link()->state);
    }

    public function test_unverified_or_wrong_issuer_never_grants_access(): void
    {
        $this->save();
        foreach ([['email_verified' => false, 'iss' => 'https://identity.example.invalid'], ['email_verified' => true, 'iss' => 'wrong']] as $claims) {
            app(ParentAccessService::class)->verifiedLogin($this->parent, (object) ($claims + ['email' => 'guardian@example.invalid']), $this->tenant);
        }
        app(ParentAccessService::class)->synchronize($this->parent, $this->tenant);
        $this->assertSame(0, DB::connection('clubunio')->table('clubora.account_member_links')->count());
    }

    public function test_expiry_revocation_and_adulthood_stop_access_on_next_check(): void
    {
        $row = $this->save(); $this->verify(); $link = $this->link(); $policy = app(ParentAccessPolicy::class);
        $this->assertTrue($policy->effective($link, $this->child, 'view'));
        DB::connection('clubunio')->table('clubora.member_representatives')->where('id', $row->id)->update(['valid_until' => '2026-11-29']);
        $this->assertFalse($policy->effective($link, $this->child, 'view'));
        DB::connection('clubunio')->table('clubora.member_representatives')->where('id', $row->id)->update(['valid_until' => null, 'state' => 'revoked']);
        $this->assertFalse($policy->effective($link, $this->child, 'view'));
        DB::connection('clubunio')->table('clubora.member_representatives')->where('id', $row->id)->update(['state' => 'approved']);
        $this->child->birth_date = '2008-11-30';
        $this->child->save();
        $this->assertFalse($policy->effective($link, $this->child, 'view'));
        $link->adult_consent_at = '2026-11-30'; $link->adult_consent_by = 9; $link->adult_consent_source = 'member';
        DB::connection('clubunio')->table('clubora.account_member_links')->where('id', $link->id)->update([
            'adult_consent_at' => $link->adult_consent_at, 'adult_consent_by' => 9, 'adult_consent_source' => 'member']);
        $this->assertTrue($policy->effective($link, $this->child, 'view'));
        $link->state = 'revoked';
        $this->assertFalse($policy->effective($link, $this->child, 'view'));
    }

    public function test_ambiguous_proofs_or_contacts_fail_closed_even_for_existing_link(): void
    {
        $row = $this->save(); $this->verify(); $link = $this->link();
        $other = $this->account(3, 'member');
        $this->verify($other);
        $this->assertFalse(app(ParentAccessPolicy::class)->effective($link, $this->child, 'view'));
        DB::connection('clubunio')->table('clubora.accounts')->where('id', 3)->update(['active' => false]);
        $this->assertTrue(app(ParentAccessPolicy::class)->effective($link, $this->child, 'view'));
        $this->save(['name' => 'Different person', 'is_legal' => false]);
        $this->assertFalse(app(ParentAccessPolicy::class)->effective($link, $this->child, 'view'));
    }

    public function test_organisation_requires_named_person_and_separate_personal_login(): void
    {
        $row = $this->save(['kind' => 'organisation', 'name' => 'Home', 'contact_name' => 'Named guardian', 'email' => 'office@example.invalid']);
        $this->verify(null, 'office@example.invalid');
        $this->assertSame(0, DB::connection('clubunio')->table('clubora.account_member_links')->count());
        $this->verify();
        $this->assertSame($row->id, $this->link()->representative_id);
        $this->expectException(ValidationException::class);
        $this->save(['kind' => 'organisation', 'contact_name' => 'Other person']);
    }

    public function test_last_legal_representative_cannot_be_revoked_or_expired(): void
    {
        $row = $this->save();
        $this->expectException(ValidationException::class);
        $this->save(['revision' => 1, 'state' => 'revoked'], $row->id);
    }

    public function test_revision_conflict_and_account_suspension_are_preserved(): void
    {
        $row = $this->save(); $this->verify();
        DB::connection('clubunio')->table('clubora.tenant_accounts')->where('account_id', 2)->update(['portal_enabled' => 0]);
        $this->verify();
        $this->assertSame(0, DB::connection('clubunio')->table('clubora.tenant_accounts')->where('account_id', 2)->value('portal_enabled'));
        $this->assertFalse(app(ParentAccessPolicy::class)->effective($this->link(), $this->child, 'view'));
        try { $this->save(['revision' => 0], $row->id); $this->fail('Stale write accepted'); }
        catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) { $this->assertSame(409, $e->getStatusCode()); }
        $this->assertSame(1, $row->fresh()->revision);
        $this->assertSame(1, DB::connection('clubunio')->table('clubora.object_changes')->where('object_type', 'member_representatives')->count());
    }

    public function test_existing_revoked_legacy_link_cannot_be_reactivated(): void
    {
        DB::connection('clubunio')->table('clubora.account_member_links')->insert(['tenant_id' => 1, 'account_id' => 2,
            'member_id' => 1, 'kind' => 'parent', 'state' => 'revoked', 'source' => 'backoffice_review', 'reviewed_by' => 1]);
        $this->save(); $this->verify();
        $this->assertSame('revoked', $this->link()->state);
        $this->assertNull($this->link()->representative_id);
    }

    public function test_tenant_scoping_and_unknown_public_authority_fields_are_rejected(): void
    {
        DB::connection('clubunio')->table('clubora.representative_relation_types')->insert(['id' => 2, 'tenant_id' => 2, 'code' => 'other', 'name_de' => 'Other', 'name_en' => 'Other']);
        foreach ([$this->contact(['relation_type_id' => 2]), $this->contact(['right_billing' => true]), $this->contact(['state' => 'approved'])] as $contact) {
            try { app(RepresentativeService::class)->intake($this->tenant, ['birth_date' => '2018-01-01', 'representatives' => [$contact]]); $this->fail('Invalid authority accepted'); }
            catch (ValidationException $e) { $this->assertNotEmpty($e->errors()); }
        }
    }

    public function test_sql_scopes_bind_exact_link_and_each_capability_with_conservative_legacy_default(): void
    {
        foreach ([...RepresentativeService::RIGHTS, 'legacy'] as $right) {
            $query = DB::connection('clubunio')->table('clubora.account_member_links as l');
            app(ParentAccessPolicy::class)->scope($query, 'l', 'm', $right);
            $this->assertStringContainsString('"r"."id" = "l"."representative_id"', $query->toSql());
            $this->assertStringContainsString('"p"."account_id" = "l"."account_id"', $query->toSql());
            foreach ($right === 'legacy' ? RepresentativeService::RIGHTS : [$right] as $field) $this->assertStringContainsString('"r"."right_'.$field.'" = ?', $query->toSql());
        }
        config(['clubunio-representatives.enabled' => false]);
        $query = DB::connection('clubunio')->table('clubora.account_member_links as l');
        app(ParentAccessPolicy::class)->scope($query, 'l', 'm');
        $this->assertStringNotContainsString('member_representatives', $query->toSql());
        $this->assertContains('canonical_representative_login', $query->getBindings());
    }

    public function test_acceptance_creates_approved_authority_and_uses_existing_proof_only(): void
    {
        $r = new Registration;
        $r->forceFill(['id' => 1, 'tenant_id' => 1, 'first_name' => 'Child', 'birth_date' => '2018-01-01',
            'applicant_encrypted' => Crypt::encryptString(json_encode(['billing_recipient_key' => 'representative:'.$this->contact()['client_key'], 'representatives' => [$this->contact()]]))])->save();
        $this->mock(RegistrationReviewService::class)->shouldReceive('canReview')->andReturnTrue();
        $this->verify();
        DB::connection('clubunio')->transaction(fn () => app(RegistrationParentService::class)->propose($this->office, $this->tenant, $r, $this->child));
        $row = MemberRepresentative::sole();
        $this->assertSame('approved', $row->state);
        $this->assertSame(1, $row->registration_id);
        $this->assertSame($row->id, $this->link()->representative_id);
        Http::assertNothingSent(); Mail::assertNothingSent();
    }

    public function test_offline_migration_has_composite_foreign_keys_and_no_runtime_sql_dependencies(): void
    {
        $migration = require base_path('database/clubunio/2026_11_30_020010_member_representatives.php');
        $sql = $migration->sql();
        foreach (['FOREIGN KEY(tenant_id,member_id) REFERENCES clubora.members(tenant_id,id)',
            'FOREIGN KEY(tenant_id,registration_id) REFERENCES clubora.registrations(tenant_id,id)',
            'FOREIGN KEY(tenant_id,approved_by) REFERENCES clubora.tenant_accounts(tenant_id,account_id)'] as $fragment) $this->assertStringContainsString($fragment, $sql);
        $this->assertStringNotContainsString('DELETE ', $sql);
        $this->assertStringNotContainsString('UPDATE clubora.members', $sql);
    }

    public function test_relation_labels_use_explicit_variants_and_custom_types_are_tenant_scoped(): void
    {
        $service = app(RepresentativeService::class);
        $type = $service->saveRelation($this->office, $this->tenant, null, ['revision' => 0, 'code' => 'custom', 'name_de' => 'Beistand', 'name_en' => 'Deputy', 'active' => true]);
        app()->setLocale('de'); $this->assertSame('Beistand', $service->relationOptions($this->tenant)[$type->id]);
        app()->setLocale('en'); $this->assertSame('Deputy', $service->relationOptions($this->tenant)[$type->id]);
        $this->assertSame('Mother', $service->relationOptions($this->tenant)[1]);
    }

    public function test_approved_legal_minor_access_is_automatic_and_stops_at_adulthood_or_revocation(): void
    {
        $row = $this->save();
        $db = DB::connection('clubunio');
        $representatives = $db->table('clubora.member_representatives')->where('id', $row->id);
        $representatives->update(['right_view' => false]);
        $this->verify();
        $link = $this->link();
        $policy = app(ParentAccessPolicy::class);

        $scoped = function (string $right) use ($db, $link, $policy): bool {
            $query = $db->table('clubora.account_member_links as l')
                ->join('clubora.members as m', 'm.id', '=', 'l.member_id')->where('l.id', $link->id);
            $policy->scope($query, 'l', 'm', $right);
            return $query->exists();
        };
        foreach ([...RepresentativeService::RIGHTS, 'legacy'] as $right) {
            $this->assertTrue($policy->effective($link, $this->child, $right));
            $this->assertTrue($scoped($right));
        }

        $representatives->update(['login_enabled' => false]);
        $this->assertFalse($scoped('documents'));
        $representatives->update(['login_enabled' => true, 'valid_until' => '2026-11-29']);
        $this->assertFalse($scoped('documents'));
        $representatives->update(['valid_until' => null]);
        $db->table('clubora.members')->where('id', 1)->update(['birth_date' => '2008-11-30']);
        $db->table('clubora.account_member_links')->where('id', $link->id)->update([
            'adult_consent_at' => '2026-11-30', 'adult_consent_by' => 1, 'adult_consent_source' => 'member',
        ]);
        $this->assertFalse($policy->effective($link, $this->child, 'documents'));
        $this->assertFalse($scoped('documents'));
        $representatives->update(['right_documents' => true]);
        $this->assertTrue($scoped('documents'));
        $this->assertFalse($policy->effectiveDocumentSigning($link, $this->child));
        $representatives->update(['state' => 'revoked']);
        $this->assertFalse($scoped('documents'));
    }

    public function test_each_right_is_live_and_never_implies_another_capability(): void
    {
        $this->save(['name' => 'Other legal guardian', 'email' => 'legal@example.invalid', 'login_email' => null, 'login_enabled' => false]);
        $row = $this->save(['is_legal' => false]); $this->verify(); $link = $this->link();
        foreach (RepresentativeService::RIGHTS as $right) {
            $values = array_fill_keys(array_map(fn ($name) => 'right_'.$name, RepresentativeService::RIGHTS), false);
            $values['right_'.$right] = true;
            DB::connection('clubunio')->table('clubora.member_representatives')->where('id', $row->id)->update($values);
            foreach (RepresentativeService::RIGHTS as $tested) $this->assertSame($right === $tested, app(ParentAccessPolicy::class)->effective($link, $this->child, $tested));
        }
    }

    public function test_schedule_only_representative_can_enter_mobile_without_dossier_access(): void
    {
        $this->save(['name' => 'Legal guardian', 'email' => 'legal@example.invalid', 'login_email' => null, 'login_enabled' => false]);
        $row = $this->save(['is_legal' => false, 'right_view' => false, 'right_schedule' => true]);
        $this->verify();

        $access = app(\App\ClubUnio\Services\MemberAccessService::class);
        $mobile = app(\App\ClubUnio\Mobile\MobileAccess::class);
        $this->assertFalse($access->canEnter($this->parent, $this->tenant));
        $this->assertTrue($mobile->canEnter($this->parent, $this->tenant));
        $this->assertTrue($access->represented($this->parent, $this->tenant, false, 'schedule')->whereKey(1)->exists());
        $this->assertFalse($access->represented($this->parent, $this->tenant, false, 'view')->whereKey(1)->exists());

        $profile = app(ParentAccessService::class)->profile($this->parent, $this->tenant);
        $this->assertSame(['schedule'], $profile['Children'][0]['Rights']);
        $this->assertSame('approved', $profile['Children'][0]['State']);
        $this->assertFalse($profile['Children'][0]['CanReadInvoices']);

        DB::connection('clubunio')->table('clubora.member_representatives')->where('id', $row->id)->update(['login_enabled' => false]);
        $this->assertFalse($mobile->canEnter($this->parent, $this->tenant));
    }

    public function test_mobile_contact_projection_uses_current_contacts_without_exposing_grants(): void
    {
        $this->save();
        $this->save(['name' => 'Past contact', 'email' => 'past@example.invalid', 'login_email' => null,
            'login_enabled' => false, 'is_legal' => false, 'valid_until' => '2026-11-29']);
        app()->setLocale('en');

        $data = app(\App\ClubUnio\Mobile\MobileMemberData::class);
        $this->assertSame([[
            'name' => 'Guardian', 'contact_name' => null, 'email' => 'guardian@example.invalid',
            'mobile' => null, 'is_legal' => true, 'relation_label' => 'Mother',
        ]], $data->representativeContacts($this->tenant, 1));
        $this->assertSame([], $data->representativeContacts($this->tenant, 2));
    }

    public function test_inactive_or_api_only_accounts_and_archived_members_cannot_keep_canonical_access(): void
    {
        $this->save(); $this->verify(); $link = $this->link();
        foreach ([['active' => false], ['active' => true, 'api_only' => true]] as $values) {
            DB::connection('clubunio')->table('clubora.accounts')->where('id', 2)->update($values);
            $this->assertFalse(app(ParentAccessPolicy::class)->effective($link, $this->child, 'view'));
        }
        DB::connection('clubunio')->table('clubora.accounts')->where('id', 2)->update(['active' => true, 'api_only' => false]);
        DB::connection('clubunio')->table('clubora.members')->where('id', 1)->update(['archived_at' => '2026-11-30']);
        $this->assertFalse(app(ParentAccessPolicy::class)->effective($link, $this->child, 'view'));
    }

    public function test_office_cannot_drop_canonical_legal_requirement_via_legacy_parent_fields(): void
    {
        $row = $this->save();
        DB::connection('clubunio')->table('clubora.member_representatives')->where('id', $row->id)->update(['valid_until' => '2026-11-29']);
        $this->expectException(ValidationException::class);
        app(RepresentativeService::class)->validateMember($this->tenant, $this->child, ['birth_date' => '2018-01-01', 'mother_name' => 'Legacy bypass']);
    }

    public function test_acceptance_rollback_removes_contacts_grants_links_and_audit_together(): void
    {
        $r = new Registration;
        $r->forceFill(['id' => 1, 'tenant_id' => 1, 'birth_date' => '2018-01-01',
            'applicant_encrypted' => Crypt::encryptString(json_encode(['billing_recipient_key' => 'representative:'.$this->contact()['client_key'], 'representatives' => [$this->contact()]]))])->save();
        $this->mock(RegistrationReviewService::class)->shouldReceive('canReview')->andReturnTrue();
        $this->verify();
        try {
            DB::connection('clubunio')->transaction(function () use ($r) {
                app(RegistrationParentService::class)->propose($this->office, $this->tenant, $r, $this->child);
                throw new \RuntimeException('Synthetic acceptance failure');
            });
        } catch (\RuntimeException $e) { $this->assertSame('Synthetic acceptance failure', $e->getMessage()); }
        foreach (['canonical_contacts','member_representatives','account_member_links','object_changes'] as $table) $this->assertSame(0, DB::connection('clubunio')->table('clubora.'.$table)->count());
    }

    public function test_direct_member_service_rejects_a_minor_without_legal_representation(): void
    {
        $this->expectException(ValidationException::class);
        app(MemberService::class)->create($this->office, $this->tenant, ['first_name' => 'New', 'last_name' => 'Child',
            'company' => null, 'email' => 'child@example.invalid', 'birth_date' => '2018-01-01', 'status_id' => 1, 'type_id' => 1, 'billing_recipient_id' => 1]);
    }

    public function test_cutover_cannot_reopen_automatic_legacy_access_when_feature_is_disabled(): void
    {
        DB::connection('clubunio')->table('clubora.account_member_links')->insert(['tenant_id' => 1, 'account_id' => 2,
            'member_id' => 1, 'kind' => 'parent', 'state' => 'approved', 'source' => 'verified_parent_login']);
        $this->save(); $this->verify();
        $this->assertSame('canonical_representative_login', $this->link()->source);
        $this->assertNotNull($this->link()->representative_id);
        config(['clubunio-representatives.enabled' => false]);
        $this->assertFalse(app(ParentAccessPolicy::class)->effective($this->link(), $this->child, 'view'));
    }

    public function test_manually_approved_legacy_rights_are_not_globally_migrated(): void
    {
        DB::connection('clubunio')->table('clubora.account_member_links')->insert(['tenant_id' => 1, 'account_id' => 2,
            'member_id' => 1, 'kind' => 'parent', 'state' => 'approved', 'source' => 'backoffice_review', 'reviewed_by' => 1]);
        $this->save(); $this->verify();
        $this->assertSame('backoffice_review', $this->link()->source);
        $this->assertNull($this->link()->representative_id);
        $this->assertTrue(app(ParentAccessPolicy::class)->effective($this->link(), $this->child, 'billing'));
    }

    public function test_feature_requires_explicit_tenant_opt_in_and_does_not_seed_existing_members(): void
    {
        $service = app(RepresentativeService::class);
        $other = new Tenant; $other->forceFill(['id' => 2]);
        $this->assertFalse($service->enabled($other));
        $this->assertSame([], $service->relationOptions($other));
        config(['clubunio-representatives.tenant_ids' => []]);
        $this->assertFalse($service->enabled($this->tenant));
        $this->assertSame(0, MemberRepresentative::count());
    }

    public function test_personal_email_challenge_and_unverified_username_have_different_authority(): void
    {
        $this->save();
        $this->parent->forceFill(['username' => 'guardian@example.invalid'])->save();
        app(ParentAccessService::class)->synchronize($this->parent, $this->tenant);
        $this->assertSame(0, DB::connection('clubunio')->table('clubora.account_member_links')->count());
        app(ParentAccessService::class)->verifiedEmailChallenge($this->parent, 'guardian@example.invalid', $this->tenant);
        $this->assertSame('approved', $this->link()->state);
    }

    public function test_new_personal_membership_can_be_created_without_changing_existing_roles(): void
    {
        DB::connection('clubunio')->table('clubora.tenant_accounts')->where('account_id', 2)->delete();
        $this->save(); $this->verify();
        $membership = DB::connection('clubunio')->table('clubora.tenant_accounts')->where('account_id', 2)->sole();
        $this->assertSame('member', $membership->role);
        $this->assertSame(1, $membership->portal_enabled);
        $this->assertTrue(app(ParentAccessPolicy::class)->effective($this->link(), $this->child, 'view'));
    }

    public function test_only_an_authorized_office_can_mutate_canonical_grants(): void
    {
        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        app(RepresentativeService::class)->save($this->parent, $this->tenant, $this->child, null, $this->officeInput());
    }

    public function test_web_form_renders_both_languages_and_escapes_freetext_without_translating_it(): void
    {
        $this->mock(TenantDomainService::class)->shouldReceive('brand')->andReturnNull();
        foreach (['de' => 'Vertretung hinzufuegen', 'en' => 'Add representative'] as $locale => $label) {
            app()->setLocale($locale);
            request()->setLaravelSession(session()->driver());
            session()->flashInput(['representatives' => [$this->contact(['name' => '<script>original</script>'])]]);
            $html = $this->view('clubunio.public.registration', ['tenant' => $this->tenant, 'form' => ['id' => 'fixture'],
                'errors' => new \Illuminate\Support\ViewErrorBag, 'representativesEnabled' => true, 'representativeRelations' => app(RepresentativeService::class)->relationOptions($this->tenant),
                'choices' => array_fill_keys(['gender_id','nationality_id','country_id','billing_recipient_id'], [])]);
            $html->assertSee($label)->assertSee('name="representatives[0][is_legal]"', false)
                ->assertSee('&lt;script&gt;original&lt;/script&gt;', false)->assertDontSee('<script>original</script>', false)
                ->assertDontSee('representatives[0][right_billing]', false);
        }
    }

    public function test_last_legal_can_be_replaced_and_revocation_still_blocks_existing_login(): void
    {
        $row = $this->save(); $this->verify();
        $this->save(['name' => 'Other guardian', 'email' => 'other@example.invalid', 'login_email' => 'other@example.invalid']);
        $this->save(['revision' => 1, 'state' => 'revoked'], $row->id);
        $this->assertFalse(app(ParentAccessPolicy::class)->effective($this->link(), $this->child, 'view'));
        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        $this->save(['revision' => 2, 'state' => 'approved'], $row->id);
    }

    public function test_canonical_policy_uses_current_member_age_and_cannot_be_given_another_child(): void
    {
        $this->save(); $this->verify(); $link = $this->link();
        $wrong = clone $this->child; $wrong->id = 99;
        $this->assertFalse(app(ParentAccessPolicy::class)->effective($link, $wrong, 'view'));
        DB::connection('clubunio')->table('clubora.members')->where('id', 1)->update(['birth_date' => '2008-11-30']);
        $this->assertFalse(app(ParentAccessPolicy::class)->effective($link, $this->child, 'view'));
    }

    public function test_mobile_dossier_controller_is_private_and_rechecks_management_authority(): void
    {
        $row = $this->save();
        $request = \Illuminate\Http\Request::create('/members/1/representatives', 'GET');
        $route = new \Illuminate\Routing\Route('GET', 'members/{member}/representatives', fn () => null);
        $route->bind($request); $request->setRouteResolver(fn () => $route);
        $request->attributes->set('mobile.actor', $this->office);
        $request->attributes->set('mobile.tenant', $this->tenant);
        $controller = new \App\ClubUnio\Mobile\MobileRepresentativesController;
        $response = $controller->index($request);
        $this->assertSame($row->id, $response->getData(true)['data']['Representatives'][0]['id']);
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $request->attributes->set('mobile.actor', $this->parent);
        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        $controller->index($request);
    }

    public function test_stale_link_object_cannot_outlive_database_revocation(): void
    {
        $this->save(); $this->verify(); $link = $this->link();
        $this->assertTrue(app(ParentAccessPolicy::class)->effective($link, $this->child, 'view'));
        DB::connection('clubunio')->table('clubora.account_member_links')->where('id', $link->id)->update(['state' => 'revoked']);
        $this->assertFalse(app(ParentAccessPolicy::class)->effective($link, $this->child, 'view'));
    }

    public function test_downstream_member_queries_bind_only_the_requested_right_and_keep_self_only_narrow(): void
    {
        foreach (RepresentativeService::RIGHTS as $right) {
            $sql = app(\App\ClubUnio\Services\MemberAccessService::class)->represented($this->parent, $this->tenant, false, $right)->toSql();
            foreach (RepresentativeService::RIGHTS as $other) {
                $this->assertSame($right === $other, str_contains($sql, '"r"."right_'.$other.'" = ?'));
            }
        }
        $own = app(\App\ClubUnio\Services\MemberAccessService::class)->represented($this->parent, $this->tenant, true, 'schedule')->toSql();
        $this->assertStringNotContainsString('member_representatives', $own);
    }

    public function test_chat_contact_receiver_scope_uses_schedule_not_billing_and_entry_uses_view(): void
    {
        $method = new \ReflectionMethod(\App\ClubUnio\Mobile\MobileAccess::class, 'parentLinkScope');
        foreach (['schedule', 'view'] as $right) {
            $query = DB::connection('clubunio')->table('clubora.account_member_links as l');
            $method->invoke(app(\App\ClubUnio\Mobile\MobileAccess::class), $query, $this->tenant, 'l', $right);
            $this->assertStringContainsString('"r"."right_'.$right.'" = ?', $query->toSql());
            $this->assertStringNotContainsString('"r"."right_billing" = ?', $query->toSql());
        }
    }

    public function test_known_downstream_contracts_never_fall_back_to_all_five_rights(): void
    {
        $cases = [
            'app/ClubUnio/Http/PortalController.php' => ["visibleMembers(\$actor, \$tenant, 'view')", "represented(\$actor, \$tenant, false, 'update')"],
            'app/ClubUnio/Mobile/MobileMemberDirectoryData.php' => ["represented(\$actor, \$tenant, false, 'view')"],
            'app/ClubUnio/Mobile/MobileMemberDocuments.php' => ["represented(\$actor, \$tenant, false, 'documents')"],
            'app/ClubUnio/Mobile/MobileInvoiceController.php' => ["represented(\$actor, \$tenant, false, 'billing')"],
            'app/ClubUnio/Mobile/InvoiceNotifications.php' => ["'clubora.account_member_links', 'billing'"],
            'app/ClubUnio/Mobile/MobilePushSquad.php' => ["'clubora.account_member_links', 'schedule'"],
            'app/ClubUnio/Services/MemberDocumentMaintenanceService.php' => ["'clubora.account_member_links', 'documents'"],
            'app/ClubUnio/Services/TeamPlanningService.php' => ["scope(\$q, 'l', 'm', 'schedule')", "represented(\$actor, \$tenant, false, 'schedule')"],
            'app/ClubUnio/Services/AnnouncementService.php' => ["scope(\$q, 'l', 'clubora.members', 'view')"],
        ];
        foreach ($cases as $file => $contracts) foreach ($contracts as $contract) $this->assertStringContainsString($contract, file_get_contents(base_path($file)), $file);
        foreach (['BankAccountService.php', 'ExpenseService.php', 'BusReservationService.php'] as $file) {
            $this->assertStringContainsString('represented($actor, $tenant, true)', file_get_contents(app_path('ClubUnio/Services/'.$file)));
        }
    }

    public function test_public_mobile_intake_accepts_nested_contacts_and_cannot_grant_pending_access(): void
    {
        $db = DB::connection('clubunio');
        foreach (['countries' => ['code','iso3','name'], 'genders' => ['code','name'], 'billing_recipients' => ['code','name']] as $table => $columns) {
            foreach ($columns as $column) $db->statement('ALTER TABLE clubora.'.$table.' ADD COLUMN '.$column.' text');
        }
        $db->table('clubora.countries')->where('id', 1)->update(['code' => 'CH', 'iso3' => 'CHE', 'name' => 'Country']);
        $db->unprepared('CREATE TABLE clubora.mobile_public_intake_commands(tenant_id integer,request_key text,payload_sha256 text,registration_id integer,pending_attachments integer,scan_evidence_encrypted text); CREATE TABLE clubora.document_uploads(tenant_id integer,kind text,object_id integer,public_request_id text,state text);');
        $this->app->instance(\App\ClubUnio\Mobile\MobilePublicIdentityPolicy::class, new class {
            public function authorize($tenant, $surface): void {}
        });
        $this->mock(\App\ClubUnio\Services\PublicWebService::class)->shouldReceive('authorize')->andReturnNull();
        $this->mock(RegistrationMessageService::class)->shouldReceive('record')->twice();
        $service = app(\App\ClubUnio\Mobile\MobilePublicIntake::class);
        $choices = (new \ReflectionMethod($service, 'choices'))->invoke($service, $this->tenant, false);
        $this->assertTrue($choices['RepresentativesEnabled']);
        $this->assertSame([1 => 'Mutter'], $choices['RepresentativeRelations']);
        $claim = ['v' => 1, 'tenant' => 1, 'origin' => 'https://fixture.example.invalid', 'actor' => null,
            'key' => '7c52fcbb-696d-47b5-836e-06eab277b22d', 'at' => time() - 10, 'expires' => time() + 600,
            'complete' => false, 'choices' => hash('sha256', json_encode($choices, JSON_THROW_ON_ERROR)), 'upload' => false, 'account' => false];
        $request = \Illuminate\Http\Request::create('/membership', 'POST', ['claim' => Crypt::encryptString(json_encode($claim)), 'consent' => '1',
            'values' => json_encode(['Vorname' => 'New', 'Nachname' => 'Child', 'Geburtsdatum' => '2018-01-01', 'Email' => 'child@example.invalid',
                'Strasse' => 'Street', 'PLZ' => '1234', 'Ort' => 'Town', 'Land' => 'CH', 'Nationalitaet' => 'CHE', 'Geschlecht' => 1,
                'billing_recipient_key' => 'representative:'.$this->contact()['client_key'], 'Representatives' => [$this->contact()]])]);
        $request->attributes->set('mobile.public.origin', $claim['origin']);
        $result = $service->submit($request, $this->tenant);
        $this->assertTrue($result['Submitted']);
        $this->assertCount(1, app(RegistrationDataService::class)->formValues(Registration::sole())['representatives']);
        $this->assertSame(0, MemberRepresentative::count());
        $this->assertSame(0, $db->table('clubora.account_member_links')->count());
        $completeChoices = (new \ReflectionMethod($service, 'choices'))->invoke($service, $this->tenant, true);
        $claim['complete'] = true;
        $claim['key'] = 'dc64172f-bf8d-48fa-aebe-1edf30a80083';
        $claim['choices'] = hash('sha256', json_encode($completeChoices, JSON_THROW_ON_ERROR));
        $full = json_decode($request->input('values'), true) + ['HausNr' => '1', 'Geburtsort' => 'Town', 'Mobile' => '0780000000',
            'AHVNummer' => '7561234567890', 'BisherigerVereinVorhanden' => 'N'];
        $completeRequest = \Illuminate\Http\Request::create('/membership', 'POST', ['claim' => Crypt::encryptString(json_encode($claim)),
            'consent' => '1', 'values' => json_encode($full)]);
        $completeRequest->attributes->set('mobile.public.origin', $claim['origin']);
        try { $service->submit($completeRequest, $this->tenant); $this->fail('Required files were bypassed'); }
        catch (ValidationException $e) {
            $this->assertArrayHasKey('portrait', $e->errors());
            foreach (['Vater','Mutter','EmailMutter','EmailVater'] as $legacy) $this->assertArrayNotHasKey($legacy, $e->errors());
        }
        Http::assertNothingSent(); Mail::assertNothingSent();
    }

    public function test_billing_visibility_never_nominates_a_recipient_or_copies_a_contact_email(): void
    {
        $service = app(RepresentativeService::class);
        $values = ['representatives' => [$this->contact() + ['right_billing' => true]]];
        foreach (['mother_email','father_email','login_email','representatives',null] as $field) {
            try { $service->assertIntakeBilling($values, $field); $this->fail('Representative mistaken for billing nomination'); }
            catch (ValidationException $e) { $this->assertArrayHasKey('billing_recipient_id', $e->errors()); }
        }
        $service->assertIntakeBilling($values + ['email' => 'applicant@example.invalid'], 'email');
        $service->assertIntakeBilling($values + ['mother_name' => 'Explicit legacy nominee', 'mother_email' => 'nominee@example.invalid'], 'mother_email');
        $this->assertArrayNotHasKey('mother_email', $values);
    }

    private function documentSignatureFixture(): object
    {
        $db = DB::connection('clubunio');
        $db->unprepared(<<<'SQL'
CREATE TABLE clubora.mobile_member_receipts(id integer primary key,tenant_id integer,member_id integer,document_type_id integer,original_document_id integer,archive_receipt_id integer,archive_source_hash text,created_by integer,request_key text,title text,signature_required integer,state text,revision integer default 1,upload_fingerprint text,original_sha256 text,original_byte_count integer,original_page_count integer,signed_by integer,signed_at text,signed_kind text,signer_name_encrypted text,signature_fingerprint text,signed_sha256 text,signed_byte_count integer,signed_page_count integer,created_at text,updated_at text,original_pdf_encrypted text,signed_pdf_encrypted text,strokes_encrypted text,scanner_version text,scanned_at text);
CREATE TABLE clubora.legacy_material_receipts(id integer primary key,tenant_id integer,member_id integer,source_hash text,title text,source_state text,original_document_id integer,signed_document_id integer,original_sha256 text,signed_sha256 text,signed_at text);
CREATE TABLE clubora.member_documents(id integer primary key,tenant_id integer,member_id integer,document_type_id integer,active integer,sha256 text);
SQL);
        $bytes = '%PDF-synthetic private original';
        $db->table('clubora.mobile_member_receipts')->insert(['id' => 1, 'tenant_id' => 1, 'member_id' => 1, 'document_type_id' => 1,
            'title' => 'Private signature fixture', 'signature_required' => 1, 'state' => 'pending', 'revision' => 1,
            'original_sha256' => hash('sha256', $bytes), 'original_byte_count' => strlen($bytes), 'original_page_count' => 1,
            'original_pdf_encrypted' => Crypt::encryptString($bytes)]);
        // SQLite cannot execute PostgreSQL interval syntax. Use the same real object
        // policy against fresh fixture rows; SQL scope generation is tested separately.
        $this->app->instance(\App\ClubUnio\Services\MemberAccessService::class, new class extends \App\ClubUnio\Services\MemberAccessService {
            public function represented(Account $actor, Tenant $tenant, bool $ownOnly = false, string $right = 'legacy'): \Illuminate\Database\Eloquent\Builder
            { return $this->fixtureMembers($actor, $tenant, $ownOnly, $right, false); }
            public function documentSigners(Account $actor, Tenant $tenant): \Illuminate\Database\Eloquent\Builder
            { return $this->fixtureMembers($actor, $tenant, false, 'documents', true); }
            private function fixtureMembers(Account $actor, Tenant $tenant, bool $ownOnly, string $right, bool $signing): \Illuminate\Database\Eloquent\Builder
            {
                $ids = [];
                foreach (DB::connection('clubunio')->table('clubora.account_member_links')->where('tenant_id', $tenant->id)->where('account_id', $actor->id)->where('state', 'approved')->get() as $link) {
                    $member = Member::where('tenant_id', $tenant->id)->find($link->member_id);
                    if (! $member) continue;
                    if ($link->kind === 'self' || (! $ownOnly && ($signing
                        ? app(ParentAccessPolicy::class)->effectiveDocumentSigning($link, $member)
                        : app(ParentAccessPolicy::class)->effective($link, $member, $right)))) $ids[] = $member->id;
                }
                return $this->activeMembers($tenant)->whereIn('id', $ids);
            }
        });
        $this->app->instance(\App\ClubUnio\Mobile\MobileAccess::class, new class {
            public function enter(Account $actor, Tenant $tenant): void { abort_unless($actor->fresh()?->active && ! $actor->api_only, 403); }
        });
        $renderer = new class {
            public int $signed = 0;
            public function strokes($value): array { return (new \App\ClubUnio\Mobile\MobileMemberDocumentPdf)->strokes($value); }
            public function normalize(string $bytes): array { return ['bytes' => $bytes, 'pages' => 1]; }
            public function sign(string $original, array $strokes, array $metadata): array
            { $this->signed++; return ['bytes' => $original."\n% synthetic signature", 'pages' => 2]; }
        };
        $this->app->instance(\App\ClubUnio\Mobile\MobileMemberDocumentPdf::class, $renderer);
        return (object) ['bytes' => $bytes, 'renderer' => $renderer, 'service' => app(\App\ClubUnio\Mobile\MobileMemberDocuments::class),
            'input' => ['Revision' => 1, 'OriginalSha256' => hash('sha256', $bytes), 'Accepted' => true, 'Strokes' => [[[0.1, 0.1], [0.9, 0.9]]]]];
    }

    public function test_nonlegal_document_reader_cannot_sign_but_legal_representative_can_with_explicit_consent(): void
    {
        $this->save(['name' => 'Other legal guardian', 'email' => 'legal@example.invalid', 'login_email' => null, 'login_enabled' => false]);
        $row = $this->save(['is_legal' => false, 'right_documents' => true, 'right_schedule' => true]);
        $this->verify(); $link = $this->link();
        $this->assertTrue(app(ParentAccessPolicy::class)->effective($link, $this->child, 'documents'));
        $this->assertFalse(app(ParentAccessPolicy::class)->effectiveDocumentSigning($link, $this->child));
        $fixture = $this->documentSignatureFixture();
        $this->assertFalse($fixture->service->view($this->parent, $this->tenant, 1)['CanSign']);
        $page = collect([(object) ['id' => 1, 'member_id' => 1, 'source_kind' => 'receipt']]);
        $batch = new \ReflectionMethod($fixture->service, 'listViews');
        $this->assertFalse($batch->invoke($fixture->service, $this->parent, $this->tenant, $page)[0]['CanSign']);
        $this->assertSame($fixture->bytes, $fixture->service->pdf($this->parent, $this->tenant, 1)->getContent());
        try {
            DB::connection('clubunio')->transaction(fn () => $fixture->service->sign($this->parent, $this->tenant, 1, $fixture->input));
            $this->fail('Nonlegal contact signed on behalf of a minor');
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $error) { $this->assertSame(0, $fixture->renderer->signed); }
        $this->assertSame('pending', $fixture->service->table($this->tenant)->where('id', 1)->value('state'));
        $this->save(['revision' => 1, 'is_legal' => true, 'right_documents' => true, 'right_schedule' => true], $row->id);
        $this->assertTrue($fixture->service->view($this->parent, $this->tenant, 1)['CanSign']);
        $this->assertTrue($batch->invoke($fixture->service, $this->parent, $this->tenant, $page)[0]['CanSign']);
        foreach ([false, null, '1'] as $consent) {
            try {
                DB::connection('clubunio')->transaction(fn () => $fixture->service->sign($this->parent, $this->tenant, 1, array_replace($fixture->input, ['Accepted' => $consent])));
                $this->fail('Signature without literal user consent accepted');
            } catch (ValidationException|\Symfony\Component\HttpKernel\Exception\HttpException $error) { $this->assertSame(0, $fixture->renderer->signed); }
        }
        $result = DB::connection('clubunio')->transaction(fn () => $fixture->service->sign($this->parent, $this->tenant, 1, $fixture->input));
        $this->assertSame('UNTERSCHRIEBEN', $result['Status']);
        $this->assertFalse($result['CanSign']);
        $saved = $fixture->service->table($this->tenant)->where('id', 1)->sole();
        $this->assertSame('parent', $saved->signed_kind);
        $this->assertSame($this->parent->id, $saved->signed_by);
        $this->assertSame(1, $fixture->renderer->signed);
        $this->assertStringNotContainsString('original_pdf_encrypted', json_encode($result));
        $this->assertStringNotContainsString('strokes_encrypted', json_encode($result));
        Http::assertNothingSent(); Mail::assertNothingSent();
    }

    public function test_signing_rechecks_legal_status_after_display_and_self_access_is_unchanged(): void
    {
        $row = $this->save(['right_documents' => true]); $this->verify();
        $fixture = $this->documentSignatureFixture();
        $this->assertTrue($fixture->service->view($this->parent, $this->tenant, 1)['CanSign']);
        DB::connection('clubunio')->table('clubora.member_representatives')->where('id', $row->id)->update(['is_legal' => false]);
        try {
            DB::connection('clubunio')->transaction(fn () => $fixture->service->sign($this->parent, $this->tenant, 1, $fixture->input));
            $this->fail('Stale displayed CanSign bypassed changed legal status');
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $error) { $this->assertSame(0, $fixture->renderer->signed); }
        DB::connection('clubunio')->table('clubora.account_member_links')->insert(['tenant_id' => 1, 'account_id' => $this->parent->id,
            'member_id' => 1, 'kind' => 'self', 'state' => 'approved', 'source' => 'fixture']);
        $this->assertTrue($fixture->service->view($this->parent, $this->tenant, 1)['CanSign']);
        DB::connection('clubunio')->transaction(fn () => $fixture->service->sign($this->parent, $this->tenant, 1, $fixture->input));
        $this->assertSame('self', $fixture->service->table($this->tenant)->where('id', 1)->value('signed_kind'));
    }

    public function test_signing_scope_requires_legal_documents_and_canonical_minority_without_expanding_other_rights(): void
    {
        $scope = app(\App\ClubUnio\Services\MemberAccessService::class)->documentSigners($this->parent, $this->tenant)->toSql();
        $this->assertStringContainsString('"r"."is_legal" = ?', $scope);
        $this->assertStringContainsString('"r"."right_documents" = ?', $scope);
        foreach (['billing', 'schedule', 'update'] as $right) $this->assertStringNotContainsString('"r"."right_'.$right.'" = ?', $scope);
        $row = $this->save(['right_documents' => true]); $this->verify(); $link = $this->link();
        $this->assertTrue(app(ParentAccessPolicy::class)->effectiveDocumentSigning($link, $this->child));
        DB::connection('clubunio')->table('clubora.members')->where('id', 1)->update(['birth_date' => '2008-11-30']);
        DB::connection('clubunio')->table('clubora.account_member_links')->where('id', $link->id)->update([
            'adult_consent_at' => '2026-11-30', 'adult_consent_by' => 1, 'adult_consent_source' => 'member']);
        $this->assertTrue(app(ParentAccessPolicy::class)->effective($link, $this->child, 'documents'));
        $this->assertFalse(app(ParentAccessPolicy::class)->effectiveDocumentSigning($link, $this->child));
        config(['clubunio-representatives.enabled' => false]);
        $query = DB::connection('clubunio')->table('clubora.account_member_links as l');
        app(ParentAccessPolicy::class)->scopeDocumentSigning($query, 'l', 'm');
        $this->assertStringNotContainsString('representative_id', $query->toSql());
        $this->assertStringNotContainsString('is_legal', $query->toSql());
    }

    public function test_archived_signature_blocks_nonlegal_before_any_forward_proof_and_legal_can_sign(): void
    {
        $this->save(['name' => 'Other legal guardian', 'email' => 'legal@example.invalid', 'login_email' => null, 'login_enabled' => false]);
        $row = $this->save(['is_legal' => false, 'right_documents' => true]); $this->verify();
        $fixture = $this->documentSignatureFixture(); $db = DB::connection('clubunio');
        $sourceHash = hash('sha256', 'synthetic archive source');
        $db->table('clubora.member_documents')->insert(['id' => 4, 'tenant_id' => 1, 'member_id' => 1, 'document_type_id' => 1, 'active' => 1,
            'sha256' => hash('sha256', $fixture->bytes)]);
        $db->table('clubora.legacy_material_receipts')->insert(['id' => 8, 'tenant_id' => 1, 'member_id' => 1, 'title' => 'Private archive fixture',
            'source_hash' => $sourceHash, 'source_state' => 'OFFEN', 'original_document_id' => 4, 'original_sha256' => hash('sha256', $fixture->bytes)]);
        $input = $fixture->input + ['SourceRevision' => $sourceHash];
        $this->assertFalse($fixture->service->view($this->parent, $this->tenant, 8, 'archive')['CanSign']);
        try {
            $db->transaction(fn () => $fixture->service->signArchive($this->parent, $this->tenant, 8, $input));
            $this->fail('Nonlegal document reader created archive signature proof');
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $error) { $this->assertSame(0, $fixture->renderer->signed); }
        $this->assertSame(0, $fixture->service->table($this->tenant)->whereNotNull('archive_receipt_id')->count());
        $this->save(['revision' => 1, 'is_legal' => true, 'right_documents' => true], $row->id);
        $this->assertTrue($fixture->service->view($this->parent, $this->tenant, 8, 'archive')['CanSign']);
        $this->partialMock(\App\ClubUnio\Services\LegacyMaterialReceiptService::class)->shouldReceive('pdf')->once()->andReturn(response($fixture->bytes));
        $this->app->instance(\App\ClubUnio\Mobile\MalwareScanner::class, new class implements \App\ClubUnio\Mobile\MalwareScanner {
            public function scan(string $bytes): array { return ['clean' => true, 'version' => 'synthetic-signature-fixture']; }
        });
        $signed = $db->transaction(fn () => $fixture->service->signArchive($this->parent, $this->tenant, 8, $input));
        $this->assertSame('UNTERSCHRIEBEN', $signed['Status']);
        $this->assertFalse($signed['CanSign']);
        $this->assertSame(1, $fixture->renderer->signed);
        $this->assertSame('OFFEN', $db->table('clubora.legacy_material_receipts')->where('id', 8)->value('source_state'));
        $proof = $fixture->service->table($this->tenant)->where('archive_receipt_id', 8)->sole();
        $this->assertSame('parent', $proof->signed_kind);
        $this->assertSame($this->parent->id, $proof->signed_by);
    }

    public function test_signature_paths_and_batched_cansign_never_use_the_readonly_document_helper(): void
    {
        $source = file_get_contents(app_path('ClubUnio/Mobile/MobileMemberDocuments.php'));
        $this->assertStringNotContainsString("\$this->represented(\$actor, \$tenant, false, 'documents')", $source);
        $this->assertStringContainsString("'signers' => array_fill_keys(\$this->signers", $source);
        $this->assertStringContainsString('$member = $this->signers($actor, $tenant)->whereKey($row->member_id)', $source);
        $this->assertStringContainsString('$this->signers($actor, $tenant)->whereKey($archive->member_id)', $source);
        $this->assertStringContainsString("isset(\$read['signers'][\$row->member_id])", $source);
    }
}
