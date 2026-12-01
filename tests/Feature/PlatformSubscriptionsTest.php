<?php

namespace Tests\Feature;

use App\ClubUnio\Models\Account;
use App\ClubUnio\Services\PlatformSubscriptions;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class PlatformSubscriptionsTest extends TestCase
{
    private PlatformSubscriptions $service;
    private Account $actor;

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.connections.clubunio'=>['driver'=>'sqlite','database'=>':memory:','prefix'=>'','foreign_key_constraints'=>true]]);
        DB::purge('clubunio');
        $db=DB::connection('clubunio');
        $db->statement("ATTACH DATABASE ':memory:' AS clubora");
        foreach ([
            'accounts (id integer primary key,active boolean,api_only boolean,display_name text)',
            'platform_admins (account_id integer primary key,active boolean)',
            'tenants (id integer primary key,name text)',
            'platform_subscriptions (tenant_id integer primary key,revision integer,status text,starts_on text,renews_on text,cancellation_on text,terms text,updated_at text)',
            'platform_subscription_versions (id integer primary key autoincrement,tenant_id integer,revision integer,actor_id integer,snapshot text,reason text,created_at text)',
            'platform_billing_previews (id integer primary key autoincrement,tenant_id integer,subscription_revision integer,period_start text,period_end text,currency text,total_minor integer,snapshot text,payment_status text default \'unpaid\',actor_id integer,created_at text)',
            'platform_changes (id integer primary key autoincrement,actor_id integer,tenant_id integer,action text,details text)',
        ] as $definition) $db->statement('CREATE TABLE clubora.'.$definition);
        $db->table('clubora.accounts')->insert(['id'=>1,'active'=>true,'api_only'=>false]);
        $db->table('clubora.platform_admins')->insert(['account_id'=>1,'active'=>true]);
        $db->table('clubora.tenants')->insert([['id'=>10,'name'=>'One'],['id'=>20,'name'=>'Two']]);
        $this->actor=Account::findOrFail(1);
        $this->service=app(PlatformSubscriptions::class);
        config(['clubunio-platform-oidc.enabled'=>false,'clubunio-support.enabled'=>false]);
        \Illuminate\Support\Facades\Route::middleware('web')->group(base_path('routes/clubunio-platform-subscriptions.php'));
    }

    protected function tearDown(): void
    {
        DB::purge('clubunio');
        parent::tearDown();
    }

    private function contract(array $overrides=[]): array
    {
        return $overrides+['revision'=>0,'reason'=>'Synthetic contract test','status'=>'active','starts_on'=>'2026-01-01','renews_on'=>'2027-01-01',
            'package'=>'club','interval'=>'month','currency'=>'CHF','base_minor'=>10001,'discount_bps'=>1000,
            'modules'=>['members'],'addons'=>[['label'=>'Extra','minor'=>1000]],'oneoffs'=>[['label'=>'Setup','minor'=>5000]]];
    }

    public function test_integer_rounding_and_oneoffs_are_separate(): void
    {
        $terms=$this->contract();
        $this->assertSame(['recurring_minor'=>11001,'discount_minor'=>1100,'oneoff_minor'=>5000,'total_minor'=>14901],$this->service->calculate($terms,true));
        $this->assertSame(9901,$this->service->calculate($terms,false)['total_minor']);
    }

    public function test_contract_version_and_preview_are_audited_and_retry_is_idempotent(): void
    {
        $this->service->save($this->actor,10,$this->contract());
        $data=['revision'=>1,'period_start'=>'2026-02-01','include_oneoffs'=>true,'reason'=>'Synthetic invoice preview'];
        $id=$this->service->preview($this->actor,10,$data);
        $this->assertSame($id,$this->service->preview($this->actor,10,$data));
        $db=DB::connection('clubunio');
        $this->assertSame(1,$db->table('clubora.platform_billing_previews')->count());
        $this->assertSame(14901,(int)$db->table('clubora.platform_billing_previews')->value('total_minor'));
        $this->assertSame('2026-02-28',$db->table('clubora.platform_billing_previews')->value('period_end'));
        $this->assertSame(1,$db->table('clubora.platform_subscription_versions')->count());
        $this->assertSame(2,$db->table('clubora.platform_changes')->count());
        $this->assertSame(0,$db->table('clubora.platform_subscriptions')->where('tenant_id',20)->count());
    }

    public function test_stale_contract_is_rejected(): void
    {
        $this->service->save($this->actor,10,$this->contract());
        $this->expectException(HttpException::class);
        $this->expectExceptionCode(0);
        $this->service->save($this->actor,10,$this->contract());
    }

    public function test_revocation_blocks_writes(): void
    {
        DB::connection('clubunio')->table('clubora.platform_admins')->update(['active'=>false]);
        try { $this->service->save($this->actor,10,$this->contract()); $this->fail('Revoked actor accepted'); }
        catch (HttpException $e) { $this->assertSame(403,$e->getStatusCode()); }
        $this->assertSame(0,DB::connection('clubunio')->table('clubora.platform_subscriptions')->count());
    }

    public function test_preview_payment_cannot_cross_tenants(): void
    {
        $this->service->save($this->actor,10,$this->contract());
        $id=$this->service->preview($this->actor,10,['revision'=>1,'period_start'=>'2026-02-01','reason'=>'Synthetic preview test']);
        try { $this->service->payment($this->actor,20,$id,['status'=>'paid','expected_status'=>'unpaid','reason'=>'Synthetic payment evidence']); $this->fail('Cross tenant write accepted'); }
        catch (HttpException $e) { $this->assertSame(404,$e->getStatusCode()); }
        $this->service->payment($this->actor,10,$id,['status'=>'paid','expected_status'=>'unpaid','reason'=>'Synthetic payment evidence']);
        $this->assertSame('paid',DB::connection('clubunio')->table('clubora.platform_billing_previews')->value('payment_status'));
    }

    public function test_overlaps_and_repeated_oneoffs_are_rejected(): void
    {
        $this->service->save($this->actor,10,$this->contract());
        $this->service->preview($this->actor,10,['revision'=>1,'period_start'=>'2026-02-01','include_oneoffs'=>true,'reason'=>'Synthetic preview test']);
        foreach (['2026-02-15','2026-03-01'] as $date) {
            try { $this->service->preview($this->actor,10,['revision'=>1,'period_start'=>$date,'include_oneoffs'=>true,'reason'=>'Synthetic preview test']); $this->fail('Duplicate charge accepted'); }
            catch (HttpException $e) { $this->assertSame(409,$e->getStatusCode()); }
        }
    }

    public function test_currencies_and_yearly_monthly_values_are_separated(): void
    {
        $this->service->save($this->actor,10,$this->contract(['interval'=>'year']));
        $this->service->save($this->actor,20,$this->contract(['currency'=>'EUR']));
        $metrics=$this->service->metrics();
        $this->assertSame(825,$metrics['CHF']['mrr_minor']);
        $this->assertSame(9901,$metrics['EUR']['mrr_minor']);
    }

    public function test_cancellation_requires_date_and_blocks_period_after_end(): void
    {
        try { $this->service->save($this->actor,10,$this->contract(['status'=>'cancelled'])); $this->fail('Missing cancellation accepted'); }
        catch (\Illuminate\Validation\ValidationException $e) { $this->assertArrayHasKey('cancellation_on',$e->errors()); }
        $this->service->save($this->actor,10,$this->contract(['status'=>'cancelled','cancellation_on'=>'2026-02-28']));
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        $this->service->preview($this->actor,10,['revision'=>1,'period_start'=>'2026-03-01','reason'=>'Synthetic preview test']);
    }

    public function test_changed_revision_or_void_period_cannot_silently_reuse_old_preview(): void
    {
        $this->service->save($this->actor,10,$this->contract());
        $input=['revision'=>1,'period_start'=>'2026-02-01','reason'=>'Synthetic preview test'];
        $id=$this->service->preview($this->actor,10,$input);
        $this->service->payment($this->actor,10,$id,['status'=>'void','expected_status'=>'unpaid','reason'=>'Synthetic void evidence']);
        try { $this->service->preview($this->actor,10,$input); $this->fail('Voided preview reused'); }
        catch (HttpException $e) { $this->assertSame(409,$e->getStatusCode()); }
        $this->service->save($this->actor,10,$this->contract(['revision'=>1,'base_minor'=>20000]));
        try { $this->service->preview($this->actor,10,[...$input,'revision'=>2]); $this->fail('Old price preview reused'); }
        catch (HttpException $e) { $this->assertSame(409,$e->getStatusCode()); }
    }

    public function test_platform_routes_reject_guests_and_revoked_actors(): void
    {
        $this->get('/platform/subscriptions')->assertRedirect();
        DB::connection('clubunio')->table('clubora.platform_admins')->update(['active'=>false]);
        $this->actingAs($this->actor,'clubunio')->get('/platform/subscriptions')->assertForbidden();
        $this->post('/platform/tenants/10/subscription',$this->contract())->assertForbidden();
    }

    public function test_platform_form_renders_and_submits_prices_without_external_actions(): void
    {
        $this->actingAs($this->actor,'clubunio')->get('/platform/tenants/10/subscription')->assertOk()
            ->assertSee('base_minor')->assertSee('modules_text');
        $this->post('/platform/tenants/10/subscription',$this->contract()+['modules_text'=>'members, teams'])->assertRedirect();
        $this->get('/platform/tenants/10/subscription')->assertOk()->assertSee('10001')->assertSee('99.01',false);
    }

    public function test_contract_disclosure_prioritizes_review_and_reopens_invalid_edit(): void
    {
        $this->actingAs($this->actor,'clubunio');
        $url='/platform/tenants/10/subscription';
        $new=$this->get($url)->assertOk()->getContent();
        $this->assertTrue($this->disclosureIsOpen($new,'contract-edit'));
        $this->service->save($this->actor,10,$this->contract());
        $saved=$this->get($url)->assertOk()->getContent();
        $this->assertFalse($this->disclosureIsOpen($saved,'contract-edit'));
        $this->from($url)->post($url,$this->contract(['revision'=>1,'base_minor'=>-1]))->assertSessionHasErrors('base_minor');
        $invalid=$this->get($url)->assertOk()->getContent();
        $this->assertTrue($this->disclosureIsOpen($invalid,'contract-edit'));
        $this->assertStringContainsString('name="revision" value="1"',$invalid);
        $this->assertStringContainsString('name="base_minor"',$invalid);
    }

    private function disclosureIsOpen(string $html,string $id): bool
    {
        $document=new \DOMDocument;
        @$document->loadHTML($html);
        return (new \DOMXPath($document))->query('//details[@id="'.$id.'"][@open]')->length===1;
    }
}
