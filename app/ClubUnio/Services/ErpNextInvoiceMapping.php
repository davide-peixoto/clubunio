<?php

namespace App\ClubUnio\Services;

use App\ClubUnio\Integrations\Accounting\ErpNextSites;
use App\ClubUnio\Models\Invoice;
use App\ClubUnio\Models\Tenant;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class ErpNextInvoiceMapping
{
    public function editorConfig(Tenant $tenant): array
    {
        if (! ErpNextSites::enabled() || AccountingProvider::current($tenant) !== AccountingProvider::ERPNEXT
            || app(ErpNextSites::class)->activeSite((int) $tenant->id) === null) {
            return [];
        }
        try {
            return app(ErpNextConfiguration::class)->verifiedConnection($tenant);
        } catch (HttpExceptionInterface) {
            return [];
        }
    }

    public function taxKey(array $snapshot): string
    {
        return hash('sha256', json_encode([$snapshot['code'] ?? $snapshot['source_code'] ?? '',
            $snapshot['type'] ?? '', (int) ($snapshot['rate_basis_points'] ?? -1)], JSON_THROW_ON_ERROR));
    }

    public function taxOptions(array $config, Invoice $invoice): array
    {
        $date = app(InvoiceTaxService::class)->invoiceDate($invoice);
        $options = [];
        foreach ($config['tax_mappings'] ?? [] as $mapping) {
            if ($mapping['valid_from'] <= $date && $mapping['valid_until'] >= $date) {
                $options[$this->taxKey($mapping)] = $mapping['source_code'].' · '.$mapping['template'];
            }
        }

        return $options;
    }

    public function editorTaxSnapshot(array $config, Invoice $invoice, string $key): array
    {
        $mapping = collect($config['tax_mappings'] ?? [])->first(fn (array $row) => $this->taxKey($row) === $key);
        if ($invoice->tax_mode !== 'inclusive' || ! isset($this->taxOptions($config, $invoice)[$key]) || ! $mapping) {
            throw ValidationException::withMessages(['erpnext_tax_key' => trans('erpnext.errors.fiscal_mapping')]);
        }

        return ['provider' => 'erpnext', 'code' => $mapping['source_code'],
            'type' => $mapping['type'], 'rate_basis_points' => (int) $mapping['rate_basis_points']];
    }

    public function snapshot(array $config, Invoice $invoice, array $summary, string $postingDate): ?array
    {
        $inclusive = $invoice->tax_mode === 'inclusive';
        $articles = $config['article_mappings'] ?? [];
        $lines = $invoice->activeLines()->orderBy('id')->get();
        if (! $inclusive && ! $articles && ! $lines->contains(fn ($line) => $line->erpnext_article_code !== null)) {
            return null;
        }
        abort_unless(isset($config['site_id']) && $summary['complete'], 422, trans('erpnext.errors.fiscal_mapping'));
        // VAT rounding across multiple tax treatments needs its own explicit policy.
        abort_if($inclusive && $summary['rounding_cents'] !== 0, 422, trans('erpnext.errors.fiscal_rounding'));
        $account = $inclusive ? ($config['output_tax_account'] ?? null) : null;
        abort_if($inclusive && ! $account, 422, trans('erpnext.errors.fiscal_mapping'));
        $date = app(InvoiceTaxService::class)->invoiceDate($invoice);
        $items = [];
        abort_unless($lines->isNotEmpty() && $lines->count() <= 100, 422, trans('erpnext.errors.fiscal_mapping'));
        foreach ($lines as $line) {
            $product = (string) ($line->bexio_product_id ?? '');
            $itemCode = $line->erpnext_article_code;
            $article = collect($articles)->first(fn (array $mapping) => $itemCode !== null
                ? $mapping['item_code'] === $itemCode
                : $product !== '' && ($mapping['source_id'] ?? null) === $product);
            abort_if(($itemCode !== null || ($product !== '' && $articles)) && $article === null,
                422, trans('erpnext.errors.fiscal_mapping'));
            $item = [
                'item_code' => $article['item_code'] ?? $config['item_code'],
                'income_account' => $article['income_account'] ?? $config['income_account'],
                'gross_cents' => ErpNextClient::moneyCents($line->net_amount ?? '0'),
                'template' => null,
                'rate_basis_points' => 0,
            ];
            if ($inclusive) {
                $snapshot = $line->tax_snapshot;
                $mapping = collect($config['tax_mappings'] ?? [])->first(fn (array $mapping) =>
                    $mapping['source_code'] === ($snapshot['code'] ?? null)
                    && $mapping['type'] === ($snapshot['type'] ?? null)
                    && (int) $mapping['rate_basis_points'] === ($snapshot['rate_basis_points'] ?? null)
                    && $mapping['valid_from'] <= min($date, $postingDate) && $mapping['valid_until'] >= max($date, $postingDate));
                abort_unless($mapping, 422, trans('erpnext.errors.fiscal_mapping'));
                $item['template'] = $mapping['template'];
                $item['rate_basis_points'] = (int) $mapping['rate_basis_points'];
            }
            $items[] = $item;
        }
        if ($summary['rounding_cents'] !== 0) {
            $index = array_search(max(array_column($items, 'gross_cents')), array_column($items, 'gross_cents'), true);
            $items[$index]['gross_cents'] += $summary['rounding_cents'];
        }

        return ['items' => $items, 'tax_account' => $account,
            'tax_cents' => ErpNextClient::moneyCents($summary['theoretical_tax'])];
    }

    public function stored(object $row): ?array
    {
        return isset($row->fiscal_snapshot) ? json_decode($row->fiscal_snapshot, true, flags: JSON_THROW_ON_ERROR) : null;
    }

    public function assertRemote(array $remote, array $fiscal): void
    {
        $taxes = $remote['taxes'] ?? [];
        $expectedTax = $fiscal['tax_account'];
        abort_unless(is_array($taxes) && array_is_list($taxes)
            && ErpNextClient::moneyCents($remote['total_taxes_and_charges'] ?? 0) === $fiscal['tax_cents']
            && count($taxes) === ($expectedTax === null ? 0 : 1) && empty($remote['taxes_and_charges'])
            && ErpNextClient::moneyCents($remote['discount_amount'] ?? 0) === 0
            && ErpNextClient::moneyCents($remote['additional_discount_percentage'] ?? 0) === 0,
            409, trans('erpnext.errors.fiscal_mismatch'));
        if ($expectedTax !== null) {
            abort_unless(($taxes[0]['account_head'] ?? null) === $expectedTax
                && ($taxes[0]['charge_type'] ?? null) === 'On Net Total'
                && (int) ($taxes[0]['included_in_print_rate'] ?? 0) === 1
                && ErpNextClient::moneyCents($taxes[0]['rate'] ?? null) === 0,
                409, trans('erpnext.errors.fiscal_mismatch'));
        }
        $items = $remote['items'] ?? [];
        abort_unless(is_array($items) && array_is_list($items) && count($items) === count($fiscal['items']),
            409, trans('erpnext.errors.fiscal_mismatch'));
        foreach ($fiscal['items'] as $index => $item) {
            $actual = $items[$index];
            $taxRate = $actual['item_tax_rate'] ?? '{}';
            $rates = is_string($taxRate) ? json_decode($taxRate, true) : null;
            abort_unless(($actual['item_code'] ?? null) === $item['item_code']
                && ($actual['income_account'] ?? null) === $item['income_account']
                && ErpNextClient::moneyCents($actual['rate'] ?? null) === $item['gross_cents']
                && ErpNextClient::moneyCents($actual['qty'] ?? null) === 100
                && (($actual['item_tax_template'] ?? '') ?: null) === $item['template']
                && ($item['template'] === null || (is_array($rates) && count($rates) === 1
                    && ErpNextClient::moneyCents($rates[$expectedTax] ?? null) === $item['rate_basis_points'])),
                409, trans('erpnext.errors.fiscal_mismatch'));
        }
    }
}
