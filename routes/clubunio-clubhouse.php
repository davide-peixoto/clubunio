<?php

use App\ClubUnio\Http\ClubhouseController;
use App\ClubUnio\Http\ClubhousePublicRequestController;
use App\ClubUnio\Http\UseActiveTenant;
use Filament\Http\Middleware\SetUpPanel;
use Illuminate\Support\Facades\Route;

Route::get('/clubhouse-menu-images/{tenant:slug}/{image}', [\App\ClubUnio\Http\ClubhouseMenuImageController::class,'show'])
    ->whereUuid('image')->middleware('throttle:120,1')->name('clubunio.clubhouse.image');
Route::get('/clubhouse-menu-image-previews/{tenant:slug}/{image}', [\App\ClubUnio\Http\ClubhouseMenuImageController::class,'preview'])
    ->whereUuid('image')->middleware(['auth:clubunio,portal','throttle:60,1'])->name('clubunio.clubhouse.image-preview');

Route::get('/public/clubhouse/{tenant:slug}', [ClubhouseController::class, 'public'])->middleware('throttle:120,1')->name('clubunio.clubhouse.public');
Route::get('/public/clubhouse/{tenant:slug}/data', [ClubhouseController::class, 'data'])->middleware('throttle:120,1')->name('clubunio.clubhouse.public.data');
Route::get('/public/clubhouse/{tenant:slug}/requests/new', [ClubhousePublicRequestController::class, 'form'])
    ->middleware('throttle:30,1')->name('clubunio.clubhouse.request.form');
Route::post('/public/clubhouse/{tenant:slug}/requests', [ClubhousePublicRequestController::class, 'submit'])
    ->middleware('throttle:6,1')->name('clubunio.clubhouse.request.submit');
Route::get('/public/clubhouse/{tenant:slug}/requests/thanks', [ClubhousePublicRequestController::class, 'thanks'])
    ->middleware('throttle:30,1')->name('clubunio.clubhouse.request.thanks');
Route::get('/public/clubhouse/{tenant:slug}/menus/{menu}/pdf', [ClubhouseController::class, 'publicDocument'])
    ->whereNumber('menu')->middleware('throttle:60,1')->name('clubunio.clubhouse.public.pdf');
Route::get('/clubhouse-menus/{menu}/pdf', [ClubhouseController::class, 'document'])->whereNumber('menu')
    ->middleware(['auth:clubunio', SetUpPanel::class.':clubunio', UseActiveTenant::class])->name('clubunio.clubhouse.pdf');
Route::get('/portal/{tenant:slug}/clubhouse', [ClubhouseController::class, 'portal'])->middleware('auth:portal')->name('clubunio.portal.clubhouse');
Route::get('/portal/{tenant:slug}/clubhouse/requests', [ClubhouseController::class, 'portalRequests'])
    ->middleware('auth:portal')->name('clubunio.portal.clubhouse.requests');
Route::get('/portal/{tenant:slug}/clubhouse/menus/{menu}/pdf', [ClubhouseController::class, 'portalDocument'])
    ->whereNumber('menu')->middleware('auth:portal')->name('clubunio.portal.clubhouse.pdf');
