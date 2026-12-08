<?php

namespace Tests\Unit;

use App\ClubUnio\Services\ImportedInvoiceAmountProjection;
use Tests\TestCase;

final class ImportedInvoiceAmountProjectionTest extends TestCase
{
    private function invoice(): array
    {
        return ['total_taxes' => '0.000000', 'total_gross' => '410.000000', 'total_net' => '410.000000', 'total' => '410.000000',
            'positions' => [['type' => 'KbPositionArticle', 'amount' => '1.000000', 'unit_price' => '410.000000',
                'position_total' => '410.000000', 'tax_value' => '0.00', 'discount_in_percent' => '0.0000']]];
    }

    public function test_exact_original_amount_and_both_discount_types(): void
    {
        $s = new ImportedInvoiceAmountProjection;
        $i = $this->invoice();
        $this->assertSame(['gross_cents' => 41000, 'discount_cents' => 0, 'net_cents' => 41000], $s->project($i));
        $i['positions'][0]['discount_in_percent'] = '60.0000';
        $i['positions'][0]['position_total'] = $i['total_gross'] = $i['total_net'] = $i['total'] = '164.000000';
        $this->assertSame(['gross_cents' => 41000, 'discount_cents' => 24600, 'net_cents' => 16400], $s->project($i));
        $i = $this->invoice();
        $i['positions'][] = ['type' => 'KbPositionDiscount', 'is_percentual' => false, 'value' => '100.000000', 'discount_total' => '100.000000'];
        $i['total_net'] = $i['total'] = '310.000000';
        $this->assertSame(['gross_cents' => 41000, 'discount_cents' => 10000, 'net_cents' => 31000], $s->project($i));
    }

    public function test_ambiguous_tax_quantity_discounts_and_inconsistent_totals_are_rejected(): void
    {
        $s = new ImportedInvoiceAmountProjection;
        foreach ([['total_taxes', '1.00'], ['total', '409.99'], ['total_net', '409.99'], ['total_gross', '409.99']] as [$field,$value]) {
            $i = $this->invoice();
            $i[$field] = $value;
            $this->assertNull($s->project($i), $field);
        }
        foreach ([['amount', '1.5'], ['tax_value', '8.1'], ['is_optional', true], ['discount_in_percent', '101'], ['discount_in_percent', '1e2'], ['position_total', '400.00']] as [$field,$value]) {
            $i = $this->invoice();
            $i['positions'][0][$field] = $value;
            $this->assertNull($s->project($i), $field);
        }
        $i = $this->invoice();
        $i['positions'][] = $i['positions'][0];
        $this->assertNull($s->project($i));
        $i = $this->invoice();
        unset($i['positions'][0]['unit_price']);
        $this->assertNull($s->project($i));
        $i = $this->invoice();
        $i['positions'][] = ['type' => 'KbPositionDiscount', 'is_percentual' => true, 'value' => '10', 'discount_total' => '41'];
        $this->assertNull($s->project($i));
    }
}
