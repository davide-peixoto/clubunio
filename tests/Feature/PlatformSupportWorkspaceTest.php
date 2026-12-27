<?php

namespace Tests\Feature;

use App\ClubUnio\Models\Account;
use App\ClubUnio\Services\PlatformSupportMetrics;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class PlatformSupportWorkspaceTest extends TestCase
{
    private const PLATFORM = '119d4e80-9c70-484d-b1fb-1b6a41ad4e14';
    private const CLUB = '58c31320-51fe-4555-b2a0-054e580da003';

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.url' => 'http://localhost', 'clubunio-support.enabled' => true,
            'clubunio-support.triage_enabled' => true,
            'clubunio-security.enabled' => false,
            'database.connections.clubunio' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']]);
        DB::purge('clubunio');
        $db = DB::connection('clubunio');
        $db->statement("ATTACH DATABASE ':memory:' AS clubora");
        $db->unprepared(<<<'SQL'
CREATE TABLE clubora.accounts (id integer PRIMARY KEY, display_name text, active boolean, api_only boolean, preferred_locale text);
CREATE TABLE clubora.tenants (id integer PRIMARY KEY, name text);
CREATE TABLE clubora.platform_admins (account_id integer, active boolean);
CREATE TABLE clubora.support_tickets (id text PRIMARY KEY, tenant_id integer, subject text, status text, audience text, assignee_id integer, created_at text);
CREATE TABLE clubora.support_posts (id integer PRIMARY KEY, ticket_id text, body text, internal boolean, created_at text);
CREATE TABLE clubora.support_attachments (id text, post_id integer, filename text, mime text);
CREATE TABLE clubora.support_triage (ticket_id text, topic text, draft text, provider_generated boolean);
CREATE TABLE clubora.support_articles (id integer PRIMARY KEY, tenant_id integer, audience text, published boolean, locale text, title text, body text, video_url text);
CREATE TABLE clubora.support_public_requests (id text, tenant_id integer, payload text, created_at text);
INSERT INTO clubora.accounts VALUES (1,'Synthetic operator',1,0,'de'),(2,'Synthetic other',1,0,'en');
INSERT INTO clubora.tenants VALUES (1,'Synthetic club');
INSERT INTO clubora.platform_admins VALUES (1,1);
INSERT INTO clubora.support_articles VALUES
 (1,NULL,'platform',1,'de','Synthetic knowledge','Platform article',NULL),
 (2,1,'club_staff',1,'de','Synthetic club secret','Internal club article',NULL);
SQL);
        $db->table('clubora.support_tickets')->insert([
            ['id' => self::PLATFORM, 'tenant_id' => 1, 'subject' => 'Synthetic escalation', 'status' => 'waiting',
                'audience' => 'platform', 'assignee_id' => 1, 'created_at' => now()],
            ['id' => self::CLUB, 'tenant_id' => 1, 'subject' => 'Synthetic club-only ticket', 'status' => 'open',
                'audience' => 'club', 'assignee_id' => null, 'created_at' => now()],
        ]);
        $db->table('clubora.support_posts')->insert(['ticket_id' => self::PLATFORM, 'body' => 'Synthetic technical details',
            'internal' => true, 'created_at' => now()]);
    }

    public function test_tickets_open_first_and_filters_and_detail_remain_platform_scoped(): void
    {
        $this->actingAs(Account::findOrFail(1), 'clubunio');
        $this->get('/platform/support')->assertOk()->assertSee('Plattform-Inbox')
            ->assertSee('Synthetic escalation')->assertSee('Synthetic club')
            ->assertDontSee('Synthetic club-only ticket')->assertDontSee('Passkey auf einem neuen Gerät')
            ->assertDontSee('data-support-guide', false);
        $this->get('/platform/support?status=open')->assertOk()->assertSee('Keine Tickets für diese Filter.')
            ->assertDontSee('Synthetic escalation');
        $this->get('/platform/support?status=waiting&assignee=1&q=Synthetic+club&ticket='.self::PLATFORM)
            ->assertOk()->assertSee('aria-current="true"', false)->assertSee('Synthetic escalation')
            ->assertSee('Synthetic technical details')->assertSee('Interne Notiz')->assertSee('ERPNext-Support')->assertDontSee('Zammad');
        $this->get('/platform/support?ticket='.self::CLUB)->assertNotFound();
    }

    public function test_knowledge_and_assistant_are_separate_and_access_is_unchanged(): void
    {
        $this->get('/platform/support')->assertRedirect(route('clubunio.platform.login'));
        $this->actingAs(Account::findOrFail(2), 'clubunio')->get('/platform/support')->assertForbidden();
        $this->actingAs(Account::findOrFail(1), 'clubunio');
        $this->get('/platform/support?tab=knowledge')->assertOk()->assertSee('Synthetic knowledge')
            ->assertDontSee('Synthetic club secret')->assertDontSee('Synthetic escalation')->assertDontSee('data-support-guide', false);
        $this->get('/platform/support?tab=assistant')->assertOk()->assertSee('data-support-guide', false)
            ->assertDontSee('Synthetic escalation')->assertDontSee('Synthetic knowledge');
        $this->get('/platform/support/sign-in')->assertOk()->assertSee('Keine offenen Anmeldeanfragen.');
    }

    public function test_website_addons_require_a_live_personal_session_even_for_direct_downloads(): void
    {
        $url = '/help?tab=knowledge';
        $this->get($url)->assertOk()->assertDontSee('id="website-addons"',false)->assertDontSee('clubunio-embed-wordpress.zip');
        foreach (['wordpress','joomla','typo3'] as $key) {
            $this->get($url.'&addon='.$key)->assertForbidden();
        }
        $this->getJson($url)->assertOk()->assertDontSee('mod_clubunio_embed.zip');
        $this->actingAs(Account::findOrFail(1),'clubunio');
        $this->get($url)->assertOk()->assertSee('clubunio-embed-wordpress.zip')
            ->assertSee('mod_clubunio_embed.zip')->assertSee('clubunio_embed.zip');
        $this->get($url.'&q=joomla')->assertOk()->assertSee('mod_clubunio_embed.zip')
            ->assertDontSee('clubunio-embed-wordpress.zip')->assertDontSee('id="addon-typo3"',false);
        $this->get('/platform/support?tab=knowledge')->assertOk()->assertSee('clubunio-embed-wordpress.zip');
        $this->get($url.'&addon=unknown')->assertNotFound();
        $this->get($url.'&addon=..%2F.env')->assertNotFound();
        $this->get($url.'&addon=wordpress')->assertNotFound();
        $account = DB::connection('clubunio')->table('clubora.accounts')->where('id',1);
        $account->update(['api_only'=>1]);
        $this->get($url.'&addon=joomla')->assertForbidden();
        $account->update(['api_only'=>0,'active'=>0]);
        $this->get($url.'&addon=typo3')->assertForbidden();
    }

    public function test_portal_users_can_read_the_localized_addon_instructions(): void
    {
        $this->actingAs(Account::findOrFail(2),'portal');
        $this->get('/help?tab=knowledge')->assertOk()->assertSee('WordPress')->assertSee('id="addon-typo3"',false);
        $service = app(\App\ClubUnio\Services\WebsiteAddonKnowledge::class);
        foreach (['de','en'] as $locale) {
            $this->assertCount(3,$service->articles($locale,null));
            $this->assertCount(1,$service->articles($locale,'typo3'));
            $this->assertStringContainsString(':file',trans('website_addons.download',locale:$locale));
        }
    }

    private function wikiSession(int $id = 1): string
    {
        $url = 'https://dev.clubunio.ch/platform/support?tab=knowledge';
        config(['app.url'=>'https://dev.clubunio.ch']);
        config(['clubunio-platform-oidc.enabled'=>true, 'clubunio-platform-oidc.legacy_allowed'=>false,
            'clubunio-platform-oidc.origin'=>'https://dev.clubunio.ch', 'clubunio-platform-oidc.mfa_acr'=>'synthetic-mfa',
            'clubunio-platform-oidc.client'=>'clubunio-platform-dev', 'clubunio-platform-oidc.subjects'=>['test-subject'=>1,'reviewer'=>2],
            'clubunio-role-mfa.enabled'=>false, 'clubunio-keycloak-backchannel.enabled'=>false,
            'clubunio-keycloak-backchannel.state_enforced'=>false]);
        $db = DB::connection('clubunio');
        $db->statement('CREATE TABLE IF NOT EXISTS clubora.account_security (account_id integer, session_version integer)');
        $owner = Account::findOrFail($id);
        $proof = ['id'=>$id, 'level'=>'synthetic-mfa', 'issued_at'=>time(), 'auth_time'=>time(),
            'stamp'=>app(\App\ClubUnio\Services\AccountSecurity::class)->stamp($owner)];
        $this->actingAs($owner, 'platform')->withSession(['platform.oidc.expires'=>time()+300, 'platform.oidc.assurance'=>$proof]);
        return $url;
    }

    public function test_only_independently_reviewed_club_versions_reach_the_selected_staff(): void
    {
        $url = $this->wikiSession();
        config(['clubunio-owner-erpnext.enabled'=>true,'clubunio-owner-erpnext.origin'=>'https://example.invalid',
            'clubunio-owner-erpnext.namespace'=>'pilot']);
        $db = DB::connection('clubunio');
        $db->unprepared(<<<'SQL'
INSERT INTO clubora.platform_admins VALUES (2,1);
CREATE TABLE clubora.platform_changes (tenant_id integer,actor_id integer,action text,details text);
CREATE TABLE clubora.platform_erpnext_customers (tenant_id integer,status text,origin text,reference text);
INSERT INTO clubora.platform_erpnext_customers VALUES (1,'linked','https://example.invalid','clubunio:owner:pilot:tenant:1');
CREATE TABLE clubora.support_wiki_releases (tenant_id integer,locale text,version text,title text,body text,
    submitted_by integer,approved_by integer,state text,changed_at text);
SQL);
        $page = ['title'=>'Club draft','body'=>'Selected staff only'];
        $hash = hash('sha256',"Club draft\0Selected staff only");
        $reader = $this->mock(\App\ClubUnio\Services\PlatformWikiReader::class);
        $reader->shouldReceive('fetch')->andReturn(['club_staff'=>$page,'platform'=>['title'=>'Secret','body'=>'Internal']]);
        $editor = $this->mock(\App\ClubUnio\Services\PlatformWikiEditor::class);
        $editor->shouldReceive('available')->andReturn(true);
        $editor->shouldReceive('save')->once()->with('dev','test-subject',\Mockery::any())->andReturn('saved');
        $editor->shouldReceive('save')->times(3)->with('dev','reviewer',\Mockery::any())->andReturn('failed','saved','saved');
        $base = ['operation'=>'wiki_release','tenant'=>1,'locale'=>'de','version'=>$hash,'body'=>'Forged'];
        $post = fn($step,$args=[])=>$this->post($url,['step'=>$step]+$args+$base);
        $service = app(\App\ClubUnio\Services\SupportWikiReleases::class);
        $post('submit',['tenant'=>2])->assertForbidden();
        $post('submit',['version'=>str_repeat('0',64)])->assertSessionHas('wiki_notice','stale');
        $post('submit')->assertRedirect();
        $post('approve')->assertForbidden();
        $this->assertNull($service->visible(1,'de',null));
        $this->wikiSession(2);
        $post('approve')->assertSessionHas('wiki_notice','denied');
        $post('approve')->assertSessionHas('wiki_notice','done');
        $this->assertNull($service->visible(1,'de',null));
        $post('publish')->assertSessionHas('wiki_notice','done');
        $this->assertSame($page['body'],$service->visible(1,'de','staff')->body);
        $this->assertNull($service->visible(2,'de',null));
        $this->assertNull($service->visible(1,'en',null));
        $this->assertNull($service->visible(1,'de','other'));
        $this->get($url.'&wiki_locale=de')->assertOk()->assertSee('wiki_release')->assertDontSee('platform_wiki.');
        $post('withdraw')->assertSessionHas('wiki_notice','done');
        $this->assertNull($service->visible(1,'de',null));
        $this->assertSame(4,$db->table('clubora.platform_changes')->count());
    }

    public function test_free_club_guides_have_scoped_categories_review_revisions_and_revocation(): void
    {
        $url = $this->wikiSession();
        $db = DB::connection('clubunio');
        $db->unprepared(<<<'SQL'
ALTER TABLE clubora.tenants ADD COLUMN slug text;
INSERT INTO clubora.tenants VALUES(4,'SV Sissach','sv-sissach');
INSERT INTO clubora.platform_admins VALUES(2,1);
CREATE TABLE clubora.platform_changes(tenant_id integer,actor_id integer,action text,details text);
CREATE TABLE clubora.club_knowledge_categories(id text,tenant_id integer,locale text,name text,created_by integer);
CREATE TABLE clubora.club_knowledge_articles(id text,tenant_id integer,locale text,revision integer,category_id text,
    author_id integer, reviewer_id integer,state text,title text,body text,updated_at text);
SQL);
        $this->mock(\App\ClubUnio\Services\PlatformWikiReader::class)->shouldReceive('fetch')->andReturn([]);
        $post = fn($step,$args=[])=>$this->post($url,['step'=>$step,'operation'=>'club_knowledge']+$args+['kb_lang'=>'de']);
        $post('category',['category'=>'Termine'])->assertRedirect();
        $post('category',['category'=>'Termine'])->assertStatus(409);
        $category=$db->table('clubora.club_knowledge_categories')->sole()->id;
        $draft=['category_id'=>$category,'title'=>'Termin bearbeiten','body'=>'<script>Draft</script>'];
        $post('write',['kb_lang'=>'en']+$draft)->assertStatus(422);
        $post('write',$draft)->assertRedirect();
        $entry=['entry'=>$db->table('clubora.club_knowledge_articles')->sole()->id,'revision'=>1];
        $this->get($url)->assertOk()->assertSee($draft['body'])->assertDontSee($draft['body'],false);
        $post('submit',$entry)->assertRedirect();
        $post('approve',$entry)->assertForbidden();
        $service=app(\App\ClubUnio\Services\ClubKnowledge::class);
        $bot=app(\App\ClubUnio\Services\ClubKnowledgeAnswer::class);
        $ask=fn()=>$bot->answer('Termin bearbeiten',4,true,false,'de');
        $this->assertNull($ask());
        $this->wikiSession(2);
        $post('approve',$entry)->assertRedirect();
        $this->assertNull($ask());
        $post('publish',$entry)->assertRedirect();
        $this->assertSame($draft['body'],$ask()['text']);
        $this->assertTrue($service->published(3,'de')->isEmpty());
        $this->assertTrue($service->published(4,'en')->isEmpty());
        $post('write',['body'=>'Second version']+$entry+$draft)->assertRedirect();
        $this->assertSame($draft['body'],$ask()['text']);
        $post('write',$entry+$draft)->assertStatus(409);
        $post('withdraw',$entry)->assertRedirect();
        $this->assertNull($ask());
        $this->postJson($url,['operation'=>'club_knowledge'])->assertForbidden();
        config(['clubunio-platform-oidc.subjects'=>[]]);
        $post('category',['category'=>'X'])->assertForbidden();
    }

    public function test_library_editor_has_complete_localized_labels_for_both_languages(): void
    {
        $de = require lang_path('de/help_library.php');
        $en = require lang_path('en/help_library.php');
        $this->assertSame(array_keys($de),array_keys($en));
        foreach (['de'=>$de,'en'=>$en] as $locale=>$catalogue) {
            foreach ($catalogue as $key=>$value) {
                $this->assertNotSame('',trim($value));
                $this->assertSame($value,trans('help_library.'.$key,locale:$locale));
            }
        }
    }

    public function test_help_library_keeps_reviews_private_and_withdraws_even_the_static_login_fallback(): void
    {
        $url = $this->wikiSession();
        $db = DB::connection('clubunio');
        $db->unprepared(<<<'SQL'
INSERT INTO clubora.platform_admins VALUES (2,1);
CREATE TABLE clubora.platform_changes(tenant_id integer,actor_id integer,action text,details text);
CREATE TABLE clubora.help_library(surface text,locale text,guide_key text,revision integer,position integer,
    payload text,state text,author_id integer,reviewer_id integer,created_at text DEFAULT CURRENT_TIMESTAMP,
    updated_at text DEFAULT CURRENT_TIMESTAMP,PRIMARY KEY(surface,locale,guide_key,revision));
CREATE UNIQUE INDEX clubora.help_library_live ON help_library(surface,locale,guide_key) WHERE state='published';
CREATE UNIQUE INDEX clubora.help_library_edit ON help_library(surface,locale,guide_key) WHERE state IN ('draft','pending','approved');
SQL);
        $this->mock(\App\ClubUnio\Services\PlatformWikiReader::class)->shouldReceive('fetch')->andReturn([]);
        foreach (['de','en'] as $locale) {
            $guide = trans('support-web-guides.login', locale: $locale);
            $guide['title'] = "Library baseline $locale";
            $db->table('clubora.help_library')->insert([
                'surface'=>'web','locale'=>$locale,'guide_key'=>'login','revision'=>1,'position'=>1,
                'payload'=>json_encode($guide, JSON_THROW_ON_ERROR),'state'=>'published',
            ]);
        }
        $params = ['library_lang'=>'de','library_surface'=>'web','guide_key'=>'login'];
        $editor = $url.'&'.http_build_query($params);
        $post = fn($step,$revision,$input=[]) => $this->post($url, [
            'operation'=>'help_library','step'=>$step,'revision'=>$revision,
        ] + $params + $input);
        $articles = fn($locale='de',$search=null) => app(\App\ClubUnio\Services\SupportKnowledge::class)
            ->articles($locale,'web',$search);
        $draft = [
            'title'=>'Revised login instructions','intro'=>'<b>Private draft</b>',
            'steps'=>[
                ['title'=>'Open','body'=>'Open the login page.'],
                ['title'=>'Authenticate','body'=>'Use your registered passkey.'],
                ['title'=>'Confirm','body'=>'Check your account name.'],
            ],
            'notes'=>"First note\nSecond note",
        ];
        $this->get($editor)->assertOk()->assertSee('help_library')->assertSee('Library baseline de');
        $post('save',1,$draft)->assertRedirect();
        $post('save',1,$draft)->assertStatus(409);
        $this->get($editor)->assertOk()->assertSee($draft['intro'])->assertDontSee($draft['intro'],false);
        $post('submit',2)->assertRedirect();
        $post('approve',2)->assertForbidden();
        $this->assertSame('Library baseline de',$articles()['login']['title']);
        $this->assertSame([],$articles('de',$draft['title']));
        $this->wikiSession(2);
        $post('approve',2)->assertRedirect();
        $this->assertSame('Library baseline de',$articles()['login']['title']);
        $post('publish',2)->assertRedirect();
        $live = $articles('de','Second note')['login'];
        $this->assertSame($draft['title'],$live['title']);
        $this->assertStringContainsString($draft['intro'],$live['body']);
        $this->assertSame($draft['steps'],$live['steps']);
        $this->assertSame(['First note','Second note'],$live['notes']);
        $post('withdraw',2)->assertRedirect();
        $this->assertArrayNotHasKey('login',$articles());
        $this->assertSame('Library baseline en',$articles('en')['login']['title']);
    }

    public function test_editor_is_private_localized_and_recovers_conflicting_text(): void
    {
        $url = $this->wikiSession();
        $page = ['title'=>'Draft', 'body'=>'Existing'];
        $version = hash('sha256', "Draft\0Existing");
        $reader = $this->mock(\App\ClubUnio\Services\PlatformWikiReader::class);
        $reader->shouldReceive('fetch')->once()->with('dev','en','test-subject')->andReturn(['club_staff'=>$page]);
        $editor = $this->mock(\App\ClubUnio\Services\PlatformWikiEditor::class);
        $editor->shouldReceive('available')->once()->with('dev')->andReturn(true);
        $this->get($url.'&wiki_locale=en')->assertOk()->assertSee('wiki_draft')->assertSee($version)->assertSee('Englisch');
        $draft = ['scope'=>'club_staff','locale'=>'en','version'=>$version,'title'=>'New','body'=>"<b>draft</b>\nText"];
        $input = ['operation'=>'wiki_draft','published'=>1,'body'=>"<b>draft</b>\r\nText"] + $draft;
        $editor->shouldReceive('save')->times(3)->with('dev','test-subject',\Mockery::on(fn($d)=>$d == $draft))
            ->andReturn('saved','conflict','failed');
        $this->post($url,$input)->assertRedirect($url.'&wiki_locale=en')->assertSessionHas('wiki_saved','club_staff');
        foreach ([409,503] as $code) {
            $response = $this->post($url,$input)->assertStatus($code)->assertSee('<b>draft</b>')
                ->assertDontSee('<b>draft</b>',false)->assertDontSee('wiki_draft');
            $this->assertTrue($response->headers->hasCacheControlDirective('no-store'));
        }
        $this->postJson($url,$input)->assertForbidden();
        $this->post($url,['scope'=>'public']+$input)->assertSessionHasErrors('scope');
        $this->post($url,['version'=>'bad']+$input)->assertSessionHasErrors('version');
        config(['clubunio-platform-oidc.subjects'=>[]]);
        $this->post($url,$input)->assertForbidden();
    }

    public function test_live_wiki_requires_active_mfa_bound_platform_identity_and_is_web_only(): void
    {
        $url = $this->wikiSession();
        $db = DB::connection('clubunio');
        $reader = $this->mock(\App\ClubUnio\Services\PlatformWikiReader::class);
        $reader->shouldReceive('fetch')->twice()->with('dev', 'de', 'test-subject')->andReturn(
            ['platform'=>['title'=>'Wiki preview', 'body'=>'<b>internal</b>']], []);
        $this->get($url)->assertOk()->assertSee('Wiki preview')->assertSee('<b>internal</b>')
            ->assertDontSee('<b>internal</b>', false)->assertSee('Synthetic knowledge');
        $this->get($url)->assertOk()->assertSee('Wiki-Vorschau ist nicht verfügbar')->assertSee('Synthetic knowledge');
        $this->getJson($url)->assertOk()->assertJsonMissingPath('data.wikiDrafts');
        config(['clubunio-platform-oidc.subjects'=>['wrong'=>2]]);
        $this->get($url)->assertOk()->assertDontSee('Frappe Wiki');
        config(['clubunio-platform-oidc.subjects'=>['test-subject'=>1]]);
        $db->table('clubora.platform_admins')->update(['active'=>false]);
        $this->get($url)->assertForbidden();
        $db->table('clubora.platform_admins')->update(['active'=>true]);
        $this->withSession(['platform.oidc.expires'=>time()-1])->get($url)->assertRedirect();
    }

    public function test_dashboard_only_loads_for_platform_web_administrators(): void
    {
        $url = '/platform/support?tab=dashboard';
        $this->app->bind(PlatformSupportMetrics::class, function () {
            $this->fail('Unrelated requests must not load platform metrics.');
        });
        $this->get($url)->assertRedirect(route('clubunio.platform.login'));
        $this->actingAs(Account::findOrFail(2), 'clubunio')->get($url)->assertForbidden();
        $this->actingAs(Account::findOrFail(1), 'clubunio');
        $this->get('/platform/support')->assertOk()->assertSee('tab=dashboard')->assertDontSee('sp-metrics-heading');
        $this->getJson($url)->assertOk()->assertJsonMissingPath('data.metrics');
    }

    public function test_dashboard_lists_only_escalations_and_handles_missing_provider_and_empty_queue(): void
    {
        Http::preventStrayRequests();
        $db = DB::connection('clubunio');
        $db->table('clubora.support_tickets')->where('id', self::PLATFORM)->update(['subject' => '<script>demo</script>']);
        $this->actingAs(Account::findOrFail(1), 'clubunio');
        $response = $this->get('/platform/support?tab=dashboard')->assertOk()
            ->assertSee('Support der Plattform')->assertSee('ERPNext-Daten fehlen teilweise')
            ->assertSee('Priorität unbekannt')->assertSee('Kein SLA-Wert')->assertSee('Synthetic club')
            ->assertSee('ticket='.self::PLATFORM.'#ticket-detail', false)
            ->assertSee('<script>demo</script>')->assertDontSee('<script>demo</script>', false)
            ->assertDontSee('Synthetic club-only ticket')->assertDontSee('Synthetic technical details')
            ->assertDontSee('Synthetic knowledge')->assertDontSee('support_metrics.');
        $this->assertTrue($response->headers->hasCacheControlDirective('no-store'));
        $db->table('clubora.support_tickets')->where('id', self::PLATFORM)->delete();
        $db->table('clubora.accounts')->where('id', 1)->update(['preferred_locale' => 'en']);
        $this->actingAs(Account::findOrFail(1), 'clubunio')->get('/platform/support?tab=dashboard')->assertOk()
            ->assertSee('No escalated tickets yet')->assertSee('P1 · Critical')->assertSee('24 hr')
            ->assertSee('08:00–12:00')->assertDontSee('support_metrics.')->assertDontSee('Synthetic club');
        Http::assertNothingSent();
    }

    public function test_dashboard_renders_service_targets_local_times_and_case_controls_in_both_languages(): void
    {
        $metrics = app(PlatformSupportMetrics::class)->dashboard();
        $date = CarbonImmutable::parse('2026-12-28 10:30:00', 'Europe/Zurich');
        $metrics['rows'][0] = array_replace($metrics['rows'][0], [
            'erp_status' => 'Hold', 'priority' => 'CU-P1', 'issue_type' => 'CU-S11-FEATURE',
            'sla' => 'met', 'due_at' => $date, 'responded_at' => $date->subMinutes(15),
        ]);
        $metrics['types'] = ['CU-S11-FEATURE' => 1];
        $metrics['avg_response_minutes'] = 105;
        $metrics['avg_transfer_minutes'] = 0;
        $metrics['counts']['critical'] = $metrics['counts']['met'] = $metrics['counts']['on_hold']
            = $metrics['counts']['feature_requests'] = 1;
        $metrics['partial'] = false;
        $metrics['truncated'] = true;
        foreach (['de' => ['Pausiert','Erweiterungswunsch','1 Std. 45 Min.','0 Min.','1 von 1','höchstens 100'],
                  'en' => ['On hold','Feature request','1 hr 45 min','0 min','1 of 1','up to 100']] as $locale => $expected) {
            app()->setLocale($locale);
            $view = $this->view('clubunio.support.platform-dashboard', compact('metrics'));
            foreach ($expected as $label) $view->assertSee($label);
            $view->assertSee('sm-hold')->assertSee('sm-critical')->assertSee('sm-feature')
                ->assertSee('10:30')->assertSee('10:15')->assertDontSee('support_metrics.');
        }
    }
}
