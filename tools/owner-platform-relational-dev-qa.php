<?php

/** Standalone native DEV acceptance; synthetic fixtures and every write are rolled back. */
declare(strict_types=1);

use App\ClubUnio\Models\{Account,Tenant};
use App\ClubUnio\Services\{OwnerSupport,PlatformOnboarding};
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\{DB,Hash,Http,Mail,Queue};
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

if (PHP_SAPI!=='cli' || ($argv[2] ?? '')!=='clubunio_dev') {
    fwrite(STDERR,"Explicit application path and clubunio_dev argument required.\n"); exit(2);
}
$appPath = realpath($argv[1] ?? ''); $schema = $argv[3] ?? 'clubunio';
if (!$appPath || !is_file($appPath.'/bootstrap/app.php') || !in_array($schema,['clubunio','clubora'],true)) {
    fwrite(STDERR,"Invalid application path or schema.\n"); exit(2);
}
require $appPath.'/vendor/autoload.php';
$app = require $appPath.'/bootstrap/app.php'; $app->make(Kernel::class)->bootstrap();
$checks = []; $db = null; $tenantIds = []; $accountId = null; $failure = null;
$assert = static function(bool $condition,string $label) use (&$checks): void {
    if (!$condition) throw new RuntimeException('QA_ASSERT:'.$label);
    $checks[] = $label;
};
$table = static fn(string $name): string=>$schema.'.'.$name;
try {
    $db = DB::connection('clubunio');
    if ($db->getDriverName()!=='pgsql' || $db->getDatabaseName()!=='clubunio_dev'
        || $db->selectOne('SELECT current_database() AS name')->name!=='clubunio_dev' || $db->transactionLevel()!==0) throw new RuntimeException('QA_ASSERT:Exact idle DEV database required');
    $assert((new Tenant)->getTable()===$table('tenants'),'runtime_schema');
    Http::preventStrayRequests(); Mail::fake(); Queue::fake();
    config(['clubunio-parent-access.enabled'=>false,'clubunio-bexio-contacts.enabled'=>false]);
    $db->beginTransaction();
    $tag = 'relational-qa-'.Str::lower(Str::random(12));
    $actor = new Account;
    $actor->forceFill(['username'=>$tag.'@example.test','display_name'=>'Synthetic relational QA','password'=>Hash::make(Str::random(48)),'active'=>true,'api_only'=>false])->save();
    $accountId = (int)$actor->id;
    $db->table($table('platform_admins'))->insert(['account_id'=>$actor->id,'active'=>true]);
    $tenant = Tenant::create(['slug'=>$tag.'-one','name'=>'Synthetic relational one']);
    $other = Tenant::create(['slug'=>$tag.'-two','name'=>'Synthetic relational two']);
    $tenantIds = [(int)$tenant->id,(int)$other->id];
    $session = (string)Str::uuid();
    $db->table($table('owner_support_sessions'))->insert(['id'=>$session,'actor_id'=>$actor->id,'tenant_id'=>$tenant->id,'reason'=>'Synthetic relational import acceptance','auth_guard'=>'platform']);
    request()->attributes->set(OwnerSupport::CONTEXT,$db->table($table('owner_support_sessions'))->where('id',$session)->first());
    config(['clubunio-representatives.enabled'=>true,'clubunio-representatives.tenant_ids'=>[(int)$tenant->id]]);
    $imports = app(PlatformOnboarding::class);
    $apply = static function(string $kind,array $records) use($imports,$actor,$tenant,$db,$table,$assert): array {
        $id = $imports->stage($actor,$tenant,$kind,[array_keys($records[0]),...array_map('array_values',$records)],[]);
        $rows = $imports->preview($tenant,$id)['rows'];
        $assert(collect($rows)->every(fn($row)=>$row['errors']===[]),'preview_'.$kind);
        $imports->apply($actor,$tenant,$id); $imports->apply($actor,$tenant,$id);
        $assert($db->table($table('platform_imports'))->where('id',$id)->value('status')==='applied','apply_'.$kind);
        return ['id'=>$id,'rows'=>$rows,'result'=>json_decode($db->table($table('platform_imports'))->where('id',$id)->value('result'),true,512,JSON_THROW_ON_ERROR)];
    };
    $apply('member_statuses',[['external_id'=>'status-001','code'=>'synthetic_active','name'=>'Synthetic Active']]);
    $apply('member_types',[['external_id'=>'type-001','code'=>'synthetic_junior','name'=>'Synthetic Junior']]);
    $apply('representative_relation_types',[['external_id'=>'parent-type-001','code'=>'synthetic_legal_parent','name_de'=>'Testvertretung','name_en'=>'Synthetic representative']]);
    $representatives = json_encode([['external_id'=>'parent-001','relation_type_external_id'=>'parent-type-001','kind'=>'person','name'=>'Synthetic Parent','email'=>'synthetic-parent@example.test','is_legal'=>true]],JSON_THROW_ON_ERROR);
    $member = $apply('members',[['external_id'=>'minor-001','first_name'=>'Synthetic','last_name'=>'Minor','company'=>'','email'=>'','birth_date'=>today()->subYears(10)->toDateString(),
        'status_external_id'=>'status-001','type_external_id'=>'type-001','billing_recipient_key'=>'representative:parent-001','representatives_json'=>$representatives]]);
    $memberId = (int)$member['result'][0]['id'];
    $storedMember = $db->table($table('members'))->where('tenant_id',$tenant->id)->where('id',$memberId)->first();
    $representative = $db->table($table('member_representatives'))->where('tenant_id',$tenant->id)->where('member_id',$memberId)->first();
    $assert($storedMember->billing_recipient_mode==='representative' && (int)$storedMember->billing_representative_id===(int)$representative->id,'minor_billing_nomination');
    $assert(!$representative->login_enabled && !$representative->right_billing && !$representative->right_documents && !$representative->right_update,'representative_minimal_rights');
    $assert($db->table($table('account_member_links'))->where('tenant_id',$tenant->id)->count()===0,'no_personal_login_grants');
    $apply('teams',[['external_id'=>'team-001','name'=>'Synthetic Team','description'=>'Synthetic only']]);
    $apply('seasons',[['external_id'=>'season-001','name'=>'Synthetic Season','starts_on'=>'2026-07-01','ends_on'=>'2027-06-30']]);
    $apply('team_seasons',[['external_id'=>'teamseason-001','team_external_id'=>'team-001','season_external_id'=>'season-001']]);
    $player = $apply('team_players',[['external_id'=>'player-001','member_external_id'=>'minor-001','team_season_external_id'=>'teamseason-001']]);
    $assert(count($player['rows'][0]['resolved'])===2,'assignment_references_displayed');
    $assert($db->table($table('team_players'))->where('tenant_id',$tenant->id)->count()===1,'player_idempotent');
    $apply('staff_functions',[['external_id'=>'coach-001','code'=>'synthetic_coach','name'=>'Synthetic Coach','name_de'=>'Testtrainer','name_en'=>'Synthetic Coach']]);
    $apply('team_staff',[['external_id'=>'staff-001','member_external_id'=>'minor-001','team_season_external_id'=>'teamseason-001','staff_function_external_id'=>'coach-001']]);
    $apply('technical_leads',[['external_id'=>'lead-001','member_external_id'=>'minor-001','team_season_external_id'=>'teamseason-001']]);
    $assert($db->table($table('lookup_translations'))->where('tenant_id',$tenant->id)->where('source_table','staff_functions')->count()===2,'lookup_bilingual_variants');
    $standalone = $apply('representatives',[['external_id'=>'contact-002','member_external_id'=>'minor-001','relation_type_external_id'=>'parent-type-001','kind'=>'person','name'=>'Synthetic Second Parent','email'=>'second-parent@example.test','is_legal'=>'1']]);
    $assert($db->table($table('member_representatives'))->where('tenant_id',$tenant->id)->count()===2,'representative_append_only');
    $assert((int)$db->table($table('members'))->where('id',$memberId)->value('billing_representative_id')===(int)$representative->id,'existing_billing_nomination_unchanged');
    $foreign = $imports->stage($actor,$other,'team_players',[['external_id','member_external_id','team_season_external_id'],['foreign-001','minor-001','teamseason-001']],[]);
    $assert($imports->preview($other,$foreign)['rows'][0]['errors']!==[],'cross_tenant_references_rejected');
    $duplicate = $imports->stage($actor,$tenant,'team_players',[['external_id','member_external_id','team_season_external_id'],['player-002','minor-001','teamseason-001']],[]);
    $assert($imports->preview($tenant,$duplicate)['rows'][0]['errors']!==[],'existing_assignment_not_overwritten');
    $payload = (string)$db->table($table('platform_imports'))->where('id',$member['id'])->value('payload');
    $assert(!str_contains($payload,'Synthetic Parent'),'source_payload_encrypted');
    $db->table($table('owner_support_sessions'))->where('id',$session)->update(['ended_at'=>now()]);
    try { $imports->apply($actor,$tenant,$duplicate); throw new RuntimeException('QA_ASSERT:revocation_not_enforced'); }
    catch (ValidationException $e) { $assert(true,'support_revocation_enforced'); }
    $assert($db->table($table('tenant_accounts'))->where('account_id',$actor->id)->count()===0,'no_persistent_owner_membership');
} catch (Throwable $e) { $failure = $e; }
finally {
    request()->attributes->remove(OwnerSupport::CONTEXT);
    if ($db) while ($db->transactionLevel()>0) $db->rollBack();
}
if ($db && $tenantIds) {
    try {
        $assert($db->table($table('tenants'))->whereIn('id',$tenantIds)->count()===0,'rollback_tenants_absent');
        $assert($db->table($table('accounts'))->where('id',$accountId)->count()===0,'rollback_account_absent');
        $assert($db->table($table('platform_changes'))->where('actor_id',$accountId)->count()===0,'rollback_audit_absent');
    } catch (Throwable $e) { $failure ??= $e; }
}
if ($failure) {
    $error = ['class'=>$failure::class,'file'=>basename($failure->getFile()),'line'=>$failure->getLine()];
    if (str_starts_with($failure->getMessage(),'QA_ASSERT:')) $error['assertion'] = substr($failure->getMessage(),10);
    if ($failure instanceof ValidationException) $error['validation_fields'] = array_keys($failure->errors());
    if ($failure instanceof \Illuminate\Database\QueryException) $error['sqlstate'] = $failure->errorInfo[0] ?? null;
    fwrite(STDERR,json_encode(['ok'=>false,'passed'=>count($checks),'checks'=>$checks,'error'=>$error],JSON_THROW_ON_ERROR)."\n"); exit(1);
}
echo json_encode(['ok'=>true,'database'=>'clubunio_dev','schema'=>$schema,'passed'=>count($checks),'checks'=>$checks,'rollback'=>true,'external_calls'=>false],JSON_THROW_ON_ERROR)."\n";
