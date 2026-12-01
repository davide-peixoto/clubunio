<?php

namespace Tests\Feature;

use App\ClubUnio\Models\{Account,Tenant};
use App\ClubUnio\Services\{MemberService,OwnerSupport,PlatformImportRelations,PlatformOnboarding};
use Illuminate\Support\Facades\{Crypt,DB,Http,Mail};
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class PlatformRelationalImportsTest extends TestCase
{
    private Account $actor;
    private Tenant $tenant;
    private PlatformOnboarding $imports;

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.connections.clubunio'=>['driver'=>'sqlite','database'=>':memory:','prefix'=>''],
            'clubunio-representatives.enabled'=>false,'clubunio-parent-access.enabled'=>false,'clubunio-bexio-contacts.enabled'=>false]);
        DB::purge('clubunio'); $db = DB::connection('clubunio');
        $db->statement("ATTACH DATABASE ':memory:' AS clubora");
        foreach ([
            'accounts (id integer PRIMARY KEY, active integer, api_only integer, display_name text)',
            'tenants (id integer PRIMARY KEY, name text, slug text)',
            'platform_admins (account_id integer PRIMARY KEY,active integer)',
            'tenant_accounts (tenant_id integer, account_id integer, role text)',
            'tenant_domains (tenant_id integer,active integer,ownership_verified integer,dns_verified integer,tls_verified integer)',
            'platform_onboarding (tenant_id integer,revision integer,checklist text,contact_name text,contact_email text,updated_by integer,updated_at text)',
            'platform_changes (id integer PRIMARY KEY AUTOINCREMENT,tenant_id integer,actor_id integer,action text,details text)',
            'platform_imports (id text PRIMARY KEY,tenant_id integer,actor_id integer,kind text,fingerprint text,status text,payload text,mapping text,result text,applied_at text,created_at text DEFAULT CURRENT_TIMESTAMP,UNIQUE(tenant_id,kind,fingerprint))',
            'object_changes (id integer PRIMARY KEY AUTOINCREMENT,tenant_id integer,actor_id integer,object_type text,object_id integer,before_value text,after_value text)',
            'owner_support_sessions (id text PRIMARY KEY,tenant_id integer,actor_id integer,target_id integer,ended_at text)',
            'teams (id integer PRIMARY KEY AUTOINCREMENT,tenant_id integer,name text,description text,active integer DEFAULT 1,created_at text,updated_at text)',
            'seasons (id integer PRIMARY KEY AUTOINCREMENT,tenant_id integer,name text,starts_on text,ends_on text,active integer DEFAULT 1,created_at text,updated_at text)',
            'team_seasons (id integer PRIMARY KEY AUTOINCREMENT,tenant_id integer,team_id integer,season_id integer,label text,active integer,created_at text,updated_at text)',
            'team_players (id integer PRIMARY KEY AUTOINCREMENT,tenant_id integer,team_season_id integer,member_id integer,active integer,created_at text,updated_at text)',
            'team_staff (id integer PRIMARY KEY AUTOINCREMENT,tenant_id integer,team_season_id integer,member_id integer,staff_function_id integer,active integer,created_at text,updated_at text)',
            'technical_leads (id integer PRIMARY KEY AUTOINCREMENT,tenant_id integer,team_season_id integer,member_id integer,active integer,created_at text,updated_at text)',
            'member_statuses (id integer PRIMARY KEY AUTOINCREMENT,tenant_id integer,name text,code text,active integer DEFAULT 1,ends_membership integer DEFAULT 0,restores_membership integer DEFAULT 0)',
            'member_types (id integer PRIMARY KEY AUTOINCREMENT,tenant_id integer,name text,code text,active integer DEFAULT 1)',
            'billing_recipients (id integer PRIMARY KEY AUTOINCREMENT,tenant_id integer,name text,code text,email_field text,sort_order integer,active integer,created_at text,updated_at text)',
            'staff_functions (id integer PRIMARY KEY AUTOINCREMENT,tenant_id integer,name text,code text,sort_order integer,active integer,created_at text,updated_at text)',
            'document_types (id integer PRIMARY KEY AUTOINCREMENT,tenant_id integer,name text,code text,sort_order integer,active integer,created_at text,updated_at text)',
            'lookup_translations (id integer PRIMARY KEY AUTOINCREMENT,tenant_id integer,source_table text,source_id text,source_name text,locale text,label text,revision integer,created_at text,updated_at text)',
            'representative_relation_types (id integer PRIMARY KEY AUTOINCREMENT,tenant_id integer,code text,name_de text,name_en text,active integer,revision integer,created_at text,updated_at text)',
            'canonical_contacts (id integer PRIMARY KEY AUTOINCREMENT,tenant_id integer,kind text,name text,contact_name text,email text,login_email text,mobile text,revision integer,created_at text,updated_at text)',
            'member_representatives (id integer PRIMARY KEY AUTOINCREMENT,tenant_id integer,member_id integer,contact_id integer,relation_type_id integer,is_legal integer,right_view integer,right_schedule integer,right_documents integer,right_billing integer,right_update integer,valid_from text,valid_until text,login_enabled integer,state text,revision integer,approved_by integer,approved_at text,registration_id integer,created_at text,updated_at text)',
            'account_member_links (id integer PRIMARY KEY,tenant_id integer,member_id integer,kind text,source text,reviewed_by integer,revision integer)',
        ] as $definition) $db->statement('CREATE TABLE clubora.'.$definition);
        $columns = [];
        foreach (MemberService::FIELDS as $field) $columns[] = '"'.$field.'" '.(str_ends_with($field,'_id') ? 'integer' : 'text');
        $db->statement('CREATE TABLE clubora.members (id integer PRIMARY KEY AUTOINCREMENT,tenant_id integer,member_number integer,legacy_id integer,archived_at text,created_at text,updated_at text,billing_recipient_mode text,billing_representative_id integer,billing_recipient_revision integer DEFAULT 0,'.implode(',',$columns).')');
        $db->table('clubora.accounts')->insert(['id'=>1,'active'=>1,'api_only'=>0,'display_name'=>'Synthetic owner']);
        $db->table('clubora.platform_admins')->insert(['account_id'=>1,'active'=>1]);
        $db->table('clubora.tenants')->insert([['id'=>1,'name'=>'One','slug'=>'one'],['id'=>2,'name'=>'Two','slug'=>'two']]);
        $session = ['id'=>(string)Str::uuid(),'tenant_id'=>1,'actor_id'=>1,'target_id'=>null,'ended_at'=>null];
        $db->table('clubora.owner_support_sessions')->insert($session);
        request()->attributes->set(OwnerSupport::CONTEXT,(object)$session);
        $this->actor = Account::findOrFail(1); $this->tenant = Tenant::findOrFail(1); $this->imports = app(PlatformOnboarding::class);
        Http::preventStrayRequests(); Mail::fake();
    }
    protected function tearDown(): void { request()->attributes->remove(OwnerSupport::CONTEXT); DB::purge('clubunio'); parent::tearDown(); }

    private function apply(string $kind,array $records): array
    {
        $rows = [array_keys($records[0]),...array_map('array_values',$records)];
        $id = $this->imports->stage($this->actor,$this->tenant,$kind,$rows,[]);
        $preview = $this->imports->preview($this->tenant,$id);
        $this->assertSame([],array_merge(...array_column($preview['rows'],'errors')),json_encode($preview['rows']));
        $this->imports->apply($this->actor,$this->tenant,$id);
        return ['id'=>$id,'result'=>json_decode(DB::connection('clubunio')->table('clubora.platform_imports')->where('id',$id)->value('result'),true),'preview'=>$preview];
    }
    private function prerequisiteMember(string $external = 'person-1'): int
    {
        $this->apply('member_statuses',[['external_id'=>'status-1','code'=>'active','name'=>'Active']]);
        $this->apply('member_types',[['external_id'=>'type-1','code'=>'adult','name'=>'Adult']]);
        $this->apply('billing_recipients',[['external_id'=>'billing-1','code'=>'self','name'=>'Self','name_de'=>'Selbst','name_en'=>'Self','email_field'=>'email']]);
        $result = $this->apply('members',[['external_id'=>$external,'first_name'=>'Synthetic','last_name'=>'Adult','company'=>'','email'=>'adult@example.test','birth_date'=>'2000-01-01','status_external_id'=>'status-1','type_external_id'=>'type-1','billing_recipient_external_id'=>'billing-1']]);
        return $result['result'][0]['id'];
    }
    private function prerequisiteTeamSeason(): int
    {
        $this->apply('teams',[['external_id'=>'team-1','name'=>'Synthetic team','description'=>'']]);
        $this->apply('seasons',[['external_id'=>'season-1','name'=>'2026/27','starts_on'=>'2026-07-01','ends_on'=>'2027-06-30']]);
        return $this->apply('team_seasons',[['external_id'=>'teamseason-1','team_external_id'=>'team-1','season_external_id'=>'season-1']])['result'][0]['id'];
    }

    public function test_full_external_reference_pipeline_uses_real_member_team_and_catalog_services(): void
    {
        $member = $this->prerequisiteMember(); $team = $this->prerequisiteTeamSeason();
        $this->apply('staff_functions',[['external_id'=>'coach-1','code'=>'coach','name'=>'Coach','name_de'=>'Trainer','name_en'=>'Coach']]);
        $players = $this->apply('team_players',[['external_id'=>'player-1','member_external_id'=>'person-1','team_season_external_id'=>'teamseason-1']]);
        $this->apply('team_staff',[['external_id'=>'staff-1','member_external_id'=>'person-1','team_season_external_id'=>'teamseason-1','staff_function_external_id'=>'coach-1']]);
        $this->apply('technical_leads',[['external_id'=>'lead-1','member_external_id'=>'person-1','team_season_external_id'=>'teamseason-1']]);
        $this->imports->apply($this->actor,$this->tenant,$players['id']);
        $db = DB::connection('clubunio');
        $this->assertSame(1,$db->table('clubora.team_players')->count());
        $this->assertSame($member,(int)$db->table('clubora.team_players')->value('member_id'));
        $this->assertSame($team,(int)$db->table('clubora.team_players')->value('team_season_id'));
        $this->assertSame(2,count($players['preview']['rows'][0]['resolved']));
        $this->assertSame(2,$db->table('clubora.lookup_translations')->where('source_table','staff_functions')->count());
        $this->assertSame(0,$db->table('clubora.tenant_accounts')->count());
        $this->assertSame(1,$db->table('clubora.object_changes')->where('object_type','team_players')->count());
    }

    public function test_missing_cross_tenant_poisoned_and_ambiguous_references_never_resolve(): void
    {
        $relations = app(PlatformImportRelations::class); $db = DB::connection('clubunio');
        $this->assertSame('missing',$relations->reference($this->tenant,'teams','missing')['status']);
        $foreign = $db->table('clubora.teams')->insertGetId(['tenant_id'=>2,'name'=>'Other','active'=>1]);
        $this->ledger('teams','foreign',$foreign,2);
        $this->assertSame('missing',$relations->reference($this->tenant,'teams','foreign')['status']);
        $this->ledger('teams','poison',$foreign,1);
        $this->assertSame('inactive',$relations->reference($this->tenant,'teams','poison')['status']);
        $one = $db->table('clubora.teams')->insertGetId(['tenant_id'=>1,'name'=>'One','active'=>1]);
        $two = $db->table('clubora.teams')->insertGetId(['tenant_id'=>1,'name'=>'Two','active'=>1]);
        $this->ledger('teams','ambiguous',$one,1); $this->ledger('teams','ambiguous',$two,1);
        $this->assertSame('ambiguous',$relations->reference($this->tenant,'teams','ambiguous')['status']);
    }

    public function test_reference_changes_are_revalidated_before_apply_and_invalid_batch_writes_nothing(): void
    {
        $this->prerequisiteMember(); $this->prerequisiteTeamSeason();
        $id = $this->imports->stage($this->actor,$this->tenant,'team_players',[['external_id','member_external_id','team_season_external_id'],['player-1','person-1','teamseason-1']],[]);
        $this->assertSame([],$this->imports->preview($this->tenant,$id)['rows'][0]['errors']);
        DB::connection('clubunio')->table('clubora.members')->update(['archived_at'=>now()]);
        try { $this->imports->apply($this->actor,$this->tenant,$id); $this->fail('Archived dependency accepted'); }
        catch (ValidationException $e) { $this->assertSame(0,DB::connection('clubunio')->table('clubora.team_players')->count()); }
        $this->assertSame('preview',DB::connection('clubunio')->table('clubora.platform_imports')->where('id',$id)->value('status'));
    }

    public function test_duplicate_relational_rows_are_reported_and_support_revocation_blocks_apply(): void
    {
        $this->prerequisiteMember(); $this->prerequisiteTeamSeason();
        $id = $this->imports->stage($this->actor,$this->tenant,'team_players',[['external_id','member_external_id','team_season_external_id'],['p1','person-1','teamseason-1'],['p2','person-1','teamseason-1']],[]);
        $this->assertNotEmpty($this->imports->preview($this->tenant,$id)['rows'][1]['errors']);
        DB::connection('clubunio')->table('clubora.owner_support_sessions')->update(['ended_at'=>now()]);
        $this->expectException(ValidationException::class); $this->imports->apply($this->actor,$this->tenant,$id);
    }

    public function test_new_minor_and_representative_are_created_together_without_login_or_financial_rights(): void
    {
        config(['clubunio-representatives.enabled'=>true,'clubunio-representatives.tenant_ids'=>[1]]);
        $this->apply('member_statuses',[['external_id'=>'status-1','code'=>'active','name'=>'Active']]);
        $this->apply('member_types',[['external_id'=>'type-1','code'=>'junior','name'=>'Junior']]);
        $this->apply('representative_relation_types',[['external_id'=>'parent-1','code'=>'migration_parent','name_de'=>'Vertretung','name_en'=>'Representative']]);
        $representatives = json_encode([['external_id'=>'rep-1','relation_type_external_id'=>'parent-1','kind'=>'person','name'=>'Synthetic Parent','email'=>'parent@example.test','is_legal'=>true]],JSON_THROW_ON_ERROR);
        $result = $this->apply('members',[['external_id'=>'minor-1','first_name'=>'Synthetic','last_name'=>'Child','company'=>'','email'=>'','birth_date'=>today()->subYears(10)->toDateString(),'status_external_id'=>'status-1','type_external_id'=>'type-1','billing_recipient_key'=>'representative:rep-1','representatives_json'=>$representatives]]);
        $db = DB::connection('clubunio');
        $member = $db->table('clubora.members')->where('id',$result['result'][0]['id'])->first();
        $representative = $db->table('clubora.member_representatives')->first();
        $this->assertSame('representative',$member->billing_recipient_mode);
        $this->assertSame((int)$representative->id,(int)$member->billing_representative_id);
        $this->assertFalse((bool)$representative->login_enabled);
        $this->assertFalse((bool)$representative->right_billing);
        $this->assertFalse((bool)$representative->right_documents);
        $this->assertNull($db->table('clubora.canonical_contacts')->value('login_email'));
        $this->assertSame(0,$db->table('clubora.account_member_links')->count());
        $this->assertNotEmpty($result['preview']['rows'][0]['resolved']);
    }

    public function test_minor_without_legal_representative_and_forbidden_login_fields_fail_preview(): void
    {
        config(['clubunio-representatives.enabled'=>true,'clubunio-representatives.tenant_ids'=>[1]]);
        $raw = ['external_id'=>'minor-1','birth_date'=>today()->subYears(10)->toDateString(),'billing_recipient_key'=>'self'];
        $this->assertNotEmpty(app(PlatformImportRelations::class)->prepare($this->tenant,'members',$raw)['errors']);
        $raw['representatives_json'] = json_encode([['external_id'=>'rep-1','relation_type_external_id'=>'parent-1','kind'=>'person','name'=>'Parent','is_legal'=>true,'login_enabled'=>true]]);
        $this->assertContains(trans('platform_onboarding.relations.invalid_representatives_json'),app(PlatformImportRelations::class)->prepare($this->tenant,'members',$raw)['errors']);
        $this->assertSame(0,DB::connection('clubunio')->table('clubora.members')->count());
    }

    public function test_standalone_representative_uses_canonical_service_and_cannot_overwrite(): void
    {
        $this->prerequisiteMember();
        config(['clubunio-representatives.enabled'=>true,'clubunio-representatives.tenant_ids'=>[1]]);
        $this->apply('representative_relation_types',[['external_id'=>'contact-1','code'=>'migration_contact','name_de'=>'Kontakt','name_en'=>'Contact']]);
        $result = $this->apply('representatives',[['external_id'=>'rep-1','member_external_id'=>'person-1','relation_type_external_id'=>'contact-1','kind'=>'person','name'=>'Synthetic Contact','email'=>'contact@example.test','is_legal'=>'0']]);
        $this->imports->apply($this->actor,$this->tenant,$result['id']);
        $db = DB::connection('clubunio');
        $this->assertSame(1,$db->table('clubora.member_representatives')->count());
        $this->assertSame('approved',$db->table('clubora.member_representatives')->value('state'));
        $this->assertSame(1,$db->table('clubora.object_changes')->where('object_type','member_representatives')->count());
        $this->assertFalse((bool)$db->table('clubora.member_representatives')->value('login_enabled'));
    }

    public function test_canonical_failure_in_a_later_row_rolls_back_the_entire_import_and_audit(): void
    {
        $this->prerequisiteMember(); $this->prerequisiteTeamSeason();
        $this->apply('members',[['external_id'=>'person-2','first_name'=>'Synthetic','last_name'=>'Second','email'=>'second@example.test','status_external_id'=>'status-1','type_external_id'=>'type-1','billing_recipient_external_id'=>'billing-1']]);
        $id = $this->imports->stage($this->actor,$this->tenant,'team_players',[
            ['external_id','member_external_id','team_season_external_id'],['p1','person-1','teamseason-1'],['p2','person-2','teamseason-1'],
        ],[]);
        $this->assertSame([],array_merge(...array_column($this->imports->preview($this->tenant,$id)['rows'],'errors')));
        $real = app(\App\ClubUnio\Services\TeamAssignmentService::class); $calls = 0;
        $service = \Mockery::mock(\App\ClubUnio\Services\TeamAssignmentService::class);
        $service->shouldReceive('save')->twice()->andReturnUsing(function(...$args) use($real,&$calls) {
            if (++$calls===2) throw ValidationException::withMessages(['plan'=>'Synthetic canonical service failure']);
            return $real->save(...$args);
        });
        $this->app->instance(\App\ClubUnio\Services\TeamAssignmentService::class,$service);
        try { $this->imports->apply($this->actor,$this->tenant,$id); $this->fail('Injected canonical failure ignored'); }
        catch (ValidationException $e) {
            $db = DB::connection('clubunio');
            $this->assertSame(0,$db->table('clubora.team_players')->count());
            $this->assertSame(0,$db->table('clubora.object_changes')->where('object_type','team_players')->count());
            $this->assertSame('preview',$db->table('clubora.platform_imports')->where('id',$id)->value('status'));
        }
    }

    public function test_json_read_contract_exposes_resolved_references_but_no_encrypted_payload(): void
    {
        $this->prerequisiteMember(); $this->prerequisiteTeamSeason();
        $id = $this->imports->stage($this->actor,$this->tenant,'team_players',[['external_id','member_external_id','team_season_external_id'],['p1','person-1','teamseason-1']],[]);
        config(['clubunio-platform-oidc.enabled'=>false]); $this->withoutMiddleware();
        $response = $this->actingAs($this->actor,'clubunio')->getJson(route('clubunio.platform.onboarding',['id'=>1,'batch'=>$id]));
        $response->assertOk()->assertJsonPath('preview.kind','team_players')->assertJsonPath('preview.rows.0.dependencies.0.status','resolved')
            ->assertJsonPath('preview.rows.0.resolved.0.external_id','person-1')->assertJsonMissingPath('preview.payload');
        $this->assertCount(count(PlatformOnboarding::FIELDS),$response->json('importKinds'));
        $this->assertArrayNotHasKey('payload',$response->json('imports.0'));
        $stored = DB::connection('clubunio')->table('clubora.platform_imports')->where('id',$id)->value('payload');
        $this->assertStringNotContainsString('person-1',$stored);
        $this->assertStringContainsString('person-1',Crypt::decryptString($stored));
    }

    public function test_document_staging_uses_resolved_references_and_the_existing_upload_contract(): void
    {
        $member = $this->prerequisiteMember();
        $documentType = $this->apply('document_types',[['external_id'=>'document-1','code'=>'identity','name'=>'Identity','name_de'=>'Ausweis','name_en'=>'Identity']])['result'][0]['id'];
        $upload = \Illuminate\Http\UploadedFile::fake()->createWithContent('synthetic.pdf',"%PDF-1.4\nsynthetic");
        $service = \Mockery::mock(\App\ClubUnio\Services\DocumentUploadService::class);
        $service->shouldReceive('stage')->once()->with($this->actor,$this->tenant,'member',$member,['type'=>$documentType,'portal_visible'=>false],$upload)->andReturn(42);
        $this->app->instance(\App\ClubUnio\Services\DocumentUploadService::class,$service);
        $this->assertSame(42,app(PlatformImportRelations::class)->stageDocument($this->actor,$this->tenant,['member_external_id'=>'person-1','document_type_external_id'=>'document-1','confirmed'=>1],$upload));
        $this->expectException(ValidationException::class);
        app(PlatformImportRelations::class)->stageDocument($this->actor,$this->tenant,['member_external_id'=>'other-club','document_type_external_id'=>'document-1','confirmed'=>1],$upload);
    }

    private function ledger(string $kind,string $external,int $id,int $tenant): void
    {
        DB::connection('clubunio')->table('clubora.platform_imports')->insert(['id'=>(string)Str::uuid(),'tenant_id'=>$tenant,'actor_id'=>1,'kind'=>$kind,'fingerprint'=>hash('sha256',(string)Str::uuid()),'status'=>'applied','payload'=>Crypt::encryptString('[]'),'mapping'=>'{}','result'=>json_encode([['external_id'=>$external,'id'=>$id]])]);
    }
}
