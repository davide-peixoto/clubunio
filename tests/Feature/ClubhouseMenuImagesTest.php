<?php
namespace Tests\Feature;

use App\ClubUnio\Services\{ClubhouseMenuImages,ClubhouseMenus};
use Illuminate\Support\Facades\{Crypt,Date,DB,Http,Storage};
use Illuminate\Support\Str;
use Tests\Concerns\ClubhouseFixture;
use Tests\TestCase;

class ClubhouseMenuImagesTest extends TestCase
{
    use ClubhouseFixture;
    protected function setUp(): void
    {
        parent::setUp();$this->clubhouseFixture();Storage::fake('local');config(['clubunio-tenant-ai.enabled'=>true]);
        $db=DB::connection('clubunio');$db->statement('ALTER TABLE clubora.clubhouse_menus ADD COLUMN structured_content TEXT');
        $db->statement('CREATE TABLE clubora.tenant_settings(id INTEGER PRIMARY KEY AUTOINCREMENT,tenant_id INTEGER,area TEXT,key TEXT,label TEXT,enabled INTEGER,is_secret INTEGER,value_type TEXT,encrypted_value TEXT,created_at TEXT,updated_at TEXT)');
        $db->statement('CREATE TABLE clubora.tenant_ai_connections(tenant_id INTEGER,project_id TEXT,encrypted_key TEXT,key_hash TEXT,enabled INTEGER,privacy_reviewed INTEGER,verified_fingerprint TEXT,revision INTEGER,mode TEXT,monthly_limit_microusd INTEGER)');
        $db->statement('CREATE TABLE clubora.tenant_ai_usage(id TEXT PRIMARY KEY,tenant_id INTEGER,task TEXT,mode TEXT,project_id TEXT,model TEXT,state TEXT DEFAULT "running",reserved_microusd INTEGER,actual_microusd INTEGER,input_tokens INTEGER,output_tokens INTEGER,error_code TEXT,created_at TEXT DEFAULT CURRENT_TIMESTAMP)');
        $hash=hash('sha256','synthetic-key');$db->table('clubora.tenant_ai_connections')->insert(['tenant_id'=>71,'project_id'=>'proj_synthetic','encrypted_key'=>Crypt::encryptString('synthetic-key'),'key_hash'=>$hash,'enabled'=>true,'privacy_reviewed'=>true,'verified_fingerprint'=>hash('sha256','proj_synthetic|'.$hash),'revision'=>1,'mode'=>'own','monthly_limit_microusd'=>20_000_000]);
        $db->table('clubora.tenant_settings')->insert(['tenant_id'=>71,'area'=>'public','key'=>'SIGNAGE_PUBLIC_ENABLED','enabled'=>true,'encrypted_value'=>Crypt::encryptString('1')]);
    }
    protected function tearDown(): void {Date::setTestNow();parent::tearDown();}
    private function card(): int
    {
        return app(ClubhouseMenus::class)->save($this->admin,$this->club,null,$this->menu(['channels'=>['signage'],'structured_content'=>['version'=>1,'sections'=>[['title'=>'Food','items'=>[['name'=>'Bratwurst','description'=>'With fries','price_chf'=>'14.50','allergens'=>[],'dietary'=>[]]]]]]]));
    }
    private function input(int $revision=1): array{return ['revision'=>$revision,'request_id'=>(string)Str::uuid(),'item'=>'0:0','cost_consent'=>true,'details'=>'Dark plate'];}
    private function provider(): void
    {
        $image=imagecreatetruecolor(1024,1024);ob_start();imagepng($image);$png=ob_get_clean();imagedestroy($image);
        Http::fake(['api.openai.com/v1/images/generations'=>Http::response(['data'=>[['b64_json'=>base64_encode($png)]],'usage'=>['input_tokens'=>20,'output_tokens'=>100]])]);
    }
    public function test_preview_is_private_deduplicated_and_requires_publication_after_acceptance(): void
    {
        $menu=$this->card();$menus=app(ClubhouseMenus::class);$menus->transition($this->admin,$this->club,$menu,1,'publish');
        $this->provider();$s=app(ClubhouseMenuImages::class);$input=$this->input(2);
        $id=$s->generate($this->admin,$this->club,$menu,$input);$this->assertSame($id,$s->generate($this->admin,$this->club,$menu,$input));Http::assertSentCount(1);
        $this->assertSame('preview',$s->preview($this->admin,$this->club,$id)['state']);$this->assertStringStartsWith("\x89PNG",$s->bytes($this->club,$id));
        try{$s->publicBytes($this->club,$id);$this->fail('Private preview exposed');}catch(\Symfony\Component\HttpKernel\Exception\HttpException $e){$this->assertSame(404,$e->getStatusCode());}
        $s->accept($this->admin,$this->club,$id);$row=$menus->get($this->admin,$this->club,$menu);$this->assertSame(3,$row['revision']);$this->assertSame('draft',$row['status']);
        $this->assertArrayNotHasKey('image',$menus->published($this->club,'signage')[0]['structured_content']['sections'][0]['items'][0]);
        $menus->transition($this->admin,$this->club,$menu,3,'publish');$this->assertStringStartsWith("\x89PNG",$s->publicBytes($this->club,$id));
        $this->assertSame(3160,DB::connection('clubunio')->table('clubora.tenant_ai_usage')->value('actual_microusd'));
        Http::assertSent(fn($request)=>$request['n']===1&&$request['model']===ClubhouseMenuImages::MODEL&&$request->hasHeader('OpenAI-Project','proj_synthetic'));
    }
    public function test_consent_budget_and_permissions_prevent_provider_calls(): void
    {
        $id=$this->card();$s=app(ClubhouseMenuImages::class);
        try{$s->generate($this->admin,$this->club,$id,array_replace($this->input(),['cost_consent'=>false]));$this->fail();}catch(\Illuminate\Validation\ValidationException){$this->assertTrue(true);}
        DB::connection('clubunio')->table('clubora.tenant_ai_connections')->update(['monthly_limit_microusd'=>1]);
        try{$s->generate($this->admin,$this->club,$id,$this->input());$this->fail();}catch(\Symfony\Component\HttpKernel\Exception\HttpException $e){$this->assertSame(429,$e->getStatusCode());}
        try{$s->generate($this->reader,$this->club,$id,$this->input());$this->fail();}catch(\Symfony\Component\HttpKernel\Exception\HttpException $e){$this->assertSame(403,$e->getStatusCode());}
        Http::assertNothingSent();$this->assertSame(0,DB::connection('clubunio')->table('clubora.tenant_ai_usage')->count());
    }
    public function test_timeout_is_not_retried_and_budget_reservation_remains(): void
    {
        $menu=$this->card();$input=$this->input();$s=app(ClubhouseMenuImages::class);
        Http::fake(fn()=>throw new \Illuminate\Http\Client\ConnectionException('Synthetic timeout'));
        try{$s->generate($this->admin,$this->club,$menu,$input);$this->fail();}catch(\Illuminate\Validation\ValidationException){$this->assertTrue(true);}
        try{$s->generate($this->admin,$this->club,$menu,$input);$this->fail();}catch(\Symfony\Component\HttpKernel\Exception\HttpException $e){$this->assertSame(409,$e->getStatusCode());}
        $usage=DB::connection('clubunio')->table('clubora.tenant_ai_usage')->sole();$this->assertSame('attention',$usage->state);$this->assertSame(ClubhouseMenuImages::RESERVE,$usage->reserved_microusd);$this->assertNull($usage->actual_microusd);
    }
    public function test_stale_menu_and_foreign_club_cannot_accept_or_read_candidate(): void
    {
        $menu=$this->card();$this->provider();$s=app(ClubhouseMenuImages::class);$id=$s->generate($this->admin,$this->club,$menu,$this->input());
        DB::connection('clubunio')->table('clubora.clubhouse_menus')->where('id',$menu)->update(['revision'=>2]);
        try{$s->accept($this->admin,$this->club,$id);$this->fail();}catch(\Symfony\Component\HttpKernel\Exception\HttpException $e){$this->assertSame(409,$e->getStatusCode());}
        try{$s->bytes($this->otherClub,$id);$this->fail();}catch(\Illuminate\Database\Eloquent\ModelNotFoundException){$this->assertTrue(true);}
        $s->discard($this->admin,$this->club,$id);Storage::disk('local')->assertMissing('clubhouse-images/71/'.$id.'.png');
    }

    public function test_web_action_builds_dish_selection_and_leaves_image_for_review(): void
    {
        $id=$this->card();$this->provider();
        app(\App\ClubUnio\Services\TenantDomainService::class)->shouldReceive('current')->andReturn(null);
        \Filament\Facades\Filament::setCurrentPanel(\Filament\Facades\Filament::getPanel('clubunio'));
        $this->actingAs($this->admin,'clubunio');\Filament\Facades\Filament::setTenant($this->club);
        $active=$this->mock(\App\ClubUnio\Services\ActiveTenant::class);
        $active->shouldReceive('key')->andReturn('clubhouse-image-test');$active->shouldReceive('assertSnapshot')->andReturnNull();
        \Livewire\Livewire::test(\App\Livewire\ClubUnio\ClubhouseWorkspace::class,['tenantId'=>71])
            ->call('selectTab','menus')->call('mountAction','generateMenuImage',['id'=>$id])
            ->set('mountedActions.0.data',$this->input())->call('callMountedAction')->assertHasNoErrors()->assertSet('imagePreviewId',fn($id)=>is_string($id)&&Str::isUuid($id))
            ->assertSee(trans('clubhouse_images.preview'));
        Http::assertSentCount(1);
    }
}
