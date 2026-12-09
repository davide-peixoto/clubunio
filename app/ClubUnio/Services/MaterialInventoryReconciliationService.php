<?php

namespace App\ClubUnio\Services;

use App\ClubUnio\Models\{Account, Tenant};
use Illuminate\Support\Facades\{DB, Schema, Validator};

/** Historical evidence is review input, never an implicit opening balance. */
final class MaterialInventoryReconciliationService
{
    public function stage(Account $actor, Tenant $tenant): array
    {
        return DB::connection('clubunio')->transaction(function () use ($actor, $tenant) {
            Tenant::whereKey($tenant->id)->lockForUpdate()->firstOrFail();
            return app(MaterialInventoryAccess::class)->fresh(function () use ($actor, $tenant) {
                abort_unless(app(MaterialInventoryAccess::class)->capabilities($actor, $tenant)['chief'], 403);
                $db = DB::connection('clubunio'); $schema = Schema::connection('clubunio');
                $linked = [];
                if ($schema->hasTable('clubora.team_materials')) {
                    foreach ($db->table('clubora.team_materials')->where('tenant_id', $tenant->id)->orderBy('id')->get() as $material) {
                        $handovers = $db->table('clubora.team_material_handovers')->where('tenant_id', $tenant->id)->where('team_material_id', $material->id)->get();
                        $receipts = [];
                        foreach ($handovers as $handover) {
                            if ($handover->receipt_id) $linked[] = $handover->receipt_id;
                            $receipt = $db->table('clubora.material_receipts')->where('tenant_id', $tenant->id)->where('id', $handover->receipt_id)->first();
                            $returned = $db->table('clubora.material_returns')->where('tenant_id', $tenant->id)->where('receipt_id', $handover->receipt_id)->sum('quantity');
                            $receipts[] = ['handover_id' => $handover->id, 'receipt_id' => $handover->receipt_id, 'member_id' => $handover->member_id,
                                'quantity' => $handover->quantity, 'returned' => (int) $returned, 'receipt_state' => $receipt?->state,
                                'snapshot_hash' => $receipt?->snapshot_hash];
                        }
                        $events = $schema->hasTable('clubora.team_material_events')
                            ? $db->table('clubora.team_material_events')->where('tenant_id', $tenant->id)->where('team_material_id', $material->id)
                                ->get(['operation','quantity','handover_id'])->map(fn ($r) => (array) $r)->all() : [];
                        $this->stageRow($tenant, 'team_material', $material->id, ['material' => (array) $material, 'handovers' => $receipts, 'events' => $events,
                            'opening_proven' => false, 'strategy' => 'count_actual_custody_not_sum_receipts']);
                    }
                }
                foreach ($db->table('clubora.material_receipts')->where('tenant_id', $tenant->id)->whereNotIn('id', $linked)
                    ->whereNotIn('id', app(MaterialInventoryService::class)->table($tenant, 'movements')->whereNotNull('receipt_id')->select('receipt_id'))->orderBy('id')->get() as $receipt) {
                    $returns = $schema->hasTable('clubora.material_returns')
                        ? $db->table('clubora.material_returns')->where('tenant_id', $tenant->id)->where('receipt_id', $receipt->id)->get()->map(fn ($r) => (array) $r)->all() : [];
                    $this->stageRow($tenant, 'receipt', $receipt->id, ['member_id' => $receipt->member_id, 'state' => $receipt->state,
                        'snapshot' => json_decode($receipt->snapshot ?? 'null', true), 'snapshot_hash' => $receipt->snapshot_hash,
                        'returns' => $returns, 'opening_proven' => false, 'strategy' => 'count_actual_custody_not_sum_receipts']);
                }
                if ($schema->hasTable('clubora.legacy_material_receipts')) {
                    foreach ($db->table('clubora.legacy_material_receipts')->where('tenant_id', $tenant->id)->orderBy('id')->get() as $legacy) {
                        $this->stageRow($tenant, 'legacy_receipt', $legacy->id, ['member_id' => $legacy->member_id, 'title' => $legacy->title,
                            'source_id' => $legacy->source_id, 'source_hash' => $legacy->source_hash, 'state' => $legacy->source_state,
                            'original_document_id' => $legacy->original_document_id, 'signed_document_id' => $legacy->signed_document_id,
                            'original_sha256' => $legacy->original_sha256, 'signed_sha256' => $legacy->signed_sha256,
                            'opening_proven' => false, 'strategy' => 'count_actual_custody_not_sum_receipts']);
                    }
                }
                return app(MaterialInventoryService::class)->table($tenant, 'legacy_reviews')->orderBy('id')->get()
                    ->map(fn ($r) => app(MaterialInventoryService::class)->dto($r))->all();
            });
        });
    }

    private function stageRow(Tenant $tenant, string $type, int $id, array $details): void
    {
        app(MaterialInventoryService::class)->table($tenant, 'legacy_reviews')->insertOrIgnore(['tenant_id' => $tenant->id,
            'source_type' => $type, 'source_id' => $id, 'details' => json_encode($details, JSON_THROW_ON_ERROR)]);
    }

    public function reconcile(Account $actor, Tenant $tenant, int $id, array $input): array
    {
        $service = app(MaterialInventoryService::class);
        return $service->command($actor, $tenant, 'reconcile', $input, function ($command) use ($service, $actor, $tenant, $id, $input) {
            abort_unless(app(MaterialInventoryAccess::class)->capabilities($actor, $tenant)['chief'], 403);
            $data = Validator::make($input, ['article_id' => 'required|integer|min:1', 'location_id' => 'required|integer|min:1',
                'condition_code' => 'required|string|max:60', 'counted_quantity' => 'required|integer|min:0|max:1000000',
                'balance_revision' => 'required|integer|min:0', 'evidence' => 'required|string|min:10|max:3000'])->validate();
            $review = $service->row($tenant, 'legacy_reviews', $id);
            abort_unless($review->state === 'pending' && (int) $review->revision === (int) $input['revision'], 409);
            $balance = $service->table($tenant, 'balances')->where('article_id', $data['article_id'])->where('location_id', $data['location_id'])
                ->where('condition_code', $data['condition_code'])->lockForUpdate()->first();
            abort_unless((int) ($balance->revision ?? 0) === (int) $data['balance_revision'], 409);
            $diff = (int) $data['counted_quantity'] - (int) ($balance->quantity ?? 0);
            $location = $service->row($tenant, 'locations', $data['location_id']);
            $service->row($tenant, 'articles', $data['article_id']);
            abort_unless($service->table($tenant, 'lookups')->where('kind', 'conditions')->where('code', $data['condition_code'])->where('active', true)->exists(), 422);
            $result = ['id' => $command, 'operation' => 'reconcile', 'revision' => 1, 'receipt_id' => null, 'balance_ids' => $balance ? [(int) $balance->id] : []];
            if ($diff) $result = $service->move($actor, $tenant, $command, $diff > 0 ? 'reconcile' : 'stocktake_out',
                $data + ['quantity' => abs($diff), 'note' => $data['evidence']], $diff < 0 ? $location : null, $diff > 0 ? $location : null);
            $service->table($tenant, 'legacy_reviews')->where('id', $id)->update(['state' => 'resolved', 'evidence' => $data['evidence'],
                'revision' => (int) $review->revision + 1, 'command_id' => $command]);
            return $result + ['review_id' => $id];
        }, 'inventory', ['review_id' => $id]);
    }
}
