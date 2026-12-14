<?php

namespace App\ClubUnio\Services;

use InvalidArgumentException;

/**
 * Independent reconciliation of exported, normalized accounting snapshots.
 * The rehearsal does not book, submit, or switch an accounting provider.
 */
final class AccountingMigrationRehearsal
{
    private const VERSION = 1;

    private const MAX_CENTS = 9_999_999_999_999;

    private const MAX_ROWS = 30_000;

    private const MAX_REPORTED_DIFFERENCES = 100;

    /** Build a reviewable posting and link plan from a verified opening snapshot. */
    public function plan(array $source, array $mapping, array $target, int $tenant, string $company, string $site, string $clearing): array
    {
        $this->assertIdentity($source, $mapping, $target, $tenant, $company, $site);
        $this->identifier($clearing, 'clearing_account');
        $targetCompany = $this->identifier($target['erpnext_company'] ?? null, 'target_erpnext_company');
        if (($mapping['erpnext_company'] ?? null) !== $targetCompany) {
            throw new InvalidArgumentException('erpnext_company_mapping_mismatch');
        }
        $cutoff = $source['cutoff'];
        $sourceAccounts = $this->accounts($this->rows($source, 'accounts'), 'source');
        $targetAccounts = $this->accounts($this->rows($target, 'accounts'), 'target');
        $accountMap = $this->accountMapping($this->rows($mapping, 'accounts'), $sourceAccounts, $targetAccounts);
        $parties = $this->partyMapping($this->rows($mapping, 'parties'));
        $items = $this->openItems($this->rows($source, 'open_items'), $sourceAccounts, $cutoff, 'source');
        $targetItems = $this->openItems($this->rows($target, 'open_items'), $targetAccounts, $cutoff, 'target');
        if (($targetAccounts[$clearing]['type'] ?? null) !== 'other' || in_array($clearing, $accountMap, true)) {
            throw new InvalidArgumentException('clearing_account_must_be_separate');
        }

        $report = ['difference_count' => 0, 'differences' => []];
        $this->checkLedger($report, $sourceAccounts, $items, 'source');
        foreach ($targetAccounts as $account) {
            if ($account['balance_cents'] !== 0) {
                $this->difference($report, 'opening_target_already_has_balance', $account['row']);
            }
        }
        if ($targetItems !== []) {
            $this->difference($report, 'opening_target_already_has_items');
        }
        if (($target['counts']['posted_ledger_entries'] ?? null) !== 0) {
            $this->difference($report, 'opening_target_ledger_not_proven_empty');
        }
        foreach ($items as $item) {
            if (! isset($parties[$item['kind']][$item['party']])) {
                $this->difference($report, 'party_unmapped', $item['row']);
            }
        }
        $report = [
            'version' => self::VERSION,
            'mode' => 'offline_opening_plan',
            'tenant_id' => $tenant,
            'source_company' => $company,
            'target_site' => $site,
            'target_company' => $targetCompany,
            'cutoff' => $cutoff,
            'currency' => 'CHF',
            'matched' => $report['difference_count'] === 0,
        ] + $report;
        if (! $report['matched']) {
            return $report;
        }

        return $report + $this->openingEntries($sourceAccounts, $accountMap, $parties, $items, $clearing, [$tenant, $company, $site, $targetCompany], $cutoff);
    }

    public function reconcile(array $source, array $mapping, array $target, int $tenant, string $company, string $site): array
    {
        $this->assertIdentity($source, $mapping, $target, $tenant, $company, $site);
        $cutoff = $source['cutoff'];
        $sourceAccounts = $this->accounts($this->rows($source, 'accounts'), 'source');
        $targetAccounts = $this->accounts($this->rows($target, 'accounts'), 'target');
        $accounts = $this->accountMapping($this->rows($mapping, 'accounts'), $sourceAccounts, $targetAccounts);
        $parties = $this->partyMapping($this->rows($mapping, 'parties'));
        $sourceItems = $this->openItems($this->rows($source, 'open_items'), $sourceAccounts, $cutoff, 'source');
        $targetItems = $this->openItems($this->rows($target, 'open_items'), $targetAccounts, $cutoff, 'target');
        $expectedAccountBalances = array_fill_keys(array_keys($targetAccounts), 0);
        foreach ($sourceAccounts as $id => $account) {
            $expectedAccountBalances[$accounts[$id]] += $account['balance_cents'];
        }
        $report = ['difference_count' => 0, 'differences' => []];
        $this->checkLedger($report, $sourceAccounts, $sourceItems, 'source');
        $this->checkLedger($report, $targetAccounts, $targetItems, 'target');
        foreach ($targetAccounts as $id => $account) {
            if ($account['balance_cents'] !== $expectedAccountBalances[$id]) {
                $this->difference($report, 'account_balance_changed', $account['row']);
            }
        }

        foreach ($sourceItems as $key => $sourceItem) {
            $party = $parties[$sourceItem['kind']][$sourceItem['party']] ?? null;
            if ($party === null) {
                $this->difference($report, 'party_unmapped', $sourceItem['row']);
                continue;
            }
            if (! isset($targetItems[$key])) {
                $this->difference($report, 'open_item_missing', $sourceItem['row']);
                continue;
            }
            $targetItem = $targetItems[$key];
            if ($targetItem['party'] !== $party || $targetItem['account'] !== $accounts[$sourceItem['account']]) {
                $this->difference($report, 'open_item_mapping_changed', $sourceItem['row']);
            }
            foreach (['outstanding_cents', 'total_cents', 'document_number', 'document_type', 'document_date', 'due_date', 'payment_reference'] as $field) {
                if ($sourceItem[$field] !== $targetItem[$field]) {
                    $this->difference($report, 'open_item_'.$field.'_changed', $sourceItem['row']);
                }
            }
        }
        foreach (array_diff_key($targetItems, $sourceItems) as $item) {
            $this->difference($report, 'unexpected_target_open_item', $item['row']);
        }

        return [
            'version' => self::VERSION,
            'mode' => 'offline_reconciliation',
            'cutoff' => $cutoff,
            'currency' => 'CHF',
            'matched' => $report['difference_count'] === 0,
            'source_account_count' => count($sourceAccounts),
            'target_account_count' => count($targetAccounts),
            'source_open_item_count' => count($sourceItems),
            'target_open_item_count' => count($targetItems),
        ] + $report;
    }

    private function openingEntries(array $sourceAccounts, array $accountMap, array $parties, array $items,
        string $clearing, array $identity, string $cutoff): array
    {
        $bookings = [];
        foreach ($sourceAccounts as $id => $account) {
            // Receivables and payables are booked from details further below.
            if ($account['type'] === 'other') {
                $targetAccount = $accountMap[$id];
                $bookings[$targetAccount] = ($bookings[$targetAccount] ?? 0) + $account['balance_cents'];
            }
        }
        $openingClearing = -array_sum($bookings);
        $bookings[$clearing] = $openingClearing;
        ksort($bookings, SORT_STRING);
        $lines = [];
        foreach ($bookings as $account => $amount) {
            if ($amount !== 0) {
                $lines[] = ['account' => (string) $account, 'signed_cents' => $amount];
            }
        }

        ksort($items, SORT_STRING);
        $documents = [];
        $clearingBalance = $openingClearing;
        foreach ($items as $item) {
            $kind = $item['kind'];
            $sourceId = $item['source_id'];
            $signed = $kind === 'payable' ? -$item['outstanding_cents'] : $item['outstanding_cents'];
            $account = $accountMap[$item['account']];
            $party = $parties[$kind][$item['party']];
            $referenceIdentity = $item['document_type'] === 'unapplied_cash'
                ? [...$identity, $kind, 'unapplied_cash', $sourceId] : [...$identity, $kind, $sourceId];
            $clearingBalance -= $signed;
            $documents[] = [
                'reference' => $this->planReference($referenceIdentity),
                'source_id' => $sourceId,
                'kind' => $kind,
                'source_party' => $item['party'],
                'target_party' => $party,
                'document_number' => $item['document_number'],
                'document_type' => $item['document_type'],
                'document_date' => $item['document_date'],
                'due_date' => $item['due_date'],
                'payment_reference' => $item['payment_reference'],
                'original_total_cents' => $item['total_cents'],
                'outstanding_cents' => $item['outstanding_cents'],
                'journal_lines' => [
                    ['account' => $account, 'party' => $party, 'signed_cents' => $signed],
                    ['account' => $clearing, 'signed_cents' => -$signed],
                ],
            ];
        }
        if ($clearingBalance !== 0) {
            throw new \LogicException('Opening plan does not clear after source validation.');
        }

        return [
            'clearing_account' => $clearing,
            'clearing_final_cents' => $clearingBalance,
            'opening_journal' => [
                'reference' => $this->planReference([...$identity, 'opening', $cutoff]),
                'posting_date' => $cutoff,
                'lines' => $lines,
            ],
            'open_item_recipes' => $documents,
        ];
    }

    private function planReference(array $identity): string
    {
        return 'clubunio-bexio-'.hash('sha256', json_encode($identity, JSON_THROW_ON_ERROR));
    }

    private function assertIdentity(array $source, array $mapping, array $target, int $tenant, string $company, string $site): void
    {
        $this->identifier($company, 'expected_company');
        $this->identifier($site, 'expected_site');
        foreach ([$source, $mapping, $target] as $manifest) {
            if (($manifest['version'] ?? null) !== self::VERSION
                || $tenant < 1 || ($manifest['tenant_id'] ?? null) !== $tenant
                || ($manifest['company'] ?? null) !== $company
                || ($manifest['currency'] ?? null) !== 'CHF'
                || ($manifest['cutoff'] ?? null) !== ($source['cutoff'] ?? null)) {
                throw new InvalidArgumentException('manifest_identity_mismatch');
            }
        }
        $this->date($source['cutoff'] ?? null, 'cutoff');
        if (($source['provider'] ?? null) !== 'bexio'
            || ($target['provider'] ?? null) !== 'erpnext'
            || ($target['site_id'] ?? null) !== $site
            || ($mapping['site_id'] ?? null) !== $site) {
            throw new InvalidArgumentException('provider_or_site_mismatch');
        }
    }

    private function rows(array $manifest, string $section): array
    {
        $rows = $manifest[$section] ?? null;
        if (! is_array($rows) || ! array_is_list($rows) || count($rows) > self::MAX_ROWS
            || ($manifest['counts'][$section] ?? null) !== count($rows)) {
            throw new InvalidArgumentException($section.'_count_invalid');
        }
        return $rows;
    }

    private function accounts(array $rows, string $side): array
    {
        $accounts = [];
        foreach ($rows as $index => $row) {
            $row = $this->row($row, $index);
            $id = $this->identifier($row['id'] ?? null, $side.'_account_id', $index);
            $type = $row['type'] ?? null;
            if (isset($accounts[$id]) || ! in_array($type, ['receivable', 'payable', 'other'], true)) {
                throw new InvalidArgumentException($side.'_account_invalid:'.($index + 1));
            }
            $accounts[$id] = [
                'type' => $type,
                'balance_cents' => $this->amount($row['balance_cents'] ?? null, $side.'_balance', $index),
                'row' => $index + 1,
            ];
        }
        if ($accounts === []) {
            throw new InvalidArgumentException($side.'_accounts_empty');
        }
        return $accounts;
    }

    private function accountMapping(array $rows, array $source, array $target): array
    {
        $accounts = [];
        foreach ($rows as $index => $row) {
            $row = $this->row($row, $index);
            $from = $this->identifier($row['source'] ?? null, 'mapping_account_source', $index);
            $to = $this->identifier($row['target'] ?? null, 'mapping_account_target', $index);
            if (isset($accounts[$from]) || ! isset($source[$from], $target[$to]) || $source[$from]['type'] !== $target[$to]['type']) {
                throw new InvalidArgumentException('account_mapping_invalid:'.($index + 1));
            }
            $accounts[$from] = $to;
        }
        if (count($accounts) !== count($source)) {
            throw new InvalidArgumentException('source_account_unmapped');
        }
        return $accounts;
    }

    private function partyMapping(array $rows): array
    {
        $parties = [];
        $targets = [];
        foreach ($rows as $index => $row) {
            $row = $this->row($row, $index);
            $kind = $this->kind($row['kind'] ?? null, $index);
            $from = $this->identifier($row['source'] ?? null, 'mapping_party_source', $index);
            $to = $this->identifier($row['target'] ?? null, 'mapping_party_target', $index);
            if (isset($parties[$kind][$from]) || isset($targets[$kind][$to])) {
                throw new InvalidArgumentException('ambiguous_party_mapping:'.($index + 1));
            }
            $parties[$kind][$from] = $to;
            $targets[$kind][$to] = true;
        }
        return $parties;
    }

    private function openItems(array $rows, array $accounts, string $cutoff, string $side): array
    {
        $items = [];
        $targetIds = [];
        foreach ($rows as $index => $row) {
            $row = $this->row($row, $index);
            $kind = $this->kind($row['kind'] ?? null, $index);
            $sourceId = $this->identifier($row['source_id'] ?? null, 'source_item_id', $index);
            $account = $this->identifier($row['account'] ?? null, 'open_item_account', $index);
            if (($accounts[$account]['type'] ?? null) !== $kind) {
                throw new InvalidArgumentException($side.'_open_item_identity_invalid:'.($index + 1));
            }
            $amount = $this->amount($row['outstanding_cents'] ?? null, 'open_item_outstanding', $index);
            $total = $this->amount($row['total_cents'] ?? null, 'open_item_total', $index);
            // Outstanding credits keep their sign within their receivable or payable account.
            if ($amount === 0 || $total === 0 || ($amount > 0) !== ($total > 0) || abs($amount) > abs($total)) {
                throw new InvalidArgumentException($side.'_open_item_amount_invalid:'.($index + 1));
            }
            $documentType = $row['document_type'] ?? ($amount > 0 ? 'invoice' : null);
            if (($amount > 0 && $documentType !== 'invoice')
                || ($amount < 0 && ! in_array($documentType, [null, 'credit_note', 'unapplied_cash'], true))) {
                throw new InvalidArgumentException($side.'_open_item_document_type_invalid:'.($index + 1));
            }
            if ($side === 'target') {
                $targetType = $documentType === 'unapplied_cash' ? 'journal' : $kind;
                $targetId = $targetType.':'.$this->identifier($row['target_id'] ?? null, 'target_item_id', $index);
                if (isset($targetIds[$targetId])) {
                    throw new InvalidArgumentException('target_item_already_mapped:'.($index + 1));
                }
                $targetIds[$targetId] = true;
            }
            $key = ($documentType === 'unapplied_cash' ? 'unapplied_cash:' : '').$kind.':'.$sourceId;
            if (isset($items[$key])) {
                throw new InvalidArgumentException($side.'_open_item_identity_invalid:'.($index + 1));
            }
            $documentDate = $this->date($row['document_date'] ?? null, 'open_item_document_date', $index);
            if ($documentDate > $cutoff) {
                throw new InvalidArgumentException($side.'_open_item_after_cutoff:'.($index + 1));
            }
            $items[$key] = [
                'source_id' => $sourceId,
                'kind' => $kind,
                'account' => $account,
                'party' => $this->identifier($row['party'] ?? null, 'open_item_party', $index),
                'document_number' => $this->identifier($row['document_number'] ?? null, 'open_item_document_number', $index),
                'document_type' => $documentType,
                'document_date' => $documentDate,
                'due_date' => $documentType === 'unapplied_cash' && ! isset($row['due_date'])
                    ? null : $this->date($row['due_date'] ?? null, 'open_item_due_date', $index),
                'payment_reference' => isset($row['payment_reference'])
                    ? $this->identifier($row['payment_reference'], 'open_item_payment_reference', $index) : null,
                'outstanding_cents' => $amount,
                'total_cents' => $total,
                'row' => $index + 1,
            ];
        }
        return $items;
    }

    private function checkLedger(array &$report, array $accounts, array $items, string $side): void
    {
        if (array_sum(array_column($accounts, 'balance_cents')) !== 0) {
            $this->difference($report, $side.'_trial_balance_not_zero');
        }
        $openItemsByAccount = [];
        foreach ($items as $item) {
            $account = $item['account'];
            $signed = $item['kind'] === 'payable' ? -$item['outstanding_cents'] : $item['outstanding_cents'];
            $openItemsByAccount[$account] = ($openItemsByAccount[$account] ?? 0) + $signed;
        }
        foreach ($accounts as $id => $account) {
            if ($account['type'] !== 'other' && ($openItemsByAccount[$id] ?? 0) !== $account['balance_cents']) {
                $this->difference($report, $side.'_control_account_mismatch', $account['row']);
            }
        }
    }

    private function difference(array &$report, string $code, ?int $row = null): void
    {
        if (++$report['difference_count'] <= self::MAX_REPORTED_DIFFERENCES) {
            $report['differences'][] = ['code' => $code, 'row' => $row];
        }
    }

    private function row(mixed $value, int $index): array
    {
        if (! is_array($value) || array_is_list($value)) {
            throw new InvalidArgumentException('row_invalid:'.($index + 1));
        }
        return $value;
    }

    private function kind(mixed $value, int $index): string
    {
        if (! in_array($value, ['receivable', 'payable'], true)) {
            throw new InvalidArgumentException('open_item_kind_invalid:'.($index + 1));
        }
        return $value;
    }

    private function amount(mixed $value, string $field, int $index): int
    {
        if (! is_int($value) || $value < -self::MAX_CENTS || $value > self::MAX_CENTS) {
            throw new InvalidArgumentException($field.'_invalid:'.($index + 1));
        }
        return $value;
    }

    private function date(mixed $value, string $field, ?int $index = null): string
    {
        if (! is_string($value) || ! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $value, $parts)
            || ! checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])) {
            throw new InvalidArgumentException($field.'_invalid'.($index === null ? '' : ':'.($index + 1)));
        }
        return $value;
    }

    private function identifier(mixed $value, string $field, ?int $index = null): string
    {
        if (! is_string($value) || $value === '' || strlen($value) > 180 || trim($value) !== $value
            || preg_match('/[\x00-\x1f\x7f]/', $value)) {
            throw new InvalidArgumentException($field.'_invalid'.($index === null ? '' : ':'.($index + 1)));
        }
        return $value;
    }
}
