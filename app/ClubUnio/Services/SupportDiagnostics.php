<?php
namespace App\ClubUnio\Services;

use App\ClubUnio\Models\Account;
use Illuminate\Support\Facades\Validator;

/** Structured, bounded app diagnostics; never accept an arbitrary uploaded log/archive. */
final class SupportDiagnostics
{
    public function encode(array $input, Account $actor, int $tenant): string
    {
        abort_unless(strlen(json_encode($input,JSON_THROW_ON_ERROR))<=524288,422);
        $data=Validator::make($input,[
            'format'=>'required|in:clubunio-support-v1','user'=>'required|array',
            'package'=>['required','string','max:180','regex:/^[A-Za-z0-9_.-]+$/D'],
            'device'=>'required|array:platform,model,os,os_version,physical_device,manufacturer,sdk,browser',
            'device.*'=>'string|max:180',
            'runtime'=>'sometimes|array:environment,locale,viewport_width,viewport_height,text_scale,timezone_offset',
            'runtime.environment'=>'sometimes|string|max:180','runtime.locale'=>'sometimes|string|max:40',
            'runtime.viewport_width'=>'sometimes|numeric|min:1|max:10000','runtime.viewport_height'=>'sometimes|numeric|min:1|max:10000',
            'runtime.text_scale'=>'sometimes|numeric|min:0.1|max:10','runtime.timezone_offset'=>'sometimes|integer|min:-840|max:840',
            'diagnostics'=>'required|array:format,app,version,build,exportedAt,events,errors,droppedEvents,droppedErrors',
            'diagnostics.format'=>'required|in:clubunio-personal-diagnostics-v1',
            'diagnostics.app'=>'required|string|max:80','diagnostics.version'=>'required|string|max:40',
            'diagnostics.build'=>'required|string|max:40','diagnostics.exportedAt'=>'required|date',
            'diagnostics.events'=>'present|array|max:1000',
            'diagnostics.events.*'=>'array:time,route,outcome,milliseconds,status,serverMilliseconds,requestId',
            'diagnostics.events.*.requestId'=>'sometimes|uuid',
            'diagnostics.events.*.time'=>'required|date',
            'diagnostics.events.*.route'=>'required|in:identity,context,profile,chat,planning,expenses,members,registrations,documents,bus,facilities,training,sponsor,notifications,keyboxes,penalty,bootstrap,other',
            'diagnostics.events.*.outcome'=>'required|in:completed,failed',
            'diagnostics.events.*.milliseconds'=>'required|integer|min:0|max:120000',
            'diagnostics.events.*.status'=>'integer|min:100|max:599',
            'diagnostics.events.*.serverMilliseconds'=>'integer|min:0|max:120000',
            'diagnostics.errors'=>'sometimes|array|max:50',
            'diagnostics.errors.*'=>'array:time,source,type,frames',
            'diagnostics.errors.*.time'=>'required|date',
            'diagnostics.errors.*.source'=>'required|in:framework,platform',
            'diagnostics.errors.*.type'=>['required','string','max:80','regex:/^[A-Za-z0-9_<>]+$/D'],
            'diagnostics.errors.*.frames'=>'present|array|max:16',
            'diagnostics.errors.*.frames.*'=>['string','max:220','regex:~^package:clubunio_mobile/[A-Za-z0-9_./-]+\.dart:[0-9]+:[0-9]+$~D'],
            'diagnostics.droppedEvents'=>'sometimes|integer|min:0', 'diagnostics.droppedErrors'=>'sometimes|integer|min:0',
        ])->validate();
        // The ticket's authenticated actor/tenant is authoritative, never the submitted identity.
        $data['user']=['account_id'=>(int)$actor->id,'tenant_id'=>$tenant,'name'=>(string)$actor->display_name,'username'=>(string)$actor->username];
        return json_encode($data,JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE);
    }
}
