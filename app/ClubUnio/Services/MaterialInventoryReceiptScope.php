<?php

namespace App\ClubUnio\Services;

use App\ClubUnio\Models\{Account, Tenant};
use Illuminate\Support\Facades\DB;

/** Only an already recorded, locked inventory movement can issue this exact receipt. */
final class MaterialInventoryReceiptScope
{
    public function __construct(private readonly int $movementId) {}

    private function movement(Tenant $tenant): object
    {
        return app(MaterialInventoryService::class)->row($tenant, 'movements', $this->movementId);
    }

    public function payload(Tenant $tenant): array
    {
        $movement = $this->movement($tenant);
        $snapshot = json_decode($movement->snapshot, true, flags: JSON_THROW_ON_ERROR);
        $to = $snapshot['to']; $article = $snapshot['article'];
        return ['revision' => 0, 'member_id' => $to['member_id'] ?? $to['accountable_member_id'],
            'title' => trans('material_inventory.receipt_title'), 'handover_on' => now('Europe/Zurich')->toDateString(),
            'note' => $snapshot['note'], 'items' => array_map(function ($row) {
                $item = json_decode($row->snapshot, true, flags: JSON_THROW_ON_ERROR)['article'];
                return ['description' => $item['name'], 'quantity' => (int) $row->quantity,
                    'reference' => trim(($item['number'] ?? '').' / '.($item['size'] ?? ''), ' /'), 'condition' => $row->condition_code];
            }, $this->related($tenant))];
    }

    private function related(Tenant $tenant): array
    {
        $movement = $this->movement($tenant);
        $service = app(MaterialInventoryService::class);
        $command = $service->row($tenant, 'commands', $movement->command_id);
        if (! in_array($command->operation, ['transfer_bundle','dress_transfer'], true)) return [$movement];
        return $service->table($tenant, 'movements')->where('command_id', $command->id)->where('operation', 'transfer')
            ->where('from_location_id', $movement->from_location_id)->where('to_location_id', $movement->to_location_id)->orderBy('id')->get()->all();
    }

    public function authorize(Account $actor, Tenant $tenant, ?int $receipt, string $operation, ?array $input = null): void
    {
        abort_unless(DB::connection('clubunio')->transactionLevel() > 0 && in_array($operation, ['create','issue'], true), 403);
        $movement = $this->movement($tenant);
        $command = app(MaterialInventoryService::class)->row($tenant, 'commands', $movement->command_id);
        abort_unless((int) $command->actor_id === (int) $actor->id && $command->result === null, 403);
        abort_unless(($receipt === null && $movement->receipt_id === null) || ($receipt !== null && (int) $movement->receipt_id === $receipt), 403);
        if ($input !== null) abort_unless($input === $this->payload($tenant), 403);
        $access = app(MaterialInventoryAccess::class);
        $caps = $access->capabilities($actor, $tenant);
        abort_unless($caps['view'] && ! request()->attributes->has('clubunio_impersonation'), 403);
        if ($movement->operation === 'season_transfer') abort_unless($caps['season_close'], 403);
        else $access->authorizeTransfer($actor, $tenant,
            app(MaterialInventoryService::class)->row($tenant, 'locations', $movement->from_location_id),
            app(MaterialInventoryService::class)->row($tenant, 'locations', $movement->to_location_id));
    }

    public function snapshotContext(Tenant $tenant): array
    {
        $snapshot = ['movement_id' => $this->movementId] + json_decode($this->movement($tenant)->snapshot, true, flags: JSON_THROW_ON_ERROR);
        $snapshot['items'] = array_map(fn ($row) => json_decode($row->snapshot, true, flags: JSON_THROW_ON_ERROR), $this->related($tenant));
        return $snapshot;
    }
}
