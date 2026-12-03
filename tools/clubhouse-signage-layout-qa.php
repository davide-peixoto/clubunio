<?php
// Static synthetic render only; no database writes or server routes.
use App\ClubUnio\Models\Tenant;
use Illuminate\Support\Facades\URL;
if (PHP_SAPI!=='cli') exit(2);
require dirname(__DIR__).'/vendor/autoload.php';
$app=require dirname(__DIR__).'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
URL::forceRootUrl('http://127.0.0.1:8096');URL::forceScheme('http');
$tenant=new Tenant;$tenant->forceFill(['id'=>0,'name'=>'SV Sissach DEMO']);
$out=dirname(__DIR__).'/storage/app/private/clubhouse-signage-qa';
if(!is_dir($out))mkdir($out,0700,true);
foreach(['de','en'] as $locale) foreach(['club','clubunio','empty','long'] as $variant){
    app()->setLocale($locale);$english=$locale==='en';
    $sections=[];
    foreach(['food','softdrinks','beer'] as $type){
        $names=match($type){'food'=>$english?['Bratwurst with fries','Club burger','French fries','Cheese toast','Mixed salad']:['Bratwurst mit Pommes','Club-Burger','Pommes frites','Käsetoast','Gemischter Salat'],
            'softdrinks'=>$english?['Mineral water · 50 cl','Cola · 33 cl','Apple spritzer · 50 cl','Lemon iced tea · 50 cl','Orange juice · 20 cl']:['Mineral · 50 cl','Cola · 33 cl','Apfelschorle · 50 cl','Eistee Zitrone · 50 cl','Orangensaft · 20 cl'],
            default=>$english?['Lager · 33 cl','Lager · 50 cl','Shandy · 33 cl','Wheat beer · 50 cl','Alcohol-free · 33 cl']:['Lager · 33 cl','Lager · 50 cl','Panaché · 33 cl','Weizen · 50 cl','Alkoholfrei · 33 cl']};
        $items=[];foreach($names as $i=>$name)$items[]=['name'=>$name,'description'=>null,'price_chf'=>$type==='food'?($i===0?'14.50':'6.00'):'4.50','allergens'=>[],'dietary'=>[]];
        $sections[]=['title'=>trans('clubhouse_signage.'.$type),'category'=>$type,'items'=>$items];
    }
    $clubhouse=['brand'=>['title'=>$variant==='clubunio'?'ClubUnio':'SV Sissach','color'=>$variant==='clubunio'?'#164b8a':'#cf1032','ink'=>'#ffffff',
        'logo'=>$variant==='clubunio'?'/brand/blue-v1/clubunio-logo-horizontal-white.svg':'/images/svs-logo.png'],
        'sections'=>$variant==='empty'?[]:$sections,'featured'=>$variant==='empty'?null:($sections[0]['items'][0]+['description'=>$english?'Fresh from our clubhouse kitchen.':'Frisch aus unserer Clubhausküche.']),
        'image'=>'/images/clubhouse/demo-bratwurst.png','date'=>'2026-12-03','timezone'=>'Europe/Zurich','hours'=>[['start'=>'2026-12-03T11:30:00+01:00','end'=>'2026-12-03T20:00:00+01:00']],
        'drafts'=>false,'as_of'=>now()->toIso8601String(),'sponsors'=>$variant==='empty'?[]:array_map(fn($i)=>['name'=>'DEMO Partner '.$i,'logo'=>'/brand/blue-v1/clubunio-logo-horizontal.svg'],range(1,9))];
    $competitions=collect();
    if($variant!=='empty')foreach(range(1,$variant==='long'?40:3) as $i)$competitions->push((object)[
        'starts_at'=>['13:00','15:00','18:00'][($i-1)%3],
        'host_name'=>$variant==='long'?'SV Sissach sehr langer Mannschaftsname Junioren D Promotion':'SV Sissach',
        'guest_name'=>'FC Beispiel '.$i,'host_category'=>'','guest_category'=>'','field'=>['name'=>$english?'Main pitch':'Hauptplatz'],'remarks'=>'DEMO']);
    if($variant==='clubunio')$competitions=collect();
    $html=view('clubunio.public.clubhouse-signage',compact('clubhouse','tenant','competitions'))->render();
    file_put_contents($out.'/'.$locale.'-'.$variant.'.html',$html);
}
echo "8 synthetic fixtures rendered; no database writes.\n";
