<?php

namespace App\ClubUnio\Http;

use App\ClubUnio\Models\Tenant;
use App\ClubUnio\Services\{PlatformOnboarding,PlatformImportWorkbook,PlatformImportMapping,PlatformAdministrationService,PlatformImportRelations};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class PlatformOnboardingController
{
    public function show(Request $request,int $id,PlatformOnboarding $service)
    {
        $tenant = Tenant::findOrFail($id);
        $actor = $request->user(PlatformOidcController::guard($request));
        $onboarding = DB::connection('clubunio')->table('clubora.platform_onboarding')->where('tenant_id',$id)->first();
        $imports = DB::connection('clubunio')->table('clubora.platform_imports')->where('tenant_id',$id)->orderByDesc('created_at')->limit(25)->get(['id','kind','status','created_at','applied_at']);
        $preview = $request->filled('batch') ? $service->preview($tenant,$request->validate(['batch'=>'required|uuid'])['batch']) : null;
        $evidence = $service->evidence($tenant);
        if ($request->expectsJson()) {
            return response()->json([
                'tenant'=>['id'=>(int)$tenant->id,'name'=>$tenant->name,'slug'=>$tenant->slug],
                'onboarding'=>['revision'=>(int)($onboarding->revision ?? 0),'contact_name'=>$onboarding->contact_name ?? null,'contact_email'=>$onboarding->contact_email ?? null,'steps'=>json_decode($onboarding->checklist ?? '[]',true)],
                'evidence'=>$evidence,
                'importKinds'=>collect(PlatformOnboarding::FIELDS)->map(fn($fields,$kind)=>['kind'=>$kind,'label'=>trans('platform_onboarding.kinds.'.$kind),
                    'fields'=>array_map(fn($field)=>['key'=>$field,'label'=>trans('platform_onboarding.fields.'.$field)],$fields),
                    'dependencies'=>app(PlatformImportRelations::class)->dependencies($kind),'template_version'=>2])->values(),
                'imports'=>$imports,
                'preview'=>$preview ? ['id'=>$preview['batch']->id,'kind'=>$preview['batch']->kind,'status'=>$preview['batch']->status,'rows'=>$preview['rows']] : null,
            ])->header('Cache-Control','private, no-store');
        }
        $aiMappingAllowed = app(\App\ClubUnio\Services\TenantAiPolicy::class)->allows($actor,$tenant,'import_mapping');
        return response()->view('clubunio.platform.onboarding',compact('tenant','actor','onboarding','imports','preview','evidence','aiMappingAllowed'))->header('Cache-Control','private, no-store');
    }
    public function save(Request $request,int $id,PlatformOnboarding $service)
    {
        $service->save($request->user(PlatformOidcController::guard($request)),Tenant::findOrFail($id),$request->except('_token'));
        if ($request->expectsJson()) return response()->json(['ok'=>true]);
        return redirect()->route('clubunio.platform.onboarding',$id)->with('notice',trans('platform_onboarding.saved'));
    }
    public function template(Request $request,int $id,string $kind,PlatformImportWorkbook $workbook)
    {
        Tenant::findOrFail($id); abort_unless(isset(PlatformOnboarding::FIELDS[$kind]),404);
        $examples = ['external_id'=>'source-001','first_name'=>'Alex','last_name'=>'Example','company'=>'Example Club','email'=>'alex@example.test','birth_date'=>'2000-01-31','city'=>'Basel','status_id'=>'123','type_id'=>'456','billing_recipient_id'=>'789','name'=>'Juniors','description'=>trans('platform_onboarding.example_text'),'code'=>'active',
            'name_de'=>'Aktiv','name_en'=>'Active','email_field'=>'email','starts_on'=>'2026-07-01','ends_on'=>'2027-06-30','kind'=>'person','contact_name'=>'Alex Example','mobile'=>'+41000000000','is_legal'=>'1','valid_from'=>'2026-01-01','valid_until'=>'2027-12-31','billing_recipient_key'=>'self',
            'representatives_json'=>'[{"external_id":"rep-1","relation_type_external_id":"parent-1","kind":"person","name":"Alex Example","email":"alex@example.test","is_legal":true}]','exit_date'=>'2026-06-30','mother_name'=>'Alex Example','mother_email'=>'alex@example.test','father_name'=>'Alex Example','father_email'=>'alex@example.test'];
        $hints = array_map(fn($field)=>['title'=>trans('platform_onboarding.fields.'.$field),'prompt'=>trans('platform_onboarding.example',['value'=>$examples[$field] ?? 'source-001']),
            'max'=>in_array($field,['representatives_json','description'],true) ? 2000 : (str_ends_with($field,'external_id') ? 100 : 255)],PlatformOnboarding::FIELDS[$kind]);
        return response($workbook->write([PlatformOnboarding::FIELDS[$kind]],$hints,'v2'))->header('Content-Type','application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')->header('Content-Disposition','attachment; filename="clubunio-'.$kind.'-v2.xlsx"')->header('Cache-Control','private, no-store');
    }
    public function upload(Request $request,int $id,PlatformOnboarding $service,PlatformImportWorkbook $workbook)
    {
        $data = $request->validate(['kind'=>'required|in:'.implode(',',array_keys(PlatformOnboarding::FIELDS)),'file'=>'required|file|max:2048','mapping'=>'nullable|array','mapping.*'=>'nullable|integer|min:0|max:19']);
        $extension = strtolower($request->file('file')->getClientOriginalExtension()); abort_unless(in_array($extension,['xlsx','csv'],true),422);
        $rows = $workbook->read($request->file('file')->getRealPath(),$extension);
        $batch = $service->stage($request->user(PlatformOidcController::guard($request)),Tenant::findOrFail($id),$data['kind'],$rows,$data['mapping'] ?? []);
        if ($request->expectsJson()) return response()->json(['ok'=>true,'batch'=>$batch,'url'=>route('clubunio.platform.onboarding',['id'=>$id,'batch'=>$batch])]);
        return redirect()->route('clubunio.platform.onboarding',['id'=>$id,'batch'=>$batch]);
    }
    public function apply(Request $request,int $id,string $batch,PlatformOnboarding $service)
    {
        $request->validate(['confirmed'=>'accepted']);
        $service->apply($request->user(PlatformOidcController::guard($request)),Tenant::findOrFail($id),$batch);
        if ($request->expectsJson()) return response()->json(['ok'=>true,'batch'=>$batch,'status'=>'applied']);
        return redirect()->route('clubunio.platform.onboarding',['id'=>$id,'batch'=>$batch])->with('notice',trans('platform_onboarding.applied'));
    }
    public function suggest(Request $request,int $id,PlatformImportMapping $mapping)
    {
        $data = $request->validate(['kind'=>'required|in:'.implode(',',array_keys(PlatformOnboarding::FIELDS)),'headers'=>'required|string|max:2000','confirmed'=>'accepted']);
        $tenant = Tenant::findOrFail($id); $actor = $request->user(PlatformOidcController::guard($request));
        app(PlatformAdministrationService::class)->authorize($actor);
        $headers = array_map('trim',explode(',',$data['headers'])); abort_if(count($headers)>20,422);
        // Only explicitly entered column names leave ClubUnio; no member rows or documents.
        $suggestion = $mapping->suggest($tenant,$data['kind'],$headers,$request->user(PlatformOidcController::guard($request)));
        if ($request->expectsJson()) return response()->json(['kind'=>$data['kind'],'mapping'=>$suggestion]);
        return redirect()->route('clubunio.platform.onboarding',$id)->with('mapping_suggestion',$suggestion)->with('mapping_kind',$data['kind']);
    }
    public function errors(Request $request,int $id,string $batch,PlatformOnboarding $service)
    {
        $preview = $service->preview(Tenant::findOrFail($id),$batch);
        $stream = fopen('php://temp','w+');
        fputcsv($stream,[trans('platform_onboarding.row'),trans('platform_onboarding.errors')],',','"','');
        foreach ($preview['rows'] as $row) foreach ($row['errors'] as $error) {
            $safe = preg_match('/^[\s]*[=+@-]/u',$error) ? "'".$error : $error;
            fputcsv($stream,[$row['number'],$safe],',','"','');
        }
        rewind($stream); $csv = stream_get_contents($stream); fclose($stream);
        return response("\xEF\xBB\xBF".$csv)->header('Content-Type','text/csv; charset=UTF-8')->header('Content-Disposition','attachment; filename="clubunio-import-errors.csv"')->header('Cache-Control','private, no-store');
    }

    public function document(Request $request,int $id,PlatformImportRelations $relations)
    {
        $data = $request->validate(['member_external_id'=>'required|string|max:100','document_type_external_id'=>'required|string|max:100','confirmed'=>'accepted','file'=>'required|file|max:20480']);
        $tenant = Tenant::findOrFail($id);
        $upload = $relations->stageDocument($request->user(PlatformOidcController::guard($request)),$tenant,$data,$request->file('file'));
        $state = DB::connection('clubunio')->table($relations->table('document_uploads'))->where('tenant_id',$id)->where('id',$upload)->first(['state','result_id']);
        if ($request->expectsJson()) return response()->json(['ok'=>true,'upload_id'=>$upload,'state'=>$state->state,'document_id'=>$state->result_id]);
        return redirect()->route('clubunio.platform.onboarding',$id)->with('notice',trans('platform_onboarding.relations.document_staged'));
    }
}
