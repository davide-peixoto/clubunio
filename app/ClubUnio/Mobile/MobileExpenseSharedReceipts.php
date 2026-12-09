<?php

namespace App\ClubUnio\Mobile;

use App\ClubUnio\Models\{Account, ExpenseLine, Tenant};
use App\ClubUnio\Services\{ExpenseService, TenantDocumentStorage};
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;

final class MobileExpenseSharedReceipts
{
    public function stage(Account $actor, Tenant $tenant, array $input, ?UploadedFile $file): array
    {
        abort_unless(app(ExpenseService::class)->portalAllowed($actor, $tenant), 403);
        abort_unless(config('clubunio-mobile.uploads_enabled') && app(TenantDocumentStorage::class)->canUpload($tenant), 503);
        $drafts = app(MobileExpenseReceipts::class);
        if ($input['kind'] === 'file') {
            abort_unless($file, 422);
            $metadata = $drafts->stage($actor, $tenant, $input['client_id'], $file);
            $old = $drafts->owned($actor, $tenant, $metadata['receiptToken']);
            $this->visibleBinding($actor, $tenant, $old);
            abort_unless($old->source_kind === null || $old->source_kind === 'file', 409, trans('expense_share.draft_unavailable'));
            $sha = hash_file('sha256', $file->getRealPath());
            $drafts->table($tenant)->where('id', $old->id)->update(['source_kind' => 'file', 'source_sha256' => $sha]);
            return $metadata + $this->binding($old) + ['sourceKind' => 'file', 'sourceSha256' => $sha, 'suggestion' => (object) []];
        }
        $mail = app(SharedExpenseMail::class)->parse($input['kind'], $file ? $file->get() : $input['text'], $input);
        $name = 'mail-'.$mail['sha256'].'.pdf';
        $drafts->expire($tenant);
        $old = $drafts->table($tenant)->where('account_id', $actor->id)->where('client_id', $input['client_id'])->first();
        $source = ['sourceKind' => $input['kind'], 'sourceSha256' => $mail['sha256'], 'suggestion' => (object) $mail['suggestion']];
        if ($old) {
            // A stable source digest avoids re-rendering PDFs whose creation metadata changes.
            abort_unless($old->source_kind === $input['kind'] && is_string($old->source_sha256) && hash_equals($old->source_sha256, $mail['sha256']) && Crypt::decryptString($old->filename_encrypted) === $name && $old->mime_type === 'application/pdf' && in_array($old->state, ['clean', 'bound'], true), 409, trans('expense_share.draft_unavailable'));
            $this->visibleBinding($actor, $tenant, $old);
            return $drafts->metadata($old) + $this->binding($old) + $source;
        }
        $held = $drafts->table($tenant)->where('state', 'clean');
        abort_if((clone $held)->count() >= 100 || (int) (clone $held)->sum('byte_count') >= 104857600, 429);
        $temp = tempnam(sys_get_temp_dir(), 'cu-share-');
        abort_unless($temp, 503);
        chmod($temp, 0600);
        try {
            $pdf = app(SharedExpenseMail::class)->pdf($mail);
            abort_unless(file_put_contents($temp, $pdf) === strlen($pdf), 503);
            $metadata = $drafts->stage($actor, $tenant, $input['client_id'], new UploadedFile($temp, $name, 'application/pdf', null, true));
            $drafts->table($tenant)->where('id', $metadata['receiptToken'])->update(['source_kind' => $input['kind'], 'source_sha256' => $mail['sha256']]);
            return $metadata + $source;
        } finally { unlink($temp); }
    }

    private function visibleBinding(Account $actor, Tenant $tenant, object $row): void
    {
        if ($row->state !== 'bound') return;
        $line = ExpenseLine::withoutGlobalScopes()->where('tenant_id', $tenant->id)->where('active', true)->findOrFail($row->bound_line_id);
        app(ExpenseService::class)->visible($actor, $tenant)->findOrFail($line->expense_id);
    }

    private function binding(object $row): array
    {
        if ($row->state !== 'bound') return [];
        return ['boundExpenseId' => (int) ExpenseLine::withoutGlobalScopes()->where('tenant_id', $row->tenant_id)->whereKey($row->bound_line_id)->value('expense_id'), 'boundLineId' => (int) $row->bound_line_id];
    }
}
