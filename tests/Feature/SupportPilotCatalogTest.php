<?php

namespace Tests\Feature;

use App\ClubUnio\Services\SupportAccess;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class SupportPilotCatalogTest extends TestCase
{
    public function test_manual_reply_templates_have_the_same_placeholders_in_every_language(): void
    {
        $replies = json_decode(file_get_contents(base_path('deploy/owner-support-pilot/replies.json')),
            true, 16, JSON_THROW_ON_ERROR);
        $expected = [
            'received' => ['next_step', 'topic', 'update_at'],
            'clarify' => ['question', 'topic'],
            'progress' => ['finding', 'next_step', 'topic', 'update_at'],
            'resolution' => ['solution', 'topic'],
        ];
        $this->assertEqualsCanonicalizing(array_keys($expected), array_keys($replies));
        foreach ($expected as $key => $fields) {
            $this->assertEqualsCanonicalizing(array_keys(config('clubunio-languages.enabled')), array_keys($replies[$key]));
            foreach ($replies[$key] as $text) {
                preg_match_all('/\{([a-z_]+)\}/', $text, $found);
                $this->assertEqualsCanonicalizing($fields, $found[1]);
            }
        }
    }

    public function test_pilot_articles_stay_within_their_language_tenant_and_role(): void
    {
        $catalog = json_decode(file_get_contents(base_path('deploy/owner-support-pilot/articles.json')),
            true, 16, JSON_THROW_ON_ERROR);
        $languages = array_keys(config('clubunio-languages.enabled'));
        $scopes = ['owner_issue_reply' => 'platform', 'club_escalation' => 'club_staff'];
        $this->assertCount(count($scopes) * count($languages), $catalog);
        config(['database.connections.clubunio' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']]);
        DB::purge('clubunio');
        $db = DB::connection('clubunio');
        $db->unprepared("ATTACH DATABASE ':memory:' AS clubora;
            CREATE TABLE clubora.support_articles (id integer primary key, tenant_id integer,
                audience text, locale text, published integer, title text, body text)");
        $access = app(SupportAccess::class);
        foreach ($languages as $locale) {
            foreach ($scopes as $key => $audience) {
                $item = collect($catalog)->whereStrict('locale', $locale)->whereStrict('key', $key)->sole();
                $this->assertSame($audience, $item['audience']);
                $this->assertNotEmpty(trim($item['title']));
                $this->assertNotEmpty(trim($item['body']));
                $this->assertLessThanOrEqual(160, mb_strlen($item['title']));
                $this->assertLessThanOrEqual(10000, mb_strlen($item['body']));
                $platform = $audience === 'platform';
                $tenant = $platform ? null : 101;
                $id = $db->table('clubora.support_articles')->insertGetId([
                    'tenant_id' => $tenant, 'title' => $item['title'], 'body' => $item['body'],
                    'audience' => $audience, 'locale' => $locale, 'published' => false,
                ]);
                $this->assertFalse($access->articles($tenant, !$platform, $platform, $locale)->where('id', $id)->exists());
                $db->table('clubora.support_articles')->where('id', $id)->update(['published' => true]);
                foreach ($languages as $language) {
                    foreach ([[null, false, false, false], [null, false, true, $platform],
                              [101, false, false, false], [101, true, false, !$platform], [102, true, false, false]]
                             as [$club, $staff, $owner, $allowed]) {
                        $this->assertSame($allowed && $locale === $language,
                            $access->articles($club, $staff, $owner, $language)->where('id', $id)->exists());
                    }
                }
            }
        }
    }
}
