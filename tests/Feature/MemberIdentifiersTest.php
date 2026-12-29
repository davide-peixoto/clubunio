<?php

namespace Tests\Feature;

use App\ClubUnio\Models\{Account, Member, Tenant};
use App\ClubUnio\Resources\MemberResource;
use App\ClubUnio\Services\{ImpersonationService, MemberAhvAccess, MemberIdentifiers, MemberService};
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Actions\EditAction;
use Filament\Facades\Filament;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\{Crypt, DB, Http};
use Illuminate\Validation\ValidationException;
use Livewire\Component;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class MemberEditHarness extends Component implements HasSchemas, HasActions
{
    use InteractsWithActions, InteractsWithSchemas;

    public function editAction(): EditAction
    {
        return MemberResource::editAction()->record(Member::findOrFail(11))
            ->schema(fn (Schema $schema) => MemberResource::form($schema));
    }

    public function render(): string
    {
        return '<div><x-filament-actions::modals /></div>';
    }
}

class MemberIdentifiersTest extends TestCase
{
    private Account $actor;
    private Tenant $tenant;
    private $db;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.key' => 'base64:'.base64_encode(random_bytes(32)), 'database.default' => 'clubunio',
            'database.connections.clubunio' => ['driver' => 'sqlite', 'database' => ':memory:'],
            'clubunio-representatives.enabled' => false, 'clubunio-bexio-contacts.enabled' => false]);
        DB::purge('clubunio');
        $this->db = DB::connection('clubunio');
        $this->db->statement("ATTACH DATABASE ':memory:' AS clubora");
        $this->db->setQueryGrammar(new class($this->db) extends \Illuminate\Database\Query\Grammars\SQLiteGrammar {
            public function wrap($value, $prefixAlias = false)
            {
                return preg_replace('/"clubora"\."([^"]+)"\.\*/', '"$1".*', parent::wrap($value, $prefixAlias));
            }
        });
        $this->db->unprepared(<<<'SQL'
CREATE TABLE clubora.tenants(id integer primary key, slug text, name text);
CREATE TABLE clubora.accounts(id integer primary key, active integer, api_only integer);
CREATE TABLE clubora.tenant_accounts(tenant_id integer, account_id integer, role text);
CREATE TABLE clubora.members(id integer primary key, tenant_id integer, archived_at text, created_at text, updated_at text,
    sfv_person_id text, js_number text, ahv_encrypted text);
CREATE TABLE clubora.object_changes(id integer primary key, tenant_id integer, actor_id integer, object_type text,
    object_id integer, before_value text, after_value text);
INSERT INTO clubora.tenants VALUES (1, 'test', 'Test');
INSERT INTO clubora.accounts VALUES (1, 1, 0);
INSERT INTO clubora.tenant_accounts VALUES (1, 1, 'office');
SQL);
        foreach (MemberService::FIELDS as $field) {
            $this->db->statement('ALTER TABLE clubora.members ADD COLUMN '.$field.' '.(in_array($field, ['honorary', 'free_membership', 'supporter', 'sponsor', 'spots']) ? 'integer default 0' : 'text'));
        }
        foreach (['countries', 'genders', 'member_types', 'billing_recipients', 'member_statuses'] as $table) {
            $this->db->statement('CREATE TABLE clubora.'.$table.'(id integer, tenant_id integer, name text, active integer, sort_order integer)');
        }
        $this->db->table('clubora.members')->insert(['id' => 11, 'tenant_id' => 1, 'first_name' => 'Test', 'last_name' => 'Member',
            'sfv_person_id' => '001234', 'js_number' => '005678', 'ahv_encrypted' => Crypt::encryptString('7560000000002')]);
        $this->tenant = Tenant::findOrFail(1);
        $this->actor = Account::findOrFail(1);
        Filament::setCurrentPanel(Filament::getPanel('clubunio'));
        Filament::setTenant($this->tenant, isQuiet: true);
        $this->actingAs($this->actor, 'clubunio');
        Http::preventStrayRequests();
        // The PostgreSQL team/role query uses jsonb. Stub only its scoped result.
        $this->mock(MemberAhvAccess::class)->shouldReceive('readableIds')->withArgs(
            fn ($actor, $tenant, $ids) => $actor->id === 1 && $tenant->id === 1 && $ids === [11]
        )->andReturn([11]);
    }

    private function input(): array
    {
        $member = Member::findOrFail(11);
        return ['_version' => MemberService::version($member),
            '_identifiers_version' => MemberIdentifiers::version($member, array_keys(MemberIdentifiers::COLUMNS)),
            'sfv_person_id' => $member->sfv_person_id, 'js_number' => $member->js_number, 'ahv' => MemberAhvAccess::decrypt($member->ahv_encrypted)];
    }

    private function save(array $data): Member
    {
        return app(MemberService::class)->updateDossier($this->actor, $this->tenant, 11, $data);
    }

    public static function locales(): array
    {
        return [['de'], ['en']];
    }

    #[DataProvider('locales')]
    public function test_edit_action_hydrates_and_updates_hidden_identifiers_without_logging_them(string $locale): void
    {
        app()->setLocale($locale);
        Livewire::test(MemberEditHarness::class)->mountAction('edit')->assertActionMounted('edit')
            ->assertFormFieldExists('sfv_person_id', fn ($field) => $field->isVisible() && $field->getLabel() === trans('association.person_id'))
            ->assertFormFieldExists('js_number', fn ($field) => $field->isVisible() && $field->getLabel() === trans('association.js_number'))
            ->assertFormFieldExists('ahv', fn ($field) => $field->isVisible() && $field->getLabel() === trans('association.ahv'))
            ->assertSchemaStateSet(['sfv_person_id' => '001234', 'js_number' => '005678', 'ahv' => '756.0000.0000.02'])
            ->fillForm(['sfv_person_id' => '0004321', 'js_number' => '0008765', 'ahv' => '756.0000.0000.19'])
            ->callMountedAction()->assertHasNoErrors()->assertActionNotMounted('edit');
        $member = Member::findOrFail(11);
        $this->assertSame('0004321', $member->sfv_person_id);
        $this->assertSame('0008765', $member->js_number);
        $this->assertSame('7560000000019', Crypt::decryptString($member->ahv_encrypted));
        $audit = $this->db->table('clubora.object_changes')->sole();
        $this->assertSame(['sfv_person_id', 'js_number', 'ahv'], json_decode($audit->after_value, true)['changed_identifiers']);
        foreach (['0004321', '0008765', '7560000000019', '756.0000.0000.19', $member->ahv_encrypted] as $value) {
            $this->assertStringNotContainsString($value, $audit->before_value.$audit->after_value.json_encode($member));
        }
    }

    public function test_invalid_or_duplicate_numbers_reject_the_entire_save_and_other_clubs_are_independent(): void
    {
        $this->db->table('clubora.members')->insert(['id' => 12, 'tenant_id' => 1, 'sfv_person_id' => '333',
            'js_number' => '444', 'ahv_encrypted' => Crypt::encryptString('756.0000.0000.19')]);
        foreach ([['sfv_person_id', 'A12'], ['js_number', str_repeat('1', 31)], ['ahv', '7560000000018'],
            ['sfv_person_id', '333'], ['js_number', '444'], ['ahv', '7560000000019']] as [$key, $value]) {
            try {
                $this->save([$key => $value, 'city' => 'Rejected'] + $this->input());
                $this->fail('Invalid identifier accepted');
            } catch (ValidationException $e) {
                $this->assertArrayHasKey($key, $e->errors());
            }
        }
        $this->assertNull(Member::findOrFail(11)->city);
        $this->assertSame(0, $this->db->table('clubora.object_changes')->count());
        $this->db->table('clubora.members')->where('id', 12)->update(['tenant_id' => 2]);
        $saved = $this->save(['sfv_person_id' => '333', 'js_number' => '444', 'ahv' => '7560000000019'] + $this->input());
        $this->assertSame('7560000000019', Crypt::decryptString($saved->ahv_encrypted));
    }

    public function test_empty_fields_can_be_filled_after_correcting_an_inline_error(): void
    {
        $this->db->table('clubora.members')->where('id', 11)->update(['sfv_person_id' => null, 'js_number' => null, 'ahv_encrypted' => null]);
        Livewire::test(MemberEditHarness::class)->mountAction('edit')
            ->fillForm(['sfv_person_id' => '0001', 'js_number' => '0002', 'ahv' => '756.0000.0000.11'])
            ->callMountedAction()->assertHasFormErrors(['ahv'])->assertActionMounted('edit')
            ->fillForm(['ahv' => '756 0000 0000 19'])
            ->callMountedAction()->assertHasNoErrors()->assertActionNotMounted('edit');
        $member = Member::findOrFail(11);
        $this->assertSame('0001', $member->sfv_person_id);
        $this->assertSame('0002', $member->js_number);
        $this->assertSame('756.0000.0000.19', MemberAhvAccess::decrypt($member->ahv_encrypted));
    }

    public function test_without_ahv_access_the_form_contains_no_ahv_and_preserves_it_on_save(): void
    {
        $cipher = Member::findOrFail(11)->ahv_encrypted;
        $this->mock(MemberAhvAccess::class)->shouldReceive('readableIds')->andReturn([]);
        $page = Livewire::test(MemberEditHarness::class)->mountAction('edit')->assertFormFieldDoesNotExist('ahv');
        $data = $page->get('mountedActions.0.data');
        $this->assertArrayNotHasKey('ahv', $data);
        $this->assertArrayNotHasKey('ahv_encrypted', $data);
        $page->fillForm(['js_number' => '777'])->callMountedAction()->assertHasNoErrors();
        $member = Member::findOrFail(11);
        $this->assertSame('777', $member->js_number);
        $this->assertSame($cipher, $member->ahv_encrypted);
    }

    public function test_noop_clear_and_stale_edits(): void
    {
        $input = $this->input();
        $cipher = Member::findOrFail(11)->ahv_encrypted;
        $this->assertSame($cipher, $this->save(['ahv' => '7560000000002'] + $input)->ahv_encrypted);
        $this->assertSame(0, $this->db->table('clubora.object_changes')->count());
        $cleared = $this->save(['ahv' => null, 'sfv_person_id' => '', 'js_number' => null] + $input);
        foreach (MemberIdentifiers::COLUMNS as $column) $this->assertNull($cleared->$column);
        $this->expectException(ValidationException::class);
        $this->save($input);
    }

    public function test_unreadable_ahv_is_preserved_on_other_edits_and_general_updates_ignore_identifiers(): void
    {
        $this->db->table('clubora.members')->where('id', 11)->update(['ahv_encrypted' => 'unreadable']);
        $saved = $this->save(['ahv' => null, 'city' => 'Changed'] + $this->input());
        $this->assertSame('unreadable', $saved->ahv_encrypted);
        $saved = app(MemberService::class)->update($this->actor, $this->tenant, 11, ['js_number' => '777', 'ahv' => '7560000000019'] + $this->input());
        $this->assertSame('005678', $saved->js_number);
        $this->assertSame('unreadable', $saved->ahv_encrypted);
    }

    public function test_revoked_ahv_access_blocks_submission_even_with_valid_form_version(): void
    {
        $input = ['ahv' => null] + $this->input();
        $this->mock(MemberAhvAccess::class)->shouldReceive('readableIds')->andReturn([]);
        $this->expectException(HttpException::class);
        $this->save($input);
    }

    public function test_support_session_cannot_read_or_submit_identifiers(): void
    {
        $input = ['js_number' => null] + $this->input();
        request()->setLaravelSession(session()->driver());
        session()->put(ImpersonationService::KEY, 1);
        $this->assertSame([], app(MemberIdentifiers::class)->editable($this->actor, $this->tenant, Member::findOrFail(11)));
        $this->expectException(HttpException::class);
        $this->save($input);
    }
}
