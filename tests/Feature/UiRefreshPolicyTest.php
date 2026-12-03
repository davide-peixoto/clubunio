<?php

namespace Tests\Feature;

use App\ClubUnio\Models\{Account, Tenant};
use App\ClubUnio\Resources\DossierViewRecord;
use Filament\Actions\{Action, EditAction};
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Facades\Filament;
use Filament\Forms\Components\{Hidden, TextInput};
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\{Builder, Model};
use Illuminate\Support\Facades\{DB, Http, Mail, Validator};
use Illuminate\Validation\ValidationException;
use Livewire\Component;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class RefreshFixtureRecord extends Model
{
    protected $connection = 'clubunio';
    protected $table = 'clubora.refresh_records';
    protected $guarded = [];
    protected $hidden = ['secret'];
    public $timestamps = false;
    public function lines() { return $this->hasMany(RefreshFixtureLine::class, 'record_id'); }
    public function category() { return $this->belongsTo(RefreshFixtureCategory::class, 'category_id'); }
}
class RefreshFixtureLine extends RefreshFixtureRecord { protected $table = 'clubora.refresh_lines'; }
class RefreshFixtureCategory extends RefreshFixtureRecord { protected $table = 'clubora.refresh_categories'; }
class RefreshFixtureParent extends RefreshFixtureRecord { protected $table = 'clubora.refresh_parents'; }
class RefreshFixtureResource extends Resource
{
    protected static ?string $model = RefreshFixtureRecord::class;
    public static function canViewAny(): bool { return true; }
    public static function getEloquentQuery(): Builder
    {
        return RefreshFixtureRecord::where('tenant_id', Filament::getTenant()->id)->withSum('lines', 'amount');
    }
    public static function canView(Model $record): bool
    {
        return (int) $record->tenant_id === (int) Filament::getTenant()->id
            && (bool) DB::connection('clubunio')->table('clubora.refresh_permissions')->value('allowed');
    }
    public static function form(Schema $schema): Schema { return $schema->components([TextInput::make('label')]); }
    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([TextEntry::make('label'), TextEntry::make('category.name'), TextEntry::make('lines_sum_amount')]);
    }
}
class RefreshFixtureService
{
    public static function save(int $id, array $data): Model
    {
        Validator::make($data, ['label' => 'required|string|max:30', 'revision' => 'required|integer'])->validate();
        return DB::connection('clubunio')->transaction(function () use ($id, $data) {
            $row = RefreshFixtureResource::getEloquentQuery()->findOrFail($id);
            if ((int) $row->revision !== (int) $data['revision']) throw ValidationException::withMessages(['revision' => 'Stale fixture']);
            $row->update(['label' => $data['label'], 'revision' => $row->revision + 1, 'category_id' => 2]);
            return $row;
        });
    }
}
class RefreshFixturePage extends DossierViewRecord
{
    protected static string $resource = RefreshFixtureResource::class;
    public function getTitle(): string { return $this->getRecord()->label; }
    protected function getHeaderActions(): array
    {
        return [Action::make('editFixture')->schema([TextInput::make('label')->required()->maxLength(30), Hidden::make('revision')])
            ->fillForm(fn () => $this->getRecord()->only(['label', 'revision']))
            ->action(fn (array $data) => RefreshFixtureService::save($this->getRecord()->id, $data)),
            Action::make('addLine')->action(fn () => RefreshFixtureLine::create(['record_id' => $this->getRecord()->id, 'amount' => 5])),
            Action::make('failed')->action(function (Action $action) { $action->failure(); })];
    }
    public function render(): View { return view()->file(__DIR__.'/../Support/ui-refresh-page.blade.php'); }
}
class RefreshFixtureFormPage extends RefreshFixturePage
{
    public function infolist(Schema $schema): Schema { return $schema->components([]); }
}
class RefreshEmbeddedFixturePage extends RefreshFixturePage
{
    use \App\ClubUnio\Resources\EmbeddedFinancialRecord;
    public const DOSSIER_MODEL = RefreshFixtureParent::class;
    public const DOSSIER_FIELD = 'parent_id';
}
class RefreshFixtureTable extends Component implements HasActions, HasSchemas, HasTable
{
    use InteractsWithActions, InteractsWithSchemas, InteractsWithTable;
    public function table(Table $table): Table
    {
        return $table->query(RefreshFixtureResource::getEloquentQuery())->deferLoading(false)->columns([TextColumn::make('label')])
            ->recordActions([EditAction::make()->schema([TextInput::make('label')->required()->maxLength(30), Hidden::make('revision')])
                ->using(fn (Model $record, array $data) => RefreshFixtureService::save($record->id, $data))]);
    }
    public function warm(): void { $this->getTableRecords(); }
    public function render(): View { return view()->file(__DIR__.'/../Support/ui-refresh-table.blade.php'); }
}

class UiRefreshPolicyTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'clubunio', 'database.connections' => ['clubunio' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']],
            'cache.default' => 'array', 'session.driver' => 'array']);
        DB::purge('clubunio');$db = DB::connection('clubunio');$db->statement("ATTACH DATABASE ':memory:' AS clubora");
        $db->setQueryGrammar(new class($db) extends \Illuminate\Database\Query\Grammars\SQLiteGrammar {
            public function wrap($value, $prefixAlias = false)
            {
                return preg_replace('/"clubora"\."([^"]+)"\.\*/', '"$1".*', parent::wrap($value, $prefixAlias));
            }
        });
        $db->unprepared('CREATE TABLE clubora.refresh_records(id integer primary key,tenant_id integer,parent_id integer DEFAULT 1,label text,category_id integer,revision integer,secret text);
CREATE TABLE clubora.refresh_lines(id integer primary key,record_id integer,amount numeric);
CREATE TABLE clubora.refresh_categories(id integer primary key,name text);
CREATE TABLE clubora.refresh_parents(id integer primary key,tenant_id integer);
CREATE TABLE clubora.refresh_permissions(allowed integer);
CREATE TABLE clubora.accounts(id integer primary key,active integer,api_only integer,display_name text);
CREATE TABLE clubora.tenants(id integer primary key,name text,slug text);
CREATE TABLE clubora.tenant_accounts(tenant_id integer,account_id integer,role text);');
        $db->table('clubora.accounts')->insert(['id' => 1, 'active' => 1, 'api_only' => 0, 'display_name' => 'Synthetic']);
        $db->table('clubora.tenants')->insert(['id' => 1, 'name' => 'Synthetic', 'slug' => 'synthetic']);
        $db->table('clubora.tenant_accounts')->insert(['tenant_id' => 1, 'account_id' => 1, 'role' => 'admin']);
        $db->table('clubora.refresh_parents')->insert(['id' => 1, 'tenant_id' => 1]);
        \Illuminate\Support\Facades\Gate::define('view', fn ($actor, $record) => (int) $record->tenant_id === 1);
        $db->table('clubora.refresh_records')->insert([['id' => 1, 'tenant_id' => 1, 'label' => 'Before fixture', 'category_id' => 1, 'revision' => 1, 'secret' => 'hidden-fixture'],
            ['id' => 2, 'tenant_id' => 2, 'label' => 'Foreign fixture', 'category_id' => 1, 'revision' => 1, 'secret' => 'hidden-foreign']]);
        $db->table('clubora.refresh_categories')->insert([['id' => 1, 'name' => 'Old category'], ['id' => 2, 'name' => 'New category']]);
        $db->table('clubora.refresh_lines')->insert(['record_id' => 1, 'amount' => 10]);$db->table('clubora.refresh_permissions')->insert(['allowed' => 1]);
        Filament::setCurrentPanel(Filament::getPanel('clubunio'));Filament::setTenant(Tenant::findOrFail(1), isQuiet: true);
        $this->actingAs(Account::findOrFail(1), 'clubunio');
        app()->rebinding('request', function ($app, $request) {
            if (! $request->hasSession()) $request->setLaravelSession($app['session']->driver());
            $request->setUserResolver(fn ($guard = null) => auth($guard)->user());
        });
        request()->setLaravelSession(session()->driver());
        request()->setUserResolver(fn ($guard = null) => auth($guard)->user());
        Http::preventStrayRequests();Mail::fake();
    }
    protected function tearDown(): void { DB::purge('clubunio');parent::tearDown(); }
    public static function locales(): array { return [['de'], ['en']]; }

    #[DataProvider('locales')]
    public function test_successful_detail_action_updates_display_relationships_and_next_edit(string $locale): void
    {
        app()->setLocale($locale);
        $page = Livewire::test(RefreshFixturePage::class, ['record' => 1])->assertSee('Before fixture')->assertSee('Old category');
        $page->callAction('editFixture', data: ['label' => 'After fixture', 'revision' => 1])->assertHasNoActionErrors()
            ->assertSee('After fixture')->assertDontSee('Before fixture')->assertSee('New category')->assertDontSee('hidden-fixture');
        $this->assertSame(2, (int) $page->instance()->getRecord()->revision);
        $page->callAction('editFixture', data: ['label' => 'Second fixture', 'revision' => 2])->assertHasNoActionErrors()->assertSee('Second fixture');
        $this->assertSame(3, (int) $page->instance()->getRecord()->revision);
    }

    public function test_financial_aggregates_are_requeried_after_child_event_and_actions(): void
    {
        $page = Livewire::test(RefreshFixturePage::class, ['record' => 1]);
        $this->assertSame(10.0, (float) $page->instance()->getRecord()->lines_sum_amount);
        $page->callAction('addLine')->assertHasNoActionErrors();
        $this->assertSame(15.0, (float) $page->instance()->getRecord()->lines_sum_amount);
        RefreshFixtureLine::create(['record_id' => 1, 'amount' => 7]);
        $page->dispatch('dossier-record-updated', model: RefreshFixtureRecord::class, id: 1);
        $this->assertSame(22.0, (float) $page->instance()->getRecord()->lines_sum_amount);
    }

    public function test_real_finance_relation_dispatches_the_typed_parent_refresh_event(): void
    {
        $manager = new \App\ClubUnio\Resources\Relations\ExpenseLinesRelationManager;
        $manager->ownerRecord = RefreshFixtureRecord::findOrFail(1);
        (new \ReflectionMethod($manager, 'financeLinesChanged'))->invoke($manager);
        $events = \Livewire\store($manager)->get('dispatched');
        $event = $events[0]->serialize();
        $this->assertSame('dossier-record-updated', $event['name']);
        $this->assertSame(['model' => RefreshFixtureRecord::class, 'id' => 1], $event['params']);
        $page = Livewire::test(RefreshFixturePage::class, ['record' => 1]);
        RefreshFixtureLine::create(['record_id' => 1, 'amount' => 3]);
        $page->dispatch($event['name'], ...$event['params']);
        $this->assertSame(13.0, (float) $page->instance()->getRecord()->lines_sum_amount);
    }

    public function test_form_based_detail_is_refilled_without_manual_reload(): void
    {
        $page = Livewire::test(RefreshFixtureFormPage::class, ['record' => 1]);
        $page->callAction('editFixture', data: ['label' => 'Form updated', 'revision' => 1])->assertHasNoActionErrors()->assertSet('data.label', 'Form updated');
    }

    public function test_embedded_ownership_check_preserves_aggregates_and_schema_instance(): void
    {
        $page = Livewire::test(RefreshEmbeddedFixturePage::class, ['record' => 1, 'dossierId' => 1]);
        $this->assertSame(10.0, (float) $page->instance()->getRecord()->lines_sum_amount);
        $page->callAction('addLine')->assertHasNoActionErrors();
        $this->assertSame(15.0, (float) $page->instance()->getRecord()->lines_sum_amount);
        $page->callAction('editFixture', data: ['label' => 'Embedded updated', 'revision' => 1])->assertHasNoActionErrors()->assertSee('Embedded updated');
        $this->assertSame(15.0, (float) $page->instance()->getRecord()->lines_sum_amount);
    }

    public function test_invalid_and_stale_saves_keep_inputs_and_saved_display(): void
    {
        $page = Livewire::test(RefreshFixturePage::class, ['record' => 1]);
        $page->callAction('editFixture', data: ['label' => str_repeat('x', 31), 'revision' => 1])->assertHasActionErrors(['label' => 'max'])
            ->assertSee('Before fixture');
        $this->assertSame(str_repeat('x', 31), $page->instance()->mountedActions[0]['data']['label']);
        $this->assertSame('Before fixture', RefreshFixtureRecord::find(1)->label);
        $page->unmountAction()->callAction('editFixture', data: ['label' => 'Stale input', 'revision' => 0])->assertHasActionErrors();
        $this->assertSame('Before fixture', RefreshFixtureRecord::find(1)->label);
    }

    public function test_failed_action_does_not_replace_the_displayed_snapshot(): void
    {
        $page = Livewire::test(RefreshFixturePage::class, ['record' => 1]);
        RefreshFixtureRecord::whereKey(1)->update(['label' => 'Concurrent saved fixture']);
        $action = Action::make('failed');$action->failure();
        (new \ReflectionMethod($page->instance(), 'afterActionCalled'))->invoke($page->instance(), $action);
        $this->assertSame('Before fixture', $page->instance()->getRecord()->label);
        $this->assertSame('Concurrent saved fixture', RefreshFixtureRecord::findOrFail(1)->label);
    }

    public function test_foreign_child_event_is_ignored_and_read_rights_are_rechecked(): void
    {
        $page = Livewire::test(RefreshFixturePage::class, ['record' => 1]);
        $page->dispatch('dossier-record-updated', model: RefreshFixtureRecord::class, id: 2)->assertDontSee('Foreign fixture');
        DB::connection('clubunio')->table('clubora.refresh_permissions')->update(['allowed' => 0]);
        $page->dispatch('dossier-record-updated', model: RefreshFixtureRecord::class, id: 1)->assertForbidden();
    }

    #[DataProvider('locales')]
    public function test_table_edits_reload_after_warmed_previous_request_and_repeat(string $locale): void
    {
        app()->setLocale($locale);
        $page = Livewire::test(RefreshFixtureTable::class)->call('warm')->assertSee('Before fixture')->assertDontSee('Foreign fixture');
        $page->callTableAction('edit', 1, data: ['label' => 'Table updated', 'revision' => 1])->assertHasNoTableActionErrors()->assertSee('Table updated')->assertDontSee('Before fixture');
        $page->callTableAction('edit', 1, data: ['label' => 'Table repeated', 'revision' => 2])->assertHasNoTableActionErrors()->assertSee('Table repeated');
    }

    public function test_all_application_detail_pages_use_the_shared_policy(): void
    {
        $count = 0;
        foreach (glob(app_path('ClubUnio/Resources/*/Pages/View*.php')) as $file) {
            $source = file_get_contents($file);preg_match('/namespace\s+([^;]+);/', $source, $namespace);preg_match('/class\s+(\w+)/', $source, $name);
            $class = $namespace[1].'\\'.$name[1];
            if (! is_subclass_of($class, \Filament\Resources\Pages\ViewRecord::class)) continue;
            $this->assertTrue(is_subclass_of($class, DossierViewRecord::class), $class);$count++;
        }
        $this->assertGreaterThanOrEqual(11, $count);
    }
}
