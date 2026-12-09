<?php

namespace Tests\Feature;

use App\ClubUnio\Models\{Account, Tenant};
use App\ClubUnio\Services\EventCheckinService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Run the existing check-in contract again with the club's eligibility opt-in. */
class EventEligibilityCheckinTest extends EventCheckinTest
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['clubunio-event-eligibility.enabled' => true, 'clubunio-event-eligibility.tenant_ids' => [1]]);
        DB::connection('clubunio')->unprepared(<<<'SQL'
ALTER TABLE clubora.club_events ADD starts_at text;
ALTER TABLE clubora.club_events ADD minimum_age integer;
ALTER TABLE clubora.club_events ADD eligibility_audience text default 'all';
ALTER TABLE clubora.club_events ADD eligibility_configured integer default 0;
ALTER TABLE clubora.members ADD birth_date text;
ALTER TABLE clubora.members ADD exit_date text;
CREATE TABLE clubora.clubhouse_settings(tenant_id integer,timezone text);
CREATE TABLE clubora.teams(id integer primary key,tenant_id integer,active integer default 1);
CREATE TABLE clubora.seasons(id integer primary key,tenant_id integer,active integer default 1,starts_on text,ends_on text);
CREATE TABLE clubora.event_eligibility_targets(tenant_id integer,event_id integer,team_season_id integer);
INSERT INTO clubora.clubhouse_settings VALUES(1,'Europe/Zurich');
INSERT INTO clubora.teams(id,tenant_id) VALUES(7,1);
INSERT INTO clubora.seasons(id,tenant_id) VALUES(3,1);
UPDATE clubora.club_events SET starts_at='2026-11-22 12:00:00';
UPDATE clubora.members SET birth_date='2000-01-01';
SQL);
    }

    private function board(): array
    {
        $card = app(EventCheckinService::class)->configure(Account::findOrFail(1), Tenant::findOrFail(1), 10,
            ['Enabled' => true, 'Revision' => 0, 'OpensAt' => '2026-11-22T11:00:00Z', 'ClosesAt' => '2026-11-22T13:00:00Z']);
        return [$card, basename(parse_url($card['Url'], PHP_URL_PATH))];
    }
    private function confirmation(array $card): array
    {
        return ['MemberID' => 44, 'Confirmation' => true, 'TokenRevision' => $card['TokenRevision'], 'EventRevision' => $card['Revision']];
    }
    private function rejectsConfirmation(array $card, string $token): void
    {
        try {
            app(EventCheckinService::class)->confirm(Account::findOrFail(2), Tenant::findOrFail(1), $token, $this->confirmation($card));
            $this->fail('Ineligible check-in accepted');
        } catch (ValidationException $error) {
            $this->assertArrayHasKey('eligibility', $error->errors());
        }
        $this->assertSame(0, DB::connection('clubunio')->table('clubora.event_checkins')->count());
    }
    public function test_explicit_team_invitation_is_supported_without_a_team_assignment(): void
    {
        // The opt-in replaces the old invitation exception with an exclusive audience.
        $db = DB::connection('clubunio');
        $db->table('clubora.club_events')->where('id', 10)->update(['team_id' => 7, 'eligibility_configured' => 1, 'eligibility_audience' => 'teams']);
        $db->table('clubora.event_guests')->insert(['id' => 1, 'tenant_id' => 1, 'member_id' => 44, 'club_event_id' => 10, 'active' => 1]);
        [$card, $token] = $this->board();
        $this->assertSame([], app(EventCheckinService::class)->show(Account::findOrFail(2), Tenant::findOrFail(1), $token)['Members']);
        $this->rejectsConfirmation($card, $token);
    }
    public function test_age_is_rechecked_at_post_even_when_preview_was_eligible_and_no_birthday_is_exposed(): void
    {
        $db = DB::connection('clubunio');
        $db->table('clubora.club_events')->where('id', 10)->update(['minimum_age' => 18, 'eligibility_configured' => 1]);
        [$card, $token] = $this->board();
        $preview = app(EventCheckinService::class)->show(Account::findOrFail(2), Tenant::findOrFail(1), $token);
        $this->assertCount(1, $preview['Members']);
        $this->assertStringContainsString('18', $preview['Event']['EligibilityHint']);
        $this->assertStringNotContainsString('birth_date', json_encode($preview));
        $this->assertStringNotContainsString('2000-01-01', json_encode($preview));
        $db->table('clubora.members')->where('id', 44)->update(['birth_date' => '2010-01-01']);
        $blocked = app(EventCheckinService::class)->show(Account::findOrFail(2), Tenant::findOrFail(1), $token);
        $this->assertSame([], $blocked['Members']);
        $this->assertNotSame('', $blocked['EligibilityNotice']);
        $this->assertStringNotContainsString('2010-01-01', json_encode($blocked));
        $this->rejectsConfirmation($card, $token);
    }
    public function test_multi_target_membership_is_rechecked_at_confirmation(): void
    {
        $db = DB::connection('clubunio');
        $db->table('clubora.club_events')->where('id', 10)->update(['eligibility_audience' => 'teams', 'eligibility_configured' => 1]);
        $db->table('clubora.team_seasons')->insert(['id' => 5, 'tenant_id' => 1, 'team_id' => 7, 'season_id' => 3, 'active' => 1]);
        $db->table('clubora.event_eligibility_targets')->insert(['tenant_id' => 1, 'event_id' => 10, 'team_season_id' => 5]);
        $db->table('clubora.team_staff')->insert(['id' => 1, 'tenant_id' => 1, 'team_season_id' => 5, 'member_id' => 44, 'active' => 1]);
        [$card, $token] = $this->board();
        $this->assertCount(1, app(EventCheckinService::class)->show(Account::findOrFail(2), Tenant::findOrFail(1), $token)['Members']);
        $db->table('clubora.team_staff')->update(['active' => 0]);
        $this->rejectsConfirmation($card, $token);
    }
}
