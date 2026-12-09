<?php

namespace Tests\Unit\Integrations;

use App\ClubUnio\Integrations\Payments\PaymentEventEnvelope;
use App\ClubUnio\Integrations\Payments\PaymentEventFixtures;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class PaymentEventEnvelopeTest extends TestCase
{
    private function mapping(string $provider): array
    {
        return [['id' => 1, 'provider' => $provider, 'external_account_id' => $provider === 'stripe' ? 'acct_test' : 'instance-test'],
            ['id' => 2, 'account_id' => 1, 'external_checkout_id' => 'cs_test_checkout', 'external_payment_id' => '1234',
                'reference' => 'cu-invoice', 'amount_minor' => 1000, 'currency' => 'CHF']];
    }

    public function test_supported_events_only_persist_minimal_routing_hints(): void
    {
        $parser = new PaymentEventEnvelope;
        $fixtures = new PaymentEventFixtures;
        foreach (['stripe', 'payrexx'] as $provider) {
            [$account, $mapping] = $this->mapping($provider);
            $event = $fixtures->signedEvent($provider, $account, $mapping, 'paid', 'test-secret', 1000);
            $body = json_decode($event['raw_body'], true);
            $body['sensitive_customer'] = ['email' => 'private@example.invalid'];
            $parsed = $parser->parse($provider, $account['external_account_id'], json_encode($body));
            $this->assertSame(['provider', 'event_key', 'event_type', 'object_kind', 'object_id', 'semantic_hash'], array_keys($parsed));
            $this->assertStringNotContainsString('private', json_encode($parsed));
            $this->assertArrayNotHasKey('status', $parsed);
        }
    }

    public function test_payrexx_semantic_dedup_survives_json_reordering_but_retains_status_changes(): void
    {
        [$account, $mapping] = $this->mapping('payrexx');
        $fixtures = new PaymentEventFixtures;
        $parser = new PaymentEventEnvelope;
        $event = $fixtures->signedEvent('payrexx', $account, $mapping, 'paid', 'secret', 1000);
        $decoded = json_decode($event['raw_body'], true);
        $one = $parser->parse('payrexx', $account['external_account_id'], $event['raw_body']);
        $decoded['transaction'] = array_reverse($decoded['transaction'], true);
        $two = $parser->parse('payrexx', $account['external_account_id'], json_encode($decoded));
        $this->assertSame($one['event_key'], $two['event_key']);
        $decoded['transaction']['status'] = 'waiting';
        $this->assertNotSame($one['event_key'], $parser->parse('payrexx', $account['external_account_id'], json_encode($decoded))['event_key']);
    }

    public function test_refund_event_resolves_original_payment_without_disclosing_refund_body(): void
    {
        [$account, $mapping] = $this->mapping('payrexx');
        $event = (new PaymentEventFixtures)->signedEvent('payrexx', $account, $mapping, 'partially_refunded', 'secret', 1000);
        $parsed = (new PaymentEventEnvelope)->parse('payrexx', $account['external_account_id'], $event['raw_body']);
        $this->assertSame('1234', $parsed['object_id']);
        $this->assertSame('transaction.partially-refunded', $parsed['event_type']);
    }

    public function test_cross_account_live_and_unknown_events_are_rejected(): void
    {
        $parser = new PaymentEventEnvelope;
        [$account, $mapping] = $this->mapping('stripe');
        $body = json_decode((new PaymentEventFixtures)->signedEvent('stripe', $account, $mapping, 'paid', 'secret', 1000)['raw_body'], true);
        foreach (['account' => 'acct_foreign', 'livemode' => true, 'type' => 'unknown.event', 'id' => 'evt_'] as $key => $value) {
            $forged = $body;
            $forged[$key] = $value;
            try {
                $parser->parse('stripe', 'acct_test', json_encode($forged));
                $this->fail('Invalid event accepted');
            } catch (InvalidArgumentException $e) {
                $this->assertSame('invalid_stripe_event', $e->getMessage());
            }
        }
    }

    public function test_semantic_fingerprint_detects_conflicts_but_ignores_private_metadata(): void
    {
        [$account, $mapping] = $this->mapping('stripe');
        $parser = new PaymentEventEnvelope;
        $body = json_decode((new PaymentEventFixtures)->signedEvent('stripe', $account, $mapping, 'paid', 'secret', 1000)['raw_body'], true);
        $one = $parser->parse('stripe', 'acct_test', json_encode($body));
        $body['data']['object']['customer_details'] = ['email' => 'private@example.invalid'];
        $this->assertSame($one['semantic_hash'], $parser->parse('stripe', 'acct_test', json_encode($body))['semantic_hash']);
        $body['data']['object']['amount_total']++;
        $two = $parser->parse('stripe', 'acct_test', json_encode($body));
        $this->assertSame($one['event_key'], $two['event_key']);
        $this->assertNotSame($one['semantic_hash'], $two['semantic_hash']);
    }

    public function test_payrexx_rejects_invalid_calendar_and_conflicting_references(): void
    {
        [$account, $mapping] = $this->mapping('payrexx');
        $parser = new PaymentEventEnvelope;
        $body = json_decode((new PaymentEventFixtures)->signedEvent('payrexx', $account, $mapping, 'paid', 'secret', 1000)['raw_body'], true);
        foreach ([['time', '2030-02-31T12:00:00Z'], ['time', '2030-01-01T25:99:99Z'], ['time', '2030-01-01T12:00:00+99:99'], ['referenceId', 'conflicting']] as [$key, $value]) {
            $forged = $body;
            $forged['transaction'][$key] = $value;
            try {
                $parser->parse('payrexx', 'instance-test', json_encode($forged));
                $this->fail('Invalid Payrexx event accepted');
            } catch (InvalidArgumentException $e) {
                $this->assertSame('invalid_payrexx_event', $e->getMessage());
            }
        }
    }

    public function test_payrexx_accepts_valid_leap_day_without_using_creation_time_as_version(): void
    {
        [$account, $mapping] = $this->mapping('payrexx');
        $body = json_decode((new PaymentEventFixtures)->signedEvent('payrexx', $account, $mapping, 'paid', 'secret', 1000)['raw_body'], true);
        $body['transaction']['time'] = '2028-02-29T12:00:00+14:00';
        $this->assertSame('payment', (new PaymentEventEnvelope)->parse('payrexx', 'instance-test', json_encode($body))['object_kind']);
    }

    public function test_body_size_and_depth_are_bounded(): void
    {
        $parser = new PaymentEventEnvelope;
        try {
            $parser->parse('stripe', 'acct_test', str_repeat('x', 65537));
            $this->fail('Oversize accepted');
        } catch (InvalidArgumentException $e) {
            $this->assertSame('payment_event_body_limit', $e->getMessage());
        }
        $this->expectException(\JsonException::class);
        $parser->parse('stripe', 'acct_test', str_repeat('{"nested":', 25).'0'.str_repeat('}', 25));
    }
}
