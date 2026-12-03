<?php
// User-authorized DEV fixtures. No publishing, settings changes or outbound work.
use App\ClubUnio\Models\{Account,Tenant};
use App\ClubUnio\Services\{ClubhouseAccess,ClubhouseMenus};
use Illuminate\Support\Facades\{DB,Http,Mail,Notification,Queue};

if (PHP_SAPI !== 'cli' || !in_array($argv[1] ?? '', ['--inspect','--apply'], true)) exit(2);
$root='/var/www/svs-laravel/current';
require $root.'/vendor/autoload.php';
$app=require $root.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$db=DB::connection('clubunio');
abort_unless(gethostname()==='svs-pi-server' && $db->getDatabaseName()==='clubunio_dev',403);
Http::preventStrayRequests(); Mail::fake(); Notification::fake(); Queue::fake();
$tenant=Tenant::where('slug','sv-sissach')->sole();
$service=app(ClubhouseMenus::class);
$actors=Account::whereIn('id',$db->table('clubunio.tenant_accounts')->where('tenant_id',$tenant->id)->pluck('account_id'))->where('active',true)->where('api_only',false)->orderBy('id')->get();
$actor=$actors->first(fn($a)=>app(ClubhouseAccess::class)->allows($a,$tenant,'menus.write'));
abort_unless($actor,403);
$existing=$service->query($tenant)->orderBy('id')->get(['id','title_de','status','revision']);
if($argv[1]==='--inspect') {
    echo json_encode(['database'=>$db->getDatabaseName(),'tenant_id'=>$tenant->id,'slug'=>$tenant->slug,'actor_id'=>$actor->id,'menus'=>$existing],JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE); exit;
}
// Prices and allergen labels are illustrative, not an approved operational menu.
$groups=[
 ['Softdrinks','Soft drinks',[
  ['Mineralwasser still / sprudel · 50 cl','Still / sparkling water · 50 cl','3.50',[],['vegan']],
  ['Cola · 33 cl','Cola · 33 cl','4.00',[],['vegan']],
  ['Cola Zero · 33 cl','Cola Zero · 33 cl','4.00',[],['vegan']],
  ['Rivella Rot · 33 cl','Rivella Red · 33 cl','4.00',['Milch / Milk'],[]],
  ['Apfelschorle · 50 cl','Apple spritzer · 50 cl','4.50',[],['vegan']],
  ['Eistee Zitrone · 50 cl','Lemon iced tea · 50 cl','4.50',[],['vegan']],
  ['Orangensaft · 20 cl','Orange juice · 20 cl','3.50',[],['vegan']],
 ]],
 ['Biere','Beers',[
  ['Lagerbier · 33 cl','Lager beer · 33 cl','4.50',['Gerste / Barley'],[]],
  ['Lagerbier · 50 cl','Lager beer · 50 cl','5.50',['Gerste / Barley'],[]],
  ['Panaché · 33 cl','Shandy · 33 cl','4.50',['Gerste / Barley'],[]],
  ['Weizenbier · 50 cl','Wheat beer · 50 cl','6.00',['Weizen / Wheat','Gerste / Barley'],[]],
  ['Alkoholfreies Bier · 33 cl','Alcohol-free beer · 33 cl','4.50',['Gerste / Barley'],[]],
 ]],
 ['Kleine Clubhausküche','Clubhouse food',[
  ['Bratwurst mit Brot','Bratwurst with bread','7.00',['Weizen / Wheat','Senf / Mustard'],[]],
  ['Cervelat mit Brot','Cervelat sausage with bread','6.50',['Weizen / Wheat','Senf / Mustard'],[]],
  ['Bratwurst mit Pommes frites','Bratwurst with fries','14.50',['Senf / Mustard'],[]],
  ['Pommes frites','French fries','6.00',[],['vegetarisch / vegetarian']],
  ['Club-Burger','Club burger','16.50',['Weizen / Wheat','Milch / Milk','Ei / Egg','Senf / Mustard','Sesam / Sesame'],[]],
  ['Hotdog','Hot dog','7.50',['Weizen / Wheat','Senf / Mustard'],[]],
  ['Käsetoast','Cheese toast','6.50',['Weizen / Wheat','Milch / Milk'],['vegetarisch / vegetarian']],
  ['Gemischter Salat','Mixed salad','8.50',['Senf / Mustard'],['vegetarisch / vegetarian']],
 ]],
];
$result=$db->transaction(function()use($tenant,$actor,$service,$groups){
    Tenant::whereKey($tenant->id)->lockForUpdate()->firstOrFail();
    $before=$service->query($tenant)->orderBy('id')->get()->toJson();
    $ids=[];$created=[];$items=0;
    foreach($groups as [$de,$en,$rows]){
        $title='DEMO · '.$de.' · Clubhaus';
        $matches=$service->query($tenant)->where('title_de',$title)->get();
        abort_if($matches->count()>1,409);
        if($matches->count()===1){$ids[]=(int)$matches[0]->id;continue;}
        $bodyDe="DEMO – Beispieldaten, keine verbindliche Preisliste.\n";
        $bodyEn="DEMO – Sample data, not an approved price list.\n";
        $structured=[];
        foreach($rows as [$name,$english,$price,$allergens,$dietary]){
            $bodyDe.=$name.' — CHF '.$price."\n";
            $bodyEn.=$english.' — CHF '.$price."\n";
            $structured[]=['name'=>$name,'description'=>$english,'price_chf'=>$price,'allergens'=>$allergens,'dietary'=>$dietary];
            $items++;
        }
        $bodyDe.="Allergenangaben sind illustrative Beispiele und vor echtem Betrieb zu prüfen.\nStrukturierte Karte: deutsche Namen mit englischer Beschreibung.";
        $bodyEn.="Allergen labels are illustrative and must be checked before operational use.\nStructured menu: German names with English descriptions.";
        $id=$service->save($actor,$tenant,null,['title_de'=>$title,'title_en'=>'DEMO · '.$en.' · Clubhouse',
          'body_de'=>$bodyDe,'body_en'=>$bodyEn,'valid_from'=>now('Europe/Zurich')->toDateString(),'valid_until'=>'2027-12-31','channels'=>[],
          'structured_content'=>['version'=>1,'sections'=>[['title'=>$de.' / '.$en,'items'=>$structured]]]]);
        $ids[]=$id;$created[]=$id;
    }
    $unchanged=$service->query($tenant)->whereNotIn('id',$created)->orderBy('id')->get()->toJson();
    abort_unless($before===$unchanged,409);
    foreach($service->query($tenant)->whereIn('id',$created)->get() as $row){
        abort_unless($row->status==='draft' && $row->published_snapshot===null && $row->body_en && json_decode($row->channels,true)===[],409);
    }
    return ['tenant_id'=>$tenant->id,'created_ids'=>$created,'menu_ids'=>$ids,'created_items'=>$items,'existing_unchanged'=>true,'published'=>false];
});
echo json_encode($result,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE)."\n";

