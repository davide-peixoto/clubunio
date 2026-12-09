<?php

namespace Tests\Feature;

use App\ClubUnio\Models\{Account, ExpenseType, Tenant};
use App\ClubUnio\Services\{CatalogService, ModulePermissionService};
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ExpenseMatchCatalogTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.connections.clubunio' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']]);
        DB::purge('clubunio');
        $db = DB::connection('clubunio');
        $db->statement("ATTACH DATABASE ':memory:' AS clubora");
        $db->unprepared('CREATE TABLE clubora.expense_types(id integer PRIMARY KEY AUTOINCREMENT, tenant_id integer, name text, code text, sort_order integer, active boolean, receipt_required boolean, amount_source text, match_category text, created_at text, updated_at text);
            CREATE TABLE clubora.object_changes(tenant_id integer, actor_id integer, object_type text, object_id integer, before_value text, after_value text);');
        app()->instance(ModulePermissionService::class, new class {
            public function allowsModel(...$arguments): bool { return true; }
        });
    }

    protected function tearDown(): void
    {
        DB::purge('clubunio');
        parent::tearDown();
    }

    private function save(?int $id, array $fields): ExpenseType
    {
        return app(CatalogService::class)->save((new Account)->forceFill(['id' => 5]), (new Tenant)->forceFill(['id' => 2]), ExpenseType::class, $id,
            $fields + ['name' => 'Synthetic expense', 'active' => true, 'sort_order' => 1, 'receipt_required' => true, 'amount_source' => 'manual'] + ($id ? [] : ['code' => 'synthetic']));
    }

    public function test_category_is_persisted_changed_preserved_when_omitted_and_explicitly_cleared(): void
    {
        $type = $this->save(null, ['match_category' => 'referee']);
        $this->assertSame('referee', $type->fresh()->match_category);
        $this->assertSame('laundry', $this->save($type->id, ['match_category' => 'laundry'])->fresh()->match_category);
        $this->assertSame('laundry', $this->save($type->id, [])->fresh()->match_category);
        $this->assertNull($this->save($type->id, ['match_category' => null])->fresh()->match_category);
        $audit = json_decode(DB::connection('clubunio')->table('clubora.object_changes')->first()->after_value, true);
        $this->assertSame('referee', $audit['match_category']);
    }

    public function test_invalid_category_does_not_change_catalogue_or_audit(): void
    {
        $type = $this->save(null, ['match_category' => 'referee']);
        try {
            $this->save($type->id, ['match_category' => 'arbitrary']);
            $this->fail('Expected invalid match category to be rejected');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('match_category', $e->errors());
        }
        $this->assertSame('referee', $type->fresh()->match_category);
        $this->assertSame(1, DB::connection('clubunio')->table('clubora.object_changes')->count());
    }
}
