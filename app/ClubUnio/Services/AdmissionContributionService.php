<?php
namespace App\ClubUnio\Services;

use App\ClubUnio\Models\{Account, Invoice, InvoiceLine, RegistrationProcess, Season, Tenant};
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\{Crypt, DB, Validator};
use Illuminate\Validation\ValidationException;

/** Season-specific intake terms, not a permanent free-membership flag or an automatic invoice correction. */
class AdmissionContributionService
{
    public function policy(Account $actor, Tenant $tenant, array $input): void
    {
        $data = Validator::make($input, ['season_id' => 'required|integer', 'revision' => 'required|integer|min:0', 'reduced_from' => 'nullable|date_format:Y-m-d',
            'reduced_percent' => 'required|integer|between:0,100', 'family_mode' => 'required|in:strongest,combine'])->validate();
        DB::connection('clubunio')->transaction(function () use ($actor, $tenant, $data) {
            Tenant::whereKey($tenant->id)->lockForUpdate()->firstOrFail();
            app(ModulePermissionService::class)->authorize($actor->fresh(), $tenant, 'contributions', 'update');
            $season = Season::where('tenant_id', $tenant->id)->where('active', true)->findOrFail($data['season_id']);
            if (! empty($data['reduced_from']) && ($data['reduced_from'] < CarbonImmutable::parse($season->starts_on)->toDateString() || $data['reduced_from'] > CarbonImmutable::parse($season->ends_on)->toDateString())) $this->fail('invalid_cutoff');
            $table = DB::connection('clubunio')->table('clubora.admission_contribution_policies');
            $row = (clone $table)->where('tenant_id', $tenant->id)->where('season_id', $season->id)->first();
            if ((int) ($row->revision ?? 0) !== (int) $data['revision']) $this->fail('stale');
            $values = ['reduced_from' => array_key_exists('reduced_from', $data) ? $data['reduced_from'] : ($row->reduced_from ?? null),
                'reduced_percent' => (int) $data['reduced_percent'], 'family_mode' => $data['family_mode']];
            if ($row && $row->reduced_from === $values['reduced_from'] && (int) $row->reduced_percent === $values['reduced_percent'] && $row->family_mode === $values['family_mode']) return;
            $values += ['revision' => ($row->revision ?? 0) + 1, 'updated_at' => now()];
            $table->updateOrInsert(['tenant_id' => $tenant->id, 'season_id' => $season->id], $values);
            $this->audit($actor, $tenant, 'admission_contribution_policies', (int) (clone $table)->where('tenant_id', $tenant->id)->where('season_id', $season->id)->value('id'), ['season_id' => $season->id] + $values);
        });
    }

    public function approve(Account $actor, Tenant $tenant, int $registration, array $input): void
    {
        if (array_diff(array_keys($input), ['revision', 'process_revision', 'mode', 'percentage', 'fixed_amount', 'partner_name', 'reason'])) $this->fail('invalid_fields');
        $data = Validator::make($input, ['revision' => 'required|integer|min:0', 'process_revision' => 'required|integer|min:1', 'mode' => 'required|in:standard,percentage,fixed,cooperation',
            'percentage' => 'required_if:mode,percentage|nullable|integer|between:0,100', 'fixed_amount' => 'required_if:mode,fixed|nullable|numeric|min:0|max:999999999.99|decimal:0,2',
            'partner_name' => 'required_if:mode,cooperation|nullable|string|max:255', 'reason' => 'required|string|min:10|max:2000'])->validate();
        DB::connection('clubunio')->transaction(function () use ($actor, $tenant, $registration, $data) {
            Tenant::whereKey($tenant->id)->lockForUpdate()->firstOrFail();
            $actor = $actor->fresh();
            app(ModulePermissionService::class)->authorize($actor, $tenant, 'contributions', 'approve');
            $p = RegistrationProcess::where('tenant_id', $tenant->id)->where('registration_id', $registration)->lockForUpdate()->firstOrFail();
            if ($p->completed_at) throw ValidationException::withMessages(['process' => trans('registration_process.closed')]);
            if ((int) $p->revision !== (int) $data['process_revision']) $this->fail('stale');
            if ($p->stage !== 'accepted' || ! in_array($p->license_state, ['confirmed', 'not_required'], true)) $this->fail('license_pending');
            $db = DB::connection('clubunio');
            if ($db->table('clubora.invoice_lines as l')->join('clubora.invoices as i', fn ($j) => $j->on('i.id', '=', 'l.invoice_id')->on('i.tenant_id', '=', 'l.tenant_id'))
                ->where('l.tenant_id', $tenant->id)->where('l.active', true)->where('l.contribution', true)->where('i.active', true)
                ->where('i.member_id', $p->member_id)->where('i.season_id', $p->season_id)->exists()) $this->fail('already_invoiced');
            $table = $db->table('clubora.admission_contribution_terms');
            $key = ['tenant_id' => $tenant->id, 'member_id' => $p->member_id, 'season_id' => $p->season_id];
            $row = (clone $table)->where($key)->first();
            if ((int) ($row->revision ?? 0) !== (int) $data['revision']) $this->fail('stale');
            $policy = $db->table('clubora.admission_contribution_policies')->where('tenant_id', $tenant->id)->where('season_id', $p->season_id)->first();
            $values = ['process_id' => $p->id, 'mode' => $data['mode'], 'percentage' => $data['mode'] === 'percentage' ? $data['percentage'] : null,
                'fixed_cents' => $data['mode'] === 'fixed' ? app(InvoiceWorkflowService::class)->cents((string) $data['fixed_amount']) : null,
                'partner_name' => $data['mode'] === 'cooperation' ? trim($data['partner_name']) : null, 'reason_encrypted' => Crypt::encryptString(trim($data['reason'])),
                'policy_revision' => $policy->revision ?? 0, 'approved_by' => $actor->id, 'approved_at' => now(), 'revision' => ($row->revision ?? 0) + 1, 'updated_at' => now()];
            $table->updateOrInsert($key, $values);
            $this->audit($actor, $tenant, 'admission_contribution_terms', (int) (clone $table)->where($key)->value('id'), ['mode' => $values['mode'], 'process_id' => $p->id, 'revision' => $values['revision'],
                'approval_encrypted' => Crypt::encryptString(json_encode($values + ['entry_on' => $p->agreed_entry_on?->toDateString()], JSON_THROW_ON_ERROR))]);
        });
    }

    public function context(Tenant $tenant, int $member, int $season): ?array
    {
        if (! app(RegistrationProcessService::class)->installed()) return null;
        $processes = RegistrationProcess::where('tenant_id', $tenant->id)->where('member_id', $member)->where('season_id', $season)->where('stage', 'accepted')->get()->reject(fn ($process) => $process->completed_at);
        if ($processes->isEmpty()) return null;
        if ($processes->count() !== 1) $this->fail('ambiguous_admission');
        $p = $processes->sole(); $db = DB::connection('clubunio');
        $terms = $db->table('clubora.admission_contribution_terms')->where('tenant_id', $tenant->id)->where('member_id', $member)->where('season_id', $season)->first();
        $policy = $db->table('clubora.admission_contribution_policies')->where('tenant_id', $tenant->id)->where('season_id', $season)->first();
        $blocker = ! in_array($p->license_state, ['confirmed', 'not_required'], true) ? 'license_pending'
            : (! $terms || (int) $terms->policy_revision !== (int) ($policy->revision ?? 0) ? 'approval_pending' : null);
        return ['process_id' => $p->id, 'process_revision' => $p->revision, 'license_state' => $p->license_state, 'entry_on' => $p->agreed_entry_on?->toDateString(),
            'terms' => $terms ? array_diff_key((array) $terms, ['reason_encrypted' => true]) : null, 'policy' => $policy ? (array) $policy : null, 'blocker' => $blocker];
    }

    public function calculation(array $context, int $gross, int $familyDiscount, bool $exempt): array
    {
        $terms = $context['terms']; $policy = $context['policy'];
        if (($terms['mode'] ?? null) === 'fixed' && (int) $terms['fixed_cents'] > $gross) $this->fail('fixed_exceeds_base');
        $percentage = $terms['percentage'] ?? (($policy['reduced_from'] ?? null) && $context['entry_on'] >= $policy['reduced_from'] ? $policy['reduced_percent'] : 100);
        $target = match ($terms['mode'] ?? 'standard') {
            'fixed' => min($gross, (int) $terms['fixed_cents']), 'cooperation' => 0,
            default => intdiv($gross * (int) $percentage + 50, 100),
        };
        $net = $exempt ? 0 : (($policy['family_mode'] ?? 'strongest') === 'combine' ? max(0, $target - $familyDiscount) : min($target, max(0, $gross - $familyDiscount)));
        return ['net_cents' => $net, 'discount_cents' => $gross - $net, 'admission_terms' => $context, 'creation_blocker' => $context['blocker'] ?? ($net === 0 ? 'exempt_complete' : null)];
    }

    public function assertBillable(Tenant $tenant, int $member, int $season): void
    {
        $context = $this->context($tenant, $member, $season);
        if ($context && $context['blocker']) $this->fail($context['blocker']);
        if (($context['terms']['mode'] ?? null) === 'cooperation') $this->fail('exempt_complete');
    }

    public function assertInvoice(Tenant $tenant, Invoice $invoice): void
    {
        $snapshot = $this->invoiceSnapshot($tenant, $invoice);
        if ($snapshot) {
            $calculation = $snapshot['calculation'];
            $processes = RegistrationProcess::where('tenant_id', $tenant->id)->where('member_id', $calculation['member_id'])
                ->where('season_id', $calculation['season_id'])->where('stage', 'accepted')->get();
            if ($processes->count() !== 1 || (int) $processes->sole()->id !== (int) $calculation['admission_terms']['process_id']) $this->fail('snapshot_mismatch');
            if (! in_array($processes->sole()->license_state, ['confirmed', 'not_required'], true)) $this->fail('license_pending');
            $lines = $invoice->activeLines()->where('tenant_id', $tenant->id)->where('contribution', true)->get();
            if ((int) $invoice->tenant_id !== (int) $tenant->id || (int) $invoice->member_id !== (int) $calculation['member_id']
                || (int) $invoice->season_id !== (int) $calculation['season_id'] || $lines->count() !== 1
                || (int) $lines->sole()->id !== (int) $snapshot['line_id']) $this->fail('snapshot_mismatch');
            $line = $lines->sole(); $money = app(InvoiceWorkflowService::class);
            foreach (['gross_amount' => 'gross_cents', 'discount' => 'discount_cents', 'net_amount' => 'net_cents'] as $field => $key) {
                if ($money->cents((string) ($line->$field ?? '0')) !== $calculation[$key]) $this->fail('snapshot_mismatch');
            }
            return;
        }
        if ($invoice->member_id && $invoice->season_id && $invoice->activeLines()->where('tenant_id', $tenant->id)->where('contribution', true)->exists()) {
            $this->assertBillable($tenant, (int) $invoice->member_id, (int) $invoice->season_id);
            if ($this->context($tenant, (int) $invoice->member_id, (int) $invoice->season_id)) $this->fail('snapshot_missing');
        }
    }

    public function captureInvoice(Account $actor, Tenant $tenant, Invoice $invoice, InvoiceLine $line, array $calculation): void
    {
        if (empty($calculation['admission_terms'])) return;
        $snapshot = ['version' => 1, 'line_id' => (int) $line->id, 'calculation' => $calculation];
        $this->validateSnapshot($snapshot);
        DB::connection('clubunio')->table('clubora.admission_invoice_snapshots')->insert([
            'tenant_id' => $tenant->id, 'invoice_id' => $invoice->id, 'invoice_line_id' => $line->id,
            'calculation_encrypted' => Crypt::encryptString(json_encode($snapshot, JSON_THROW_ON_ERROR)), 'created_by' => $actor->id,
        ]);
    }

    public function invoiceSnapshot(Tenant $tenant, Invoice $invoice): ?array
    {
        $db = DB::connection('clubunio');
        if ($db->getSchemaBuilder()->hasTable('clubora.admission_invoice_snapshots')) {
            $row = $db->table('clubora.admission_invoice_snapshots')->where('tenant_id', $tenant->id)->where('invoice_id', $invoice->id)->first();
            if ($row) {
                try { $snapshot = json_decode(Crypt::decryptString($row->calculation_encrypted), true, 512, JSON_THROW_ON_ERROR); }
                catch (\Throwable) { $this->fail('snapshot_mismatch'); }
                $this->validateSnapshot($snapshot);
                if ((int) $row->invoice_line_id !== $snapshot['line_id']) $this->fail('snapshot_mismatch');
                return $snapshot;
            }
        }
        if (! app(RegistrationProcessService::class)->installed()) return null;
        // Pre-snapshot pilot drafts already recorded the complete approved calculation at creation.
        // Read only that original evidence, never reconstruct an approval from today's policy.
        $snapshots = [];
        foreach ($db->table('clubora.object_changes')->where('tenant_id', $tenant->id)->where('object_type', 'invoices')->where('object_id', $invoice->id)->orderBy('id')->get() as $row) {
            $value = json_decode($row->after_value ?? '', true);
            if (($value['action'] ?? null) === 'contribution_draft' && ! empty($value['calculation']['admission_terms'])) {
                $snapshot = ['version' => 1, 'line_id' => $value['line_id'], 'calculation' => $value['calculation']];
                $this->validateSnapshot($snapshot); $snapshots[] = $snapshot;
            }
        }
        if (count($snapshots) > 1) $this->fail('snapshot_mismatch');
        return $snapshots[0] ?? null;
    }

    private function validateSnapshot(mixed $snapshot): void
    {
        $c = $snapshot['calculation'] ?? null;
        if (! is_array($snapshot) || ($snapshot['version'] ?? null) !== 1 || ! is_int($snapshot['line_id'] ?? null)
            || ! is_array($c) || ! is_int($c['member_id'] ?? null) || ! is_int($c['season_id'] ?? null)
            || ! is_int($c['gross_cents'] ?? null) || ! is_int($c['discount_cents'] ?? null) || ! is_int($c['net_cents'] ?? null)
            || $c['net_cents'] <= 0 || $c['discount_cents'] < 0 || $c['gross_cents'] - $c['discount_cents'] !== $c['net_cents']
            || empty($c['admission_terms']['process_id']) || empty($c['admission_terms']['terms']['approved_by'])
            || empty($c['admission_terms']['terms']['approved_at']) || ! empty($c['creation_blocker'])
            || ! empty($c['admission_terms']['blocker']) || ($c['admission_terms']['terms']['mode'] ?? null) === 'cooperation') $this->fail('snapshot_mismatch');
    }

    private function audit(Account $a, Tenant $t, string $type, int $id, array $values): void
    {
        DB::connection('clubunio')->table('clubora.object_changes')->insert(['tenant_id' => $t->id, 'actor_id' => $a->id, 'object_type' => $type, 'object_id' => $id, 'after_value' => json_encode($values, JSON_THROW_ON_ERROR)]);
    }
    private function fail(string $key): never { throw ValidationException::withMessages(['contribution' => trans('admission_contributions.errors.'.$key)]); }
}
