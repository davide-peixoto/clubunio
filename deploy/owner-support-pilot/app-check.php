<?php
// Native directory check and private DE/EN projections. No browser session or user login is created.
use App\ClubUnio\Services\{PlatformAdministrationService,PlatformSupportMetrics,PlatformWikiReader,SupportBusinessHours};
use Illuminate\Support\Facades\DB;
require getcwd().'/vendor/autoload.php';
$app = require getcwd().'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
set_exception_handler(function(Throwable $e){fwrite(STDERR, get_class($e).' at '.$e->getLine().PHP_EOL);exit(1);});
function confirmCheck($ok): void { if (!$ok) throw new LogicException('Pilot verification failed'); }
$env = $argv[1];
$cfg = config('clubunio-platform-oidc');
$db = DB::connection('clubunio');
confirmCheck(in_array($env,['dev','stage'],true) && $cfg['client'] === 'clubunio-platform-'.$env
    && $cfg['issuer'] === 'https://auth.clubunio.com/realms/clubunio'
    && $db->selectOne('select current_database() n')->n === 'clubunio_'.$env
    && App\ClubUnio\Http\PlatformOidcController::required()
    && config('clubunio-owner-erpnext.origin') === 'https://erp-dev.clubunio.com');
$readers = 0;
foreach ($cfg['subjects'] as $subject => $id) {
    $actor = App\ClubUnio\Models\Account::find($id);
    if (!app(PlatformAdministrationService::class)->allowed($actor)) continue;
    foreach (['de','en'] as $locale) {
        app()->setLocale($locale);
        $wikiDrafts = app(PlatformWikiReader::class)->fetch($env, $locale, $subject);
        confirmCheck(array_keys($wikiDrafts) === ['platform','club_staff']);
        $html = view('clubunio.support.platform-wiki',compact('wikiDrafts'))->render();
        confirmCheck(str_contains($html,e($wikiDrafts['platform']['title'])) && !str_contains($html,'platform_wiki.'));
        $metrics = app(PlatformSupportMetrics::class)->dashboard();
        $panel = view('clubunio.support.platform-dashboard',compact('metrics'))->render();
        confirmCheck(str_contains($panel,trans('support_metrics.title')) && !str_contains($panel,'support_metrics.')
            && str_contains($panel,'08:00') && str_contains($panel, '17:00'));
    }
    $readers++;
}
confirmCheck($readers > 0);
$hours = new SupportBusinessHours(require config_path('clubunio-support-metrics.php'));
$start = Carbon\CarbonImmutable::parse('2026-12-31 16:00:00 Europe/Zurich');
confirmCheck($hours->deadline($start, 2)->toDateTimeString() === '2027-01-04 09:00:00');
echo json_encode(['env'=>$env,'readers'=>$readers,'languages'=>2,'dashboard'=>true,
    'wiki'=>true,'sla'=>true,'cases'=>$metrics['counts']['total']]),PHP_EOL;
