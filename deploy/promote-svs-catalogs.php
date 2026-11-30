<?php
declare(strict_types=1);

// Operator-only additive catalog promotion. No application deployment or database refresh.
try {
    if (PHP_SAPI !== 'cli' || count($argv) < 4) throw new LogicException('CLI environment, mode and private source required');
    [$script,$environment,$mode,$sourceFile]=$argv;
    if (!in_array($environment,['stage','prod'],true) || !in_array($mode,['--preview','--lab-test','--apply'],true)) throw new LogicException('Explicit catalog scope required');
    $root=['stage'=>'/home/runcloud/webapps/ClubUnioStage','prod'=>'/home/runcloud/webapps/ClubUnioProd'][$environment];
    $private='/root/clubunio-catalog-promotion-20261130';
    if (function_exists('posix_geteuid') && posix_geteuid()!==0) throw new LogicException('Private root operator required');
    if (realpath($sourceFile)!==$private.'/source.json') throw new LogicException('Reviewed private source required');
    $source=json_decode(file_get_contents($sourceFile),true,512,JSON_THROW_ON_ERROR);
    if ($source['source']!=='clubunio_dev' || $source['tenant']!=='sv-sissach' || count($source['areas'])!==27 || count($source['default_matches'])!==4 || in_array(false,$source['default_matches'],true)) throw new LogicException('Unreviewed source configuration');
    chdir($root);require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
    Illuminate\Support\Facades\Http::preventStrayRequests();Illuminate\Support\Facades\Mail::fake();Illuminate\Support\Facades\Queue::fake();
    $logicalDatabase='clubunio_'.$environment;
    if ($mode==='--lab-test') {
        $connection=json_decode(file_get_contents($private.'/lab-connection.json'),true,512,JSON_THROW_ON_ERROR);
        $connection['database']='clubunio_catalog_review_'.$environment.'_20261130';
        config(['database.connections.clubunio'=>$connection]);Illuminate\Support\Facades\DB::purge('clubunio');
    }
    $db=Illuminate\Support\Facades\DB::connection('clubunio');
    $expected=$mode==='--lab-test'?'clubunio_catalog_review_'.$environment.'_20261130':$logicalDatabase;
    if ($db->getDatabaseName()!==$expected || $db->selectOne('select current_database() n')->n!==$expected) throw new LogicException('Wrong catalog database');
    if (hash('sha256',json_encode(App\ClubUnio\Services\DocumentSeriesDefaults::all(),JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES))!==$source['defaults_sha256']) throw new LogicException('Standard definitions differ from DEV');
    $request=Illuminate\Http\Request::create(config('app.url'));$app->instance('request',$request);
    $username=getenv('CLUBUNIO_CATALOG_ACTOR')?:throw new LogicException('Explicit existing catalog actor required');
    $actor=App\ClubUnio\Models\Account::where('username',$username)->where('active',true)->sole();
    $slugs=$environment==='stage'?['sv-sissach','sv-sissach-refresh']:['sv-sissach'];
    $tenants=App\ClubUnio\Models\Tenant::whereIn('slug',$slugs)->orderBy('id')->get();
    if ($tenants->count()!==count($slugs)) throw new LogicException('Expected SV Sissach tenants missing');
    $hash=fn($value)=>hash('sha256',json_encode($value,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));
    $rows=function(string $table,?int $tenant=null)use($db){$q=$db->table('clubunio.'.$table);if($tenant!==null)$q->where('tenant_id',$tenant);return $q->orderBy('id')->get()->toArray();};
    $digest=function(string $table)use($db):string{
        if(!preg_match('/\A[a-z_.]+\z/',$table))throw new LogicException('Invalid catalog assertion');
        return $db->selectOne('select coalesce(md5(string_agg(to_jsonb(r)::text,\'\' order by to_jsonb(r)::text)),\'empty\') digest from '.$table.' r')->digest;
    };
    $db->beginTransaction();$db->statement('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
    $plan=[];$existing=[];$areasToAdd=[];
    foreach($tenants as $tenant){
        App\ClubUnio\Models\Tenant::whereKey($tenant->id)->lockForUpdate()->sole();
        app(App\ClubUnio\Services\DocumentSeriesService::class)->authorize($actor,$tenant,'create');
        $permissions=app(App\ClubUnio\Services\ModulePermissionService::class);
        foreach(['competitions'=>'view','facilities'=>'create'] as $module=>$operation)$permissions->authorize($actor,$tenant,$module,$operation);
        foreach(['MATERIALQUITTUNG','SCHLUESSELQUITTUNG'] as $type)if($db->table('clubunio.document_types')->where('tenant_id',$tenant->id)->where('code',$type)->where('active',true)->count()!==1)throw new LogicException('Required active document type missing');
        $templates=$rows('document_series_templates',$tenant->id);$areas=$rows('pitch_areas',$tenant->id);
        $fields=[];foreach(['H','K','T'] as $code)$fields[$code]=$db->table('clubunio.training_options')->where('tenant_id',$tenant->id)->where('category','field')->where('code',$code)->where('active',true)->sole()->id;
        $missing=[];
        foreach($source['areas'] as $area){
            if(!isset($fields[$area['field_code']]))throw new LogicException('Unexpected DEV field code');
            $input=$area;unset($input['field_code']);$input['field_id']=$fields[$area['field_code']];
            $matches=array_values(array_filter($areas,fn($a)=>(int)$a->field_id===(int)$input['field_id']&&$a->name_de===$input['name_de']));
            if(count($matches)>1)throw new LogicException('Ambiguous target area');
            if($matches){foreach(['name_en','x','y','width','height'] as $key){$same=$key==='name_en'?$matches[0]->$key===$input[$key]:abs((float)$matches[0]->$key-(float)$input[$key])<0.0000001;if(!$same)throw new LogicException('Local geometry differs; explicit review required');}}
            else $missing[]=$input;
        }
        $families=array_column($templates,'family_key');$defaults=array_keys(App\ClubUnio\Services\DocumentSeriesDefaults::all());
        $plan[$tenant->slug]=['templates_before'=>count($templates),'templates_to_add'=>count(array_diff($defaults,$families)),'areas_before'=>count($areas),'areas_to_add'=>count($missing),'fields'=>$fields,'existing_templates_hash'=>$hash($templates),'existing_areas_hash'=>$hash($areas)];
        $existing[$tenant->id]=['templates'=>$templates,'areas'=>$areas];$areasToAdd[$tenant->id]=$missing;
    }
    $preview=['database'=>$logicalDatabase,'source_sha256'=>hash_file('sha256',$sourceFile),'tenants'=>$plan];$previewHash=$hash($preview);
    if($mode==='--preview'){$db->rollBack();echo json_encode(['status'=>'preview','expected'=>$previewHash]+$preview,JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT),PHP_EOL;exit;}
    if($mode==='--apply'&&($argv[4]??'')!==$previewHash)throw new LogicException('Catalog changed since reviewed preview');
    $protected=['training_slots','team_events','competitions','pitch_requests','pitch_blocks','pitch_training_exceptions','pitch_competition_settings','document_series','document_series_recipients','accounts','tenant_accounts'];$before=[];
    foreach($protected as $table)$before['clubunio.'.$table]=$digest('clubunio.'.$table);
    $canReadLedger=(bool)$db->selectOne("select case when to_regnamespace('migration_control') is null then false else has_schema_privilege(current_user,'migration_control','USAGE') end allowed")->allowed;
    if($canReadLedger)foreach(['svs_state','svs_runs'] as $table)if($db->selectOne("select to_regclass(?) n",['migration_control.'.$table])->n!==null)$before['migration_control.'.$table]=$digest('migration_control.'.$table);
    if($mode==='--apply'){
        $backup=['database'=>$logicalDatabase,'source_sha256'=>hash_file('sha256',$sourceFile),'expected'=>$previewHash,'existing'=>$existing,'protected'=>$before];
        $path=$private.'/'.$environment.'-catalogs-before.enc';$file=fopen($path,'x');if(!$file)throw new LogicException('Private backup already exists');chmod($path,0600);$encrypted=Illuminate\Support\Facades\Crypt::encryptString(json_encode($backup,JSON_THROW_ON_ERROR));fwrite($file,$encrypted);fflush($file);if(function_exists('fsync'))fsync($file);fclose($file);
        if(Illuminate\Support\Facades\Crypt::decryptString(file_get_contents($path))!==json_encode($backup,JSON_THROW_ON_ERROR))throw new LogicException('Backup readback failed');
    }
    $promote=function()use($tenants,$actor,$source,$db){
        foreach($tenants as $tenant){
            app(App\ClubUnio\Services\DocumentSeriesService::class)->installDefaults($actor,$tenant);
            foreach($source['areas'] as $area){$field=$db->table('clubunio.training_options')->where('tenant_id',$tenant->id)->where('category','field')->where('code',$area['field_code'])->where('active',true)->sole();
                if($db->table('clubunio.pitch_areas')->where('tenant_id',$tenant->id)->where('field_id',$field->id)->where('name_de',$area['name_de'])->exists())continue;
                $input=$area;unset($input['field_code']);$input['field_id']=(int)$field->id;app(App\ClubUnio\Services\PitchPlanningService::class)->saveArea($actor,$tenant,$input);
            }
        }
    };
    $promote();$first=[];foreach($tenants as $tenant)$first[$tenant->slug]=['templates'=>count($rows('document_series_templates',$tenant->id)),'areas'=>count($rows('pitch_areas',$tenant->id))];
    $audit=$db->table('clubunio.object_changes')->count();$promote();$second=[];foreach($tenants as $tenant)$second[$tenant->slug]=['templates'=>count($rows('document_series_templates',$tenant->id)),'areas'=>count($rows('pitch_areas',$tenant->id))];
    if($first!==$second||$audit!==$db->table('clubunio.object_changes')->count())throw new LogicException('Repeat created catalog or audit changes');
    foreach($before as $table=>$value)if($digest($table)!==$value)throw new LogicException('Protected business data or delta baseline changed');
    foreach($tenants as $tenant){
        foreach(['templates'=>'document_series_templates','areas'=>'pitch_areas'] as $key=>$table){$ids=array_column($existing[$tenant->id][$key],'id');$actual=$db->table('clubunio.'.$table)->whereIn('id',$ids)->orderBy('id')->get()->toArray();if($hash($actual)!==$hash($existing[$tenant->id][$key]))throw new LogicException('Existing catalog rows changed');}
        if($first[$tenant->slug]['templates']!==$plan[$tenant->slug]['templates_before']+$plan[$tenant->slug]['templates_to_add']||$first[$tenant->slug]['areas']!==$plan[$tenant->slug]['areas_before']+$plan[$tenant->slug]['areas_to_add'])throw new LogicException('Unexpected catalog counts');
        $options=app(App\ClubUnio\Services\PitchPlanningService::class)->options($actor,$tenant);if(count(array_merge(...array_column($options['fields'],'areas')))!==$first[$tenant->slug]['areas'])throw new LogicException('Application area projection differs');
        foreach(['de','en'] as $language){app()->setLocale($language);foreach($rows('pitch_areas',$tenant->id) as $area)if(app(App\ClubUnio\Services\PitchWeeklyAreas::class)->label($area)!==$area->{'name_'.$language})throw new LogicException('Area language mismatch');}
    }
    $db->commit();echo json_encode(['status'=>$mode==='--apply'?'applied':'lab_passed','database'=>$expected,'tenants'=>$first,'repeat_writes'=>0,'existing_catalogs_preserved'=>true,'business_data_and_delta_preserved'=>true,'languages'=>['de','en']],JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT),PHP_EOL;
}catch(Throwable $e){if(isset($db))while($db->transactionLevel()>0)$db->rollBack();fwrite(STDERR,'Catalog promotion stopped ['.get_class($e).']; private details suppressed'.PHP_EOL);if($e instanceof LogicException)fwrite(STDERR,$e->getMessage().PHP_EOL);exit(1);}
