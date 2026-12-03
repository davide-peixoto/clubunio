<?php

namespace Tests\Feature;

use App\ClubUnio\Services\{ClubhouseMenus,ClubhouseMenuContent,ClubhouseSignage};
use Illuminate\Support\Facades\{DB,Date};
use Illuminate\Validation\ValidationException;
use Tests\Concerns\ClubhouseFixture;
use Tests\TestCase;

class ClubhouseSignageTest extends TestCase
{
    use ClubhouseFixture;

    protected function setUp(): void
    {
        parent::setUp(); $this->clubhouseFixture();
        $db=DB::connection('clubunio');
        $db->statement('ALTER TABLE clubora.clubhouse_menus ADD COLUMN structured_content TEXT');
        $db->statement('CREATE TABLE clubora.tenant_settings(id INTEGER PRIMARY KEY AUTOINCREMENT,tenant_id INTEGER,area TEXT,key TEXT,label TEXT,enabled INTEGER,is_secret INTEGER,value_type TEXT,encrypted_value TEXT,created_at TEXT,updated_at TEXT)');
        $db->statement('CREATE TABLE clubora.setting_changes(id INTEGER PRIMARY KEY AUTOINCREMENT,tenant_id INTEGER,actor_id INTEGER,setting_id INTEGER)');
    }

    protected function tearDown(): void
    {
        Date::setTestNow(); app()->setLocale('de'); parent::tearDown();
    }

    private function card(): int
    {
        return app(ClubhouseMenus::class)->save($this->admin,$this->club,null,$this->menu([
            'channels'=>['signage'], 'structured_content'=>['version'=>1,'sections'=>[
                ['title'=>'Speisen','title_en'=>'Food','category'=>'food','items'=>[
                    ['name'=>'Bratwurst','name_en'=>'Grilled sausage','description'=>'Mit Brot','description_en'=>'With bread','price_chf'=>'7.00','allergens'=>['Weizen'],'allergens_en'=>['Wheat'],'dietary'=>[]],
                    ['name'=>'Pommes','description'=>null,'price_chf'=>'6.00','allergens'=>[],'dietary'=>[],'sold_out'=>true],
                ]],
            ]],
        ]));
    }

    private function settings(array $replace=[]): array
    {
        return array_replace(['enabled'=>true,'featured'=>null,'image'=>null,'sponsors'=>[],
            'version'=>app(ClubhouseSignage::class)->version($this->club)],$replace);
    }

    public function test_drafts_are_private_and_snapshots_survive_unpublished_edits(): void
    {
        $menus=app(ClubhouseMenus::class);$s=app(ClubhouseSignage::class);$id=$this->card();
        $this->assertSame([],$s->display($this->club,'2026-11-24')['sections']);
        $this->assertCount(1,$s->display($this->club,'2026-11-24',$this->admin,true)['sections'][0]['items']);
        $menus->transition($this->admin,$this->club,$id,1,'publish');
        $this->assertCount(1,$s->display($this->club,'2026-11-24')['sections']);
        $menus->save($this->admin,$this->club,$id,$this->menu(['channels'=>[],'revision'=>2,'body_de'=>'PRIVATE EDIT']));
        $this->assertSame('Bratwurst',$s->display($this->club,'2026-11-24')['sections'][0]['items'][0]['name']);
        $this->assertSame([],$menus->published($this->club,'web'));
        $this->assertSame([],$s->display($this->club,'2026-12-01')['sections']);
    }

    public function test_english_is_explicit_and_legacy_german_fallback_preserves_source(): void
    {
        $id=$this->card();$menus=app(ClubhouseMenus::class);
        $menus->transition($this->admin,$this->club,$id,1,'publish');app()->setLocale('en');
        $section=app(ClubhouseSignage::class)->display($this->club,'2026-11-24')['sections'][0];
        $this->assertSame('Food',$section['title']);$this->assertSame('Grilled sausage',$section['items'][0]['name']);
        $this->assertSame(['Wheat'],$section['items'][0]['allergens']);
        $source=$menus->decode($menus->query($this->club)->where('id',$id)->value('structured_content'));
        $this->assertSame('Bratwurst',$source['sections'][0]['items'][0]['name']);
        $this->assertSame('Pommes',app(ClubhouseMenuContent::class)->localized($source,'en')['sections'][0]['items'][1]['name']);
    }

    public function test_settings_are_scoped_versioned_and_sponsors_date_filtered(): void
    {
        $id=$this->card();$s=app(ClubhouseSignage::class);
        $input=$this->settings(['featured'=>$id.':0:0','image'=>'/images/food.png','sponsors'=>[
            ['name'=>'Current','logo'=>'https://example.invalid/logo.svg','starts_on'=>'2026-11-01','ends_on'=>'2026-11-30'],
            ['name'=>'Future','logo'=>'/images/logo.png','starts_on'=>'2026-12-01','ends_on'=>null],
        ]]);
        $s->save($this->admin,$this->club,$input);
        $result=$s->display($this->club,'2026-11-24',$this->admin,true);
        $this->assertSame('Bratwurst',$result['featured']['name']);$this->assertSame('/images/food.png',$result['image']);
        $this->assertSame(['Current'],array_column($result['sponsors'],'name'));
        $this->assertTrue($s->settings($this->otherClub)['enabled']);
        $this->assertSame([],$s->settings($this->otherClub)['sponsors']);
        $this->assertSame(1,DB::connection('clubunio')->table('clubora.setting_changes')->count());
        $this->expectException(ValidationException::class);$s->save($this->admin,$this->club,$input);
    }

    public function test_unsafe_assets_and_foreign_feature_are_rejected_without_writes(): void
    {
        $s=app(ClubhouseSignage::class);
        foreach(['javascript:alert(1)','/images/../private.png','https://example.invalid/logo.png?token=secret','http://example.invalid/a.png'] as $url){
            try{$s->save($this->admin,$this->club,$this->settings(['image'=>$url]));$this->fail('Unsafe image accepted');}
            catch(ValidationException $e){$this->assertNotEmpty($e->errors());}
        }
        try{$s->save($this->admin,$this->club,$this->settings(['featured'=>'999:0:0']));$this->fail('Foreign/missing item accepted');}
        catch(ValidationException $e){$this->assertArrayHasKey('featured',$e->errors());}
        $this->assertSame(0,DB::connection('clubunio')->table('clubora.tenant_settings')->count());
    }

    public function test_reader_cannot_preview_drafts(): void
    {
        $this->card();$this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        app(ClubhouseSignage::class)->display($this->club,'2026-11-24',$this->reader,true);
    }

    public function test_render_escapes_menu_sponsors_and_handles_no_games_in_both_languages(): void
    {
        $id=$this->card();$s=app(ClubhouseSignage::class);
        $s->save($this->admin,$this->club,$this->settings(['featured'=>$id.':0:0','sponsors'=>[['name'=>'<script>bad</script>','logo'=>'/images/logo.png']]]));
        foreach(['de','en'] as $locale){
            app()->setLocale($locale);
            $html=view('clubunio.clubhouse.signage-board',['clubhouse'=>$s->display($this->club,'2026-11-24',$this->admin,true),'tenant'=>$this->club,'competitions'=>collect()])->render();
            $this->assertStringContainsString('chs-menu-day',$html);
            $this->assertStringContainsString('&lt;script&gt;bad&lt;/script&gt;',$html);
            $this->assertStringNotContainsString('<script>bad</script>',$html);
            $this->assertStringNotContainsString('clubhouse_signage.',$html);
            $this->assertStringNotContainsString('Pommes',$html);
        }
    }

    public function test_public_screen_uses_existing_signage_gate_without_extra_activation_and_ignores_draft_query(): void
    {
        app(\App\ClubUnio\Services\TenantDomainService::class)->shouldReceive('brand')->andReturn(null);
        $publicAllowed=false;
        $this->mock(\App\ClubUnio\Services\PublicWebService::class)->shouldReceive('authorize')->withArgs(fn($t,$s)=>$t->is($this->club)&&$s==='signage')
            ->andReturnUsing(function()use(&$publicAllowed){abort_unless($publicAllowed,404);});
        $request=\Illuminate\Http\Request::create('https://example.test/signage/synthetic-club?mode=clubhouse&locale=en&previewDrafts=1');
        try{(new \App\ClubUnio\Http\PublicWebController)->signage($request,$this->club);$this->fail('Disabled screen exposed');}
        catch(\Symfony\Component\HttpKernel\Exception\HttpException $e){$this->assertSame(404,$e->getStatusCode());}
        $publicAllowed=true;
        $this->card();
        $this->mock(\App\ClubUnio\Services\SignageService::class)->shouldReceive('publicDisplay')->once()->andReturn(['competitions'=>collect()]);
        $response=(new \App\ClubUnio\Http\PublicWebController)->signage($request,$this->club);
        $this->assertStringContainsString('Welcome to the clubhouse',$response->getContent());
        $this->assertStringNotContainsString('Grilled sausage',$response->getContent());
        $this->assertStringContainsString('no-store',$response->headers->get('Cache-Control'));
    }
}
