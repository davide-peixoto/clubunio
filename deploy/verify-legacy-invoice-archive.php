<?php

/** Read-only native copy/live verification; original invoice access remains unchanged. */
use App\ClubUnio\Models\{Invoice, Tenant};
use App\ClubUnio\Services\LegacyInvoiceArchive;
use Illuminate\Support\Facades\{DB, Http, Mail, Queue};

try {
    umask(0077);
    $home = '/root/clubunio-releases/legacy-invoice-archive-20261203';
    $root = '/home/runcloud/webapps/ClubUnioProd';
    $database = $argv[1] ?? '';
    $live = $database === 'clubunio_prod' && ($argv[2] ?? '') === 'read-only-live';
    if (! $live && ! preg_match('/^clubunio_invoice_archive_qa_[a-f0-9]{8}$/D', $database)) {
        throw new LogicException('Explicit isolated database or read-only verification required');
    }
    require $root.'/vendor/autoload.php';
    if (! $live) {
        foreach (['Services/LegacyInvoiceArchive.php', 'Services/DashboardService.php', 'Mobile/MobileInvoiceController.php', 'Resources/DossierTables.php'] as $file) {
            require $home.'/files/app/ClubUnio/'.$file;
        }
    }
    $app = require $root.'/bootstrap/app.php';
    $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
    if (! $live) {
        $connection = json_decode(file_get_contents('/root/clubunio-releases/svs-startup-20261202/connection.json'), true, 512, JSON_THROW_ON_ERROR);
        $connection['database'] = $database;
        config(['database.connections.clubunio' => $connection]);
        DB::purge('clubunio');
    }
    config(['logging.default' => 'null', 'cache.default' => 'array', 'session.driver' => 'array']);
    Http::preventStrayRequests(); Mail::fake(); Queue::fake();
    $db = DB::connection('clubunio');
    if ($db->selectOne('SELECT current_database() d')->d !== $database) {
        throw new LogicException('Database mismatch');
    }
    $db->beginTransaction();
    $db->statement('SET TRANSACTION READ ONLY');
    $schema = explode('.', (new Invoice)->getTable())[0];
    $digest = fn ($table) => $db->selectOne("SELECT md5(coalesce(string_agg(to_jsonb(t)::text,'' ORDER BY to_jsonb(t)::text),'')) h FROM $schema.$table t")->h;
    $before = [$digest('invoices'), $digest('invoice_lines')];
    $archive = app(LegacyInvoiceArchive::class);
    $all = fn () => Invoice::where('tenant_id', 12)->where('active', true);
    $total = $all()->count();
    $hidden = $all()->whereIn((new Invoice)->qualifyColumn('id'), $archive->archivedIds())->count();
    $visible = $archive->filter()->apply($all(), [])->count();
    $restored = $archive->filter()->apply($all(), ['include' => true])->count();
    if ($hidden < 1 || $visible + $hidden !== $total || $restored !== $total) {
        throw new LogicException('Default/archived listing mismatch');
    }
    $hiddenQuery = $all()->whereIn((new Invoice)->qualifyColumn('id'), $archive->archivedIds());
    if ((clone $hiddenQuery)->whereNotNull('bexio_invoice_id')->where('bexio_invoice_id', '<>', '')->exists()
        || (clone $hiddenQuery)->whereHas('season', fn ($q) => $q->where('ends_on', '>=', now('Europe/Zurich')->toDateString()))->exists()) {
        throw new LogicException('Protected invoice was archived');
    }
    $sample = (clone $hiddenQuery)->firstOrFail();
    if (! Invoice::where('tenant_id', 12)->findOrFail($sample->id)->active) {
        throw new LogicException('Archive changed direct access or active state');
    }
    $sourceCount = $all()->whereNotNull('bexio_invoice_id')->where('bexio_invoice_id', '<>', '')->count();
    if ($archive->apply($all())->whereNotNull('bexio_invoice_id')->where('bexio_invoice_id', '<>', '')->count() !== $sourceCount) {
        throw new LogicException('Bexio invoice disappeared');
    }
    $tenant = Tenant::findOrFail(12);
    $actor = App\ClubUnio\Models\Account::findOrFail(2);
    $dashboard = app(App\ClubUnio\Services\DashboardService::class);
    $openDefault = $dashboard->openInvoices($actor, $tenant)->count();
    $openWithArchive = $dashboard->openInvoices($actor, $tenant, true)->count();
    if ($openDefault > $openWithArchive || $dashboard->openSummary($actor, $tenant)['count'] !== $openDefault) {
        throw new LogicException('Open invoice list/summary mismatch');
    }
    $mobile = app(App\ClubUnio\Mobile\MobileInvoiceController::class);
    if ($mobile->query($actor, $tenant)->whereIn((new Invoice)->qualifyColumn('id'), $archive->archivedIds())->exists()
        || $mobile->query($actor, $tenant, true)->whereIn((new Invoice)->qualifyColumn('id'), $archive->archivedIds())->count() !== $hidden) {
        throw new LogicException('Mobile default/history mismatch');
    }
    $page = new App\ClubUnio\Resources\InvoiceResource\Pages\ListInvoices;
    $table = App\ClubUnio\Resources\DossierTables::configure(Filament\Tables\Table::make($page), 'invoices');
    if (! array_key_exists('legacy_archive', $table->getFilters())) {
        throw new LogicException('Dossier archive toggle missing');
    }
    foreach (['de','en'] as $locale) {
        $catalog = require ($live ? $root : $home.'/files').'/lang/'.$locale.'/invoice_archive.php';
        if (! is_string($catalog['show']) || ! is_string($catalog['description'])) {
            throw new LogicException('Translation missing');
        }
    }
    if ($before !== [$digest('invoices'), $digest('invoice_lines')]) {
        throw new LogicException('Financial data changed');
    }
    $db->rollBack();
    $result = ['passed' => true, 'read_only' => true, 'invoice_count' => $total, 'hidden' => $hidden,
        'visible' => $visible, 'with_archive' => $restored, 'bexio_visible' => $sourceCount,
        'open_default' => $openDefault, 'open_with_archive' => $openWithArchive, 'mobile_history_checked' => true,
        'invoice_and_lines_unchanged' => true, 'sample_direct_access_preserved' => true];
    file_put_contents($home.'/'.($live ? 'live-result.json' : 'copy-result.json'), json_encode($result, JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));
    echo json_encode($result, JSON_THROW_ON_ERROR), PHP_EOL;
} catch (Throwable $e) {
    file_put_contents('/root/clubunio-releases/legacy-invoice-archive-20261203/verify-error-private.txt', (string) $e);
    fwrite(STDERR, 'Invoice archive verification stopped; private diagnostics retained'.PHP_EOL);
    exit(1);
}
