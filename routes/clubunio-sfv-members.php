<?php

use App\ClubUnio\Http\UseActiveTenant;
use App\ClubUnio\Services\SfvMemberService;
use Filament\Facades\Filament;
use Filament\Http\Middleware\SetUpPanel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/members/{member}/sfv-photo', function (Request $request, int $member) {
    $tenant = Filament::getTenant();
    abort_unless($tenant, 403);
    $result = app(SfvMemberService::class)->read($request->user('clubunio'), $tenant, $member, true);
    if (! $result['found'] || empty($result['photo'])) return response('', 204)->header('Cache-Control', 'private, no-store');
    return response($result['photo']['bytes'])->header('Content-Type', $result['photo']['mime'])
        ->header('Cache-Control', 'private, no-store')->header('X-Content-Type-Options', 'nosniff');
})->whereNumber('member')->middleware(['auth:clubunio', SetUpPanel::class.':clubunio', UseActiveTenant::class, 'throttle:20,1'])->name('clubunio.members.sfv-photo');
