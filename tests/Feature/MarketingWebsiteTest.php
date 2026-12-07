<?php

namespace Tests\Feature;

use Tests\TestCase;

final class MarketingWebsiteTest extends TestCase
{
    public function test_public_pages_render_the_requested_language_and_real_contact_without_database_access(): void
    {
        $this->withoutMiddleware();
        \Illuminate\Support\Facades\DB::shouldReceive('connection')->never();
        foreach (['de' => 'Mehr Verein.', 'en' => 'More club life.'] as $locale => $heading) {
            $response = $this->get('/'.$locale);
            $response->assertOk()->assertHeader('Content-Language', $locale)
                ->assertSee('<html lang="'.$locale.'">', false)->assertSee($heading)
                ->assertSee('mailto:info@clubunio.com', false)->assertSee('bexio')->assertSee('SFV / ASF')
                ->assertDontSee('CHF')
                ->assertDontSee('data-price=', false)
                ->assertSee('id="app"', false)
                ->assertSee('/images/marketing/2026-11-24/'.$locale.'/app-chat.png', false)
                ->assertSee('/images/marketing/2026-12-03/'.$locale.'/members.jpg', false)
                ->assertSee('/images/marketing/2026-12-03/'.$locale.'/planning.jpg', false);
            foreach (config('clubunio-marketing.plans') as $plan) {
                $response->assertSee('data-inquiry-plan="'.$plan['key'].'"', false);
            }
        }
    }

    public function test_disabled_language_cannot_be_served(): void
    {
        $this->withoutMiddleware();
        config(['clubunio-languages.enabled' => ['de' => 'Deutsch']]);
        $this->get('/en')->assertNotFound();
    }

    public function test_compact_bilingual_explorer_retains_the_complete_crm_enquiry_contract(): void
    {
        $this->withoutMiddleware();
        foreach (['de', 'en'] as $locale) {
            $response = $this->get('/'.$locale);
            $response->assertOk()
                ->assertSee('class="world-tabs"', false)
                ->assertSee('class="inquiry-disclosure" id="inquiry"', false)
                ->assertSee('class="inquiry-form"', false)
                ->assertSee('/js/clubunio-website-crm.js?v=1', false)
                ->assertSee('action="'.route('clubunio.marketing.inquiry', ['locale' => $locale]).'"', false)
                ->assertSee('https://app.clubunio.com', false);
            foreach (['teams', 'people', 'organisation', 'communication'] as $world) {
                $response->assertSee('id="world-'.$world.'"', false)
                    ->assertSee('aria-labelledby="world-tab-'.$world.'"', false);
            }
            foreach (['request_id', 'plan', 'kind', 'club', 'name', 'email', 'members', 'interests[]', 'message'] as $field) {
                $response->assertSee('name="'.$field.'"', false);
            }
            foreach (explode('|', trans('marketing.inquiry_options', [], $locale)) as $option) {
                $response->assertSee('value="'.e($option).'"', false);
            }
            $response->assertDontSee('Pilotbetrieb')->assertDontSee('in Entwicklung')
                ->assertDontSee('in development')->assertDontSee('pilot phase');
            $this->assertSame(4, substr_count($response->getContent(), 'class="world-panel"'));
            $this->assertSame(1, substr_count($response->getContent(), 'class="inquiry-form"'));
        }
    }

    public function test_server_confirmation_expands_the_enquiry_without_javascript(): void
    {
        $this->withoutMiddleware();
        $this->withSession(['marketing_inquiry_sent' => true])->get('/de')
            ->assertOk()->assertSee('id="inquiry"  open ', false)
            ->assertSee(trans('marketing.inquiry_success', [], 'de'));
    }
    public function test_valid_enquiry_sends_to_clubunio_and_confirms_after_transport_accepts_it(): void
    {
        config([
            'mail.mailers.clubunio_marketing' => ['transport' => 'array', 'host' => 'smtp.example.invalid'],
            'clubunio-marketing.mail_enabled' => true,
            'clubunio-marketing.mail_from' => 'website@example.invalid',
        ]);
        $mailer = \Illuminate\Support\Facades\Mail::mailer('clubunio_marketing');

        $this->post('/en/inquiry', [
            'kind' => 'both', 'club' => 'Demo Club', 'name' => 'Demo Contact',
            'email' => 'contact@example.invalid', 'members' => 300,
            'interests' => ['Signage'],
        ])->assertStatus(303)->assertSessionHas('marketing_inquiry_sent', true);

        $message = $mailer->getSymfonyTransport()->messages()->sole()->getOriginalMessage();
        $this->assertSame('info@clubunio.com', $message->getTo()[0]->getAddress());
        $this->assertSame('contact@example.invalid', $message->getReplyTo()[0]->getAddress());
        $this->assertStringContainsString('Signage', $message->getTextBody());
    }
}
