<?php

namespace App\ClubUnio\Services;

use Brick\Math\BigDecimal;

/** Fail closed: no floats, omitted fields, ignored extra positions or contact-ID-only checks. */
class BexioInvoiceVerification
{
    private function decimal(mixed $actual, mixed $expected): bool
    {
        try {
            if (is_float($actual) && is_finite($actual)) {
                $actual = json_encode($actual, JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION);
            }

            return (is_string($actual) || is_int($actual)) && (is_string($expected) || is_int($expected))
                && BigDecimal::of($actual)->isEqualTo(BigDecimal::of($expected));
        } catch (\Throwable) {
            return false;
        }
    }

    private function text(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }
        $value = preg_replace('~<br\s*/?>~i', "\n", $value);

        return trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($value), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
    }

    private function tax(mixed $actual, string $expected): bool
    {
        // Same documented four/six-decimal provider tolerance as InvoiceTaxService::assertRemote.
        try {
            return (is_string($actual) || is_int($actual))
                && BigDecimal::of((string) $actual)->minus($expected)->abs()->isLessThanOrEqualTo('0.0002');
        } catch (\Throwable) {
            return false;
        }
    }

    private function rounding(array $expected, array $remote): bool
    {
        if ($this->decimal($remote['total_rounding_difference'] ?? null, $expected['rounding'])) {
            return true;
        }
        // The live v2 API also reports zero when CHF rounding is already included
        // in total_net. Require the exact pre-rounding gross as independent proof,
        // as in InvoiceTaxService::assertRemote; never waive a nonzero discrepancy.
        if (! $this->decimal($remote['total_rounding_difference'] ?? null, 0)) {
            return false;
        }
        try {
            $gross = BigDecimal::of($expected['total'])->minus($expected['rounding']);

            return $this->decimal($remote['total_gross'] ?? null, (string) $gross);
        } catch (\Throwable) {
            return false;
        }
    }

    public function contact(array $expected, array $actual): bool
    {
        foreach ($expected as $key => $value) {
            if (! array_key_exists($key, $actual)) {
                return false;
            }
            if ($value === null && ($actual[$key] === null || $actual[$key] === '')) {
                continue;
            }
            if ($key === 'nr') {
                if (! preg_match('/^\d+$/D', (string) $actual[$key]) || ltrim((string) $actual[$key], '0') !== ltrim((string) $value, '0')) {
                    return false;
                }
            } elseif (is_int($value)) {
                if (! $this->decimal($actual[$key], $value)) {
                    return false;
                }
            } elseif (! is_string($actual[$key]) || trim($actual[$key]) !== trim((string) $value)) {
                return false;
            }
        }

        return true;
    }

    public function compare(array $expected, array $remote, array $contact, string $remoteId): array
    {
        $payload = $expected['payload'];
        $errors = [];
        if (! preg_match('/^[1-9][0-9]{0,14}$/D', $remoteId) || (string) ($remote['id'] ?? '') !== $remoteId
            || ($remote['api_reference'] ?? null) !== $payload['api_reference']) {
            $errors[] = 'identity';
        }
        if (! $this->decimal($remote['contact_id'] ?? null, $payload['contact_id'])
            || ! $this->decimal($contact['id'] ?? null, $payload['contact_id'])
            || ! $this->contact($expected['contact'], $contact)) {
            $errors[] = 'recipient';
        }
        if (! array_key_exists('contact_sub_id', $remote) || $remote['contact_sub_id'] !== null) {
            $errors[] = 'recipient';
        }
        if (! is_string($remote['contact_address'] ?? null) || ! is_string($payload['contact_address_manual'] ?? null)
            || trim(preg_replace('/\s+/u', ' ', $remote['contact_address'])) !== trim(preg_replace('/\s+/u', ' ', $payload['contact_address_manual']))) {
            $errors[] = 'recipient';
        }
        foreach (['currency_id', 'mwst_type'] as $key) {
            if (! $this->decimal($remote[$key] ?? null, $payload[$key])) {
                $errors[] = $key === 'currency_id' ? 'currency' : 'tax';
            }
        }
        if (($remote['mwst_is_net'] ?? null) !== $payload['mwst_is_net']) {
            $errors[] = 'tax';
        }
        if (! $this->decimal($remote['kb_item_status_id'] ?? null, 7)) {
            $errors[] = 'status';
        }
        foreach (['is_valid_from', 'is_valid_to'] as $key) {
            if (($remote[$key] ?? null) !== $payload[$key]) {
                $errors[] = 'dates';
            }
        }
        if (! $this->decimal($remote['total'] ?? null, $expected['total'])
            || ! $this->tax($remote['total_taxes'] ?? null, $expected['tax'])
            || ! $this->rounding($expected, $remote)) {
            $errors[] = 'amount';
        }
        $positions = $remote['positions'] ?? null;
        if (! is_array($positions) || ! array_is_list($positions) || count($positions) !== count($payload['positions'])) {
            $errors[] = 'positions';
        } else {
            foreach ($payload['positions'] as $index => $position) {
                $actual = $positions[$index];
                if (! is_array($actual)) {
                    $errors[] = 'positions';

                    continue;
                }
                foreach (['type', 'article_id', 'unit_id', 'tax_id'] as $key) {
                    if ($key === 'type' ? ($actual[$key] ?? null) !== $position[$key]
                        : (isset($position[$key]) ? ! $this->decimal($actual[$key] ?? null, $position[$key]) : ! empty($actual[$key]))) {
                        $errors[] = 'positions';
                    }
                }
                if ($this->text($actual['text'] ?? null) !== $this->text($position['text'])
                    || ! $this->decimal($actual['amount'] ?? null, $position['amount'])
                    || ! $this->decimal($actual['unit_price'] ?? null, $position['unit_price'])
                    || ! array_key_exists('discount_in_percent', $actual)
                    || ($actual['discount_in_percent'] !== null && ! $this->decimal($actual['discount_in_percent'], 0))
                    || ! $this->decimal($actual['position_total'] ?? null, $position['unit_price'])
                    || ! empty($actual['parent_id']) || ! empty($actual['is_optional'])) {
                    $errors[] = 'positions';
                }
            }
        }
        $errors = array_values(array_unique($errors));

        return ['verified' => $errors === [], 'mismatches' => $errors];
    }
}
