<?php

namespace App\ClubUnio\Http;

use App\ClubUnio\Models\Tenant;
use App\ClubUnio\Services\{PlatformOnboarding,PlatformImportWorkbook,PlatformImportMapping,PlatformAdministrationService};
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
        return response()->view('clubunio.platform.onboarding',compact('tenant','actor','onboarding','imports','preview','evidence'))->header('Cache-Control','private, no-store');
    }
    public function save(Request $request,int $id,PlatformOnboarding $service)
    {
        $service->save($request->user(PlatformOidcController::guard($request)),Tenant::findOrFail($id),$request->except('_token'));
        return redirect()->route('clubunio.platform.onboarding',$id)->with('notice',trans('platform_onboarding.saved'));
    }
    public function template(Request $request,int $id,string $kind,PlatformImportWorkbook $workbook)
    {
        Tenant::findOrFail($id); abort_unless(isset(PlatformOnboarding::FIELDS[$kind]),404);
        $examples = ['external_id'=>'source-001','first_name'=>'Alex','last_name'=>'Example','company'=>'Example Club','email'=>'alex@example.test','birth_date'=>'2000-01-31','city'=>'Basel','status_id'=>'123','type_id'=>'456','billing_recipient_id'=>'789','name'=>'Juniors','description'=>trans('platform_onboarding.example_text'),'code'=>'active'];
        $hints = array_map(fn($field)=>['title'=>trans('platform_onboarding.fields.'.$field),'prompt'=>trans('platform_onboarding.example',['value'=>$examples[$field]])],PlatformOnboarding::FIELDS[$kind]);
        return response($workbook->write([PlatformOnboarding::FIELDS[$kind]],$hints))->header('Content-Type','application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')->header('Content-Disposition','attachment; filename="clubunio-'.$kind.'-v1.xlsx"')->header('Cache-Control','private, no-store');
    }
    public function upload(Request $request,int $id,PlatformOnboarding $service,PlatformImportWorkbook $workbook)
    {
        $data = $request->validate(['kind'=>'required|in:'.implode(',',array_keys(PlatformOnboarding::FIELDS)),'file'=>'required|file|max:2048','mapping'=>'nullable|array','mapping.*'=>'nullable|integer|min:0|max:19']);
        $extension = strtolower($request->file('file')->getClientOriginalExtension()); abort_unless(in_array($extension,['xlsx','csv'],true),422);
        $rows = $workbook->read($request->file('file')->getRealPath(),$extension);
        $batch = $service->stage($request->user(PlatformOidcController::guard($request)),Tenant::findOrFail($id),$data['kind'],$rows,$data['mapping'] ?? []);
        return redirect()->route('clubunio.platform.onboarding',['id'=>$id,'batch'=>$batch]);
    }
    public function apply(Request $request,int $id,string $batch,PlatformOnboarding $service)
    {
        $request->validate(['confirmed'=>'accepted']);
        $service->apply($request->user(PlatformOidcController::guard($request)),Tenant::findOrFail($id),$batch);
        return redirect()->route('clubunio.platform.onboarding',['id'=>$id,'batch'=>$batch])->with('notice',trans('platform_onboarding.applied'));
    }
    public function suggest(Request $request,int $id,PlatformImportMapping $mapping)
    {
        $data = $request->validate(['kind'=>'required|in:'.implode(',',array_keys(PlatformOnboarding::FIELDS)),'headers'=>'required|string|max:2000','confirmed'=>'accepted']);
        $tenant = Tenant::findOrFail($id); $actor = $request->user(PlatformOidcController::guard($request));
        app(PlatformAdministrationService::class)->authorize($actor);
        $headers = array_map('trim',explode(',',$data['headers'])); abort_if(count($headers)>20,422);
        // Only explicitly entered column names leave ClubUnio; no member rows or documents.
        $suggestion = $mapping->suggest($tenant,$data['kind'],$headers);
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
}
