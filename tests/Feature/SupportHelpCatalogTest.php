<?php
namespace Tests\Feature;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SupportHelpCatalogTest extends TestCase
{
    protected function setUp():void{
        parent::setUp();config(['app.url'=>'https://dev.clubunio.ch','database.connections.clubunio'=>['driver'=>'sqlite','database'=>':memory:','prefix'=>'']]);DB::purge('clubunio');$db=DB::connection('clubunio');
        $db->statement("ATTACH DATABASE ':memory:' AS clubora");$db->unprepared(<<<'SQL'
CREATE TABLE clubora.tenants(id integer primary key,slug text,name text,created_at text,updated_at text);
CREATE TABLE clubora.accounts(id integer primary key,username text,display_name text,password text,active integer,api_only integer,preferred_locale text,created_at text,updated_at text);
CREATE TABLE clubora.tenant_accounts(tenant_id integer,account_id integer,role text,portal_enabled integer);
CREATE TABLE clubora.members(id integer primary key,tenant_id integer,first_name text,last_name text,birth_date text,created_at text,updated_at text);
CREATE TABLE clubora.account_member_links(tenant_id integer,account_id integer,member_id integer,kind text,state text,source text);
CREATE TABLE clubora.support_articles(id integer primary key,tenant_id integer,audience text,published integer,locale text,title text,body text,video_url text);
CREATE TABLE clubora.support_tickets(id text primary key,tenant_id integer,requester_id integer,audience text,subject text,status text default 'open',created_at text default CURRENT_TIMESTAMP);
CREATE TABLE clubora.support_posts(id integer primary key,ticket_id text,body text,internal integer,created_at text);
CREATE TABLE clubora.support_triage(ticket_id text primary key,topic text,draft text,provider_generated integer);
SQL);
        // SQLite cannot execute PostgreSQL interval-based member representation. The PG
        // checker uses the production policy; here only the already-proven entry fact is substituted.
        $this->app->instance(\App\ClubUnio\Services\MemberAccessService::class,new class extends \App\ClubUnio\Services\MemberAccessService{
            public function canEnter(\App\ClubUnio\Models\Account $actor,\App\ClubUnio\Models\Tenant $tenant):bool{
                return $actor->fresh()?->active&&DB::connection('clubunio')->table('clubora.tenant_accounts')->where('tenant_id',$tenant->id)->where('account_id',$actor->id)->where('portal_enabled',true)->exists();
            }
        });
    }
    protected function tearDown():void{DB::purge('clubunio');parent::tearDown();}

    private function library(): void
    {
        config(['clubunio-support.enabled'=>true,'clubunio-support.openai_key'=>'synthetic',
            'clubunio-support.openai_project'=>'proj_synthetic','clubunio-support.model'=>\App\ClubUnio\Services\OpenAiModels::TEXT,
            'clubunio-tenant-ai.emergency_stop'=>false,'clubunio-security.enabled'=>false]);
        \Illuminate\Support\Facades\Http::preventStrayRequests();
        $db = DB::connection('clubunio');
        $db->unprepared(<<<'SQL'
CREATE TABLE clubora.help_library (surface text,locale text,guide_key text,revision integer,position integer,state text,payload text);
CREATE TABLE clubora.platform_ai_policies (feature text,enabled integer,privacy_reviewed integer);
INSERT INTO clubora.support_articles VALUES(12,2,'club_staff',1,'de','Zähler reparieren','Internal only',null);
SQL);
        foreach (['published','pending','draft','withdrawn','approved'] as $number=>$state) {
            foreach (['de','en'] as $locale) {
                $db->table('clubora.help_library')->insert([
                    'surface'=>'app','locale'=>$locale,'guide_key'=>'counter','revision'=>$number+2,
                    'position'=>1,'state'=>$state,'payload'=>json_encode([
                        'title'=>$locale==='de' ? 'Zähler reparieren' : 'Repair counter',
                        'intro'=>"$locale $state instructions",'steps'=>[['title'=>'Step','body'=>'Check counter']],
                        'notes'=>['Example note'],
                    ],JSON_THROW_ON_ERROR),
                ]);
            }
        }
    }

    public function test_ticket_suggestions_and_assistant_use_only_live_revisions_without_writing_tickets(): void
    {
        // An earlier component test may have queued a one-shot Livewire cache override.
        app('livewire')->flushState();
        $this->library();
        $db = DB::connection('clubunio');
        $url = 'https://dev.clubunio.ch/help';
        $ask = ['operation'=>'ask','body'=>'Zähler reparieren','surface'=>'web'];
        $this->postJson($url,['operation'=>'suggest']+$ask)->assertOk()
            ->assertHeader('Cache-Control','no-store, private')
            ->assertJsonCount(1,'data.suggestions')
            ->assertJsonPath('data.suggestions.0.url','/help?tab=knowledge&surface=app#faq-counter')
            ->assertJsonPath('data.suggestions.0.revision',2)
            ->assertJsonPath('data.suggestions.0.intro','de published instructions')
            ->assertJsonMissingPath('data.suggestions.0.steps');
        \Livewire\Features\SupportDisablingBackButtonCache\SupportDisablingBackButtonCache::$disableBackButtonCache = true;
        $this->postJson($url,$ask)->assertOk()
            ->assertHeader('Cache-Control','max-age=0, must-revalidate, no-cache, no-store, private')
            ->assertJsonPath('data.guide.key','counter')
            ->assertJsonPath('data.ai',false)->assertSee('Check counter')->assertSee('Example note')
            ->assertDontSee('Internal only');
        $next = ['body'=>'Wie genau?','previous_guide'=>'app:counter']+$ask;
        $this->postJson($url,$next)->assertOk()->assertJsonPath('data.guide.revision',2);
        $db->table('clubora.help_library')->where('locale','de')->where('state','published')->update(['state'=>'withdrawn']);
        $this->postJson($url,$next)->assertOk()->assertJsonMissingPath('data.guide')->assertDontSee('instructions');
        $this->postJson($url,['operation'=>'suggest']+$ask)->assertOk()->assertJsonCount(0,'data.suggestions');
        $this->assertSame(0,$db->table('clubora.support_tickets')->count());
        $this->assertSame(0,$db->table('clubora.support_posts')->count());
        \Illuminate\Support\Facades\Http::assertNothingSent();
    }

    public function test_assistant_summary_requires_approval_and_only_sends_the_guide(): void
    {
        $this->library();
        $http = \Illuminate\Support\Facades\Http::class;
        $policy = DB::connection('clubunio')->table('clubora.platform_ai_policies');
        $policy->insert(['feature'=>'support_help','enabled'=>1,'privacy_reviewed'=>0]);
        $http::fake(['https://api.openai.com/v1/responses'=>$http::response(['output'=>[
            ['content'=>[['type'=>'output_text','text'=>'Synthetic summary']]],
        ]])]);
        $url = 'https://dev.clubunio.ch/help';
        $ask = ['operation'=>'ask','body'=>'Zähler reparieren private-marker','surface'=>'app'];
        $this->postJson($url,$ask)->assertOk()->assertJsonPath('data.ai',false);
        $http::assertNothingSent();
        $policy->update(['privacy_reviewed'=>1]);
        $this->postJson($url,$ask)->assertOk()->assertJsonPath('data.ai',true)
            ->assertJsonPath('data.text','Synthetic summary')->assertJsonPath('data.guide.revision',2);
        $http::assertSentCount(1);
        $http::assertSent(fn($request)=>!str_contains($request->body(),'private-marker')
            && str_contains($request['input'],'de published instructions') && $request['store']===false);
    }

    public function test_suggestion_limits_and_untrusted_followup_keys(): void
    {
        $this->library();
        $url = 'https://dev.clubunio.ch/help';
        $this->postJson($url,['operation'=>'suggest','body'=>str_repeat('x',161)])->assertUnprocessable();
        $this->postJson($url,['operation'=>'suggest','body'=>'Zähler','surface'=>'private'])->assertUnprocessable();
        $this->postJson($url,['operation'=>'ask','body'=>'Wie genau?','previous_guide'=>'app:../private'])->assertUnprocessable();
        $this->postJson('https://dev.clubunio.ch/support/club/1',['operation'=>'suggest','body'=>'Zähler'])->assertUnauthorized();
    }
    public function test_curated_help_search_scope_locale_context_and_provider_privacy():void{
        if(!defined('CLUBUNIO_SUPPORT_HELP_TEST_LOADER'))define('CLUBUNIO_SUPPORT_HELP_TEST_LOADER',true);
        require_once base_path('deploy/check-support-help.php');
        \clubunioSupportHelpChecks($this->app,DB::connection('clubunio'),fn(bool $ok,string $case)=>$this->assertTrue($ok,$case));
    }
    public function test_every_curated_module_has_an_allowlisted_question_route():void{
        $guide=app(\App\ClubUnio\Services\SupportGuide::class);
        foreach(['login'=>'Face ID','expense'=>'Expense receipt','profile'=>'App language','tenants'=>'Switch club tenant',
            'chat'=>'Chat pictures','translation'=>'Chat translation','planning'=>'Team planning','teams'=>'My Teams',
            'members'=>'Members','membership'=>'New membership','wallet'=>'Member card Wallet','events'=>'Events',
            'reservations'=>'Bus reservations','documents'=>'Documents','keyboxes'=>'Igloohome keybox','notifications'=>'Inbox notifications',
            'push'=>'Push notifications','diagnostics'=>'Support diagnostics'] as $topic=>$question)$this->assertSame($topic,$guide->topic($question),$question);
    }
}
