<?php

namespace App\ClubUnio\Services;

use App\ClubUnio\Models\{Account, Tenant};
use Illuminate\Support\Facades\{Crypt, DB, Validator};
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class PlatformOnboarding
{
    public const STEPS = ['contacts','package','branding','migration','integrations','review'];
    public const FIELDS = [
        'members' => ['external_id','first_name','last_name','company','email','birth_date','city','status_id','type_id','billing_recipient_id'],
        'teams' => ['external_id','name','description'],
        'member_statuses' => ['external_id','code','name'],
        'member_types' => ['external_id','code','name'],
    ];
    public function evidence(Tenant $tenant): array
    {
        $db = DB::connection('clubunio');
        return [
            'administrator'=>$db->table('clubora.tenant_accounts as ta')->join('clubora.accounts as a','a.id','=','ta.account_id')->where('ta.tenant_id',$tenant->id)->where('ta.role','admin')->where('a.active',true)->exists(),
            'package'=>!empty($tenant->license_plan),
            'lookups'=>$db->table('clubora.member_statuses')->where('tenant_id',$tenant->id)->where('active',true)->exists() && $db->table('clubora.member_types')->where('tenant_id',$tenant->id)->where('active',true)->exists(),
            'domains'=>$db->table('clubora.tenant_domains')->where('tenant_id',$tenant->id)->where('active',true)->where('ownership_verified',true)->where('dns_verified',true)->where('tls_verified',true)->exists(),
            'imports'=>$db->table('clubora.platform_imports')->where('tenant_id',$tenant->id)->where('status','applied')->count(),
        ];
    }
    public function save(Account $actor, Tenant $tenant, array $input): void
    {
        $data = Validator::make($input, ['revision'=>'required|integer|min:0','contact_name'=>'nullable|string|max:200','contact_email'=>'nullable|email:rfc|max:254','steps'=>'array','steps.*'=>'in:'.implode(',',self::STEPS)])->validate();
        DB::connection('clubunio')->transaction(function () use ($actor,$tenant,$data) {
            app(PlatformAdministrationService::class)->authorize($actor,true);
            Tenant::whereKey($tenant->id)->lockForUpdate()->firstOrFail();
            $table = DB::connection('clubunio')->table('clubora.platform_onboarding');
            $row = (clone $table)->where('tenant_id',$tenant->id)->first();
            abort_unless((int)($row->revision ?? 0) === (int)$data['revision'],409);
            if (in_array('review',$data['steps'] ?? [],true)) {
                $evidence = $this->evidence($tenant);
                if (empty($data['contact_name']) || empty($data['contact_email']) || !$evidence['administrator'] || !$evidence['package'] || !$evidence['lookups'] || count(array_unique($data['steps'] ?? [])) !== count(self::STEPS)) {
                    throw ValidationException::withMessages(['steps'=>trans('platform_onboarding.review_blocked')]);
                }
            }
            $table->updateOrInsert(['tenant_id'=>$tenant->id], ['revision'=>$data['revision']+1,'contact_name'=>$data['contact_name'] ?? null,'contact_email'=>$data['contact_email'] ?? null,'checklist'=>json_encode(array_values(array_unique($data['steps'] ?? []))),'updated_by'=>$actor->id,'updated_at'=>now()]);
            $this->audit($actor,$tenant,'onboarding.save',['steps'=>$data['steps'] ?? [],'revision'=>$data['revision']+1]);
        });
    }

    public function stage(Account $actor, Tenant $tenant, string $kind, array $rows, array $mapping): string
    {
        app(PlatformAdministrationService::class)->authorize($actor);
        $this->kind($kind);
        $headers = array_shift($rows);
        $mapping = $this->mapping($kind, $headers, $mapping);
        $records = [];
        foreach ($rows as $index=>$row) {
            if (!array_filter($row, fn($v)=>trim((string)$v)!=='')) continue;
            $record = [];
            foreach ($mapping as $field=>$column) {
                $value = trim((string)($row[$column] ?? ''));
                $record[$field] = $value === '' ? null : $value;
            }
            $records[$index] = $record;
        }
        if (!$records) throw ValidationException::withMessages(['file'=>trans('platform_onboarding.empty')]);
        $fingerprint = hash('sha256',json_encode([$kind,$records],JSON_THROW_ON_ERROR));
        return DB::connection('clubunio')->transaction(function () use ($actor,$tenant,$kind,$mapping,$records,$fingerprint) {
            app(PlatformAdministrationService::class)->authorize($actor,true);
            Tenant::whereKey($tenant->id)->lockForUpdate()->firstOrFail();
            $table = DB::connection('clubunio')->table('clubora.platform_imports');
            if ($existing = (clone $table)->where('tenant_id',$tenant->id)->where('kind',$kind)->where('fingerprint',$fingerprint)->first()) return $existing->id;
            $id = (string)Str::uuid();
            $table->insert(['id'=>$id,'tenant_id'=>$tenant->id,'actor_id'=>$actor->id,'kind'=>$kind,'fingerprint'=>$fingerprint,'status'=>'preview','payload'=>Crypt::encryptString(json_encode($records,JSON_THROW_ON_ERROR)),'mapping'=>json_encode($mapping)]);
            $this->audit($actor,$tenant,'import.preview',['id'=>$id,'kind'=>$kind,'count'=>count($records)]);
            return $id;
        });
    }

    public function preview(Tenant $tenant, string $id): array
    {
        $batch = DB::connection('clubunio')->table('clubora.platform_imports')->where('tenant_id',$tenant->id)->where('id',$id)->first();
        abort_unless($batch,404);
        $records = json_decode(Crypt::decryptString($batch->payload),true,512,JSON_THROW_ON_ERROR);
        $rows = $batch->status === 'applied'
            ? collect($records)->map(fn($record,$index)=>['number'=>$index+2,'data'=>$record,'errors'=>[]])->values()->all()
            : $this->validateRows($tenant,$batch->kind,$records);
        return ['batch'=>$batch,'rows'=>$rows];
    }

    public function apply(Account $actor, Tenant $tenant, string $id): void
    {
        DB::connection('clubunio')->transaction(function () use ($actor,$tenant,$id) {
            app(PlatformAdministrationService::class)->authorize($actor,true);
            Tenant::whereKey($tenant->id)->lockForUpdate()->firstOrFail();
            $table = DB::connection('clubunio')->table('clubora.platform_imports')->where('tenant_id',$tenant->id)->where('id',$id);
            $batch = (clone $table)->lockForUpdate()->first(); abort_unless($batch,404);
            if ($batch->status === 'applied') return;
            if ($batch->kind === 'members') {
                if (!app(OwnerSupport::class)->allows($actor,$tenant)) throw ValidationException::withMessages(['file'=>trans('platform_onboarding.support_required')]);
            }
            $preview = $this->preview($tenant,$id);
            if (collect($preview['rows'])->contains(fn($row)=>count($row['errors'])>0)) throw ValidationException::withMessages(['file'=>trans('platform_onboarding.fix_errors')]);
            $result = [];
            foreach ($preview['rows'] as $row) {
                $data = $row['data']; $external = $data['external_id']; unset($data['external_id']);
                // Import is append-only. External identifiers are provenance, never guessed database IDs.
                if ($batch->kind === 'members') {
                    // Existing member validation, representative and permission contracts remain authoritative.
                    $member = app(MemberService::class)->create($actor,$tenant,$data);
                    $newId = $member->id;
                } else {
                    $newId = DB::connection('clubunio')->table('clubora.'.$batch->kind)->insertGetId(['tenant_id'=>$tenant->id,...$data]);
                }
                $result[] = ['external_id'=>$external,'id'=>$newId];
            }
            $table->update(['status'=>'applied','applied_at'=>now(),'result'=>json_encode($result)]);
            $this->audit($actor,$tenant,'import.apply',['id'=>$id,'kind'=>$batch->kind,'count'=>count($result)]);
        });
    }

    public function mapping(string $kind, array $headers, array $mapping): array
    {
        $this->kind($kind); $result = [];
        foreach (self::FIELDS[$kind] as $field) {
            $value = $mapping[$field] ?? array_search($field,$headers,true);
            if ($value === false || $value === '' || $value === null) continue;
            if (filter_var($value,FILTER_VALIDATE_INT) === false || $value < 0 || $value >= count($headers)) throw ValidationException::withMessages(['mapping'=>trans('platform_onboarding.invalid_mapping')]);
            $result[$field] = (int)$value;
        }
        if (!isset($result['external_id']) || count(array_unique($result))!==count($result)) throw ValidationException::withMessages(['mapping'=>trans('platform_onboarding.invalid_mapping')]);
        return $result;
    }

    private function validateRows(Tenant $tenant,string $kind,array $records): array
    {
        $seen = []; $rows = []; $existingKeys = []; $naturalKeys = [];
        $batches = DB::connection('clubunio')->table('clubora.platform_imports')->where('tenant_id',$tenant->id)->where('kind',$kind)->where('status','applied')->pluck('result');
        foreach ($batches as $result) foreach (json_decode($result,true) ?? [] as $item) $existingKeys[$item['external_id']] = true;
        foreach ($records as $index=>$record) {
            $rules = ['external_id'=>'required|string|max:100'];
            if ($kind==='members') $rules += ['first_name'=>'nullable|required_without:company|string|max:255','last_name'=>'nullable|required_without:company|string|max:255','company'=>'nullable|string|max:255','email'=>'nullable|email:rfc|max:254','birth_date'=>'nullable|date_format:Y-m-d|before_or_equal:today','city'=>'nullable|string|max:255','status_id'=>'required|integer','type_id'=>'required|integer','billing_recipient_id'=>'nullable|integer'];
            else $rules += ['name'=>'required|string|max:160','description'=>'nullable|string|max:2000','code'=>'required_unless:kind,teams|nullable|string|max:80'];
            // Teams have no code field.
            if ($kind==='teams') unset($rules['code']);
            $errors = Validator::make($record,$rules)->errors()->all();
            $external = $record['external_id'] ?? '';
            if (isset($seen[$external]) || isset($existingKeys[$external])) $errors[] = trans('platform_onboarding.duplicate');
            $seen[$external] = true;
            $naturalKey = $kind === 'members' ? mb_strtolower($record['email'] ?? '') : mb_strtolower($record['code'] ?? $record['name'] ?? '');
            if ($naturalKey !== '' && isset($naturalKeys[$naturalKey])) $errors[] = trans('platform_onboarding.duplicate');
            if ($naturalKey !== '') $naturalKeys[$naturalKey] = true;
            if ($kind === 'members') {
                foreach (['status_id'=>'member_statuses','type_id'=>'member_types','billing_recipient_id'=>'billing_recipients'] as $field=>$table) {
                    if (!empty($record[$field]) && !DB::connection('clubunio')->table('clubora.'.$table)->where('tenant_id',$tenant->id)->where('active',true)->where('id',$record[$field])->exists()) $errors[] = trans('platform_onboarding.lookup',['field'=>$field]);
                }
                if (!empty($record['email']) && DB::connection('clubunio')->table('clubora.members')->where('tenant_id',$tenant->id)->whereRaw('lower(email) = ?', [mb_strtolower($record['email'])])->exists()) $errors[] = trans('platform_onboarding.duplicate');
            } elseif (!empty($record['code']) && DB::connection('clubunio')->table('clubora.'.$kind)->where('tenant_id',$tenant->id)->where('code',$record['code'])->exists()) $errors[] = trans('platform_onboarding.duplicate');
            elseif ($kind==='teams' && !empty($record['name']) && DB::connection('clubunio')->table('clubora.teams')->where('tenant_id',$tenant->id)->where('name',$record['name'])->exists()) $errors[] = trans('platform_onboarding.duplicate');
            $rows[] = ['number'=>$index+2,'data'=>$record,'errors'=>$errors];
        }
        return $rows;
    }
    private function kind(string $kind): void { abort_unless(isset(self::FIELDS[$kind]),404); }
    private function audit(Account $actor,Tenant $tenant,string $action,array $details): void
    {
        DB::connection('clubunio')->table('clubora.platform_changes')->insert(['actor_id'=>$actor->id,'tenant_id'=>$tenant->id,'action'=>$action,'details'=>json_encode($details)]);
    }
}
