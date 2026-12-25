<?php

\App\ClubUnio\Http\EventCheckinWebRoutes::board();

\Illuminate\Support\Facades\Route::post('/language', \App\ClubUnio\Http\LanguageController::class)
    ->middleware('throttle:30,1')->name('clubunio.language');

use App\ClubUnio\Http\AnnouncementPortalController;
use App\ClubUnio\Http\BankAccountPortalController;
use App\ClubUnio\Http\BexioConnectionController;
use App\ClubUnio\Http\BusReservationController;
use App\ClubUnio\Http\ExpensePortalController;
use App\ClubUnio\Http\InvoicePortalController;
use App\ClubUnio\Http\MaterialReceiptPortalController;
use App\ClubUnio\Http\MemberChangePortalController;
use App\ClubUnio\Http\NotificationPortalController;
use App\ClubUnio\Http\PortalController;
use App\ClubUnio\Http\PublicWebController;
use App\ClubUnio\Http\RegistrationPortalController;
use App\ClubUnio\Http\SponsorRunPortalController;
use App\ClubUnio\Http\SponsorRunPublicController;
use App\ClubUnio\Http\TeamPlanningController;
use App\ClubUnio\Http\TenantNavigationController;
use App\ClubUnio\Http\TrainingPlanController;
use App\ClubUnio\Http\UseActiveTenant;
use App\ClubUnio\Http\UseClubWorkspace;
use App\ClubUnio\Models\Tenant;
use App\ClubUnio\Services\InvoiceAccessService;
use App\ClubUnio\Services\InvoicePdfService;
use App\ClubUnio\Services\LegacyMaterialReceiptService;
use App\ClubUnio\Services\MaterialReceiptService;
use App\ClubUnio\Services\MemberDocumentService;
use Filament\Http\Middleware\SetUpPanel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/account-deletion/{locale?}', \App\ClubUnio\Http\AccountDeletionInformationController::class)->where('locale', '[a-z]{2}')->name('clubunio.account-deletion');

require __DIR__.'/clubunio-platform.php';
require __DIR__.'/clubunio-social-insights.php';
require __DIR__.'/clubunio-clubhouse.php';
require __DIR__.'/clubunio-material-inventory.php';
require __DIR__.'/clubunio-member-association.php';
require __DIR__.'/clubunio-sfv-members.php';
require __DIR__.'/erp-access.php';
Route::get('/integrations/erpnext/stage-pilot', [\App\ClubUnio\Http\StageErpNextPilotController::class, 'open'])
    ->middleware(['auth:clubunio', 'throttle:30,1'])->name('clubunio.stage.erpnext-pilot.open');
Route::get('/help', \App\ClubUnio\Http\SupportCenterController::class)->name('clubunio.support.help');
Route::post('/help', \App\ClubUnio\Http\SupportCenterController::class)->middleware('throttle:6,1');
Route::match(['get','post'], '/help/sign-in', \App\ClubUnio\Http\PublicSupportIntake::class)
    ->middleware('throttle:5,1')->name('clubunio.support.login-help');
Route::get('/support/club/{club}/sign-in', [\App\ClubUnio\Http\PublicSupportIntake::class, 'inbox'])
    ->whereNumber('club')->middleware('auth:clubunio')->name('clubunio.support.club-intake');
Route::get('/platform/support/sign-in', [\App\ClubUnio\Http\PublicSupportIntake::class, 'inbox'])
    ->middleware(\App\ClubUnio\Http\RequirePlatformAdministrator::class)->name('clubunio.support.platform-intake');
Route::match(['get','post'], '/support/club/{club}', \App\ClubUnio\Http\SupportCenterController::class)
    ->whereNumber('club')->middleware('throttle:30,1')->name('clubunio.support.center');
Route::match(['get','post'], '/platform/support', \App\ClubUnio\Http\SupportCenterController::class)
    ->middleware([\App\ClubUnio\Http\RequirePlatformAdministrator::class, 'throttle:30,1'])->name('clubunio.platform.support');
require __DIR__.'/clubunio-marketing.php';

Route::match(['get', 'post'], '/campaign-response/{tenant:slug}/{token}', [\App\ClubUnio\Http\MemberCampaignController::class, 'response'])
    ->where('token', '[a-f0-9]{64}')->middleware('throttle:20,1')->name('clubunio.campaign.response');
Route::post('/campaign-feedback', \App\ClubUnio\Http\CampaignFeedbackController::class)
    ->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class)
    ->middleware('throttle:60,1')->name('clubunio.campaign.feedback');
Route::get('/campaign-letter/{tenant:slug}/{campaign}/{recipient}', [\App\ClubUnio\Http\MemberCampaignController::class, 'letter'])
    ->whereNumber(['campaign', 'recipient'])->middleware(['auth:clubunio', 'throttle:120,1'])->name('clubunio.campaign.letter');
Route::get('/campaign-letters/{tenant:slug}/{campaign}', [\App\ClubUnio\Http\MemberCampaignController::class, 'letters'])
    ->whereNumber('campaign')->middleware(['auth:clubunio', 'throttle:4,1'])->name('clubunio.campaign.letters');

Route::match(['GET', 'POST'], '/social-data/{operation}', \App\ClubUnio\Http\SocialStudioController::class)
    ->where('operation', '[a-z-]+')
    ->middleware(['auth:clubunio', SetUpPanel::class.':clubunio', UseActiveTenant::class, 'throttle:120,1'])
    ->name('clubunio.social.data');

Route::get('/social-test-image/{tenantId}/{id}', [\App\ClubUnio\Http\SocialStudioController::class, 'testImage'])
    ->whereNumber('tenantId')->whereUuid('id')->middleware(['signed', 'throttle:120,1'])
    ->name('clubunio.social.test-image');

Route::match(['GET', 'POST'], '/chat-data/{operation}', \App\ClubUnio\Http\WebChatController::class)
    ->where('operation', '[a-z-]+')
    ->middleware(['auth:clubunio', SetUpPanel::class.':clubunio', UseActiveTenant::class, 'throttle:120,1'])
    ->name('clubunio.chat.data');

Route::middleware('auth:clubunio')->group(function () {
    Route::get('/api-docs', [\App\ClubUnio\Http\ApiDocumentationController::class, 'show'])->name('clubunio.api-docs');
    Route::get('/api-docs/openapi.json', [\App\ClubUnio\Http\ApiDocumentationController::class, 'specification'])->name('clubunio.api-docs.specification');
});

Route::get('/signage', [PublicWebController::class, 'domainSignage'])->middleware('throttle:120,1')->name('clubunio.public.domain-signage');
Route::get('/signage/{tenant:slug}', [PublicWebController::class, 'signage'])->middleware('throttle:120,1')->name('clubunio.public.signage');
Route::get('/join/{tenant:slug}', [PublicWebController::class, 'registration'])->middleware('throttle:60,1')->name('clubunio.public.registration');
Route::post('/join/{tenant:slug}', [PublicWebController::class, 'submit'])->middleware('throttle:5,10')->name('clubunio.public.registration.submit');

Route::get('/sponsor-run', [SponsorRunPublicController::class, 'landing'])->middleware('throttle:60,1')->name('clubunio.sponsor.public');
Route::post('/sponsor-run/info', [SponsorRunPublicController::class, 'info'])->middleware('throttle:120,1')->name('clubunio.sponsor.public.info');
Route::post('/sponsor-run/submit', [SponsorRunPublicController::class, 'submit'])->middleware('throttle:20,1')->name('clubunio.sponsor.public.submit');
Route::post('/sponsor-run/confirm', [SponsorRunPublicController::class, 'confirm'])->middleware('throttle:20,1')->name('clubunio.sponsor.public.confirm');

Route::get('/portal/login', [PortalController::class, 'loginForm'])->name('clubunio.portal.login');
Route::post('/portal/login', [PortalController::class, 'login']);
Route::get('/portal/profile', [\App\ClubUnio\Http\PersonalProfileController::class, 'portal'])
    ->middleware('auth:portal')->name('clubunio.portal.profile');
Route::get('/portal/{tenant:slug}/members', [PortalController::class, 'members'])
    ->middleware('auth:portal')->name('clubunio.portal.members');
Route::post('/portal/logout', [PortalController::class, 'logout'])
    ->middleware('auth:portal')->name('clubunio.portal.logout');

Route::middleware('auth:portal')->group(function () {
    Route::get('/portal/{tenant:slug}/sponsor-runs', [SponsorRunPortalController::class, 'index'])->name('clubunio.portal.sponsor-runs');
    Route::get('/portal/{tenant:slug}/sponsor-runs/{event}', [SponsorRunPortalController::class, 'show'])->whereNumber('event')->name('clubunio.portal.sponsor-run');
    Route::post('/portal/{tenant:slug}/sponsor-participants/{participant}/pledge', [SponsorRunPortalController::class, 'pledge'])->whereNumber('participant')->middleware('throttle:20,1')->name('clubunio.portal.sponsor-run.pledge');
    Route::post('/portal/{tenant:slug}/sponsor-participants/{participant}/operations', [SponsorRunPortalController::class, 'operations'])->whereNumber('participant')->middleware('throttle:30,1')->name('clubunio.portal.sponsor-run.operations');
    Route::post('/portal/{tenant:slug}/sponsor-participants/{participant}/share', [SponsorRunPortalController::class, 'share'])->whereNumber('participant')->middleware('throttle:10,1')->name('clubunio.portal.sponsor-run.share');
    Route::get('/portal/{tenant:slug}/material-history/{receipt}/pdf', function (Request $request, Tenant $tenant, int $receipt) {
        return app(LegacyMaterialReceiptService::class)->pdf($request->user('portal'), $tenant, $receipt, false, $request->boolean('original'));
    })->whereNumber('receipt')->name('clubunio.portal.material.history.pdf');
    Route::get('/portal/{tenant:slug}/material', [MaterialReceiptPortalController::class, 'index'])->name('clubunio.portal.material.index');
    Route::get('/portal/{tenant:slug}/material/{receipt}', [MaterialReceiptPortalController::class, 'show'])->whereNumber('receipt')->name('clubunio.portal.material.show');
    Route::post('/portal/{tenant:slug}/material/{receipt}/confirm', [MaterialReceiptPortalController::class, 'confirm'])->whereNumber('receipt')->middleware('throttle:10,1')->name('clubunio.portal.material.confirm');
    Route::get('/portal/{tenant:slug}/material/{receipt}/pdf', function (Request $request, Tenant $tenant, int $receipt) {
        return app(MaterialReceiptService::class)->pdf($request->user('portal'), $tenant, $receipt);
    })->whereNumber('receipt')->name('clubunio.portal.material.pdf');
    Route::get('/portal/{tenant:slug}/announcements', [AnnouncementPortalController::class, 'index'])->name('clubunio.portal.announcements');
    Route::get('/portal/{tenant:slug}/announcements/{announcement}', [AnnouncementPortalController::class, 'show'])->whereNumber('announcement')->name('clubunio.portal.announcement');
    Route::get('/portal/{tenant:slug}/members/{member}/edit', [MemberChangePortalController::class, 'show'])->whereNumber('member')->name('clubunio.portal.member.edit');
    Route::post('/portal/{tenant:slug}/members/{member}/changes', [MemberChangePortalController::class, 'submit'])->whereNumber('member')->middleware('throttle:10,1')->name('clubunio.portal.member.submit');
    Route::post('/portal/{tenant:slug}/member-changes/{change}/withdraw', [MemberChangePortalController::class, 'withdraw'])->whereNumber('change')->name('clubunio.portal.member.withdraw');
    Route::get('/portal/{tenant:slug}/member-documents/{document}', function (Request $request, Tenant $tenant, int $document) {
        return app(MemberDocumentService::class)->openPortal($request->user('portal'), $tenant, $document, $request->boolean('download'));
    })->whereNumber('document')->name('clubunio.portal.member.document');
    Route::get('/portal/{tenant:slug}/invoices', [InvoicePortalController::class, 'index'])->name('clubunio.portal.invoices');
    Route::get('/portal/{tenant:slug}/invoices/{invoice}', [InvoicePortalController::class, 'show'])->whereNumber('invoice')->name('clubunio.portal.invoice');
    Route::get('/portal/{tenant:slug}/bank-accounts', [BankAccountPortalController::class, 'index'])->name('clubunio.portal.banks');
    Route::post('/portal/{tenant:slug}/bank-accounts/{account?}', [BankAccountPortalController::class, 'save'])->whereNumber('account')->name('clubunio.portal.bank.save');
    Route::get('/portal/{tenant:slug}/expenses', [ExpensePortalController::class, 'index'])->name('clubunio.portal.expenses');
    Route::get('/portal/{tenant:slug}/expenses/new', [ExpensePortalController::class, 'create'])->name('clubunio.portal.expense.create');
    Route::post('/portal/{tenant:slug}/expenses', [ExpensePortalController::class, 'store'])->name('clubunio.portal.expense.store');
    Route::get('/portal/{tenant:slug}/expenses/{expense}', [ExpensePortalController::class, 'show'])->whereNumber('expense')->name('clubunio.portal.expense');
    Route::post('/portal/{tenant:slug}/expenses/{expense}/status', [ExpensePortalController::class, 'transition'])->whereNumber('expense')->name('clubunio.portal.expense.transition');
    Route::post('/portal/{tenant:slug}/expenses/{expense}/lines/{line?}', [ExpensePortalController::class, 'line'])->whereNumber('expense')->whereNumber('line')->name('clubunio.portal.expense.line');
    Route::get('/portal/{tenant:slug}/expense-documents/{line}', [ExpensePortalController::class, 'document'])->whereNumber('line')->name('clubunio.portal.expense.document');
    Route::get('/portal/{tenant:slug}/notifications', [NotificationPortalController::class, 'index'])->name('clubunio.portal.notifications');
    Route::post('/portal/{tenant:slug}/notifications/read-all', [NotificationPortalController::class, 'readAll'])->name('clubunio.portal.notifications.read-all');
    Route::post('/portal/{tenant:slug}/notifications/{notification}/read', [NotificationPortalController::class, 'read'])->whereNumber('notification')->name('clubunio.portal.notifications.read');
    Route::get('/portal/{tenant:slug}/registrations', [RegistrationPortalController::class, 'index'])->name('clubunio.portal.registrations');
    Route::get('/portal/{tenant:slug}/registrations/{registration}/process', [RegistrationPortalController::class, 'process'])->whereNumber('registration')->name('clubunio.portal.registration.process');
    Route::post('/portal/{tenant:slug}/registrations/{registration}/process/{operation}', [RegistrationPortalController::class, 'processWrite'])->whereNumber('registration')->whereIn('operation', ['transition', 'trials', 'feedback'])->middleware('throttle:30,1')->name('clubunio.portal.registration.process.write');
    Route::get('/portal/{tenant:slug}/registrations/{registration}', [RegistrationPortalController::class, 'show'])->whereNumber('registration')->name('clubunio.portal.registration');
    Route::post('/portal/{tenant:slug}/registrations/{registration}', [RegistrationPortalController::class, 'update'])->whereNumber('registration')->name('clubunio.portal.registration.update');
    Route::get('/portal/{tenant:slug}/registration-documents/{document}', [RegistrationPortalController::class, 'document'])->whereNumber('document')->name('clubunio.portal.registration.document');
});

Route::get('/material/{tenant:slug}/{receipt}/pdf', function (Request $request, Tenant $tenant, int $receipt) {
    return app(MaterialReceiptService::class)->pdf($request->user('clubunio'), $tenant, $receipt, true);
})->whereNumber('receipt')->middleware('auth:clubunio')->name('clubunio.material.pdf');

foreach (['original' => false, 'signed' => true] as $kind => $signed) {
    Route::get('/document-series/{tenant:slug}/{series}/{recipient}/'.$kind, function (Request $request, Tenant $tenant, int $series, int $recipient) use ($signed) {
        return app(\App\ClubUnio\Services\DocumentSeriesService::class)->download($request->user('clubunio'), $tenant, $series, $recipient, $signed);
    })->whereNumber('series')->whereNumber('recipient')->middleware('auth:clubunio')->name('clubunio.document-series.'.$kind);
}

Route::get('/sponsor-run-billing/{invoice}/pdf', function (Request $request, int $invoice) {
    return app(\App\ClubUnio\Services\SponsorRunBillingService::class)->pdf($request->user('clubunio'), \Filament\Facades\Filament::getTenant(), $invoice);
})->whereNumber('invoice')->middleware(['auth:clubunio', SetUpPanel::class.':clubunio', UseActiveTenant::class])->name('clubunio.sponsor.billing.pdf');

Route::get('/material-history/{tenant:slug}/{receipt}/pdf', function (Request $request, Tenant $tenant, int $receipt) {
    return app(LegacyMaterialReceiptService::class)->pdf($request->user('clubunio'), $tenant, $receipt, true, $request->boolean('original'));
})->whereNumber('receipt')->middleware('auth:clubunio')->name('clubunio.material.history.pdf');

Route::post('/tenant/switch', [TenantNavigationController::class, 'switch'])
    ->middleware('auth:clubunio')->name('clubunio.tenant.switch');
Route::redirect('/clubunio/login', '/login');
Route::redirect('/clubunio', '/');
Route::get('/clubunio/{tenant}/{path?}', [TenantNavigationController::class, 'legacy'])
    ->where('path', '.*')->middleware('auth:clubunio');

// Preserve bookmarks without changing the registered Bexio callback or replaying writes.
Route::get('/clubora/{path?}', function (Request $request, ?string $path = null) {
    $target = '/clubunio'.($path !== null ? '/'.$path : '');

    return redirect($target.($request->getQueryString() ? '?'.$request->getQueryString() : ''), 302);
})->where('path', '.*');

Route::middleware('auth:clubunio,portal')->prefix('/bus/{tenant:slug}')->name('clubunio.bus.')->group(function () {
    $controller = BusReservationController::class;
    Route::get('/', [$controller, 'index'])->name('index');
    Route::get('/new', [$controller, 'create'])->name('create');
    Route::post('/', [$controller, 'store'])->name('store');
    Route::get('/options', [$controller, 'options'])->name('options');
    Route::post('/options', [$controller, 'saveOption']);
    Route::get('/{reservation}', [$controller, 'show'])->whereNumber('reservation')->name('show');
    Route::post('/{reservation}/keybox-simulation', [$controller, 'keyboxSimulation'])->whereNumber('reservation')->middleware('throttle:5,1')->name('keybox.simulation');
    Route::get('/{reservation}/edit', [$controller, 'edit'])->whereNumber('reservation')->name('edit');
    Route::post('/{reservation}/reschedule', [$controller, 'reschedule'])->whereNumber('reservation')->name('reschedule');
    Route::post('/{reservation}/decision', [$controller, 'decide'])->whereNumber('reservation')->name('decide');
    Route::get('/{reservation}/assignment', [$controller, 'assignment'])->whereNumber('reservation')->name('assignment');
    Route::post('/{reservation}/assignment', [$controller, 'assign'])->whereNumber('reservation')->name('assign');
});

Route::middleware('auth:clubunio,portal')->prefix('/planning/{tenant:slug}/training-plans')->name('clubunio.training.')->group(function () {
    $controller = TrainingPlanController::class;
    Route::get('/', [$controller, 'index'])->name('index');
    Route::get('/new', [$controller, 'create'])->name('create');
    Route::post('/', [$controller, 'generate'])->middleware('throttle:3,1')->name('generate');
    Route::get('/{plan}', [$controller, 'show'])->whereNumber('plan')->name('show');
    Route::post('/{plan}', [$controller, 'save'])->whereNumber('plan')->name('save');
    Route::post('/{plan}/review', [$controller, 'review'])->whereNumber('plan')->middleware('throttle:3,1')->name('review');
    Route::post('/{plan}/apply', [$controller, 'apply'])->whereNumber('plan')->name('apply');
    Route::get('/{plan}/pdf', [$controller, 'pdf'])->whereNumber('plan')->name('pdf');
    Route::post('/{plan}/archive', [$controller, 'archive'])->whereNumber('plan')->name('archive');
    Route::post('/{plan}/copy', [$controller, 'copy'])->whereNumber('plan')->name('copy');
});

Route::middleware('auth:clubunio,portal')->prefix('/planning/{tenant:slug}')->name('clubunio.planning.')->group(function () {
    $controller = TeamPlanningController::class;
    Route::get('/', [$controller, 'index'])->name('index');
    Route::get('/calendar', [$controller, 'calendar'])->name('calendar');
    Route::get('/calendar/export', [$controller, 'calendarExport'])->name('calendar.export');
    Route::get('/new', [$controller, 'form'])->name('create');
    Route::post('/events', [$controller, 'save'])->name('store');
    Route::get('/absences', [$controller, 'absences'])->name('absences');
    Route::post('/absences/{absence?}', [$controller, 'saveAbsence'])->whereNumber('absence')->name('absence.save');
    Route::delete('/absences/{absence}', [$controller, 'saveAbsence'])->whereNumber('absence')->name('absence.delete');
    Route::get('/options', [$controller, 'options'])->name('options');
    Route::post('/options', [$controller, 'saveOption']);
    Route::get('/sfv', [$controller, 'sfv'])->name('sfv');
    Route::post('/sfv/refresh', [$controller, 'sfvRefresh'])->middleware('throttle:3,1')->name('sfv.refresh');
    Route::get('/sfv/{match}', [$controller, 'sfvForm'])->whereNumber('match')->name('sfv.form');
    Route::post('/sfv/{match}', [$controller, 'sfvImport'])->whereNumber('match')->name('sfv.import');
    Route::match(['GET', 'POST'], '/events/{event}/series', [$controller, 'series'])->whereNumber('event')->name('series');
    Route::post('/events/{event}/series/apply', [$controller, 'seriesApply'])->whereNumber('event')->name('series.apply');
    Route::post('/events/{event}/guests/{guest?}', [$controller, 'guest'])->whereNumber('event')->whereNumber('guest')->name('guest');
    Route::delete('/events/{event}/guests/{guest}', [$controller, 'guest'])->whereNumber('event')->whereNumber('guest')->name('guest.delete');
    Route::post('/events/{event}/invite/{member}', [$controller, 'invite'])->whereNumber('event')->whereNumber('member')->name('invite');
    Route::delete('/events/{event}/invite/{member}', [$controller, 'invite'])->whereNumber('event')->whereNumber('member')->name('invite.delete');
    Route::get('/events/{event}', [$controller, 'show'])->whereNumber('event')->name('show');
    Route::get('/events/{event}/edit', [$controller, 'form'])->whereNumber('event')->name('edit');
    Route::post('/events/{event}', [$controller, 'save'])->whereNumber('event')->name('save');
    Route::post('/events/{event}/members/{member}', [$controller, 'participate'])->whereNumber('event')->whereNumber('member')->name('participate');
});

Route::middleware(['auth:clubunio', SetUpPanel::class.':clubunio', UseActiveTenant::class, UseClubWorkspace::class])
    ->prefix('/accounting-provider')->name('clubunio.accounting-provider.')->group(function () {
        Route::get('/', [\App\ClubUnio\Http\AccountingProviderController::class, 'show'])->name('show');
        Route::post('/', [\App\ClubUnio\Http\AccountingProviderController::class, 'update'])->name('update');
    });

Route::middleware('auth:clubunio')->prefix('/integrations/bexio')->name('clubunio.bexio.')->group(function () {
    $workspace = [SetUpPanel::class.':clubunio', UseActiveTenant::class, UseClubWorkspace::class];
    Route::get('/', [BexioConnectionController::class, 'centralShow'])->middleware($workspace)->name('show');
    Route::post('/connect', [BexioConnectionController::class, 'centralStart'])->middleware([...$workspace, 'throttle:5,1'])->name('start');
    Route::get('/callback', [BexioConnectionController::class, 'centralCallback'])->middleware('throttle:10,1')->name('callback');
});

Route::middleware(['auth:clubunio', SetUpPanel::class.':clubunio', UseActiveTenant::class, UseClubWorkspace::class])
    ->prefix('/mail-transport')->name('clubunio.smtp.')->group(function () {
        Route::get('/', [\App\ClubUnio\Http\PlatformSmtpController::class, 'showClub'])->name('show');
        Route::post('/', [\App\ClubUnio\Http\PlatformSmtpController::class, 'saveClub'])->middleware('throttle:10,1')->name('save');
        Route::post('/microsoft-365/download', [\App\ClubUnio\Http\ClubMicrosoft365MailSetup::class, 'download'])
            ->middleware('throttle:5,1')->name('graph-download');
    });

Route::post('/mail-transport/microsoft-365/handoff', [\App\ClubUnio\Http\ClubMicrosoft365MailSetup::class, 'handoff'])
    ->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class)
    ->middleware('throttle:10,1')->name('clubunio.smtp.graph-handoff');

Route::middleware('auth:clubunio')->prefix('/clubora-bexio/{tenant:slug}')->name('clubunio.bexio.legacy.')->group(function () {
    $controller = BexioConnectionController::class;
    Route::get('/', [$controller, 'show'])->name('show');
    Route::post('/connect', [$controller, 'start'])->middleware('throttle:5,1')->name('start');
    Route::get('/callback', [$controller, 'callback'])->middleware('throttle:10,1')->name('callback');
});

Route::get('/clubora-invoice-preview/{tenant:slug}/{invoice}/{source}', function (Request $request, Tenant $tenant, int $invoice, string $source) {
    abort_unless($request->user('clubunio')->canAccessTenant($tenant), 403);
    app(InvoiceAccessService::class)->visible($request->user('clubunio'), $tenant)->findOrFail($invoice);

    return response()->view('clubunio.invoices.viewer', [
        'url' => route('clubunio.invoices.pdf', compact('tenant', 'invoice', 'source')),
    ])->header('Cache-Control', 'private, no-store')->header('X-Frame-Options', 'SAMEORIGIN')
        ->header('X-Content-Type-Options', 'nosniff');
})->middleware('auth:clubunio')->whereNumber('invoice')->whereIn('source', ['bexio', 'local'])->name('clubunio.invoices.preview');

Route::get('/clubora-invoice-pdf/{tenant:slug}/{invoice}/{source}', function (Request $request, Tenant $tenant, int $invoice, string $source) {
    abort_unless($request->user('clubunio')->canAccessTenant($tenant), 403);

    return app(InvoicePdfService::class)->open($request->user('clubunio'), $tenant, $invoice, $source === 'bexio', $request->boolean('download'));
})->middleware('auth:clubunio')->whereNumber('invoice')->whereIn('source', ['bexio', 'local'])->name('clubunio.invoices.pdf');

Route::get('/clubora-expense-documents/{tenant:slug}/{line}', function (Request $request, Tenant $tenant, int $line) {
    $data = $request->validate(['index' => 'nullable|integer|min:0|max:100']);

    return app(MemberDocumentService::class)->openExpense($request->user('clubunio'), $tenant, $line, $request->boolean('download'), (int) ($data['index'] ?? 0));
})->middleware('auth:clubunio')->whereNumber('line')->name('clubunio.expenses.document');
Route::match(['get','post'],'/platform/clubs/{tenant}/ai',\App\ClubUnio\Http\PlatformAiController::class)
    ->whereNumber('tenant')->middleware([\App\ClubUnio\Http\RequirePlatformAdministrator::class,'throttle:20,1'])->name('clubunio.platform.ai');

Route::get('/ai-documents/{tenant:slug}/{document}', function (Request $request, Tenant $tenant, int $document) {
    return app(\App\ClubUnio\Services\TenantAiKnowledge::class)->download($request->user('clubunio'), $tenant, $document);
})->middleware('auth:clubunio')->whereNumber('document')->name('clubunio.ai.documents.download');

Route::get('/admin/{path?}', fn () => redirect('/'))->where('path', '.*');

Route::get('/clubora-documents/{tenant:slug}/{document}', function (Request $request, Tenant $tenant, int $document) {
    return app(MemberDocumentService::class)->open($request->user('clubunio'), $tenant, $document, $request->boolean('download'));
})->middleware('auth:clubunio')->whereNumber('document')->name('clubunio.documents.open');

Route::get('/clubora-registration-documents/{tenant:slug}/{document}', function (Request $request, Tenant $tenant, int $document) {
    return app(MemberDocumentService::class)->openRegistration($request->user('clubunio'), $tenant, $document, $request->boolean('download'));
})->middleware('auth:clubunio')->whereNumber('document')->name('clubunio.registrations.document');

// Interaction-driven heartbeat; no anonymous or background polling keep-alive.
Route::post('/auth/activity', function (Request $request) {
    abort_unless(config('clubunio-web-sso.enabled'), 404);
    foreach (['platform', 'clubunio', 'portal'] as $guard) {
        if (($actor = $request->user($guard)) && \App\ClubUnio\Services\KeycloakWebAssurance::acceptsSession(
            $actor, $request->session()->get($guard.'.oidc.assurance'), $guard === 'platform')) {
            return response()->noContent()->header('Cache-Control', 'private, no-store');
        }
    }
    abort(401);
})->middleware('throttle:3,1')->name('clubunio.auth.activity');
