<?php

namespace App\ClubUnio\Services;

use App\ClubUnio\Models\{Account,BillingRecipient,DocumentType,Member,RepresentativeRelationType,Season,StaffFunction,TeamPlayer,TeamSeason,TeamStaff,TechnicalLead,Tenant};
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\{DB,Validator};
use Illuminate\Validation\ValidationException;

/** Versioned append-only imports. Source references never confer access or identify a different club. */
final class PlatformImportRelations
{
    public const FIELDS = [
        'billing_recipients'=>['external_id','code','name','name_de','name_en','email_field'],
        'staff_functions'=>['external_id','code','name','name_de','name_en'],
        'document_types'=>['external_id','code','name','name_de','name_en'],
        'seasons'=>['external_id','name','starts_on','ends_on'],
        'team_seasons'=>['external_id','team_external_id','season_external_id'],
        'team_players'=>['external_id','member_external_id','team_season_external_id'],
        'team_staff'=>['external_id','member_external_id','team_season_external_id','staff_function_external_id'],
        'technical_leads'=>['external_id','member_external_id','team_season_external_id'],
        'representative_relation_types'=>['external_id','code','name_de','name_en'],
        'representatives'=>['external_id','member_external_id','relation_type_external_id','kind','name','contact_name','email','mobile','is_legal','valid_from','valid_until'],
    ];
    private const TABLES = ['representatives'=>'member_representatives'];
    private const REFERENCES = [
        'members'=>['status_id'=>['member_statuses','status_external_id'],'type_id'=>['member_types','type_external_id'],'billing_recipient_id'=>['billing_recipients','billing_recipient_external_id']],
        'team_seasons'=>['team_id'=>['teams','team_external_id'],'season_id'=>['seasons','season_external_id']],
        'team_players'=>['member_id'=>['members','member_external_id'],'team_season_id'=>['team_seasons','team_season_external_id']],
        'team_staff'=>['member_id'=>['members','member_external_id'],'team_season_id'=>['team_seasons','team_season_external_id'],'staff_function_id'=>['staff_functions','staff_function_external_id']],
        'technical_leads'=>['member_id'=>['members','member_external_id'],'team_season_id'=>['team_seasons','team_season_external_id']],
        'representatives'=>['member_id'=>['members','member_external_id'],'relation_type_id'=>['representative_relation_types','relation_type_external_id']],
    ];

    public function table(string $name): string
    {
        $schema = explode('.',(new Tenant)->getTable(),2)[0];
        if (!in_array($schema,['clubora','clubunio'],true)) throw new \LogicException('Reviewed ClubUnio schema required');
        return $schema.'.'.$name;
    }

    public function dependencies(string $kind): array
    {
        return array_values(array_unique(array_map(fn($reference)=>$reference[0],self::REFERENCES[$kind] ?? [])));
    }

    /** @return array{values:array,resolved:array,dependencies:array,errors:array} */
    public function prepare(Tenant $tenant,string $kind,array $record): array
    {
        $result = ['values'=>$record,'resolved'=>[],'dependencies'=>[],'errors'=>[]];
        foreach (self::REFERENCES[$kind] ?? [] as $field=>[$sourceKind,$sourceField]) {
            $external = $record[$sourceField] ?? null;
            unset($result['values'][$sourceField]);
            if ($external === null || $external === '') continue;
            if (!empty($record[$field])) {
                $result['errors'][] = trans('platform_onboarding.relations.conflicting_reference',['field'=>$field]);
                continue;
            }
            $reference = $this->reference($tenant,$sourceKind,(string)$external);
            $result['dependencies'][] = ['field'=>$field,'source_kind'=>$sourceKind,'external_id'=>(string)$external,'status'=>$reference['status']];
            if ($reference['status'] !== 'resolved') {
                $result['errors'][] = trans('platform_onboarding.relations.reference_'.$reference['status'],['field'=>trans('platform_onboarding.fields.'.$sourceField),'reference'=>(string)$external]);
                continue;
            }
            $result['values'][$field] = $reference['id'];
            $result['resolved'][] = ['field'=>$field,'source_kind'=>$sourceKind,'external_id'=>(string)$external,'id'=>$reference['id'],'label'=>$reference['label']];
        }
        if ($kind === 'members') $this->memberRepresentatives($tenant,$record,$result);
        return $result;
    }

    /** Resolve only provenance from already applied imports, then recheck the actual row. */
    public function reference(Tenant $tenant,string $kind,string $external): array
    {
        if (!isset(PlatformOnboarding::FIELDS[$kind]) || strlen($external)>100) return ['status'=>'missing'];
        $ids = [];
        $batches = DB::connection('clubunio')->table($this->table('platform_imports'))->where('tenant_id',$tenant->id)
            ->where('kind',$kind)->where('status','applied')->pluck('result');
        foreach ($batches as $batch) foreach (json_decode($batch,true,512,JSON_THROW_ON_ERROR) ?? [] as $item) {
            if (($item['external_id'] ?? null) === $external && filter_var($item['id'] ?? null,FILTER_VALIDATE_INT) !== false) $ids[(int)$item['id']] = true;
        }
        if (!$ids) return ['status'=>'missing'];
        if (count($ids)!==1) return ['status'=>'ambiguous'];
        $id = (int)array_key_first($ids);
        $query = DB::connection('clubunio')->table($this->table(self::TABLES[$kind] ?? $kind))->where('tenant_id',$tenant->id)->where('id',$id);
        if (DB::connection('clubunio')->transactionLevel()>0) $query->lockForUpdate();
        $row = $query->first();
        if (!$row || ($kind==='members' ? !empty($row->archived_at) : (isset($row->active) && !$row->active))
            || ($kind==='representatives' && ($row->state ?? '')!=='approved')) return ['status'=>'inactive'];
        return ['status'=>'resolved','id'=>$id,'label'=>$row->name ?? $row->label ?? $row->name_de ?? trim(($row->first_name ?? '').' '.($row->last_name ?? ''))];
    }

    public function rules(string $kind): array
    {
        $rules = ['external_id'=>'required|string|max:100'];
        return $rules + match($kind) {
            'billing_recipients','staff_functions','document_types'=>['code'=>'required|string|max:80|regex:/^[A-Za-z0-9_-]+$/D','name'=>'required|string|max:160','name_de'=>'required|string|max:255','name_en'=>'required|string|max:255',...($kind==='billing_recipients' ? ['email_field'=>'required|in:email,mother_email,father_email'] : [])],
            'seasons'=>['name'=>'required|string|max:100','starts_on'=>'nullable|date_format:Y-m-d','ends_on'=>'nullable|date_format:Y-m-d|after_or_equal:starts_on'],
            'team_seasons'=>['team_id'=>'required|integer|min:1','season_id'=>'required|integer|min:1'],
            'team_players','technical_leads'=>['member_id'=>'required|integer|min:1','team_season_id'=>'required|integer|min:1'],
            'team_staff'=>['member_id'=>'required|integer|min:1','team_season_id'=>'required|integer|min:1','staff_function_id'=>'required|integer|min:1'],
            'representative_relation_types'=>['code'=>'required|string|max:64|regex:/^[a-z][a-z0-9_]*$/D','name_de'=>'required|string|max:255','name_en'=>'required|string|max:255'],
            'representatives'=>['member_id'=>'required|integer|min:1','relation_type_id'=>'required|integer|min:1','kind'=>'required|in:person,organisation','name'=>'required|string|max:255','contact_name'=>'required_if:kind,organisation|nullable|string|max:255','email'=>'nullable|email:rfc|max:254','mobile'=>'nullable|string|max:50','is_legal'=>'required|boolean','valid_from'=>'nullable|date_format:Y-m-d','valid_until'=>'nullable|date_format:Y-m-d|after_or_equal:valid_from'],
            default=>[],
        };
    }

    public function errors(Tenant $tenant,string $kind,array $values): array
    {
        $attributes = [];
        foreach (array_keys($this->rules($kind)) as $field) $attributes[$field] = trans('platform_onboarding.fields.'.$field);
        $errors = Validator::make($values,$this->rules($kind),[],$attributes)->errors()->all();
        if (in_array($kind,['representatives','representative_relation_types'],true) && !app(RepresentativeService::class)->enabled($tenant)) $errors[] = trans('platform_onboarding.relations.representatives_disabled');
        foreach (['name_de','name_en'] as $field) if (!empty($values[$field]) && strip_tags($values[$field])!==$values[$field]) $errors[] = trans('platform_onboarding.relations.plain_label');
        if ($errors) return $errors;
        $query = DB::connection('clubunio')->table($this->table(self::TABLES[$kind] ?? $kind))->where('tenant_id',$tenant->id);
        if (in_array($kind,['billing_recipients','staff_functions','document_types','representative_relation_types'],true)) $query->where('code',$values['code']);
        elseif ($kind==='seasons') $query->where('name',$values['name']);
        elseif ($kind==='representatives') {
            $query->where('member_id',$values['member_id'])->where('relation_type_id',$values['relation_type_id'])->where('state','!=','revoked')
                ->whereExists(function($contacts) use($values) {
                    $contacts->selectRaw('1')->from($this->table('canonical_contacts').' as c')
                        ->whereColumn('c.tenant_id',$this->table('member_representatives').'.tenant_id')->whereColumn('c.id',$this->table('member_representatives').'.contact_id')
                        ->where('c.kind',$values['kind'])->whereRaw('lower(c.name) = ?', [mb_strtolower($values['name'])]);
                });
        } else {
            $query->where('active',true);
            foreach (array_keys(self::REFERENCES[$kind] ?? []) as $field) $query->where($field,$values[$field]);
        }
        if ($query->exists()) $errors[] = trans('platform_onboarding.duplicate');
        return $errors;
    }

    public function identity(string $kind,array $values): string
    {
        if (!isset(self::REFERENCES[$kind])) return mb_strtolower($values['code'] ?? $values['name'] ?? '');
        $identity = array_map(fn($field)=>$values[$field] ?? null,array_keys(self::REFERENCES[$kind]));
        if ($kind==='representatives') $identity[] = mb_strtolower(($values['kind'] ?? '').':'.($values['name'] ?? ''));
        return json_encode($identity,JSON_THROW_ON_ERROR);
    }

    public function create(Account $actor,Tenant $tenant,string $kind,array $values): int
    {
        $this->support($actor,$tenant);
        unset($values['external_id']);
        if (in_array($kind,['billing_recipients','staff_functions','document_types','seasons'],true)) {
            $model = ['billing_recipients'=>BillingRecipient::class,'staff_functions'=>StaffFunction::class,'document_types'=>DocumentType::class,'seasons'=>Season::class][$kind];
            $labels = array_intersect_key($values,array_flip(['name_de','name_en']));
            $input = array_diff_key($values,array_flip(['name_de','name_en']));
            $record = app(CatalogService::class)->save($actor,$tenant,$model,null,$input+['active'=>true,'sort_order'=>0]);
            $this->translations($actor,$tenant,$kind,(int)$record->id,(string)$record->name,$labels);
            return (int)$record->id;
        }
        if ($kind==='representative_relation_types') return (int)app(RepresentativeService::class)->saveRelation($actor,$tenant,null,$values+['revision'=>0,'active'=>true])->id;
        if ($kind==='representatives') {
            $member = Member::where('tenant_id',$tenant->id)->whereNull('archived_at')->findOrFail($values['member_id']);
            unset($values['member_id']);
            return (int)app(RepresentativeService::class)->save($actor,$tenant,$member,null,$values+[
                'revision'=>0,'state'=>'approved','login_enabled'=>false,'login_email'=>null,'right_view'=>true,
                'right_schedule'=>false,'right_documents'=>false,'right_billing'=>false,'right_update'=>false,
            ])->id;
        }
        $model = ['team_seasons'=>TeamSeason::class,'team_players'=>TeamPlayer::class,'team_staff'=>TeamStaff::class,'technical_leads'=>TechnicalLead::class][$kind] ?? null;
        abort_unless($model,422);
        return (int)app(TeamAssignmentService::class)->save($actor,$tenant,$model,null,$values+['active'=>true])->id;
    }

    public function translations(Account $actor,Tenant $tenant,string $kind,int $id,string $name,array $labels): void
    {
        if (!isset(config('clubunio-lookups.tables',[])[$kind])) return;
        foreach (['de','en'] as $locale) if (!empty($labels['name_'.$locale])) {
            $this->support($actor,$tenant);
            app(LookupTranslations::class)->save($actor,$tenant,null,['source_table'=>$kind,'source_id'=>(string)$id,'source_name'=>$name,
                'locale'=>$locale,'label'=>$labels['name_'.$locale],'revision'=>0,'reason'=>trans('platform_onboarding.relations.translation_reason')]);
        }
    }

    public function support(Account $actor,Tenant $tenant): void
    {
        if (!app(OwnerSupport::class)->allows($actor,$tenant)) throw ValidationException::withMessages(['file'=>trans('platform_onboarding.relations.support_required')]);
    }

    /** Document bytes are staged via the existing scan/encryption contract; remote publication stays separate. */
    public function stageDocument(Account $actor,Tenant $tenant,array $input,UploadedFile $file): int
    {
        app(PlatformAdministrationService::class)->authorize($actor);
        $this->support($actor,$tenant);
        $data = Validator::make($input,['member_external_id'=>'required|string|max:100','document_type_external_id'=>'required|string|max:100','confirmed'=>'accepted'])->validate();
        return DB::connection('clubunio')->transaction(function () use ($actor,$tenant,$data,$file) {
            app(PlatformAdministrationService::class)->authorize($actor,true);
            $this->support($actor,$tenant);
            Tenant::whereKey($tenant->id)->lockForUpdate()->firstOrFail();
            $member = $this->reference($tenant,'members',$data['member_external_id']);
            $type = $this->reference($tenant,'document_types',$data['document_type_external_id']);
            if ($member['status']!=='resolved' || $type['status']!=='resolved') throw ValidationException::withMessages(['file'=>trans('platform_onboarding.relations.document_references')]);
            return app(DocumentUploadService::class)->stage($actor,$tenant,'member',$member['id'],['type'=>$type['id'],'portal_visible'=>false],$file);
        });
    }

    private function memberRepresentatives(Tenant $tenant,array $record,array &$result): void
    {
        $raw = $record['representatives_json'] ?? null;
        unset($result['values']['representatives_json']);
        if (!empty($record['birth_date']) && Validator::make(['birth_date'=>$record['birth_date']],['birth_date'=>'date_format:Y-m-d|before_or_equal:today'])->fails()) return;
        if (empty($raw)) {
            if (app(RepresentativeService::class)->enabled($tenant)) {
                try {
                    app(RepresentativeService::class)->requireLegal($record['birth_date'] ?? null,[]);
                    app(MemberBillingRecipientService::class)->validateIntake($tenant,$result['values'],[]);
                } catch (ValidationException $e) { $result['errors'] = [...$result['errors'],...$e->validator->errors()->all()]; }
            } elseif (!empty($result['values']['billing_recipient_key'])) $result['errors'][] = trans('platform_onboarding.relations.representatives_disabled');
            return;
        }
        if (!app(RepresentativeService::class)->enabled($tenant)) { $result['errors'][] = trans('platform_onboarding.relations.representatives_disabled'); return; }
        try {
            $rows = json_decode($raw,true,8,JSON_THROW_ON_ERROR);
            if (!is_array($rows) || !array_is_list($rows) || count($rows)>20 || !$rows) throw new \InvalidArgumentException;
            $normalized = []; $keys = [];
            foreach ($rows as $row) {
                if (!is_array($row) || array_diff(array_keys($row),['external_id','relation_type_external_id','kind','name','contact_name','email','mobile','is_legal','valid_from','valid_until'])) throw new \InvalidArgumentException;
                $external = $row['external_id'] ?? null;
                if (!is_string($external) || $external==='' || strlen($external)>100 || isset($keys[$external])) throw new \InvalidArgumentException;
                $keys[$external] = true;
                $prepared = $this->prepare($tenant,'representatives',$row);
                foreach ($prepared['dependencies'] as $dependency) $result['dependencies'][] = $dependency;
                foreach ($prepared['resolved'] as $reference) $result['resolved'][] = $reference;
                if ($prepared['errors']) { $result['errors'] = [...$result['errors'],...$prepared['errors']]; continue; }
                $value = $prepared['values']; unset($value['external_id']);
                $hash = sha1('clubunio-import:'.$tenant->id.':'.($record['external_id'] ?? '').':'.$external);
                $clientKey = substr($hash,0,8).'-'.substr($hash,8,4).'-5'.substr($hash,13,3).'-8'.substr($hash,17,3).'-'.substr($hash,20,12);
                $normalized[] = $value+['client_key'=>$clientKey,'login_enabled'=>false,'login_email'=>null];
                if (($record['billing_recipient_key'] ?? null)==='representative:'.$external) $result['values']['billing_recipient_key'] = 'representative:'.$clientKey;
            }
            if (!$result['errors']) {
                $result['values']['representatives'] = app(RepresentativeService::class)->intake($tenant,['representatives'=>$normalized,'birth_date'=>$record['birth_date'] ?? null]);
                app(MemberBillingRecipientService::class)->validateIntake($tenant,$result['values'],$result['values']['representatives']);
            }
        } catch (ValidationException $e) { $result['errors'] = [...$result['errors'],...$e->validator->errors()->all()]; }
        catch (\JsonException|\InvalidArgumentException|\TypeError $e) { $result['errors'][] = trans('platform_onboarding.relations.invalid_representatives_json'); }
    }
}
