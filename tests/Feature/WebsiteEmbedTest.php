<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class WebsiteEmbedTest extends TestCase
{
    private const KEY = 'e1b1e1b1e1b1e1b1e1b1e1b1e1b1e1b1';
    private const PATH = '/api/v1/website-embeds/'.self::KEY;
    private const ORIGIN = 'https://club.example';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'app.key' => 'base64:'.base64_encode(str_repeat('w', 32)),
            'cache.default' => 'array',
            'database.connections.clubunio' => ['driver' => 'sqlite', 'database' => ':memory:'],
            'clubunio-website-embeds.enabled' => true,
            'clubunio-website-embeds.publications' => [
                self::KEY => ['tenant_id' => 1, 'feed' => 'fixtures', 'frame_origins' => [self::ORIGIN]],
            ],
        ]);
        $this->freezeTime();
        $db = DB::connection('clubunio');
        $db->statement("ATTACH DATABASE ':memory:' AS clubora");
        $db->statement('CREATE TABLE clubora.tenants (id INTEGER, slug TEXT, active BOOLEAN, facility_planning_mode TEXT)');
        $db->statement('CREATE TABLE clubora.competitions (id INTEGER, tenant_id INTEGER, active BOOLEAN, show_on_signage BOOLEAN, plays_on TEXT, starts_at TEXT, host_name TEXT, guest_name TEXT, field_id INTEGER)');
        $db->statement('CREATE TABLE clubora.training_options (id INTEGER, tenant_id INTEGER, name TEXT, category TEXT, active BOOLEAN)');
        $db->statement('CREATE TABLE clubora.tenant_settings (tenant_id INTEGER, area TEXT, key TEXT, enabled BOOLEAN, encrypted_value TEXT)');
        $db->statement('CREATE TABLE clubora.club_events (id INTEGER, tenant_id INTEGER, name TEXT, active BOOLEAN, starts_at TEXT)');
        $db->statement('CREATE TABLE clubora.seasons (id INTEGER, tenant_id INTEGER, name TEXT, legacy_id INTEGER, active BOOLEAN)');
        $db->statement('CREATE TABLE clubora.teams (id INTEGER, tenant_id INTEGER, name TEXT, active BOOLEAN)');
        $db->statement('CREATE TABLE clubora.team_seasons (id INTEGER, tenant_id INTEGER, season_id INTEGER, team_id INTEGER, active BOOLEAN)');
        $db->statement('CREATE TABLE clubora.training_slots (id INTEGER, tenant_id INTEGER, active BOOLEAN, website_visible BOOLEAN, team_season_id INTEGER, field_id INTEGER, weekday_id INTEGER, period_id INTEGER, starts_at TEXT, ends_at TEXT)');
        $db->statement('CREATE TABLE clubora.field_availabilities (id INTEGER, tenant_id INTEGER, active BOOLEAN, field_id INTEGER, status_id INTEGER)');
        $db->statement('CREATE TABLE clubora.facility_statuses (id INTEGER, tenant_id INTEGER, name TEXT, active BOOLEAN)');
        $db->table('clubora.tenants')->insert(['id' => 1, 'slug' => 'website-test', 'active' => true, 'facility_planning_mode' => 'neutral']);
    }

    public function test_public_feed_exposes_only_bound_visible_fixtures_with_escaped_markup(): void
    {
        $base = [
            'tenant_id' => 1, 'active' => true, 'show_on_signage' => true, 'plays_on' => now('Europe/Zurich')->toDateString(),
            'starts_at' => '14:00:00', 'guest_name' => 'Visitors', 'field_id' => 101,
        ];
        $db = DB::connection('clubunio');
        $db->table('clubora.training_options')->insert(['id' => 101, 'tenant_id' => 2, 'name' => 'Other tenant field']);
        $db->table('clubora.competitions')->insert([
            array_merge($base, ['id' => 1, 'host_name' => '<script>alert(1)</script>']),
            array_merge($base, ['id' => 2, 'host_name' => 'Private fixture', 'show_on_signage' => false]),
            array_merge($base, ['id' => 3, 'host_name' => 'Other tenant fixture', 'tenant_id' => 2]),
        ]);

        $response = $this->get(self::PATH.'/en')
            ->assertOk()
            ->assertSee('Fixtures')
            ->assertSee('<script>alert(1)</script>')
            ->assertDontSee('<script>alert(1)</script>', false)
            ->assertDontSee('Private fixture')
            ->assertDontSee('Other tenant fixture')
            ->assertDontSee('Other tenant field')
            ->assertHeader('Cache-Control', 'no-store, private');

        $this->assertStringContainsString('frame-ancestors '.self::ORIGIN, $response->headers->get('Content-Security-Policy'));

        $this->get(self::PATH.'?tenant_id=2')->assertNotFound();
        $this->get(self::PATH.'/de')->assertOk()->assertSee('Spielplan');
        $this->post(self::PATH)->assertStatus(405);
    }

    public function test_empty_disabled_rejected_and_revoked_publications(): void
    {
        $this->get(self::PATH.'/en')->assertOk()->assertSee('No entries to display.');
        config(['clubunio-website-embeds.enabled' => false]);
        $this->get(self::PATH)->assertNotFound();
        config([
            'clubunio-website-embeds.enabled' => true,
            'clubunio-website-embeds.publications' => [
                self::KEY => ['tenant_id' => 1, 'feed' => 'fixtures', 'frame_origins' => ['https://club.example; script-src *']],
            ],
        ]);
        $this->get(self::PATH)->assertNotFound();

        config(['clubunio-website-embeds.publications' => []]);
        $this->get(self::PATH)->assertNotFound();
    }

    public function test_membership_link_requires_the_existing_registration_release(): void
    {
        config(['clubunio-website-embeds.publications' => [
            self::KEY => ['tenant_id' => 1, 'feed' => 'membership', 'frame_origins' => [self::ORIGIN]],
        ]]);

        $this->get(self::PATH)->assertNotFound();
        DB::connection('clubunio')->table('clubora.tenant_settings')->insert([
            'tenant_id' => 1, 'area' => 'public', 'key' => 'REGISTRATION_PUBLIC_ENABLED',
            'enabled' => true, 'encrypted_value' => Crypt::encryptString('1'),
        ]);
        $this->get(self::PATH)->assertOk()->assertSee('/join/website-test')->assertSee('Mitglied werden');
    }

    public function test_cms_renderer_accepts_only_the_dev_publication_url(): void
    {
        require_once dirname(__DIR__, 2).'/integrations/website-embeds/shared/Embed.php';
        $renderer = \ClubUnio\WebsiteEmbeds\Embed::class;

        $this->assertSame('', $renderer::markup('https://dev.clubunio.ch@attacker.example'.self::PATH, 480, 'de_CH'));
        $this->assertSame('', $renderer::markup('https://dev.clubunio.ch'.self::PATH.'?token=secret', 480, 'de_CH'));
        $html = $renderer::markup('https://dev.clubunio.ch'.self::PATH.'/de', '480" onload="alert(1)', 'de_CH');
        $this->assertStringContainsString('ClubUnio-Einbettung', $html);
        $this->assertStringContainsString('height="480"', $html);
        $this->assertStringNotContainsString('onload', $html);
    }

    public function test_agenda_requires_an_explicit_event_list_within_the_published_tenant(): void
    {
        config(['clubunio-website-embeds.publications' => [
            self::KEY => ['tenant_id' => 1, 'feed' => 'agenda', 'frame_origins' => [self::ORIGIN], 'event_ids' => [1, 3]],
        ]]);
        $date = now()->addDay()->utc()->toDateTimeString();
        DB::connection('clubunio')->table('clubora.club_events')->insert([
            ['id' => 1, 'tenant_id' => 1, 'name' => 'Selected event', 'active' => true, 'starts_at' => $date],
            ['id' => 2, 'tenant_id' => 1, 'name' => 'Unselected event', 'active' => true, 'starts_at' => $date],
            ['id' => 3, 'tenant_id' => 2, 'name' => 'Other club event', 'active' => true, 'starts_at' => $date],
        ]);

        $this->get(self::PATH.'/en')->assertOk()->assertSee('Selected event')
            ->assertDontSee('Unselected event')->assertDontSee('Other club event');
    }

    public function test_team_and_training_feeds_honor_selected_season_team_and_slot_visibility(): void
    {
        $db = DB::connection('clubunio');
        $db->table('clubora.seasons')->insert(['id' => 2, 'tenant_id' => 1, 'name' => 'Current season', 'active' => true]);
        $db->table('clubora.teams')->insert([
            ['id' => 3, 'tenant_id' => 1, 'name' => 'Selected team', 'active' => true],
            ['id' => 4, 'tenant_id' => 1, 'name' => 'Other team', 'active' => true],
        ]);
        $db->table('clubora.team_seasons')->insert([
            ['id' => 5, 'tenant_id' => 1, 'season_id' => 2, 'team_id' => 3, 'active' => true],
            ['id' => 6, 'tenant_id' => 1, 'season_id' => 2, 'team_id' => 4, 'active' => true],
        ]);
        foreach (['SaisonID' => '2', 'SIGNAGE_PERIOD_ID' => '7'] as $key => $value) {
            $db->table('clubora.tenant_settings')->insert([
                'tenant_id' => 1, 'area' => 'general', 'key' => $key, 'enabled' => true,
                'encrypted_value' => Crypt::encryptString($value),
            ]);
        }
        $db->table('clubora.training_options')->insert([
            ['id' => 7, 'tenant_id' => 1, 'name' => 'Winter', 'category' => 'period', 'active' => true],
            ['id' => 8, 'tenant_id' => 1, 'name' => 'Pitch', 'category' => 'field', 'active' => true],
            ['id' => 9, 'tenant_id' => 1, 'name' => 'Monday', 'category' => 'weekday', 'active' => true],
        ]);
        $slot = ['tenant_id' => 1, 'active' => true, 'website_visible' => true, 'team_season_id' => 5,
            'field_id' => 8, 'weekday_id' => 9, 'period_id' => 7, 'starts_at' => '14:00:00', 'ends_at' => '15:00:00'];
        $db->table('clubora.training_slots')->insert([
            ['id' => 10, ...$slot],
            ['id' => 11, ...array_replace($slot, ['website_visible' => false, 'starts_at' => '16:00:00'])],
            ['id' => 12, ...array_replace($slot, ['team_season_id' => 6, 'starts_at' => '17:00:00'])],
        ]);
        $publication = ['tenant_id' => 1, 'feed' => 'teams', 'team_id' => 3, 'frame_origins' => [self::ORIGIN]];
        config(['clubunio-website-embeds.publications' => [self::KEY => $publication]]);
        $this->get(self::PATH.'/en')->assertOk()->assertSee('Selected team')->assertSee('Current season')->assertDontSee('Other team');

        config(['clubunio-website-embeds.publications' => [
            self::KEY => array_replace($publication, ['feed' => 'training-times']),
        ]]);
        $this->get(self::PATH.'/en')->assertOk()->assertSee('Selected team')->assertSee('14:00')->assertSee('Pitch')
            ->assertDontSee('Other team')->assertDontSee('16:00')->assertDontSee('17:00');
    }

    public function test_facility_feed_does_not_expose_a_foreign_tenant_status(): void
    {
        $db = DB::connection('clubunio');
        $db->table('clubora.training_options')->insert(['id' => 8, 'tenant_id' => 1, 'name' => 'Home pitch', 'category' => 'field', 'active' => true]);
        $db->table('clubora.facility_statuses')->insert(['id' => 9, 'tenant_id' => 2, 'name' => 'Foreign status', 'active' => true]);
        $db->table('clubora.field_availabilities')->insert(['id' => 10, 'tenant_id' => 1, 'active' => true, 'field_id' => 8, 'status_id' => 9]);
        config(['clubunio-website-embeds.publications' => [
            self::KEY => ['tenant_id' => 1, 'feed' => 'facility-status', 'frame_origins' => [self::ORIGIN]],
        ]]);

        $this->get(self::PATH.'/en')->assertOk()->assertSee('Home pitch')->assertDontSee('Foreign status');
    }

    public function test_sponsor_logos_are_explicit_and_same_origin_raster_assets(): void
    {
        $publication = ['tenant_id' => 1, 'feed' => 'sponsors', 'frame_origins' => [self::ORIGIN]];
        config(['clubunio-website-embeds.publications' => [
            self::KEY => $publication + ['sponsors' => [
                'Name only', ['name' => 'Sponsor with logo', 'logo' => '/images/sponsors/example.png'],
            ]],
        ]]);

        $response = $this->get(self::PATH.'/en')->assertOk()->assertSee('Name only')->assertSee('Sponsor with logo')
            ->assertSee('src="/images/sponsors/example.png"', false);
        $this->assertStringContainsString("img-src 'self'", $response->headers->get('Content-Security-Policy'));

        foreach (['https://other.example/logo.png', '/images/../hidden.png', '/images/logo.svg', '/private/document.png'] as $unpublished) {
            config(['clubunio-website-embeds.publications' => [
                self::KEY => $publication + ['sponsors' => [['name' => 'Unpublished logo', 'logo' => $unpublished]]],
            ]]);
            $this->get(self::PATH.'/en')->assertNotFound();
        }
    }
}
