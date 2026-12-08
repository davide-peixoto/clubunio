<?php

namespace App\ClubUnio\Services;

use Illuminate\Validation\ValidationException;

/** Exact single-position, zero-tax source projection; never estimates missing amounts. */
final class ImportedInvoiceAmountProjection
{
    public function project(array $invoice): ?array
    {
        $money = app(BexioBalanceService::class);
        try {
            if ($money->cents($invoice['total_taxes'] ?? null) !== 0) {
                return null;
            }
            $articles = [];
            $global = 0;
            foreach ($invoice['positions'] ?? [] as $p) {
                if (($p['type'] ?? '') === 'KbPositionText') {
                    continue;
                }
                if (($p['is_optional'] ?? false)) {
                    return null;
                }
                if (($p['type'] ?? '') === 'KbPositionDiscount') {
                    if (($p['is_percentual'] ?? null) !== false) {
                        return null;
                    }
                    $d = $money->cents($p['discount_total'] ?? null);
                    if ($money->cents($p['value'] ?? null) !== $d) {
                        return null;
                    }
                    $global += $d;

                    continue;
                }
                if (! in_array($p['type'] ?? '', ['KbPositionArticle', 'KbPositionCustom'], true)
                    || $money->cents($p['amount'] ?? null) !== 100 || $money->cents($p['tax_value'] ?? null) !== 0) {
                    return null;
                }
                $articles[] = $p;
            }
            if (count($articles) !== 1) {
                return null;
            }
            $p = $articles[0];
            $gross = $money->cents($p['unit_price'] ?? null);
            $afterLine = $money->cents($p['position_total'] ?? null);
            $percent = (string) ($p['discount_in_percent'] ?? '0');
            if (! preg_match('/^\d{1,3}(?:\.\d{1,4})?$/D', $percent)) {
                return null;
            }
            [$whole,$fraction] = array_pad(explode('.', $percent, 2), 2, '');
            $rate = (int) $whole * 10000 + (int) str_pad($fraction, 4, '0');
            if ($gross > intdiv(PHP_INT_MAX - 500000, 1000000) || $rate > 1000000 || intdiv($gross * (1000000 - $rate) + 500000, 1000000) !== $afterLine) {
                return null;
            }
            $net = $afterLine - $global;
            if ($net < 0 || $money->cents($invoice['total_gross'] ?? null) !== $afterLine
                || $money->cents($invoice['total_net'] ?? null) !== $net || $money->cents($invoice['total'] ?? null) !== $net) {
                return null;
            }

            return ['gross_cents' => $gross, 'discount_cents' => $gross - $net, 'net_cents' => $net];
        } catch (ValidationException) {
            return null;
        }
    }
}
