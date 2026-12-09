<?php

namespace Tests\Feature;

use App\ClubUnio\Services\SfvPlanningService;
use Illuminate\Support\Facades\{Cache, DB};
use Tests\TestCase;

class SfvScheduleUpdateCommandTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['cache.default' => 'array', 'database.connections.clubunio' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']]);
        DB::purge('clubunio');
        DB::connection('clubunio')->unprepared("ATTACH DATABASE ':memory:' AS clubora;
            CREATE TABLE clubora.accounts(id integer PRIMARY KEY,active boolean,api_only boolean);
            CREATE TABLE clubora.tenants(id integer PRIMARY KEY,name text);
            INSERT INTO clubora.accounts VALUES(2,1,0); INSERT INTO clubora.tenants VALUES(12,'Synthetic Club');");
    }

    public function test_explicit_actor_and_bounded_window_are_delegated_to_existing_service(): void
    {
        $this->freezeTime();
        $this->mock(SfvPlanningService::class)->shouldReceive('refreshNow')->once()->withArgs(function ($actor, $tenant, $range) {
            return (int) $actor->id === 2 && (int) $tenant->id === 12
                && $range['from'] === now('Europe/Zurich')->subDays(14)->toDateString()
                && $range['to'] === now('Europe/Zurich')->addDays(120)->toDateString();
        })->andReturn(7);
        $status = \Illuminate\Support\Facades\Artisan::call('clubunio:sfv-schedule-update', ['tenant' => 12, 'actor' => 2]);
        $this->assertSame(0, $status, \Illuminate\Support\Facades\Artisan::output());
    }

    public function test_revoked_actor_and_overlapping_run_never_contact_provider(): void
    {
        $this->mock(SfvPlanningService::class)->shouldNotReceive('refreshNow');
        DB::connection('clubunio')->table('clubora.accounts')->where('id', 2)->update(['active' => false]);
        $this->artisan('clubunio:sfv-schedule-update', ['tenant' => 12, 'actor' => 2])->assertFailed();
        $lock = Cache::lock('clubunio:sfv-schedule:12', 300); $lock->get();
        try { $this->artisan('clubunio:sfv-schedule-update', ['tenant' => 12, 'actor' => 2])->assertSuccessful(); }
        finally { $lock->release(); }
    }

    public function test_background_planning_suppresses_messages_only_inside_requested_run(): void
    {
        $type = \App\ClubUnio\Services\TeamPlanningService::class;
        $previous = app($type); $this->app->instance($type, $previous);
        $this->mock(\App\ClubUnio\Services\AutomaticTeamPlanningService::class)
            ->shouldReceive('runEnabled')->once()->with(100)->andReturnUsing(function () use ($type) {
                $this->assertInstanceOf(\App\ClubUnio\Services\SilentTeamPlanningService::class, app($type));
                return ['failed' => 0, 'processed' => 0];
            });
        $this->artisan('clubunio:automatic-team-planning', ['--all' => true, '--without-notifications' => true])->assertSuccessful();
        $this->assertSame($previous, app($type));
    }
}
