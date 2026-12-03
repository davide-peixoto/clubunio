<?php

namespace Tests\Unit;

use App\ClubUnio\Models\{Account, Invoice, Tenant};
use App\ClubUnio\Services\{AdmissionContributionService, AdmissionLegacyMigrationService, RegistrationMessageService, RegistrationProcessService};
use Illuminate\Config\Repository;
use Illuminate\Container\Container;
use Illuminate\Database\Capsule\Manager;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Encryption\Encrypter;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Crypt, Facade, Http};
use Illuminate\Translation\{ArrayLoader, Translator};
use Illuminate\Validation\{Factory as ValidatorFactory, ValidationException};
use Mockery;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpKernel\Exception\HttpException;

/** In-memory SQLite only: no Laravel bootstrap, .env, external databases or provider credentials. */
class AdmissionLegacyMigrationTest extends TestCase
{
    private $previousApp;
    private $previousResolver;
    private $previousDispatcher;
    private $db;
    private Account $actor;
    private Tenant $tenant;
    private AdmissionLegacyMigrationService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->previousApp = Container::getInstance();
        $this->previousResolver = Model::getConnectionResolver();
        $this->previousDispatcher = Model::getEventDispatcher();
        $app = new class extends Container {
            public function abort($code, $message = '', array $headers = []) { throw new HttpException($code, $message, null, $headers); }
        };
        Container::setInstance($app);
        Facade::clearResolvedInstances();
        Facade::setFacadeApplication($app);
        $app->instance('config', new Repository);
        $app->instance('request', Request::create('/isolated-admission-migration', 'POST'));
        $loader = new ArrayLoader;
        foreach (['de', 'en'] as $locale) $loader->addMessages($locale, 'registration_process', require __DIR__.'/../../lang/'.$locale.'/registration_process.php');
        $translator = new Translator($loader, 'en');
        $app->instance('translator', $translator);
        $app->instance('validator', new ValidatorFactory($translator, $app));
        $app->instance('encrypter', new Encrypter(str_repeat('a', 32), 'AES-256-CBC'));
        $app->instance(Factory::class, (new Factory)->preventStrayRequests());
        $messages = Mockery::mock(RegistrationMessageService::class);
        $messages->shouldNotReceive('record');
        $app->instance(RegistrationMessageService::class, $messages);
        $capsule = new Manager($app);
        $capsule->addConnection(['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''], 'clubunio');
        $capsule->getDatabaseManager()->setDefaultConnection('clubunio');
        $capsule->bootEloquent();
        $app->instance('db', $capsule->getDatabaseManager());
        Model::clearBootedModels();
        Model::unsetEventDispatcher();
        $this->db = $capsule->getConnection('clubunio');
        $this->db->statement("ATTACH DATABASE ':memory:' AS clubora");
        $this->db->setQueryGrammar(new class($this->db) extends \Illuminate\Database\Query\Grammars\SQLiteGrammar {
            public function wrap($value, $prefixAlias = false) { return preg_replace('/"clubora"\."([^"]+)"\.\*/', '"$1".*', parent::wrap($value, $prefixAlias)); }
        });
        foreach ([
            'tenants' => 'slug TEXT',
            'accounts' => 'username TEXT, api_only BOOLEAN DEFAULT 0',
            'tenant_accounts' => 'account_id INTEGER, role TEXT, access_profile_id INTEGER',
            'registrations' => 'status_id INTEGER, accepted_at TEXT, member_id INTEGER, team_season_id INTEGER, technical_lead_member_id INTEGER,
                first_name TEXT, last_name TEXT, birth_date TEXT, applicant_encrypted TEXT, reviewed_by INTEGER, reviewed_at TEXT, acceptance_summary TEXT',
            'registration_statuses' => 'workflow_key TEXT, name TEXT',
            'members' => 'first_name TEXT',
            'seasons' => 'name TEXT',
            'team_seasons' => 'season_id INTEGER',
            'team_events' => 'team_season_id INTEGER',
            'team_players' => 'team_season_id INTEGER, member_id INTEGER',
            'invoices' => 'member_id INTEGER, season_id INTEGER, amount TEXT',
            'invoice_lines' => 'invoice_id INTEGER, contribution BOOLEAN, amount TEXT',
            'object_changes' => 'actor_id INTEGER, object_type TEXT, object_id INTEGER, before_value TEXT, after_value TEXT',
            'access_profiles' => 'permissions TEXT',
            'registration_events' => 'registration_id INTEGER, event_key TEXT, payload_encrypted TEXT',
            'notifications' => 'account_id INTEGER, body TEXT',
        ] as $table => $columns) {
            $this->db->statement("CREATE TABLE clubora.$table (id INTEGER PRIMARY KEY AUTOINCREMENT, tenant_id INTEGER, active BOOLEAN DEFAULT 1,
                revision INTEGER DEFAULT 1, created_at TEXT, updated_at TEXT, $columns, UNIQUE(tenant_id,id))");
        }
        foreach (['2026_12_03_020000_registration_process.php', '2026_12_03_020010_admission_contributions.php'] as $file) {
            $migration = require __DIR__.'/../../database/clubunio/'.$file;
            $sql = str_replace(['bigint GENERATED BY DEFAULT AS IDENTITY PRIMARY KEY', 'UNIQUE(tenant_id,id),', 'CHECK(ends_at>starts_at),', 'REFERENCES clubora.'],
                ['integer PRIMARY KEY AUTOINCREMENT', '', '', 'REFERENCES '], $migration->sql());
            $sql = str_replace('CREATE INDEX registration_process_worklist ON clubora.registration_processes', 'CREATE INDEX clubora.registration_process_worklist ON registration_processes', $sql);
            $this->db->unprepared($sql);
        }
        foreach ([1, 2] as $tenant) {
            $this->insert('tenants', ['id' => $tenant, 'tenant_id' => $tenant, 'slug' => 'synthetic-'.$tenant]);
            $this->insert('tenant_accounts', ['tenant_id' => $tenant, 'account_id' => 1, 'role' => 'office']);
            $this->insert('registration_process_policies', ['tenant_id' => $tenant, 'enabled' => 1]);
            foreach (['submitted', 'review', 'trial', 'pool', 'accepted', 'rejected'] as $key) {
                $this->insert('registration_statuses', ['tenant_id' => $tenant, 'workflow_key' => $key, 'name' => $key]);
            }
            foreach (['stage' => RegistrationProcessService::STAGES, 'license' => RegistrationProcessService::LICENSES, 'consent' => ['pending', 'confirmed', 'declined']] as $category => $codes) {
                foreach ($codes as $code) $this->insert('registration_process_options', ['tenant_id' => $tenant, 'category' => $category,
                    'code' => $code, 'name_de' => $code, 'name_en' => $code]);
            }
        }
        $this->insert('accounts', ['id' => 1, 'username' => 'synthetic@example.invalid']);
        $this->actor = Account::findOrFail(1);
        $this->tenant = Tenant::findOrFail(1);
        $this->service = new AdmissionLegacyMigrationService;
    }

    protected function tearDown(): void
    {
        try { Http::assertNothingSent(); Mockery::close(); }
        finally {
            $this->db?->disconnect();
            Model::clearBootedModels();
            if ($this->previousResolver) Model::setConnectionResolver($this->previousResolver); else Model::unsetConnectionResolver();
            if ($this->previousDispatcher) Model::setEventDispatcher($this->previousDispatcher); else Model::unsetEventDispatcher();
            Facade::clearResolvedInstances();
            Facade::setFacadeApplication($this->previousApp);
            Container::setInstance($this->previousApp);
            parent::tearDown();
        }
    }

    private function table(string $table) { return $this->db->table('clubora.'.$table); }
    private function insert(string $table, array $values): int { return $this->table($table)->insertGetId($values + ['tenant_id' => 1]); }
    private function registration(string $key = 'submitted', array $extra = [], int $tenant = 1): int
    {
        return $this->insert('registrations', $extra + ['tenant_id' => $tenant,
            'status_id' => $this->table('registration_statuses')->where('tenant_id', $tenant)->where('workflow_key', $key)->value('id'),
            'first_name' => 'Synthetic', 'last_name' => 'Applicant', 'birth_date' => '2000-01-01',
            'applicant_encrypted' => Crypt::encryptString('{"representatives":[{"name":"Original parent"}],"privacy_consent":true}'),
            'team_season_id' => 17, 'technical_lead_member_id' => 22, 'revision' => 7]);
    }
    private function plan(): array { return $this->service->plan($this->actor, $this->tenant); }
    private function apply(array $plan): array { return $this->service->apply($this->actor, $this->tenant, $plan); }
    private function dump(string $table): array { return $this->table($table)->orderBy('id')->get()->map(fn ($row) => (array) $row)->all(); }
    private function writes(): int { return (int) $this->db->selectOne('SELECT total_changes() AS n')->n; }
    private function stale(callable $action): void
    {
        try { $action(); $this->fail('Expected stale plan rejection'); }
        catch (ValidationException $e) { $this->assertSame(trans('registration_process.errors.stale'), $e->errors()['process'][0]); }
    }

    public function test_plan_is_read_only_and_tracks_only_open_cases_without_fabricating_evidence(): void
    {
        foreach (['submitted', 'review', 'trial', 'pool'] as $key) $this->registration($key);
        $this->registration('rejected');
        $this->registration('submitted', ['active' => 0]);
        $this->insert('access_profiles', ['permissions' => '{"registrations.view":true}']);
        $original = $this->dump('registrations');
        $protected = [];
        foreach (['access_profiles', 'tenant_accounts', 'registration_process_policies', 'registration_statuses', 'registration_process_options'] as $table) $protected[$table] = $this->dump($table);
        $writes = $this->writes();
        $plan = $this->plan();
        $this->assertSame($writes, $this->writes());
        $this->assertSame($plan, $this->plan());
        $this->assertSame(4, $plan['counts']['enroll']);
        $this->assertSame(1, $plan['counts']['skip_closed']);
        $this->assertSame(1, $plan['counts']['skip_inactive']);
        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $plan['input_fingerprint']);
        $this->assertStringNotContainsString('Original parent', json_encode($plan));
        $this->assertSame(4, $this->apply($plan)['changed']);
        $this->assertSame(['submitted', 'sport_review', 'trial', 'pool'], $this->table('registration_processes')->orderBy('registration_id')->pluck('stage')->all());
        foreach ($this->dump('registration_processes') as $process) {
            $this->assertSame('not_started', $process['license_state']);
            $this->assertSame('pending', $process['applicant_consent']);
            $this->assertSame(1, $process['revision']);
            foreach (['member_id', 'season_id', 'accepted_at', 'recommended_at', 'consent_source', 'license_reference', 'agreed_entry_on'] as $field) $this->assertNull($process[$field]);
        }
        $this->assertSame($original, $this->dump('registrations'));
        foreach ($protected as $table => $rows) $this->assertSame($rows, $this->dump($table));
        foreach (['registration_trials', 'registration_trial_feedback', 'admission_contribution_terms', 'admission_contribution_policies',
            'members', 'team_players', 'invoices', 'registration_events', 'notifications'] as $table) $this->assertSame([], $this->dump($table));
        $events = $this->dump('registration_process_events');
        $this->assertCount(4, $events);
        $proof = json_decode(Crypt::decryptString($events[0]['details_encrypted']), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame('admission_legacy_migration', $proof['provenance']['service']);
        $this->assertSame($plan['input_fingerprint'], $proof['provenance']['input_fingerprint']);
        $this->assertSame($plan['plan_fingerprint'], $proof['provenance']['plan_fingerprint']);
        $this->assertSame(17, $proof['state']['team_season_id']);
        $this->assertSame(22, $proof['state']['technical_lead_member_id']);
        $this->assertSame('start', $events[0]['operation']);
        $this->assertSame(1, $events[0]['actor_id']);
        $this->assertCount(4, $this->dump('object_changes'));
    }

    public function test_exact_replay_and_fresh_repeat_perform_zero_writes(): void
    {
        $this->registration('trial');
        $plan = $this->plan();
        $this->apply($plan);
        $before = $this->writes();
        $this->assertSame(0, $this->apply(json_decode(json_encode($plan), true))['changed']);
        $repeat = $this->plan();
        $this->assertSame(1, $repeat['counts']['already_managed']);
        $this->assertSame(0, $this->apply($repeat)['changed']);
        $this->assertSame($before, $this->writes());
        $this->assertCount(1, $this->dump('registration_process_events'));
    }

    public function test_stale_original_field_without_revision_change_is_rejected_without_writes(): void
    {
        $this->registration();
        $plan = $this->plan();
        $this->table('registrations')->update(['last_name' => 'Changed without revision bump']);
        $before = $this->writes();
        $this->stale(fn () => $this->apply($plan));
        $this->assertSame($before, $this->writes());
        $this->assertSame([], $this->dump('registration_processes'));
    }

    public function test_new_application_or_lookup_or_policy_change_stales_plan(): void
    {
        $this->registration();
        $plan = $this->plan();
        $this->registration();
        $this->stale(fn () => $this->apply($plan));
        $plan = $this->plan();
        $this->table('registration_statuses')->where('tenant_id', 1)->where('workflow_key', 'submitted')->update(['name' => 'Changed lookup']);
        $this->stale(fn () => $this->apply($plan));
        $plan = $this->plan();
        $this->table('registration_process_policies')->where('tenant_id', 1)->update(['license_required' => 0]);
        $this->stale(fn () => $this->apply($plan));
        $this->assertSame([], $this->dump('registration_processes'));
    }

    public function test_edited_counts_rows_or_fingerprint_cannot_be_applied(): void
    {
        $this->registration();
        foreach (['counts', 'rows', 'fingerprint'] as $field) {
            $plan = $this->plan();
            if ($field === 'counts') $plan['counts']['enroll'] = 0;
            elseif ($field === 'rows') $plan['rows'][0]['action'] = 'skip_accepted';
            else $plan['input_fingerprint'] = str_repeat('0', 64);
            $this->stale(fn () => $this->apply($plan));
        }
        $this->assertSame([], $this->dump('registration_processes'));
    }

    public function test_missing_foreign_inactive_or_unknown_status_requires_manual_review(): void
    {
        $foreign = $this->table('registration_statuses')->where('tenant_id', 2)->where('workflow_key', 'accepted')->value('id');
        $this->registration('submitted', ['status_id' => null]);
        $this->registration('submitted', ['status_id' => 999]);
        $this->registration('submitted', ['status_id' => $foreign]);
        $unknown = $this->insert('registration_statuses', ['workflow_key' => 'unmapped', 'name' => 'Custom old status']);
        $this->registration('submitted', ['status_id' => $unknown]);
        $this->registration('trial');
        $this->table('registration_statuses')->where('tenant_id', 1)->where('workflow_key', 'trial')->update(['active' => 0]);
        $plan = $this->plan();
        $this->assertSame(5, $plan['counts']['manual_review']);
        $this->assertSame(['missing_status'], $plan['rows'][2]['flags']);
        $this->assertSame(0, $this->apply($plan)['changed']);
        $this->assertSame([], $this->dump('registration_process_events'));
    }

    public function test_missing_process_lookup_is_not_seeded_or_borrowed_from_another_tenant(): void
    {
        $this->registration();
        $this->table('registration_process_options')->where('tenant_id', 1)->where('category', 'consent')->where('code', 'pending')->delete();
        $before = $this->dump('registration_process_options');
        $plan = $this->plan();
        $this->assertSame(1, $plan['counts']['manual_review']);
        $this->assertSame(['missing_process_lookup'], $plan['rows'][0]['flags']);
        $this->assertSame(0, $this->apply($plan)['changed']);
        $this->assertSame($before, $this->dump('registration_process_options'));
    }

    public function test_ambiguous_workflow_status_is_not_guessed(): void
    {
        $this->registration('review');
        $this->insert('registration_statuses', ['workflow_key' => 'review', 'name' => 'Duplicate legacy status']);
        $plan = $this->plan();
        $this->assertSame(['ambiguous_workflow_key'], $plan['rows'][0]['flags']);
        $this->assertSame(1, $plan['counts']['manual_review']);
        $this->assertSame(0, $this->apply($plan)['changed']);
    }

    public function test_historical_acceptance_and_existing_invoices_are_preserved(): void
    {
        $this->registration('submitted', ['accepted_at' => '2020-01-01 12:00:00', 'member_id' => 45]);
        $this->registration('accepted', ['member_id' => 46]);
        $this->registration('submitted', ['accepted_at' => '2021-01-01 12:00:00', 'status_id' => null]);
        $this->registration('submitted', ['member_id' => 47]);
        $this->insert('members', ['id' => 45, 'first_name' => 'Historical member']);
        $this->insert('invoices', ['member_id' => 45, 'season_id' => 1, 'amount' => '380.00']);
        $this->insert('invoice_lines', ['invoice_id' => 1, 'contribution' => 1, 'amount' => '380.00']);
        $this->insert('team_players', ['member_id' => 45, 'team_season_id' => 17]);
        $original = [];
        foreach (['registrations', 'members', 'invoices', 'invoice_lines', 'team_players'] as $table) $original[$table] = $this->dump($table);
        app(AdmissionContributionService::class)->assertInvoice($this->tenant, Invoice::findOrFail(1));
        $plan = $this->plan();
        $this->assertSame(3, $plan['counts']['skip_accepted']);
        $this->assertSame(1, $plan['counts']['manual_review']);
        $this->assertSame(4, $plan['counts']['flagged']);
        $this->assertSame(0, $this->apply($plan)['changed']);
        foreach ($original as $table => $rows) $this->assertSame($rows, $this->dump($table));
        // No process means legacy invoices cannot acquire a new licence/contribution admission gate.
        $this->assertSame([], $this->dump('registration_processes'));
        $this->assertSame([], $this->dump('admission_contribution_terms'));
        $before = $this->writes();
        app(AdmissionContributionService::class)->assertInvoice($this->tenant, Invoice::findOrFail(1));
        $this->assertSame($before, $this->writes());
    }

    public function test_existing_workflows_are_never_reset_or_reaudited(): void
    {
        $id = $this->registration('trial');
        $accepted = $this->registration('accepted', ['accepted_at' => '2020-01-01 12:00:00']);
        $this->insert('registration_processes', ['registration_id' => $id, 'stage' => 'recommended', 'applicant_consent' => 'confirmed', 'revision' => 12]);
        $this->insert('registration_processes', ['registration_id' => $accepted, 'stage' => 'accepted', 'license_state' => 'confirmed']);
        $original = $this->dump('registration_processes');
        $plan = $this->plan();
        $this->assertSame(1, $plan['counts']['already_managed']);
        $this->assertSame(1, $plan['counts']['skip_accepted']);
        $this->assertSame(0, $this->apply($plan)['changed']);
        $this->assertSame($original, $this->dump('registration_processes'));
        $this->assertSame([], $this->dump('registration_process_events'));
    }

    public function test_tenant_isolation_includes_statuses_processes_fingerprints_and_apply(): void
    {
        $id = $this->registration('review');
        $foreignId = $this->registration('trial', [], 2);
        $this->insert('registration_processes', ['tenant_id' => 2, 'registration_id' => $id, 'stage' => 'accepted']);
        $plan = $this->plan();
        $foreign = $this->dump('registration_processes');
        $this->table('registrations')->where('tenant_id', 2)->update(['last_name' => 'Foreign edit']);
        $this->assertSame($plan, $this->plan());
        $this->assertSame(1, $this->apply($plan)['changed']);
        $this->assertSame($foreign, $this->table('registration_processes')->where('tenant_id', 2)->get()->map(fn ($row) => (array) $row)->all());
        $this->assertFalse($this->table('registration_processes')->where('tenant_id', 2)->where('registration_id', $foreignId)->exists());
        $other = Tenant::findOrFail(2);
        $before = $this->writes();
        $this->stale(fn () => $this->service->apply($this->actor, $other, $plan));
        $this->assertSame($before, $this->writes());
    }

    public function test_replay_after_process_change_or_new_event_is_stale_and_writes_nothing(): void
    {
        $this->registration('trial');
        $plan = $this->plan();
        $this->apply($plan);
        $this->table('registration_processes')->update(['revision' => 2]);
        $before = $this->writes();
        $this->stale(fn () => $this->apply($plan));
        $this->assertSame($before, $this->writes());
        $this->table('registration_processes')->update(['revision' => 1]);
        $this->insert('registration_process_events', ['process_id' => 1, 'actor_id' => 1, 'operation' => 'trial', 'process_revision' => 1, 'details_encrypted' => Crypt::encryptString('{}')]);
        $before = $this->writes();
        $this->stale(fn () => $this->apply($plan));
        $this->assertSame($before, $this->writes());
    }

    public function test_replay_requires_intact_encrypted_provenance_and_unchanged_source(): void
    {
        $this->registration();
        $plan = $this->plan();
        $this->apply($plan);
        $original = $this->table('registrations')->value('applicant_encrypted');
        $this->table('registrations')->update(['applicant_encrypted' => Crypt::encryptString('{"edited":true}')]);
        $before = $this->writes();
        $this->stale(fn () => $this->apply($plan));
        $this->assertSame($before, $this->writes());
        $this->table('registrations')->update(['applicant_encrypted' => $original]);
        $this->table('registration_process_events')->update(['details_encrypted' => 'corrupted ciphertext']);
        $before = $this->writes();
        $this->stale(fn () => $this->apply($plan));
        $this->assertSame($before, $this->writes());
    }

    public function test_another_actor_cannot_reuse_the_dry_plan(): void
    {
        $this->registration();
        $plan = $this->plan();
        $this->insert('accounts', ['id' => 2, 'username' => 'another-office@example.invalid']);
        $this->insert('tenant_accounts', ['account_id' => 2, 'role' => 'admin']);
        $before = $this->writes();
        $this->stale(fn () => $this->service->apply(Account::findOrFail(2), $this->tenant, $plan));
        $this->assertSame($before, $this->writes());
    }

    public function test_non_office_inactive_api_only_and_impersonated_actors_are_denied(): void
    {
        $this->registration();
        $plan = $this->plan();
        foreach (['profile', 'trainer', 'inactive', 'api', 'impersonated'] as $case) {
            $this->table('accounts')->where('id', 1)->update(['active' => $case === 'inactive' ? 0 : 1, 'api_only' => $case === 'api' ? 1 : 0]);
            $this->table('tenant_accounts')->where('tenant_id', 1)->update(['role' => in_array($case, ['profile', 'trainer'], true) ? $case : 'office']);
            if ($case === 'impersonated') request()->attributes->set('clubunio_impersonation', (object) ['tenant_id' => 1, 'target_id' => 1]);
            $before = $this->writes();
            try { $this->apply($plan); $this->fail('Unexpected authorization for '.$case); }
            catch (HttpException $e) { $this->assertSame(403, $e->getStatusCode()); }
            $this->assertSame($before, $this->writes());
        }
    }

    public function test_empty_or_malformed_plan_is_rejected_before_any_writes(): void
    {
        $this->registration();
        foreach ([[], ['rows' => 'not-a-plan']] as $plan) {
            $before = $this->writes();
            try { $this->apply($plan); $this->fail('Malformed plan applied'); }
            catch (ValidationException $e) { $this->assertSame(trans('registration_process.errors.invalid_fields'), $e->errors()['process'][0]); }
            $this->assertSame($before, $this->writes());
        }
    }

    public function test_each_tenant_can_apply_its_own_plan_independently(): void
    {
        $this->registration('review');
        $foreignId = $this->registration('trial', [], 2);
        $other = Tenant::findOrFail(2);
        $plan = $this->plan();
        $foreignPlan = $this->service->plan($this->actor, $other);
        $this->assertSame(1, $this->apply($plan)['changed']);
        $this->assertSame(1, $this->service->apply($this->actor, $other, $foreignPlan)['changed']);
        $this->assertSame('trial', $this->table('registration_processes')->where('tenant_id', 2)->where('registration_id', $foreignId)->value('stage'));
        $before = $this->writes();
        $this->assertSame(0, $this->apply($plan)['changed']);
        $this->assertSame(0, $this->service->apply($this->actor, $other, $foreignPlan)['changed']);
        $this->assertSame($before, $this->writes());
    }

    public function test_disabled_policy_cannot_be_enabled_by_apply_even_with_cached_track_state(): void
    {
        $this->registration();
        request()->attributes->set(RegistrationProcessService::class.'.enabled.1', true);
        $this->table('registration_process_policies')->where('tenant_id', 1)->update(['enabled' => 0]);
        $plan = $this->plan();
        $this->assertFalse($plan['policy_enabled']);
        $before = $this->writes();
        try { $this->apply($plan); $this->fail('Disabled policy applied'); }
        catch (ValidationException $e) { $this->assertSame(trans('registration_process.not_configured'), $e->errors()['process'][0]); }
        $this->assertSame($before, $this->writes());
    }

    public function test_revoked_role_or_foreign_tenant_membership_cannot_apply_a_reviewed_plan(): void
    {
        $this->registration();
        $plan = $this->plan();
        $this->table('tenant_accounts')->where('tenant_id', 1)->delete();
        $before = $this->writes();
        try { $this->apply($plan); $this->fail('Foreign membership authorized migration'); }
        catch (HttpException $e) { $this->assertSame(403, $e->getStatusCode()); }
        $this->assertSame($before, $this->writes());
        $this->assertSame([], $this->dump('registration_processes'));
    }

    public function test_audit_failure_rolls_back_all_process_and_event_inserts(): void
    {
        $this->registration();
        $this->registration('trial');
        $plan = $this->plan();
        $this->db->unprepared("CREATE TRIGGER clubora.reject_legacy_audit BEFORE INSERT ON object_changes BEGIN SELECT RAISE(ABORT, 'synthetic audit failure'); END");
        try { $this->apply($plan); $this->fail('Audit failure was ignored'); }
        catch (\Illuminate\Database\QueryException $e) { $this->assertStringContainsString('synthetic audit failure', $e->getMessage()); }
        $this->assertSame([], $this->dump('registration_processes'));
        $this->assertSame([], $this->dump('registration_process_events'));
        $this->assertSame([], $this->dump('object_changes'));
    }
}
