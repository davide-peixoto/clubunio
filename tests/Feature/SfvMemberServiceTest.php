<?php

namespace Tests\Feature;

use App\ClubUnio\Models\{Account, Member, Tenant};
use App\ClubUnio\Services\SfvMemberService;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SfvMemberServiceTest extends TestCase
{
    private function service(array $settings = []): SfvMemberService
    {
        return new class($settings) extends SfvMemberService {
            public int $authorizations = 0;
            public function __construct(private array $settings) {}
            protected function authorizeMember(Account $actor, Tenant $tenant, int $id): Member
            {
                $this->authorizations++;
                return (new Member)->forceFill(['sfv_person_id' => '123']);
            }
            protected function setting(Tenant $tenant, string $key, string $default = ''): string
            {
                return $this->settings[$key] ?? ['SFV_APPLICATION_KEY' => 'synthetic-key', 'SFV_APPLICATION_PASS' => 'synthetic-pass', 'SFV_CLUB_ID' => '321'][$key] ?? $default;
            }
        };
    }

    public function test_person_id_resolves_distinct_player_id_and_rechecks_access(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            '*/api/token' => Http::response('"synthetic-token"'),
            '*/api/club/321/players' => Http::response([['personId' => 123, 'playerId' => 987, 'qualificationTypeText' => '<script>fixture</script>']]),
            '*/api/club/321/picture/987' => Http::response('', 204),
        ]);
        $service=$this->service();$result=$service->read(new Account, new Tenant, 1, true);
        $this->assertTrue($result['found']);$this->assertNull($result['photo']);$this->assertSame(2,$service->authorizations);
        Http::assertSent(fn ($r) => str_ends_with($r->url(),'/picture/987'));
        Http::assertNotSent(fn ($r) => str_ends_with($r->url(),'/picture/123'));
        foreach (['de','en'] as $locale) {
            app()->setLocale($locale);
            $html=view('clubunio.members.sfv',['details'=>$result,'memberId'=>1])->render();
            $this->assertStringNotContainsString('<script>', $html);
            $this->assertStringNotContainsString('association.', $html);
        }
    }

    public function test_duplicate_or_absent_person_is_not_resolved(): void
    {
        $row=['personId'=>123,'playerId'=>987];
        $this->assertNull(SfvMemberService::resolvePlayer([$row,$row],'123'));
        $this->assertNull(SfvMemberService::resolvePlayer([$row],'124'));
        $this->assertNull(SfvMemberService::resolvePlayer([['personId'=>123,'playerId'=>'../other']],'123'));
    }

    public function test_non_allowlisted_host_never_receives_credentials(): void
    {
        Http::preventStrayRequests();Http::fake();
        try {$this->service(['SFV_API_BASE_URL'=>'https://example.invalid'])->read(new Account,new Tenant,1);$this->fail();}
        catch (\Illuminate\Validation\ValidationException $e) {$this->assertStringNotContainsString('synthetic-pass',$e->getMessage());}
        Http::assertNothingSent();
    }

    public function test_photo_rejects_active_content_and_accepts_a_synthetic_png(): void
    {
        $png='iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+a1ZkAAAAASUVORK5CYII=';
        $this->assertSame('image/png',SfvMemberService::decodePhoto($png)['mime']);
        $this->assertNull(SfvMemberService::decodePhoto(null));
        $this->expectException(\RuntimeException::class);SfvMemberService::decodePhoto(base64_encode('<svg onload="alert(1)"></svg>'));
    }
}
