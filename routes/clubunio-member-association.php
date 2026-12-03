<?php

use App\ClubUnio\Models\Tenant;
use App\ClubUnio\Services\MemberAhvAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/portal/{tenant:slug}/members/{member}/association', function (Request $request, Tenant $tenant, int $member) {
    $data = app(MemberAhvAccess::class)->dossier($request->user('portal'), $tenant, $member);
    return response()->view('clubunio.portal.member-association', $data + ['tenant' => $tenant])
        ->header('Cache-Control', 'private, no-store')->header('X-Robots-Tag', 'noindex, nofollow');
})->whereNumber('member')->middleware('auth:portal')->name('clubunio.portal.member.association');
