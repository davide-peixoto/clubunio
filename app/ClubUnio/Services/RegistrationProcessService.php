<?php

namespace App\ClubUnio\Services;

use App\ClubUnio\Models\{Account, Registration, RegistrationProcess, RegistrationStatus, RegistrationTrial, RegistrationTrialFeedback, TeamSeason, Tenant};
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\{Crypt, DB, Validator};
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Admission decisions are independent of the imported display status and never create provisional members. */
class RegistrationProcessService
{
    public const STAGES = ['submitted', 'sport_review', 'trial', 'recommended', 'accepted', 'pool', 'rejected', 'withdrawn'];
    public const LICENSES = ['not_started', 'in_progress', 'needs_info', 'confirmed', 'not_required'];
    private const TERMINAL = ['accepted', 'rejected', 'withdrawn'];

    public function installed(): bool
    {
        $key = self::class.'.installed';
        if (! request()->attributes->has($key)) request()->attributes->set($key, DB::connection('clubunio')->getSchemaBuilder()->hasTable('clubora.registration_process_policies'));
        return request()->attributes->get($key);
    }

    public function enabled(Tenant $tenant): bool
    {
        $key = self::class.'.enabled.'.$tenant->id;
        if (request()->isMethod('GET') && request()->attributes->has($key)) return request()->attributes->get($key);
        $enabled = $this->installed() && (bool) DB::connection('clubunio')->table('clubora.registration_process_policies')->where('tenant_id', $tenant->id)->value('enabled');
        if (request()->isMethod('GET')) request()->attributes->set($key, $enabled);
        return $enabled;
    }

    public function managed(Registration $registration): bool
    {
        if ($registration->relationLoaded('process')) return $registration->process !== null;
        return $this->installed() && RegistrationProcess::where('tenant_id', $registration->tenant_id)->where('registration_id', $registration->id)->exists();
    }

    public function portalAccess(Account $actor, Tenant $tenant): bool
    {
        $access = app(MemberAccessService::class);
        if (! $access->canEnter($actor, $tenant)) return false;
        $role = $access->membership($actor, $tenant)?->role;
        if (in_array($role, ['admin', 'office', 'technical_lead'], true)) return true;
        return $role === 'trainer' && $this->installed() && ($this->enabled($tenant)
            || $this->visible($actor, $tenant)->whereHas('process')->exists());
    }

    public function applicantUpdated(Account $actor, Tenant $tenant, Registration $r, array $before, array $after): void
    {
        if (! $this->managed($r)) return;
        $keys = array_flip(['first_name', 'last_name', 'birth_date', 'representatives']);
        if (array_intersect_key($before, $keys) === array_intersect_key($after, $keys)) return;
        $p = RegistrationProcess::where('tenant_id', $tenant->id)->where('registration_id', $r->id)->lockForUpdate()->firstOrFail();
        if ($p->stage === 'accepted') return;
        $p->forceFill(['applicant_consent' => 'pending', 'consent_source' => null, 'consent_representative_key' => null,
            'recommended_by' => null, 'recommended_at' => null, 'revision' => $p->revision + 1,
            'stage' => in_array($p->stage, [...self::TERMINAL, 'pool'], true) ? $p->stage : 'sport_review'])->save();
        RegistrationTrial::where('tenant_id', $tenant->id)->where('process_id', $p->id)->update(['state' => 'cancelled', 'revision' => new \Illuminate\Database\Query\Expression('revision+1'), 'updated_at' => now()]);
        $this->event($actor, $tenant, $r, $p, 'applicant_changed', []);
    }

    public function configure(Account $actor, Tenant $tenant, array $input): void
    {
        $data = $this->validate($input, ['enabled' => 'required|boolean', 'license_required' => 'required|boolean', 'revision' => 'required|integer|min:0']);
        DB::connection('clubunio')->transaction(function () use ($actor, $tenant, $data) {
            Tenant::whereKey($tenant->id)->lockForUpdate()->firstOrFail();
            app(ModulePermissionService::class)->authorize($actor->fresh(), $tenant, 'registrations', 'configure');
            $db = DB::connection('clubunio');
            $policy = $db->table('clubora.registration_process_policies')->where('tenant_id', $tenant->id)->first();
            $this->revision((int) ($policy->revision ?? 0), $data['revision']);
            $values = ['enabled' => $data['enabled'], 'license_required' => $data['license_required'], 'revision' => ($policy->revision ?? 0) + 1, 'updated_at' => now()];
            $db->table('clubora.registration_process_policies')->updateOrInsert(['tenant_id' => $tenant->id], $values);
            request()->attributes->remove(self::class.'.enabled.'.$tenant->id);
            foreach (['de', 'en'] as $language) request()->attributes->remove(self::class.'.options.'.$tenant->id.'.'.$language);
            foreach (['stage' => self::STAGES, 'license' => self::LICENSES, 'consent' => ['pending', 'confirmed', 'declined'],
                'trial' => ['scheduled', 'attended', 'absent', 'cancelled'], 'feedback' => ['recommend', 'repeat', 'decline']] as $category => $codes) {
                foreach ($codes as $order => $code) {
                    if ($db->table('clubora.registration_process_options')->where(compact('category', 'code'))->where('tenant_id', $tenant->id)->exists()) continue;
                    $db->table('clubora.registration_process_options')->insert(['tenant_id' => $tenant->id, 'category' => $category, 'code' => $code,
                        'name_de' => trans('registration_process.'.$category.'.'.$code, [], 'de'), 'name_en' => trans('registration_process.'.$category.'.'.$code, [], 'en'),
                        'sort_order' => $order, 'color' => match ($code) { 'accepted', 'confirmed', 'attended', 'recommend' => 'success', 'rejected', 'declined', 'decline' => 'danger', 'pool', 'needs_info', 'absent' => 'warning', default => 'info' }]);
                }
            }
            $db->table('clubora.object_changes')->insert(['tenant_id' => $tenant->id, 'actor_id' => $actor->id, 'object_type' => 'registration_process_policies',
                'object_id' => $db->table('clubora.registration_process_policies')->where('tenant_id', $tenant->id)->value('id'), 'after_value' => json_encode($values, JSON_THROW_ON_ERROR)]);
            app(MessageTemplateService::class)->seed($tenant);
        });
    }

    /** Called only from the existing intake transaction; accepted historical cases are never enrolled. */
    public function track(Tenant $tenant, Registration $registration): ?RegistrationProcess
    {
        if (! $this->enabled($tenant)) return null;
        if (! DB::connection('clubunio')->transactionLevel()) throw new \LogicException('Intake tracking requires the tenant write lock.');
        abort_unless((int) $registration->tenant_id === (int) $tenant->id, 404);
        if ($registration->accepted_at || $registration->status?->workflow_key === 'accepted') return null;
        $process = RegistrationProcess::where('tenant_id', $tenant->id)->where('registration_id', $registration->id)->first();
        if (! $process) {
            $process = new RegistrationProcess;
            $stage = match ($registration->status?->workflow_key) { 'review' => 'sport_review', 'trial' => 'trial', 'pool' => 'pool', 'rejected' => 'rejected', default => 'submitted' };
            $process->forceFill(['tenant_id' => $tenant->id, 'registration_id' => $registration->id, 'stage' => $stage,
                'license_state' => 'not_started', 'applicant_consent' => 'pending', 'revision' => 1])->save();
        }
        return $process;
    }

    public function visible(Account $actor, Tenant $tenant): Builder
    {
        $query = Registration::withoutGlobalScopes()->where('tenant_id', $tenant->id)->where('active', true);
        if (app(ModulePermissionService::class)->allows($actor, $tenant, 'registrations', 'view')) return $query;
        $access = app(MemberAccessService::class);
        if (! $access->canEnter($actor, $tenant)) return $query->whereRaw('1=0');
        return $query->where(function ($q) use ($actor, $tenant, $access) {
            $q->whereIn('team_season_id', $this->trainerTeams($actor, $tenant));
            if ($access->membership($actor, $tenant)?->role === 'technical_lead') {
                $q->orWhereIn('technical_lead_member_id', $access->represented($actor, $tenant, true)->select('clubora.members.id'))
                    ->orWhereIn('team_season_id', $access->responsibleTeams($actor, $tenant));
            }
        });
    }

    public function allows(Account $actor, Tenant $tenant, Registration $r, string $action): bool
    {
        if (! $actor->active || (int) $r->tenant_id !== (int) $tenant->id || ! $r->active) return false;
        $permission = match ($action) {
            'accept' => 'accept', 'license' => 'license', 'feedback' => 'trial_feedback',
            'recommend', 'trial', 'repeat_trial' => 'sport_review', default => 'approve',
        };
        $permissions = app(ModulePermissionService::class);
        if ($action === 'feedback') {
            return ! request()->attributes->get('clubunio_impersonation') && $r->team_season_id
                && (! $permissions->isProfile($actor, $tenant) || $permissions->allows($actor, $tenant, 'registrations', $permission))
                && $this->trainerTeams($actor, $tenant)->where('assignment.team_season_id', $r->team_season_id)->exists();
        }
        if ($permissions->allows($actor, $tenant, 'registrations', $permission)) return true;
        if ($permissions->isProfile($actor, $tenant) || request()->attributes->get('clubunio_impersonation')) return false;
        $access = app(MemberAccessService::class);
        if (! $access->canEnter($actor, $tenant)) return false;
        if ($action === 'trial' && $r->team_season_id
            && $this->trainerTeams($actor, $tenant)->where('assignment.team_season_id', $r->team_season_id)->exists()) {
            return true;
        }
        return in_array($action, ['recommend', 'trial', 'repeat_trial', 'consent'], true)
            && $access->membership($actor, $tenant)?->role === 'technical_lead'
            && app(RegistrationReviewService::class)->visible($actor, $tenant)->whereKey($r->id)->exists();
    }

    private function trainerTeams(Account $actor, Tenant $tenant)
    {
        // A separately assigned office/profile role must not erase a real coaching assignment.
        return DB::connection('clubunio')->table('clubora.team_staff as assignment')
            ->join('clubora.staff_functions as sf', fn ($j) => $j->on('sf.id', '=', 'assignment.staff_function_id')->on('sf.tenant_id', '=', 'assignment.tenant_id'))
            ->join('clubora.team_seasons as ts', fn ($j) => $j->on('ts.id', '=', 'assignment.team_season_id')->on('ts.tenant_id', '=', 'assignment.tenant_id'))
            ->join('clubora.teams as t', fn ($j) => $j->on('t.id', '=', 'ts.team_id')->on('t.tenant_id', '=', 'ts.tenant_id'))
            ->join('clubora.seasons as season', fn ($j) => $j->on('season.id', '=', 'ts.season_id')->on('season.tenant_id', '=', 'ts.tenant_id'))
            ->where('assignment.tenant_id', $tenant->id)->where('assignment.active', true)->where('sf.active', true)->where('ts.active', true)->where('t.active', true)->where('season.active', true)
            ->where('season.starts_on', '<=', now('Europe/Zurich')->toDateString())->where('season.ends_on', '>=', now('Europe/Zurich')->toDateString())
            ->whereIn('assignment.member_id', DB::connection('clubunio')->table('clubora.account_member_links')->where('tenant_id', $tenant->id)
                ->where('account_id', $actor->id)->where('kind', 'self')->where('state', 'approved')->select('member_id'))
            ->where(fn ($q) => $q->whereIn(new \Illuminate\Database\Query\Expression('upper(trim(sf.code))'), MemberTeamAccessService::TRAINER_CODES)
                ->orWhereIn(new \Illuminate\Database\Query\Expression('lower(trim(sf.name))'), MemberTeamAccessService::TRAINER_NAMES))
            ->select('assignment.team_season_id');
    }

    public function view(Account $actor, Tenant $tenant, int $id): array
    {
        $r = $this->visible($actor, $tenant)->with('teamSeason')->findOrFail($id);
        $p = $this->installed() ? RegistrationProcess::where('tenant_id', $tenant->id)->where('registration_id', $r->id)->first() : null;
        $full = app(ModulePermissionService::class)->allows($actor, $tenant, 'registrations', 'view');
        $trials = $p ? RegistrationTrial::where('tenant_id', $tenant->id)->where('process_id', $p->id)
            ->when(! $full && ! $this->allows($actor, $tenant, $r, 'trial'), fn ($q) => $q->where('team_season_id', $r->team_season_id))
            ->with(['feedback' => fn ($q) => $q->where('tenant_id', $tenant->id)])->orderBy('starts_at')->get()
            ->map(fn ($trial) => ['id' => $trial->id, 'revision' => $trial->revision, 'team_season_id' => $trial->team_season_id, 'team_event_id' => $trial->team_event_id,
                'starts_at' => $trial->starts_at->toIso8601String(), 'ends_at' => $trial->ends_at->toIso8601String(), 'state' => $trial->state,
                'notes' => $this->decrypt($trial->notes_encrypted), 'feedback' => $trial->feedback->map(fn ($f) => ['id' => $f->id, 'revision' => $f->revision,
                    'account_id' => $f->account_id, 'trial_revision' => $f->trial_revision, 'outcome' => $f->outcome, 'note' => $this->decrypt($f->note_encrypted)])->all()])->all() : [];
        $history = $p ? DB::connection('clubunio')->table('clubora.registration_process_events')->where('tenant_id', $tenant->id)->where('process_id', $p->id)->orderByDesc('id')->limit(100)->get()
            ->map(fn ($e) => ['operation' => $e->operation, 'actor_id' => $e->actor_id, 'revision' => $e->process_revision, 'created_at' => $e->created_at,
                'details' => $full ? json_decode(Crypt::decryptString($e->details_encrypted), true, flags: JSON_THROW_ON_ERROR) : null])->all() : [];
        $consentRepresentatives = $this->allows($actor, $tenant, $r, 'consent') ? $this->legalRepresentatives($r)->pluck('name', 'client_key')->all() : [];
        return ['registration_id' => $r->id, 'registration_revision' => $r->revision, 'name' => trim($r->first_name.' '.$r->last_name), 'consent_representatives' => $consentRepresentatives,
            'team_season_id' => $r->team_season_id, 'team' => $r->teamSeason?->label, 'technical_lead_member_id' => $full ? $r->technical_lead_member_id : null,
            'enabled' => $this->enabled($tenant), 'process' => $p ? $p->only(['id', 'revision', 'stage', 'license_state', 'applicant_consent', 'member_id', 'season_id', 'completed_at', 'completion_source']) + [
                'license_reference' => $full ? $p->license_reference : null,
                'consent_source' => $this->allows($actor, $tenant, $r, 'consent') ? $p->consent_source : null,
                'consent_representative_key' => $this->allows($actor, $tenant, $r, 'consent') ? $p->consent_representative_key : null,
                'agreed_entry_on' => $p->agreed_entry_on?->toDateString(), 'follow_up_on' => $p->follow_up_on?->toDateString(), 'license_note' => $full ? $this->decrypt($p->license_note_encrypted) : null] : null,
            'trials' => $trials, 'history' => $history, 'options' => $this->options($tenant),
            'action_labels' => collect(['start', 'assign', 'waitlist', 'trial', 'feedback', 'recommend', 'repeat_trial', 'consent', 'entry', 'accept', 'reject', 'withdraw', 'reopen', 'license', 'applicant_changed'])
                ->mapWithKeys(fn ($a) => [$a => trans('registration_process.actions.'.$a)])->all() + ['contribution' => trans('admission_contributions.approve')],
            'blocker_messages' => $p && $p->stage !== 'accepted' ? array_map(fn ($key) => trans('registration_process.errors.'.$key), $this->blockers($tenant, $r, $p)) : [],
            'allowed_actions' => array_values(array_filter(['start', 'assign', 'waitlist', 'trial', 'feedback', 'recommend', 'repeat_trial', 'consent', 'entry', 'accept', 'reject', 'withdraw', 'reopen', 'license', 'contribution'], fn ($a) => $this->available($actor, $tenant, $r, $p, $a))),
            'acceptance_blockers' => $p && $p->stage !== 'accepted' ? $this->blockers($tenant, $r, $p) : []];
    }

    public function options(Tenant $tenant): array
    {
        if (! $this->installed()) return [];
        $language = app()->getLocale() === 'en' ? 'en' : 'de';
        $key = self::class.'.options.'.$tenant->id.'.'.$language;
        if (request()->isMethod('GET') && request()->attributes->has($key)) return request()->attributes->get($key);
        $options = DB::connection('clubunio')->table('clubora.registration_process_options')->where('tenant_id', $tenant->id)->where('active', true)->orderBy('sort_order')->get()
            ->groupBy('category')->map(fn ($rows) => $rows->mapWithKeys(fn ($row) => [$row->code => $row->{'name_'.$language} ?: $row->name_de])->all())->all();
        if (request()->isMethod('GET')) request()->attributes->set($key, $options);
        return $options;
    }

    public function available(Account $actor, Tenant $tenant, Registration $r, ?RegistrationProcess $p, string $action): bool
    {
        if ($p?->completed_at) return false;
        if ($action === 'contribution') return $p?->stage === 'accepted' && in_array($p->license_state, ['confirmed', 'not_required'], true)
            && app(ModulePermissionService::class)->allows($actor, $tenant, 'contributions', 'approve') && app(ModulePermissionService::class)->allows($actor, $tenant, 'registrations', 'view');
        if (! $this->allows($actor, $tenant, $r, $action)) return false;
        if (! $p) return $action === 'start' && $this->enabled($tenant) && ! $r->accepted_at && $r->status?->workflow_key !== 'accepted';
        if ($action === 'start') return false;
        if ($p->stage === 'accepted') return $action === 'license';
        if (in_array($p->stage, ['rejected', 'withdrawn'], true)) return $action === 'reopen';
        return match ($action) { 'license' => false, 'accept' => $p->stage === 'recommended', 'trial', 'recommend' => in_array($p->stage, ['trial', 'sport_review'], true),
            'feedback' => $p->stage === 'trial' && RegistrationTrial::where('tenant_id', $tenant->id)
                ->where('process_id', $p->id)->where('team_season_id', $r->team_season_id)->where('state', 'attended')->exists(),
            'reopen' => $p->stage === 'pool', default => true };
    }

    public function transition(Account $actor, Tenant $tenant, int $id, array $input): array
    {
        $data = $this->validate($input, ['action' => ['required', Rule::in(['start', 'assign', 'waitlist', 'recommend', 'repeat_trial', 'consent', 'entry', 'accept', 'reject', 'withdraw', 'reopen', 'license'])],
            'revision' => 'required|integer|min:0', 'registration_revision' => 'required|integer|min:1', 'reason' => 'required|string|min:10|max:1000',
            'team_season_id' => 'sometimes|nullable|integer', 'technical_lead_member_id' => 'sometimes|nullable|integer', 'follow_up_on' => 'sometimes|nullable|date_format:Y-m-d',
            'agreed_entry_on' => 'sometimes|nullable|date_format:Y-m-d', 'applicant_consent' => ['sometimes', Rule::in(['confirmed', 'declined'])],
            'consent_source' => 'sometimes|nullable|in:applicant,representative', 'consent_representative_key' => 'sometimes|nullable|string|max:90',
            'license_state' => ['sometimes', Rule::in(self::LICENSES)], 'license_reference' => 'sometimes|nullable|string|max:255', 'license_note' => 'sometimes|nullable|string|max:2000',
            'member_id' => 'sometimes|nullable|integer', 'member_version' => 'sometimes|nullable|string|size:64', 'member_type_id' => 'sometimes|nullable|integer',
            'document_type_id' => 'sometimes|nullable|integer', 'billing_recipient_key' => 'sometimes|nullable|string|max:90']);
        return $this->write($actor, $tenant, $id, $data, function ($r, $p) use ($actor, $tenant, $data) {
            $action = $data['action'];
            if ($action === 'start') { $this->event($actor, $tenant, $r, $p, 'start', $data); return; }
            if ($p->stage === 'accepted') abort_unless($action === 'license', 422, trans('registration_process.closed'));
            elseif (in_array($p->stage, ['rejected', 'withdrawn'], true)) abort_unless($action === 'reopen', 422, trans('registration_process.closed'));
            elseif ($action === 'license') $this->fail('license_after_acceptance');
            $before = $p->stage;
            switch ($action) {
                case 'assign':
                    $review = app(RegistrationReviewService::class);
                    $team = $review->assignableTeams($actor, $tenant)->find($data['team_season_id'] ?? 0);
                    if (! $team) $this->fail('select_current_team');
                    if (! $review->teamLeaders($tenant, $team->id)->whereKey($data['technical_lead_member_id'] ?? 0)->exists()) $this->fail('invalid_lead');
                    $r->team_season_id = $team->id;
                    $r->technical_lead_member_id = $data['technical_lead_member_id'];
                    $p->stage = 'sport_review'; $p->recommended_by = null; $p->recommended_at = null;
                    break;
                case 'waitlist': $p->stage = 'pool'; $p->follow_up_on = $data['follow_up_on'] ?? null; break;
                case 'repeat_trial': $p->stage = 'trial'; $p->recommended_at = null; $p->recommended_by = null; break;
                case 'recommend':
                    if (! in_array($p->stage, ['trial', 'sport_review'], true) || ! $this->positiveTrial($tenant, $r, $p)) $this->fail('positive_trial_required');
                    $p->stage = 'recommended'; $p->recommended_by = $actor->id; $p->recommended_at = now(); break;
                case 'consent':
                    if (! isset($data['applicant_consent'])) $this->fail('consent_required');
                    $source = $data['consent_source'] ?? null;
                    $minor = ! $r->birth_date || $r->birth_date->copy()->addYearsNoOverflow(18)->isAfter(now('Europe/Zurich')->startOfDay());
                    if ($data['applicant_consent'] === 'confirmed') {
                        if (! in_array($source, ['applicant', 'representative'], true) || ($minor && $source !== 'representative')) $this->fail('consent_required');
                        if ($source === 'representative' && ! $this->legalRepresentatives($r)->contains(fn ($row) => ($row['client_key'] ?? null) === ($data['consent_representative_key'] ?? ''))) $this->fail('consent_required');
                    }
                    $p->applicant_consent = $data['applicant_consent']; $p->consent_source = $source;
                    $p->consent_representative_key = $source === 'representative' ? ($data['consent_representative_key'] ?? null) : null; break;
                case 'entry':
                    $this->entryDate($tenant, $r, $data['agreed_entry_on'] ?? null);
                    $p->agreed_entry_on = $data['agreed_entry_on']; break;
                case 'accept':
                    $blockers = $this->blockers($tenant, $r, $p);
                    if ($blockers) $this->fail($blockers[0]);
                    $status = $this->status($tenant, 'accepted');
                    $review = array_intersect_key($data, array_flip(['member_id', 'member_version', 'member_type_id', 'document_type_id', 'billing_recipient_key']));
                    $r = app(RegistrationReviewService::class)->review($actor, $tenant, $r->id, $review + [
                        'revision' => $r->revision, 'reason' => mb_substr($data['reason'], 0, 500), 'status_id' => $status], true);
                    $p->stage = 'accepted'; $p->member_id = $r->member_id;
                    $p->season_id = TeamSeason::where('tenant_id', $tenant->id)->findOrFail($r->team_season_id)->season_id;
                    $p->accepted_by = $actor->id; $p->accepted_at = now();
                    $required = DB::connection('clubunio')->table('clubora.registration_process_policies')->where('tenant_id', $tenant->id)->value('license_required');
                    $p->license_state = $required ? 'not_started' : 'not_required'; break;
                case 'license':
                    if (! isset($data['license_state'])) $this->fail('license_required');
                    if ($data['license_state'] === 'confirmed' && empty(trim($data['license_reference'] ?? ''))) $this->fail('license_reference_required');
                    $p->license_state = $data['license_state']; $p->license_reference = $data['license_reference'] ?? null;
                    $p->license_note_encrypted = Crypt::encryptString($data['license_note'] ?? '');
                    $p->license_updated_by = $actor->id; $p->license_updated_at = now(); break;
                case 'reject': $p->stage = 'rejected'; break;
                case 'withdraw': $p->stage = 'withdrawn'; break;
                case 'reopen':
                    if (! in_array($p->stage, ['pool', 'rejected', 'withdrawn'], true)) $this->fail('invalid_transition');
                    $p->stage = 'sport_review'; $p->applicant_consent = 'pending'; $p->recommended_at = null; $p->recommended_by = null; break;
            }
            if ($action !== 'accept') {
                if ($p->stage !== $before || $action === 'assign') {
                    $r->status_id = $this->status($tenant, match ($p->stage) { 'sport_review' => 'review', 'recommended' => 'trial', 'withdrawn' => 'rejected', default => $p->stage });
                }
                $r->forceFill(['revision' => $r->revision + 1, 'reviewed_by' => $actor->id, 'reviewed_at' => now()])->save();
            }
            $p->revision++; $p->save();
            $this->event($actor, $tenant, $r, $p, $action, $data);
            if ($action === 'assign') app(RegistrationMessageService::class)->record($tenant, $r, 'registration.review');
            if ($action === 'waitlist') app(RegistrationMessageService::class)->record($tenant, $r, 'registration.pool');
            if ($action === 'reject') app(RegistrationMessageService::class)->record($tenant, $r, 'registration.rejected');
            if (in_array($action, ['recommend', 'license'], true)) app(RegistrationMessageService::class)->record($tenant, $r, 'registration.process.'.$action);
        });
    }

    public function saveTrial(Account $actor, Tenant $tenant, int $id, array $input): array
    {
        $data = $this->validate($input, ['revision' => 'required|integer|min:1', 'registration_revision' => 'required|integer|min:1', 'reason' => 'required|string|min:10|max:1000',
            'trial_id' => 'sometimes|nullable|integer', 'trial_revision' => 'sometimes|nullable|integer|min:1', 'team_event_id' => 'sometimes|nullable|integer',
            'starts_at' => 'required|date', 'ends_at' => 'required|date|after:starts_at', 'state' => ['required', Rule::in(['scheduled', 'attended', 'absent', 'cancelled'])],
            'notes' => 'nullable|string|max:2000']);
        $startsAt = CarbonImmutable::parse($data['starts_at'], 'Europe/Zurich')->utc();
        $endsAt = CarbonImmutable::parse($data['ends_at'], 'Europe/Zurich')->utc();
        return $this->write($actor, $tenant, $id, $data + ['action' => 'trial'], function ($r, $p) use ($actor, $tenant, $data, $startsAt, $endsAt) {
            if (! in_array($p->stage, ['sport_review', 'trial'], true) || ! $r->team_season_id || ! $r->technical_lead_member_id) $this->fail('assignment_required');
            $trial = empty($data['trial_id']) ? new RegistrationTrial : RegistrationTrial::where('tenant_id', $tenant->id)->where('process_id', $p->id)->lockForUpdate()->findOrFail($data['trial_id']);
            if ($trial->exists) {
                $this->revision($trial->revision, $data['trial_revision'] ?? 0);
                if ((int) $trial->team_season_id !== (int) $r->team_season_id) $this->fail('invalid_team');
            }
            if (! empty($data['team_event_id'])) {
                $event = DB::connection('clubunio')->table('clubora.team_events')->where('tenant_id', $tenant->id)->where('team_season_id', $r->team_season_id)
                    ->where('id', $data['team_event_id'])->where('status', 'AKTIV')->first();
                if (! $event || ! CarbonImmutable::parse($event->starts_at, 'UTC')->equalTo($startsAt)
                    || ! CarbonImmutable::parse($event->ends_at, 'UTC')->equalTo($endsAt)) $this->fail('invalid_event');
            }
            if (in_array($data['state'], ['attended', 'absent'], true) && $startsAt->isFuture()) $this->fail('trial_in_future');
            $trial->forceFill(['tenant_id' => $tenant->id, 'process_id' => $p->id, 'team_season_id' => $r->team_season_id, 'team_event_id' => $data['team_event_id'] ?? null,
                'starts_at' => $startsAt, 'ends_at' => $endsAt, 'state' => $data['state'],
                'notes_encrypted' => Crypt::encryptString($data['notes'] ?? ''), 'created_by' => $trial->created_by ?? $actor->id, 'revision' => $trial->exists ? $trial->revision + 1 : 1])->save();
            $p->stage = 'trial'; $p->revision++; $p->save();
            $r->forceFill(['status_id' => $this->status($tenant, 'trial'), 'revision' => $r->revision + 1])->save();
            $this->event($actor, $tenant, $r, $p, 'trial', ['trial_id' => $trial->id, 'reason' => $data['reason'], 'trial' => [
                'revision' => $trial->revision, 'team_season_id' => $trial->team_season_id, 'team_event_id' => $trial->team_event_id,
                'starts_at' => $trial->starts_at->toIso8601String(), 'ends_at' => $trial->ends_at->toIso8601String(), 'state' => $trial->state, 'notes' => $data['notes'] ?? '']]);
            if ($data['state'] === 'scheduled') {
                app(RegistrationMessageService::class)->record($tenant, $r, 'registration.trial');
                app(RegistrationMessageService::class)->record($tenant, $r, 'registration.staff.trial');
            }
        });
    }

    public function feedback(Account $actor, Tenant $tenant, int $id, array $input): array
    {
        $data = $this->validate($input, ['revision' => 'required|integer|min:1', 'registration_revision' => 'required|integer|min:1', 'trial_id' => 'required|integer',
            'trial_revision' => 'required|integer|min:1', 'feedback_revision' => 'required|integer|min:0', 'outcome' => ['required', Rule::in(['recommend', 'repeat', 'decline'])], 'note' => 'required|string|min:10|max:2000']);
        return $this->write($actor, $tenant, $id, $data + ['action' => 'feedback'], function ($r, $p) use ($actor, $tenant, $data) {
            if ($p->stage !== 'trial') $this->fail('invalid_transition');
            $trial = RegistrationTrial::where('tenant_id', $tenant->id)->where('process_id', $p->id)->where('team_season_id', $r->team_season_id)->lockForUpdate()->findOrFail($data['trial_id']);
            $this->revision($trial->revision, $data['trial_revision']);
            if ($trial->state !== 'attended') $this->fail('attendance_required');
            $feedback = RegistrationTrialFeedback::where('tenant_id', $tenant->id)->where('trial_id', $trial->id)->where('account_id', $actor->id)->lockForUpdate()->first() ?? new RegistrationTrialFeedback;
            $this->revision($feedback->exists ? $feedback->revision : 0, $data['feedback_revision']);
            $feedback->forceFill(['tenant_id' => $tenant->id, 'trial_id' => $trial->id, 'trial_revision' => $trial->revision, 'account_id' => $actor->id, 'outcome' => $data['outcome'],
                'note_encrypted' => Crypt::encryptString($data['note']), 'revision' => $feedback->exists ? $feedback->revision + 1 : 1])->save();
            $p->revision++; $p->save();
            $this->event($actor, $tenant, $r, $p, 'feedback', ['trial_id' => $trial->id, 'outcome' => $data['outcome'],
                'assessment' => ['trial_revision' => $trial->revision, 'feedback_revision' => $feedback->revision, 'note' => $data['note']]]);
            app(RegistrationMessageService::class)->record($tenant, $r, 'registration.process.feedback');
        });
    }

    public function assertAcceptanceAllowed(Account $actor, Tenant $tenant, Registration $r): void
    {
        // Even legacy direct accept endpoints must not let a technical lead create a member.
        app(ModulePermissionService::class)->authorize($actor, $tenant, 'registrations', 'accept');
        if (! $this->installed()) return;
        $p = RegistrationProcess::where('tenant_id', $tenant->id)->where('registration_id', $r->id)->first();
        if (! $p && $this->enabled($tenant)) $this->fail('start_required');
        if ($p && ($blockers = $this->blockers($tenant, $r, $p))) $this->fail($blockers[0]);
    }

    public function blockers(Tenant $tenant, Registration $r, RegistrationProcess $p): array
    {
        $errors = [];
        if ($p->stage !== 'recommended') $errors[] = 'recommendation_required';
        if (! $this->positiveTrial($tenant, $r, $p)) $errors[] = 'positive_trial_required';
        $minor = ! $r->birth_date || $r->birth_date->copy()->addYearsNoOverflow(18)->isAfter(now('Europe/Zurich')->startOfDay());
        if ($p->applicant_consent !== 'confirmed' || ! in_array($p->consent_source, ['applicant', 'representative'], true)
            || ($minor && $p->consent_source !== 'representative')
            || ($p->consent_source === 'representative' && ! $this->legalRepresentatives($r)->contains(fn ($row) => ($row['client_key'] ?? null) === $p->consent_representative_key))) $errors[] = 'consent_required';
        if (! $r->team_season_id || ! $r->technical_lead_member_id) $errors[] = 'assignment_required';
        if (! $p->agreed_entry_on) $errors[] = 'entry_required';
        else { try { $this->entryDate($tenant, $r, $p->agreed_entry_on->toDateString()); } catch (ValidationException) { $errors[] = 'invalid_entry'; } }
        return $errors;
    }

    private function positiveTrial(Tenant $tenant, Registration $r, RegistrationProcess $p): bool
    {
        $trials = RegistrationTrial::where('tenant_id', $tenant->id)->where('process_id', $p->id)->where('team_season_id', $r->team_season_id)->where('state', 'attended');
        if ((clone $trials)->whereHas('feedback', fn ($q) => $q->where('tenant_id', $tenant->id)->where('outcome', '<>', 'recommend')
            ->whereColumn('trial_revision', 'clubora.registration_trials.revision'))->exists()) return false;
        return $trials->whereHas('feedback', fn ($q) => $q->where('tenant_id', $tenant->id)->where('outcome', 'recommend')
            ->whereColumn('trial_revision', 'clubora.registration_trials.revision'))->exists();
    }

    private function legalRepresentatives(Registration $r): \Illuminate\Support\Collection
    {
        $today = now('Europe/Zurich')->toDateString();
        return collect(app(RegistrationDataService::class)->values($r)['representatives'] ?? [])->filter(fn ($row) => ! empty($row['is_legal'])
            && ($row['state'] ?? 'approved') === 'approved' && empty($row['revoked'])
            && (empty($row['valid_from']) || substr((string) $row['valid_from'], 0, 10) <= $today)
            && (empty($row['valid_until']) || substr((string) $row['valid_until'], 0, 10) >= $today));
    }

    private function entryDate(Tenant $tenant, Registration $r, ?string $date): void
    {
        $team = TeamSeason::where('tenant_id', $tenant->id)->where('active', true)->with('season')->find($r->team_season_id);
        if (! $date || ! $team?->season?->active || $date < CarbonImmutable::parse($team->season->starts_on)->toDateString() || $date > CarbonImmutable::parse($team->season->ends_on)->toDateString()) $this->fail('invalid_entry');
    }

    private function write(Account $actor, Tenant $tenant, int $id, array $data, callable $callback): array
    {
        return DB::connection('clubunio')->transaction(function () use ($actor, $tenant, $id, $data, $callback) {
            Tenant::whereKey($tenant->id)->lockForUpdate()->firstOrFail();
            $actor = $actor->fresh(); abort_unless($actor?->active, 403);
            $r = $this->visible($actor, $tenant)->lockForUpdate()->findOrFail($id);
            abort_unless($this->allows($actor, $tenant, $r, $data['action']), 403);
            $this->revision($r->revision, $data['registration_revision']);
            $p = RegistrationProcess::where('tenant_id', $tenant->id)->where('registration_id', $id)->lockForUpdate()->first();
            if (! $p) {
                if ($data['action'] !== 'start' || ! $this->enabled($tenant) || $r->accepted_at || $r->status?->workflow_key === 'accepted') $this->fail('start_required');
                $this->revision(0, $data['revision']);
                $p = $this->track($tenant, $r);
            } else {
                if ($data['action'] === 'start') $this->fail('already_started');
                $this->revision($p->revision, $data['revision']);
            }
            if ($data['action'] !== 'start' && ! $this->available($actor, $tenant, $r, $p, $data['action'])) $this->fail('invalid_transition');
            $callback($r, $p);
            return $this->view($actor, $tenant, $id);
        });
    }

    private function event(Account $actor, Tenant $tenant, Registration $r, RegistrationProcess $p, string $operation, array $details): void
    {
        $details = array_intersect_key($details, array_flip(['reason', 'trial_id', 'outcome', 'applicant_consent', 'consent_source', 'consent_representative_key', 'license_state', 'license_reference', 'license_note', 'agreed_entry_on', 'follow_up_on', 'trial', 'assessment']));
        $details['state'] = $p->only(['stage', 'license_state', 'applicant_consent', 'consent_source', 'consent_representative_key', 'license_reference', 'member_id', 'season_id'])
            + ['agreed_entry_on' => $p->agreed_entry_on?->toDateString(), 'follow_up_on' => $p->follow_up_on?->toDateString(),
                'team_season_id' => $r->team_season_id, 'technical_lead_member_id' => $r->technical_lead_member_id];
        DB::connection('clubunio')->table('clubora.registration_process_events')->insert(['tenant_id' => $tenant->id, 'process_id' => $p->id, 'actor_id' => $actor->id,
            'operation' => $operation, 'process_revision' => $p->revision, 'details_encrypted' => Crypt::encryptString(json_encode($details, JSON_THROW_ON_ERROR))]);
        DB::connection('clubunio')->table('clubora.object_changes')->insert(['tenant_id' => $tenant->id, 'actor_id' => $actor->id, 'object_type' => 'registration_processes', 'object_id' => $p->id,
            'after_value' => json_encode(['registration_id' => $r->id, 'operation' => $operation, 'revision' => $p->revision], JSON_THROW_ON_ERROR)]);
    }

    private function status(Tenant $tenant, string $key): int
    {
        $id = RegistrationStatus::where('tenant_id', $tenant->id)->where('active', true)->where('workflow_key', $key)->value('id');
        if (! $id) $this->fail('status_missing');
        return (int) $id;
    }

    private function validate(array $input, array $rules): array
    {
        if (array_diff(array_keys($input), array_keys($rules))) $this->fail('invalid_fields');
        return Validator::make($input, $rules)->validate();
    }

    private function revision(int $actual, int $expected): void { if ($actual !== $expected) $this->fail('stale'); }
    private function decrypt(?string $value): string { return $value ? Crypt::decryptString($value) : ''; }
    private function fail(string $key): never { throw ValidationException::withMessages(['process' => trans('registration_process.errors.'.$key)]); }
}
