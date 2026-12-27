<?php

namespace App\ClubUnio\Mobile;

use App\ClubUnio\Models\{Account, Tenant};
use App\ClubUnio\Services\{ExpenseService, OpenAiModels, TenantAiConfiguration};
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\{Crypt, DB, Log, Validator};
use Illuminate\Support\Str;

/** Durable local asynchronous execution; an uncertain paid attempt is never resubmitted. */
final class OpenAiExpenseOcrWork
{
    public function available(Tenant $tenant): bool
    {
        try { $this->configuration($tenant); return true; } catch (\Throwable) { return false; }
    }

    public function clientSupported(): bool
    {
        return in_array('expense-ocr-v2', array_map('trim', explode(',', substr((string) request()->header('X-ClubUnio-Mobile-Features', ''), 0, 512))), true);
    }

    private function configuration(Tenant $tenant): array
    {
        abort_unless(config('clubunio-expense-ocr.openai_enabled', true), 503, trans('expense_ocr.unavailable'));
        $credentials = app(TenantAiConfiguration::class)->credentials($tenant, true, 'expense');
        abort_unless(OpenAiModels::supports(OpenAiExpenseOcrProvider::MODEL), 503, trans('expense_ocr.unavailable'));
        return ['fingerprint' => hash('sha256', json_encode([$credentials['fingerprint'], $credentials['revision'],
            OpenAiExpenseOcrProvider::MODEL, OpenAiExpenseOcrProvider::SCHEMA, 'first-page-only'], JSON_THROW_ON_ERROR)), 'mode' => $credentials['mode']];
    }

    private function table()
    {
        return DB::connection('clubunio')->table('clubora.mobile_ai_work');
    }

    private function draft(Account $actor, Tenant $tenant, string $id, int $revision): array
    {
        abort_unless(app(ExpenseService::class)->portalAllowed($actor, $tenant), 403);
        app(\App\ClubUnio\Services\TenantAiPolicy::class)->authorize($actor, $tenant, 'expense_ocr');
        $row = app(MobileExpenseReceipts::class)->owned($actor, $tenant, $id);
        abort_unless($row->state === 'clean' && $row->bytes_encrypted && (int) $row->revision === $revision
            && now()->isBefore($row->expires_at) && $row->scanned_at && is_string($row->scanner_version) && $row->scanner_version !== '', 409, trans('expense_ocr.source_changed'));
        abort_unless((int) $row->byte_count > 0 && (int) $row->byte_count <= 4194304 && strlen($row->bytes_encrypted) <= 10*1024*1024
            && in_array($row->mime_type, ['application/pdf','image/jpeg','image/png'], true), 422, trans('expense_ocr.source_changed'));
        $bytes = Crypt::decryptString($row->bytes_encrypted);
        abort_unless(strlen($bytes) === (int) $row->byte_count && hash_equals($row->sha256, hash('sha256', $bytes)), 409, trans('expense_ocr.source_changed'));
        return [$row, $bytes];
    }

    private function source(object $work, array $payload): array
    {
        $session = DB::connection('clubunio')->table('clubora.mobile_sessions')->where('id', $payload['session'])
            ->where('account_id', $work->account_id)->whereNull('revoked_at')->where('expires_at', '>', now())->sharedLock()->first();
        abort_unless($session, 401);
        // Local after-response execution keeps the original request in memory. Reuse the
        // authoritative authenticator, including current MFA/password/security stamps.
        // A detached worker without that authenticated request fails closed.
        $actor = app(MobileSessions::class)->authenticate(request());
        abort_unless((int) $actor->id === (int) $work->account_id && request()->attributes->get('mobile.session')?->id === $payload['session'], 401);
        $tenant = Tenant::withoutGlobalScopes()->whereKey($work->tenant_id)->firstOrFail();
        app(MobileAccess::class)->enter($actor, $tenant);
        abort_unless(config('clubunio-mobile.native_expenses_enabled', false), 503, trans('expense_ocr.unavailable'));
        $config = $this->configuration($tenant);
        abort_unless(hash_equals($payload['configuration'], $config['fingerprint']), 409, trans('expense_ocr.source_changed'));
        [$draft, $bytes] = $this->draft($actor, $tenant, $payload['draft_id'], $payload['draft_revision']);
        abort_unless(hash_equals($draft->sha256, $payload['sha256']) && $draft->scanner_version === $payload['scanner_version']
            && CarbonImmutable::parse($draft->scanned_at)->utc()->toIso8601String() === $payload['scanned_at'], 409, trans('expense_ocr.source_changed'));
        return [$actor, $tenant, $draft, $bytes, $config];
    }

    public function execute(Account $actor, Tenant $tenant, string $receipt, array $input): array
    {
        abort_unless($this->clientSupported(), 503, trans('expense_ocr.update_required'));
        $data = Validator::make($input, ['request_key' => 'required|uuid', 'draft_revision' => 'required|integer|min:1', 'consent' => 'required|accepted'])->validate();
        $fresh = app(MobileSessions::class)->authenticate(request());
        $session = request()->attributes->get('mobile.session');
        abort_unless($session, 401);
        abort_unless((int) $fresh->id === (int) $actor->id, 401);
        app(MobileAccess::class)->enter($fresh, $tenant);
        [$draft] = $this->draft($fresh, $tenant, $receipt, (int) $data['draft_revision']);
        $configuration = $this->configuration($tenant);
        $payload = ['session' => $session->id, 'draft_id' => $receipt, 'draft_revision' => (int) $data['draft_revision'],
            'sha256' => $draft->sha256, 'scanner_version' => $draft->scanner_version,
            'scanned_at' => CarbonImmutable::parse($draft->scanned_at)->utc()->toIso8601String(), 'configuration' => $configuration['fingerprint']];
        $fingerprint = hash('sha256', json_encode($payload, JSON_THROW_ON_ERROR));
        $work = DB::connection('clubunio')->transaction(function () use ($actor, $tenant, $data, $payload, $fingerprint) {
            Tenant::withoutGlobalScopes()->whereKey($tenant->id)->lockForUpdate()->firstOrFail();
            $query = $this->table()->where('tenant_id', $tenant->id)->where('account_id', $actor->id);
            $old = (clone $query)->where('request_key', $data['request_key'])->first();
            if ($old) {
                abort_unless($old->operation === 'expense_ocr' && $old->provider === OpenAiExpenseOcrProvider::WORK_PROVIDER
                    && hash_equals($old->fingerprint, $fingerprint), 409, trans('expense_ocr.source_changed'));
                return $old;
            }
            $same = (clone $query)->where('operation', 'expense_ocr')->where('provider', OpenAiExpenseOcrProvider::WORK_PROVIDER)->where('fingerprint', $fingerprint)->orderBy('created_at')->first();
            if ($same) {
                abort_unless(in_array($same->state, ['queued','running','succeeded'], true), 409, trans('expense_ocr.attention'));
                return $same;
            }
            abort_if((clone $query)->where('operation', 'expense_ocr')->where('created_at', '>=', now('Europe/Zurich')->startOfDay()->toIso8601String())->count()
                >= max(1, min(100, (int) config('clubunio-expense-ocr.daily_requests_per_account', 10))), 429, trans('expense_ocr.daily_limit'));
            $id = (string) Str::uuid();
            // Only TenantAiGateway reserves the shared monetary budget; this row is the execution/provenance ledger.
            $this->table()->insert(['id' => $id, 'tenant_id' => $tenant->id, 'account_id' => $actor->id, 'request_key' => $data['request_key'],
                'fingerprint' => $fingerprint, 'provider' => OpenAiExpenseOcrProvider::WORK_PROVIDER, 'operation' => 'expense_ocr', 'state' => 'queued',
                'revision' => $payload['draft_revision'], 'reserved_microusd' => 0, 'model' => OpenAiExpenseOcrProvider::MODEL.'@'.OpenAiExpenseOcrProvider::SCHEMA,
                'result_encrypted' => Crypt::encryptString(json_encode($payload, JSON_THROW_ON_ERROR))]);
            return $this->table()->where('id', $id)->firstOrFail();
        });
        $this->source($work, $payload);
        if ($work->state === 'succeeded') return $this->result($work, true, $receipt, (int) $data['draft_revision']);
        if (in_array($work->state, ['queued','running'], true)) {
            if (CarbonImmutable::parse($work->created_at)->lt(now()->subMinutes(10))) {
                $this->table()->where('id', $work->id)->whereIn('state', ['queued','running'])->update(['state' => 'attention']);
                abort(409, trans('expense_ocr.attention'));
            }
            if ($work->state === 'queued' && config('clubunio-expense-ocr.dispatch_after_response', true)) {
                DB::connection('clubunio')->afterCommit(fn () => app()->terminating(fn () => $this->process($work->id)));
            }
            return ['state' => 'pending', 'retry_after' => 2];
        }
        abort(409, trans('expense_ocr.attention'));
    }

    public function process(string $id): void
    {
        $work = $this->table()->where('id', $id)->where('provider', OpenAiExpenseOcrProvider::WORK_PROVIDER)->first();
        if (! $work || $work->state !== 'queued') return;
        try {
            $payload = json_decode(Crypt::decryptString($work->result_encrypted), true, 16, JSON_THROW_ON_ERROR);
            $claimed = DB::connection('clubunio')->transaction(function () use ($work, $payload) {
                Tenant::withoutGlobalScopes()->whereKey($work->tenant_id)->lockForUpdate()->firstOrFail();
                $this->source($work, $payload);
                return $this->table()->where('id', $work->id)->where('state', 'queued')->update(['state' => 'running']) === 1;
            });
            if (! $claimed) return;
            [$actor, $tenant, $draft, $bytes, $configuration] = $this->source($work, $payload);
            $result = app(OpenAiExpenseOcrProvider::class)->analyze($tenant, $bytes, $draft->mime_type, $work->id, fn () => $this->source($work, $payload));
            $usage = $result['_usage']; unset($result['_usage']);
            $result['meta']['mode'] = $configuration['mode'];
            $result['_source'] = array_intersect_key($payload, array_flip(['draft_id','draft_revision','sha256','scanner_version','scanned_at']));
            DB::connection('clubunio')->transaction(function () use ($work, $payload, $result, $usage) {
                Tenant::withoutGlobalScopes()->whereKey($work->tenant_id)->lockForUpdate()->firstOrFail();
                $this->source($work, $payload);
                $this->table()->where('id', $work->id)->where('state', 'running')->update(['state' => 'succeeded',
                    'actual_microusd' => OpenAiModels::cost(OpenAiExpenseOcrProvider::MODEL, $usage['input'], $usage['output']),
                    'input_tokens' => $usage['input'], 'output_tokens' => $usage['output'],
                    'result_encrypted' => Crypt::encryptString(json_encode($result, JSON_THROW_ON_ERROR))]);
            });
        } catch (\Throwable) {
            $potentiallyPaid = app(TenantAiConfiguration::class)->table('usage')->where('tenant_id', $work->tenant_id)->where('id', $work->id)->exists();
            $this->table()->where('id', $work->id)->whereIn('state', ['queued','running'])->update(['state' => $potentiallyPaid ? 'attention' : 'rejected', 'actual_microusd' => $potentiallyPaid ? null : 0]);
            Log::warning('clubunio.expense_ocr.attention', ['work_id' => $work->id, 'provider' => OpenAiExpenseOcrProvider::WORK_PROVIDER]);
        }
    }

    private function result(object $work, bool $cached, string $receipt, int $revision): array
    {
        $value = json_decode(Crypt::decryptString($work->result_encrypted), true, 32, JSON_THROW_ON_ERROR);
        $source = $value['_source'] ?? null; unset($value['_source']);
        abort_unless(is_array($source) && $source['draft_id'] === $receipt && $source['draft_revision'] === $revision, 409, trans('expense_ocr.source_changed'));
        return ['state' => 'succeeded', 'cached' => $cached] + $value + (config('clubunio-expense-provenance.enabled', false) ? ['provenance' => [
            'work_id' => $work->id, 'draft_id' => $receipt, 'draft_revision' => $revision, 'source_sha256' => $source['sha256']]] : []);
    }
}
