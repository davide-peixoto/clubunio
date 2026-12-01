<?php
namespace Tests\Feature;

use App\ClubUnio\Mobile\MobilePlanningCapabilities;
use App\ClubUnio\Models\{Account, Tenant};
use App\ClubUnio\Services\TeamPlanningService;
use Tests\TestCase;

class MobilePlanningRestoreCapabilityTest extends TestCase
{
    public function test_restore_requires_cancelled_status_and_both_existing_permissions(): void
    {
        $actor = (new Account)->forceFill(['id' => 1]);
        $tenant = (new Tenant)->forceFill(['id' => 2]);
        foreach ([[true, true], [true, false], [false, true], [false, false]] as [$update, $restore]) {
            $planning = \Mockery::mock(TeamPlanningService::class);
            $planning->shouldReceive('teams')->andReturnUsing(function ($a, $t, $manage, $function) use ($update, $restore) {
                $allowed = $function === 'update' ? $update : ($function === 'restore' ? $restore : false);
                return new class($allowed) {
                    public function __construct(private bool $allowed) {}
                    public function pluck($key) { return collect($this->allowed ? [10] : []); }
                };
            });
            $this->app->instance(TeamPlanningService::class, $planning);
            $capabilities = new MobilePlanningCapabilities;
            $event = (object) ['team_season_id' => 10, 'status' => 'ABGESAGT'];
            self::assertSame($update && $restore, $capabilities->event($actor, $tenant, $event, false)['CanRestore']);
            $event->status = 'AKTIV';
            self::assertFalse($capabilities->event($actor, $tenant, $event, false)['CanRestore']);
        }
    }
}
