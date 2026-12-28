<?php

namespace Tests\Feature;

use Tests\TestCase;

final class MarketingWebsiteTest extends TestCase
{
    public function test_public_pages_render_the_requested_language_and_real_contact_without_database_access(): void
    {
        $this->withoutMiddleware();
        \Illuminate\Support\Facades\DB::shouldReceive('connection')->never();
        foreach (['de' => 'Mehr Zeit für das,', 'en' => 'More time for what'] as $locale => $heading) {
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
            $response->assertSee('select name="plan"', false)
                ->assertSee(trans('marketing.up_to', ['count' => '50'], $locale))
                ->assertSee(trans('marketing.club_offer_included', [], $locale))
                ->assertSee(trans('marketing.club_offer_limits', [], $locale))
                ->assertSee(trans('marketing.inquiry_plan_note', [], $locale));
            foreach (config('clubunio-marketing.plans') as $plan) {
                $this->assertArrayNotHasKey('price', $plan);
            }
        }
    }

    public function test_disabled_language_cannot_be_served(): void
    {
        $this->withoutMiddleware();
        config(['clubunio-languages.enabled' => ['de' => 'Deutsch']]);
        $this->get('/en')->assertNotFound();
    }

    public function test_refresh_uses_real_local_images_and_documents_erp_and_website_scope_in_both_languages(): void
    {
        $this->withoutMiddleware();
        foreach (['de', 'en'] as $locale) {
            $response = $this->get('/'.$locale);
            $response->assertOk()->assertSee('class="product-stage"', false)
                ->assertSee('/images/marketing/2026-12-03/'.$locale.'/dashboard.jpg', false)
                ->assertSee('/images/marketing/clubunio-app-demo.png', false)
                ->assertSee('id="scope"', false)->assertSee('id="security"', false)
                ->assertSee(trans('marketing.club_scope_erp_title', [], $locale))
                ->assertSee(trans('marketing.club_scope_website_title', [], $locale))
                ->assertSee('WordPress')->assertSee('Joomla')->assertSee('TYPO3')
                ->assertSee(trans('marketing.club_people_body', [], $locale))
                ->assertSee(trans('marketing.club_scope_erp_intro', [], $locale))
                ->assertSee(trans('marketing.security_data_text', [], $locale))
                ->assertSee('id="online-payments"', false)
                ->assertSee('TWINT')->assertSee('Stripe · SumUp · Worldline Saferpay')
                ->assertSee(trans('marketing.club_payments_title', [], $locale))
                ->assertSee(trans('marketing.club_payments_text', [], $locale))
                ->assertSee(trans('marketing.club_payments_providers', [], $locale))
                ->assertSee(trans('marketing.club_payments_options', [], $locale))
                ->assertSee('Payrexx')->assertSee('RaiseNow')
                ->assertSee('Stripe · SumUp · Worldline Saferpay · Payrexx · RaiseNow')
                ->assertDontSee('Sponsorenläufe')->assertDontSee('sponsored runs')
                ->assertDontSee('für Spenden')->assertDontSee('fundraising needs')
                ->assertSee(trans('marketing.club_assistant_text', [], $locale))
                ->assertSee(trans('marketing.club_login_title', [], $locale))
                ->assertSee(trans('marketing.club_login_text', [], $locale))
                ->assertSee(trans('marketing.club_support_title', [], $locale))
                ->assertSee(trans('marketing.club_support_text', [], $locale))
                ->assertDontSee('J+S')
                ->assertSee('Cloudflare')->assertDontSee('ERPNext')->assertDontSee('figma.com');
            foreach (['erp', 'website'] as $area) {
                foreach (['one', 'two', 'three', 'four'] as $item) {
                    $response->assertSee(trans("marketing.club_scope_{$area}_{$item}_title", [], $locale))
                        ->assertSee(trans("marketing.club_scope_{$area}_{$item}_text", [], $locale));
                }
            }
            foreach (['dashboard.jpg', 'planning.jpg', 'expenses.jpg', 'members.jpg'] as $image) {
                $this->assertFileExists(public_path('images/marketing/2026-12-03/'.$locale.'/'.$image));
            }
        }
    }

    public function test_compact_bilingual_explorer_retains_the_complete_crm_enquiry_contract(): void
    {
        $this->withoutMiddleware();
        foreach (['de', 'en'] as $locale) {
            $response = $this->get('/'.$locale);
            $response->assertOk()
                ->assertSee('class="world-tabs"', false)
                ->assertSee('class="inquiry-body" id="inquiry"', false)
                ->assertSee('class="inquiry-form"', false)
                ->assertSee('/js/clubunio-website-crm.js?v=1', false)
                ->assertSee('action="'.route('clubunio.marketing.inquiry', ['locale' => $locale]).'"', false)
                ->assertSee('https://app.clubunio.com', false);
            foreach (['teams', 'people', 'organisation'] as $world) {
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
            $this->assertSame(3, substr_count($response->getContent(), 'class="world-panel"'));
            $this->assertSame(1, substr_count($response->getContent(), 'class="inquiry-form"'));
        }
    }

    public function test_server_confirmation_remains_visible_in_the_enquiry_without_javascript(): void
    {
        $this->withoutMiddleware();
        $this->withSession(['marketing_inquiry_sent' => true])->get('/de')
            ->assertOk()->assertSee('class="inquiry-body" id="inquiry"', false)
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

    public function test_small_clubs_can_request_a_quote_in_both_languages_without_ordering_a_subscription(): void
    {
        config([
            'mail.mailers.clubunio_marketing' => ['transport' => 'array', 'host' => 'smtp.example.invalid'],
            'clubunio-marketing.mail_enabled' => true,
            'clubunio-marketing.mail_from' => 'website@example.invalid',
        ]);
        foreach (['de', 'en'] as $locale) {
            $this->post('/'.$locale.'/inquiry', [
                'kind' => 'quote', 'plan' => 'start', 'members' => 50,
                'club' => 'Small Example Club', 'name' => 'Example Contact',
                'email' => 'contact@example.invalid',
            ])->assertStatus(303)->assertSessionHas('marketing_inquiry_sent', true);
        }
        $messages = \Illuminate\Support\Facades\Mail::mailer('clubunio_marketing')
            ->getSymfonyTransport()->messages();
        $this->assertCount(2, $messages);
        foreach ($messages as $sent) {
            $this->assertStringContainsString('50', $sent->getOriginalMessage()->getTextBody());
        }
    }
}
