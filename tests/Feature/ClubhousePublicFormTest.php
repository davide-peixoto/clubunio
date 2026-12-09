<?php

namespace Tests\Feature;

use App\ClubUnio\Services\{BackendTheme, ClubhouseRequestService, ClubhouseReservationService, SignageBrandService, TenantDomainService};
use Illuminate\Support\Facades\Date;
use Tests\Concerns\ClubhouseFixture;
use Tests\TestCase;

class ClubhousePublicFormTest extends TestCase
{
    use ClubhouseFixture;

    protected function setUp(): void
    {
        parent::setUp();
        $this->clubhouseFixture();
        app(TenantDomainService::class)->shouldReceive('brand')->andReturn(null);
        $this->mock(BackendTheme::class)->shouldReceive('brand')->andReturn(null);
        $this->mock(SignageBrandService::class)->shouldReceive('design')->andReturn(['color' => '#164b8a', 'ink' => '#ffffff', 'logo' => null]);
        $planner = $this->mock(ClubhouseReservationService::class);
        $planner->shouldReceive('publicAllowed')->andReturn(true);
        $planner->shouldReceive('settings')->andReturn(['timezone' => 'Europe/Zurich']);
        $planner->shouldReceive('publicResources')->andReturn(['resources' => [], 'settings' => ['timezone' => 'Europe/Zurich', 'max_people' => 500]]);
    }

    protected function tearDown(): void
    {
        Date::setTestNow();
        parent::tearDown();
    }

    public function test_form_is_localized_and_uses_a_private_session_nonce(): void
    {
        foreach (['de' => 'Clubhaus-Anfrage', 'en' => 'Clubhouse enquiry'] as $locale => $title) {
            $this->get('/public/clubhouse/synthetic-club/requests/new?lang='.$locale)
                ->assertOk()->assertSee($title)->assertSee('Powered by ClubUnio')
                ->assertSee('name="form_key"', false)->assertHeader('X-Content-Type-Options', 'nosniff');
        }
        $forms = session('clubhouse.public_forms');
        $this->assertCount(2, $forms);
        $this->assertSame([71, 71], array_values(array_column($forms, 'tenant')));
    }

    public function test_submission_retry_is_idempotent_and_changed_payload_is_rejected(): void
    {
        $this->get('/public/clubhouse/synthetic-club/requests/new')->assertOk();
        $key = array_key_last(session('clubhouse.public_forms'));
        $data = ['form_key' => $key, 'kind' => 'inquiry', 'people' => 1, 'subject' => 'Synthetic enquiry',
            'message' => 'Synthetic message', 'contact_name' => 'Synthetic person', 'contact_email' => 'test@example.invalid', 'privacy_confirmed' => '1'];
        $this->mock(ClubhouseRequestService::class)->shouldReceive('createPublic')->once()->withArgs(function ($tenant, $input) use ($key) {
            return $tenant->id === 71 && $input['request_key'] === $key && ! isset($input['privacy_confirmed']);
        })->andReturn(['id' => 9]);
        $path = '/public/clubhouse/synthetic-club/requests';
        $this->post($path, $data)->assertRedirect();
        $this->post($path, $data)->assertRedirect();
        $this->post($path, array_replace($data, ['subject' => 'Changed']))->assertStatus(409);
    }

    public function test_honeypot_and_missing_nonce_prevent_business_submission(): void
    {
        $this->mock(ClubhouseRequestService::class)->shouldNotReceive('createPublic');
        $data = ['form_key' => '00000000-0000-4000-8000-000000000001', 'kind' => 'inquiry', 'people' => 1,
            'subject' => 'Synthetic enquiry', 'message' => 'Synthetic message', 'contact_name' => 'Synthetic person',
            'contact_email' => 'test@example.invalid', 'privacy_confirmed' => '1'];
        $this->post('/public/clubhouse/synthetic-club/requests', $data)->assertStatus(419);
        $this->post('/public/clubhouse/synthetic-club/requests', $data + ['website' => 'https://example.invalid'])
            ->assertSessionHasErrors('website');
    }
}
