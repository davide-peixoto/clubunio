<?php

namespace Tests\Unit;

use App\ClubUnio\Services\AccountingMigrationRehearsal;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class AccountingMigrationRehearsalTest extends TestCase
{
    public function test_it_matches_a_part_paid_invoice_a_credit_and_an_open_payable(): void
    {
        [$source, $mapping, $target] = $this->manifests();
        $report = (new AccountingMigrationRehearsal)->reconcile($source, $mapping, $target, 4, 'legacy-company', 'site-dev-4');

        self::assertTrue($report['matched']);
        self::assertSame(3, $report['source_open_item_count']);
        self::assertSame(3, $report['target_open_item_count']);
        self::assertSame(0, $report['difference_count']);
    }

    public function test_equal_ledger_totals_do_not_hide_a_changed_party_due_date_or_reference(): void
    {
        [$source, $mapping, $target] = $this->manifests();
        $target['open_items'][0]['party'] = 'unrelated';
        $target['open_items'][0]['due_date'] = '2027-01-02';
        $target['open_items'][0]['payment_reference'] = 'different';
        $report = (new AccountingMigrationRehearsal)->reconcile($source, $mapping, $target, 4, 'legacy-company', 'site-dev-4');

        self::assertFalse($report['matched']);
        self::assertSame([
            'open_item_mapping_changed',
            'open_item_due_date_changed',
            'open_item_payment_reference_changed',
        ], array_column($report['differences'], 'code'));
        self::assertStringNotContainsString('unrelated', json_encode($report));
    }

    public function test_duplicate_opening_amounts_are_detected_even_when_the_trial_balance_foots(): void
    {
        [$source, $mapping, $target] = $this->manifests();
        $target['accounts'][0]['balance_cents'] += 6000;
        $target['accounts'][2]['balance_cents'] -= 6000;
        $report = (new AccountingMigrationRehearsal)->reconcile($source, $mapping, $target, 4, 'legacy-company', 'site-dev-4');

        self::assertFalse($report['matched']);
        self::assertSame([
            'target_control_account_mismatch', 'account_balance_changed', 'account_balance_changed',
        ], array_column($report['differences'], 'code'));
    }

    public function test_it_rejects_reusing_one_erp_document_for_different_source_items(): void
    {
        [$source, $mapping, $target] = $this->manifests();
        $target['open_items'][1]['target_id'] = 'ACC-42';
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('target_item_already_mapped');
        (new AccountingMigrationRehearsal)->reconcile($source, $mapping, $target, 4, 'legacy-company', 'site-dev-4');
    }

    public function test_it_rejects_another_site_or_incomplete_manifest(): void
    {
        [$source, $mapping, $target] = $this->manifests();
        $service = new AccountingMigrationRehearsal;
        try {
            $service->reconcile($source, $mapping, $target, 4, 'legacy-company', 'site-dev-other');
            self::fail('A different target site must be rejected.');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('provider_or_site_mismatch', $exception->getMessage());
        }

        array_pop($source['open_items']);
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('open_items_count_invalid');
        $service->reconcile($source, $mapping, $target, 4, 'legacy-company', 'site-dev-4');
    }

    public function test_opening_plan_books_control_accounts_only_from_their_details_and_clears(): void
    {
        [$source, $mapping, $target] = $this->manifests();
        $target = $this->openingTarget($target);
        $service = new AccountingMigrationRehearsal;
        $plan = $service->plan($source, $mapping, $target, 4, 'legacy-company', 'site-dev-4', 'Migration clearing');

        self::assertTrue($plan['matched']);
        self::assertSame('Sandbox club', $plan['target_company']);
        self::assertSame(0, $plan['clearing_final_cents']);
        self::assertSame([
            ['account' => '2900 - CLUB', 'signed_cents' => -2500],
            ['account' => 'Migration clearing', 'signed_cents' => 2500],
        ], $plan['opening_journal']['lines']);
        $recipes = array_column($plan['open_item_recipes'], null, 'source_id');
        self::assertSame(2500, $recipes['44']['journal_lines'][1]['signed_cents']);
        self::assertSame(-2500, $recipes['44']['journal_lines'][0]['signed_cents']);
        self::assertSame(6000, $recipes['22']['journal_lines'][0]['signed_cents']);
        self::assertSame(-1000, $recipes['33']['journal_lines'][0]['signed_cents']);
        self::assertSame('credit_note', $recipes['33']['document_type']);
        self::assertSame('0000000042', $recipes['22']['payment_reference']);

        $source['accounts'] = array_reverse($source['accounts']);
        $source['open_items'] = array_reverse($source['open_items']);
        self::assertSame($plan, $service->plan($source, $mapping, $target, 4, 'legacy-company', 'site-dev-4', 'Migration clearing'));
    }

    public function test_opening_plan_emits_no_postings_for_a_target_with_activity_or_unmapped_party(): void
    {
        [$source, $mapping, $target] = $this->manifests();
        $target = $this->openingTarget($target);
        $target['counts']['posted_ledger_entries'] = 2;
        $target['accounts'][3]['balance_cents'] = 1000;
        array_pop($mapping['parties']);
        $mapping['counts']['parties'] = 1;
        $report = (new AccountingMigrationRehearsal)->plan($source, $mapping, $target, 4, 'legacy-company', 'site-dev-4', 'Migration clearing');

        self::assertFalse($report['matched']);
        self::assertArrayNotHasKey('opening_journal', $report);
        self::assertArrayNotHasKey('open_item_recipes', $report);
        self::assertSame([
            'opening_target_already_has_balance',
            'opening_target_ledger_not_proven_empty',
            'party_unmapped',
        ], array_column($report['differences'], 'code'));
    }

    public function test_unapplied_cash_keeps_the_original_payment_without_creating_a_maturity_date(): void
    {
        [$source, $mapping, $target] = $this->manifests();
        $source['open_items'][1]['document_type'] = 'unapplied_cash';
        $source['open_items'][1]['source_id'] = $source['open_items'][0]['source_id'];
        unset($source['open_items'][1]['due_date']);
        $source['open_items'][1]['payment_reference'] = '0000000042';
        $report = (new AccountingMigrationRehearsal)->plan($source, $mapping, $this->openingTarget($target),
            4, 'legacy-company', 'site-dev-4', 'Migration clearing');

        self::assertTrue($report['matched']);
        $receivables = array_filter($report['open_item_recipes'], static fn (array $item): bool => $item['kind'] === 'receivable');
        $recipes = array_column($receivables, null, 'document_type');
        $receipt = $recipes['unapplied_cash'];
        self::assertSame('unapplied_cash', $receipt['document_type']);
        self::assertNull($receipt['due_date']);
        self::assertSame('0000000042', $receipt['payment_reference']);
        self::assertSame(-1000, $receipt['outstanding_cents']);
        self::assertSame($recipes['invoice']['source_id'], $receipt['source_id']);
        self::assertNotSame($recipes['invoice']['reference'], $receipt['reference']);
        self::assertSame(0, $report['clearing_final_cents']);
    }

    public function test_opening_plan_rejects_reusing_a_mapped_account_as_clearing(): void
    {
        [$source, $mapping, $target] = $this->manifests();
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('clearing_account_must_be_separate');
        (new AccountingMigrationRehearsal)->plan($source, $mapping, $this->openingTarget($target), 4, 'legacy-company', 'site-dev-4', '2900 - CLUB');
    }

    public function test_supplier_advance_preserves_the_open_credit_and_a_distinct_source_reference(): void
    {
        [$source, $mapping, $target] = $this->manifests();
        $source['open_items'][] = array_replace($source['open_items'][2], [
            'document_type' => 'unapplied_cash',
            'document_number' => 'VOR-003',
            'payment_reference' => '0000001535',
            'due_date' => null,
            'total_cents' => -575,
            'outstanding_cents' => -175,
        ]);
        $source['counts']['open_items']++;
        $source['accounts'][1]['balance_cents'] += 175;
        $source['accounts'][2]['balance_cents'] -= 175;
        $result = (new AccountingMigrationRehearsal)->plan(
            $source, $mapping, $this->openingTarget($target), 4, 'legacy-company', 'site-dev-4', 'Migration clearing',
        );
        self::assertTrue($result['matched']);
        $payableItems = array_values(array_filter($result['open_item_recipes'], fn (array $row): bool => $row['kind'] === 'payable'));
        self::assertCount(2, $payableItems);
        [$bill, $advance] = $payableItems;
        self::assertNotSame($bill['reference'], $advance['reference']);
        self::assertSame($bill['source_id'], $advance['source_id']);
        self::assertSame('unapplied_cash', $advance['document_type']);
        self::assertSame('0000001535', $advance['payment_reference']);
        self::assertNull($advance['due_date']);
        self::assertSame(175, $advance['journal_lines'][0]['signed_cents']);
        self::assertSame(-175, $advance['journal_lines'][1]['signed_cents']);
        self::assertSame(0, $result['clearing_final_cents']);
    }

    private function openingTarget(array $target): array
    {
        $target['accounts'] = array_map(static fn (array $account): array => array_replace($account, ['balance_cents' => 0]), $target['accounts']);
        $target['accounts'][] = ['id' => 'Migration clearing', 'type' => 'other', 'balance_cents' => 0];
        $target['open_items'] = [];
        $target['counts'] = ['accounts' => 4, 'open_items' => 0, 'posted_ledger_entries' => 0];
        return $target;
    }

    private function manifests(): array
    {
        $common = ['version' => 1, 'tenant_id' => 4, 'company' => 'legacy-company', 'currency' => 'CHF', 'cutoff' => '2026-12-31'];
        $counts = ['accounts' => 3, 'open_items' => 3];
        $source = $common + [
            'provider' => 'bexio',
            'counts' => $counts,
            'accounts' => [
                ['id' => '1100', 'type' => 'receivable', 'balance_cents' => 5000],
                ['id' => '2000', 'type' => 'payable', 'balance_cents' => -2500],
                ['id' => '2900', 'type' => 'other', 'balance_cents' => -2500],
            ],
            'open_items' => [
                ['kind' => 'receivable', 'source_id' => '22', 'account' => '1100', 'party' => '300',
                    'document_number' => 'RE-2026-42', 'document_date' => '2026-12-15', 'due_date' => '2027-01-01',
                    'payment_reference' => '0000000042', 'outstanding_cents' => 6000, 'total_cents' => 10000],
                ['kind' => 'receivable', 'source_id' => '33', 'account' => '1100', 'party' => '300',
                    'document_number' => 'GU-2026-43', 'document_date' => '2026-12-17', 'due_date' => '2026-12-31',
                    'payment_reference' => null, 'document_type' => 'credit_note', 'outstanding_cents' => -1000, 'total_cents' => -1000],
                ['kind' => 'payable', 'source_id' => '44', 'account' => '2000', 'party' => '400',
                    'document_number' => 'BILL-12', 'document_date' => '2026-12-20', 'due_date' => '2027-01-15',
                    'payment_reference' => null, 'outstanding_cents' => 2500, 'total_cents' => 2500],
            ],
        ];
        $mapping = $common + [
            'site_id' => 'site-dev-4',
            'erpnext_company' => 'Sandbox club',
            'counts' => ['accounts' => 3, 'parties' => 2],
            'accounts' => [
                ['source' => '1100', 'target' => '1100 - CLUB'],
                ['source' => '2000', 'target' => '2000 - CLUB'],
                ['source' => '2900', 'target' => '2900 - CLUB'],
            ],
            'parties' => [
                ['kind' => 'receivable', 'source' => '300', 'target' => 'CUST-300'],
                ['kind' => 'payable', 'source' => '400', 'target' => 'SUPP-400'],
            ],
        ];
        $target = $common + [
            'provider' => 'erpnext',
            'site_id' => 'site-dev-4',
            'erpnext_company' => 'Sandbox club',
            'counts' => $counts,
            'accounts' => array_map(static fn (array $row): array => array_replace($row, ['id' => $row['id'].' - CLUB']), $source['accounts']),
            'open_items' => [
                array_replace($source['open_items'][0], ['target_id' => 'ACC-42', 'account' => '1100 - CLUB', 'party' => 'CUST-300']),
                array_replace($source['open_items'][1], ['target_id' => 'ACC-43', 'account' => '1100 - CLUB', 'party' => 'CUST-300']),
                array_replace($source['open_items'][2], ['target_id' => 'BILL-18', 'account' => '2000 - CLUB', 'party' => 'SUPP-400']),
            ],
        ];

        return [$source, $mapping, $target];
    }
}
