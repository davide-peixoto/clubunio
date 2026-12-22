<?php

use App\ClubUnio\Models\Account;
use App\ClubUnio\Models\Expense;
use App\ClubUnio\Models\Invoice;
use App\ClubUnio\Models\Tenant;
use App\ClubUnio\Services\BexioContactSyncService;
use App\ClubUnio\Services\BexioInvoiceImportWorkService;
use App\ClubUnio\Services\BexioReconciliationService;
use App\ClubUnio\Services\CampaignMailQueue;
use App\ClubUnio\Services\CampaignOperations;
use App\ClubUnio\Services\KeycloakAccountLinks;
use App\ClubUnio\Services\MemberCampaignService;
use App\ClubUnio\Services\PlatformAdministrationService;
use App\ClubUnio\Services\TeamPlanningImporter;
use App\ClubUnio\Services\TeamPlanningService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Validator;

require __DIR__.'/clubunio-console.php';

Artisan::command('clubunio:expense-accounting {--limit=5}', function () {
    $this->info((string) app(\App\ClubUnio\Services\ExpenseAccountingWork::class)->run((int) $this->option('limit')));
});
Schedule::command('clubunio:expense-accounting')->everyMinute()->withoutOverlapping();
Artisan::command('clubunio:expense-accounting-enqueue {tenant} {expense}', function () {
    return app(\App\ClubUnio\Services\ExpenseAccountingWork::class)
        ->enqueuePreviouslyApproved($this->argument('tenant'), (int) $this->argument('expense')) ? 0 : 1;
});
require __DIR__.'/clubunio-clubhouse-import-workers.php';
require __DIR__.'/clubunio-clubhouse-notification-workers.php';

Schedule::command('clubunio:registration-invitations --limit=20')->everyMinute()->withoutOverlapping(10);
Schedule::command('clubunio:openai-costs-sync')->dailyAt('03:40')->timezone('Europe/Zurich')->withoutOverlapping(1440);

Artisan::command('clubunio:keycloak-test-invite {tenant} {account} {--first-name=} {--last-name=}', function () {
    $db = DB::connection('clubunio');
    abort_unless($db->selectOne('SELECT current_database() AS name')->name === 'clubunio_dev', 403);
    $tenant = Tenant::where('slug', $this->argument('tenant'))->firstOrFail();
    $account = Account::findOrFail($this->argument('account'));
    $email = (string) $account->username;
    abort_unless(preg_match('/\Akeycloak-qa-[a-z0-9-]+@example\.invalid\z/', $email), 403);
    $code = app(KeycloakAccountLinks::class)->invite(
        $tenant, $account, $email, $this->option('first-name'), $this->option('last-name'),
    );
    $this->line(rtrim(config('clubunio-verein-oidc.origin'), '/').'/vereinslogin/oidc/invitation');
    $this->line($code);
});

Artisan::command('clubunio:platform-bootstrap {username}', function () {
    app(PlatformAdministrationService::class)->bootstrap($this->argument('username'));
    $this->info('Initial platform administrator verified. No club permissions changed.');
});

Artisan::command('clubunio:platform-grant {username} {--actor=} {--reason=}', function () {
    $service = app(PlatformAdministrationService::class);
    $data = Validator::make([
        'username' => mb_strtolower(trim($this->argument('username'))),
        'actor' => mb_strtolower(trim((string) $this->option('actor'))),
        'reason' => $this->option('reason'),
    ], [
        'username' => 'required|email|max:255',
        'actor' => 'required|string|max:255',
        'reason' => 'required|string|min:10|max:500',
    ])->validate();

    $actor = Account::whereRaw('lower(username) = ?', [$data['actor']])->first();
    $service->authorize($actor);
    if (! Account::whereRaw('lower(username) = ?', [$data['username']])->exists()) {
        $service->createAccount($actor, [
            'username' => $data['username'],
            'display_name' => $data['username'],
            'password' => $this->secret('New account password'),
            'password_confirmation' => $this->secret('Confirm new account password'),
            'reason' => $data['reason'],
        ]);
    }

    $service->grantAdministrator($actor, $data['username'], $data['reason']);
    $this->info('Platform administrator verified.');
});

Artisan::command('clubunio:planning-import', function () {
    app(TeamPlanningImporter::class)->run();
    $this->info('Planning snapshot imported (idempotent).');
});
Artisan::command('clubunio:planning-reminders {tenant? : Club slug}', function () {
    $slug = $this->argument('tenant');
    $tenants = $slug === null ? Tenant::all() : collect([Tenant::where('slug', $slug)->firstOrFail()]);
    foreach ($tenants as $tenant) {
        $count = app(TeamPlanningService::class)->reminders($tenant);
        $this->info($tenant->slug.': '.$count.' reminder events processed.');
    }
});
Schedule::command('clubunio:planning-reminders')->everyFiveMinutes()->withoutOverlapping();
Artisan::command('clubunio:bexio-contacts {--limit=10}', function () {
    $count = 0;
    $limit = max(1, min(25, (int) $this->option('limit')));
    $deadline = microtime(true) + 45;
    while ($count < $limit && microtime(true) < $deadline && app(BexioContactSyncService::class)->runOne()) {
        $count++;
    }
    $this->info(trans('bexio_contacts.processed', ['count' => $count]));
});
Schedule::command('clubunio:bexio-contacts')->everyMinute()->withoutOverlapping();
Artisan::command('clubunio:bexio-invoice-import-work {--limit=2}', function () {
    $count = 0;
    $limit = max(1, min(5, (int) $this->option('limit')));
    $deadline = microtime(true) + 45;
    while ($count < $limit && microtime(true) < $deadline && app(BexioInvoiceImportWorkService::class)->runOne()) {
        $count++;
    }
    $this->info(trans('bexio_invoice_work.processed', ['count' => $count]));
});
Schedule::command('clubunio:bexio-invoice-import-work')->everyMinute()->withoutOverlapping();
Artisan::command('clubunio:bexio-invoice-import-refresh', function () {
    $this->info(trans('bexio_invoice_work.processed', ['count' => app(BexioInvoiceImportWorkService::class)->scheduleRefreshes()]));
});
Schedule::command('clubunio:bexio-invoice-import-refresh')->everyFifteenMinutes()->withoutOverlapping();
Artisan::command('clubunio:campaign-work', function () {
    $this->info(app(CampaignOperations::class)->runOne() ? 'Test dispatch processed.' : 'No due test dispatch.');
});
Schedule::command('clubunio:campaign-work')->everyMinute()->withoutOverlapping();
Artisan::command('clubunio:campaign-reminders', function () {
    $this->info((string) app(CampaignOperations::class)->automaticReminders());
});
Schedule::command('clubunio:campaign-reminders')->hourly()->withoutOverlapping();
if (MemberCampaignService::devTestMode()) {
    Artisan::command('clubunio:campaign-dev-test-mail', function () {
        $processed = app(CampaignMailQueue::class)->runOne();
        $this->info($processed ? 'DEV test message processed in memory.' : 'No due DEV test message.');
    });
    Schedule::command('clubunio:campaign-dev-test-mail')->everyMinute()->withoutOverlapping();
}
Schedule::command('clubunio:expire-mobile-expense-receipts')->hourly()->withoutOverlapping();
Schedule::command('clubunio:automatic-team-planning --all --limit=100')->everyFifteenMinutes()
    ->withoutOverlapping()->when(fn () => config('automatic_planning.enabled', false));
Schedule::command('clubunio:expire-mobile-expense-ocr')->hourly()->withoutOverlapping();
Schedule::command('clubunio:member-wallet-refresh')->everyMinute()->withoutOverlapping();
Schedule::command('clubunio:google-wallet-refresh')->everyMinute()->withoutOverlapping();
Schedule::command('clubunio:assistant:purge --apply')->dailyAt('03:35')->withoutOverlapping();

Artisan::command('clubunio:bexio-preview {tenant} {actor} {--type=invoice} {--after=0} {--limit=10}', function () {
    $tenant = Tenant::where('slug', $this->argument('tenant'))->firstOrFail();
    $actor = Account::findOrFail((int) $this->argument('actor'));
    $service = app(BexioReconciliationService::class);
    $service->authorize($actor, $tenant);
    $type = $this->option('type');
    if (! in_array($type, ['invoice', 'expense'], true)) {
        $this->error('Invalid type');

        return 1;
    }
    $model = $type === 'invoice' ? Invoice::class : Expense::class;
    $field = $type === 'invoice' ? 'bexio_invoice_id' : 'bexio_bill_id';
    $rows = $model::where('tenant_id', $tenant->id)->where('active', true)->where('id', '>', max(0, (int) $this->option('after')))
        ->whereNotNull($field)->where($field, '<>', '')->where($field, '<>', '-')->orderBy('id')->limit(max(1, min(25, (int) $this->option('limit'))))->get();
    $deadline = microtime(true) + 45;
    $cursor = max(0, (int) $this->option('after'));
    $failed = 0;
    foreach ($rows as $row) {
        if (microtime(true) >= $deadline) {
            break;
        }
        $check = $service->preview($actor, $tenant, $type, $row->id);
        $state = DB::connection('clubunio')->table('clubora.bexio_checks')->where('id', $check)->value('state');
        $cursor = $row->id;
        $failed += $state === 'failed' ? 1 : 0;
        $this->line('Check '.$check.': '.$state);
    }
    $this->info('Next --after='.$cursor.'; errors='.$failed.'; preview only, no status applied.');

    return $failed ? 1 : 0;
});

Schedule::command('clubunio:payment-sandbox:process --limit=50')->everyMinute()->withoutOverlapping(5)
    ->when(fn () => app(\App\ClubUnio\Integrations\Payments\Sandbox\SandboxGate::class)->enabled());
