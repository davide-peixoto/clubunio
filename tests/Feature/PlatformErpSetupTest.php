<?php

namespace Tests\Feature;

use App\ClubUnio\Models\{Account,Tenant};
use App\ClubUnio\Services\{PlatformErpSetup,ErpNextConfiguration,AccountingProvider};
use Illuminate\Support\Facades\{DB,Blade};
use Illuminate\Validation\ValidationException;
use Illuminate\Support\ViewErrorBag;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class PlatformErpSetupTest extends TestCase
{
    private PlatformErpSetup $wizard;
    private Account $user;
    private Tenant $tenant;
    private const CLUB = ['company_abbr'=>'SVC','language'=>'de','street'=>'Test','house_number'=>'1','postal_code'=>'4450','city'=>'Test'];
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.connections.clubunio'=>['driver'=>'sqlite','database'=>':memory:','prefix'=>'']]);
        DB::purge('clubunio');
        $db = DB::connection('clubunio');
        $db->statement("ATTACH DATABASE ':memory:' AS clubora");
        foreach ([
            'accounts (id integer primary key,active integer,api_only integer)',
            'platform_admins (account_id integer primary key,active integer)',
            'tenants (id integer primary key,name text,license_plan text,accounting_provider text)',
            'platform_changes (actor_id integer,tenant_id integer,action text,details text)',
            'platform_erp_setup (tenant_id integer primary key, request_id text unique, revision integer, provider text,step integer,payload text,site text unique,evidence text,updated_by integer,updated_at text)',
        ] as $sql) $db->statement('CREATE TABLE clubora.'.$sql);
        $db->statement('INSERT INTO clubora.accounts VALUES (1,1,0)');
        $db->statement('INSERT INTO clubora.platform_admins VALUES (1,1)');
        $db->statement("INSERT INTO clubora.tenants VALUES (1,'Club','club','none'),(2,'Existing','club','bexio')");
        $db->statement('ALTER TABLE clubora.tenants ADD COLUMN erp_module_enabled INTEGER DEFAULT 1');
        $this->wizard = app(PlatformErpSetup::class);
        $this->user = Account::findOrFail(1);
        $this->tenant = Tenant::findOrFail(1);
    }

    private function move(array $data,bool $worker=false): void
    {
        $state = $this->wizard->read($this->tenant);
        $this->wizard->advance($this->user,$this->tenant->id,$data+[
            'revision'=>$state['revision'],'provider'=>$state['provider'],'request'=>$state['request'],
            'step'=>PlatformErpSetup::STEPS[$state['step']-1],'tenant'=>$this->tenant->id,
        ],$worker);
    }

    public function test_resume_back_stale_and_isolation(): void
    {
        $this->move(self::CLUB);
        $this->assertSame('resume',PlatformErpSetup::status($this->tenant));
        $this->assertSame('start',PlatformErpSetup::status(Tenant::findOrFail(2)));
        $this->move(['action'=>'back']);
        $this->assertSame('4450',$this->wizard->read($this->tenant)['data']['postal_code']);
        try { $this->move(['revision'=>0]+self::CLUB); $this->fail(); }
        catch (HttpException $e) { $this->assertSame(409,$e->getStatusCode()); }
        DB::connection('clubunio')->table('clubora.platform_admins')->update(['active'=>0]);
        try { $this->move(self::CLUB); $this->fail(); }
        catch (HttpException $e) { $this->assertSame(403,$e->getStatusCode()); }
    }

    public function test_bexio_cannot_be_silently_replaced(): void
    {
        $this->tenant = Tenant::findOrFail(2);
        $this->move(self::CLUB);
        try { $this->move(['mode'=>'new']); $this->fail(); }
        catch (ValidationException $e) { $this->assertArrayHasKey('mode',$e->errors()); }
        $this->move(['mode'=>'annual','cutoff'=>'2026-12-19']);
        $this->move(['fiscal_year_start'=>'2026-01-01','fiscal_year_end'=>'2026-12-31','vat'=>'no']);
        $this->move(['bank'=>'camt','confirm'=>1]);
        $this->assertSame('bexio',AccountingProvider::current($this->tenant));
        try { $this->move(['confirm'=>1]); $this->fail(); }
        catch (HttpException $e) { $this->assertSame(409,$e->getStatusCode()); }
        $this->assertSame(5,$this->wizard->read($this->tenant)['step']);
        $this->expectException(ValidationException::class);
        $this->move(['checks'=>['tls'=>true]],true);
    }

    public function test_rejects_wrong_tenant_and_unbalanced_bexio_review(): void
    {
        $this->tenant = Tenant::findOrFail(2);
        $this->move(self::CLUB);
        $this->move(['mode'=>'annual','cutoff'=>'2026-12-19']);
        $this->move(['fiscal_year_start'=>'2026-01-01','fiscal_year_end'=>'2026-12-31','vat'=>'yes']);
        $this->move(['bank'=>'camt','confirm'=>1]);
        $connection = ['company'=>'Existing','origin'=>'https://test.invalid'];
        $this->mock(ErpNextConfiguration::class)->shouldReceive('verifiedConnection')->andReturn($connection);
        try { $this->move(['tenant'=>1],true); $this->fail(); }
        catch (HttpException $e) { $this->assertSame(409,$e->getStatusCode()); }
        foreach (PlatformErpSetup::GATES as $step=>$checks) {
            $extra = ['chart','contacts','items','lines','payments','credits','preview','qr','bank_file','balances','open_items','migration_approved'];
            $input = $connection+['site'=>'a30b772e-bafc-471a-8039-38c8853d516b','checks'=>array_fill_keys(array_merge($checks,$extra),true)];
            if ($step===9) {
                try { $this->move($input+['difference_cents'=>1],true); $this->fail(); }
                catch (ValidationException $e) { $this->assertSame([trans('erp_setup.difference')],$e->errors()['setup']); }
                $this->assertSame(9,$this->wizard->read($this->tenant)['step']);
            }
            $this->move($input+['difference_cents'=>0],true);
        }
        $this->travel(31)->minutes();
        try { $this->move(['confirm'=>1]); $this->fail(); }
        catch (ValidationException $e) { $this->assertSame([trans('erp_setup.expired')],$e->errors()['setup']); }
        $this->move(['action'=>'back']);
        $this->assertSame(9,$this->wizard->read($this->tenant)['step']);
        $this->assertSame('bexio',AccountingProvider::current($this->tenant));
    }

    public function test_full_flow_with_simulated_worker_and_explicit_switch(): void
    {
        $connection = ['company'=>'Club','origin'=>'https://test.invalid'];
        $this->mock(ErpNextConfiguration::class)->shouldReceive('verifiedConnection')->andReturn($connection);
        $this->mock(AccountingProvider::class)->shouldReceive('choose')->once()->with($this->user,\Mockery::type(Tenant::class),'erpnext','none');
        $this->move(self::CLUB);
        $this->move(['mode'=>'new']);
        $this->move(['fiscal_year_start'=>'2026-01-01','fiscal_year_end'=>'2026-12-31','vat'=>'no']);
        $this->move(['bank'=>'later','confirm'=>1]);
        foreach (PlatformErpSetup::GATES as $step=>$checks) {
            $this->assertSame($step,$this->wizard->read($this->tenant)['step']);
            $this->move($connection+['site'=>'a30b772e-bafc-471a-8039-38c8853d516b','checks'=>array_fill_keys($checks,true)],true);
        }
        $this->assertSame(10,$this->wizard->read($this->tenant)['step']);
        $this->move(['confirm'=>1]);
        $this->assertSame(11,$this->wizard->read($this->tenant)['step']);
    }

    public function test_renders_in_both_languages(): void
    {
        $source = str_replace(["@extends('clubunio.platform.layout')","@section('content')",'@endsection'],'',file_get_contents(resource_path('views/clubunio/platform/erp-setup.blade.php')));
        foreach (['de','en'] as $locale) {
            app()->setLocale($locale);
            $html = Blade::render($source,['tenant'=>$this->tenant,'state'=>$this->wizard->read($this->tenant),
                'steps'=>PlatformErpSetup::STEPS,'errors'=>new ViewErrorBag()]);
            $this->assertStringContainsString(trans('erp_setup.title'),$html);
            $this->assertStringContainsString('name="company_abbr"',$html);
            $this->assertStringNotContainsString('erp_setup.',$html);
        }
    }
}
