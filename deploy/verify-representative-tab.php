<?php
use App\ClubUnio\Models\{Account,Member,Tenant};
use App\ClubUnio\Resources\Relations\RepresentativesRelationManager;
use App\ClubUnio\Resources\MemberResource\Pages\ViewMember;
use Filament\Facades\Filament;
use Filament\Tables\Table;
use Illuminate\Support\Facades\{DB,Http,Mail,Queue};

try {
    umask(0077);$home='/root/clubunio-releases/representative-tab-20261204';$root='/home/runcloud/webapps/ClubUnioProd';
    $database=$argv[1]??'';$live=$database==='clubunio_prod'&&($argv[2]??'')==='read-only-live';
    if(!$live&&!preg_match('/^clubunio_representative_tab_qa_[a-f0-9]{8}$/D',$database))throw new LogicException('Explicit read-only copy/live verification required');
    require$root.'/vendor/autoload.php';if(!$live)require$home.'/after.php';
    $app=require$root.'/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
    if(!$live){$c=json_decode(file_get_contents('/root/clubunio-releases/svs-startup-20261202/connection.json'),true,512,JSON_THROW_ON_ERROR);$c['database']=$database;config(['database.connections.clubunio'=>$c]);DB::purge('clubunio');}
    if(!is_dir($home.'/views'))mkdir($home.'/views',0700);
    config(['logging.default'=>'null','cache.default'=>'array','session.driver'=>'array','view.compiled'=>$home.'/views']);
    // Keep already registered Blade directives; isolate only this process's compiled views.
    (new ReflectionProperty(Illuminate\View\Compilers\Compiler::class,'cachePath'))->setValue(app('blade.compiler'),$home.'/views');
    Http::preventStrayRequests();Mail::fake();Queue::fake();$db=DB::connection('clubunio');
    if($db->selectOne('SELECT current_database() d')->d!==$database)throw new LogicException('Database mismatch');
    $db->beginTransaction();$db->statement('SET TRANSACTION READ ONLY');
    $digest=fn($table)=>$db->selectOne("SELECT md5(coalesce(string_agg(to_jsonb(t)::text,'' ORDER BY to_jsonb(t)::text),'')) h FROM clubunio.\"$table\" t")->h;
    $before=[];foreach(['members','member_representatives','canonical_contacts','representative_relation_types','account_member_links','object_changes']as$table)$before[$table]=$digest($table);
    $tenant=Tenant::findOrFail(12);$actor=Account::findOrFail(106);
    Filament::setCurrentPanel(Filament::getPanel('clubunio'));Filament::auth()->setUser($actor);Filament::setTenant($tenant,isQuiet:true);
    $request=Illuminate\Http\Request::create('https://app.clubunio.com/members');$request->setLaravelSession(app('session')->driver());$app->instance('request',$request);
    $with=$db->table('clubunio.member_representatives')->where('tenant_id',12)->value('member_id');
    $empty=Member::where('tenant_id',12)->whereDoesntHave('representatives')->firstOrFail()->id;
    if(!$with)throw new LogicException('Populated representative dossier required');
    $checks=0;
    foreach(['de','en']as$locale){
        app()->setLocale($locale);
        foreach([$with,$empty]as$id){
            $member=Member::where('tenant_id',12)->findOrFail($id);
            $manager=new RepresentativesRelationManager;$manager->ownerRecord=$member;$manager->pageClass=ViewMember::class;
            $table=$manager->table(Table::make($manager)->relationship(fn()=>$member->representatives()));
            $rows=$table->getQuery()->orderBy('id')->get();
            $expected=$member->representatives()->where('tenant_id',12)->orderBy('id')->pluck('id')->all();
            if($rows->pluck('id')->all()!==$expected||($id===$with&&$rows->isEmpty()))throw new LogicException('Dossier query mismatch');
            foreach($rows as$row)if((int)$row->tenant_id!==12||(int)$row->member_id!==(int)$id||!$row->relationLoaded('contact')||!$row->relationLoaded('relationType'))throw new LogicException('Relationship scoping/eager load mismatch');
            $html=Livewire\Livewire::withoutLazyLoading()->mount(RepresentativesRelationManager::class,['ownerRecord'=>$member,'pageClass'=>ViewMember::class]);
            if(!str_contains($html,trans('representatives.add')))throw new LogicException('Full representative tab failed to render');
            $checks+=3;
        }
    }
    $foreign=clone$member;$foreign->tenant_id=999999;
    if(RepresentativesRelationManager::canViewForRecord($foreign,ViewMember::class))throw new LogicException('Cross-tenant dossier visible');$checks++;
    foreach($before as$table=>$hash)if($digest($table)!==$hash)throw new LogicException('Read-only check changed dossier data');
    $db->rollBack();$result=['passed'=>true,'checks'=>$checks,'read_only'=>true,'populated_and_empty_dossiers'=>true,'full_livewire_render_de_en'=>true,'cross_tenant_denied'=>true,'data_unchanged'=>true,'provider_requests'=>0];
    file_put_contents($home.'/'.($live?'live-qa.json':'copy-qa.json'),json_encode($result,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));echo json_encode($result),PHP_EOL;
}catch(Throwable$e){file_put_contents('/root/clubunio-releases/representative-tab-20261204/qa-error-private.txt',(string)$e);fwrite(STDERR,'Representative tab check stopped; private diagnostic retained'.PHP_EOL);exit(1);}
