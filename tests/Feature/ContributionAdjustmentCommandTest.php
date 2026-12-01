<?php

namespace Tests\Feature;

use App\ClubUnio\Models\Invoice;
use App\ClubUnio\Services\ContributionBexioAdjustmentService;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ContributionAdjustmentCommandTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'clubunio', 'database.connections.clubunio' => ['driver' => 'sqlite', 'database' => ':memory:']]);
        DB::purge('clubunio');
        $db = DB::connection('clubunio');
        $db->statement("ATTACH DATABASE ':memory:' AS clubora");
        $db->statement('CREATE TABLE clubora.tenants(id integer)');
        $db->statement('CREATE TABLE clubora.accounts(id integer)');
        $db->table('clubora.tenants')->insert(['id' => 1]);
        $db->table('clubora.accounts')->insert(['id' => 7]);
    }

    protected function tearDown(): void
    {
        DB::purge('clubunio');
        parent::tearDown();
    }

    public function test_default_command_reconciles_without_executing_a_pending_write(): void
    {
        $this->mock(ContributionBexioAdjustmentService::class, function ($mock) {
            $mock->shouldReceive('reconcile')->once()->withArgs(fn ($actor, $tenant, $id) => $actor->id === 7 && $tenant->id === 1 && $id === 3)
                ->andReturn((new Invoice)->forceFill(['id' => 10]));
            $mock->shouldNotReceive('execute');
        });
        $this->artisan('clubunio:reconcile-contribution-adjustment', ['tenant' => 1, 'account' => 7, 'operation' => 3])
            ->expectsOutputToContain('"invoice_id":10')->assertExitCode(0);
    }

    public function test_execute_requires_explicit_operator_option(): void
    {
        $this->mock(ContributionBexioAdjustmentService::class, function ($mock) {
            $mock->shouldReceive('execute')->once()->withArgs(fn ($actor, $tenant, $id) => $actor->id === 7 && $tenant->id === 1 && $id === 3)
                ->andReturn((new Invoice)->forceFill(['id' => 10]));
            $mock->shouldNotReceive('reconcile');
        });
        $this->artisan('clubunio:reconcile-contribution-adjustment', ['tenant' => 1, 'account' => 7, 'operation' => 3, '--execute-pending' => true])
            ->assertExitCode(0);
    }

    public function test_invalid_operator_ids_cannot_reach_the_provider_service(): void
    {
        $this->mock(ContributionBexioAdjustmentService::class, function ($mock) {
            $mock->shouldNotReceive('execute');
            $mock->shouldNotReceive('reconcile');
        });
        $this->artisan('clubunio:reconcile-contribution-adjustment', ['tenant' => 0, 'account' => 7, 'operation' => 3])
            ->assertExitCode(2);
    }
}
