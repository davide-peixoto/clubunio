<?php

namespace Tests\Feature;

use App\ClubUnio\Models\Account;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class PlatformOwnerRenderingTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.connections.clubunio'=>['driver'=>'sqlite','database'=>':memory:','prefix'=>''],
            'clubunio-platform-oidc.enabled'=>false,'clubunio-support.enabled'=>false]);
        DB::purge('clubunio');
        DB::connection('clubunio')->unprepared(<<<'SQL'
ATTACH DATABASE ':memory:' AS clubora;
CREATE TABLE clubora.accounts(id integer PRIMARY KEY,active boolean,api_only boolean,display_name text);
CREATE TABLE clubora.platform_admins(account_id integer PRIMARY KEY,active boolean);
CREATE TABLE clubora.tenants(id integer PRIMARY KEY,name text);
CREATE TABLE clubora.platform_operation_records(id integer PRIMARY KEY,tenant_id integer,actor_id integer,environment text,kind text,status text,title text,evidence text,observed_at text,valid_until text,amount_minor integer,currency text,period_month text);
INSERT INTO clubora.accounts VALUES(1,1,0,'Owner');
INSERT INTO clubora.platform_admins VALUES(1,1);
INSERT INTO clubora.tenants VALUES(1,'Synthetic club');
SQL);
        $this->actingAs(Account::findOrFail(1),'clubunio');
    }
    protected function tearDown(): void { DB::purge('clubunio'); parent::tearDown(); }

    public function test_dashboard_renders_real_react_props_and_fallback_in_both_languages(): void
    {
        foreach (['de','en'] as $locale) {
            $this->withSession(['clubunio.locale'=>$locale])->get('/platform/owner?days=30')->assertOk()
                ->assertHeader('Content-Language',$locale)->assertSee(trans('platform_owner.title',[],$locale))
                ->assertSee(trans('platform_owner.unknown',[],$locale))->assertSee('data-owner-dashboard',false)
                ->assertSee('data-owner-fallback',false)->assertDontSee('platform_owner.unknown');
        }
    }

    public function test_operations_renders_localized_evidence_and_escapes_free_text(): void
    {
        DB::connection('clubunio')->table('clubora.platform_operation_records')->insert([
            'id'=>1,'tenant_id'=>1,'actor_id'=>1,'environment'=>'dev','kind'=>'restore','status'=>'ok',
            'title'=>'Synthetic <script>alert(1)</script>','evidence'=>'Verified <img src=x onerror=alert(1)>',
            'observed_at'=>now()->subDays(2),'valid_until'=>now()->subDay(),
        ]);
        foreach (['de','en'] as $locale) {
            $this->withSession(['clubunio.locale'=>$locale])->get('/platform/operations?environment=dev')->assertOk()
                ->assertHeader('Content-Language',$locale)->assertSee(trans('platform_owner.operations',[],$locale))
                ->assertSee(trans('platform_owner.statuses.stale',[],$locale))
                ->assertSee('Synthetic &lt;script&gt;',false)->assertDontSee('<script>alert(1)</script>',false)
                ->assertDontSee('<img src=x onerror=alert(1)>',false);
        }
    }

    public function test_operation_capture_is_collapsed_until_needed_and_reopens_on_validation_error(): void
    {
        $html=$this->get('/platform/operations')->assertOk()->getContent();
        $document=new \DOMDocument;
        @$document->loadHTML($html);
        $this->assertSame(0,(new \DOMXPath($document))->query('//details[@id="operations-new-record"][@open]')->length);
        $this->assertLessThan(strpos($html,'id="operations-new-record"'),strpos($html,trans('platform_operations_ui.evidence_overview')));
        $this->from('/platform/operations')->post('/platform/operations',[])->assertSessionHasErrors('title');
        $invalid=$this->get('/platform/operations')->assertOk()->getContent();
        @$document->loadHTML($invalid);
        $this->assertSame(1,(new \DOMXPath($document))->query('//details[@id="operations-new-record"][@open]')->length);
        $this->assertStringContainsString('name="amount_minor"',$invalid);
        $this->assertStringContainsString('name="observed_at"',$invalid);
    }
}
