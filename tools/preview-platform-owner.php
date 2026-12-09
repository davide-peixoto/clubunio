<?php

// Synthetic, local-only visual fixture. Never loads tenant data or sends requests.
require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
config(['clubunio-support.enabled'=>false,'app.url'=>'http://127.0.0.1:8098','session.driver'=>'array']);
Illuminate\Support\Facades\URL::forceRootUrl('http://127.0.0.1:8098');
$request = Illuminate\Http\Request::create('http://127.0.0.1:8098/platform/owner');
$request->setLaravelSession(app('session')->driver());
$app->instance('request',$request);
view()->share('errors',new Illuminate\Support\ViewErrorBag);
$actor = (new App\ClubUnio\Models\Account)->forceFill(['id'=>999,'display_name'=>'Synthetic Owner']);
$tenant = (new App\ClubUnio\Models\Tenant)->forceFill(['id'=>999,'name'=>'FC Horizon DEMO','slug'=>'horizon-demo']);
$directory = storage_path('framework/testing/owner-preview');
if (!is_dir($directory)) mkdir($directory,0777,true);
foreach (['de','en'] as $locale) {
    app()->setLocale($locale);
    $snapshot=['as_of'=>now()->toIso8601String(),'days'=>7,'tenants'=>12,'members'=>3240,'sync_errors'=>3,'tickets_open'=>5,'tickets_waiting'=>2,'onboarding'=>3,
        'api'=>['requests'=>12450,'error_percent'=>0.08,'p95_ms'=>187,'sample_count'=>10000],
        'ai'=>[(object)['id'=>999,'name'=>'FC Horizon DEMO','estimated_microusd'=>12500000,'reserved_microusd'=>300000]],
        'attention'=>[(object)['id'=>999,'name'=>'FC Horizon DEMO','total'=>3]],
        'billing'=>['CHF'=>['active'=>9,'mrr_minor'=>89100,'unpaid_minor'=>19800]]];
    $html=view('clubunio.platform.owner-dashboard',compact('actor','snapshot'))->render();
    file_put_contents($directory.'/dashboard-'.$locale.'.html',$html);
    $records=[(object)['kind'=>'restore','tenant_name'=>null,'effective_status'=>'ok','title'=>'Synthetic restore check','evidence'=>'Synthetic evidence only. No live systems accessed.','observed_at'=>'2026-12-01 09:00 UTC','valid_until'=>'2026-12-02 09:00 UTC','actor_id'=>999,'amount_minor'=>null]];
    file_put_contents($directory.'/operations-'.$locale.'.html',view('clubunio.platform.owner-operations',[
        'actor'=>$actor,'records'=>$records,'costs'=>[],'environment'=>'dev','ready'=>true,'tenants'=>collect([$tenant]),
    ])->render());
    file_put_contents($directory.'/onboarding-'.$locale.'.html',view('clubunio.platform.onboarding',[
        'actor'=>$actor,'tenant'=>$tenant,'onboarding'=>null,'imports'=>collect(),'preview'=>null,
        'evidence'=>['administrator'=>true,'package'=>true,'lookups'=>false,'domains'=>false,'imports'=>0],
    ])->render());
    file_put_contents($directory.'/subscription-'.$locale.'.html',view('clubunio.platform.subscription',[
        'actor'=>$actor,'tenant'=>$tenant,'subscription'=>null,'terms'=>['package'=>'start','interval'=>'month','currency'=>'CHF','base_minor'=>0,'discount_bps'=>0,'modules'=>[],'addons'=>[],'oneoffs'=>[]],
        'amounts'=>['recurring_minor'=>0,'discount_minor'=>0,'oneoff_minor'=>0,'total_minor'=>0],
        'previews'=>new Illuminate\Pagination\LengthAwarePaginator([],0,20),'versions'=>collect(),
    ])->render());
}
file_put_contents($directory.'/router.php', <<<'PHP'
<?php
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if (preg_match('~^/__owner-preview/([a-z]+-(?:de|en))$~D',$path,$match)) {
    $file=__DIR__.'/'.$match[1].'.html';
    if(is_file($file)) { header('Content-Type: text/html; charset=utf-8'); readfile($file); return true; }
    http_response_code(404); return true;
}
return false;
PHP);
echo "Synthetic DE/EN previews written to storage/framework/testing/owner-preview.\n";
