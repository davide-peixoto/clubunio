<?php

namespace Tests\Feature;

use App\ClubUnio\Models\{Account, ClubEvent, EventGuest, Member, Tenant};
use App\ClubUnio\Services\{DossierMaintenanceService, EventEligibility, EventEligibilitySettings, EventRegistrationService, MemberAccessService};
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\{DB, Http, Mail};
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class EligibilityAccessFixture extends MemberAccessService
{
    public function represented(Account $actor, Tenant $tenant, bool $ownOnly = false, string $right = 'legacy'): Builder
    {
        return Member::where('tenant_id', $tenant->id)->whereIn('id', DB::connection('clubunio')
            ->table('clubora.account_member_links')->where('tenant_id', $tenant->id)->where('account_id', $actor->id)
            ->where('state', 'approved')->when($ownOnly, fn ($q) => $q->where('kind', 'self'))->select('member_id'));
    }
    public function canEnter(Account $actor, Tenant $tenant): bool { return $actor->active && $this->represented($actor, $tenant)->exists(); }
}

class EventEligibilityTest extends TestCase
{
    private $db;
    private Tenant $tenant;
    private Account $admin;
    private EventEligibility $rules;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests(); Mail::fake();
        config(['database.default' => 'unconfigured-legacy', 'cache.default' => 'array',
            'clubunio-event-eligibility.enabled' => true, 'clubunio-event-eligibility.tenant_ids' => [1],
            'database.connections.clubunio' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']]);
        DB::purge('clubunio');
        $this->db = DB::connection('clubunio');
        $this->db->statement("ATTACH DATABASE ':memory:' AS clubora");
        $this->db->setQueryGrammar(new class($this->db) extends \Illuminate\Database\Query\Grammars\SQLiteGrammar {
            public function wrap($value, $prefixAlias = false)
            {
                if (is_string($value) && str_starts_with($value, 'clubora.') && str_ends_with($value, '.*')) {
                    return parent::wrap(substr($value, strlen('clubora.')), $prefixAlias);
                }
                return parent::wrap($value, $prefixAlias);
            }
        });
        $this->db->unprepared(<<<'SQL'
CREATE TABLE clubora.tenants(id integer primary key,name text,slug text,created_at text,updated_at text);
CREATE TABLE clubora.accounts(id integer primary key,username text,active integer default 1,api_only integer default 0,created_at text,updated_at text);
CREATE TABLE clubora.tenant_accounts(tenant_id integer,account_id integer,role text,portal_enabled integer default 1);
CREATE TABLE clubora.account_member_links(tenant_id integer,account_id integer,member_id integer,kind text,state text);
CREATE TABLE clubora.member_statuses(id integer primary key,tenant_id integer,active integer default 1,ends_membership integer default 0);
CREATE TABLE clubora.members(id integer primary key,tenant_id integer,first_name text,last_name text,status_id integer,birth_date text,exit_date text,archived_at text,created_at text,updated_at text);
CREATE TABLE clubora.club_events(id integer primary key,tenant_id integer,name text,location text,season_id integer,team_id integer,starts_at text,minimum_age integer,eligibility_audience text default 'all',eligibility_configured integer default 1,active integer default 1,revision integer default 1,created_at text,updated_at text);
CREATE TABLE clubora.event_guests(id integer primary key,tenant_id integer,member_id integer,club_event_id integer,active integer default 1,revision integer default 1,created_at text,updated_at text);
CREATE TABLE clubora.seasons(id integer primary key,tenant_id integer,name text,active integer default 1,starts_on text,ends_on text);
CREATE TABLE clubora.teams(id integer primary key,tenant_id integer,name text,active integer default 1);
CREATE TABLE clubora.team_seasons(id integer primary key,tenant_id integer,team_id integer,season_id integer,label text,active integer default 1);
CREATE TABLE clubora.team_players(id integer primary key,tenant_id integer,member_id integer,team_season_id integer,active integer default 1);
CREATE TABLE clubora.team_staff(id integer primary key,tenant_id integer,member_id integer,team_season_id integer,active integer default 1);
CREATE TABLE clubora.event_eligibility_targets(tenant_id integer,event_id integer,team_season_id integer,primary key(tenant_id,event_id,team_season_id));
CREATE TABLE clubora.clubhouse_settings(tenant_id integer primary key,timezone text);
CREATE TABLE clubora.object_changes(id integer primary key,tenant_id integer,actor_id integer,object_type text,object_id integer,before_value text,after_value text);
SQL);
        $this->db->table('clubora.tenants')->insert([['id' => 1, 'slug' => 'synthetic', 'name' => 'Synthetic'], ['id' => 2, 'slug' => 'foreign', 'name' => 'Foreign']]);
        $this->db->table('clubora.accounts')->insert([['id' => 1, 'username' => 'office'], ['id' => 2, 'username' => 'parent']]);
        $this->db->table('clubora.tenant_accounts')->insert(['tenant_id' => 1, 'account_id' => 1, 'role' => 'admin']);
        $this->db->table('clubora.clubhouse_settings')->insert(['tenant_id' => 1, 'timezone' => 'Europe/Zurich']);
        $this->db->table('clubora.member_statuses')->insert(['id' => 1, 'tenant_id' => 1]);
        $this->db->table('clubora.members')->insert([['id' => 10, 'tenant_id' => 1, 'first_name' => 'Adult', 'status_id' => 1, 'birth_date' => '1980-01-01'],
            ['id' => 11, 'tenant_id' => 1, 'first_name' => 'Participant', 'status_id' => 1, 'birth_date' => '2008-12-01']]);
        $this->db->table('clubora.account_member_links')->insert([['tenant_id' => 1, 'account_id' => 2, 'member_id' => 10, 'kind' => 'self', 'state' => 'approved'],
            ['tenant_id' => 1, 'account_id' => 2, 'member_id' => 11, 'kind' => 'parent', 'state' => 'approved']]);
        $this->db->table('clubora.seasons')->insert(['id' => 3, 'tenant_id' => 1, 'name' => 'Synthetic season', 'starts_on' => '2026-07-01', 'ends_on' => '2027-06-30']);
        $this->db->table('clubora.teams')->insert([['id' => 7, 'tenant_id' => 1], ['id' => 8, 'tenant_id' => 1], ['id' => 9, 'tenant_id' => 2]]);
        $this->db->table('clubora.team_seasons')->insert([['id' => 20, 'tenant_id' => 1, 'team_id' => 7, 'season_id' => 3, 'label' => 'One / 26'],
            ['id' => 21, 'tenant_id' => 1, 'team_id' => 8, 'season_id' => 3, 'label' => 'Two / 26'],
            ['id' => 22, 'tenant_id' => 2, 'team_id' => 9, 'season_id' => 3, 'label' => 'Foreign']]);
        $this->db->table('clubora.club_events')->insert(['id' => 30, 'tenant_id' => 1, 'name' => 'Synthetic event', 'season_id' => 3, 'starts_at' => '2026-11-30 23:30:00']);
        $this->tenant = Tenant::findOrFail(1); $this->admin = Account::findOrFail(1); $this->rules = new EventEligibility;
        $this->app->instance(MemberAccessService::class, new EligibilityAccessFixture);
        CarbonImmutable::setTestNow('2026-11-30T12:00:00Z');
    }

    protected function tearDown(): void { CarbonImmutable::setTestNow(); DB::purge('clubunio'); parent::tearDown(); }
    private function event(array $changes = []): ClubEvent
    {
        if ($changes) $this->db->table('clubora.club_events')->where('id', 30)->update($changes);
        return ClubEvent::findOrFail(30);
    }
    private function reason(array $event = [], array $member = []): ?string
    {
        if ($member) $this->db->table('clubora.members')->where('id', 11)->update($member);
        return $this->rules->reason($this->event($event), Member::findOrFail(11));
    }
    private function settings(array $changes = []): ClubEvent
    {
        return app(EventEligibilitySettings::class)->save($this->admin, $this->tenant, 30, array_replace([
            'revision' => 1, 'starts_at' => '2026-11-30T23:30:00Z', 'minimum_age' => 18,
            'eligibility_audience' => 'all', 'team_season_ids' => [],
        ], $changes));
    }
    private function invalid(callable $operation, string $field): void
    {
        try { $operation(); $this->fail('Ineligible operation accepted'); }
        catch (ValidationException $error) {
            $this->assertArrayHasKey($field, $error->errors());
            $this->assertStringNotContainsString('2008-', json_encode($error->errors()));
        }
    }

    public function test_open_undated_legacy_event_does_not_require_a_birth_date(): void
    {
        $this->assertNull($this->reason(['starts_at' => null], ['birth_date' => null]));
    }
    public function test_feature_is_default_off_and_requires_explicit_club_opt_in(): void
    {
        $default = require config_path('clubunio-event-eligibility.php');
        $this->assertFalse($default['enabled']);
        $this->assertSame([], $default['tenant_ids']);
        config(['clubunio-event-eligibility.tenant_ids' => [2]]);
        $this->assertFalse($this->rules->enabledFor(1));
        $this->assertNull($this->reason(['minimum_age' => 18], ['birth_date' => null]));
        $this->assertSame('', $this->rules->hint($this->event()));
        try { $this->settings(); $this->fail('Settings enabled for an unapproved club'); }
        catch (HttpException $error) { $this->assertSame(503, $error->getStatusCode()); }
        // Disabled hooks must work even before the additive schema is installed.
        $this->db->statement('DROP TABLE clubora.event_eligibility_targets');
        $this->rules->assertRegistration(1, 999, 999);
    }
    public function test_eighteenth_birthday_uses_the_club_day_not_utc_or_login_parent(): void
    {
        $this->assertNull($this->reason(['minimum_age' => 18])); // Dec 1 in Zurich, Nov 30 UTC.
        $this->assertSame('minimum_age', $this->reason(['starts_at' => '2026-11-30 22:30:00']));
        $this->assertSame('minimum_age', $this->reason(['starts_at' => '2026-11-30 23:30:00'], ['birth_date' => '2008-12-02']));
        $this->invalid(fn () => app(EventRegistrationService::class)->register(Account::findOrFail(2), $this->tenant, 30,
            ['member_id' => 11, 'event_revision' => 1, 'revision' => 0]), 'eligibility');
        $this->assertSame(0, $this->db->table('clubora.event_guests')->count());
    }
    public function test_missing_invalid_and_future_birth_dates_fail_closed_only_for_age_rule(): void
    {
        foreach ([null, '', '2008-02-30', 'unknown', '2099-01-01', '0000-01-01'] as $date) {
            $this->assertSame('birth_date_required', $this->reason(['minimum_age' => 18], ['birth_date' => $date]), (string) $date);
        }
        $this->assertSame('date_required', $this->reason(['starts_at' => null]));
        $this->assertNull($this->reason(['minimum_age' => null]));
    }
    public function test_event_day_not_registration_day_and_leap_day_policy(): void
    {
        $this->assertNull($this->reason(['minimum_age' => 18, 'starts_at' => '2027-02-28 12:00:00'], ['birth_date' => '2009-02-28']));
        $this->assertSame('past', $this->reason(['starts_at' => '2026-02-28 12:00:00'], ['birth_date' => '2008-02-29']));
        CarbonImmutable::setTestNow('2026-02-01T12:00:00Z');
        $this->assertNull($this->reason(['starts_at' => '2026-02-28 12:00:00'], ['birth_date' => '2008-02-29']));
    }
    public function test_inactive_past_archived_and_departed_members_are_rejected(): void
    {
        $this->assertSame('past', $this->reason(['starts_at' => '2026-11-29 12:00:00']));
        $this->assertSame('unavailable', $this->reason(['active' => 0]));
        $this->assertSame('unavailable', $this->reason(['active' => 1, 'starts_at' => null], ['archived_at' => '2026-11-01']));
        $this->assertSame('unavailable', $this->reason([], ['archived_at' => null, 'exit_date' => '2026-11-30']));
        $this->db->table('clubora.member_statuses')->where('id', 1)->update(['ends_membership' => 1]);
        $this->assertSame('unavailable', $this->reason([], ['exit_date' => null]));
    }
    public function test_multi_target_union_supports_players_and_staff_but_invites_never_override(): void
    {
        $this->settings(['eligibility_audience' => 'teams', 'team_season_ids' => [20, 21]]);
        $this->assertSame('audience', $this->reason());
        $this->db->table('clubora.event_guests')->insert(['tenant_id' => 1, 'club_event_id' => 30, 'member_id' => 11]);
        $this->assertSame('audience', $this->reason());
        foreach (['team_players', 'team_staff'] as $table) {
            $this->db->table('clubora.'.$table)->insert(['id' => 1, 'tenant_id' => 1, 'member_id' => 11, 'team_season_id' => 21]);
            $this->assertNull($this->reason());
            $this->db->table('clubora.'.$table)->delete();
        }
    }
    public function test_inactive_expired_wrong_season_and_foreign_assignments_are_rejected(): void
    {
        $this->settings(['eligibility_audience' => 'teams', 'team_season_ids' => [20]]);
        $this->db->table('clubora.team_players')->insert(['id' => 1, 'tenant_id' => 1, 'member_id' => 11, 'team_season_id' => 20]);
        $this->assertNull($this->reason());
        foreach (['team_players', 'team_seasons', 'teams', 'seasons'] as $table) {
            $this->db->table('clubora.'.$table)->where('tenant_id', 1)->update(['active' => 0]);
            $this->assertSame('audience', $this->reason(), $table);
            $this->db->table('clubora.'.$table)->where('tenant_id', 1)->update(['active' => 1]);
        }
        $this->db->table('clubora.seasons')->where('id', 3)->update(['ends_on' => '2026-11-30']);
        $this->assertSame('audience', $this->reason());
        $this->db->table('clubora.seasons')->where('id', 3)->update(['ends_on' => '2027-06-30']);
        $this->assertSame('audience', $this->reason(['season_id' => 99]));
        $this->event(['season_id' => 3]);
        $this->db->table('clubora.team_players')->update(['tenant_id' => 2]);
        $this->assertSame('audience', $this->reason());
        $this->db->table('clubora.team_players')->update(['tenant_id' => 1]);
        $this->db->table('clubora.team_seasons')->where('id', 20)->update(['team_id' => 9]);
        $this->assertSame('audience', $this->reason());
        $this->assertSame('unavailable', $this->reason([], ['tenant_id' => 2]));
    }
    public function test_legacy_team_id_is_preserved_as_context_without_new_implicit_restrictions(): void
    {
        $this->assertNull($this->reason(['team_id' => 7, 'eligibility_configured' => false, 'starts_at' => null]));
        $this->assertNull($this->reason(['minimum_age' => 18], ['birth_date' => null]));
        $this->assertNull($this->reason(['season_id' => 999]));
        $this->event(['season_id' => 3]);
        $this->settings(['minimum_age' => null, 'eligibility_audience' => 'teams', 'team_season_ids' => [21]]);
        $this->assertSame(7, $this->event()->team_id);
        $this->assertSame('audience', $this->reason());
        $this->db->table('clubora.team_players')->insert(['tenant_id' => 1, 'member_id' => 11, 'team_season_id' => 21]);
        $this->assertNull($this->reason());
    }
    public function test_settings_revision_audit_and_invalid_targets_are_atomic(): void
    {
        foreach ([[22], [999], [], [20, 20]] as $ids) {
            $this->invalid(fn () => $this->settings(['eligibility_audience' => 'teams', 'team_season_ids' => $ids]), $ids === [20, 20] ? 'team_season_ids.0' : 'team_season_ids');
        }
        $this->invalid(fn () => $this->settings(['starts_at' => null]), 'starts_at');
        $this->assertSame(0, $this->db->table('clubora.object_changes')->count());
        $event = $this->settings(['eligibility_audience' => 'teams', 'team_season_ids' => [20, 21]]);
        $this->assertSame(2, $event->revision);
        $this->assertSame(2, $this->rules->targets($event)->count());
        $audit = $this->db->table('clubora.object_changes')->sole();
        $this->assertSame([20, 21], json_decode($audit->after_value, true)['team_season_ids']);
        $this->assertStringNotContainsString('birth_date', $audit->after_value);
        try { $this->settings(); $this->fail('Stale revision accepted'); }
        catch (HttpException $error) { $this->assertSame(409, $error->getStatusCode()); }
        $this->assertSame(2, $this->rules->targets($event)->count());
    }
    public function test_settings_reject_unauthorized_and_foreign_event_edits(): void
    {
        try { app(EventEligibilitySettings::class)->save(Account::findOrFail(2), $this->tenant, 30, []); $this->fail('Missing update right accepted'); }
        catch (HttpException $error) { $this->assertSame(403, $error->getStatusCode()); }
        $this->event(['tenant_id' => 2]);
        try { $this->settings(); $this->fail('Foreign event accepted'); }
        catch (\Illuminate\Database\Eloquent\ModelNotFoundException) { $this->assertSame(0, $this->db->table('clubora.object_changes')->count()); }
    }
    public function test_filament_eligibility_action_saves_multiple_targets_in_both_locales(): void
    {
        \Filament\Facades\Filament::setCurrentPanel(\Filament\Facades\Filament::getPanel('clubunio'));
        $this->actingAs($this->admin, 'clubunio');
        \Filament\Facades\Filament::setTenant($this->tenant);
        foreach (['de', 'en'] as $locale) {
            app()->setLocale($locale);
            $event = $this->event();
            \Livewire\Livewire::test(\App\ClubUnio\Resources\ClubEventResource\Pages\ManageEvents::class)
                ->callTableAction('eventEligibility', $event, data: ['revision' => $event->revision,
                    'starts_at' => '2026-12-01T00:30', 'minimum_age' => 18,
                    'eligibility_audience' => 'teams', 'team_season_ids' => [20, 21]])
                ->assertHasNoTableActionErrors();
            $this->assertSame(2, $this->rules->targets($event)->count());
            $this->assertSame('2026-11-30T23:30:00+00:00', $event->fresh()->starts_at->toIso8601String());
        }
    }
    public function test_personal_registration_checks_participant_rights_revision_and_audits_once(): void
    {
        $this->settings();
        $input = ['member_id' => 11, 'event_revision' => 2, 'revision' => 0];
        $service = app(EventRegistrationService::class); $actor = Account::findOrFail(2);
        try { $service->register($actor, $this->tenant, 30, array_replace($input, ['event_revision' => 1])); $this->fail('Stale event revision accepted'); }
        catch (HttpException $error) { $this->assertSame(409, $error->getStatusCode()); }
        $this->event(['active' => 0, 'eligibility_configured' => false]);
        try { $service->register($actor, $this->tenant, 30, $input); $this->fail('Inactive legacy event accepted'); }
        catch (\Illuminate\Database\Eloquent\ModelNotFoundException) { $this->assertSame(0, $this->db->table('clubora.event_guests')->count()); }
        $this->event(['active' => 1, 'eligibility_configured' => true]);
        $guest = $service->register($actor, $this->tenant, 30, $input);
        $this->assertSame(11, $guest->member_id);
        $this->assertSame($guest->id, $service->register($actor, $this->tenant, 30, $input)->id);
        $this->assertSame(1, $this->db->table('clubora.object_changes')->where('object_type', 'event_guests')->count());
        $this->db->table('clubora.account_member_links')->where('member_id', 11)->update(['state' => 'revoked']);
        try { $service->register($actor, $this->tenant, 30, $input); $this->fail('Revoked representation accepted'); }
        catch (\Illuminate\Database\Eloquent\ModelNotFoundException) { $this->assertSame(1, $this->db->table('clubora.event_guests')->count()); }
    }
    public function test_existing_dossier_and_generic_api_guest_adapter_cannot_bypass_model_guard(): void
    {
        $this->event(['minimum_age' => 18]);
        $this->db->table('clubora.members')->where('id', 11)->update(['birth_date' => '2010-01-01']);
        $this->invalid(fn () => app(DossierMaintenanceService::class)->save($this->admin, $this->tenant, EventGuest::class, 11, null,
            ['club_event_id' => 30, 'active' => true, 'revision' => 0]), 'eligibility');
        $context = new \App\ClubUnio\Api\ApiContext($this->admin, $this->tenant, new \App\ClubUnio\Models\ApiIntegration, new \App\ClubUnio\Models\ApiAccessToken);
        $adapter = new \App\ClubUnio\Api\Modules\AuxiliaryApiModules;
        $method = new \ReflectionMethod($adapter, 'guest');
        $this->invalid(fn () => $method->invoke($adapter, $context, null,
            ['member_id' => 11, 'club_event_id' => 30, 'active' => true, 'revision' => 0]), 'eligibility');
        $this->assertSame(0, $this->db->table('clubora.event_guests')->count());
        $this->assertSame(0, $this->db->table('clubora.object_changes')->count());
    }
    public function test_reactivation_is_checked_and_deactivation_remains_possible(): void
    {
        $guest = new EventGuest;
        $guest->forceFill(['tenant_id' => 1, 'member_id' => 11, 'club_event_id' => 30, 'active' => true])->save();
        $this->event(['minimum_age' => 18]);
        $this->db->table('clubora.members')->where('id', 11)->update(['birth_date' => null]);
        $this->invalid(fn () => $guest->save(), 'eligibility');
        $guest->active = false; $guest->save();
        $guest->active = true;
        $this->invalid(fn () => $guest->save(), 'eligibility');
        $this->assertFalse($guest->fresh()->active);
    }
    public function test_localized_hints_and_denials_do_not_disclose_birthdays(): void
    {
        foreach (['de', 'en'] as $locale) {
            app()->setLocale($locale);
            $event = $this->event(['minimum_age' => 18]);
            $this->assertStringContainsString('18', $this->rules->hint($event));
            $this->invalid(fn () => $this->rules->assertEligible($event, Member::findOrFail(11)->setRawAttributes(
                array_replace(Member::findOrFail(11)->getAttributes(), ['birth_date' => null]), true)), 'eligibility');
        }
    }
    public function test_migration_uses_composite_tenant_foreign_keys_and_preserves_legacy_team_rules(): void
    {
        $migration = require base_path('database/clubunio/2026_11_30_020040_event_eligibility.php');
        $sql = $migration->sql();
        $this->assertStringContainsString('FOREIGN KEY(tenant_id,event_id)', $sql);
        $this->assertStringContainsString('FOREIGN KEY(tenant_id,team_season_id)', $sql);
        $this->assertStringContainsString("DEFAULT 'all'", $sql);
        $this->assertStringContainsString('eligibility_configured boolean NOT NULL DEFAULT false', $sql);
        $this->assertStringNotContainsString('UPDATE clubora.club_events', $sql);
        $this->assertStringNotContainsString('INSERT INTO', $sql);
        $this->assertStringNotContainsString('birth_date', $sql);
    }
}
