<?php

namespace Tests\Feature;

use App\ClubUnio\Http\RegistrationAppReturnController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class RegistrationAppReturnTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['clubunio-verein-oidc.origin'=>'https://club.test', 'clubunio-languages.enabled'=>['de'=>'Deutsch','en'=>'English'],
            'clubunio-registration-onboarding.app_return_scheme'=>'com-my-clubunio-core-event']);
    }

    private function link(string $locale = 'en'): string
    {
        return 'https://club.test'.URL::temporarySignedRoute('clubunio.registration.app-return',now()->addDay(),['locale'=>$locale,'club'=>3],absolute:false);
    }

    public function test_signed_return_renders_localised_navigation_without_a_login_or_identity_token(): void
    {
        foreach (['de','en'] as $locale) {
            $r=app(RegistrationAppReturnController::class)(Request::create($this->link($locale)));
            $html=$r->getContent();
            $this->assertSame(200,$r->getStatusCode());
            $this->assertStringContainsString(trans('identity_registration.return_open',[],$locale),$html);
            $this->assertStringContainsString('com-my-clubunio-core-event://registration?origin=https%3A%2F%2Fclub.test&amp;club=3',$html);
            $this->assertStringNotContainsString('return_secret',$html);
            $this->assertStringContainsString('no-store',$r->headers->get('Cache-Control'));
            $this->assertSame('no-referrer',$r->headers->get('Referrer-Policy'));
            $this->assertStringContainsString("frame-ancestors 'none'",$r->headers->get('Content-Security-Policy'));
        }
    }

    public function test_modified_expired_and_cross_environment_links_fail_closed(): void
    {
        foreach ([$this->link().'&next=https://evil.invalid',str_replace('club=3','club=4',$this->link()),str_replace('club.test','other.test',$this->link())] as $link) {
            try {app(RegistrationAppReturnController::class)(Request::create($link));$this->fail('Invalid link accepted');}
            catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {$this->assertContains($e->getStatusCode(),[403,404]);}
        }
        $link=$this->link();$this->travel(2)->days();
        try {app(RegistrationAppReturnController::class)(Request::create($link));$this->fail('Expired link accepted');}
        catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {$this->assertSame(403,$e->getStatusCode());}
    }

    public function test_bare_approved_callback_only_navigates_and_preserves_pending_login(): void
    {
        config(['clubunio-verein-oidc.automatic_identity_tenant_ids'=>[3],'session.driver'=>'array']);
        $session=app('session')->driver('array');$session->put('clubunio.oidc.pending',['marker'=>'retained']);
        $request=Request::create('https://club.test/vereinslogin/oidc/callback');
        $request->setRouteResolver(fn ()=>(new \Illuminate\Routing\Route('GET','/',fn()=>null))->name('clubunio.verein.oidc.callback'));
        $request->setLaravelSession($session);$request->headers->set('Accept-Language','en');
        $response=app(\App\ClubUnio\Http\PlatformOidcController::class)->callback($request,app(\App\ClubUnio\Services\PlatformAdministrationService::class));
        $target=Request::create($response->getTargetUrl());
        $this->assertTrue($target->hasValidRelativeSignature());
        $this->assertSame('/app/registration/return',$target->getPathInfo());
        $this->assertSame('3',$target->query('club'));$this->assertSame('en',$target->query('locale'));
        $this->assertSame(['marker'=>'retained'],$session->get('clubunio.oidc.pending'));
    }
}
