<?php

namespace App\ClubUnio\Mobile;

use App\ClubUnio\Services\{AccountDeletionRequests, ChatParentalConsent, SupportAccess};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;

final class MobilePrivacyController
{
    public function index(Request $request)
    {
        $actor=$request->attributes->get('mobile.actor'); $tenant=$request->attributes->get('mobile.tenant');
        app(SupportAccess::class)->role($request,$actor,$tenant);
        $ready=Schema::connection('clubunio')->hasTable('clubora.account_deletion_requests');
        return response()->json(['data'=>[
            'deletion_available'=>$ready && config('clubunio-support.enabled',false),'deletion'=>$ready?app(AccountDeletionRequests::class)->current($actor,$tenant):null,
            'chat'=>app(ChatParentalConsent::class)->profile($actor,$tenant),
        ]])->header('Cache-Control','private, no-store');
    }
    public function deletion(Request $request)
    {
        $request->validate(['confirmed'=>'required|accepted']);
        abort_unless(config('clubunio-support.enabled',false) && Schema::connection('clubunio')->hasTable('clubora.account_deletion_requests'),503);
        app(AccountDeletionRequests::class)->submit($request->attributes->get('mobile.actor'),$request->attributes->get('mobile.tenant'),
            fn()=>app(MobileSessions::class)->authenticate($request));
        return $this->index($request);
    }
    public function consent(Request $request)
    {
        $d=$request->validate(['member_id'=>'required|integer|min:1','revision'=>'required|integer|min:0',
            'allowed'=>'required|boolean','guardian_confirmed'=>'required|accepted']);
        app(ChatParentalConsent::class)->decide($request->attributes->get('mobile.actor'),$request->attributes->get('mobile.tenant'),
            (int)$d['member_id'],(int)$d['revision'],(bool)$d['allowed'],fn()=>app(MobileSessions::class)->authenticate($request));
        return $this->index($request);
    }
}
