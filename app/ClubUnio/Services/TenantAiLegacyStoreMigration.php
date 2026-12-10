<?php

namespace App\ClubUnio\Services;

use App\ClubUnio\Models\{Account, Tenant};
use Illuminate\Support\Facades\{DB, Http, Validator};

/** Adopt a reviewed existing index without uploading, deleting or reindexing its files. */
final class TenantAiLegacyStoreMigration
{
    /**
     * The source key hash and file count come from a private, read-only legacy
     * inventory. They are assertions, never credentials or public UI inputs.
     * All remote operations in this migration are GETs.
     */
    public function adopt(Account $actor, Tenant $tenant, array $reviewed): array
    {
        $configuration = app(TenantAiConfiguration::class);
        $configuration->authorize($actor, $tenant);
        $data = Validator::make($reviewed, [
            'remote_id' => ['required', 'regex:/^vs_[A-Za-z0-9_-]{1,90}$/D'],
            'source_key_sha256' => ['required', 'regex:/^[a-f0-9]{64}$/D'],
            'expected_completed_files' => 'required|integer|min:1',
            'name' => 'required|string|max:160',
            'purpose' => 'required|in:training,club',
        ])->validate();
        $credentials = $configuration->credentials($tenant);
        abort_unless(hash_equals($data['source_key_sha256'], hash('sha256', $credentials['key'])), 409);
        $response = Http::withToken($credentials['key'])
            ->withHeaders(['OpenAI-Project' => $credentials['project'], 'OpenAI-Beta' => 'assistants=v2'])
            ->acceptJson()->withoutRedirecting()->connectTimeout(5)->timeout(30)
            ->get('https://api.openai.com/v1/vector_stores/'.$data['remote_id']);
        abort_unless($response->successful() && $response->json('id') === $data['remote_id'], 502, trans('tenant_ai.connection_failed'));
        $scope = $response->json('metadata.clubunio_scope');
        abort_if($scope && (!is_string($scope) || !hash_equals(hash('sha256', config('app.url').'|'.$tenant->id), $scope)), 403);
        $counts = $response->json('file_counts');
        abort_unless($response->json('status') === 'completed' && is_array($counts)
            && ($counts['total'] ?? null) === (int) $data['expected_completed_files']
            && ($counts['completed'] ?? null) === (int) $data['expected_completed_files']
            && ($counts['in_progress'] ?? null) === 0 && ($counts['failed'] ?? null) === 0
            && ($counts['cancelled'] ?? null) === 0, 409);
        $usageBytes = $response->json('usage_bytes');
        abort_unless(is_int($usageBytes) && $usageBytes >= 0, 502);

        return DB::connection('clubunio')->transaction(function () use ($configuration, $actor, $tenant, $data, $credentials, $usageBytes, $counts) {
            Tenant::whereKey($tenant->id)->lockForUpdate()->firstOrFail();
            $configuration->authorize($actor, $tenant);
            $current = $configuration->credentials($tenant);
            abort_unless($current['revision'] === $credentials['revision']
                && hash_equals($current['fingerprint'], $credentials['fingerprint']), 409);
            $existing = $configuration->table('stores')->where('remote_id', $data['remote_id'])->first();
            if ($existing) {
                abort_unless((int) $existing->tenant_id === (int) $tenant->id
                    && $existing->purpose === $data['purpose'] && $existing->state === 'ready', 409);
                return ['adopted' => false, 'store_id' => (int) $existing->id, 'completed_files' => $counts['completed'],
                    'usage_bytes' => $usageBytes, 'remote_writes' => 0, 'reindexed_files' => 0];
            }
            $id = $configuration->table('stores')->insertGetId([
                'tenant_id' => $tenant->id, 'name' => $data['name'], 'purpose' => $data['purpose'],
                'remote_id' => $data['remote_id'], 'state' => 'ready', 'usage_bytes' => $usageBytes,
            ]);
            // Invalidate any operation which selected its knowledge context before adoption.
            $configuration->table()->where('tenant_id', $tenant->id)->increment('revision');
            $configuration->event($tenant, $actor, 'store.legacy_adopted', $id);

            return ['adopted' => true, 'store_id' => (int) $id, 'completed_files' => $counts['completed'],
                'usage_bytes' => $usageBytes, 'remote_writes' => 0, 'reindexed_files' => 0];
        });
    }
}
