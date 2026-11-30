<?php

namespace App\ClubUnio\Services;

use App\ClubUnio\Models\Account;
use App\ClubUnio\Models\MaterialReceipt;
use App\ClubUnio\Models\TeamMaterial;
use App\ClubUnio\Models\TeamMaterialHandover;
use App\ClubUnio\Models\Tenant;

/** Explicit per-handover authority, never a request flag or a general documents grant. */
final class TeamMaterialReceiptScope
{
    public function __construct(private readonly int $handoverId) {}

    public function authorize(Account $actor, Tenant $tenant, ?int $receipt, string $operation, ?array $input = null): void
    {
        $handover = TeamMaterialHandover::where('tenant_id', $tenant->id)->findOrFail($this->handoverId);
        $material = TeamMaterial::where('tenant_id', $tenant->id)->findOrFail($handover->team_material_id);
        app(TeamMaterialAccess::class)->authorize($actor, $tenant, $material->team_season_id, $operation === 'create' ? 'issue' : $operation);
        abort_unless(($receipt === null && $handover->receipt_id === null) || ($receipt !== null && (int) $handover->receipt_id === $receipt), 403);
        if ($input !== null) {
            abort_unless($receipt === null && (int) ($input['member_id'] ?? 0) === (int) $handover->member_id
                && ($input['items'] ?? []) === [$this->item($material, $handover->quantity)], 403);
        }
    }

    public function item(TeamMaterial $material, int $quantity): array
    {
        return ['description' => $material->article, 'quantity' => $quantity,
            'reference' => trim($material->size.' / '.$material->number, ' /'), 'condition' => $material->condition];
    }

    public static function assertReturn(Tenant $tenant, MaterialReceipt $receipt, int $position, int $quantity): void
    {
        $handover = TeamMaterialHandover::where('tenant_id', $tenant->id)->where('receipt_id', $receipt->id)->first();
        if (! $handover) {
            return;
        }
        $material = TeamMaterial::where('tenant_id', $tenant->id)->findOrFail($handover->team_material_id);
        $row = app(TeamMaterialService::class)->balances($material)['handovers']->firstWhere('id', $handover->id);
        abort_unless($position === 1 && $row && $quantity <= $row['outstanding'], 409, trans('team_material.excess'));
    }
}
