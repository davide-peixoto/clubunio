<?php

namespace App\ClubUnio\Services;

use App\ClubUnio\Models\{Account, Tenant, MemberChangeRequest, ExpenseStatus};
use App\ClubUnio\Resources\{MemberChangeRequestResource, ExpenseResource};
use Illuminate\Support\Facades\{DB, Validator};
use Illuminate\Support\Collection;

class ApprovalQueue
{
    public function kinds(Account $actor, Tenant $tenant): array
    {
        abort_unless(app(WorkspaceAccess::class)->allowed($actor, $tenant), 403);
        $permissions = app(ModulePermissionService::class);
        $kinds = [];
        foreach (['expense' => ['expenses','approve'], 'change' => ['member_changes','approve'], 'bus' => ['bus','approve'], 'pitch' => ['competitions','update']] as $kind => [$module,$operation]) {
            if (! $permissions->allows($actor, $tenant, $module, 'view') || ! $permissions->allows($actor, $tenant, $module, $operation)) continue;
            if ($kind === 'pitch' && ! app(OwnerSupport::class)->allows($actor, $tenant)
                && ! in_array(DB::connection('clubunio')->table('clubora.tenant_accounts')->where('tenant_id', $tenant->id)->where('account_id', $actor->id)->value('role'), ['admin','office'], true)) continue;
            if ($kind === 'expense' && ! ExpenseResource::canViewAny()) continue;
            if ($kind === 'change' && ! MemberChangeRequestResource::canViewAny()) continue;
            $kinds[$kind] = trans('workspace.kind_'.$kind);
        }
        return $kinds;
    }

    private function query(Account $actor, Tenant $tenant, string $kind)
    {
        abort_unless(isset($this->kinds($actor, $tenant)[$kind]), 403);
        return match ($kind) {
            'expense' => app(ExpenseService::class)->visible($actor, $tenant)->where('active', true)
                ->whereHas('status', fn ($q) => $q->where('tenant_id', $tenant->id)->where('code', 'F')),
            'change' => MemberChangeRequestResource::getEloquentQuery()->where('tenant_id', $tenant->id)->where('state', 'pending'),
            'bus' => app(BusReservationService::class)->visible($actor, $tenant)->where('status', 'ANGEFRAGT')->where('ends_at', '>', now()->toIso8601String()),
            'pitch' => DB::connection('clubunio')->table('clubora.pitch_requests')->where('tenant_id', $tenant->id)->where('status','pending'),
        };
    }

    public function counts(Account $actor, Tenant $tenant): array
    {
        $counts = [];
        foreach ($this->kinds($actor, $tenant) as $kind => $label) $counts[$kind] = ['label' => $label, 'count' => $this->query($actor, $tenant, $kind)->count()];
        return $counts;
    }

    public function rows(Account $actor, Tenant $tenant, string $kind, int $page): array
    {
        $query = $this->query($actor, $tenant, $kind);
        $count = (clone $query)->count();
        $page = max(1, min($page, max(1, (int) ceil($count / 10))));
        $records = $query->orderBy('id')->offset(($page - 1) * 10)->limit(10)->get();
        $rows = $this->summaries($tenant, $kind, $records);
        return compact('rows','count','page');
    }

    private function summaries(Tenant $tenant, string $kind, Collection $records): array
    {
        if ($records->isEmpty()) return [];
        $db = DB::connection('clubunio');
        $teams = $db->table('clubora.team_seasons as ts')->leftJoin('clubora.teams as t', fn ($j) => $j->on('t.id','ts.team_id')->on('t.tenant_id','ts.tenant_id'))
            ->where('ts.tenant_id',$tenant->id)->whereIn('ts.id',$records->pluck('team_season_id')->filter())
            ->get(['ts.id','ts.label','ts.season_id','t.name'])->keyBy('id');
        $seasons = $db->table('clubora.seasons')->where('tenant_id',$tenant->id)
            ->whereIn('id',$records->pluck('season_id')->merge($teams->pluck('season_id'))->filter())->pluck('name','id');
        $members = \App\ClubUnio\Models\Member::where('tenant_id',$tenant->id)->whereIn('id',$records->pluck('member_id')->filter())
            ->get(['id','member_number','legacy_id','company','first_name','last_name'])->keyBy('id');
        $creators = collect();
        if (in_array($kind,['expense','bus'],true)) {
            // Only a recorded creation may identify the creator; never substitute the owner.
            $audit = $db->table('clubora.object_changes')->where('tenant_id',$tenant->id)
                ->where('object_type',$kind === 'expense' ? 'expenses' : 'bus_reservations')
                ->whereIn('object_id',$records->pluck('id'))->whereNull('before_value')->orderBy('id')->get(['object_id','actor_id','after_value']);
            foreach ($audit as $entry) {
                $values = json_decode($entry->after_value ?? '',true);
                $creation = is_array($values) && ($kind === 'bus' ? ($values['action'] ?? null) === 'create'
                    : isset($values['member_id'],$values['team_season_id']) && ! isset($values['operation']));
                if ($creation && ! $creators->has($entry->object_id)) $creators->put($entry->object_id,$entry->actor_id);
            }
        } else {
            $creators = $records->pluck($kind === 'change' ? 'requested_by' : 'requester_account_id','id');
        }
        $accounts = $db->table('clubora.accounts as a')->join('clubora.tenant_accounts as ta','ta.account_id','a.id')
            ->where('ta.tenant_id',$tenant->id)->whereIn('a.id',$creators->filter())->pluck('a.display_name','a.id');
        $amounts = $kind === 'expense' ? $db->table('clubora.expense_lines')->where('tenant_id',$tenant->id)->where('active',true)
            ->whereIn('expense_id',$records->pluck('id'))->groupBy('expense_id')->selectRaw('expense_id, SUM(amount) as total')->pluck('total','expense_id') : collect();
        $resources = collect();
        if ($kind === 'bus') $resources = $db->table('clubora.buses')->where('tenant_id',$tenant->id)->whereIn('id',$records->pluck('bus_id'))->pluck('name','id');
        if ($kind === 'pitch') $resources = $db->table('clubora.training_options')->where('tenant_id',$tenant->id)->whereIn('id',$records->pluck('field_id'))->get()
            ->mapWithKeys(fn ($row) => [$row->id => app(LookupTranslations::class)->label('training_options',$row,tenant:$tenant->id)]);
        $missing = trans('workspace.not_recorded');
        return $records->map(function ($row) use ($kind,$teams,$seasons,$members,$creators,$accounts,$amounts,$resources,$missing) {
            $member = $members->get($row->member_id ?? null)?->display_name;
            $team = $teams->get($row->team_season_id ?? null);
            $facts = [];
            if (in_array($kind,['expense','change','bus'],true)) $facts[] = ['label'=>trans('workspace.person'),'value'=>$member ?: $missing];
            if ($kind !== 'change') {
                $facts[] = ['label'=>trans('workspace.team'),'value'=>($team?->name ?: $team?->label) ?: $missing];
                $facts[] = ['label'=>trans('workspace.season'),'value'=>$seasons->get($row->season_id ?? $team?->season_id) ?: $missing];
            }
            if ($kind === 'expense') $facts[] = ['label'=>trans('workspace.amount'),'value'=>$amounts->has($row->id)
                ? ModulePresentation::money((int) round((float) $amounts->get($row->id)*100)) : trans('workspace.no_active_lines')];
            if (in_array($kind,['bus','pitch'],true)) {
                $start = $kind === 'bus' ? $row->starts_at : $row->date.' '.$row->starts_at;
                $end = $kind === 'bus' ? $row->ends_at : \Carbon\CarbonImmutable::parse($start,'Europe/Zurich')->addMinutes($row->duration_minutes)->toIso8601String();
                $facts[] = ['label'=>trans('workspace.start'),'value'=>$this->date($start)];
                $facts[] = ['label'=>trans('workspace.end'),'value'=>$this->date($end)];
                $facts[] = ['label'=>trans('workspace.resource'),'value'=>$resources->get($kind === 'bus' ? $row->bus_id : $row->field_id) ?: $missing];
            }
            $facts[] = ['label'=>trans('workspace.created_by'),'value'=>$accounts->get($creators->get($row->id)) ?: $missing];
            $facts[] = ['label'=>trans('workspace.created_at'),'value'=>$this->date($row->created_at ?? null)];
            return [
            'id' => $row->id, 'label' => match ($kind) {
                'expense' => trans('workspace.expense_id', ['id' => $row->legacy_id ?? $row->id]),
                'change' => trans('workspace.change_id', ['id' => $row->id]),
                'bus' => trans('workspace.bus_id', ['id' => $row->id]).' · '.$row->location,
                'pitch' => trans('workspace.pitch_id', ['id' => $row->id]).' · '.$row->opponent,
            },
            'title' => match ($kind) { 'expense','change' => $member ?: trans('workspace.kind_'.$kind), 'bus' => $row->location ?: trans('workspace.kind_bus'), 'pitch' => $row->opponent ?: trans('workspace.kind_pitch') },
            'facts' => $facts,
            ];
        })->all();
    }

    private function date(string|\DateTimeInterface|null $value): string
    {
        if (! $value) return trans('workspace.not_recorded');
        $date = $value instanceof \DateTimeInterface ? \Carbon\CarbonImmutable::instance($value) : \Carbon\CarbonImmutable::parse($value,'Europe/Zurich');

        return $date->tz('Europe/Zurich')->format('d.m.Y H:i');
    }

    public function preview(Account $actor, Tenant $tenant, string $kind, int $id): array
    {
        $query = $this->query($actor, $tenant, $kind);
        $row = $query->where('id', $id)->first();
        abort_unless($row, 404);
        $facts = []; $lines = []; $comparison = []; $url = null; $decisions = ['approve','reject'];
        if ($kind === 'expense') {
            $targets = app(ExpenseService::class)->targets($actor,$tenant,$row);
            $decisions = array_values(array_filter(['approve','reject'],fn($decision)=>in_array($decision==='approve'?'Z':'R',$targets,true)));
            $facts = [['label' => trans('workspace.notes'), 'value' => $row->notes ?: '–']];
            $lines = $row->activeLines()->where('tenant_id',$tenant->id)->orderBy('id')->limit(101)->get(['id','amount','notes','opponent'])->map(fn ($line) => ['label' => trim(($line->opponent ?? '').' · '.($line->notes ?? ''), ' ·'), 'value' => ModulePresentation::money((int) round((float) $line->amount * 100))])->all();
            $url = ExpenseResource::getUrl('view', ['record' => $row]);
        } elseif ($kind === 'change') {
            $comparison = app(MemberChangeService::class)->comparison($row, $tenant);
            $url = MemberChangeRequestResource::getUrl();
        } else {
            $url = $kind === 'bus' ? route('clubunio.bus.show', [$tenant->slug,$id]) : \App\ClubUnio\Pages\PitchPlanning::getUrl();
        }
        $summary = $this->summaries($tenant,$kind,collect([$row]))[0];
        // The list and the preview show the same current business context.
        return ['kind' => $kind, 'id' => $id, 'label' => $summary['label'], 'title' => $summary['title'], 'revision' => (string) $row->revision, 'facts' => [...$summary['facts'],...$facts], 'lines' => $lines, 'comparison' => $comparison, 'url' => $url, 'decisions'=>$decisions];
    }

    public function decide(Account $actor, Tenant $tenant, string $kind, int $id, string $revision, string $decision, string $note): void
    {
        Validator::make(compact('decision','note','revision'), ['decision' => 'required|in:approve,reject', 'note' => 'required|string|min:10|max:500', 'revision' => 'required|integer|min:1'])->validate();
        // Recheck the pending queue and all rights; the domain service locks and checks the supplied revision.
        $preview = $this->preview($actor, $tenant, $kind, $id);
        if ($preview['revision'] !== $revision) throw \Illuminate\Validation\ValidationException::withMessages(['revision' => trans('workspace.stale')]);
        abort_unless(in_array($decision,$preview['decisions'],true),403);
        if ($kind === 'expense') {
            $code = $decision === 'approve' ? 'Z' : 'R';
            $status = ExpenseStatus::where('tenant_id', $tenant->id)->where('active', true)->where('code', $code)->sole();
            app(ExpenseService::class)->transition($actor, $tenant, $id, ['revision' => (int) $revision, 'status_id' => $status->id, 'reason' => $note]);
        } elseif ($kind === 'change') {
            app(MemberChangeService::class)->review($actor, $tenant, $id, (int) $revision, $decision === 'approve', $note);
        } elseif ($kind === 'bus') {
            app(BusReservationService::class)->decide($actor, $tenant, $id, (int) $revision, $decision === 'approve' ? 'GENEHMIGT' : 'ABGELEHNT', $note);
        } else {
            app(PitchPlanningService::class)->decide($actor, $tenant, $id, ['revision' => $revision, 'decision' => $decision === 'approve' ? 'approved' : 'rejected']);
        }
    }
}
