<?php

namespace Tests\Feature;

use App\ClubUnio\Models\{Account, Registration, Tenant};
use App\ClubUnio\Resources\RegistrationProcessActions;
use App\ClubUnio\Resources\RegistrationResource\Pages\ListRegistrations;
use App\ClubUnio\Services\{BackofficeReadContext, ModulePermissionService, RegistrationProcessService};
use Filament\Facades\Filament;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB, Http, Mail, Notification, Queue};
use Livewire\Component;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class RegistrationProcessActionsReadTest extends TestCase
{
    private Account $actor;
    private Tenant $tenant;
    private Registration $record;
    private int $views = 0;
    private int $revision = 1;

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'clubunio', 'database.connections' => [
            'clubunio' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''],
        ]]);
        DB::purge('clubunio');
        $db = DB::connection('clubunio');
        $db->statement("ATTACH DATABASE ':memory:' AS clubora");
        $db->setQueryGrammar(new class($db) extends \Illuminate\Database\Query\Grammars\SQLiteGrammar {
            public function wrap($value, $prefixAlias = false)
            {
                return preg_replace('/"clubora"\."([^"]+)"\.\*/', '"$1".*', parent::wrap($value, $prefixAlias));
            }
        });
        $db->unprepared(<<<'SQL'
CREATE TABLE clubora.accounts (id integer PRIMARY KEY, active boolean, api_only boolean);
CREATE TABLE clubora.tenants (id integer PRIMARY KEY, slug text, name text);
CREATE TABLE clubora.tenant_accounts (account_id integer, tenant_id integer, role text, access_profile_id integer);
CREATE TABLE clubora.account_roles (code text, active boolean);
CREATE TABLE clubora.access_profiles (id integer PRIMARY KEY, tenant_id integer, active boolean, permissions text);
SQL);
        $db->table('clubora.accounts')->insert(['id' => 7, 'active' => true, 'api_only' => false]);
        $db->table('clubora.tenants')->insert(['id' => 1, 'slug' => 'synthetic', 'name' => 'Synthetic club']);
        $db->table('clubora.tenant_accounts')->insert(['account_id' => 7, 'tenant_id' => 1, 'role' => 'profile', 'access_profile_id' => 2]);
        $db->table('clubora.account_roles')->insert(['code' => 'profile', 'active' => true]);
        $db->table('clubora.access_profiles')->insert(['id' => 2, 'tenant_id' => 1, 'active' => true,
            'permissions' => json_encode(['registrations.view', 'registrations.approve'])]);
        $this->actor = Account::findOrFail(7);
        $this->tenant = Tenant::findOrFail(1);
        $this->record = (new Registration)->forceFill(['id' => 100, 'tenant_id' => 1, 'team_season_id' => 10, 'active' => true]);
        Filament::setCurrentPanel(Filament::getPanel('clubunio'));
        Filament::auth()->setUser($this->actor);
        Filament::setTenant($this->tenant, isQuiet: true);
        $this->postRequest();
        $this->mock(RegistrationProcessService::class)->shouldReceive('view')->andReturnUsing(function ($actor, $tenant, $id) {
            $this->views++;
            // Model the repeated permission checks of the real projection, with real authorization.
            for ($i = 0; $i < 19; $i++) {
                abort_unless(app(ModulePermissionService::class)->allows($actor, $tenant, 'registrations', 'view'), 403);
            }
            return $this->projection($id);
        });
        Http::preventStrayRequests();
        Mail::fake(); Notification::fake(); Queue::fake();
    }

    protected function tearDown(): void
    {
        Http::assertNothingSent(); Mail::assertNothingSent(); Mail::assertNothingQueued();
        Notification::assertNothingSent(); Queue::assertNothingPushed();
        DB::purge('clubunio');
        parent::tearDown();
    }

    private function postRequest(): void
    {
        $request = Request::create('/livewire/update', 'POST');
        $request->setUserResolver(fn ($guard = null) => Filament::auth()->user());
        app()->instance('request', $request);
    }

    private function projection(int $id): array
    {
        return ['registration_id' => $id, 'registration_revision' => $this->revision + 10,
            'process' => ['revision' => $this->revision, 'applicant_consent' => 'pending', 'consent_source' => 'representative',
                'consent_representative_key' => 'synthetic', 'license_state' => 'not_started', 'license_reference' => null, 'license_note' => null],
            'consent_representatives' => ['synthetic' => 'Synthetic representative'],
            'options' => ['consent' => ['pending' => 'Pending', 'confirmed' => trans('registration_process.consent.confirmed'), 'declined' => 'Declined'],
                'license' => ['not_started' => trans('registration_process.license.not_started')],
                'trial' => ['attended' => 'Attended'], 'feedback' => ['recommend' => 'Recommend']],
            'trials' => [
                ['id' => 1, 'team_season_id' => 10, 'state' => 'attended', 'revision' => 4, 'starts_at' => '2026-12-01T17:00:00Z', 'feedback' => []],
                ['id' => 2, 'team_season_id' => 10, 'state' => 'scheduled', 'revision' => 1, 'starts_at' => '2026-12-02T17:00:00Z', 'feedback' => []],
                ['id' => 3, 'team_season_id' => 20, 'state' => 'attended', 'revision' => 1, 'starts_at' => '2026-12-03T17:00:00Z', 'feedback' => []],
            ]];
    }

    private function evaluate(string $method, string $key): array
    {
        return (new \ReflectionMethod(RegistrationProcessActions::class, $method))->invoke(null, $this->record, $key);
    }

    private function fields(string $key): array
    {
        return collect($this->evaluate('schema', $key))->keyBy(fn ($field) => $field->getName())->all();
    }

    public function test_plain_schema_never_builds_a_case_projection(): void
    {
        foreach (['start', 'assign', 'waitlist', 'entry', 'recommend', 'repeat_trial', 'reject', 'withdraw', 'reopen'] as $key) {
            $fields = $this->fields($key);
            $this->assertArrayHasKey('revision', $fields);
            $this->assertArrayHasKey('registration_revision', $fields);
            $this->assertArrayHasKey('reason', $fields);
        }
        $this->assertSame(0, $this->views);
    }

    public function test_each_data_dependent_schema_projects_once_and_preserves_options_in_both_languages(): void
    {
        foreach (['de', 'en'] as $locale) {
            app()->setLocale($locale);
            $before = $this->views;
            $consent = $this->fields('consent');
            $this->assertSame(['confirmed' => trans('registration_process.consent.confirmed'), 'declined' => 'Declined'], $consent['applicant_consent']->getOptions());
            $this->assertSame(['synthetic' => 'Synthetic representative'], $consent['consent_representative_key']->getOptions());
            $this->assertSame(trans('registration_process.consent_evidence'), $consent['reason']->getLabel());
            $this->assertSame([1, 2], array_keys($this->fields('trial')['trial_id']->getOptions()));
            $this->assertSame([1], array_keys($this->fields('feedback')['trial_id']->getOptions()));
            $this->assertSame(['not_started' => trans('registration_process.license.not_started')], $this->fields('license')['license_state']->getOptions());
            $this->assertSame($before + 4, $this->views);
            $this->assertFalse(request()->attributes->has(BackofficeReadContext::class));
        }
    }

    public function test_permission_reads_are_bounded_only_inside_the_projection(): void
    {
        $db = DB::connection('clubunio');
        $db->enableQueryLog(); $db->flushQueryLog();
        app(RegistrationProcessService::class)->view($this->actor, $this->tenant, 100);
        $plain = count($db->getQueryLog());
        $db->flushQueryLog();
        $fill = $this->evaluate('fill', 'recommend');
        $this->fields('recommend');
        $queries = $db->getQueryLog(); $db->disableQueryLog();
        $this->assertGreaterThan(50, $plain);
        $this->assertLessThanOrEqual(5, count($queries));
        foreach ($queries as $query) $this->assertStringStartsWith('select', strtolower($query['query']));
        $this->assertSame(['revision' => 1, 'registration_revision' => 11], $fill);
        $this->assertSame(2, $this->views);
        $this->assertFalse(request()->attributes->has(BackofficeReadContext::class));
    }

    public function test_same_request_reloads_revisions_and_revoked_grants_after_mutation(): void
    {
        $this->assertSame(1, $this->evaluate('fill', 'consent')['revision']);
        RegistrationProcessActions::run(new \stdClass, function () {
            $this->assertFalse(request()->attributes->has(BackofficeReadContext::class));
            $this->revision++;
        });
        $this->assertSame(2, $this->evaluate('fill', 'consent')['revision']);
        DB::connection('clubunio')->table('clubora.access_profiles')->update(['permissions' => '[]']);
        try {
            $this->evaluate('fill', 'consent');
            $this->fail('Revoked permission reused a prior form projection.');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
        $this->assertFalse(request()->attributes->has(BackofficeReadContext::class));
    }

    public function test_request_actor_tenant_and_locale_never_share_a_projection(): void
    {
        $this->fields('consent');
        $this->postRequest();
        $this->fields('consent');
        $this->assertSame(2, $this->views);
        Filament::setTenant((new Tenant)->forceFill(['id' => 2]), isQuiet: true);
        try { $this->fields('consent'); $this->fail('Foreign tenant was allowed.'); }
        catch (HttpException $e) { $this->assertSame(403, $e->getStatusCode()); }
        Filament::setTenant($this->tenant, isQuiet: true);
        $other = (new Account)->forceFill(['id' => 8, 'active' => true]);
        Filament::auth()->setUser($other);
        try { $this->fields('consent'); $this->fail('Unknown actor was allowed.'); }
        catch (HttpException $e) { $this->assertSame(403, $e->getStatusCode()); }
        Filament::auth()->setUser($this->actor);
        app()->setLocale('en');
        $this->assertSame(trans('registration_process.consent.confirmed'), $this->fields('consent')['applicant_consent']->getOptions()['confirmed']);
        $this->assertFalse(request()->attributes->has(BackofficeReadContext::class));
    }

    public function test_batched_livewire_calls_do_not_snapshot_mutations_or_reuse_read_facts(): void
    {
        app(RegistrationProcessService::class)->shouldReceive('transition')->once()->andReturnUsing(function () {
            $this->assertFalse(request()->attributes->has(BackofficeReadContext::class));
            $this->revision++;
            return [];
        });
        Livewire::test(RegistrationActionsReadBatchProbe::class)->update(calls: [
            ['method' => 'readForm', 'params' => []],
            ['method' => 'mutate', 'params' => []],
            ['method' => 'readForm', 'params' => []],
            ['method' => 'revoke', 'params' => []],
            ['method' => 'readForm', 'params' => []],
        ])->assertSet('revisions', [1, 2])->assertSet('denied', true);
        $this->assertFalse(request()->attributes->has(BackofficeReadContext::class));
    }

    public function test_success_refreshes_real_list_caches_once_without_changing_user_state(): void
    {
        $page = new RegistrationActionsReadListProbe;
        $page->prime();
        $state = [$page->activeTab, $page->tableFilters, $page->tableSearch, $page->tableSort];
        $this->assertSame('returned', RegistrationProcessActions::run($page, fn () => 'returned'));
        $this->assertSame(1, $page->refreshes);
        $this->assertTrue($page->cachesCleared());
        $this->assertSame($state, [$page->activeTab, $page->tableFilters, $page->tableSearch, $page->tableSort]);
    }

    public function test_failed_mutation_does_not_refresh_list_caches(): void
    {
        $page = new RegistrationActionsReadListProbe;
        $page->prime();
        try {
            RegistrationProcessActions::run($page, fn () => throw new \RuntimeException('Synthetic failure'));
            $this->fail('Expected failure.');
        } catch (\RuntimeException $e) { $this->assertSame('Synthetic failure', $e->getMessage()); }
        $this->assertSame(0, $page->refreshes);
        $this->assertFalse($page->cachesCleared());
    }

    public function test_refresh_rebuilds_tab_labels_already_materialized_in_content_schema(): void
    {
        $page = new RegistrationActionsReadListProbe;
        $first = $page->getSchema('content');
        $this->assertStringContainsString('Synthetic (3)', $first->getComponents()[0]->getChildComponents()[0]->getLabel());
        $page->rowCount = 2;
        RegistrationProcessActions::run($page, fn () => null);
        $next = $page->getSchema('content');
        $this->assertNotSame($first, $next);
        $this->assertStringContainsString('Synthetic (2)', $next->getComponents()[0]->getChildComponents()[0]->getLabel());
    }

    public function test_validation_failure_keeps_errors_and_does_not_refresh_after_reading(): void
    {
        $this->evaluate('fill', 'consent');
        $page = new class {
            public int $refreshes = 0;
            public function refreshAdmissionState(): void { $this->refreshes++; }
            public function getMountedActionSchemaName(): string { return 'mountedActionSchema'; }
            public function getSchema(string $name): object
            {
                return new class {
                    public function getStatePath(): string { return 'mountedActions.0.data'; }
                };
            }
        };
        try {
            RegistrationProcessActions::run($page, function () {
                $this->assertFalse(request()->attributes->has(BackofficeReadContext::class));
                throw \Illuminate\Validation\ValidationException::withMessages(['reason' => 'Synthetic validation error']);
            });
            $this->fail('Expected validation failure.');
        } catch (\Illuminate\Validation\ValidationException $e) {
            $this->assertSame(['mountedActions.0.data.reason' => ['Synthetic validation error']], $e->errors());
        }
        $this->assertSame(0, $page->refreshes);
        $this->assertFalse(request()->attributes->has(BackofficeReadContext::class));
    }

    public function test_all_owned_modals_have_the_admission_css_hook(): void
    {
        [$overview, $group] = RegistrationProcessActions::make();
        $actions = [$overview, RegistrationProcessActions::configure(), ...array_values($group->getFlatActions())];
        $this->assertCount(17, $actions);
        foreach ($actions as $action) $this->assertSame('cu-admission-modal', $action->getExtraModalWindowAttributes()['class']);
    }
}

class RegistrationActionsReadListProbe extends ListRegistrations
{
    public int $refreshes = 0;
    public int $rowCount = 3;

    public function getTabs(): array
    {
        return ['synthetic' => \Filament\Schemas\Components\Tabs\Tab::make('Synthetic ('.$this->rowCount.')')];
    }

    public function prime(): void
    {
        $this->cachedTabs = ['synthetic' => \Filament\Schemas\Components\Tabs\Tab::make('Synthetic')];
        $this->cachedTableRecords = new \Illuminate\Database\Eloquent\Collection;
        $this->activeTab = 'status_trial';
        $this->tableFilters = ['synthetic' => ['value' => 'kept']];
        $this->tableSearch = 'synthetic search';
        $this->tableSort = 'created_at:desc';
    }

    public function refreshAdmissionState(): void
    {
        $this->refreshes++;
        parent::refreshAdmissionState();
    }

    public function cachesCleared(): bool
    {
        return ! isset($this->cachedTabs) && $this->cachedTableRecords === null;
    }
}

class RegistrationActionsReadBatchProbe extends Component
{
    public array $revisions = [];
    public bool $denied = false;

    public function readForm(): void
    {
        $record = (new Registration)->forceFill(['id' => 100, 'tenant_id' => 1]);
        try {
            $data = (new \ReflectionMethod(RegistrationProcessActions::class, 'fill'))->invoke(null, $record, 'recommend');
            $this->revisions[] = $data['revision'];
        } catch (HttpException $e) {
            abort_unless($e->getStatusCode() === 403, 500);
            $this->denied = true;
        }
        abort_if(request()->attributes->has(BackofficeReadContext::class), 409);
    }

    public function mutate(): void
    {
        [, $group] = RegistrationProcessActions::make();
        $group->getFlatActions()['admission_consent']->call([
            'record' => (new Registration)->forceFill(['id' => 100, 'tenant_id' => 1]),
            'data' => ['revision' => 1, 'registration_revision' => 11],
            'livewire' => $this,
        ]);
    }

    public function revoke(): void
    {
        abort_if(request()->attributes->has(BackofficeReadContext::class), 409);
        DB::connection('clubunio')->table('clubora.access_profiles')->update(['permissions' => '[]']);
    }

    public function render(): string { return '<div></div>'; }
}
