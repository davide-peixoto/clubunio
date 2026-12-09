<?php

namespace Tests\Feature;

use App\ClubUnio\Models\{Account, Member, Registration, Tenant};
use App\ClubUnio\Pages\GuidedCapture;
use App\ClubUnio\Resources\{MemberResource, RegistrationFields};
use App\ClubUnio\Services\RegistrationDataService;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Facades\Filament;
use Filament\Forms\Components\{Field, Repeater, Select};
use Filament\Schemas\Components\Wizard;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\{Crypt, Date, DB, Http, Mail};
use Livewire\Component;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

/** Only a schema host: production fields, options, hydration and validation stay real. */
class RepresentativeBillingFormsHarness extends Component implements HasSchemas, HasActions
{
    use InteractsWithSchemas;
    use InteractsWithActions;

    public array $data = [];
    public string $surface = 'member';
    public Member|Registration|null $record = null;
    public array $workspaceSnapshot = [];

    public function mount(string $surface, Member|Registration|null $record = null, array $initial = []): void
    {
        $this->surface = $surface;
        $this->record = $record;
        $this->workspaceSnapshot = session()->get('clubunio_context.'.Filament::auth()->id(), []);
        $this->form->fill($initial);
    }

    private function capture(): GuidedCapture
    {
        $page = new GuidedCapture;
        $page->kind = 'member';
        $page->data = $this->data;
        $page->workspaceSnapshot = $this->workspaceSnapshot;
        return $page;
    }

    public function form(Schema $schema): Schema
    {
        $schema->statePath('data')->model($this->record ?? (in_array($this->surface, ['member', 'guided'], true) ? Member::class : Registration::class));
        return match ($this->surface) {
            'member' => MemberResource::form($schema),
            'guided' => $this->capture()->form($schema),
            'applicant' => $schema->components(RegistrationFields::applicant()),
            'acceptance' => $schema->components(RegistrationFields::acceptance()),
        };
    }

    public function captureFacts(): array { return $this->capture()->captureFacts(); }
    public function validateForm(): void { $this->form->getState(); }
    public function render(): string { return '<div>{{ $this->form }}</div>'; }
}

final class RepresentativeBillingFormsTest extends TestCase
{
    private Tenant $tenant;
    private Account $office;
    private $db;
    private const FIRST = '2e7c49ba-f5de-4ea7-9e00-000000000001';
    private const SECOND = '2e7c49ba-f5de-4ea7-9e00-000000000002';

    protected function setUp(): void
    {
        parent::setUp();
        Date::setTestNow(Date::parse('2026-11-30 12:00:00', 'Europe/Zurich'));
        config(['app.key' => 'base64:'.base64_encode(random_bytes(32)), 'cache.default' => 'array', 'session.driver' => 'array',
            'database.default' => 'clubunio', 'database.connections' => ['clubunio' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']],
            'clubunio-representatives.enabled' => true, 'clubunio-representatives.tenant_ids' => [71],
            'clubunio-languages.enabled' => ['de' => 'Deutsch', 'en' => 'English']]);
        DB::purge('clubunio');
        $this->db = DB::connection('clubunio');
        $this->db->statement("ATTACH DATABASE ':memory:' AS clubora");
        $this->db->setQueryGrammar(new class($this->db) extends \Illuminate\Database\Query\Grammars\SQLiteGrammar {
            public function wrap($value, $prefixAlias = false)
            {
                $wrapped = parent::wrap($value, $prefixAlias);
                return preg_replace('/"clubora"\."([^"]+)"\.\*/', '"$1".*', $wrapped);
            }
        });
        $this->db->unprepared(<<<'SQL'
CREATE TABLE clubora.tenants(id integer primary key,slug text,name text,created_at text,updated_at text);
CREATE TABLE clubora.accounts(id integer primary key,username text,display_name text,active integer default 1,api_only integer default 0,created_at text,updated_at text);
CREATE TABLE clubora.tenant_accounts(tenant_id integer,account_id integer,role text,portal_enabled integer default 1);
CREATE TABLE clubora.members(id integer primary key,tenant_id integer,member_number integer,legacy_id integer,company text,first_name text,last_name text,email text,birth_date text,archived_at text,exit_date text,status_id integer,type_id integer,gender_id integer,country_id integer,nationality_id integer,billing_recipient_id integer,billing_recipient_mode text,billing_representative_id integer,created_at text,updated_at text);
CREATE TABLE clubora.canonical_contacts(id integer primary key,tenant_id integer,kind text,name text,email text);
CREATE TABLE clubora.member_representatives(id integer primary key,tenant_id integer,member_id integer,contact_id integer,relation_type_id integer,is_legal integer,state text,approved_by integer,approved_at text,valid_from text,valid_until text);
CREATE TABLE clubora.representative_relation_types(id integer primary key,tenant_id integer,code text,name_de text,name_en text,active integer);
CREATE TABLE clubora.registrations(id integer primary key,tenant_id integer,first_name text,last_name text,email text,city text,birth_date text,revision integer,applicant_encrypted text,created_at text,updated_at text);
CREATE TABLE clubora.registration_statuses(id integer primary key,tenant_id integer,name text,workflow_key text,active integer);
SQL);
        foreach (['countries', 'genders', 'member_types', 'document_types', 'billing_recipients', 'member_statuses'] as $table) {
            $this->db->statement('CREATE TABLE clubora.'.$table.'(id integer primary key,tenant_id integer,name text,code text,iso3 text,active integer,email_field text,ends_membership integer default 0)');
            $this->db->table('clubora.'.$table)->insert(['id' => 1, 'tenant_id' => 71, 'name' => 'Synthetic '.$table, 'active' => 1, 'email_field' => 'email']);
            $this->db->table('clubora.'.$table)->insert(['id' => 2, 'tenant_id' => 72, 'name' => 'Foreign '.$table, 'active' => 1, 'email_field' => 'email']);
        }
        $this->db->table('clubora.tenants')->insert([['id' => 71, 'slug' => 'forms', 'name' => 'Forms club'], ['id' => 72, 'slug' => 'foreign', 'name' => 'Foreign club']]);
        $this->db->table('clubora.accounts')->insert(['id' => 1, 'username' => 'forms@example.invalid', 'display_name' => 'Forms office']);
        $this->db->table('clubora.tenant_accounts')->insert(['tenant_id' => 71, 'account_id' => 1, 'role' => 'office']);
        $this->db->table('clubora.members')->insert(['id' => 11, 'tenant_id' => 71, 'first_name' => 'Child', 'last_name' => 'Fixture', 'birth_date' => '2018-01-01',
            'status_id' => 1, 'type_id' => 1, 'billing_recipient_id' => 1, 'billing_recipient_mode' => 'representative', 'billing_representative_id' => 101]);
        $this->db->table('clubora.canonical_contacts')->insert([['id' => 91, 'tenant_id' => 71, 'kind' => 'person', 'name' => 'Stored guardian', 'email' => 'stored@example.invalid'],
            ['id' => 92, 'tenant_id' => 72, 'kind' => 'person', 'name' => 'Foreign guardian', 'email' => 'foreign@example.invalid']]);
        $this->db->table('clubora.representative_relation_types')->insert([['id' => 1, 'tenant_id' => 71, 'code' => 'guardian', 'name_de' => 'Vertretung', 'name_en' => 'Representative', 'active' => 1],
            ['id' => 2, 'tenant_id' => 72, 'code' => 'foreign', 'name_de' => 'Fremd', 'name_en' => 'Foreign', 'active' => 1]]);
        $this->db->table('clubora.member_representatives')->insert([['id' => 101, 'tenant_id' => 71, 'member_id' => 11, 'contact_id' => 91, 'relation_type_id' => 1, 'is_legal' => 1,
            'state' => 'approved', 'approved_by' => 1, 'approved_at' => '2026-11-29 12:00:00'],
            ['id' => 102, 'tenant_id' => 72, 'member_id' => 11, 'contact_id' => 92, 'relation_type_id' => 2, 'is_legal' => 1,
                'state' => 'approved', 'approved_by' => 1, 'approved_at' => '2026-11-29 12:00:00']]);
        $this->db->table('clubora.registration_statuses')->insert([['id' => 1, 'tenant_id' => 71, 'name' => 'Accept', 'workflow_key' => 'accepted', 'active' => 1],
            ['id' => 2, 'tenant_id' => 71, 'name' => 'Reject', 'workflow_key' => 'rejected', 'active' => 1],
            ['id' => 3, 'tenant_id' => 72, 'name' => 'Foreign accept', 'workflow_key' => 'accepted', 'active' => 1]]);
        $this->tenant = Tenant::findOrFail(71); $this->office = Account::findOrFail(1);
        Filament::setCurrentPanel(Filament::getPanel('clubunio'));
        Filament::setTenant($this->tenant, isQuiet: true);
        $this->actingAs($this->office, 'clubunio');
        $snapshot = ['tenant' => 71, 'revision' => 'forms-snapshot'];
        $this->withSession(['clubunio_context.1' => $snapshot]);
        // Livewire's test broker skips web middleware, including StartSession. Attach
        // the real array session before snapshot verification, not after hydration.
        app()->rebinding('request', function ($app, $request) {
            if (! $request->hasSession()) $request->setLaravelSession($app['session']->driver());
        });
        request()->setLaravelSession(session()->driver());
        request()->setUserResolver(fn ($guard = null) => auth($guard)->user());
        Http::preventStrayRequests(); Mail::fake();
    }

    protected function tearDown(): void
    {
        Date::setTestNow(); DB::purge('clubunio'); parent::tearDown();
    }

    public static function locales(): array { return ['German' => ['de'], 'English' => ['en']]; }
    public static function surfaces(): array
    {
        $cases = [];
        foreach (['member', 'guided', 'applicant', 'acceptance'] as $surface) {
            foreach (['de', 'en'] as $locale) $cases[$surface.' '.$locale] = [$surface, $locale];
        }
        return $cases;
    }
    private function rows(): array
    {
        return [self::FIRST => ['client_key' => self::FIRST, 'kind' => 'person', 'name' => 'First guardian', 'email' => 'first@example.invalid', 'relation_type_id' => 1, 'is_legal' => true, 'login_enabled' => false],
            self::SECOND => ['client_key' => self::SECOND, 'kind' => 'person', 'name' => 'Second guardian', 'email' => 'second@example.invalid', 'relation_type_id' => 1, 'is_legal' => true, 'login_enabled' => false]];
    }
    private function initial(): array
    {
        return ['first_name' => 'Synthetic', 'last_name' => 'Child', 'birth_date' => '2018-01-01', 'email' => null,
            'street' => 'Test street', 'postal_code' => '4450', 'city' => 'Synthetic town',
            'country_id' => 1, 'nationality_id' => 1, 'gender_id' => 1, 'status_id' => 1, 'type_id' => 1,
            'representatives' => $this->rows(), 'billing_recipient_key' => null];
    }
    private function page(string $surface, Member|Registration|null $record = null, array $initial = [])
    {
        return Livewire::test(RepresentativeBillingFormsHarness::class, ['surface' => $surface, 'record' => $record, 'initial' => $initial]);
    }
    private function field($page, string $name): ?Field
    {
        return $page->instance()->getSchema('form')->getComponent(fn ($component) => $component instanceof Field && $component->getName() === $name, withHidden: true);
    }
    private function registration(?string $selection = 'representative:'.self::SECOND): Registration
    {
        $record = new Registration;
        $record->forceFill(['tenant_id' => 71, 'first_name' => 'Applicant', 'last_name' => 'Fixture', 'birth_date' => '2018-01-01', 'revision' => 1,
            'applicant_encrypted' => Crypt::encryptString(json_encode(['representatives' => array_values($this->rows()), 'billing_recipient_key' => $selection], JSON_THROW_ON_ERROR))])->save();
        return $record;
    }

    #[DataProvider('locales')]
    public function test_normal_member_create_form_defaults_to_self_and_preserves_explicit_nomination(string $locale): void
    {
        app()->setLocale($locale);
        $page = $this->page('member', initial: $this->initial());
        $select = $this->field($page, 'billing_recipient_key');
        $this->assertInstanceOf(Select::class, $select);
        $this->assertTrue($select->isRequired());
        $this->assertSame(trans('billing_recipients.label'), $select->getLabel());
        $this->assertSame(['self' => trans('billing_recipients.self'), 'representative:'.self::FIRST => 'First guardian', 'representative:'.self::SECOND => 'Second guardian'], $select->getOptions());
        $this->assertSame('self', $select->getState());
        $this->assertInstanceOf(Repeater::class, $this->field($page, 'representatives'));
        $this->assertTrue($this->field($page, 'representatives')->isVisible());
        $rowSchema = array_values($this->field($page, 'representatives')->getChildSchemas())[0];
        $contactEmail = $rowSchema->getComponent(fn ($component) => $component instanceof Field && $component->getName() === 'email');
        // English labels must not be translated again into the email.php catalogue array.
        $this->assertInstanceOf(Field::class, $contactEmail);
        $this->assertIsString($contactEmail->getLabel());
        $this->assertSame(trans('representatives.email'), $contactEmail->getLabel());
        foreach (['billing_recipient_id', 'mother_email', 'father_email'] as $name) {
            $this->assertTrue($this->field($page, $name)->isHidden());
            $this->assertFalse($this->field($page, $name)->isDehydrated());
        }
        $page->assertSee(trans('billing_recipients.label'))->assertSee(trans('representatives.add'));
        $page->set('data.birth_date', '1980-01-01');
        $this->assertArrayHasKey('self', $this->field($page, 'billing_recipient_key')->getOptions());
        $this->assertSame('self', $this->field($page, 'billing_recipient_key')->getState());
        $page->set('data.birth_date', '2018-01-01')->set('data.representatives', [self::SECOND => $this->rows()[self::SECOND]]);
        $this->assertCount(2, $this->field($page, 'billing_recipient_key')->getOptions());
        $this->assertSame('self', $this->field($page, 'billing_recipient_key')->getState());
    }

    #[DataProvider('locales')]
    public function test_normal_member_edit_hydrates_saved_selection_and_reloads_current_tenant_options(string $locale): void
    {
        app()->setLocale($locale);
        $member = Member::findOrFail(11);
        $page = $this->page('member', $member, $member->getAttributes());
        $select = $this->field($page, 'billing_recipient_key');
        $this->assertSame('representative:101', $select->getState());
        $this->assertSame(['self' => trans('billing_recipients.self'), 'representative:101' => 'Stored guardian ('.($locale === 'de' ? 'Vertretung' : 'Representative').')'], $select->getOptions());
        $this->assertTrue($this->field($page, 'representatives')->isHidden());
        $page->assertSee(trans('billing_recipients.label'))->assertDontSee('Foreign guardian');
        $this->db->table('clubora.member_representatives')->where('id', 101)->update(['state' => 'revoked']);
        $this->assertSame(['self' => trans('billing_recipients.self')], $select->getOptions());
    }

    #[DataProvider('locales')]
    public function test_edit_recipient_options_follow_unsaved_birth_date_and_company_without_changing_the_record(string $locale): void
    {
        app()->setLocale($locale);
        $member = Member::findOrFail(11);
        $savedDate = $member->birth_date->toDateString();
        $page = $this->page('member', $member, $member->getAttributes());
        $page->set('data.birth_date', '1980-01-01');
        $this->assertArrayHasKey('self', $this->field($page, 'billing_recipient_key')->getOptions());
        $this->assertSame('representative:101', $this->field($page, 'billing_recipient_key')->getState());
        $this->assertSame($savedDate, $member->fresh()->birth_date->toDateString());
        $page->set('data.birth_date', '2008-11-30'); // Exactly eighteen on the frozen date.
        $this->assertArrayHasKey('self', $this->field($page, 'billing_recipient_key')->getOptions());
        $page->set('data.birth_date', '2008-12-01');
        $this->assertArrayHasKey('self', $this->field($page, 'billing_recipient_key')->getOptions());
        $page->set('data.birth_date', null);
        $this->assertArrayHasKey('self', $this->field($page, 'billing_recipient_key')->getOptions());
        $page->set('data.company', 'Synthetic organisation');
        $this->assertArrayHasKey('self', $this->field($page, 'billing_recipient_key')->getOptions());
        $page->set('data.company', null);
        $this->assertArrayHasKey('self', $this->field($page, 'billing_recipient_key')->getOptions());
        $this->assertNull($member->fresh()->company);
    }

    #[DataProvider('locales')]
    public function test_guided_member_second_step_contains_real_intake_billing_without_legacy_lookup(string $locale): void
    {
        app()->setLocale($locale);
        $page = $this->page('guided', initial: $this->initial());
        $wizard = $page->instance()->getSchema('form')->getComponent(fn ($component) => $component instanceof Wizard);
        $steps = $wizard->getChildSchema()->getComponents();
        $this->assertCount(3, $steps);
        $second = $steps[1]->getChildSchema();
        $this->assertNotNull($second->getComponent(fn ($component) => $component instanceof Repeater && $component->getName() === 'representatives'));
        $select = $second->getComponent(fn ($component) => $component instanceof Select && $component->getName() === 'billing_recipient_key');
        $this->assertSame(trans('billing_recipients.label'), $select->getLabel());
        $this->assertSame('self', $select->getState());
        $this->assertCount(3, $select->getOptions());
        $this->assertNull($this->field($page, 'billing_recipient_id'));
        $this->assertNull($this->field($page, 'mother_email'));
        $this->assertFalse($this->field($page, 'email')->isRequired());
        $page->assertSee(trans('billing_recipients.choose'));
    }

    #[DataProvider('locales')]
    public function test_real_guided_capture_mount_defaults_to_self(string $locale): void
    {
        app()->setLocale($locale);
        $page = new GuidedCapture;
        $page->kind = 'member';
        $page->mount();
        $this->assertSame('self', $page->data['billing_recipient_key']);
        $this->assertSame([], $page->data['representatives']);
        $this->assertArrayNotHasKey('billing_recipient_id', $page->data);
        $this->assertSame(1, (int) $page->data['status_id']);
        $this->assertSame(1, (int) $page->data['type_id']);
    }

    #[DataProvider('locales')]
    public function test_applicant_minor_can_validate_without_own_email_but_requires_explicit_billing_selection(string $locale): void
    {
        app()->setLocale($locale);
        $page = $this->page('applicant', initial: $this->initial());
        $this->assertFalse($this->field($page, 'email')->isRequired());
        $this->assertNull($this->field($page, 'billing_recipient_id'));
        $this->assertNull($this->field($page, 'mother_email'));
        $this->assertSame('self', $this->field($page, 'billing_recipient_key')->getState());
        $page->set('data.billing_recipient_key', null)->call('validateForm')->assertHasErrors(['data.billing_recipient_key' => 'required']);
        $page->set('data.billing_recipient_key', 'representative:'.self::SECOND)->call('validateForm')->assertHasNoErrors();
        $this->assertNull($page->instance()->data['email']);
        $page->assertSee(trans('billing_recipients.label'))->assertSee(trans('representatives.title'));
    }

    #[DataProvider('locales')]
    public function test_acceptance_options_and_selection_come_from_encrypted_registration_not_live_form_rows(string $locale): void
    {
        app()->setLocale($locale);
        $record = $this->registration();
        $page = $this->page('acceptance', $record, ['status_id' => 1, 'representatives' => []]);
        $select = $this->field($page, 'billing_recipient_key');
        $this->assertTrue($select->isVisible());
        $this->assertSame('representative:'.self::SECOND, $select->getState());
        $this->assertSame(['self' => trans('billing_recipients.self'), 'representative:'.self::FIRST => 'First guardian', 'representative:'.self::SECOND => 'Second guardian'], $select->getOptions());
        $this->assertSame(trans('billing_recipients.label'), $select->getLabel());
        $page->assertSee(trans('billing_recipients.label'));
        $page->set('data.status_id', 2);
        $this->assertTrue($this->field($page, 'billing_recipient_key')->isHidden());
        $page->set('data.status_id', 3);
        $this->assertTrue($this->field($page, 'billing_recipient_key')->isHidden());
        $unnominated = $this->page('acceptance', $this->registration(null), ['status_id' => 1]);
        $this->assertSame('self', $this->field($unnominated, 'billing_recipient_key')->getState());
        $this->assertCount(3, $this->field($unnominated, 'billing_recipient_key')->getOptions());
    }

    #[DataProvider('locales')]
    public function test_applicant_edit_keeps_the_encrypted_client_key_nomination_on_hydration(string $locale): void
    {
        app()->setLocale($locale);
        $record = $this->registration();
        $page = $this->page('applicant', $record, app(RegistrationDataService::class)->formValues($record));
        $select = $this->field($page, 'billing_recipient_key');
        $this->assertSame('representative:'.self::SECOND, $select->getState());
        $this->assertSame(['self' => trans('billing_recipients.self'), 'representative:'.self::FIRST => 'First guardian', 'representative:'.self::SECOND => 'Second guardian'], $select->getOptions());
        $this->assertSame(['First guardian', 'Second guardian'], array_column($this->field($page, 'representatives')->getState(), 'name'));
    }

    #[DataProvider('surfaces')]
    public function test_disabled_canonical_flag_preserves_actual_legacy_schema(string $surface, string $locale): void
    {
        app()->setLocale($locale);
        config(['clubunio-representatives.enabled' => false]);
        $page = $this->page($surface, $surface === 'acceptance' ? $this->registration() : null, ['billing_recipient_id' => 1]);
        $this->assertNull($this->field($page, 'billing_recipient_key'));
        $this->assertNull($this->field($page, 'representatives'));
        if ($surface !== 'acceptance') {
            $this->assertTrue($this->field($page, 'billing_recipient_id')->isVisible());
            $this->assertTrue($this->field($page, 'billing_recipient_id')->isRequired());
            $this->assertTrue($this->field($page, 'email')->isRequired() || $surface === 'member');
        }
    }

    public function test_feature_opt_in_is_recomputed_for_current_panel_tenant(): void
    {
        $this->assertNotNull($this->field($this->page('member'), 'billing_recipient_key'));
        Filament::setTenant(Tenant::findOrFail(72), isQuiet: true);
        foreach (['member', 'applicant', 'acceptance'] as $surface) {
            $this->assertNull($this->field($this->page($surface), 'billing_recipient_key'));
        }
    }

    public function test_resource_rights_and_guided_context_are_fresh_after_membership_or_tenant_change(): void
    {
        $this->assertTrue(MemberResource::canCreate());
        $this->assertTrue(MemberResource::canEdit(Member::findOrFail(11)));
        $foreign = new Member; $foreign->forceFill(['id' => 12, 'tenant_id' => 72]);
        $this->assertFalse(MemberResource::canEdit($foreign));
        $page = new GuidedCapture;
        $page->kind = 'member'; $page->workspaceSnapshot = session()->get('clubunio_context.1');
        $this->assertInstanceOf(Schema::class, $page->form(Schema::make(new RepresentativeBillingFormsHarness)));
        session()->put('clubunio_context.1', ['tenant' => 71, 'revision' => 'changed']);
        try { $page->form(Schema::make(new RepresentativeBillingFormsHarness)); $this->fail('Stale workspace snapshot accepted'); }
        catch (HttpException $error) { $this->assertSame(419, $error->getStatusCode()); }
        session()->put('clubunio_context.1', $page->workspaceSnapshot);
        $this->db->table('clubora.tenant_accounts')->where('account_id', 1)->delete();
        $this->assertFalse(MemberResource::canCreate());
        try { $page->form(Schema::make(new RepresentativeBillingFormsHarness)); $this->fail('Revoked membership accepted'); }
        catch (HttpException $error) { $this->assertSame(403, $error->getStatusCode()); }
    }
    public function test_encrypted_migration_preserves_originals_skips_accepted_and_never_grants_login(): void
    {
        $db=DB::connection('clubunio');
        foreach (['active integer default 1','accepted_at text','status_id integer'] as $column) $db->statement('ALTER TABLE clubora.registrations ADD COLUMN '.$column);
        $db->statement('CREATE TABLE clubora.object_changes(id integer primary key,tenant_id integer,actor_id integer,object_type text,object_id integer,before_value text,after_value text)');
        $db->table('clubora.representative_relation_types')->insert(['id'=>3,'tenant_id'=>71,'code'=>'mother','name_de'=>'Mutter','name_en'=>'Mother','active'=>1]);
        $db->table('clubora.billing_recipients')->insert(['id'=>3,'tenant_id'=>71,'name'=>'Mother','active'=>1,'email_field'=>'mother_email']);
        $payload=['mother_name'=>'Existing parent','mother_email'=>'parent@example.invalid','billing_recipient_id'=>3,'notes'=>'Keep original free text','ahv'=>'synthetic-sensitive-value'];
        foreach ([21,22,23] as $id) {
            $data=$payload;if($id===22)$data['mother_name']='';
            $db->table('clubora.registrations')->insert(['id'=>$id,'tenant_id'=>71,'first_name'=>'Synthetic','last_name'=>'Child','birth_date'=>'2018-01-01','revision'=>1,
                'active'=>1,'accepted_at'=>$id===23?'2026-11-30':null,'applicant_encrypted'=>Crypt::encryptString(json_encode($data))]);
        }
        $service=app(\App\ClubUnio\Services\RegistrationRepresentativeMigration::class);$actor=Account::findOrFail(1);$tenant=Tenant::findOrFail(71);
        $before=$db->table('clubora.registrations')->pluck('applicant_encrypted','id')->all();
        $preview=$service->run($actor,$tenant);self::assertSame(1,$preview['counts']['converted']);self::assertSame(1,$preview['counts']['review']);
        self::assertSame($before,$db->table('clubora.registrations')->pluck('applicant_encrypted','id')->all());
        $service->run($actor,$tenant,$preview['plan_hash']);
        $converted=json_decode(Crypt::decryptString(Registration::findOrFail(21)->applicant_encrypted),true);
        foreach($payload as $key=>$value)self::assertSame($value,$converted[$key]);
        self::assertFalse($converted['representatives'][0]['login_enabled']);self::assertNull($converted['representatives'][0]['login_email']);
        self::assertStringStartsWith('representative:',$converted['billing_recipient_key']);
        self::assertSame($before[23],$db->table('clubora.registrations')->where('id',23)->value('applicant_encrypted'));
        self::assertSame(2,$db->table('clubora.object_changes')->count());
        $again=$service->run($actor,$tenant);self::assertSame(0,$again['counts']['converted']);self::assertSame(0,$again['counts']['review']);
        self::assertStringNotContainsString('parent@example.invalid',json_encode($db->table('clubora.object_changes')->get()));
        self::assertSame(2,$db->table('clubora.canonical_contacts')->count());
    }
    public function test_review_queue_is_tenant_scoped_read_only_and_reflects_manual_member_changes(): void
    {
        $db=$this->db;
        $db->statement('CREATE TABLE clubora.representative_billing_migrations(id integer primary key,tenant_id integer,member_id integer,state text,reason text)');
        $db->table('clubora.representative_billing_migrations')->insert([
            ['tenant_id'=>71,'member_id'=>11,'state'=>'review','reason'=>'minor_self'],
            ['tenant_id'=>72,'member_id'=>11,'state'=>'review','reason'=>'foreign_reason'],
        ]);
        $db->table('clubora.members')->where('id',11)->update(['billing_recipient_mode'=>'legacy']);
        $service=app(\App\ClubUnio\Services\MigrationReviewList::class);
        $before=$db->table('clubora.members')->where('id',11)->first();
        $open=$service->report($this->office,$this->tenant,'members',search:'Fixt');
        self::assertSame(1,$open['total']);self::assertSame(['minor_self'],$open['reasons']);
        self::assertEquals($before,$db->table('clubora.members')->where('id',11)->first());
        self::assertSame(0,$service->report($this->office,$this->tenant,'members',search:'%')['total']);
        self::assertSame(0,$service->report($this->office,$this->tenant,'members',reason:'foreign_reason')['total']);
        $db->table('clubora.members')->where('id',11)->update(['billing_recipient_mode'=>'representative']);
        self::assertSame(0,$service->report($this->office,$this->tenant,'members')['total']);
        self::assertSame(1,$service->report($this->office,$this->tenant,'members','resolved')['total']);
        self::assertSame(2,$db->table('clubora.representative_billing_migrations')->count());
        $db->table('clubora.tenant_accounts')->where('account_id',1)->delete();
        self::assertFalse($service->allowed($this->office,$this->tenant,'members'));
    }

    public function test_application_review_queue_excludes_other_tenants_and_historical_workflows(): void
    {
        foreach(['active integer default 1','accepted_at text','status_id integer'] as $column)$this->db->statement('ALTER TABLE clubora.registrations ADD COLUMN '.$column);
        foreach([[1,71,null,null,'review'],[2,72,null,null,'review'],[3,71,1,null,'review'],[4,71,2,null,'review'],[5,71,null,'2026-11-30','review'],[6,71,null,null,'resolved']] as [$id,$tenant,$status,$accepted,$state]) {
            $this->db->table('clubora.registrations')->insert(['id'=>$id,'tenant_id'=>$tenant,'first_name'=>'Synthetic','last_name'=>'Applicant','active'=>1,'status_id'=>$status,'accepted_at'=>$accepted,
                'applicant_encrypted'=>Crypt::encryptString(json_encode(['representatives_migration'=>['version'=>1,'state'=>$state,'reasons'=>$state==='review'?['billing_recipient_key']:[]]]))]);
        }
        $service=app(\App\ClubUnio\Services\MigrationReviewList::class);
        $report=$service->report($this->office,$this->tenant,'registrations');
        self::assertSame(1,$report['total']);self::assertSame(1,$report['rows']->first()->id);
        self::assertSame(['open'=>1,'resolved'=>1],$report['counts']);
        self::assertSame(6,$service->report($this->office,$this->tenant,'registrations','resolved')['rows']->first()->id);
        self::assertSame(6,$this->db->table('clubora.registrations')->count());
    }

    public function test_valid_manual_application_save_resolves_review_without_accepting_or_losing_sensitive_originals(): void
    {
        $this->db->statement('ALTER TABLE clubora.registrations ADD COLUMN details_complete integer default 0');
        foreach(['active integer default 1','accepted_at text','status_id integer'] as $column)$this->db->statement('ALTER TABLE clubora.registrations ADD COLUMN '.$column);
        $this->db->statement('CREATE TABLE clubora.object_changes(id integer primary key,tenant_id integer,actor_id integer,object_type text,object_id integer,before_value text,after_value text)');
        $record=$this->registration();
        $values=app(RegistrationDataService::class)->values($record);
        $values['representatives_migration']=['version'=>1,'state'=>'review','reasons'=>['billing_recipient_key']];$values['ahv']='synthetic-sensitive-original';
        $record->forceFill(['applicant_encrypted'=>Crypt::encryptString(json_encode($values))])->save();
        $input=array_diff_key($this->initial(),array_flip(['status_id','type_id']));$input['billing_recipient_key']='representative:'.self::SECOND;$input['revision']=1;
        $saved=app(RegistrationDataService::class)->save($this->office,$this->tenant,$record->id,$input);
        $values=app(RegistrationDataService::class)->values($saved);
        self::assertSame('resolved',$values['representatives_migration']['state']);self::assertSame('synthetic-sensitive-original',$values['ahv']);
        self::assertNull($saved->accepted_at);self::assertSame(2,$saved->revision);
        $queue=app(\App\ClubUnio\Services\MigrationReviewList::class);
        self::assertSame(0,$queue->report($this->office,$this->tenant,'registrations')['total']);
        self::assertSame(1,$queue->report($this->office,$this->tenant,'registrations','resolved')['total']);
        self::assertSame(2,$this->db->table('clubora.canonical_contacts')->count());
    }

    public function test_operator_self_fallback_and_plan_link_repair_are_atomic_scoped_and_repeatable(): void
    {
        $db = $this->db;
        $db->statement('ALTER TABLE clubora.members ADD COLUMN billing_recipient_revision integer default 1');
        foreach (['mother_name','mother_email','mother_mobile','father_name','father_email','father_mobile'] as $field) $db->statement('ALTER TABLE clubora.members ADD COLUMN '.$field.' text');
        $db->statement('CREATE TABLE clubora.representative_billing_migrations(id integer primary key,tenant_id integer,member_id integer,state text,reason text)');
        $db->statement('CREATE TABLE clubora.object_changes(id integer primary key,tenant_id integer,actor_id integer,object_type text,object_id integer,before_value text,after_value text)');
        $db->statement('CREATE TABLE clubora.legacy_training_plans(id integer primary key,tenant_id integer,state text,title text,plan_json text,plan_id integer,owner_id integer,team_season_id integer,imported_by integer,imported_at text,revision integer,created_at text,updated_at text)');
        $db->statement('CREATE TABLE clubora.training_plans(id integer primary key,tenant_id integer,title text,plan_json text,legacy_source_id integer,owner_id integer,team_season_id integer,archived_at text,shared integer)');
        $db->table('clubora.members')->insert(['id'=>13,'tenant_id'=>71,'first_name'=>'Child','last_name'=>'No contact','birth_date'=>'2018-01-01','status_id'=>1,'billing_recipient_mode'=>'legacy','billing_recipient_revision'=>1]);
        $db->table('clubora.members')->insert(['id'=>14,'tenant_id'=>72,'first_name'=>'Foreign','last_name'=>'No contact','billing_recipient_mode'=>'legacy','billing_recipient_revision'=>1]);
        // A usable confirmed representative must not be silently replaced by the fallback.
        $db->table('clubora.members')->where('id',11)->update(['billing_recipient_mode'=>'legacy','billing_representative_id'=>null]);
        foreach ([11,13,14] as $id) $db->table('clubora.representative_billing_migrations')->insert(['tenant_id'=>$id===14?72:71,'member_id'=>$id,'state'=>'review','reason'=>'invalid_email']);
        $db->table('clubora.legacy_training_plans')->insert(['id'=>1,'tenant_id'=>71,'state'=>'review','title'=>'Stored','plan_json'=>'{"title":"Stored"}','revision'=>1]);
        $db->table('clubora.training_plans')->insert(['id'=>7,'tenant_id'=>71,'title'=>'Stored','plan_json'=>'{"title":"Stored"}','legacy_source_id'=>1,'owner_id'=>1,'team_season_id'=>9,'archived_at'=>'2026-11-23','shared'=>0]);
        $service=app(\App\ClubUnio\Services\MigrationCompletionService::class);
        $plan=$service->run($this->office,$this->tenant);
        self::assertSame(1,$plan['self_fallback']);self::assertSame(1,$plan['representative_available']);self::assertSame(1,$plan['verified_plan_links']);
        $db->table('clubora.members')->where('id',13)->update(['email'=>'changed@example.invalid']);
        try{$service->run($this->office,$this->tenant,$plan['plan_hash']);self::fail('Stale plan accepted');}catch(HttpException $e){self::assertSame(409,$e->getStatusCode());}
        self::assertSame('review',$db->table('clubora.legacy_training_plans')->value('state'));
        $plan=$service->run($this->office,$this->tenant);$service->run($this->office,$this->tenant,$plan['plan_hash']);
        self::assertSame('self',$db->table('clubora.members')->where('id',13)->value('billing_recipient_mode'));
        self::assertSame('legacy',$db->table('clubora.members')->where('id',11)->value('billing_recipient_mode'));
        self::assertSame('legacy',$db->table('clubora.members')->where('id',14)->value('billing_recipient_mode'));
        self::assertSame(7,\App\ClubUnio\Models\LegacyTrainingPlan::findOrFail(1)->plan_id);
        self::assertSame('review',$db->table('clubora.legacy_training_plans')->value('state'));
        self::assertSame('imported',\App\ClubUnio\Models\LegacyTrainingPlan::findOrFail(1)->state);
        self::assertSame('2026-11-23',$db->table('clubora.training_plans')->value('archived_at'));self::assertSame(0,$db->table('clubora.training_plans')->value('shared'));
        self::assertSame(1,$db->table('clubora.object_changes')->count());
        $again=$service->run($this->office,$this->tenant);self::assertSame(0,$again['self_fallback']);self::assertSame(0,$again['plan_links']);
        $this->mock(\App\ClubUnio\Services\LegacyTrainingPlanSource::class)->shouldReceive('rows')->once()->andReturn(collect());
        $historical=app(\App\ClubUnio\Services\LegacyTrainingPlanImporter::class)->importHistorical($this->office,$this->tenant);
        self::assertSame([], $historical['eligible']); self::assertSame([], $historical['unresolved']);
        $db->table('clubora.legacy_training_plans')->where('id',1)->update(['state'=>'review','plan_id'=>null]);
        $db->table('clubora.training_plans')->where('id',7)->update(['plan_json'=>'{"title":"Changed"}']);
        self::assertSame(1,$service->run($this->office,$this->tenant)['verified_plan_links']);
        $db->table('clubora.training_plans')->where('id',7)->update(['plan_json'=>'{"title":"Stored"}','tenant_id'=>72]);
        try{$service->run($this->office,$this->tenant);self::fail('Foreign plan linked');}catch(HttpException $e){self::assertSame(409,$e->getStatusCode());}
    }

    public function test_approved_review_rules_ignore_inactive_and_preserve_manual_choices_and_missing_data(): void
    {
        $db=$this->db;$db->statement('ALTER TABLE clubora.members ADD COLUMN billing_recipient_revision integer default 1');
        $db->statement('CREATE TABLE clubora.representative_billing_migrations(id integer primary key,tenant_id integer,member_id integer,state text,reason text)');
        $db->statement('CREATE TABLE clubora.object_changes(id integer primary key,tenant_id integer,actor_id integer,object_type text,object_id integer,before_value text,after_value text)');
        $db->table('clubora.members')->where('id',11)->update(['billing_recipient_mode'=>'legacy','billing_representative_id'=>null,'birth_date'=>'2000-01-01','email'=>null]);
        foreach([[12,'Sponsor Ltd',null,null],[13,null,'2018-01-01',null],[14,null,null,'2020-01-01'],[15,null,null,null]]as[$id,$company,$birth,$exit])$db->table('clubora.members')->insert(['id'=>$id,'tenant_id'=>71,'first_name'=>'Synthetic','last_name'=>'Rules','company'=>$company,'birth_date'=>$birth,'exit_date'=>$exit,'status_id'=>1,'billing_recipient_mode'=>'legacy','billing_recipient_revision'=>1]);
        foreach([11,12,13,14,15]as$id)$db->table('clubora.representative_billing_migrations')->insert(['tenant_id'=>71,'member_id'=>$id,'state'=>'review','reason'=>'invalid_email']);
        $service=app(\App\ClubUnio\Services\BillingReviewRules::class);$plan=$service->run($this->office,$this->tenant);
        self::assertSame(['self_company'=>1,'self_supplier'=>0,'self_sponsor'=>0,'self_adult'=>1,'ignored_inactive'=>1,'manual'=>2],$plan['counts']);self::assertSame(0,$plan['changed']);
        $db->table('clubora.members')->where('id',11)->update(['birth_date'=>'1999-01-01']);
        try{$service->run($this->office,$this->tenant,$plan['plan_hash']);self::fail('Stale preview accepted');}catch(HttpException $e){self::assertSame(409,$e->getStatusCode());}
        $plan=$service->run($this->office,$this->tenant);$applied=$service->run($this->office,$this->tenant,$plan['plan_hash']);self::assertSame(2,$applied['changed']);
        self::assertNull($db->table('clubora.members')->where('id',11)->value('email'));self::assertNull($db->table('clubora.members')->where('id',12)->value('birth_date'));
        self::assertSame('legacy',$db->table('clubora.members')->where('id',14)->value('billing_recipient_mode'));
        self::assertSame(5,$db->table('clubora.representative_billing_migrations')->where('state','review')->count());
        $again=$service->run($this->office,$this->tenant);self::assertSame(0,$again['counts']['self_company']+$again['counts']['self_adult']);
        $list=app(\App\ClubUnio\Services\MigrationReviewList::class);self::assertSame(['open'=>2,'resolved'=>2,'ignored'=>1],$list->report($this->office,$this->tenant,'members')['counts']);
        self::assertSame(14,$list->report($this->office,$this->tenant,'members','ignored')['rows']->first()->id);
        self::assertSame(2,$db->table('clubora.object_changes')->count());
    }

    public function test_review_rule_age_boundary_and_company_priority_without_guessing_dates(): void
    {
        $service=new \App\ClubUnio\Services\BillingReviewRules;
        $base=['archived_at'=>null,'company'=>null,'exit_date'=>null,'ends_membership'=>false,'birth_date'=>'2008-12-02'];
        self::assertSame('self_adult',$service->decision((object)$base,'2026-12-02'));
        self::assertSame('manual',$service->decision((object)array_replace($base,['birth_date'=>'2008-12-03']),'2026-12-02'));
        self::assertSame('manual',$service->decision((object)array_replace($base,['birth_date'=>null]),'2026-12-02'));
        self::assertSame('manual',$service->decision((object)array_replace($base,['birth_date'=>'2028-01-01']),'2026-12-02'));
        self::assertSame('self_company',$service->decision((object)array_replace($base,['company'=>'Synthetic supplier','birth_date'=>null]),'2026-12-02'));
        self::assertSame('ignored_inactive',$service->decision((object)array_replace($base,['ends_membership'=>true]),'2026-12-02'));
        self::assertSame('self_adult',$service->decision((object)array_replace($base,['birth_date'=>'2008-02-29']),'2026-02-28'));
    }

    public function test_parent_intake_preserves_old_nomination_then_falls_back_to_father_then_mother(): void
    {
        $migration=app(\App\ClubUnio\Services\RegistrationRepresentativeMigration::class);
        $values=['first_name'=>'Synthetic','birth_date'=>'2018-01-01','mother_name'=>'Existing mother','mother_email'=>'mother@example.invalid','father_name'=>'Existing father','father_email'=>'father@example.invalid'];
        $types=['mother'=>3,'father'=>4];
        $father=$migration->candidate($values,71,123,$types,null);$mother=$migration->candidate($values,71,123,$types,'mother_email');
        self::assertCount(2,$father['values']['representatives']);
        foreach($father['values']['representatives']as$row)if($row['relation_type_id']===4)self::assertSame('representative:'.$row['client_key'],$father['values']['billing_recipient_key']);
        foreach($mother['values']['representatives']as$row)if($row['relation_type_id']===3)self::assertSame('representative:'.$row['client_key'],$mother['values']['billing_recipient_key']);
        $values['father_email']='';$fallback=$migration->candidate($values,71,123,$types,null);
        self::assertSame($mother['values']['billing_recipient_key'],$fallback['values']['billing_recipient_key']);
        $values['billing_recipient_key']='manual-selection';self::assertSame('manual-selection',$migration->candidate($values,71,123,$types,null)['values']['billing_recipient_key']);
        $values['representatives']=[];self::assertSame('canonical',$migration->candidate($values,71,123,$types,null)['action']);
    }

    public function test_legacy_application_form_prepares_existing_parents_without_writing_the_registration(): void
    {
        $this->db->table('clubora.representative_relation_types')->insert([['id'=>3,'tenant_id'=>71,'code'=>'mother','name_de'=>'Mutter','name_en'=>'Mother','active'=>1],['id'=>4,'tenant_id'=>71,'code'=>'father','name_de'=>'Vater','name_en'=>'Father','active'=>1]]);
        $r=$this->registration();$r->forceFill(['applicant_encrypted'=>Crypt::encryptString(json_encode(['mother_name'=>'Existing mother','mother_email'=>'mother@example.invalid','father_name'=>'Existing father','father_email'=>'father@example.invalid','billing_recipient_id'=>999]))])->save();
        $before=$r->applicant_encrypted;$form=app(RegistrationDataService::class)->formValues($r);
        self::assertCount(2,$form['representatives']);self::assertStringStartsWith('representative:',$form['billing_recipient_key']);
        self::assertSame($before,$r->fresh()->applicant_encrypted);self::assertSame(1,$r->fresh()->revision);
    }

    public function test_supplier_status_or_member_type_uses_the_company_rule_without_company_name(): void
    {
        $db=$this->db;$db->statement('ALTER TABLE clubora.members ADD COLUMN billing_recipient_revision integer default 1');
        $db->statement('CREATE TABLE clubora.representative_billing_migrations(id integer primary key,tenant_id integer,member_id integer,state text,reason text)');
        $db->statement('CREATE TABLE clubora.object_changes(id integer primary key,tenant_id integer,actor_id integer,object_type text,object_id integer,before_value text,after_value text)');
        foreach(['member_types','member_statuses']as$table)$db->table('clubora.'.$table)->insert(['id'=>3,'tenant_id'=>71,'code'=>'supplier','name'=>'Supplier','active'=>1]);
        foreach([[12,3,1],[13,1,3]]as[$id,$status,$type]){
            $db->table('clubora.members')->insert(['id'=>$id,'tenant_id'=>71,'first_name'=>'Synthetic','last_name'=>'Supplier','status_id'=>$status,'type_id'=>$type,'billing_recipient_mode'=>'legacy','billing_recipient_revision'=>1]);
            $db->table('clubora.representative_billing_migrations')->insert(['tenant_id'=>71,'member_id'=>$id,'state'=>'review','reason'=>'invalid_birth_date']);
        }
        $service=app(\App\ClubUnio\Services\BillingReviewRules::class);$plan=$service->run($this->office,$this->tenant);self::assertSame(2,$plan['counts']['self_supplier']);
        self::assertSame(2,$service->run($this->office,$this->tenant,$plan['plan_hash'])['changed']);
        self::assertSame(2,$db->table('clubora.members')->whereIn('id',[12,13])->where('billing_recipient_mode','self')->count());
        foreach([12,13]as$id)self::assertArrayHasKey('self',app(\App\ClubUnio\Services\MemberBillingRecipientService::class)->options(Member::findOrFail($id)));
    }

    #[DataProvider('locales')]
    public function test_registration_country_options_include_the_full_catalogue_in_both_languages(string $locale): void
    {
        app()->setLocale($locale);
        $rows = [];
        for ($id = 3; $id <= 250; $id++) {
            $rows[] = ['id' => $id, 'tenant_id' => 71, 'name' => 'Country '.$id, 'code' => null, 'active' => 1];
        }
        $this->db->table('clubora.countries')->insert($rows);
        $this->db->table('clubora.countries')->where('id', 249)->update(['name' => 'Schweiz', 'code' => 'CH', 'iso3' => 'CHE']);
        $this->db->table('clubora.countries')->where('id', 250)->update(['name' => 'Türkei', 'code' => 'TR', 'iso3' => 'TUR']);
        $page = $this->page('applicant', initial: $this->initial());
        foreach (['country_id', 'nationality_id'] as $name) {
            $field = $this->field($page, $name);
            self::assertTrue($field->isSearchable());
            self::assertTrue($field->isPreloaded());
            self::assertGreaterThanOrEqual(250, $field->getOptionsLimit());
            self::assertCount(249, $field->getOptions());
            self::assertArrayNotHasKey(2, $field->getOptions());
            self::assertSame($locale === 'de' ? 'Schweiz' : 'Switzerland', $field->getOptions()[249]);
            self::assertNotSame('250', $field->getOptions()[250]);
        }
    }

    #[DataProvider('locales')]
    public function test_registration_invalid_imported_lookup_requires_a_choice_without_changing_stored_data(string $locale): void
    {
        app()->setLocale($locale);
        $r = $this->registration();
        $values = $this->initial();
        $values['country_id'] = 9999;
        $values['nationality_id'] = 2; // Valid ID belonging to another tenant is not selectable.
        $r->forceFill(['applicant_encrypted' => Crypt::encryptString(json_encode($values))])->save();
        $before = $r->applicant_encrypted;
        $page = $this->page('applicant', $r, app(RegistrationDataService::class)->formValues($r));
        foreach (['country_id', 'nationality_id'] as $name) {
            $field = $this->field($page, $name);
            self::assertNull($field->getState());
        }
        $page->assertSee(__('Die gespeicherte Auswahl ist nicht mehr im Katalog vorhanden. Bitte erneut auswählen; es wurden keine Daten automatisch geändert.'));
        $page->call('validateForm')->assertHasErrors(['data.country_id' => 'required', 'data.nationality_id' => 'required']);
        self::assertSame($before, $r->fresh()->applicant_encrypted);
        self::assertSame(1, $r->fresh()->revision);
    }

    public function test_registration_only_retains_its_own_saved_inactive_lookup(): void
    {
        $this->db->table('clubora.countries')->insert([
            ['id' => 3, 'tenant_id' => 71, 'name' => 'Saved inactive', 'active' => 0],
            ['id' => 4, 'tenant_id' => 71, 'name' => 'Other inactive', 'active' => 0],
        ]);
        $r = $this->registration();
        $values = array_replace($this->initial(), ['country_id' => 3]);
        $r->forceFill(['applicant_encrypted' => Crypt::encryptString(json_encode($values))])->save();
        $page = $this->page('applicant', $r, app(RegistrationDataService::class)->formValues($r));
        self::assertEquals(3, $this->field($page, 'country_id')->getState());
        self::assertSame('Saved inactive', $this->field($page, 'country_id')->getOptionLabel());
        $page->assertDontSee(__('Die gespeicherte Auswahl ist nicht mehr im Katalog vorhanden. Bitte erneut auswählen; es wurden keine Daten automatisch geändert.'));
        self::assertArrayNotHasKey(4, $this->field($page, 'country_id')->getOptions());
        $page->fillForm(['country_id' => 4]);
        self::assertArrayNotHasKey(4, $this->field($page, 'country_id')->getOptions());
        $create = $this->page('applicant', initial: $this->initial());
        self::assertArrayNotHasKey(3, $this->field($create, 'country_id')->getOptions());
    }

    #[DataProvider('locales')]
    public function test_registration_edit_command_is_clear_and_keeps_workflow_guards(string $locale): void
    {
        app()->setLocale($locale);
        $table = \App\ClubUnio\Resources\RegistrationResource::table(\Filament\Tables\Table::make(new \App\ClubUnio\Resources\RegistrationResource\Pages\ListRegistrations));
        $action = $table->getFlatRecordActions()['applicant'];
        self::assertSame(__('Bearbeiten'), $action->getLabel());
        self::assertFalse($action->isIconButton());
        self::assertSame(__('Anmeldedaten bearbeiten'), $action->getModalHeading());
        self::assertSame(__('Speichern'), $action->getModalSubmitActionLabel());
        $record = (new Registration)->forceFill(['id' => 123, 'tenant_id' => 71, 'active' => true]);
        $record->setRelation('status', (new \App\ClubUnio\Models\RegistrationStatus)->forceFill(['workflow_key' => 'review']));
        $action->record($record);
        self::assertTrue($action->isVisible());
        $record->status->workflow_key = 'accepted';
        $action->clearVisibilityCache();
        self::assertFalse($action->isVisible());
        $record->status->workflow_key = 'review'; $record->active = false;
        $action->clearVisibilityCache();
        self::assertFalse($action->isVisible());
        $record->active = true; $record->tenant_id = 72;
        $action->clearVisibilityCache();
        self::assertFalse($action->isVisible());
        $record->tenant_id = 71;
        $this->db->table('clubora.tenant_accounts')->where('account_id', 1)->update(['role' => 'player']);
        $this->office->unsetRelation('tenants');
        $action->clearVisibilityCache();
        self::assertFalse($action->isVisible());
    }

    public function test_sponsor_status_or_type_uses_self_and_never_confuses_deceased_status_with_sponsor_type(): void
    {
        $db=$this->db;$db->statement('ALTER TABLE clubora.members ADD COLUMN billing_recipient_revision integer default 1');
        foreach(['member_statuses','member_types']as$table)$db->statement('ALTER TABLE clubora.'.$table.' ADD COLUMN legacy_id integer');
        $db->statement('CREATE TABLE clubora.representative_billing_migrations(id integer primary key,tenant_id integer,member_id integer,state text,reason text)');
        $db->statement('CREATE TABLE clubora.object_changes(id integer primary key,tenant_id integer,actor_id integer,object_type text,object_id integer,before_value text,after_value text)');
        $db->table('clubora.member_statuses')->insert([['id'=>3,'tenant_id'=>71,'code'=>'legacy_3','legacy_id'=>3,'name'=>'Sponsor','active'=>1,'ends_membership'=>0],['id'=>4,'tenant_id'=>71,'code'=>'legacy_4','legacy_id'=>4,'name'=>'Verstorben','active'=>1,'ends_membership'=>1]]);
        $db->table('clubora.member_types')->insert(['id'=>3,'tenant_id'=>71,'code'=>'legacy_4','legacy_id'=>4,'name'=>'Sponsor','active'=>1]);
        foreach([[12,3,1],[13,1,3],[14,4,1]]as[$id,$status,$type]){
            $db->table('clubora.members')->insert(['id'=>$id,'tenant_id'=>71,'first_name'=>'Synthetic','last_name'=>'Case','status_id'=>$status,'type_id'=>$type,'billing_recipient_mode'=>'legacy','billing_recipient_revision'=>1]);
            $db->table('clubora.representative_billing_migrations')->insert(['tenant_id'=>71,'member_id'=>$id,'state'=>'review','reason'=>'invalid_birth_date']);
        }
        $service=app(\App\ClubUnio\Services\BillingReviewRules::class);$plan=$service->run($this->office,$this->tenant);self::assertSame(2,$plan['counts']['self_sponsor']);self::assertSame(1,$plan['counts']['ignored_inactive']);
        self::assertSame(2,$service->run($this->office,$this->tenant,$plan['plan_hash'])['changed']);
        foreach([12,13]as$id)self::assertArrayHasKey('self',app(\App\ClubUnio\Services\MemberBillingRecipientService::class)->options(Member::findOrFail($id)));
        self::assertSame('legacy',$db->table('clubora.members')->where('id',14)->value('billing_recipient_mode'));
    }

    public function test_complete_parent_can_be_used_without_modifying_incomplete_other_parent_source(): void
    {
        $service=new \App\ClubUnio\Services\MemberParentReviewMigration;
        $source=['mother_name'=>'Original mother','mother_email'=>'invalid-address','mother_mobile'=>'123','father_name'=>'Original father','father_email'=>'father@example.invalid'];
        $draft=$service->parentDraft($source);self::assertSame(['mother'],$draft['omitted']);self::assertNull($draft['values']['mother_email']);self::assertSame('invalid-address',$source['mother_email']);
        $candidate=app(\App\ClubUnio\Services\RegistrationRepresentativeMigration::class)->candidate($draft['values'],71,1,['mother'=>3,'father'=>4],'mother_email');
        self::assertSame('convert',$candidate['action']);self::assertCount(1,$candidate['values']['representatives']);self::assertSame(4,$candidate['values']['representatives'][0]['relation_type_id']);
        $source=['mother_name'=>'Original mother','mother_email'=>'mother@example.invalid','father_name'=>'','father_email'=>'father@example.invalid'];
        $draft=$service->parentDraft($source);self::assertSame(['father'],$draft['omitted']);self::assertSame('father@example.invalid',$source['father_email']);
        $candidate=app(\App\ClubUnio\Services\RegistrationRepresentativeMigration::class)->candidate($draft['values'],71,2,['mother'=>3,'father'=>4],null);self::assertSame(3,$candidate['values']['representatives'][0]['relation_type_id']);
    }

}
