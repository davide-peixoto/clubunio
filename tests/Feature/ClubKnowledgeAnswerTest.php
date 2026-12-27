<?php

namespace Tests\Feature;

use App\ClubUnio\Services\{ClubKnowledge, ClubKnowledgeAnswer, SupportWikiReleases};
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

final class ClubKnowledgeAnswerTest extends TestCase
{
    private object $knowledge;
    private object $wiki;
    private ClubKnowledgeAnswer $assistant;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Http::fake();
        $this->knowledge = new class {
            public array $articles = [];
            public array $queries = [];
            public function published(int $club, string $locale): Collection
            {
                $this->queries[] = [$club, $locale];
                return collect($this->articles);
            }
        };
        $this->wiki = new class {
            public ?object $article = null;
            public array $queries = [];
            public function visible(int $club, string $locale, ?string $search): ?object
            {
                $this->queries[] = [$club, $locale, $search];
                return $this->article;
            }
        };
        $this->app->instance(ClubKnowledge::class, $this->knowledge);
        $this->app->instance(SupportWikiReleases::class, $this->wiki);
        $this->assistant = new ClubKnowledgeAnswer();
    }

    public function test_unauthorized_requests_never_query_either_source(): void
    {
        foreach ([[null,true,false,'de'],[4,false,false,'de'],[4,true,true,'de'],[4,true,false,'it']] as $scope) {
            $this->assertNull($this->assistant->answer('Internal note', ...$scope));
        }
        $this->assertSame([], $this->knowledge->queries);
        $this->assertSame([], $this->wiki->queries);
        Http::assertNothingSent();
    }

    public function test_published_source_is_scoped_and_withdrawal_is_immediate(): void
    {
        config(['clubunio-platform-oidc.client'=>'clubunio-platform-dev','clubunio-platform-oidc.origin'=>'https://dev.clubunio.ch']);
        $base = ['tenant_id'=>4, 'locale'=>'de', 'id'=>(string) Str::uuid(), 'revision'=>1,
            'title'=>'Ein Ticket der Geschäftsstelle zuweisen','body'=>'<b>Test</b>', 'category'=>'Vereinstickets'];
        foreach ([['tenant_id'=>3],['locale'=>'en'],['revision'=>0],['id'=>'broken']] as $change) {
            $this->knowledge->articles[] = (object) ($change + $base);
        }
        $ask = fn() => $this->assistant->answer('Wie weise ich ein Ticket zu?', 4, true, false, 'de');
        $this->assertNull($ask());
        $this->knowledge->articles[] = (object) $base;
        $this->assertSame(['text'=>$base['body'], 'source'=>null,
            'article'=>['id'=>'kb-'.$base['id'], 'title'=>$base['title'].' · v1', 'revision'=>1], 'ai'=>false], $ask());
        $this->knowledge->articles[] = (object) (['id'=>(string) Str::uuid(), 'body'=>'Alternate'] + $base);
        $this->assertNull($ask());
        $this->knowledge->articles = [];
        $this->assertNull($ask());
        $this->assertSame(array_fill(0,4,[4,'de']),$this->knowledge->queries);
        $this->assertSame(array_fill(0,4,[4,'de',null]),$this->wiki->queries);
        Http::assertNothingSent();
    }

    public function test_english_queries_and_wiki_citations_do_not_send_text_to_a_provider(): void
    {
        config(['clubunio-platform-oidc.client'=>'clubunio-platform-stage','clubunio-platform-oidc.origin'=>'https://stage.clubunio.com']);
        $this->knowledge->articles[] = (object) ['id'=>(string) Str::uuid(),'revision'=>2,'tenant_id'=>3,
            'locale'=>'en','title'=>'Add an internal note to a club ticket','body'=>'Private note guide','category'=>'Club tickets'];
        $this->wiki->article = (object) ['title'=>'Escalate a club ticket to ClubUnio support','body'=>'Escalation steps'];
        $ask = fn($q) => $this->assistant->answer($q, 3, true, false, 'en');
        $this->assertSame('Private note guide',$ask('How do I add internal notes?')['text']);
        $this->assertSame(2,$ask('How do I add internal notes?')['article']['revision']);
        $this->assertSame('wiki-en',$ask('How can I escalate a ticket?')['article']['id']);
        $this->assertNull($ask('ticket'));
        $this->assertNull($ask('Who owns the clubhouse?'));
        $this->assertNull($this->assistant->answer('How can I escalate a ticket?', 4, true, false, 'en'));
        config(['clubunio-platform-oidc.client'=>'clubunio-platform-prod']);
        $this->assertNull($ask('How can I escalate a ticket?'));
        config(['clubunio-platform-oidc.client'=>'clubunio-platform-stage']);
        $this->wiki->article = null;
        $this->assertNull($ask('How can I escalate a ticket?'));
        Http::assertNothingSent();
    }
}
