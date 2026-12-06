<?php

namespace Tests\Unit\Integrations;

use App\ClubUnio\Integrations\Payments\RaiseNowInitialization;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class RaiseNowInitializationTest extends TestCase
{
    private function context(): array
    {
        return ['mode' => 'simulation', 'tenant_id' => 1, 'connection_id' => 2, 'invoice_id' => 3,
            'amount_minor' => 1001, 'currency' => 'CHF', 'reference' => 'cu:1:2:3:init'];
    }

    public function test_current_openapi_request_preserves_minor_units_and_bound_test_profile(): void
    {
        $service = new RaiseNowInitialization;
        $context = $this->context();
        $profile = $service->syntheticProfile($context);
        $result = $service->simulate($context, $profile);
        $this->assertSame('POST', $result['request']['method']);
        $this->assertSame('/payments', $result['request']['path']);
        $this->assertSame('gzip', $result['request']['headers']['Accept-Encoding']);
        $body = $result['request']['body'];
        $this->assertSame($profile['account_uuid'], $body['account_uuid']);
        $this->assertSame($profile['profile_uuid'], $body['profile']);
        $this->assertSame('twint', $body['payment_method']);
        $this->assertTrue($body['test_mode']);
        $this->assertSame(['value' => '1001', 'currency' => 'CHF'], $body['amount']);
        $this->assertSame($context['reference'], $body['custom_parameters']['clubunio_reference']);
        $this->assertArrayNotHasKey('payment_information', $body);
        $this->assertArrayNotHasKey('supporter', $body);
    }

    public function test_all_documented_simulated_actions_remain_non_payable_and_leave_inputs_unchanged(): void
    {
        $service = new RaiseNowInitialization;
        $context = $this->context();
        $profile = $service->syntheticProfile($context);
        $before = [$context, $profile];
        foreach (['pending', 'redirect', 'succeeded', 'failed'] as $scenario) {
            $result = $service->simulate($context, $profile, $scenario);
            $this->assertTrue($result['simulation']);
            $this->assertSame('pending', $result['status']);
            $this->assertNull($result['checkout_url']);
            $this->assertSame(in_array($scenario, ['pending', 'redirect']) ? 'pending' : $scenario, $result['provider_status']);
            $this->assertSame($scenario === 'redirect' ? 'redirect' : 'none', $result['action_type']);
        }
        $this->assertSame($before, [$context, $profile]);
    }

    public function test_foreign_account_profile_tenant_method_and_live_mode_are_rejected(): void
    {
        $service = new RaiseNowInitialization;
        $context = $this->context();
        foreach (['account_uuid' => 'foreign', 'profile_uuid' => 'foreign', 'tenant_id' => 9,
            'connection_id' => 9, 'payment_method' => 'card', 'test_mode' => false] as $name => $value) {
            $profile = $service->syntheticProfile($context);
            $profile[$name] = $value;
            try {
                $service->simulate($context, $profile);
                $this->fail('Foreign profile accepted');
            } catch (InvalidArgumentException $e) {
                $this->assertSame('raisenow_profile_mismatch', $e->getMessage());
            }
        }
    }

    public function test_invalid_context_cannot_create_initialization_or_accept_sensitive_input(): void
    {
        $service = new RaiseNowInitialization;
        foreach (['mode' => 'live', 'amount_minor' => -1, 'tenant_id' => '1', 'invoice_id' => 0,
            'reference' => 'unsafe?redirect=1', 'currency' => 'EUR', 'payment_information' => ['iban' => 'sensitive']] as $name => $value) {
            $context = $this->context();
            $context[$name] = $value;
            try {
                $service->syntheticProfile($context);
                $this->fail('Invalid input accepted');
            } catch (InvalidArgumentException $e) {
                $this->assertSame('invalid_raisenow_context', $e->getMessage());
            }
        }
    }

    public function test_response_is_bound_to_tenant_connection_and_invoice_even_when_reference_is_reused(): void
    {
        $service = new RaiseNowInitialization;
        $context = $this->context();
        $response = $service->simulate($context, $service->syntheticProfile($context), 'succeeded')['response'];
        foreach (['tenant_id', 'connection_id', 'invoice_id'] as $key) {
            $foreign = $context;
            $foreign[$key] = 99;
            try {
                $service->validateResponse($foreign, $response);
                $this->fail('Foreign initialization response accepted');
            } catch (InvalidArgumentException $e) {
                $this->assertSame('invalid_raisenow_response', $e->getMessage());
            }
        }
    }

    public function test_unknown_scenario_and_forged_redirect_or_unknown_status_fail_closed(): void
    {
        $service = new RaiseNowInitialization;
        $context = $this->context();
        try {
            $service->simulate($context, $service->syntheticProfile($context), 'unknown');
            $this->fail('Unknown scenario accepted');
        } catch (InvalidArgumentException $e) {
            $this->assertSame('invalid_raisenow_scenario', $e->getMessage());
        }
        $response = $service->simulate($context, $service->syntheticProfile($context), 'redirect')['response'];
        foreach (['url' => 'https://attacker.example/pay', 'action_type' => 'execute'] as $name => $value) {
            $forged = $response;
            $forged['action'][$name] = $value;
            try {
                $service->validateResponse($context, $forged);
                $this->fail('Forged action accepted');
            } catch (InvalidArgumentException $e) {
                $this->assertStringStartsWith('invalid_raisenow_', $e->getMessage());
            }
        }
        $response['objects']['payment_status'] = 'future_success';
        $this->expectException(InvalidArgumentException::class);
        $service->validateResponse($context, $response);
    }
}
