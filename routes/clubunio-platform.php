<?php

use App\ClubUnio\Http\PlatformAdministrationController;
use App\ClubUnio\Http\RequirePlatformAdministrator;
use Illuminate\Support\Facades\Route;

require __DIR__.'/clubunio-owner-support.php';
require __DIR__.'/clubunio-platform-onboarding.php';
require __DIR__.'/clubunio-platform-subscriptions.php';
require __DIR__.'/clubunio-platform-smtp.php';
require __DIR__.'/clubunio-platform-monitoring.php';
require __DIR__.'/clubunio-platform-import-relations.php';
require __DIR__.'/clubunio-platform-provisioning.php';
require __DIR__.'/clubunio-platform-integrations.php';
require __DIR__.'/clubunio-platform-ai.php';

Route::get('/app/registration/return', \App\ClubUnio\Http\RegistrationAppReturnController::class)
    ->middleware('throttle:30,1')->name('clubunio.registration.app-return');

Route::get('/application-status', [\App\ClubUnio\Http\RegistrationApplicantController::class, 'status'])
    ->middleware(['auth:portal', 'throttle:60,1'])->name('clubunio.applicant.status');

Route::get('/vereinslogin/oidc/start', [\App\ClubUnio\Http\PlatformOidcController::class, 'start'])
    ->middleware('throttle:20,1')->block(10,10)->name('clubunio.verein.oidc.start');
Route::get('/vereinslogin/oidc/callback', [\App\ClubUnio\Http\PlatformOidcController::class, 'callback'])
    ->middleware('throttle:20,1')->block(10,10)->name('clubunio.verein.oidc.callback');
Route::get('/vereinslogin/oidc/invitation', [\App\ClubUnio\Http\PlatformOidcController::class, 'invitation'])
    ->middleware('throttle:20,1')->name('clubunio.verein.oidc.invite');
Route::post('/vereinslogin/oidc/invitation', [\App\ClubUnio\Http\PlatformOidcController::class, 'start'])
    ->middleware('throttle:10,1')->block(10,10)->name('clubunio.verein.oidc.invite.accept');
Route::get('/vereinslogin/oidc/mobile/native', [\App\ClubUnio\Http\PlatformOidcController::class, 'start'])
    ->middleware('throttle:20,1')->name('clubunio.verein.oidc.mobile.native');
Route::get('/vereinslogin/oidc/mobile', [\App\ClubUnio\Http\PlatformOidcController::class, 'mobile'])
    ->middleware('throttle:20,1')->name('clubunio.verein.oidc.mobile');
Route::post('/vereinslogin/oidc/mobile', [\App\ClubUnio\Http\PlatformOidcController::class, 'start'])
    ->middleware('throttle:10,1')->block(10,10)->name('clubunio.verein.oidc.mobile.start');

Route::get('/club-logo/{id}/{version}.png', [PlatformAdministrationController::class, 'logo'])
    ->whereNumber('id')->where('version', '[a-f0-9]{64}')->middleware('throttle:120,1')->name('clubunio.tenant-logo');
Route::get('/platform/login', [PlatformAdministrationController::class, 'loginForm'])->name('clubunio.platform.login');
Route::post('/platform/login', [PlatformAdministrationController::class, 'login'])->middleware('throttle:5,1');
Route::get('/platform/oidc/start', [\App\ClubUnio\Http\PlatformOidcController::class, 'start'])
    ->middleware('throttle:20,1')->block(10,10)->name('clubunio.platform.oidc.start');
Route::get('/platform/oidc/callback', [\App\ClubUnio\Http\PlatformOidcController::class, 'callback'])
    ->middleware('throttle:20,1')->block(10,10)->name('clubunio.platform.oidc.callback');
Route::get('/vereinslogin/oidc/platform-migration', [\App\ClubUnio\Http\PlatformOidcController::class, 'start'])
    ->middleware('throttle:20,1')->block(10,10)->name('clubunio.verein.oidc.platform-migration');
Route::prefix('platform')->middleware(RequirePlatformAdministrator::class)->group(function () {
    Route::match(['get','post'],'/erpnext', \App\ClubUnio\Http\PlatformErpNextController::class)->middleware('throttle:30,1')->name('clubunio.platform.erpnext');
    Route::post('/language', [\App\ClubUnio\Http\PlatformOwnerController::class, 'language'])->middleware('throttle:30,1')->name('clubunio.platform.language');
    Route::get('/owner', [\App\ClubUnio\Http\PlatformOwnerController::class, 'dashboard'])->name('clubunio.platform.owner');
    Route::get('/product', \App\ClubUnio\Http\PlatformProductController::class)->name('clubunio.platform.product');
    Route::match(['get','post'],'/product/board', \App\ClubUnio\Http\PlatformBoardController::class)->middleware('throttle:60,1')->name('clubunio.platform.product.board');
    Route::get('/operations', [\App\ClubUnio\Http\PlatformOwnerController::class, 'operations'])->name('clubunio.platform.operations');
    Route::post('/operations', [\App\ClubUnio\Http\PlatformOwnerController::class, 'record'])->middleware('throttle:20,1')->name('clubunio.platform.operations.record');
    Route::get('/profile', [\App\ClubUnio\Http\PersonalProfileController::class, 'platform'])->name('clubunio.platform.profile');
    Route::get('/users', [PlatformAdministrationController::class, 'platformUsers'])->name('clubunio.platform.users');
    Route::post('/users', [PlatformAdministrationController::class, 'createPlatformUser'])->middleware('throttle:10,1')->name('clubunio.platform.users.create');
    Route::post('/users/{account}', [PlatformAdministrationController::class, 'changePlatformUser'])
        ->whereNumber('account')->middleware('throttle:20,1')->name('clubunio.platform.users.change');
    Route::post('/users/{account}/keycloak-invitation', [PlatformAdministrationController::class, 'invitePlatformUser'])
        ->whereNumber('account')->middleware('throttle:4,1')->block(45, 5)->name('clubunio.platform.users.invite');
    Route::get('/', [PlatformAdministrationController::class, 'index'])->name('clubunio.platform.index');
    Route::post('/tenants', [PlatformAdministrationController::class, 'create'])->middleware('throttle:10,1')->name('clubunio.platform.create');
    Route::post('/accounts', [PlatformAdministrationController::class, 'createAccount'])->middleware('throttle:10,1')->name('clubunio.platform.account.create');
    Route::get('/tenants/{id}', [PlatformAdministrationController::class, 'show'])->whereNumber('id')->name('clubunio.platform.show');
    Route::post('/tenants/{id}', [PlatformAdministrationController::class, 'change'])->whereNumber('id')->middleware('throttle:30,1')->name('clubunio.platform.change');
    Route::post('/tenants/{id}/keycloak-migration', [PlatformAdministrationController::class, 'keycloakMigration'])
        ->whereNumber('id')->middleware('throttle:6,1')->block(120, 5)->name('clubunio.platform.keycloak-migration');
    Route::post('/logout', [PlatformAdministrationController::class, 'logout'])->name('clubunio.platform.logout');
});
