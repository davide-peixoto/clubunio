<?php

namespace App\ClubUnio\Http;

use App\ClubUnio\Services\{PlatformMonitoring,TenantDomainService};
use Illuminate\Http\Request;

final class PlatformMonitoringIngestController
{
    public function __invoke(Request $request,PlatformMonitoring $monitoring)
    {
        abort_if(app(TenantDomainService::class)->resolve($request),404);
        abort_unless($request->isSecure() || app()->environment('testing'),404);
        $raw=$request->getContent();
        abort_if(strlen($raw)>8192 || !str_starts_with(strtolower((string)$request->header('Content-Type')),'application/json'),413);
        $collector=(string)$request->header('X-ClubUnio-Collector');
        abort_unless(preg_match('/\A[a-z0-9-]{1,50}\z/D',$collector),401);
        $source=$monitoring->source($collector);
        $secret=$source['secret']??null;
        $timestamp=(string)$request->header('X-ClubUnio-Timestamp');
        $signature=(string)$request->header('X-ClubUnio-Signature');
        abort_unless($source['kind']==='external' && is_string($secret) && strlen($secret)>=32
            && preg_match('/\A[0-9]{10}\z/D',$timestamp) && abs(time()-(int)$timestamp)<=120
            && preg_match('/\A[a-f0-9]{64}\z/D',$signature)
            && hash_equals(hash_hmac('sha256',$timestamp."\n".$raw,$secret),$signature),401);
        try { $input=json_decode($raw,true,16,JSON_THROW_ON_ERROR); } catch (\JsonException) { abort(422); }
        abort_unless(is_array($input),422);
        $inserted=$monitoring->record($collector,$input);
        // An independent collector also detects a stopped local timer while the
        // application itself is still reachable.
        $monitoring->evaluateStale();
        return response()->json(['accepted'=>true,'inserted'=>$inserted])->header('Cache-Control','no-store');
    }
}
