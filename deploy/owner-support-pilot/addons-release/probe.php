<?php

use App\ClubUnio\Models\Account;
use App\ClubUnio\Services\WebsiteAddonKnowledge;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;

require getcwd().'/vendor/autoload.php';
$app = require getcwd().'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
set_exception_handler(static function (Throwable $error) {
    fwrite(STDERR, get_class($error).' '.basename($error->getFile()).':'.$error->getLine().PHP_EOL);
    exit(1);
});
function ensure(bool $valid): void {
    if (!$valid) throw new LogicException('Addon verification failed');
}
$env = $argv[1];
$db = DB::connection('clubunio');
ensure(in_array($env,['dev','stage','prod'],true));
ensure($db->selectOne('select current_database() as db')->db === 'clubunio_'.$env);
$service = app(WebsiteAddonKnowledge::class);
$checks = 0;
$db->beginTransaction();
try {
    $db->statement('SET TRANSACTION READ ONLY');
    // Exercise the service locally without creating a user session or transmitting files.
    $account = Account::where('active',true)->where('api_only',false)->firstOrFail(['id']);
    $route = app('router')->getRoutes()->getByName('clubunio.support.help');
    ensure($route !== null);
    foreach (['de','en'] as $locale) {
        app()->setLocale($locale);
        $websiteAddons = $service->articles($locale,null);
        $html = view('clubunio.support.website-addons',['platform'=>false,'websiteAddons'=>$websiteAddons])->render();
        ensure(count($websiteAddons)===3 && count($service->articles($locale,'WordPress'))===1);
        foreach (WebsiteAddonKnowledge::PACKAGES as $key=>[$file,$hash]) {
            ensure(str_contains($html,$file) && str_contains($html,$hash));
            $request = Request::create('/help','GET',['addon'=>$key]);
            $request->setRouteResolver(fn()=>$route);
            ensure(!$service->allowed($request,$account));
            $request->setLaravelSession(new Illuminate\Session\Store('test',new Illuminate\Session\ArraySessionHandler(5)));
            try {
                $service->download($request,null);
                throw new LogicException('Unexpected guest access');
            } catch (HttpException $e) {
                ensure($e->getStatusCode() === 403);
            }
            $response = $service->download($request,$account);
            ensure($response->headers->hasCacheControlDirective('no-store'));
            ensure($response->headers->hasCacheControlDirective('private'));
            ensure($response->headers->get('Content-Type') === 'application/zip');
            ensure(hash('sha256',$response->getContent()) === $hash);
            $request->attributes->set('clubunio_impersonation',true);
            ensure(!$service->allowed($request,$account));
            $checks++;
        }
    }
} finally {
    $db->rollBack();
}
echo json_encode(['status'=>'ok','env'=>$env,'packages_by_language'=>$checks],JSON_THROW_ON_ERROR);
