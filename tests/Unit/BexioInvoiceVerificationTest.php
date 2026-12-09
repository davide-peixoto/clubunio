<?php

namespace Tests\Unit;

use App\ClubUnio\Services\BexioInvoiceVerification;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class BexioInvoiceVerificationTest extends TestCase
{
    public static function changes(): array
    {
        return [
            'wrong contact' => [['contact_id'], 41, 'recipient'],
            'unexpected invoice subcontact' => [['contact_sub_id'], 99, 'recipient'],
            'overridden invoice address' => [['contact_address'], 'Wrong Address', 'recipient'],
            'wrong reference' => [['api_reference'], 'other', 'identity'],
            'wrong document' => [['id'], 999, 'identity'],
            'changed amount' => [['total'], '10.01', 'amount'],
            'tiny unrounded difference' => [['total'], '10.000001', 'amount'],
            'missing total' => [['total'], null, 'amount'],
            'wrong currency' => [['currency_id'], 2, 'currency'],
            'already issued' => [['kb_item_status_id'], 8, 'status'],
            'wrong tax mode' => [['mwst_type'], 0, 'tax'],
            'wrong price kind' => [['mwst_is_net'], false, 'tax'],
            'changed due date' => [['is_valid_to'], '2027-01-01', 'dates'],
            'extra position' => [['positions', 1], ['type' => 'KbPositionText'], 'positions'],
            'removed positions' => [['positions'], [], 'positions'],
            'malformed position' => [['positions', 0], null, 'positions'],
            'renamed position' => [['positions', 0, 'text'], 'Different service', 'positions'],
            'changed quantity with same total' => [['positions', 0, 'amount'], '2', 'positions'],
            'changed price with same total' => [['positions', 0, 'unit_price'], '5', 'positions'],
            'changed item' => [['positions', 0, 'article_id'], 99, 'positions'],
            'changed unit' => [['positions', 0, 'unit_id'], 2, 'positions'],
            'changed tax' => [['positions', 0, 'tax_id'], 4, 'positions'],
            'hidden discount' => [['positions', 0, 'discount_in_percent'], '10', 'positions'],
            'changed position total' => [['positions', 0, 'position_total'], '9.99', 'positions'],
            'optional item' => [['positions', 0, 'is_optional'], true, 'positions'],
            'nested position' => [['positions', 0, 'parent_id'], 1, 'positions'],
        ];
    }

    public static function fixture(): array
    {
        $position = ['type' => 'KbPositionArticle', 'article_id' => 3, 'unit_id' => 1, 'tax_id' => 2,
            'text' => 'Membership &amp; training', 'amount' => '1', 'unit_price' => '10.00'];
        $payload = ['api_reference' => 'clubunio:1:invoice:1', 'contact_id' => 40, 'currency_id' => 1,
            'contact_sub_id' => null,
            'contact_address_manual' => "Synthetic Player\nSynthetic Parent\n4450 Sissach",
            'mwst_type' => 2, 'mwst_is_net' => true, 'is_valid_from' => '2026-12-04', 'is_valid_to' => '2026-12-24', 'positions' => [$position]];
        $contact = ['id' => 40, 'nr' => '123', 'name_1' => 'Synthetic', 'name_2' => 'Player',
            'address_addition' => 'Synthetic Parent', 'mail' => 'parent@example.invalid', 'postcode' => '4450'];
        $expected = ['payload' => $payload, 'contact' => $contact, 'total' => '10.00', 'tax' => '0.000000', 'rounding' => '0.00'];
        $remote = $payload + ['id' => 123, 'contact_address' => $payload['contact_address_manual'], 'kb_item_status_id' => 7, 'total' => '10.000000', 'total_taxes' => '0.00', 'total_rounding_difference' => 0.0];
        $remote['positions'][0] += ['position_total' => '10.000000', 'discount_in_percent' => '0.000000'];

        return [$expected, $remote, $contact];
    }

    public function test_exact_semantics_accept_decimal_and_html_normalization(): void
    {
        [$expected, $remote, $contact] = self::fixture();
        $remote['positions'][0]['text'] = 'Membership & training';
        $contact['nr'] = '000123';
        self::assertTrue((new BexioInvoiceVerification)->compare($expected, $remote, $contact, '123')['verified']);
    }

    #[DataProvider('changes')]
    public function test_each_changed_fact_blocks_full_verification(array $path, mixed $value, string $code): void
    {
        [$expected, $remote, $contact] = self::fixture();
        $node = &$remote;
        foreach ($path as $key) {
            $node = &$node[$key];
        }
        $node = $value;
        $result = (new BexioInvoiceVerification)->compare($expected, $remote, $contact, '123');
        self::assertFalse($result['verified']);
        self::assertContains($code, $result['mismatches']);
    }

    public function test_same_contact_id_with_changed_parent_email_or_address_is_rejected(): void
    {
        foreach (['name_1', 'name_2', 'address_addition', 'mail', 'postcode'] as $field) {
            [$expected, $remote, $contact] = self::fixture();
            $contact[$field] = 'CHANGED';
            self::assertContains('recipient', (new BexioInvoiceVerification)->compare($expected, $remote, $contact, '123')['mismatches']);
        }
    }

    public function test_negative_cash_rounding_is_compared_as_decimal_not_float_arithmetic(): void
    {
        [$expected, $remote, $contact] = self::fixture();
        $expected['rounding'] = '-0.02';
        $remote['total_rounding_difference'] = -0.02;
        self::assertTrue((new BexioInvoiceVerification)->compare($expected, $remote, $contact, '123')['verified']);
    }

    public function test_provider_tax_precision_uses_existing_bounded_tax_policy(): void
    {
        [$expected, $remote, $contact] = self::fixture();
        $expected['tax'] = '0.738911';
        $remote['total_taxes'] = '0.7389';
        self::assertTrue((new BexioInvoiceVerification)->compare($expected, $remote, $contact, '123')['verified']);
        $remote['total_taxes'] = '0.74';
        self::assertFalse((new BexioInvoiceVerification)->compare($expected, $remote, $contact, '123')['verified']);
    }

    public function test_live_v2_null_discount_means_none_but_missing_or_changed_discount_is_rejected(): void
    {
        [$expected, $remote, $contact] = self::fixture();
        $remote['positions'][0]['discount_in_percent'] = null;
        $verifier = new BexioInvoiceVerification;
        self::assertTrue($verifier->compare($expected, $remote, $contact, '123')['verified']);
        foreach (['', '0.000001', '-1', '1'] as $discount) {
            $remote['positions'][0]['discount_in_percent'] = $discount;
            self::assertContains('positions', $verifier->compare($expected, $remote, $contact, '123')['mismatches']);
        }
        unset($remote['positions'][0]['discount_in_percent']);
        self::assertContains('positions', $verifier->compare($expected, $remote, $contact, '123')['mismatches']);
    }

    public function test_live_v2_implicit_rounding_requires_exact_unrounded_gross_and_final_total(): void
    {
        [$expected, $remote, $contact] = self::fixture();
        $expected['rounding'] = '-0.02';
        $expected['payload']['positions'][0]['unit_price'] = '10.02';
        $remote['positions'][0]['unit_price'] = '10.020000';
        $remote['positions'][0]['position_total'] = '10.020000';
        $remote['positions'][0]['discount_in_percent'] = null;
        $remote['total_gross'] = '10.020000';
        $remote['total_net'] = '10.000000';
        $verifier = new BexioInvoiceVerification;
        self::assertTrue($verifier->compare($expected, $remote, $contact, '123')['verified']);
        foreach (['10.00', '10.020001', null] as $gross) {
            $changed = $remote; $changed['total_gross'] = $gross;
            self::assertContains('amount', $verifier->compare($expected, $changed, $contact, '123')['mismatches']);
        }
        foreach (['0.01', '-0.01', null] as $rounding) {
            $changed = $remote; $changed['total_rounding_difference'] = $rounding;
            self::assertContains('amount', $verifier->compare($expected, $changed, $contact, '123')['mismatches']);
        }
        $remote['total'] = '10.01';
        self::assertContains('amount', $verifier->compare($expected, $remote, $contact, '123')['mismatches']);
    }
}
