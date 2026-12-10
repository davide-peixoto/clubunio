<?php

namespace Tests\Feature;

use App\ClubUnio\Models\Tenant;
use App\ClubUnio\Services\PitchPlanningProjection;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class SfvUnknownPitchTimeTest extends TestCase
{
    public function test_date_only_federation_games_do_not_reserve_a_pitch_and_keep_their_source_data(): void
    {
        config(['database.connections.clubunio' => ['driver' => 'sqlite', 'database' => ':memory:']]);
        DB::purge('clubunio'); $db = DB::connection('clubunio');
        $db->statement("ATTACH DATABASE ':memory:' AS clubora");
        foreach ([
            'competitions' => 'id INTEGER PRIMARY KEY, tenant_id INTEGER, active INTEGER, plays_on TEXT, starts_at TEXT, source TEXT, field_id INTEGER, revision INTEGER, host_name TEXT, guest_name TEXT',
            'pitch_competition_settings' => 'tenant_id INTEGER, competition_id INTEGER',
            'pitch_competition_teams' => 'tenant_id INTEGER, competition_id INTEGER, team_season_id INTEGER',
            'pitch_requests' => 'tenant_id INTEGER, date TEXT', 'pitch_blocks' => 'tenant_id INTEGER, date TEXT',
        ] as $name => $columns) $db->statement('CREATE TABLE clubora.'.$name.' ('.$columns.')');
        foreach ([1 => ['SFV', '00:00:00', 12], 2 => ['manual', '00:00:00', 12],
            3 => ['SFV', '18:30:00', 12], 4 => ['SFV', null, 12], 5 => ['manual', '18:30:00', 13]] as $id => [$source, $time, $tenant]) {
            $db->table('clubora.competitions')->insert(['id' => $id, 'tenant_id' => $tenant, 'active' => 1,
                'plays_on' => '2030-03-21', 'starts_at' => $time, 'source' => $source, 'field_id' => 4,
                'revision' => 7, 'host_name' => 'Synthetic home', 'guest_name' => 'Synthetic guest']);
        }
        $before = $db->table('clubora.competitions')->orderBy('id')->get()->toJson();
        $tenant = (new Tenant)->forceFill(['id' => 12, 'slug' => 'sv-sissach']);
        $entries = (new PitchPlanningProjection)->entries($tenant, '2030-03-21', '2030-03-21', 0);
        self::assertSame([2, 3], array_column($entries, 'source_id'));
        self::assertSame('00:00', $entries[0]['starts_at']);
        self::assertSame('18:30', $entries[1]['starts_at']);
        self::assertSame($before, $db->table('clubora.competitions')->orderBy('id')->get()->toJson());
    }
}
