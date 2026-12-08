<?php

namespace App\ClubUnio\Services;

use App\ClubUnio\Models\Account;
use App\ClubUnio\Models\Tenant;
use Illuminate\Support\Facades\DB;

/** Local, operator-authorised classification from captured GET responses. No provider operations. */
final class ImportedInvoiceReconciliationService
{
    private function equivalent(mixed $a, mixed $b, string $column): bool
    {
        if ($column === 'positions') {
            return json_decode((string) $a, true) === json_decode((string) $b, true);
        }

        return $a === $b || ($a !== null && $b !== null && is_scalar($a) && is_scalar($b) && (string) $a === (string) $b);
    }

    public function run(Account $actor, Tenant $tenant, array $capture, string $calendarPolicy = 'separate', ?string $expected = null): array
    {
        $db = DB::connection('clubunio');

        return $db->transaction(function () use ($db, $actor, $tenant, $capture, $calendarPolicy, $expected) {
            Tenant::whereKey($tenant->id)->lockForUpdate()->firstOrFail();
            $authorize = function () use ($actor, $tenant, $capture) {
                abort_unless($actor->fresh()?->active && BexioConnectionService::canManage($actor, $tenant), 403);
                app(ModulePermissionService::class)->authorize($actor, $tenant, 'invoices', 'sync');
                // Local classification consumes only hash-verified, already owned metadata; it never uses a provider session.
                $local = ($capture['classification_only'] ?? false) === true && ($capture['source_kind'] ?? null) === 'persisted_bexio_metadata';
                if (! $local) {
                    app(BexioInvoiceImportClient::class)->assertConnection($tenant, $capture['connection_hash']);
                }
                abort_if(request()->attributes->has('clubunio_impersonation') || (request()->hasSession() && request()->session()->has(ImpersonationService::KEY)), 403);
            };
            $authorize();
            abort_unless(in_array($calendarPolicy, ['separate', 'starting', 'ending'], true)
                && preg_match('/^[a-f0-9]{64}$/D', $capture['source_sha256']) && is_array($capture['records']), 422);
            $rows = fn ($table) => $db->table('clubora.'.$table)->where('tenant_id', $tenant->id)->orderBy('id')->lockForUpdate()->get();
            $invoices = $rows('invoices')->keyBy('id');
            $lines = $rows('invoice_lines')->groupBy('invoice_id');
            $metas = $rows('bexio_invoice_imports')->where('connection_hash', $capture['connection_hash'])->keyBy('remote_id');
            $balances = $rows('bexio_balances')->where('object_type', 'invoice')->keyBy('object_id');
            $categories = $rows('invoice_categories')->where('active', true)->keyBy('code');
            $seasons = $rows('seasons')->keyBy('name');
            $statuses = $rows('invoice_statuses')->where('active', true)->keyBy('code');
            $lineStatuses = $rows('invoice_line_statuses')->where('active', true)->keyBy('code');
            $workflows = $rows('invoice_workflow_statuses')->where('active', true)->keyBy('code');
            $db->table('clubora.members')->where('tenant_id', $tenant->id)->orderBy('id')->sharedLock()->get(['id']);
            $importer = app(BexioInvoiceImportService::class);
            $members = $importer->memberIndex($tenant, $capture['connection_hash']);
            $classifier = app(ImportedInvoiceClassifier::class);
            $money = app(BexioBalanceService::class);
            $amountMode = ($capture['reconcile_original_amounts'] ?? false) === true;
            $classificationOnly = ($capture['classification_only'] ?? false) === true;
            $sourceKind = $capture['source_kind'] ?? 'provider_capture';
            abort_unless(in_array($sourceKind, ['provider_capture', 'persisted_bexio_metadata'], true), 422);
            abort_if($sourceKind === 'persisted_bexio_metadata' && ! $classificationOnly, 422);
            $classifyContribution = ($capture['classify_contribution_lines'] ?? false) === true;
            abort_if($classifyContribution && (! $classificationOnly || $sourceKind !== 'persisted_bexio_metadata'), 422);
            $repairAnnual = ($capture['repair_reversed_annual_periods'] ?? false) === true;
            abort_if($classificationOnly && $amountMode, 422);
            $financialReceipts = [];
            $baselineKey = hash_hmac('sha256', 'svs-import-baseline-v1', app('encrypter')->getKey(), true);
            $changes = [];
            $headers = [];
            $audits = [];
            $reviews = [];
            $seen = [];
            $summary = array_fill_keys(['category_assigned', 'season_assigned', 'workflow_assigned', 'payment_status_updated', 'line_status_updated', 'contribution_lines_assigned', 'bindings_confirmed', 'balances_refreshed', 'metadata_refreshed', 'native_amount_differences', 'amounts_corrected', 'cancelled_originals_confirmed', 'calendar_periods_confirmed', 'legacy_empty_archives_confirmed'], 0);
            $review = function ($reason, $invoice = null) use (&$summary, &$reviews) {
                $summary['review_reasons'][$reason] = ($summary['review_reasons'][$reason] ?? 0) + 1;
                $reviews[] = ['invoice_id' => $invoice, 'reason' => $reason];
            };
            $queue = function ($table, array $key, ?object $before, array $values, ?int $invoice) use (&$changes, &$audits) {
                $dirty = [];
                foreach ($values as $column => $value) {
                    if (! $before || ! $this->equivalent($before->$column ?? null, $value, $column)) {
                        $dirty[$column] = $value;
                    }
                }
                if (! $dirty) {
                    return false;
                }
                $changes[] = ['table' => $table, 'key' => $key, 'before' => $before, 'values' => $dirty];
                if ($invoice) {
                    $audits[$invoice] = true;
                }

                return true;
            };
            foreach ($capture['records'] as $record) {
                $remote = $record['invoice'];
                $id = BexioInvoiceImportClient::id($remote['id'] ?? null);
                abort_unless(! isset($seen[$id]), 409);
                $seen[$id] = true;
                $meta = $metas->get($id);
                if (! $meta) {
                    $review('requires_new_import');

                    continue;
                }
                $invoice = $meta->invoice_id ? $invoices->get($meta->invoice_id) : null;
                if (! $invoice) {
                    $review('no_native_invoice');

                    continue;
                }
                abort_unless(is_array($remote['positions'] ?? null), 422);
                $contact = $record['contact'];
                if (($record['contact_status'] ?? 200) !== 200 || ! is_array($contact)) {
                    $review('source_contact_unavailable', $invoice->id);

                    continue;
                }
                if ((string) ($contact['id'] ?? '') !== (string) ($remote['contact_id'] ?? '')) {
                    $review('source_contact_mismatch', $invoice->id);

                    continue;
                }
                [$member,$identity] = $importer->member($members, $contact);
                if ($identity || (int) $member->id !== (int) $invoice->member_id) {
                    $review($identity ?? 'native_member_conflict', $invoice->id);

                    continue;
                }
                $duplicate = $invoices->filter(fn ($i) => (string) $i->bexio_invoice_id === $id);
                if ($duplicate->count() !== 1 || (int) $duplicate->sole()->id !== (int) $invoice->id) {
                    $review('native_link_ambiguous', $invoice->id);

                    continue;
                }
                $currency = $record['currency'];
                if (($currency['name'] ?? null) !== 'CHF') {
                    $review('unsupported_currency', $invoice->id);

                    continue;
                }
                $status = $statuses->get((string) ($remote['kb_item_status_id'] ?? ''));
                $lineStatus = $status ? $lineStatuses->get($status->position_code) : null;
                if (! $status || ! $lineStatus) {
                    $review('status_mapping_missing', $invoice->id);

                    continue;
                }
                if ($sourceKind === 'persisted_bexio_metadata') {
                    $sourceHash = hash('sha256', json_encode([$remote, $contact['nr'] ?? null, 'CHF', $status->id, $lineStatus->id], JSON_THROW_ON_ERROR));
                    if (! in_array($meta->state, ['mirrored', 'preserved'], true)
                        || (int) $meta->member_id !== (int) $invoice->member_id
                        || ! is_string($meta->source_hash) || ! hash_equals($meta->source_hash, $sourceHash)
                        || (string) $meta->contact_id !== (string) $remote['contact_id']
                        || (string) $meta->contact_number !== (string) ($contact['nr'] ?? '')
                        || json_decode((string) $meta->positions, true) !== $remote['positions']) {
                        $review('persisted_source_snapshot_changed', $invoice->id);

                        continue;
                    }
                }
                try {
                    $balance = $money->normalize('invoice', $remote, $money->cents($remote['total'] ?? null));
                } catch (\Throwable) {
                    $review('invalid_financials', $invoice->id);

                    continue;
                }
                foreach (['is_valid_from', 'is_valid_to'] as $field) {
                    $date = $remote[$field] ?? null;
                    if ($date !== null && (! is_string($date) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/D', $date) || ! checkdate((int) substr($date, 5, 2), (int) substr($date, 8, 2), (int) substr($date, 0, 4)))) {
                        $review('invalid_provider_dates', $invoice->id);

                        continue 2;
                    }
                }
                $classification = $classifier->classify((string) ($remote['title'] ?? ''), $remote['positions'], $calendarPolicy, true, $classificationOnly && $repairAnnual);
                if ($classification['calendar_verified'] ?? false) {
                    $summary['calendar_periods_confirmed']++;
                }
                $header = [];
                if ($classification['category'] && ($category = $categories->get($classification['category']))) {
                    if ($invoice->invoice_category_id === null) {
                        $header['invoice_category_id'] = $category->id;
                        $summary['category_assigned']++;
                    } elseif ((int) $invoice->invoice_category_id !== (int) $category->id) {
                        $review('existing_category_conflict', $invoice->id);
                    }
                }
                $season = null;
                if ($classification['season']) {
                    $season = $seasons->get($classification['season']);
                    if (! $season) {
                        $review('season_not_in_catalog', $invoice->id);
                    } elseif ($invoice->season_id === null) {
                        $header['season_id'] = $season->id;
                        $summary['season_assigned']++;
                    } elseif ((int) $invoice->season_id !== (int) $season->id) {
                        $review('existing_season_conflict', $invoice->id);
                        $season = null;
                    }
                }
                foreach ($classification['reviews'] as $reason) {
                    $review($reason, $invoice->id);
                }
                if (! $classificationOnly && (int) $invoice->status_id !== (int) $status->id) {
                    $header['status_id'] = $status->id;
                    $summary['payment_status_updated']++;
                }
                $workflow = $workflows->get(match ((string) $remote['kb_item_status_id']) {
                    '7' => 'draft','19' => 'cancelled',default => 'released'
                });
                if (! $workflow) {
                    $review('workflow_mapping_missing', $invoice->id);

                    continue;
                }
                if (! $classificationOnly && (int) $invoice->workflow_status_id !== (int) $workflow->id) {
                    $header['workflow_status_id'] = $workflow->id;
                    $summary['workflow_assigned']++;
                }
                $nativeLines = $lines->get($invoice->id, collect())->where('active', true);
                $nativeTotal = (int) $invoice->rounding_cents;
                foreach ($nativeLines as $line) {
                    $nativeTotal += app(InvoiceWorkflowService::class)->cents((string) ($line->net_amount ?? '0'));
                }
                if ($amountMode && ($record['selection']['amount'] ?? false) && $nativeLines->count() === 1
                    && ! in_array((string) $remote['kb_item_status_id'], ['7', '19'], true) && $nativeTotal !== $balance['total_cents']) {
                    $line = $nativeLines->sole();
                    $project = app(ImportedInvoiceAmountProjection::class)->project($remote);
                    $baseline = $capture['financial_baselines'][(string) $line->id] ?? [];
                    $unchanged = $invoice->legacy_id && ! $meta->provider_owned && $line->legacy_id
                        && $line->created_at === $line->updated_at && $invoice->tax_mode === 'exempt' && (int) $invoice->rounding_cents === 0;
                    foreach (['gross_amount', 'discount', 'net_amount'] as $field) {
                        $unchanged = $unchanged && isset($baseline[$field])
                            && hash_equals($baseline[$field], hash_hmac('sha256', json_encode($line->$field, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION), $baselineKey));
                    }
                    if (! $project) {
                        $review('source_amount_projection_ambiguous', $invoice->id);
                    } elseif (! $unchanged) {
                        $review('local_financial_edit_or_missing_import_baseline', $invoice->id);
                    } else {
                        $values = ['gross_amount' => app(InvoiceWorkflowService::class)->decimal($project['gross_cents']),
                            'discount' => app(InvoiceWorkflowService::class)->decimal($project['discount_cents']),
                            'net_amount' => app(InvoiceWorkflowService::class)->decimal($project['net_cents'])];
                        if ($queue('invoice_lines', ['tenant_id' => $tenant->id, 'id' => $line->id], $line, $values, $invoice->id)) {
                            $summary['amounts_corrected']++;
                            $headers[$invoice->id] = $headers[$invoice->id] ?? [];
                            $financialReceipts[$invoice->id] = ['financial_line_id' => $line->id, 'financial_values' => $values];
                            $nativeTotal = $project['net_cents'];
                        }
                    }
                }
                $documentTotal = $nativeTotal;
                if ((string) $remote['kb_item_status_id'] === '19' && $nativeLines->isEmpty()) {
                    $all = $lines->get($invoice->id, collect());
                    $original = (int) $invoice->rounding_cents;
                    foreach ($all as $historical) {
                        $original += app(InvoiceWorkflowService::class)->cents((string) ($historical->net_amount ?? '0'));
                    }
                    if ($all->isNotEmpty() && $original === $balance['total_cents'] && $balance['remaining_cents'] === 0) {
                        $documentTotal = $original;
                        $summary['cancelled_originals_confirmed']++;
                    }
                }
                foreach (($classificationOnly && ! $classifyContribution) ? [] : $nativeLines as $line) {
                    $lineValues = [];
                    if (! $classificationOnly && (int) $line->status_id !== (int) $lineStatus->id) {
                        $lineValues['status_id'] = $lineStatus->id;
                        $summary['line_status_updated']++;
                    }
                    // Provider mirrors have one total-bearing line. Ancillary fees must never be counted as dues.
                    if (in_array((string) $remote['kb_item_status_id'], ['8', '9', '16', '31'], true) && $classification['contribution'] && $season && $nativeTotal === $balance['total_cents'] && $nativeLines->count() === 1 && ! $line->contribution) {
                        if ($classificationOnly && (! $meta->provider_owned || $line->legacy_id || $line->created_at !== $line->updated_at)) {
                            $review('local_contribution_edit_preserved', $invoice->id);
                        } else {
                            $lineValues['contribution'] = true;
                            $summary['contribution_lines_assigned']++;
                        }
                    }
                    if ($queue('invoice_lines', ['tenant_id' => $tenant->id, 'id' => $line->id], $line, $lineValues, $invoice->id)) {
                        $headers[$invoice->id] = $headers[$invoice->id] ?? [];
                    }
                }
                if ($documentTotal !== $balance['total_cents']) {
                    $summary['native_amount_differences']++;
                    $review('native_amount_differs_preserved', $invoice->id);
                }
                if ($header || isset($headers[$invoice->id])) {
                    $headers[$invoice->id] = array_merge($headers[$invoice->id] ?? [], $header);
                }
                if ($classificationOnly) {
                    continue;
                }
                $metadata = ['member_id' => $invoice->member_id, 'state' => $meta->provider_owned ? 'mirrored' : 'preserved', 'attention_code' => null,
                    'contact_id' => (string) $remote['contact_id'], 'contact_number' => mb_substr((string) ($contact['nr'] ?? ''), 0, 255), 'document_nr' => mb_substr((string) ($remote['document_nr'] ?? ''), 0, 255),
                    'remote_status' => (string) $remote['kb_item_status_id'], 'currency' => 'CHF', 'issued_on' => $remote['is_valid_from'] ?? null, 'due_on' => $remote['is_valid_to'] ?? null,
                    'positions' => json_encode($remote['positions'], JSON_THROW_ON_ERROR), 'source_hash' => hash('sha256', json_encode([$remote, $contact['nr'] ?? null, 'CHF', $status->id, $lineStatus->id], JSON_THROW_ON_ERROR))] + $balance;
                if ($queue('bexio_invoice_imports', ['tenant_id' => $tenant->id, 'id' => $meta->id], $meta, $metadata, $invoice->id)) {
                    $summary['metadata_refreshed']++;
                }
                if (! $meta->provider_owned && $meta->state !== 'preserved') {
                    $summary['bindings_confirmed']++;
                }
                if ($queue('bexio_balances', ['tenant_id' => $tenant->id, 'object_type' => 'invoice', 'object_id' => $invoice->id], $balances->get($invoice->id),
                    $balance + ['remote_id' => $id, 'remote_status' => (string) $remote['kb_item_status_id']], $invoice->id)) {
                    $summary['balances_refreshed']++;
                }
            }
            // Old backend invoices keep their archive and original financial state; only unambiguous categories are filled.
            $archivedIds = $classificationOnly ? app(LegacyInvoiceArchive::class)->archivedIds()->where('tenant_id', $tenant->id)->pluck('id')->flip() : collect();
            foreach ($amountMode ? [] : $invoices as $invoice) {
                if (! $invoice->legacy_id || $invoice->bexio_invoice_id || $invoice->invoice_category_id !== null) {
                    continue;
                }
                $originalLines = $lines->get($invoice->id, collect());
                if ($classificationOnly && $archivedIds->has($invoice->id) && $originalLines->isEmpty()) {
                    $summary['legacy_empty_archives_confirmed']++;

                    continue;
                }
                $positions = $originalLines->where('active', true)->map(fn ($line) => ['type' => 'KbPositionCustom', 'text' => (string) $line->description])->all();
                $class = $classifier->classify('', $positions, $calendarPolicy, true);
                if ($classificationOnly && $archivedIds->has($invoice->id) && $originalLines->isNotEmpty() && $originalLines->every(fn ($l) => (bool) $l->contribution)) {
                    $class['category'] = 'contribution';
                }
                if ($class['category'] && ($category = $categories->get($class['category']))) {
                    $headers[$invoice->id] = ['invoice_category_id' => $category->id];
                    $summary['category_assigned']++;
                } else {
                    $review('legacy_category_unresolved', $invoice->id);
                }
            }
            foreach ($headers as $id => $values) {
                $invoice = $invoices->get($id);
                $queue('invoices', ['tenant_id' => $tenant->id, 'id' => $id], $invoice, $values + ['revision' => (int) $invoice->revision + 1], $id);
            }
            $summary['changes'] = count($changes);
            $summary['invoices_changed'] = count($audits);
            $planData = [$tenant->id, $actor->id, now('Europe/Zurich')->toDateString(), $capture['source_sha256'], $capture['connection_hash'], $calendarPolicy, $amountMode, $classificationOnly, $repairAnnual, $sourceKind, $classifyContribution, $capture['financial_baselines'] ?? [],
                $changes, $categories->all(), $seasons->all(), $statuses->all(), $lineStatuses->all(), $workflows->all(), $members];
            // Database row arrival order is not an identity or a data change. Keep every value in the seal.
            $canonical = function ($value) use (&$canonical) {
                if (is_array($value)) {
                    if (! array_is_list($value)) {
                        ksort($value);
                    }

                    return array_map($canonical, $value);
                }

                return $value;
            };
            $normal = json_decode(json_encode($planData, JSON_THROW_ON_ERROR), true, 512, JSON_THROW_ON_ERROR);
            $hash = hash_hmac('sha256', json_encode($canonical($normal), JSON_THROW_ON_ERROR), (string) config('app.key'));
            if ($expected !== null) {
                abort_unless(preg_match('/^[a-f0-9]{64}$/D', $expected) && hash_equals($hash, $expected), 409);
                foreach ($changes as $change) {
                    $values = $change['values'];
                    if (in_array($change['table'], ['invoices', 'invoice_lines'], true)) {
                        $values['updated_at'] = now();
                    } else {
                        $values['observed_at'] = now();
                    }if ($change['table'] === 'bexio_invoice_imports') {
                        $values['updated_at'] = now();
                    }
                    $query = $db->table('clubora.'.$change['table'])->where($change['key']);
                    if ($change['before']) {
                        abort_unless($query->update($values) === 1, 409);
                    } else {
                        $db->table('clubora.'.$change['table'])->insert($change['key'] + $values);
                    }
                }
                foreach (array_keys($audits) as $id) {
                    $db->table('clubora.object_changes')->insert(['tenant_id' => $tenant->id, 'actor_id' => $actor->id, 'object_type' => 'invoices', 'object_id' => $id,
                        'after_value' => json_encode(['operation' => isset($financialReceipts[$id]) ? 'imported_invoice_amount_followup_20261208' : ($classificationOnly ? 'imported_invoice_classification_followup_20261209' : 'imported_invoice_reconciliation_20261208'), 'source_sha256' => $capture['source_sha256'], 'plan_hash' => $hash] + ($financialReceipts[$id] ?? []), JSON_THROW_ON_ERROR)]);
                }
                $authorize();
            }

            return ['plan_hash' => $hash, 'summary' => $summary, 'reviews' => $reviews, 'applied' => $expected !== null];
        });
    }
}
