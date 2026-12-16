<?php
namespace App\ClubUnio\Services;

use App\ClubUnio\Models\{Account, DocumentType, MemberType, Registration, Tenant};
use Carbon\CarbonImmutable;

/** Explicit admission form contract shared by mobile and portal; never accepts executable client metadata. */
class RegistrationProcessForms
{
    public function get(Account $actor, Tenant $tenant, int $id, string $action): array
    {
        $service = app(RegistrationProcessService::class); $facts = $service->view($actor, $tenant, $id);
        abort_unless(in_array($action, $facts['allowed_actions'], true), 403);
        $r = $service->visible($actor, $tenant)->findOrFail($id); $p = $facts['process']; $options = $facts['options'];
        $fields = []; $values = ['revision' => $p['revision'] ?? 0, 'registration_revision' => $facts['registration_revision']];
        $field = function (string $key, string $type, string $label, bool $required = false, array $options = []) use (&$fields) {
            $fields[] = compact('key', 'type', 'label', 'required', 'options');
        };
        $choices = fn (array $rows) => collect($rows)->map(fn ($label, $value) => ['value' => $value, 'label' => $label])->values()->all();
        $select = function ($key, $label, $rows, $required = true) use ($field, $choices) { $field($key, 'select', $label, $required, $choices($rows)); };
        if ($action === 'assign') {
            $review = app(RegistrationReviewService::class);
            $select('team_season_id', trans('registration_process.team'), $review->assignableTeams($actor, $tenant)->orderBy('label')->pluck('label','id')->all());
            $select('technical_lead_member_id', trans('registration_process.lead'), $review->teamLeaders($tenant)->orderBy('last_name')->orderBy('first_name')->get()->pluck('display_name','id')->all());
            $values += $r->only(['team_season_id', 'technical_lead_member_id']);
        }
        if ($action === 'waitlist') $field('follow_up_on','date',trans('registration_process.follow_up'));
        if ($action === 'entry') { $field('agreed_entry_on','date',trans('registration_process.entry_on'),true); $values['agreed_entry_on']=$p['agreed_entry_on']; }
        if ($action === 'consent') {
            $select('applicant_consent',trans('registration_process.consent_label'),array_intersect_key($options['consent'],array_flip(['confirmed','declined'])));
            $select('consent_source',trans('registration_process.consent_source'),['applicant'=>trans('registration_process.applicant'),'representative'=>trans('representatives.title')]);
            $select('consent_representative_key',trans('representatives.title'),$facts['consent_representatives'],false);
        }
        if ($action === 'license') {
            $select('license_state',trans('registration_process.license_label'),$options['license']);
            $field('license_reference','text',trans('registration_process.license_reference'));
            $field('license_note','textarea',trans('registration_process.license_note'));
            $values += ['license_state'=>$p['license_state'],'license_reference'=>$p['license_reference'],'license_note'=>$p['license_note']];
        }
        if (in_array($action,['trial','feedback'],true)) {
            $trials=collect($facts['trials'])->where('team_season_id',$r->team_season_id);
            if ($action==='feedback') $trials=$trials->where('state','attended');
            if ($action === 'feedback' || $trials->isNotEmpty()) {
                $fields[] = ['key'=>'trial_id','type'=>'select','label'=>trans('registration_process.trial_title'),'required'=>$action==='feedback',
                    'options'=>$trials->map(function ($trial) use ($actor, $action) {
                        $preset = ['trial_revision' => $trial['revision']];
                        if ($action === 'feedback') {
                            $own = collect($trial['feedback'])->firstWhere('account_id', $actor->id);
                            $preset += ['feedback_revision'=>$own['revision'] ?? 0, 'outcome'=>$own['outcome'] ?? null, 'note'=>$own['note'] ?? ''];
                        } else {
                            $preset += array_intersect_key($trial, array_flip(['state','notes','team_event_id']));
                            foreach (['starts_at','ends_at'] as $key) {
                                $preset[$key] = CarbonImmutable::parse($trial[$key])->tz('Europe/Zurich')->format('Y-m-d\TH:i');
                            }
                        }

                        return ['value'=>$trial['id'],'label'=>CarbonImmutable::parse($trial['starts_at'])->tz('Europe/Zurich')->format('d.m.Y H:i'),'values'=>$preset];
                    })->values()->all()];
            }
            if ($action==='trial') {
                $field('starts_at','datetime',trans('registration_process.starts_at'),true); $field('ends_at','datetime',trans('registration_process.ends_at'),true);
                $select('state',trans('registration_process.trial_state'),$options['trial']); $field('notes','textarea',trans('registration_process.notes')); $values['state']='scheduled';
            } else { $select('outcome',trans('registration_process.outcome'),$options['feedback']); $field('note','textarea',trans('registration_process.feedback_note'),true); $values['feedback_revision']=0; }
        }
        if ($action==='accept') {
            $candidates=app(RegistrationAcceptanceService::class)->possibleDuplicates($tenant,$r)->orderBy('id')->limit(50)->get();
            $fields[]=['key'=>'member_id','type'=>'select','label'=>__('Bestehendes Mitglied'),'required'=>false,'options'=>$candidates->map(fn ($m)=>[
                'value'=>$m->id,'label'=>$m->display_name.($m->birth_date?' · '.$m->birth_date->format('d.m.Y'):''),'values'=>['member_version'=>MemberService::version($m),'member_type_id'=>$m->type_id]])->all()];
            $select('member_type_id',__('Mitgliederart'),MemberType::where('tenant_id',$tenant->id)->where('active',true)->localizedPluck('name','id')->all());
            $select('document_type_id',__('Dokumententyp Ausweise'),DocumentType::where('tenant_id',$tenant->id)->where('active',true)->localizedPluck('name','id')->all(),false);
            if (app(MemberBillingRecipientService::class)->enabled($tenant)) {
                $intake=app(RegistrationDataService::class)->values($r);
                $select('billing_recipient_key',trans('billing_recipients.label'),app(MemberBillingRecipientService::class)->intakeOptions($tenant,$intake['representatives']??[],$intake['birth_date']??null));
                $values['billing_recipient_key']=($intake['billing_recipient_key']??null)?:'self';
            }
        }
        if ($action==='contribution') {
            $context=app(AdmissionContributionService::class)->context($tenant,$p['member_id'],$p['season_id']);
            $values=['revision'=>$context['terms']['revision']??0,'process_revision'=>$p['revision'],'mode'=>$context['terms']['mode']??'standard'];
            $select('mode',trans('admission_contributions.mode_label'),trans('admission_contributions.mode'));
            foreach(['percentage'=>['number','percentage'],'fixed_amount'=>['number','fixed_amount'],'partner_name'=>['text','partner']] as $key=>[$type,$label]) {
                $field($key,$type,trans('admission_contributions.'.$label),true);
                $fields[array_key_last($fields)]['when']=['mode'=>match($key){'percentage'=>'percentage','fixed_amount'=>'fixed',default=>'cooperation'}];
            }
        }
        if ($action !== 'feedback') {
            $field('reason', 'textarea', trans($action === 'consent' ? 'registration_process.consent_evidence' : 'registration_process.reason'), true);
        }
        return ['action'=>$action,'label'=>$action==='contribution'?trans('admission_contributions.approve'):trans('registration_process.actions.'.$action),'operation'=>match($action){'trial'=>'trials','feedback'=>'feedback','contribution'=>'contribution',default=>'transition'},
            'fields'=>$fields,'values'=>$values,'timezone'=>'Europe/Zurich'];
    }
}
