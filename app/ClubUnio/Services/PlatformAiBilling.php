<?php

namespace App\ClubUnio\Services;

use App\ClubUnio\Models\{Account, Tenant};
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\{DB, Validator};
use Illuminate\Support\Str;

/** AI amounts are integer micro-USD until a versioned tariff converts them to CHF cents. */
final class PlatformAiBilling
{
    private function db() { return DB::connection('clubunio'); }
    private function table(string $name) { return $this->db()->table('clubora.platform_ai_'.$name); }
    public function ready(): bool { return $this->db()->getSchemaBuilder()->hasTable('clubora.platform_ai_tariffs'); }
    private function authorize(Account $actor): void
    {
        $this->rejectImpersonation();
        app(PlatformAdministrationService::class)->authorize($actor);
        abort_unless($this->ready(), 503);
    }
    private function lock(Account $actor, int $tenantId): void
    {
        $this->rejectImpersonation();
        app(PlatformAdministrationService::class)->authorize($actor, true);
        Tenant::whereKey($tenantId)->lockForUpdate()->firstOrFail();
    }
    private function rejectImpersonation(): void
    {
        abort_if(request()->attributes->has('clubunio_impersonation')
            || (request()->hasSession() && request()->session()->has(ImpersonationService::KEY)),403);
    }
    private function month(string $month, bool $closed = false): array
    {
        Validator::make(['month' => $month], ['month' => ['required', 'date_format:Y-m']])->validate();
        $start = CarbonImmutable::createFromFormat('!Y-m', $month, 'UTC');
        abort_unless($start && $start->year >= 2000 && $start->year <= 2100, 422);
        if ($closed) abort_unless($start->addMonth()->lte(CarbonImmutable::now('UTC')->startOfMonth()), 409);
        return [$start->toDateTimeString(), $start->addMonth()->toDateTimeString()];
    }
    private function reason(array $input): array
    {
        return Validator::make($input, ['reason' => 'required|string|min:10|max:500'])->validate();
    }
    private function audit(Account $actor, int $tenantId, string $action, array $details): void
    {
        $this->db()->table('clubora.platform_changes')->insert(['actor_id' => $actor->id, 'tenant_id' => $tenantId,
            'action' => $action, 'details' => json_encode($details, JSON_THROW_ON_ERROR)]);
    }
    private function hash(array $value): string { return hash('sha256', json_encode($value, JSON_THROW_ON_ERROR)); }
    private function decode(mixed $value): array { return is_array($value) ? $value : json_decode((string) $value, true, 64, JSON_THROW_ON_ERROR); }

    public function saveTariff(Account $actor, int $tenantId, array $input): int
    {
        $this->authorize($actor);
        $data = Validator::make($input, ['revision' => 'required|integer|min:0', 'effective_month' => 'required|date_format:Y-m',
            'markup_bps' => 'required|integer|min:0|max:100000', 'included_microusd' => 'required|integer|min:0|max:20000000000',
            'fx_chf_per_usd_ppm' => 'required|integer|min:1|max:2000000', 'fx_source' => 'required|string|min:3|max:250',
            'reason' => 'required|string|min:10|max:500'])->validate();
        $this->month($data['effective_month']);
        return $this->db()->transaction(function () use ($actor, $tenantId, $data) {
            $this->lock($actor, $tenantId);
            $revision = (int) ($this->table('tariffs')->where('tenant_id', $tenantId)->max('revision') ?? 0);
            abort_unless($revision === (int) $data['revision'], 409);
            abort_if($this->table('tariffs')->where('tenant_id', $tenantId)->where('effective_month', $data['effective_month'])->exists(), 409);
            // Once a month has a preview its price is immutable, including later backdated tariffs.
            abort_if($this->table('billing_previews')->where('tenant_id', $tenantId)->where('month', '>=', $data['effective_month'])->exists(), 409);
            $id = $this->table('tariffs')->insertGetId(['tenant_id' => $tenantId, 'revision' => $revision + 1,
                'effective_month' => $data['effective_month'], 'currency' => 'CHF', 'markup_bps' => $data['markup_bps'],
                'included_microusd' => $data['included_microusd'], 'fx_chf_per_usd_ppm' => $data['fx_chf_per_usd_ppm'],
                'fx_source' => $data['fx_source'], 'reason' => $data['reason'], 'actor_id' => $actor->id, 'created_at' => now()]);
            $this->audit($actor, $tenantId, 'ai.tariff.create', ['tariff_id' => $id, 'revision' => $revision + 1]);
            return $id;
        });
    }

    private function usage(int $tenantId, string $month)
    {
        [$start, $end] = $this->month($month);
        return $this->db()->table('clubora.tenant_ai_usage')->where('tenant_id', $tenantId)->where('created_at', '>=', $start)->where('created_at', '<', $end);
    }

    /** Legacy attribution stays unknown. actual_microusd is a token-price estimate, never invoice proof. */
    private function usageSnapshot(int $tenantId, string $month): array
    {
        return $this->usage($tenantId, $month)->where('mode', 'clubunio')->where('state', 'completed')->orderBy('id')->get()
            ->map(fn ($r) => ['id' => (string) $r->id, 'project_id' => $r->project_id, 'task' => $r->task,
                'feature' => $r->feature ?? null, 'model' => $r->model, 'estimate_microusd' => $r->actual_microusd === null ? null : (int) $r->actual_microusd,
                'input_tokens' => $r->input_tokens === null ? null : (int) $r->input_tokens,
                'output_tokens' => $r->output_tokens === null ? null : (int) $r->output_tokens, 'search_calls' => (int) $r->search_calls])->all();
    }

    public function report(Account $actor, int $tenantId, string $month): array
    {
        $this->authorize($actor);
        Tenant::whereKey($tenantId)->firstOrFail();
        return $this->buildReport($tenantId, $month);
    }

    /** Club administrators see their consumption and selling total, never operator evidence or margin. */
    public function clubReport(Account $actor, Tenant $tenant, string $month): array
    {
        app(TenantAiConfiguration::class)->authorize($actor, $tenant);
        abort_unless($this->ready(), 503);
        $report = $this->buildReport((int) $tenant->id, $month);
        return ['tenant_id' => (int) $tenant->id, 'month' => $month, 'groups' => $report['groups'],
            'external_provider_groups' => $report['external_provider_groups'], 'storage_last_observed_bytes' => $report['storage_last_observed_bytes'],
            'storage_is_monthly_cost' => false, 'preview' => $report['preview'] ? ['total_minor' => (int) $report['preview']->total_minor,
                'currency' => $report['preview']->currency, 'month' => $report['preview']->month] : null];
    }

    private function buildReport(int $tenantId, string $month): array
    {
        $rows = $this->usage($tenantId, $month)->get();
        $groups = [];
        foreach ($rows as $r) {
            $feature = $r->feature ?? 'legacy_unattributed';
            $key = $r->mode.'|'.$feature.'|'.$r->task;
            $groups[$key] ??= ['mode' => $r->mode, 'feature' => $feature, 'task' => $r->task, 'requests' => 0,
                'completed' => 0, 'uncertain' => 0, 'estimated_microusd' => 0, 'reserved_microusd' => 0, 'search_calls' => 0];
            $groups[$key]['requests']++;
            $groups[$key]['search_calls'] += (int) $r->search_calls;
            if ($r->state === 'completed') {
                $groups[$key]['completed']++;
                $groups[$key]['estimated_microusd'] += (int) ($r->actual_microusd ?? 0);
            } else {
                $groups[$key]['uncertain']++;
                $groups[$key]['reserved_microusd'] += (int) $r->reserved_microusd;
            }
        }
        $tariff = $this->table('tariffs')->where('tenant_id', $tenantId)->where('effective_month', '<=', $month)->orderByDesc('effective_month')->first();
        $reconciliation = $this->table('reconciliations')->where('tenant_id', $tenantId)->where('month', $month)->first();
        $preview = $this->table('billing_previews')->where('tenant_id', $tenantId)->where('month', $month)->first();
        $readiness = [];
        if (!$tariff) $readiness[] = 'tariff_required';
        if (!$reconciliation) $readiness[] = 'provider_reconciliation_required';
        elseif (!hash_equals($this->decode($reconciliation->snapshot)['usage_hash'], $this->hash($this->usageSnapshot($tenantId, $month)))) $readiness[] = 'usage_changed';
        if ($reconciliation && ($boundStatement=$this->decode($reconciliation->snapshot)['provider_statement']??null)) {
            $latest=$this->db()->getSchemaBuilder()->hasTable('clubora.platform_openai_cost_statements')
                ? $this->db()->table('clubora.platform_openai_cost_statements')->where('tenant_id',$tenantId)->where('month',$month)
                    ->where('project_id',$boundStatement['project_id'])->orderByDesc('id')->first() : null;
            if (!$latest || !hash_equals($latest->fingerprint,$boundStatement['fingerprint'])) $readiness[]='provider_statement_changed';
        }
        if (substr(now('UTC')->toDateString(), 0, 7) <= $month) $readiness[] = 'month_open';
        $storage = $this->db()->getSchemaBuilder()->hasTable('clubora.tenant_ai_stores')
            ? (int) $this->db()->table('clubora.tenant_ai_stores')->where('tenant_id', $tenantId)->where('state', '!=', 'archived')->sum('usage_bytes') : 0;
        $external = [];
        if ($this->db()->getSchemaBuilder()->hasTable('clubora.mobile_ai_work')) {
            [$start, $end] = $this->month($month);
            foreach ($this->db()->table('clubora.mobile_ai_work')->where('tenant_id', $tenantId)->whereIn('provider', ['azure_openai','azure_translator','azure_document_intelligence'])
                ->where('created_at', '>=', $start)->where('created_at', '<', $end)->get() as $row) {
                $key = $row->provider.'|'.$row->operation;
                $external[$key] ??= ['provider' => $row->provider, 'feature' => $row->provider === 'azure_document_intelligence' ? 'expense_ocr' : 'chat_'.$row->operation, 'requests' => 0,
                    'estimated_microusd' => 0, 'reserved_microusd' => 0, 'mode' => 'legacy_unknown', 'billable' => false];
                $external[$key]['requests']++;
                if ($row->state === 'succeeded') $external[$key]['estimated_microusd'] += (int) ($row->actual_microusd ?? 0);
                else $external[$key]['reserved_microusd'] += (int) $row->reserved_microusd;
            }
        }
        return ['tenant_id' => $tenantId, 'month' => $month, 'groups' => array_values($groups), 'storage_last_observed_bytes' => $storage,
            'storage_is_monthly_cost' => false, 'tariff' => $tariff, 'reconciliation' => $reconciliation, 'preview' => $preview,
            'tariff_revision' => (int) ($this->table('tariffs')->where('tenant_id', $tenantId)->max('revision') ?? 0),
            'reconciliation_candidate_ids' => array_column($this->usageSnapshot($tenantId, $month), 'id'),
            'reconciliation_scope' => ['instance_origin' => rtrim((string) config('app.url'), '/'),
                'project_ids' => $rows->pluck('project_id')->unique()->values()->all(), 'shared_project_requires_allocation' => true],
            'delivery' => $preview ? $this->table('invoice_deliveries')->where('preview_id', $preview->id)->first() : null,
            'readiness' => $readiness, 'external_provider_groups' => array_values($external),
            'invoice_configuration_ready' => config('clubunio-ai-billing.erpnext_drafts_enabled') === true
                && (string) config('clubunio-ai-billing.erpnext_company') !== '' && (string) config('clubunio-ai-billing.erpnext_item_code') !== '',
            'external_providers_require_separate_reconciliation' => true, 'support_global_cost_is_platform_expense' => true];
    }

    /** All clubs, not the dashboard's old top-30 sample. No prompt or document contents. */
    public function dashboard(Account $actor, string $month): array
    {
        $this->authorize($actor);
        $this->month($month);
        return Tenant::orderBy('name')->get()->map(fn ($tenant) => ['tenant_id' => (int) $tenant->id, 'name' => $tenant->name,
            'report' => $this->report($actor, (int) $tenant->id, $month)])->all();
    }

    /** Explicit operator attestation against provider invoice/export; estimates are not sufficient. */
    public function reconcile(Account $actor, int $tenantId, array $input): int
    {
        $this->authorize($actor);
        $data = Validator::make($input, ['month' => 'required|date_format:Y-m', 'provider_reference' => 'required_without:provider_statement_id|nullable|string|min:3|max:250',
            'evidence_sha256' => ['required_without:provider_statement_id', 'nullable', 'regex:/\A[a-f0-9]{64}\z/D'], 'usage_ids' => 'present|array|max:100000',
            'usage_ids.*' => 'required|string|max:100|distinct', 'usage_microusd' => 'required|integer|min:0|max:10000000000',
            'storage_microusd' => 'required|integer|min:0|max:10000000000', 'storage_reviewed' => 'required|accepted',
            'provider_statement_id'=>'nullable|integer|min:1', 'allocation_reason'=>'required_with:provider_statement_id|string|min:10|max:500',
            'environment_allocation_reviewed' => 'required|accepted',
            'provider_invoice_reviewed' => 'required|accepted', 'reason' => 'required|string|min:10|max:500'])->validate();
        $this->month($data['month'], true);
        return $this->db()->transaction(function () use ($actor, $tenantId, $data) {
            $this->lock($actor, $tenantId);
            $usage = $this->usageSnapshot($tenantId, $data['month']);
            $ids = array_column($usage, 'id'); $submitted = $data['usage_ids']; sort($ids); sort($submitted);
            abort_unless($ids === $submitted, 409);
            $statement=null;
            if (!empty($data['provider_statement_id'])) {
                $statement=app(PlatformOpenAiCosts::class)->allocation($actor,$tenantId,$data['month'],(int)$data['provider_statement_id'],
                    (int)$data['usage_microusd'],(int)$data['storage_microusd'],$data['allocation_reason']);
                foreach ($usage as $entry) abort_unless($entry['project_id']===$statement['project_id'],409);
                $profile=$this->db()->table('clubora.tenant_ai_connections')->where('tenant_id',$tenantId)->first();
                abort_unless($profile && $profile->mode==='clubunio' && $profile->project_id===$statement['project_id'],409);
                $data['provider_reference']='openai-cost-statement:'.$statement['id'];
                $data['evidence_sha256']=$statement['fingerprint'];
            }
            // A storage-only month is valid. Never accept inference charges for an empty usage selection.
            abort_if(!$ids && (int) $data['usage_microusd'] !== 0, 422);
            if (!$ids && (int) $data['storage_microusd'] > 0) {
                abort_unless($this->db()->getSchemaBuilder()->hasTable('clubora.tenant_ai_connections')
                    && $this->db()->table('clubora.tenant_ai_connections')->where('tenant_id', $tenantId)->where('mode', 'clubunio')->exists(), 409);
            }
            $snapshot = ['usage' => $usage, 'usage_hash' => $this->hash($usage), 'storage_reviewed' => true,
                'provider_invoice_reviewed' => true, 'environment_allocation_reviewed' => true,
                'instance_origin' => rtrim((string) config('app.url'), '/'), 'excluded_own_and_uncertain' => true];
            if ($statement) $snapshot['provider_statement']=$statement;
            $fingerprint = $this->hash([$snapshot, $data['provider_reference'], $data['evidence_sha256'], (int) $data['usage_microusd'], (int) $data['storage_microusd']]);
            $old = $this->table('reconciliations')->where('tenant_id', $tenantId)->where('month', $data['month'])->first();
            if ($old) { abort_unless(hash_equals($old->fingerprint, $fingerprint), 409); return (int) $old->id; }
            $id = $this->table('reconciliations')->insertGetId(['tenant_id' => $tenantId, 'month' => $data['month'],
                'provider_reference' => $data['provider_reference'], 'evidence_sha256' => $data['evidence_sha256'],
                'usage_microusd' => $data['usage_microusd'], 'storage_microusd' => $data['storage_microusd'],
                'snapshot' => json_encode($snapshot, JSON_THROW_ON_ERROR), 'fingerprint' => $fingerprint,
                'actor_id' => $actor->id, 'reason' => $data['reason'], 'created_at' => now()]);
            $this->audit($actor, $tenantId, 'ai.reconciliation.create', ['reconciliation_id' => $id, 'month' => $data['month']]);
            return $id;
        });
    }

    public function calculate(int $costMicrousd, array $tariff): array
    {
        abort_unless($costMicrousd >= 0 && $costMicrousd <= 20000000000 && (int) $tariff['markup_bps'] >= 0
            && (int) $tariff['markup_bps'] <= 100000 && (int) $tariff['fx_chf_per_usd_ppm'] >= 1
            && (int) $tariff['fx_chf_per_usd_ppm'] <= 2000000 && (int) $tariff['included_microusd'] >= 0, 422);
        $chargeable = max(0, $costMicrousd - (int) $tariff['included_microusd']);
        $selling = intdiv($chargeable * (10000 + (int) $tariff['markup_bps']) + 5000, 10000);
        // USD micro-units * CHF/USD ppm -> CHF cents; integer arithmetic only.
        $minor = intdiv($selling * (int) $tariff['fx_chf_per_usd_ppm'] + 5000000000, 10000000000);
        return ['provider_microusd' => $costMicrousd, 'included_microusd' => min($costMicrousd, (int) $tariff['included_microusd']),
            'selling_microusd' => $selling, 'margin_microusd' => $selling - $costMicrousd, 'total_minor' => $minor];
    }

    public function preview(Account $actor, int $tenantId, array $input): int
    {
        $this->authorize($actor); $this->reason($input);
        $data = Validator::make($input, ['month' => 'required|date_format:Y-m', 'tariff_id' => 'required|integer|min:1',
            'reconciliation_id' => 'required|integer|min:1'])->validate();
        $this->month($data['month'], true);
        return $this->db()->transaction(function () use ($actor, $tenantId, $data) {
            $this->lock($actor, $tenantId);
            $report = $this->report($actor, $tenantId, $data['month']);
            abort_unless(!$report['readiness'] && (int) $report['tariff']->id === (int) $data['tariff_id']
                && (int) $report['reconciliation']->id === (int) $data['reconciliation_id'], 409);
            $reconciliation = $report['reconciliation']; $tariff = (array) $report['tariff'];
            $amounts = $this->calculate((int) $reconciliation->usage_microusd + (int) $reconciliation->storage_microusd, $tariff);
            $snapshot = ['tariff' => $tariff, 'reconciliation_id' => (int) $reconciliation->id, 'reconciliation_fingerprint' => $reconciliation->fingerprint,
                'amounts' => $amounts, 'kind' => 'ai_monthly_preview'];
            $fingerprint = $this->hash($snapshot);
            $old = $this->table('billing_previews')->where('tenant_id', $tenantId)->where('month', $data['month'])->first();
            if ($old) { abort_unless(hash_equals($old->fingerprint, $fingerprint), 409); return (int) $old->id; }
            $id = $this->table('billing_previews')->insertGetId(['tenant_id' => $tenantId, 'month' => $data['month'],
                'tariff_id' => $tariff['id'], 'reconciliation_id' => $reconciliation->id, 'currency' => 'CHF', 'total_minor' => $amounts['total_minor'],
                'snapshot' => json_encode($snapshot, JSON_THROW_ON_ERROR), 'fingerprint' => $fingerprint, 'actor_id' => $actor->id, 'created_at' => now()]);
            $this->audit($actor, $tenantId, 'ai.preview.create', ['preview_id' => $id, 'month' => $data['month']]);
            return $id;
        });
    }

    /** Retry after uncertainty only searches by reference; it never issues a second POST. */
    public function sendDraft(Account $actor, int $tenantId, int $previewId, array $input): object
    {
        $this->authorize($actor); $this->reason($input);
        Validator::make($input, ['confirmed' => 'required|accepted', 'expected_fingerprint' => 'required|string|size:64',
            'description' => 'required|string|min:3|max:500'])->validate();
        $client = app(OwnerAiInvoiceClient::class); $destination = $client->destination();
        $owner = app(OwnerErpNextClient::class); $reference = $owner->reference('ai', $previewId);
        $lease = (string) Str::uuid();
        [$preview, $customer, $mayCreate] = $this->db()->transaction(function () use ($actor, $tenantId, $previewId, $input, $destination, $reference, $lease) {
            $this->lock($actor, $tenantId);
            $preview = $this->table('billing_previews')->where('tenant_id', $tenantId)->where('id', $previewId)->first();
            abort_unless($preview, 404);
            abort_unless(hash_equals($preview->fingerprint, $input['expected_fingerprint']) && (int) $preview->total_minor > 0, 409);
            $report = $this->report($actor, $tenantId, $preview->month);
            abort_unless(!$report['readiness'], 409);
            $customer = app(OwnerErpNextCustomers::class)->row($tenantId);
            abort_unless($customer && $customer->status === 'linked' && $customer->customer_id
                && $customer->origin === $destination['origin'] && $customer->reference === app(OwnerErpNextClient::class)->reference('tenant', $tenantId), 409);
            $old = $this->table('invoice_deliveries')->where('preview_id', $previewId)->lockForUpdate()->first();
            if ($old) {
                abort_unless($old->origin === $destination['origin'] && $old->reference === $reference && $old->customer_id === $customer->customer_id
                    && $old->company === $destination['company'] && $old->item_code === $destination['item_code'], 409);
                // A crashed request can be searched again, but never repeated as a POST.
                abort_if($old->status === 'sending' && CarbonImmutable::parse($old->updated_at)->gt(now()->subMinutes(5)), 409);
                if ($old->status === 'drafted') return [$preview, $customer, null];
                $this->table('invoice_deliveries')->where('preview_id', $previewId)->update(['status' => 'sending', 'lease_id' => $lease, 'updated_at' => now()]);
                return [$preview, $customer, false];
            }
            $this->table('invoice_deliveries')->insert(['preview_id' => $previewId, 'tenant_id' => $tenantId, ...$destination,
                'reference' => $reference, 'customer_id' => $customer->customer_id, 'status' => 'sending', 'lease_id' => $lease,
                'actor_id' => $actor->id, 'created_at' => now(), 'updated_at' => now()]);
            return [$preview, $customer, true];
        });
        if ($mayCreate === null) return $this->table('invoice_deliveries')->where('preview_id', $previewId)->first();
        try {
            app(PlatformAdministrationService::class)->authorize($actor);
            $remoteCustomer = $owner->get('Customer', $customer->customer_id);
            abort_unless(($remoteCustomer['custom_clubunio_owner_reference'] ?? null) === $customer->reference, 409);
            $remote = $client->find($reference);
            if (!$remote) {
                abort_unless($mayCreate, 409);
                app(PlatformAdministrationService::class)->authorize($actor);
                abort_unless(!$this->report($actor,$tenantId,$preview->month)['readiness'],409);
                $remote = $client->create(['doctype' => 'Sales Invoice', 'docstatus' => 0, 'customer' => $customer->customer_id,
                    'company' => $destination['company'], 'currency' => 'CHF', 'custom_clubunio_owner_reference' => $reference,
                    'posting_date' => now('Europe/Zurich')->toDateString(), 'items' => [['item_code' => $destination['item_code'],
                        'description' => $input['description'], 'qty' => 1, 'rate' => number_format((int) $preview->total_minor / 100, 2, '.', '')]]]);
            }
            $this->verifyDraft($remote, $customer->customer_id, $destination, $reference, (int) $preview->total_minor);
            $this->db()->transaction(function () use ($actor, $tenantId, $previewId, $lease, $remote) {
                $this->lock($actor, $tenantId);
                $month=$this->table('billing_previews')->where('id',$previewId)->where('tenant_id',$tenantId)->value('month');
                abort_unless(!$this->report($actor,$tenantId,$month)['readiness'],409);
                $updated = $this->table('invoice_deliveries')->where('preview_id', $previewId)->where('lease_id', $lease)->where('status', 'sending')
                    ->update(['status' => 'drafted', 'invoice_id' => $remote['name'], 'lease_id' => null, 'updated_at' => now()]);
                abort_unless($updated === 1, 409);
                $this->audit($actor, $tenantId, 'ai.invoice.draft', ['preview_id' => $previewId, 'invoice_id' => $remote['name']]);
            });
        } catch (\Throwable $e) {
            $this->table('invoice_deliveries')->where('preview_id', $previewId)->where('lease_id', $lease)
                ->update(['status' => 'attention', 'lease_id' => null, 'updated_at' => now()]);
            throw $e;
        }
        return $this->table('invoice_deliveries')->where('preview_id', $previewId)->first();
    }

    private function verifyDraft(array $remote, string $customer, array $destination, string $reference, int $minor): void
    {
        abort_unless(is_string($remote['name'] ?? null) && $remote['name'] !== '' && mb_strlen($remote['name']) <= 140
            && (int) ($remote['docstatus'] ?? -1) === 0 && ($remote['customer'] ?? null) === $customer
            && ($remote['company'] ?? null) === $destination['company'] && ($remote['currency'] ?? null) === 'CHF'
            && ($remote['custom_clubunio_owner_reference'] ?? null) === $reference && count($remote['items'] ?? []) === 1, 409);
        $line = $remote['items'][0];
        abort_unless(($line['item_code'] ?? null) === $destination['item_code'] && (float) ($line['qty'] ?? 0) === 1.0
            && is_numeric($line['rate'] ?? null) && (int) round((float) $line['rate'] * 100) === $minor
            && is_numeric($line['amount'] ?? null) && (int) round((float) $line['amount'] * 100) === $minor
            && (float) ($remote['discount_amount'] ?? 0) === 0.0 && (float) ($remote['additional_discount_percentage'] ?? 0) === 0.0, 409);
    }
}
