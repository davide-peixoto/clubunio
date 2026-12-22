<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class MarketingLegalTest extends TestCase
{
    public function test_legal_and_privacy_pages_identify_the_sole_proprietor_in_both_languages_without_database_access(): void
    {
        $this->withoutMiddleware();
        DB::shouldReceive('connection')->never();
        foreach (['de' => 'Impressum', 'en' => 'Legal notice'] as $locale => $label) {
            $this->get('/'.$locale.'/legal')->assertOk()
                ->assertHeader('Content-Language', $locale)
                ->assertSee($label)->assertSee('ClubUnio Teixeira Peixoto')
                ->assertSee('Davide Jose Teixeira Peixoto')->assertSee('Hofstettenweg 13')
                ->assertSee('mailto:info@clubunio.com', false)
                ->assertSee('https://www.facebook.com/clubunioch/', false)
                ->assertSee('https://www.instagram.com/clubunio/', false)
                ->assertDontSee('ClubUnio GmbH');
            $this->get('/'.$locale.'/privacy')->assertOk()
                ->assertSee('ClubUnio Teixeira Peixoto')->assertSee('id="social"', false)
                ->assertSee('page_controller_addendum')->assertDontSee('ClubUnio GmbH');
            $this->get('/'.$locale)->assertOk()->assertSee('/'.$locale.'/legal', false);
        }
    }

    public function test_legal_notice_respects_disabled_languages(): void
    {
        $this->withoutMiddleware();
        config(['clubunio-languages.enabled' => ['de' => 'Deutsch']]);
        $this->get('/en/legal')->assertNotFound();
    }
}
