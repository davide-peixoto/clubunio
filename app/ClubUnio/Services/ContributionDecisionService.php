<?php

namespace App\ClubUnio\Services;

use App\ClubUnio\Models\Account;
use App\ClubUnio\Models\ContributionPrimaryTeam;
use App\ClubUnio\Models\Invoice;
use App\ClubUnio\Models\InvoiceLine;
use App\ClubUnio\Models\Member;
use App\ClubUnio\Models\Season;
use App\ClubUnio\Models\Tenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/** A read-only comparison precedes every explicit contribution decision. */
final class ContributionDecisionService
{
    private function fail(string $key): never
    {
        throw ValidationException::withMessages(['contribution' => trans('contribution_decisions.'.$key)]);
    }

    private function actor(Account $actor, Tenant $tenant): Account
    {
        $fresh = Account::whereKey($actor->id)->where('active', true)->where('api_only', false)->first();
        abort_unless($fresh, 403);
        app(ModulePermissionService::class)->authorize($fresh, $tenant, 'contributions', 'view');

        return $fresh;
    }

    public function preview(Account $actor, Tenant $tenant, int $memberId, int $seasonId, ?int $primaryTeamId = null): array
    {
        return app(BackofficeReadContext::class)->withoutSnapshot(fn () => $this->context($this->actor($actor, $tenant), $tenant, $memberId, $seasonId, $primaryTeamId)['public']);
    }

    private function context(Account $actor, Tenant $tenant, int $memberId, int $seasonId, ?int $primaryTeamId, ?array $inspection = null): array
    {
        $member = app(MemberAccessService::class)->activeMembers($tenant)->findOrFail($memberId);
        $season = Season::where('tenant_id', $tenant->id)->where('active', true)->findOrFail($seasonId);
        $players = $member->teamPlayers()->where('tenant_id', $tenant->id)->where('active', true)
            ->whereHas('teamSeason', fn ($q) => $q->where('tenant_id', $tenant->id)->where('active', true)->where('season_id', $seasonId))
            ->with('teamSeason.team')->orderBy('id')->get();
        $teams = $players->map(fn ($p) => ['id' => (int) $p->team_season_id,
            'label' => $p->teamSeason?->team?->name.' / '.$p->teamSeason?->label])->unique('id')->values()->all();
        $snapshot = app(ContributionPolicyService::class)->snapshot($tenant, $seasonId, [$memberId]);
        $teamMode = $snapshot['policy']?->basis === 'team';
        foreach ($teams as &$team) {
            $team['price_label'] = null;
            $team['gross_cents'] = null;
            $rates = $snapshot['rates']->where('team_season_id', $team['id']);
            if ($teamMode && $rates->count() === 1 && $rates->first()->price) {
                $team['price_label'] = $rates->first()->price->name;
                try {
                    $team['gross_cents'] = app(InvoiceWorkflowService::class)->cents((string) $rates->first()->price->amount);
                } catch (ValidationException) {
                    // The selected calculation reports an invalid amount; never display a guessed rate.
                }
            }
        }
        unset($team);
        if ($primaryTeamId !== null && (! $teamMode || $primaryTeamId < 1 || ! in_array($primaryTeamId, array_column($teams, 'id'), true))) {
            $this->fail('invalid_team');
        }
        if ($teamMode && $primaryTeamId === null) {
            $saved = $snapshot['primaries']->get($memberId, collect());
            if ($saved->count() === 1 && in_array((int) $saved->first()->team_season_id, array_column($teams, 'id'), true)) {
                $primaryTeamId = (int) $saved->first()->team_season_id;
            } elseif (count($teams) === 1) {
                $primaryTeamId = $teams[0]['id'];
            }
        }
        $existingLines = InvoiceLine::where('tenant_id', $tenant->id)->where('active', true)->where('contribution', true)
            ->whereHas('invoice', fn ($q) => $q->where('tenant_id', $tenant->id)->where('active', true)
                ->where('member_id', $memberId)->where('season_id', $seasonId))->with('invoice.workflowStatus')->orderBy('id')->get();
        if ($existingLines->isNotEmpty()) {
            app(ModulePermissionService::class)->authorize($actor, $tenant, 'invoices', 'view');
        }
        $line = $existingLines->first();
        $invoice = $line?->invoice;
        $calculation = null;
        $error = null;
        if ($teamMode && count($teams) > 1 && $primaryTeamId === null) {
            $error = trans('contribution_decisions.select_primary');
        } else {
            try {
                $calculation = app(ContributionInvoiceService::class)->preview($actor, $tenant, $memberId, $seasonId, $primaryTeamId);
            } catch (ValidationException $e) {
                $error = collect($e->errors())->flatten()->first();
            }
        }
        if ($existingLines->count() > 1) {
            $error = trans('contribution_decisions.ambiguous_existing');
        }
        $adjustment = ['editable' => false, 'reason' => 'contribution_decisions.no_existing', 'source' => 'local', 'fingerprint' => null];
        $existing = null;
        if ($invoice && $line) {
            $adjustment = $inspection ?? app(ContributionInvoiceAdjustmentService::class)->inspect($actor, $tenant, $invoice, $line);
            if ($inspection === null && $adjustment['source'] === 'bexio' && config('clubunio-contribution-adjustments.enabled') === true) {
                $adjustment = array_replace($adjustment, app(ContributionBexioAdjustmentService::class)->inspect($actor, $tenant, $invoice, $line));
            }
            $money = app(InvoiceWorkflowService::class);
            $existing = ['id' => (int) $invoice->id, 'line_id' => (int) $line->id,
                'gross_cents' => null, 'discount_cents' => null, 'net_cents' => null,
                'workflow' => $invoice->workflowStatus?->code, 'bexio_id' => $invoice->bexio_invoice_id];
            try {
                $existing['gross_cents'] = $money->cents((string) $line->gross_amount);
                $existing['discount_cents'] = $money->cents((string) ($line->discount ?? '0'));
                $existing['net_cents'] = $money->cents((string) $line->net_amount);
            } catch (ValidationException) {
                $error = trans('contribution_decisions.invalid_existing_amounts');
                $adjustment['editable'] = false;
                $adjustment['reason'] = 'contribution_decisions.invalid_existing_amounts';
            }
        }
        $exceptions = [];
        if ($member->honorary) {
            $exceptions[] = 'contribution_decisions.honorary';
        }
        if ($member->free_membership) {
            $exceptions[] = 'contribution_decisions.free_membership';
        }
        if ($calculation && $calculation['discount_cents'] > 0 && ! $member->honorary && ! $member->free_membership) {
            $exceptions[] = 'contribution_decisions.family_discount';
        }
        if (count($teams) > 1) {
            $exceptions[] = 'contribution_decisions.multiple_teams';
        }
        if ($existing) {
            $exceptions[] = 'contribution_decisions.existing_contribution';
        }
        $pending = $invoice ? $this->pending($tenant, $invoice) : null;
        if ($pending) {
            $adjustment['editable'] = false;
            $adjustment['reason'] = 'contribution_decisions.pending_adjustment';
        } elseif ($adjustment['source'] === 'bexio' && $calculation && $calculation['net_cents'] <= 0) {
            $adjustment['editable'] = false;
            $adjustment['reason'] = 'contribution_decisions.remote_zero';
        }
        $choices = $existingLines->count() > 1 ? [] : ($existing ? ['keep'] : []);
        if (! $error && $calculation) {
            if (! $existing && empty($calculation['creation_blocker'])) {
                $choices[] = 'create';
            } elseif ($adjustment['editable'] && empty($calculation['creation_blocker'])
                && ! app(AdmissionContributionService::class)->invoiceSnapshot($tenant, $invoice)) {
                $choices[] = 'adjust';
            }
        }
        if ($pending) {
            $choices = [];
        }
        $key = (string) config('app.key');
        if ($key === '') {
            $this->fail('conflict');
        }
        $fingerprint = hash_hmac('sha256', json_encode([
            $actor->id, $tenant->id, now('Europe/Zurich')->toDateString(), $member->getAttributes(), $season->getAttributes(),
            $players->map->getAttributes()->all(), $snapshot, $primaryTeamId,
            $existingLines->map(fn ($l) => [$l->getAttributes(), $l->invoice?->getAttributes()])->all(),
            $calculation['fingerprint'] ?? null, $adjustment['fingerprint'], $pending ? (array) $pending : null,
        ], JSON_THROW_ON_ERROR), $key);
        $public = ['member_id' => $memberId, 'member' => $member->display_name, 'season_id' => $seasonId, 'season' => $season->name,
            'team_mode' => $teamMode, 'teams' => $teams, 'primary_team_id' => $primaryTeamId,
            'calculation' => $calculation, 'error' => $error, 'existing' => $existing, 'adjustment' => $adjustment,
            'pending_operation' => $pending ? ['id' => (int) $pending->id, 'state' => $pending->state,
                'can_reconcile' => (int) $pending->actor_id === (int) $actor->id && $pending->state !== 'pending'
                    && config('clubunio-contribution-adjustments.enabled') === true] : null,
            'delta_cents' => $existing && $calculation && $existing['net_cents'] !== null ? $calculation['net_cents'] - $existing['net_cents'] : null,
            'exceptions' => $exceptions, 'fingerprint' => $fingerprint, 'allowed_choices' => $choices];

        return ['public' => $public, 'invoice' => $invoice, 'line' => $line];
    }

    public function apply(Account $actor, Tenant $tenant, int $memberId, int $seasonId, ?int $primaryTeamId, string $choice, string $fingerprint): Invoice
    {
        abort_if(request()->attributes->get('clubunio_impersonation') !== null
            || (request()->hasSession() && request()->session()->has(ImpersonationService::KEY)), 403);
        if (! in_array($choice, ['create', 'keep', 'adjust'], true) || ! preg_match('/^[a-f0-9]{64}$/D', $fingerprint)) {
            $this->fail('conflict');
        }

        return app(BackofficeReadContext::class)->withoutSnapshot(function () use ($actor, $tenant, $memberId, $seasonId, $primaryTeamId, $choice, $fingerprint) {
            $actor = $this->actor($actor, $tenant);
            app(ModulePermissionService::class)->authorize($actor, $tenant, 'contributions', $choice === 'create' ? 'create' : 'update');
            // Provider reads/credential refresh must finish before the local write transaction.
            $preflight = $this->context($actor, $tenant, $memberId, $seasonId, $primaryTeamId)['public'];
            if (! hash_equals($preflight['fingerprint'], $fingerprint) || ! in_array($choice, $preflight['allowed_choices'], true)) {
                $this->fail('conflict');
            }
            if ($choice === 'adjust' && $preflight['adjustment']['source'] === 'bexio') {
                $invoice = Invoice::where('tenant_id', $tenant->id)->where('member_id', $memberId)->where('season_id', $seasonId)->findOrFail($preflight['existing']['id']);
                $line = $invoice->activeLines()->where('tenant_id', $tenant->id)->findOrFail($preflight['existing']['line_id']);
                $remote = app(ContributionBexioAdjustmentService::class);
                $operation = $remote->prepare($actor, $tenant, $invoice, $line, $preflight['calculation'] + ['confirmed' => true],
                    $preflight['primary_team_id'], $fingerprint, $preflight['adjustment']);

                return $remote->execute($actor, $tenant, (int) $operation->id);
            }

            return DB::connection('clubunio')->transaction(function () use ($actor, $tenant, $memberId, $seasonId, $primaryTeamId, $choice, $fingerprint, $preflight) {
                Tenant::whereKey($tenant->id)->lockForUpdate()->firstOrFail();
                Member::where('tenant_id', $tenant->id)->whereKey($memberId)->lockForUpdate()->firstOrFail();
                $actor = $this->actor($actor, $tenant);
                app(ModulePermissionService::class)->authorize($actor, $tenant, 'contributions', $choice === 'create' ? 'create' : 'update');
                $context = $this->context($actor, $tenant, $memberId, $seasonId, $primaryTeamId, $preflight['adjustment']);
                $plan = $context['public'];
                if (! hash_equals($plan['fingerprint'], $fingerprint) || ! in_array($choice, $plan['allowed_choices'], true)) {
                    $this->fail('conflict');
                }
                if ($plan['team_mode'] && $plan['primary_team_id'] !== null) {
                    $primary = ContributionPrimaryTeam::where('tenant_id', $tenant->id)->where('season_id', $seasonId)->where('member_id', $memberId)->first();
                    if (! $primary || ! $primary->active || (int) $primary->team_season_id !== $plan['primary_team_id']) {
                        app(ContributionPolicyService::class)->save($actor, $tenant, ContributionPrimaryTeam::class, $primary?->id,
                            ['season_id' => $seasonId, 'member_id' => $memberId, 'team_season_id' => $plan['primary_team_id'],
                                'active' => true, 'revision' => $primary?->revision]);
                    }
                }
                $invoice = $context['invoice'];
                if ($choice === 'create') {
                    $fresh = app(ContributionInvoiceService::class)->preview($actor, $tenant, $memberId, $seasonId, $plan['primary_team_id']);
                    $invoice = app(ContributionInvoiceService::class)->create($actor, $tenant, $memberId, $seasonId, $fresh['fingerprint'], $plan['primary_team_id']);
                } elseif ($choice === 'adjust') {
                    $invoice = app(ContributionInvoiceAdjustmentService::class)->apply($actor, $tenant, $invoice, $context['line'],
                        $plan['calculation'] + ['confirmed' => true, 'decision_primary_team_id' => $plan['primary_team_id']], $plan['adjustment']['fingerprint']);
                }
                DB::connection('clubunio')->table('clubora.object_changes')->insert([
                    'tenant_id' => $tenant->id, 'actor_id' => $actor->id, 'object_type' => 'invoices', 'object_id' => $invoice->id,
                    'after_value' => json_encode(['action' => 'contribution_decision', 'choice' => $choice, 'member_id' => $memberId,
                        'season_id' => $seasonId, 'primary_team_id' => $plan['primary_team_id'], 'decision_fingerprint' => $fingerprint,
                        'calculation_fingerprint' => $plan['calculation']['fingerprint'] ?? null,
                        'old_net_cents' => $plan['existing']['net_cents'] ?? null, 'new_net_cents' => $plan['calculation']['net_cents'] ?? null], JSON_THROW_ON_ERROR),
                ]);

                return $invoice;
            });
        });
    }

    private function pending(Tenant $tenant, Invoice $invoice): ?object
    {
        if (! Schema::connection('clubunio')->hasTable('clubora.contribution_bexio_adjustments')) {
            return null;
        }

        return DB::connection('clubunio')->table('clubora.contribution_bexio_adjustments')->where('tenant_id', $tenant->id)
            ->where('invoice_id', $invoice->id)->where('state', '<>', 'accepted')->orderByDesc('id')->first();
    }

    public function reconcile(Account $actor, Tenant $tenant, int $memberId, int $seasonId): Invoice
    {
        abort_if(request()->attributes->get('clubunio_impersonation') !== null
            || (request()->hasSession() && request()->session()->has(ImpersonationService::KEY)), 403);

        return app(BackofficeReadContext::class)->withoutSnapshot(function () use ($actor, $tenant, $memberId, $seasonId) {
            $actor = $this->actor($actor, $tenant);
            app(ModulePermissionService::class)->authorize($actor, $tenant, 'contributions', 'update');
            app(ModulePermissionService::class)->authorize($actor, $tenant, 'invoices', 'update');
            $plan = $this->context($actor, $tenant, $memberId, $seasonId, null)['public'];
            if (! ($plan['pending_operation']['can_reconcile'] ?? false)) {
                $this->fail('pending_adjustment');
            }

            return app(ContributionBexioAdjustmentService::class)->reconcile($actor, $tenant, $plan['pending_operation']['id']);
        });
    }
}
