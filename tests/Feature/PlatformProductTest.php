<?php

namespace Tests\Feature;

use App\ClubUnio\Models\Account;
use App\ClubUnio\Services\ProductLicenses;
use App\ClubUnio\Services\ProductPlan;
use App\ClubUnio\Services\ProductBoard;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class PlatformProductTest extends TestCase
{
    private string $folder;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        config([
            'database.connections.clubunio'=>['driver'=>'sqlite','database'=>':memory:','prefix'=>''],
            'clubunio-platform-oidc.enabled'=>false, 'clubunio-platform-oidc.legacy_allowed'=>true,
            'clubunio-support.enabled'=>false,
        ]);
        DB::purge('clubunio');
        DB::connection('clubunio')->unprepared(<<<'SQL'
ATTACH DATABASE ':memory:' AS clubora;
CREATE TABLE clubora.accounts(id integer PRIMARY KEY,active boolean,api_only boolean,display_name text);
CREATE TABLE clubora.platform_admins(account_id integer PRIMARY KEY,active boolean);
CREATE TABLE clubora.tenants(id integer PRIMARY KEY,name text,license_plan text,erp_module_enabled integer);
CREATE TABLE clubora.platform_subscriptions(tenant_id integer PRIMARY KEY,status text,terms text,starts_on text,renews_on text,cancellation_on text);
CREATE TABLE clubora.member_statuses(id integer PRIMARY KEY,ends_membership integer);
CREATE TABLE clubora.members(id integer PRIMARY KEY,tenant_id integer,status_id integer,archived_at text,exit_date text);
INSERT INTO clubora.accounts VALUES(1,1,0,'Owner'),(2,1,0,'Admin'),(3,1,0,'Member');
INSERT INTO clubora.platform_admins VALUES(1,1),(2,1);
INSERT INTO clubora.tenants VALUES(1,'Demo Club','start',1),(2,'Other Club',null,0);
INSERT INTO clubora.members VALUES(1,1,1,null,null),(2,1,1,null,null),(3,1,1,'2020-01-01',null);
INSERT INTO clubora.platform_subscriptions VALUES(1,'active','{"package":"start","modules":["members","other_code"],"member_limit":1}','2020-01-01','2030-01-01',null),
(2,'cancelled','{"package":"verein","modules":["members"]}','2020-01-01','2021-01-01','2020-12-31');
SQL);
        $this->folder = storage_path('framework/testing/product-'.bin2hex(random_bytes(8)));
        File::ensureDirectoryExists($this->folder);
        $this->app->instance(ProductPlan::class, new ProductPlan($this->folder));
        file_put_contents($this->folder.'/Abgleich.txt', now()->toISOString());
        file_put_contents($this->folder.'/Pendenzen.md', <<<'MD'
Arbeitsstand vom 01.01.2027
## Entscheid für die nächste Runde
**Hinweis.** Beschreibung
## Wiedervorlagen
| Zeitpunkt | Typ | Arbeit |
| --- | --- | --- |
| Morgen | Vorschlag | XX-02 nachprüfen |
## Roadmap
| Etappe | Module | Ziel | Abschluss |
| --- | --- | --- | --- |
| Erste | 1 | Ziel | Nachweis |
| Zweite | 2 | Ziel | Nachweis |
| Dritte | 3 | Ziel | Nachweis |
| Vierte | 4 | Ziel | Nachweis |
## Pendenzenregister
### Betrieb
| ID | Prio | Stand | Module | Rolle | Titel | Fakt | Schritt | Chat |
| --- | --- | --- | --- | --- | --- | --- | --- | --- |
| XX-01 | P2 | Erledigt | 2 | Rolle | Completed task | Evidence | Done | [Chat öffnen][C01] |
| XX-02 | P0 | Prüfen | 1,2 | Team | Open task | <script>unsafe</script> | Check | [Chat öffnen][C01] |
| XX-03 | P1 | Wartet | – | Team | Waiting task | No response | Follow up | [Chat öffnen][C01] |
## Gesprächsbelege
[C01]: codex://threads/00000000-0000-4000-8000-000000000001 "Example"
MD);
    }

    protected function tearDown(): void
    {
        if (isset($this->folder)) File::deleteDirectory($this->folder);
        DB::purge('clubunio');
        parent::tearDown();
    }

    public function test_all_active_platform_admins_but_no_club_only_accounts_have_access(): void
    {
        $this->get('/platform/product')->assertRedirect(route('clubunio.platform.login'));
        $this->actingAs(Account::findOrFail(3),'clubunio')->get('/platform/product')->assertForbidden();
        $this->actingAs(Account::findOrFail(2),'clubunio')->get('/platform/product')->assertOk();
        DB::connection('clubunio')->table('clubora.platform_admins')->where('account_id',2)->update(['active'=>false]);
        $this->get('/platform/product')->assertForbidden();
    }

    public function test_filters_links_and_escaping_in_both_languages(): void
    {
        $this->actingAs(Account::findOrFail(1),'clubunio');
        foreach (['de','en'] as $language) {
            $page=$this->withSession(['clubunio.locale'=>$language])->get('/platform/product')
                ->assertOk()->assertHeader('Content-Language',$language)
                ->assertSee(trans('platform_product.title',[],$language))->assertSeeInOrder(['Open task','Waiting task'])
                ->assertDontSee('Completed task')->assertSee('&lt;script&gt;unsafe',false)
                ->assertSee('codex://threads/00000000-0000-4000-8000-000000000001',false);
            $this->assertTrue($page->headers->hasCacheControlDirective('no-store'));
            $this->assertSame(1, preg_match('~<script[^>]+id="cu-platform-boot"[^>]*>(.*?)</script>~s', $page->getContent(), $boot));
            $tree = json_decode($boot[1], true, 512, JSON_THROW_ON_ERROR)['tree'];
            $this->assertStringContainsString('"href":"codex://threads/00000000-0000-4000-8000-000000000001"',
                json_encode($tree, JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR));
            $this->get('/platform/product?module=2&priority=P0')->assertOk()->assertSee('Open task')->assertDontSee('Waiting task');
            $this->get('/platform/product?state=done&q=XX-01')->assertOk()->assertSee('Completed task')->assertDontSee('Open task');
            $this->get('/platform/product?tab=roadmap')->assertOk()->assertSee('Morgen')->assertSee('Nachweis');
            $this->get('/platform/product?tab=modules&module=2')->assertOk()->assertSee('Mitgliederdossier')
                ->assertSee(trans('platform_product.contract_count',[],$language).' 1');
            $this->get('/platform/product?tab=licenses&plan=start')->assertOk()->assertSee('Demo Club')
                ->assertDontSee('Other Club')->assertSee('other_code')->assertSee(trans('platform_metrics.over_limit',[],$language))
                ->assertSee('2  / 100');
            $snapshot = app(ProductLicenses::class)->snapshot(app(ProductPlan::class)->read()['modules']);
            $this->assertSame([2=>1], $snapshot['licensed']);
            $this->assertSame(2, $snapshot['clubs'][0]['members']);
            $this->assertFalse($snapshot['clubs'][1]['current']);
        }
        $this->getJson('/platform/product?tab=../../invalid')->assertUnprocessable();
        $this->post('/platform/product')->assertStatus(405);
    }

    public function test_board_requires_owner_host_and_active_admin_and_checks_the_session_actor(): void
    {
        $url='https://app.clubunio.com/platform/product/board';
        config(['app.url'=>'https://app.clubunio.com']);
        $this->assertFalse(app(ProductBoard::class)->enabled());
        $this->actingAs(Account::findOrFail(2),'clubunio')->get($url)->assertNotFound();
        $board = new class extends ProductBoard {
            public array $received=[];
            public bool $fail=false;
            public function enabled(): bool {return true;}
            public function request(array $message): array
            {
                $this->received=$message;
                if ($this->fail) throw new \RuntimeException('offline');
                if ($message['op']==='list') {
                    $tasks=app(ProductPlan::class)->read()['tasks'];
                    foreach ($tasks as &$t) $t['status']='working';
                    return ['project'=>'PROJ-0001','tasks'=>$tasks];
                }
                if (($message['rev']??null)==='old') throw new \RuntimeException('stale');
                return ['id'=>'XX-01'];
            }
        };
        $this->app->instance(ProductBoard::class,$board);
        $this->get('http://app.clubunio.com/platform/product/board')->assertNotFound();
        $this->actingAs(Account::findOrFail(3),'clubunio')->get($url)->assertForbidden();
        $this->postJson($url,['op'=>'history','id'=>'XX-01'])->assertForbidden();
        $this->assertSame([],$board->received);
        $this->actingAs(Account::findOrFail(2),'clubunio');
        foreach (['de','en'] as $lang) {
            $page=$this->withSession(['clubunio.locale'=>$lang])->get($url)->assertOk()
                ->assertSee('id="initial"',false)->assertSee('clubunio-board.js')->assertDontSee('<script>unsafe',false)
                ->assertSee(trans('platform_board.title',[],$lang));
            $this->assertTrue($page->headers->hasCacheControlDirective('no-store'));
        }
        $this->get('https://app.clubunio.com/platform/product?state=working')->assertOk()->assertSee('Completed task');
        $this->postJson($url,['op'=>'sync'])->assertUnprocessable();
        $this->postJson($url,['op'=>'edit','id'=>'XX-01','rev'=>'old'])->assertStatus(409);
        $this->postJson($url,['op'=>'edit','id'=>'XX-01','actor'=>'Portal #1','values'=>['owner'=>'Role','due'=>null]])
            ->assertOk()->assertJson(['id'=>'XX-01']);
        $this->assertSame('Portal #2',$board->received['actor']);
        $this->assertSame(['owner'=>'Role','due'=>''],(array)$board->received['values']);
        $board->fail=true;
        $this->get($url)->assertStatus(503)->assertDontSee('Open task');
        $this->get('https://app.clubunio.com/platform/product')->assertOk()->assertSee('Open task');
    }

    public function test_missing_or_unsafe_plan_never_renders_a_partial_list(): void
    {
        $this->actingAs(Account::findOrFail(1),'clubunio');
        $file=$this->folder.'/Pendenzen.md';
        file_put_contents($file,str_replace('codex://threads/', 'javascript:', file_get_contents($file)));
        $this->get('/platform/product')->assertStatus(503)->assertDontSee('Open task');
        unlink($file);
        $this->get('/platform/product')->assertStatus(503)->assertDontSee('Open task');
    }
}
