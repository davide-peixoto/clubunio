<?php

namespace Tests\Concerns;

use App\ClubUnio\Services\{ClubhouseHours, ClubhouseRequestNotifications, ClubhouseRequestService, ClubhouseReservationService, ModulePermissionService};
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

trait ClubhouseRequestsFixture
{
    use ClubhouseFixture;

    protected int $resourceId;

    protected function requestsFixture(): void
    {
        $this->clubhouseFixture();
        $db = DB::connection('clubunio');
        foreach (['requests_write', 'requests_approve'] as $column) {
            if (! \Illuminate\Support\Facades\Schema::connection('clubunio')->hasColumn('clubora.clubhouse_grants', $column)) {
                $db->statement("ALTER TABLE clubora.clubhouse_grants ADD COLUMN {$column} INTEGER NOT NULL DEFAULT 0");
            }
        }
        foreach ([
            'CREATE TABLE clubora.clubhouse_reservation_resources(id INTEGER PRIMARY KEY AUTOINCREMENT,tenant_id INTEGER,name_de TEXT,name_en TEXT,capacity INTEGER,exclusive INTEGER,active INTEGER,requestable INTEGER,revision INTEGER)',
            'CREATE TABLE clubora.clubhouse_reservation_blocks(id INTEGER PRIMARY KEY AUTOINCREMENT,tenant_id INTEGER,resource_id INTEGER,starts_at TEXT,ends_at TEXT,reason TEXT,active INTEGER,revision INTEGER)',
            'CREATE TABLE clubora.clubhouse_request_statuses(tenant_id INTEGER,code TEXT,label_key TEXT,color TEXT,sort_order INTEGER,PRIMARY KEY(tenant_id,code))',
            'CREATE TABLE clubora.clubhouse_requests(id INTEGER PRIMARY KEY AUTOINCREMENT,tenant_id INTEGER,resource_id INTEGER,owner_account_id INTEGER,assigned_account_id INTEGER,source TEXT,request_key TEXT,payload_hash TEXT,kind TEXT,status TEXT,starts_at TEXT,ends_at TEXT,people INTEGER,subject TEXT,message TEXT,contact_name TEXT,contact_email TEXT,contact_phone TEXT,special_opening_requested INTEGER DEFAULT 0,special_opening_approved INTEGER DEFAULT 0,special_opening_reason TEXT,revision INTEGER,created_at TEXT,updated_at TEXT,UNIQUE(tenant_id,request_key))',
            'CREATE TABLE clubora.clubhouse_request_events(id INTEGER PRIMARY KEY AUTOINCREMENT,tenant_id INTEGER,request_id INTEGER,actor_id INTEGER,operation TEXT,revision INTEGER,reply TEXT,data TEXT,created_at TEXT)',
        ] as $sql) {
            $db->statement($sql);
        }
        $this->mock(ClubhouseRequestNotifications::class)->shouldReceive('recordInTransaction')->andReturnNull();
        \Illuminate\Support\Facades\Event::fake([\App\ClubUnio\Events\ClubhouseRequestChanged::class]);
        app(ClubhouseHours::class)->save($this->admin, $this->club, null, $this->opening(['weekdays' => [1, 2, 3, 4, 5, 6, 7]]));
        $resource = app(ClubhouseReservationService::class)->saveResource($this->admin, $this->club, null,
            ['revision' => 0, 'name_de' => 'Synthetic room', 'name_en' => null, 'capacity' => 10, 'exclusive' => false, 'active' => true, 'requestable' => true]);
        $this->resourceId = $resource['id'];
    }

    protected function requestInput(array $replace = []): array
    {
        return array_replace(['request_key' => (string) Str::uuid(), 'kind' => 'reservation', 'resource_id' => $this->resourceId,
            'starts_at' => '2026-11-26T18:00:00+01:00', 'ends_at' => '2026-11-26T20:00:00+01:00',
            'people' => 6, 'subject' => 'Synthetic request', 'message' => 'Synthetic message', 'contact_name' => 'Test Contact',
            'contact_email' => 'test@example.invalid', 'contact_phone' => null, 'special_opening_requested' => false], $replace);
    }

    protected function createRequestRecord(array $replace = []): array
    {
        return app(ClubhouseRequestService::class)->create($this->reader, $this->club, $this->requestInput($replace));
    }
}
