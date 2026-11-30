<?php
declare(strict_types=1);
// Reviewed weekly allocation only. Hall, times, teams, variants and dated bookings are immutable.
try{
 if(PHP_SAPI!=='cli'||count($argv)<3)throw new LogicException('CLI environment and explicit mode required');
 [$script,$env,$mode]=$argv;if(!in_array($env,['stage','prod'],true)||!in_array($mode,['--preview','--lab-test','--apply'],true))throw new LogicException('Explicit scope required');
 if(posix_geteuid()!==0)throw new LogicException('Private operator required');
 $private='/root/clubunio-training-conflicts-20261130';$root=$env==='prod'?'/home/runcloud/webapps/ClubUnioProd':'/home/runcloud/webapps/ClubUnioStage';
 chdir($root);require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
 Illuminate\Support\Facades\Http::preventStrayRequests();Illuminate\Support\Facades\Mail::fake();Illuminate\Support\Facades\Queue::fake();
 if($mode==='--lab-test'){$c=json_decode(file_get_contents($private.'/lab-connection.json'),true,512,JSON_THROW_ON_ERROR);$c['database']='clubunio_training_review_'.$env.'_20261130';config(['database.connections.clubunio'=>$c]);Illuminate\Support\Facades\DB::purge('clubunio');}
 $db=Illuminate\Support\Facades\DB::connection('clubunio');$expected=$mode==='--lab-test'?'clubunio_training_review_'.$env.'_20261130':'clubunio_'.$env;
 if($db->getDatabaseName()!==$expected||$db->selectOne('select current_database() n')->n!==$expected)throw new LogicException('Wrong training database');
 $app->instance('request',Illuminate\Http\Request::create(config('app.url')));
 $actor=App\ClubUnio\Models\Account::where('username',getenv('CLUBUNIO_TRAINING_ACTOR')?:throw new LogicException('Explicit existing actor required'))->where('active',true)->sole();
 $tenants=App\ClubUnio\Models\Tenant::whereIn('slug',$env==='prod'?['sv-sissach']:['sv-sissach','sv-sissach-refresh'])->orderBy('id')->get();
 $hash=fn($v)=>hash('sha256',json_encode($v,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));
 $digest=fn($table)=>$db->selectOne('select coalesce(md5(string_agg(md5(to_jsonb(r)::text),\'\' order by to_jsonb(r)::text)),\'empty\') n from clubunio.'.$table.' r')->n;
 $db->beginTransaction();$db->statement('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');$db->statement("SET LOCAL lock_timeout='10s'");
 $plan=[];$scope=[];$snapshots=[];$from='2026-11-30';
 foreach($tenants as $t){
  App\ClubUnio\Models\Tenant::whereKey($t->id)->lockForUpdate()->sole();app(App\ClubUnio\Services\ModulePermissionService::class)->authorize($actor,$t,'training_slots','update');
  $period=app(App\ClubUnio\Services\ActiveTrainingPlan::class)->period($t);if(!$period||$period->code!=='W')throw new LogicException('Expected active Winter plan');
  $season=$db->table('clubunio.seasons')->where('tenant_id',$t->id)->where('active',true)->where('starts_on','<=',$from)->where('ends_on','>=',$from)->sole();
  $variant=app(App\ClubUnio\Services\SignageService::class)->trainingVariant($t);
  $slots=$db->table('clubunio.training_slots as s')->join('clubunio.team_seasons as ts',fn($j)=>$j->on('ts.id','s.team_season_id')->on('ts.tenant_id','s.tenant_id'))->join('clubunio.teams as te',fn($j)=>$j->on('te.id','ts.team_id')->on('te.tenant_id','ts.tenant_id'))->join('clubunio.training_options as f',fn($j)=>$j->on('f.id','s.field_id')->on('f.tenant_id','s.tenant_id'))
   ->where('s.tenant_id',$t->id)->where('s.period_id',$period->id)->where('ts.season_id',$season->id)->where('s.active',true)->where('ts.active',true)->where('te.active',true)->where('s.'.$variant,true)->whereIn('f.code',['H','K','T'])->orderBy('s.weekday_id')->orderBy('s.starts_at')->orderBy('s.ends_at')->orderBy('te.name')->orderBy('s.id')->get(['s.*','te.name as team_name','f.code as field_code']);
  $fields=app(App\ClubUnio\Services\PitchPlanningProjection::class)->fields($t);$available=array_column($fields,'available','id');
  $allAreas=$db->table('clubunio.pitch_areas')->where('tenant_id',$t->id)->orderBy('x')->orderBy('y')->orderBy('id')->get();
  $allocation=[];$maxConcurrent=0;$groups=[];foreach($slots as $s){if($s->ends_at<=$s->starts_at)throw new LogicException('Overnight slot requires explicit review');if(!($available[$s->field_id]??false))throw new LogicException('Outdoor field is not available');$groups[$s->field_id.':'.$s->weekday_id][]=$s;}
  foreach($groups as $group){
   $components=[];$component=[];$end='';foreach($group as $s){if($component&&$s->starts_at>=$end){$components[]=$component;$component=[];$end='';}$component[]=$s;$end=max($end,$s->ends_at);}if($component)$components[]=$component;
   foreach($components as $component){
    $clique=1;foreach($component as $s){$n=0;foreach($component as $o)if($o->starts_at<=$s->starts_at&&$o->ends_at>$s->starts_at)$n++;$clique=max($clique,$n);}$maxConcurrent=max($maxConcurrent,$clique);
    if($clique>4)throw new LogicException('More than four simultaneous units; review times explicitly');
    if($clique===1)continue;
    $candidates=$allAreas->filter(fn($a)=>(int)$a->field_id===(int)$component[0]->field_id&&abs((float)$a->width*(float)$a->height-1/$clique)<0.000002)->values();
    if($candidates->count()!==$clique)throw new LogicException('Exact disjoint partition unavailable');
    $ends=array_fill(0,$clique,'');foreach($component as $s){$color=null;foreach($ends as $i=>$time)if($time<=$s->starts_at){$color=$i;break;}if($color===null)throw new LogicException('Interval coloring failed');$ends[$color]=$s->ends_at;$desired=(int)$candidates[$color]->id;
     if($s->area_id!==null&&(int)$s->area_id!==$desired)throw new LogicException('Existing allocation differs; retain and review explicitly');
     $allocation[$s->id]=['area_id'=>$desired,'partition'=>$clique,'before_area_id'=>$s->area_id,'revision'=>$s->revision];
    }
   }
  }
  $scope[$t->id]=['slots'=>$slots->pluck('id')->all(),'through'=>substr($season->ends_on,0,10),'period_id'=>(int)$period->id];
  $snapshots[$t->id]=$slots->all();$changes=array_filter($allocation,fn($a)=>$a['before_area_id']===null);
  $plan[$t->slug]=['tenant_id'=>(int)$t->id,'period_id'=>(int)$period->id,'through'=>substr($season->ends_on,0,10),'outdoor_slots'=>$slots->count(),'maximum_parallel'=>$maxConcurrent,'changes'=>$changes,'partition_counts'=>array_count_values(array_column($changes,'partition'))];
 }
 $stamp=$hash(['database'=>'clubunio_'.$env,'from'=>$from,'actor_id'=>$actor->id,'snapshots'=>$snapshots,'plan'=>$plan]);
 if($mode==='--preview'){$db->rollBack();echo json_encode(['status'=>'preview','expected'=>$stamp,'plan'=>$plan],JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR),PHP_EOL;exit;}
 if($mode==='--apply'&&($argv[3]??'')!==$stamp)throw new LogicException('Training state changed since preview');
 $protected=[];foreach(['pitch_areas','training_options','field_availabilities','pitch_training_exceptions','pitch_requests','pitch_blocks','pitch_competition_settings','competitions','team_events','accounts','tenant_accounts','document_series_templates'] as $table)$protected[$table]=$digest($table);
 $original=$db->table('clubunio.training_slots')->orderBy('id')->get()->keyBy('id');
 if($mode==='--apply'){$plain=json_encode(['expected'=>$stamp,'database'=>'clubunio_'.$env,'slots'=>$original,'plan'=>$plan],JSON_THROW_ON_ERROR);$path=$private.'/'.$env.'-before.enc';$f=fopen($path,'x');if(!$f)throw new LogicException('Private before-image already exists');chmod($path,0600);fwrite($f,Illuminate\Support\Facades\Crypt::encryptString($plain));fflush($f);fsync($f);fclose($f);if(Illuminate\Support\Facades\Crypt::decryptString(file_get_contents($path))!==$plain)throw new LogicException('Backup readback failed');}
 $changed=[];foreach($tenants as $t)foreach($plan[$t->slug]['changes'] as $id=>$change){
  $r=$db->table('clubunio.training_slots')->where('tenant_id',$t->id)->where('id',$id)->lockForUpdate()->sole();if($r->area_id!==null||(int)$r->revision!==(int)$change['revision'])throw new LogicException('Concurrent allocation edit');
  $input=[];foreach(['active','revision','team_season_id','period_id','weekday_id','field_id','room_id','side_id','starts_at','ends_at','hall','all_fields','without_main','synthetic_only','website_visible'] as $key)$input[$key]=$r->$key;$input['area_id']=$change['area_id'];
  app(App\ClubUnio\Services\ContributionTrainingService::class)->save($actor,$t,App\ClubUnio\Models\TrainingSlot::class,(int)$id,$input);$changed[$id]=$change['area_id'];
 }
 $after=$db->table('clubunio.training_slots')->orderBy('id')->get()->keyBy('id');foreach($original as $id=>$row){$new=(array)$after[$id];foreach((array)$row as $key=>$value)if(!isset($changed[$id])||!in_array($key,['area_id','revision','updated_at'],true))if($new[$key]!==$value)throw new LogicException('Protected training detail changed');}
 foreach($protected as $table=>$value)if($digest($table)!==$value)throw new LogicException('Other business data changed');
 $report=[];$tz=new DateTimeZone('Europe/Zurich');
 foreach($tenants as $t){$s=$scope[$t->id];$conflicts=0;$occurrences=0;$hallEntries=0;$hallConflicts=0;
  for($start=new DateTimeImmutable($from,$tz);$start->format('Y-m-d')<=$s['through'];$start=$finish->modify('+1 day')){
   $finish=min($start->modify('+41 days'),new DateTimeImmutable($s['through'],$tz));$calendar=app(App\ClubUnio\Services\PitchPlanningService::class)->calendar($actor,$t,['from'=>$start->format('Y-m-d'),'to'=>$finish->format('Y-m-d'),'period_id'=>$s['period_id']]);
   foreach($calendar['entries'] as $entry)if($entry['source']==='training'){if(in_array((int)$entry['source_id'],$s['slots'],true)){$occurrences++;$conflicts+=count($entry['conflicts']);}else{$hallEntries++;$hallConflicts+=count($entry['conflicts']);}}
  }
  if($conflicts!==0)throw new LogicException('Outdoor training conflicts remain against current games/blocks');
  $report[$t->slug]=['changed'=>count($plan[$t->slug]['changes']),'partition_counts'=>$plan[$t->slug]['partition_counts'],'outdoor_occurrences_checked'=>$occurrences,'outdoor_conflicts'=>0,'hall_occurrences_unchanged'=>$hallEntries,'hall_conflict_references_unchanged'=>$hallConflicts,'from'=>$from,'through'=>$s['through']];
 }
 $db->commit();echo json_encode(['status'=>$mode==='--apply'?'applied':'lab_passed','database'=>$expected,'tenants'=>$report,'times_teams_fields_hall_preserved'=>true,'protected_business_data_preserved'=>true],JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR),PHP_EOL;
}catch(Throwable $e){if(isset($db))while($db->transactionLevel()>0)$db->rollBack();fwrite(STDERR,'Training allocation stopped ['.get_class($e).']; private details suppressed'.PHP_EOL);if($e instanceof LogicException)fwrite(STDERR,$e->getMessage().PHP_EOL);exit(1);}
