<?php

namespace App\ClubUnio\Mobile;

use App\ClubUnio\Models\{Account, ExpenseLine, ExpenseType, Tenant};
use App\ClubUnio\Services\{DocumentUploadService, ExpenseMatchIntegrity, ExpenseService};
use Illuminate\Support\Facades\{Crypt, DB};

final class PendingRefereeLaundry
{
    public function add(Account $actor, Tenant $tenant, int $expenseId, array $input): ExpenseLine
    {
        return DB::connection('clubunio')->transaction(function () use ($actor, $tenant, $expenseId, $input) {
            $matches = app(ExpenseMatchIntegrity::class);
            $matches->lock($tenant);
            abort_unless($matches->available() && !empty($input['sfv_match_id']), 409);
            $type = ExpenseType::withoutGlobalScopes()->where('tenant_id', $tenant->id)
                ->where('active', true)->where('receipt_required', false)->find($input['expense_type_id']);
            abort_unless($type && $matches->category($tenant, $type->id) === 'laundry', 409);

            $lines = ExpenseLine::withoutGlobalScopes()->where('tenant_id', $tenant->id)->where('expense_id', $expenseId);
            $uploads = app(DocumentUploadService::class);
            $pending = $uploads->table()->where('tenant_id', $tenant->id)->where('kind', 'expense')
                ->where('state', 'pending')->whereIn('object_id', (clone $lines)->select('id'))
                ->lockForUpdate()->limit(2)->get(['id', 'created_by', 'object_id', 'encrypted_metadata']);
            abort_unless($pending->count() === 1 && (int) $pending->first()->created_by === (int) $actor->id, 409);
            $upload = $pending->first();
            $source = $lines->where('active', true)->where('match_category', 'referee')
                ->where('sfv_match_id', $input['sfv_match_id'])->lockForUpdate()->find($upload->object_id);
            $proof = json_decode(Crypt::decryptString($upload->encrypted_metadata), true, 512, JSON_THROW_ON_ERROR);
            abort_unless($source && (int) $proof['revision'] === (int) $source->revision
                && (int) $proof['expense_revision'] === (int) $input['expense_revision'], 409);

            // saveLine checks the actual header revision, create permission and the club-wide match claim.
            $line = app(ExpenseService::class)->saveLine($actor, $tenant, $expenseId, null, $input);
            // Only this paired insert may advance the upload's header proof. Its source line is unchanged.
            $proof['expense_revision'] = (int) $input['expense_revision'] + 1;
            $updated = $uploads->table()->where('tenant_id', $tenant->id)->where('id', $upload->id)
                ->where('state', 'pending')->update(['encrypted_metadata' => Crypt::encryptString(json_encode($proof, JSON_THROW_ON_ERROR))]);
            abort_unless($updated === 1, 409);
            return $line;
        });
    }
}
