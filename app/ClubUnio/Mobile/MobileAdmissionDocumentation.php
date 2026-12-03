<?php
namespace App\ClubUnio\Mobile;

use App\ClubUnio\Services\RegistrationProcessService;

final class MobileAdmissionDocumentation
{
    public function specification(): array
    {
        $id=['type'=>'integer','minimum'=>1]; $text=['type'=>'string'];
        $revision=['type'=>'integer','minimum'=>0];
        $actions=['start','assign','waitlist','trial','feedback','recommend','repeat_trial','consent','entry','accept','reject','withdraw','reopen','license','contribution'];
        $schemas=[
            'Process'=>['type'=>'object','required'=>['revision','stage','license_state','applicant_consent'], 'properties'=>[
                'revision'=>$id,'stage'=>$text+['enum'=>RegistrationProcessService::STAGES], 'license_state'=>$text+['enum'=>RegistrationProcessService::LICENSES],
                'applicant_consent'=>$text+['enum'=>['pending','confirmed','declined']], 'member_id'=>$id+['nullable'=>true], 'season_id'=>$id+['nullable'=>true],
                'agreed_entry_on'=>$text+['format'=>'date','nullable'=>true], 'follow_up_on'=>$text+['format'=>'date','nullable'=>true]]],
            'Projection'=>['type'=>'object','required'=>['registration_id','registration_revision','name','process','allowed_actions','trials','history'], 'properties'=>[
                'registration_id'=>$id,'registration_revision'=>$id,'name'=>$text,'team_season_id'=>$id+['nullable'=>true], 'team'=>$text+['nullable'=>true],
                'enabled'=>['type'=>'boolean'],'process'=>['allOf'=>[['$ref'=>'#/components/schemas/Process']],'nullable'=>true],
                'trials'=>['type'=>'array','items'=>['type'=>'object']], 'history'=>['type'=>'array','items'=>['type'=>'object']],
                'allowed_actions'=>['type'=>'array','items'=>$text+['enum'=>$actions]], 'action_labels'=>['type'=>'object','additionalProperties'=>$text],
                'options'=>['type'=>'object','description'=>'Active tenant lookup labels in the request language; stable codes remain untranslated.'],
                'acceptance_blockers'=>['type'=>'array','items'=>$text], 'blocker_messages'=>['type'=>'array','items'=>$text]]],
            'Transition'=>['type'=>'object','additionalProperties'=>false,'required'=>['action','revision','registration_revision','reason'], 'properties'=>[
                'action'=>$text+['enum'=>array_values(array_diff($actions,['trial','feedback','contribution']))], 'revision'=>$revision,'registration_revision'=>$id,
                'reason'=>$text+['minLength'=>10,'maxLength'=>1000], 'team_season_id'=>$id+['nullable'=>true],'technical_lead_member_id'=>$id+['nullable'=>true],
                'follow_up_on'=>$text+['format'=>'date','nullable'=>true],'agreed_entry_on'=>$text+['format'=>'date'], 'applicant_consent'=>$text+['enum'=>['confirmed','declined']],
                'consent_source'=>$text+['enum'=>['applicant','representative']], 'consent_representative_key'=>$text+['maxLength'=>90,'nullable'=>true],
                'license_state'=>$text+['enum'=>RegistrationProcessService::LICENSES], 'license_reference'=>$text+['maxLength'=>255,'nullable'=>true], 'license_note'=>$text+['maxLength'=>2000,'nullable'=>true],
                'member_id'=>$id+['nullable'=>true],'member_version'=>$text+['minLength'=>64,'maxLength'=>64,'nullable'=>true], 'member_type_id'=>$id,'document_type_id'=>$id+['nullable'=>true],
                'billing_recipient_key'=>$text+['maxLength'=>90]]],
            'Trial'=>['type'=>'object','additionalProperties'=>false,'required'=>['revision','registration_revision','reason','starts_at','ends_at','state'], 'properties'=>[
                'revision'=>$id,'registration_revision'=>$id,'reason'=>$text+['minLength'=>10,'maxLength'=>1000], 'trial_id'=>$id+['nullable'=>true], 'trial_revision'=>$id+['nullable'=>true],
                'team_event_id'=>$id+['nullable'=>true],'starts_at'=>$text,'ends_at'=>$text,'state'=>$text+['enum'=>['scheduled','attended','absent','cancelled']], 'notes'=>$text+['maxLength'=>2000,'nullable'=>true]]],
            'Feedback'=>['type'=>'object','additionalProperties'=>false,'required'=>['revision','registration_revision','trial_id','trial_revision','feedback_revision','outcome','note'], 'properties'=>[
                'revision'=>$id,'registration_revision'=>$id,'trial_id'=>$id,'trial_revision'=>$id,'feedback_revision'=>$revision,
                'outcome'=>$text+['enum'=>['recommend','repeat','decline']], 'note'=>$text+['minLength'=>10,'maxLength'=>2000]]],
            'Contribution'=>['type'=>'object','additionalProperties'=>false,'required'=>['revision','process_revision','mode','reason'],'properties'=>[
                'revision'=>$revision,'process_revision'=>$id,'mode'=>$text+['enum'=>['standard','percentage','fixed','cooperation']],
                'percentage'=>['type'=>'integer','minimum'=>0,'maximum'=>100,'nullable'=>true], 'fixed_amount'=>$text+['nullable'=>true], 'partner_name'=>$text+['maxLength'=>255,'nullable'=>true],
                'reason'=>$text+['minLength'=>10,'maxLength'=>2000]]],
            'Form'=>['type'=>'object','required'=>['action','label','operation','fields','values','timezone'],'properties'=>[
                'action'=>$text+['enum'=>$actions],'label'=>$text,'operation'=>$text+['enum'=>['transition','trials','feedback','contribution']],
                'fields'=>['type'=>'array','items'=>['type'=>'object','description'=>'Whitelisted key, type, localized label, required flag, options and optional when conditions. Option values can carry dependent revision/default values.']],
                'values'=>['type'=>'object'],'timezone'=>$text+['enum'=>['Europe/Zurich']]]],
        ];
        $root='/clubs/{tenant}/registrations/{registration}/process'; $paths=[];
        foreach ([['','get','Projection',null],['/forms/{action}','get','Form',null],['/transition','post','Projection','Transition'],['/trials','post','Projection','Trial'],['/feedback','post','Projection','Feedback'],['/contribution','post','Projection','Contribution']] as [$suffix,$method,$result,$body]) {
            $parameters=[['name'=>'tenant','in'=>'path','required'=>true,'schema'=>$id],['name'=>'registration','in'=>'path','required'=>true,'schema'=>$id]];
            if(str_contains($suffix,'{action}'))$parameters[]=['name'=>'action','in'=>'path','required'=>true,'schema'=>$text+['enum'=>$actions]];
            $responses=['200'=>['description'=>'Authorized current projection or form contract.','content'=>['application/json'=>['schema'=>['type'=>'object','properties'=>['data'=>['$ref'=>'#/components/schemas/'.$result]]]]]]];
            foreach([401=>'Personal session missing or revoked.',403=>'Action or current team permission denied.',404=>'Record not in the current tenant/team scope.',422=>'Invalid input, unmet prerequisite or stale displayed revision. Reload; never automatically retry a write.',429=>'Rate limited.',503=>'Native registration feature not enabled.']as$status=>$description)$responses[(string)$status]=compact('description');
            $op=['operationId'=>'mobile_admission_'.($body??($suffix?'form':'show')),'summary'=>$body??($suffix?'Admission form':'Admission process'),
                'parameters'=>$parameters,'responses'=>$responses,'tags'=>['Personal admissions']];
            if($body)$op['requestBody']=['required'=>true,'content'=>['application/json'=>['schema'=>['$ref'=>'#/components/schemas/'.$body]]]];
            $paths[$root.$suffix][$method]=$op;
        }
        return ['openapi'=>'3.0.3','info'=>['title'=>'ClubUnio personal admissions API','version'=>'1.0.0',
            'description'=>'Personal mobile sessions only, never integration keys. Coaches receive scoped trial data, not identity documents or private intake. Dynamic profiles need explicit functions. Final admission requires sporting approval, current attended trial feedback, documented agreement and a season-valid entry date. A legal representative is required for minors. Historical accepted cases are not enrolled. Trial times with an ISO offset are absolute; naive form times mean Europe/Zurich. Linked active team events must match exactly. Association filing is manual, not an SFV write API. Contributions require confirmed/not-required licensing and a separate finance approval; 0 means no invoice. Forms and allowed_actions are UI hints, never authorization. Every write rechecks permissions, tenant ownership and displayed revisions.'],
            'servers'=>[['url'=>'/api/mobile/v1']], 'security'=>[['personalBearer'=>[]]], 'paths'=>$paths,
            'components'=>['securitySchemes'=>['personalBearer'=>['type'=>'http','scheme'=>'bearer']],'schemas'=>$schemas]];
    }
}
