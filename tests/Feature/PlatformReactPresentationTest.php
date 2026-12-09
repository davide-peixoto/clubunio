<?php

namespace Tests\Feature;

use App\ClubUnio\Http\{RenderPlatformReact,RequirePlatformAdministrator};
use App\ClubUnio\Models\Account;
use App\ClubUnio\Services\PlatformReactPresentation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB,Http,Mail,Route};
use Tests\TestCase;

final class PlatformReactPresentationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.connections.clubunio'=>['driver'=>'sqlite','database'=>':memory:','prefix'=>''],
            'clubunio-platform-oidc.enabled'=>false,'clubunio-support.enabled'=>false,
            'clubunio-platform-ui.react_enabled'=>true]);
        DB::purge('clubunio'); Http::preventStrayRequests(); Mail::fake();
        DB::connection('clubunio')->unprepared(<<<'SQL'
ATTACH DATABASE ':memory:' AS clubora;
CREATE TABLE clubora.accounts(id integer PRIMARY KEY,active boolean,api_only boolean,display_name text);
CREATE TABLE clubora.platform_admins(account_id integer PRIMARY KEY,active boolean);
INSERT INTO clubora.accounts VALUES(1,1,0,'Synthetic owner'),(2,1,0,'Synthetic member');
INSERT INTO clubora.platform_admins VALUES(1,1);
SQL);
        Route::middleware(['web',RequirePlatformAdministrator::class])->group(function () {
            Route::get('/platform/protocol-fixture',function () {
                return response($this->html('<h1 id="fixture-title">Synthetic protected workspace</h1><form method="post" action="/platform/protocol-save"><input type="hidden" name="_token" value="'.csrf_token().'"><input type="text" name="name" value="Example"><button>Save</button></form>'))
                    ->header('Content-Type','text/html; charset=UTF-8');
            });
            Route::get('/platform/protocol-redirect',fn()=>redirect((string)request('to','/platform/protocol-fixture')));
            Route::get('/platform/protocol-export',fn()=>response('synthetic export')->header('Content-Type','text/html')->header('Content-Disposition','attachment; filename="fixture.html"'));
        });
        app('router')->getRoutes()->refreshNameLookups();
    }

    protected function tearDown(): void { DB::purge('clubunio'); parent::tearDown(); }

    private function html(string $body): string
    {
        return '<!doctype html><html><head><title>ClubUnio · Synthetic</title><link rel="stylesheet" href="/css/clubunio-platform.css"></head><body class="cu-platform-authenticated"><main id="platform-content">'.$body.'</main></body></html>';
    }

    private function page(string $body): array
    {
        return app(PlatformReactPresentation::class)->page($this->html($body),Request::create('https://owner.example.test/platform/protocol-fixture'));
    }

    private function flatten(array $tree): array
    {
        $nodes=[];
        foreach ($tree as $node) {
            if (!is_array($node)) continue;
            $nodes[]=$node;
            array_push($nodes,...$this->flatten($node['children']??[]));
        }
        return $nodes;
    }

    private function find(array $page,string $tag,?string $id=null): array
    {
        foreach ($this->flatten($page['tree']) as $node) if ($node['tag']===$tag && ($id===null || ($node['attrs']['id']??null)===$id)) return $node;
        $this->fail('Expected component missing: '.$tag.' #'.($id??''));
    }

    public function test_dto_retains_text_svg_and_native_form_semantics_without_executing_markup(): void
    {
        $page=$this->page(<<<'HTML'
<p id="copy">Grüsse &amp; &lt;script&gt;literal&lt;/script&gt;</p>
<svg viewBox="0 0 24 24" aria-hidden="true"><path stroke-width="2" d="M1 2 L3 4"></path></svg>
<form id="edit" method="post" action="/platform/save" enctype="multipart/form-data">
 <input id="csrf" type="hidden" name="_token" value="synthetic-csrf">
 <input id="checked" type="checkbox" name="enabled" value="1" checked required>
 <input id="disabled" type="text" name="slug" value="club" readonly disabled>
 <input id="upload" type="file" name="logo" accept="image/png">
 <select id="single" name="plan"><option value="start">Start</option><option value="club" selected>Club</option></select>
 <select id="multiple" name="modules[]" multiple><option value="members" selected>Members</option><option value="teams" selected>Teams</option></select>
 <textarea id="notes" name="notes">A &amp; B</textarea><button type="submit" name="operation" value="save" formaction="/platform/save">Save</button>
</form>
HTML);
        $this->assertSame(1,$page['schema_version']);
        $this->assertSame('ClubUnio · Synthetic',$page['title']);
        $this->assertSame(['Grüsse & <script>literal</script>'],$this->find($page,'p','copy')['children']);
        $this->assertSame('0 0 24 24',$this->find($page,'svg')['attrs']['viewbox']);
        $this->assertSame('M1 2 L3 4',$this->find($page,'path')['attrs']['d']);
        $this->assertSame('synthetic-csrf',$this->find($page,'input','csrf')['attrs']['value']);
        $this->assertArrayHasKey('checked',$this->find($page,'input','checked')['attrs']);
        $this->assertArrayHasKey('required',$this->find($page,'input','checked')['attrs']);
        $this->assertArrayHasKey('readonly',$this->find($page,'input','disabled')['attrs']);
        $this->assertArrayHasKey('disabled',$this->find($page,'input','disabled')['attrs']);
        $this->assertSame('file',$this->find($page,'input','upload')['attrs']['type']);
        $this->assertSame('multipart/form-data',$this->find($page,'form','edit')['attrs']['enctype']);
        $this->assertCount(3,array_filter($this->flatten($page['tree']),fn($node)=>$node['tag']==='option' && array_key_exists('selected',$node['attrs'])));
        $this->assertArrayHasKey('multiple',$this->find($page,'select','multiple')['attrs']);
        $this->assertSame(['A & B'],$this->find($page,'textarea','notes')['children']);
        $this->assertSame('/platform/save',$this->find($page,'button')['attrs']['formaction']);
    }

    public function test_sensitive_values_event_handlers_and_executable_urls_are_removed(): void
    {
        $page=$this->page(<<<'HTML'
<input id="secret" type="PASSWORD" value="do-not-serialize-password" onclick="alert(1)">
<a id="bad-link" href="java&#x09;script:alert(1)" onmouseover="alert(1)">Link</a>
<form id="bad-form" action="vbscript:alert(1)"><button id="bad-button" formaction="javascript:alert(1)">Submit</button></form>
<iframe id="frame" srcdoc="<script>alert(1)</script>"></iframe>
<img id="bad-image" src="data:text/html,<script>alert(1)</script>" onerror="alert(1)">
<script>alert('do-not-execute-script')</script><object data="evil"></object><embed src="evil">
HTML);
        $encoded=json_encode($page,JSON_THROW_ON_ERROR);
        $this->assertStringNotContainsString('do-not-serialize-password',$encoded);
        $this->assertStringNotContainsString('do-not-execute-script',$encoded);
        foreach ($this->flatten($page['tree']) as $node) {
            $this->assertNotContains($node['tag'],['script','object','embed']);
            foreach ($node['attrs'] as $name=>$value) {
                $this->assertFalse(str_starts_with($name,'on'));
                $this->assertNotSame('srcdoc',$name);
                if (in_array($name,['href','src','action','formaction','xlink:href'],true)) $this->assertDoesNotMatchRegularExpression('/^(javascript:|vbscript:|data:text\/html)/i',preg_replace('/[\x00-\x20\x7f]+/','',$value));
            }
        }
    }

    public function test_support_launcher_metadata_cannot_smuggle_a_javascript_url(): void
    {
        $page=$this->page('<script data-support-url="javascript:alert(1)" data-support-label="Help">ignored()</script>');
        foreach ($this->flatten($page['tree']) as $node) $this->assertNotSame('javascript:alert(1)',$node['attrs']['url']??null);
    }

    public function test_forged_custom_launcher_is_not_promoted_to_a_trusted_component(): void
    {
        $page=$this->page('<platform-support-launcher url="javascript:alert(1)" label="Help"></platform-support-launcher>');
        $this->assertCount(0,array_filter($this->flatten($page['tree']),fn($node)=>$node['tag']==='platform-support-launcher'));
    }

    public function test_active_embedded_documents_are_not_sent_to_the_react_tree(): void
    {
        $page=$this->page('<iframe src="data:image/svg+xml,%3Csvg%20xmlns=%22http://www.w3.org/2000/svg%22%20onload=%22alert(1)%22/%3E"></iframe><svg><foreignObject><iframe src="https://external.example.test/"></iframe></foreignObject></svg>');
        foreach ($this->flatten($page['tree']) as $node) $this->assertNotContains($node['tag'],['iframe','frame','frameset']);
    }

    public function test_same_origin_rejects_external_and_browser_normalized_authority_urls(): void
    {
        $service=app(PlatformReactPresentation::class);
        $request=Request::create('https://owner.example.test/platform/owner');
        foreach (['/platform/owner','https://owner.example.test/platform/owner'] as $url) $this->assertTrue($service->sameOrigin($url,$request));
        foreach (['//external.example.test/','/\\external.example.test/','https://external.example.test/','http://owner.example.test/','javascript:alert(1)'] as $url) $this->assertFalse($service->sameOrigin($url,$request),$url);
    }

    public function test_initial_authenticated_html_contains_boot_and_complete_no_javascript_fallback(): void
    {
        $response=$this->actingAs(Account::findOrFail(1),'clubunio')->get('/platform/protocol-fixture')->assertOk();
        $response->assertSee('id="cu-platform-app"',false)->assertSee('id="cu-platform-boot"',false)->assertSee('Synthetic protected workspace')->assertSee('name="_token"',false);
        $this->assertStringContainsString('no-store',(string)$response->headers->get('Cache-Control'));
        $document=new \DOMDocument; @$document->loadHTML($response->getContent());
        $boot=(new \DOMXPath($document))->query('//script[@id="cu-platform-boot"]')->item(0);
        $page=json_decode($boot->textContent,true,512,JSON_THROW_ON_ERROR);
        $this->assertSame(1,$page['schema_version']);
        $this->assertSame('Synthetic protected workspace',$this->find($page,'h1','fixture-title')['children'][0]);
    }

    public function test_protocol_header_returns_private_localized_json_tree(): void
    {
        foreach (['de','en'] as $locale) {
            $response=$this->actingAs(Account::findOrFail(1),'clubunio')->withSession(['clubunio.locale'=>$locale])->withHeader('X-ClubUnio-Platform','1')->get('/platform/protocol-fixture')->assertOk()
                ->assertHeader('Content-Language',$locale)->assertHeader('X-ClubUnio-React','1')->assertJsonPath('locale',$locale)->assertJsonStructure(['schema_version','asset_version','tree','styles','labels']);
            $this->assertStringContainsString('no-store',(string)$response->headers->get('Cache-Control'));
            $this->assertStringContainsString('X-ClubUnio-Platform',(string)$response->headers->get('Vary'));
            $this->assertStringNotContainsString('cu-platform-boot',$response->getContent());
        }
    }

    public function test_unauthenticated_or_revoked_accounts_never_receive_protected_workspace_data(): void
    {
        $this->withHeader('X-ClubUnio-Platform','1')->get('/platform/protocol-fixture')->assertDontSee('Synthetic protected workspace');
        $this->actingAs(Account::findOrFail(2),'clubunio')->get('/platform/protocol-fixture')->assertForbidden()->assertDontSee('Synthetic protected workspace');
        $this->actingAs(Account::findOrFail(1),'clubunio');
        DB::connection('clubunio')->table('clubora.platform_admins')->update(['active'=>false]);
        $this->get('/platform/protocol-fixture')->assertForbidden()->assertDontSee('Synthetic protected workspace');
    }

    public function test_redirect_protocol_distinguishes_workspace_from_auth_and_external_transitions(): void
    {
        $this->actingAs(Account::findOrFail(1),'clubunio')->withHeader('X-ClubUnio-Platform','1');
        foreach ([['/platform/protocol-fixture',false],['/platform/login',true],['/platform/oidc/start',true],['/login',true],['https://external.example.test/signin',true]] as [$target,$native]) {
            $this->get('/platform/protocol-redirect?'.http_build_query(['to'=>$target]))->assertOk()->assertJson(['redirect'=>str_starts_with($target,'/')?url($target):$target,'native'=>$native]);
        }
    }

    public function test_exports_and_disabled_react_remain_native(): void
    {
        $this->actingAs(Account::findOrFail(1),'clubunio')->withHeader('X-ClubUnio-Platform','1')->get('/platform/protocol-export')->assertOk()->assertSee('synthetic export')->assertDontSee('schema_version');
        config(['clubunio-platform-ui.react_enabled'=>false]);
        $this->get('/platform/protocol-fixture')->assertOk()->assertSee('Synthetic protected workspace')->assertDontSee('cu-platform-boot')->assertDontSee('schema_version');
    }

    public function test_large_paginated_member_like_table_serializes_within_limits(): void
    {
        $rows='';
        foreach (range(1,300) as $id) $rows.='<tr><td>'.$id.'</td><td>Synthetic member '.$id.'</td><td><a href="/platform/tenants/1">Club</a></td></tr>';
        $page=$this->page('<table><tbody>'.$rows.'</tbody></table>');
        $this->assertCount(300,array_filter($this->flatten($page['tree']),fn($node)=>$node['tag']==='tr'));
        $this->assertLessThan(1000000,strlen(json_encode($page,JSON_THROW_ON_ERROR)));
    }

    public function test_excessive_node_depth_is_rejected_with_a_fixed_error(): void
    {
        $this->expectException(\RuntimeException::class); $this->expectExceptionMessage('PLATFORM_PRESENTATION_LIMIT');
        $this->page(str_repeat('<div>',75).'deep'.str_repeat('</div>',75));
    }
}
