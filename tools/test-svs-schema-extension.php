<?php
declare(strict_types=1);
// Reviewed native-schema integration test. Only isolated databases, all writes rolled back.
$root=dirname(__DIR__);require __DIR__.'/svs-lab-autoload.php';
if(count($argv)!==3||!preg_match('/\Aclubunio_stage_svs_candidate_[a-f0-9]{8}\z/',$argv[1])
    ||!preg_match('/\Aclubunio_svs_rehearsal_[a-f0-9]{8}\z/',$argv[2]))throw new LogicException('Two isolated databases required');
$app=require $root.'/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
config(['logging.default'=>'null']);Illuminate\Support\Facades\Http::preventStrayRequests();
$base=config('database.connections.clubunio');
foreach(['extension_source'=>$argv[1],'extension_target'=>$argv[2]] as $name=>$database){$c=$base;$c['database']=$database;config(['database.connections.'.$name=>$c]);}
$source=Illuminate\Support\Facades\DB::connection('extension_source');$target=Illuminate\Support\Facades\DB::connection('extension_target');
if($source->selectOne('select current_database() n')->n!==$argv[1]||$target->selectOne('select current_database() n')->n!==$argv[2])throw new LogicException('Wrong isolated target');
$mapping=json_decode(file_get_contents($root.'/deploy/svs-import-mapping-v2.json'),true,512,JSON_THROW_ON_ERROR);
$receipt=$source->table('svs_projection.receipt')->sole();$version=hash('sha256',hash_file('sha256',$root.'/deploy/svs-import-mapping-v2.json').$receipt->projection_hash);
$private=Dotenv\Dotenv::parse(file_get_contents($root.'/.env.import-target.local'));
$crypt=new Illuminate\Encryption\Encrypter(base64_decode(substr($private['APP_KEY'],7),true),'AES-256-CBC');
$make=fn()=>new App\ClubUnio\Services\SvsDeltaImporter($source,$target,$mapping,app('encrypter'),$crypt,$version);
$assert=function(bool $ok,string $message){if(!$ok)throw new RuntimeException($message);};
$digest=function(string $table)use($target):string{
    if(!preg_match('/\A[a-z_]+\z/',$table))throw new LogicException('Invalid fixture table');
    return $target->selectOne('SELECT coalesce(md5(string_agg(to_jsonb(t)::text,\'\' ORDER BY to_jsonb(t)::text)),\'empty\') digest FROM clubunio."'.$table.'" t')->digest;
};
$stateDigest=fn()=>$target->selectOne("select md5(coalesce(string_agg(to_jsonb(s)::text,'' order by entity,identity_hash),'')) h from migration_control.svs_state s")->h;
$source->beginTransaction();$target->beginTransaction();
try{
    $tenant=$target->table('clubunio.tenants')->where('slug','sv-sissach')->value('id');
    $actor=$target->table('clubunio.accounts')->orderBy('id')->value('id');
    $link=$target->table('clubunio.account_member_links')->where('tenant_id',$tenant)->first();
    $assert($link!==null,'Parent consent fixture unavailable');
    $consent=['kind'=>'parent','state'=>'approved','adult_consent_at'=>'2026-11-24 00:00:00+00','adult_consent_by'=>$actor,'adult_consent_source'=>'office'];
    $target->table('clubunio.account_member_links')->where('id',$link->id)->update($consent);
    $target->table('clubunio.account_parent_email_proofs')->updateOrInsert(['account_id'=>$actor],['email'=>'schema-review@example.invalid','verified_at'=>'2026-11-24 00:00:00+00','issuer_hash'=>str_repeat('a',64)]);
    $owner=$target->table('clubunio.tenant_accounts')->where('tenant_id',$tenant)->orderBy('account_id')->value('account_id');
    $task=$target->table('clubunio.workspace_tasks')->insertGetId(['tenant_id'=>$tenant,'created_by'=>$owner,'assigned_to'=>$owner,'title_encrypted'=>$crypt->encryptString('Synthetic review task'),'body_encrypted'=>$crypt->encryptString('Synthetic review body')]);
    $target->table('clubunio.workspace_task_events')->insert(['tenant_id'=>$tenant,'task_id'=>$task,'actor_id'=>$owner,'operation'=>'created','revision'=>1]);
    $target->table('clubunio.workspace_capture_commands')->insert(['tenant_id'=>$tenant,'account_id'=>$owner,'command_key'=>'d7bdf453-7284-4dfe-98bf-001da1f29972','input_hash'=>str_repeat('b',64),'result_url'=>'/synthetic-schema-review']);
    $match=$target->table('clubunio.sfv_schedule')->where('tenant_id',$tenant)->orderBy('match_id')->value('match_id');
    $field=$target->table('clubunio.training_options')->where('tenant_id',$tenant)->where('category','field')->orderBy('id')->value('id');
    $target->table('clubunio.veo_recording_adjustments')->updateOrInsert(['tenant_id'=>$tenant,'match_id'=>$match],['field_id'=>$field,'starts_at'=>'2026-11-25 10:00:00+00','ends_at'=>'2026-11-25 12:00:00+00','basis_hash'=>str_repeat('c',64),'revision'=>1,'updated_by'=>$owner,'fixture_starts_at'=>'2026-11-25 10:00:00+00']);
    $target->table('clubunio.clubhouse_settings')->updateOrInsert(['tenant_id'=>$tenant],['public_enabled'=>false,'timezone'=>'Europe/Zurich','revision'=>17]);
    $target->table('clubunio.clubhouse_grants')->updateOrInsert(['tenant_id'=>$tenant,'account_id'=>$owner],['hours_write'=>true,'menus_write'=>true,'menus_publish'=>false,'active'=>true,'revision'=>17]);
    $rule=$target->table('clubunio.clubhouse_opening_rules')->insertGetId(['tenant_id'=>$tenant,'title'=>'Synthetic review hours','starts_on'=>'2026-11-27','weekdays'=>'[1]','intervals'=>'[]']);
    $target->table('clubunio.clubhouse_opening_exceptions')->insert(['tenant_id'=>$tenant,'rule_id'=>$rule,'date'=>'2026-11-28','closed'=>true,'intervals'=>'[]','note'=>'Synthetic review exception']);
    $target->table('clubunio.clubhouse_menu_statuses')->updateOrInsert(['tenant_id'=>$tenant,'code'=>'review'],['label_key'=>'synthetic.review','color'=>'gray','sort_order'=>999]);
    $menu=$target->table('clubunio.clubhouse_menus')->insertGetId(['tenant_id'=>$tenant,'status'=>'review','title_de'=>'Synthetic review menu','title_en'=>'Synthetic review menu','valid_from'=>'2026-11-27','valid_until'=>'2026-11-28','channels'=>'[]']);
    $target->table('clubunio.clubhouse_events')->insert(['tenant_id'=>$tenant,'actor_id'=>$owner,'entity'=>'menus','object_id'=>$menu,'operation'=>'synthetic_review','data'=>'{}']);
    $target->table('clubunio.keycloak_logout_watermarks')->updateOrInsert(['account_id'=>$owner],['issuer'=>'https://schema-review.example.invalid','subject'=>'synthetic-schema-review','cutoff'=>1800000000]);
    $protectedTables=['tenant_ai_connections','tenant_ai_stores','tenant_ai_documents','tenant_ai_usage','tenant_ai_events','mobile_keyboxes','mobile_keybox_commands','chat_preferences','support_triage','workspace_tasks','workspace_task_events','chat_mentions','workspace_capture_commands','veo_recording_adjustments','clubhouse_settings','clubhouse_grants','clubhouse_opening_rules','clubhouse_opening_exceptions','clubhouse_menu_statuses','clubhouse_menus','clubhouse_events','keycloak_logout_watermarks','security_replay_cache','security_replay_locks'];
    $protectedTables=array_merge($protectedTables,['bexio_contact_operations','bexio_invoice_import_cursors','bexio_invoice_import_runs','bexio_invoice_imports','mobile_module_releases','pitch_areas','document_series_templates','training_slots']);
    $target->table('clubunio.bexio_invoice_import_cursors')->insert(['tenant_id'=>$tenant,'connection_hash'=>str_repeat('d',64),'offset'=>31,'version'=>7]);
    $bexioRun=$target->table('clubunio.bexio_invoice_import_runs')->insertGetId(['tenant_id'=>$tenant,'actor_id'=>$owner,'connection_hash'=>str_repeat('d',64),'state'=>'completed']);
    $target->table('clubunio.bexio_invoice_imports')->insert(['tenant_id'=>$tenant,'connection_hash'=>str_repeat('d',64),'remote_id'=>'999999999999999','run_id'=>$bexioRun,'state'=>'review','provider_owned'=>false]);
    $target->table('clubunio.mobile_module_releases')->where('tenant_id',$tenant)->where('module_key','Chat')->update(['mode'=>'pilot','roles'=>'["admin"]','revision'=>91]);
    $boardId=$target->table('clubunio.club_functions')->where('tenant_id',$tenant)->orderBy('id')->value('id');
    $target->table('clubunio.club_functions')->where('id',$boardId)->update(['is_board'=>true]);
    $board=$target->table('clubunio.club_functions')->orderBy('id')->get(['id','is_board'])->toJson();
    $protectedTables=array_values(array_unique(array_merge($protectedTables,['automatic_team_planning_events','automatic_team_planning_settings','automatic_team_planning_sources','canonical_contacts','chat_board_functions','chat_group_commands','chat_groups','clubhouse_menu_imports','clubhouse_notification_intents','clubhouse_notification_recipients','clubhouse_push_capabilities','clubhouse_request_events','clubhouse_request_statuses','clubhouse_requests','clubhouse_reservation_blocks','clubhouse_reservation_resources','clubhouse_reservation_settings','contribution_bexio_adjustment_events','contribution_bexio_adjustments','contribution_policies','contribution_primary_teams','contribution_team_rates','event_eligibility_targets','inventory_articles','inventory_balances','inventory_commands','inventory_cutovers','inventory_dress_sets','inventory_legacy_reviews','inventory_locations','inventory_lookups','inventory_movements','inventory_season_closures','keycloak_migrations','member_representatives','owner_support_sessions','platform_billing_previews','platform_domain_jobs','platform_domain_plans','platform_imports','platform_keycloak_invitations','platform_monitor_alerts','platform_monitor_batches','platform_monitor_notifications','platform_monitor_samples','platform_monitor_states','platform_onboarding','platform_operation_records','platform_provider_checks','platform_subscription_versions','platform_subscriptions','platform_tenant_smtp','representative_billing_migrations','representative_relation_types','team_material_categories','team_material_conditions','team_material_events','team_material_handovers','team_materials','tenant_audit_actors','mobile_push_outbox','notifications','mobile_inbox'])));
    $protected=[];foreach($protectedTables as $table)$protected[$table]=$digest($table);
    $nativeBilling=$target->table('clubunio.members')->orderBy('id')->get(['id','billing_recipient_mode','billing_representative_id','billing_recipient_revision'])->toJson();
    $representativeLinks=$target->table('clubunio.account_member_links')->orderBy('id')->get(['id','representative_id'])->toJson();
    $proof=$target->table('clubunio.account_parent_email_proofs')->get()->toJson();
    $accountFlags=$target->table('clubunio.accounts')->orderBy('id')->get(['id','active','api_only','password'])->toJson();
    $period=$target->table('clubunio.tenant_settings')->where('tenant_id',$tenant)->where('key','SIGNAGE_PERIOD_ID')->value('encrypted_value');
    $r=$make()->run(true,$receipt->source_hash,$argv[2]);
    $assert($r['inserted']===0&&$r['updated']===0,'Accepted copy must be converged');
    $assert($nativeBilling===$target->table('clubunio.members')->orderBy('id')->get(['id','billing_recipient_mode','billing_representative_id','billing_recipient_revision'])->toJson(),'Native billing nominations changed');
    $assert($representativeLinks===$target->table('clubunio.account_member_links')->orderBy('id')->get(['id','representative_id'])->toJson(),'Representative links changed');
    $actual=(array)$target->table('clubunio.account_member_links')->where('id',$link->id)->sole();foreach($consent as $k=>$v)$assert((string)$actual[$k]===(string)$v,'Local consent changed');
    $assert($proof===$target->table('clubunio.account_parent_email_proofs')->get()->toJson(),'Parent proof changed');
    $assert($accountFlags===$target->table('clubunio.accounts')->orderBy('id')->get(['id','active','api_only','password'])->toJson(),'Account security flags changed');
    $assert($period===$target->table('clubunio.tenant_settings')->where('tenant_id',$tenant)->where('key','SIGNAGE_PERIOD_ID')->value('encrypted_value'),'Local Winter setting changed');
    foreach($protectedTables as $table)$assert($protected[$table]===$digest($table),'Native data changed');
    $assert($board===$target->table('clubunio.club_functions')->orderBy('id')->get(['id','is_board'])->toJson(),'Local board classification changed');
    $note=$source->table('clubunio.member_notes')->orderBy('id')->first();
    $native=$target->table('clubunio.member_notes')->where('tenant_id',$tenant)->where('legacy_id',$note->legacy_id)->sole();
    $source->table('clubunio.member_notes')->where('id',$note->id)->update(['body'=>'Synthetic source field update']);
    $target->table('clubunio.member_notes')->where('id',$native->id)->update(['active'=>!$native->active]);
    $r=$make()->run(true,$receipt->source_hash,$argv[2]);$after=$target->table('clubunio.member_notes')->where('id',$native->id)->sole();
    $assert($r['updated']===1&&$after->body==='Synthetic source field update'&&$after->active!==$native->active,'Independent field merge failed');
    // A Bexio-reviewed financial tuple is locally authoritative, including a field that did not change during correction.
    $candidateLine=$source->table('clubunio.invoice_lines')->where('active',true)->whereNotNull('legacy_id')->orderBy('id')->first();
    $financialLine=$target->table('clubunio.invoice_lines')->where('tenant_id',$tenant)->where('legacy_id',$candidateLine->legacy_id)->sole();
    $target->table('clubunio.object_changes')->insert(['tenant_id'=>$tenant,'actor_id'=>$actor,'object_type'=>'invoices','object_id'=>$financialLine->invoice_id,
        'after_value'=>json_encode(['operation'=>'imported_invoice_amount_followup_20261208','financial_line_id'=>$financialLine->id,'financial_values'=>['gross_amount'=>$financialLine->gross_amount,'discount'=>$financialLine->discount,'net_amount'=>$financialLine->net_amount]])]);
    $financialBefore=$digest('invoice_lines');$financialState=$stateDigest();$financialHead=$target->table('migration_control.svs_runs')->max('id');
    $source->table('clubunio.invoice_lines')->where('id',$candidateLine->id)->update(['gross_amount'=>(string)((float)$candidateLine->gross_amount+1)]);
    $denied=false;try{$make()->run(true,$receipt->source_hash,$argv[2]);}catch(LogicException $e){$denied=str_contains($e->getMessage(),'conflicts');}
    $assert($denied&&$financialBefore===$digest('invoice_lines')&&$financialState===$stateDigest()&&$financialHead===$target->table('migration_control.svs_runs')->max('id'),'Canonical financial tuple must stop a divergent legacy source atomically');
    $source->table('clubunio.invoice_lines')->where('id',$candidateLine->id)->update(['gross_amount'=>$candidateLine->gross_amount]);
    // A canonical member must not receive legacy parent mutations even when the
    // old legacy field itself was not edited locally. Keep the evidence/baseline.
    $candidate=$source->table('clubunio.members')->whereNotNull('legacy_id')->orderBy('id')->first();
    $member=$target->table('clubunio.members')->where('tenant_id',$tenant)->where('legacy_id',$candidate->legacy_id)->sole();
    $target->table('clubunio.members')->where('id',$member->id)->update(['billing_recipient_mode'=>'self','billing_representative_id'=>null]);
    $beforeMembers=$digest('members');
    $beforeState=$stateDigest();
    $source->table('clubunio.members')->where('id',$candidate->id)->update(['mother_email'=>'delta-review@example.invalid']);
    $head=$target->table('migration_control.svs_runs')->max('id');$denied=false;
    try{$make()->run(true,$receipt->source_hash,$argv[2]);}catch(LogicException $e){$denied=str_contains($e->getMessage(),'conflicts');}
    $assert($denied&&$head===$target->table('migration_control.svs_runs')->max('id'),'Canonical legacy source change must stop atomically');
    $assert($beforeMembers===$digest('members')&&$beforeState===$stateDigest(),'Canonical conflict changed data or baseline');
    $source->table('clubunio.members')->where('id',$candidate->id)->update(['mother_email'=>$candidate->mother_email]);
    // A real new inactive imported membership creates only its required audit attribution.
    $new=(array)$source->table('clubunio.accounts')->orderBy('id')->first();
    $new['id']=(int)$source->table('clubunio.accounts')->max('id')+1000000;
    $new['username']='synthetic-audit-'.$new['id'].'@example.invalid';$new['active']=false;$new['api_only']=false;$new['password']='';
    $membership=(array)$source->table('clubunio.tenant_accounts')->orderBy('account_id')->first();
    $membership['id']=(int)$source->table('clubunio.tenant_accounts')->max('id')+1000000;
    $membership['account_id']=$new['id'];$membership['portal_enabled']=false;
    $source->table('clubunio.accounts')->insert($new);$source->table('clubunio.tenant_accounts')->insert($membership);
    $auditBefore=$target->table('clubunio.tenant_audit_actors')->count();
    $r=$make()->run(true,$receipt->source_hash,$argv[2]);
    $assert($r['inserted']===2&&$r['audit_actor_insertions']===1,'New inactive membership attribution missing');
    $imported=$target->table('clubunio.accounts')->where('username',$new['username'])->sole();
    $assert(!$imported->active&&!$imported->api_only&&$imported->password==='','Imported account was activated');
    $audit=$target->table('clubunio.tenant_audit_actors')->where('tenant_id',$tenant)->where('account_id',$imported->id)->sole();
    $assert($audit->origin==='membership'&&$audit->first_support_session===null&&$target->table('clubunio.tenant_audit_actors')->count()===$auditBefore+1,'Unexpected audit attribution');
    $repeat=$make()->run(true,$receipt->source_hash,$argv[2]);
    $assert($repeat['inserted']===0&&$repeat['updated']===0&&$repeat['audit_actor_insertions']===0,'New membership repeat must converge');
    $head=$target->table('migration_control.svs_runs')->max('id');
    // A native trigger side effect must fail inside the merge transaction, not
    // after a live commit. This fixture exists only inside this copy transaction.
    $contact=$target->table('clubunio.canonical_contacts')->orderBy('id')->first();
    $assert($contact!==null,'Canonical contact fixture missing');
    $beforeContacts=$digest('canonical_contacts');
    $target->unprepared("CREATE FUNCTION clubunio.delta_preservation_test() RETURNS trigger LANGUAGE plpgsql AS \$\$ BEGIN UPDATE clubunio.canonical_contacts SET name='Synthetic forbidden overwrite' WHERE id=".(int)$contact->id."; RETURN NEW; END \$\$; CREATE TRIGGER delta_preservation_test AFTER UPDATE ON clubunio.member_notes FOR EACH ROW EXECUTE FUNCTION clubunio.delta_preservation_test()");
    $source->table('clubunio.member_notes')->where('id',$note->id)->update(['body'=>'Synthetic native side effect test']);
    $denied=false;
    try{$make()->run(true,$receipt->source_hash,$argv[2]);}catch(LogicException $e){$denied=str_contains($e->getMessage(),'Native data preservation');}
    $assert($denied&&$head===$target->table('migration_control.svs_runs')->max('id')&&$beforeContacts===$digest('canonical_contacts'),'Native side effect must roll back data and ledger');
    $target->unprepared('DROP TRIGGER delta_preservation_test ON clubunio.member_notes; DROP FUNCTION clubunio.delta_preservation_test()');
    $source->table('clubunio.member_notes')->where('id',$note->id)->update(['body'=>'Synthetic conflicting source']);
    $target->table('clubunio.member_notes')->where('id',$native->id)->update(['body'=>'Synthetic conflicting local']);
    $head=$target->table('migration_control.svs_runs')->max('id');$conflicted=false;
    try{$make()->run(true,$receipt->source_hash,$argv[2]);}catch(LogicException $e){$conflicted=str_contains($e->getMessage(),'conflicts');}
    $assert($conflicted&&$head===$target->table('migration_control.svs_runs')->max('id'),'Conflict must roll back ledger');
    $assert($target->table('clubunio.member_notes')->where('id',$native->id)->value('body')==='Synthetic conflicting local','Conflict overwrote local field');
    echo json_encode(['status'=>'passed','local_consent_preserved'=>true,'parent_proof_preserved'=>true,'native_tables_unchanged'=>count($protectedTables),'account_security_preserved'=>true,'winter_period_preserved'=>true,'independent_field_merge'=>true,'conflict_rollback'=>true,'canonical_legacy_change_blocked'=>true,'native_trigger_rollback'=>true,'new_inactive_membership_audit'=>true,'canonical_financial_tuple_protected'=>true,'live_writes'=>false]),PHP_EOL;
}catch(Throwable $e){fwrite(STDERR,'Schema extension test failed ['.get_class($e).']; private values suppressed.'.PHP_EOL);$failed=true;}finally{while($target->transactionLevel()>0)$target->rollBack();while($source->transactionLevel()>0)$source->rollBack();}

if(isset($failed))exit(1);
