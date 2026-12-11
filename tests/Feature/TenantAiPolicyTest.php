<?php

namespace Tests\Feature;

use App\ClubUnio\Models\{Account, Tenant};
use App\ClubUnio\Services\{TenantAiFeatures, TenantAiPolicy};
use Illuminate\Support\Facades\{DB, Http};
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Tests\TestCase;

class TenantAiPolicyTest extends TestCase
{
    private Tenant $tenant;
    private Account $admin;
    private Account $trainer;
    private TenantAiPolicy $policy;

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'clubunio', 'database.connections.clubunio' => ['driver'=>'sqlite','database'=>':memory:'],
            'clubunio-tenant-ai.enabled'=>true, 'clubunio-verein-oidc.invites_enabled'=>false, 'clubunio-verein-oidc.automatic_identity_tenant_ids'=>[]]);
        DB::purge('clubunio'); $db = DB::connection('clubunio');
        $db->statement("ATTACH DATABASE ':memory:' AS clubora");
        foreach ([
            'tenants (id INTEGER PRIMARY KEY, slug TEXT, name TEXT, created_at TEXT, updated_at TEXT)',
            'accounts (id INTEGER PRIMARY KEY, active INTEGER DEFAULT 1, api_only INTEGER DEFAULT 0, created_at TEXT, updated_at TEXT)',
            'tenant_accounts (tenant_id INTEGER, account_id INTEGER, role TEXT, PRIMARY KEY(tenant_id,account_id))',
            'platform_admins (account_id INTEGER PRIMARY KEY, active INTEGER DEFAULT 1)',
            "tenant_ai_policies (tenant_id INTEGER, feature TEXT, enabled INTEGER DEFAULT 1, audience TEXT DEFAULT 'legacy', roles TEXT DEFAULT '[]', revision INTEGER DEFAULT 1, updated_at TEXT, PRIMARY KEY(tenant_id,feature))",
            'platform_ai_policies (feature TEXT PRIMARY KEY, enabled INTEGER, privacy_reviewed INTEGER, revision INTEGER, actor_id INTEGER, updated_at TEXT)',
            'tenant_ai_events (id INTEGER PRIMARY KEY AUTOINCREMENT, tenant_id INTEGER, actor_id INTEGER, action TEXT, object_id INTEGER, created_at TEXT)',
            'tenant_ai_usage (id TEXT PRIMARY KEY, feature TEXT, actor_id INTEGER)',
        ] as $definition) $db->statement('CREATE TABLE clubora.'.$definition);
        $db->table('clubora.tenants')->insert([['id'=>41,'slug'=>'synthetic','name'=>'Synthetic'],['id'=>42,'slug'=>'other','name'=>'Other']]);
        $db->table('clubora.accounts')->insert([['id'=>1],['id'=>2],['id'=>3]]);
        $db->table('clubora.tenant_accounts')->insert([['tenant_id'=>41,'account_id'=>1,'role'=>'admin'],['tenant_id'=>41,'account_id'=>2,'role'=>'trainer']]);
        $db->table('clubora.platform_admins')->insert(['account_id'=>3]);
        $this->tenant = Tenant::findOrFail(41); $this->admin = Account::findOrFail(1); $this->trainer = Account::findOrFail(2); $this->policy = app(TenantAiPolicy::class);
        Http::preventStrayRequests();
    }

    private function save(string $feature, array $overrides = []): void
    {
        $current = $this->policy->snapshot($this->tenant)[$feature];
        $this->policy->save($this->admin, $this->tenant, array_replace($current, ['feature'=>$feature], $overrides));
    }

    private function denied(callable $call, int $expected = 403): void
    {
        try { $call(); $this->fail('Expected permission rejection'); }
        catch (HttpExceptionInterface $e) { $this->assertSame($expected,$e->getStatusCode()); }
    }

    public function test_legacy_migration_preserves_all_features_without_provider_calls(): void
    {
        $snapshot = $this->policy->snapshot($this->tenant);
        $this->assertCount(13,$snapshot);
        foreach (TenantAiFeatures::ALL as $feature) {
            $this->assertSame('legacy',$snapshot[$feature]['audience']);
            $this->assertSame($feature !== 'import_mapping',$this->policy->allows(null,$this->tenant,$feature));
        }
        $this->assertSame([], $this->policy->gateway($this->tenant,'training'));
        Http::assertNothingSent();
    }

    public function test_roles_are_feature_specific_and_changes_are_read_fresh(): void
    {
        $this->save('training_plan',['audience'=>'roles','roles'=>['trainer']]);
        $this->save('chat_translate',['enabled'=>false]);
        $this->assertTrue($this->policy->allows($this->trainer,$this->tenant,'training_plan'));
        $this->assertFalse($this->policy->allows($this->admin,$this->tenant,'training_plan'));
        $this->assertFalse($this->policy->allows($this->trainer,$this->tenant,'chat_translate'));
        $this->policy->authorize($this->trainer,$this->tenant,'training_plan');
        $this->assertSame(['feature'=>'training_plan','actor_id'=>2],$this->policy->gateway($this->tenant,'training'));
        DB::connection('clubunio')->table('clubora.tenant_accounts')->where('account_id',2)->update(['role'=>'member']);
        $this->denied(fn ()=>$this->policy->gateway($this->tenant,'training'));
    }

    public function test_all_requires_current_personal_membership_and_never_crosses_clubs(): void
    {
        $this->save('expense_ocr',['audience'=>'all']);
        $this->assertTrue($this->policy->allows($this->trainer,$this->tenant,'expense_ocr'));
        $this->assertFalse($this->policy->allows(Account::findOrFail(3),$this->tenant,'expense_ocr'));
        $this->assertFalse($this->policy->allows(null,$this->tenant,'expense_ocr'));
        DB::connection('clubunio')->table('clubora.accounts')->where('id',2)->update(['api_only'=>1]);
        $this->assertFalse($this->policy->allows($this->trainer,$this->tenant,'expense_ocr'));
        DB::connection('clubunio')->table('clubora.accounts')->where('id',2)->update(['api_only'=>0,'active'=>0]);
        $this->assertFalse($this->policy->allows($this->trainer,$this->tenant,'expense_ocr'));
    }

    public function test_gateway_requires_matching_authorized_feature_and_current_policy(): void
    {
        $this->save('chat_translate',['audience'=>'all']);
        $this->denied(fn ()=>$this->policy->gateway($this->tenant,'mobile'));
        $this->policy->authorize($this->trainer,$this->tenant,'chat_translate');
        $this->denied(fn ()=>$this->policy->gateway($this->tenant,'training'));
        $this->assertSame('chat_translate',$this->policy->gateway($this->tenant,'mobile')['feature']);
        $this->save('chat_translate',['enabled'=>false]);
        $this->denied(fn ()=>$this->policy->gateway($this->tenant,'mobile'));
        Http::assertNothingSent();
    }

    public function test_stale_revisions_and_nonadmin_writes_are_rejected_and_audited(): void
    {
        $this->save('assistant',['enabled'=>false]);
        $this->denied(fn ()=>$this->policy->save($this->admin,$this->tenant,['feature'=>'assistant','enabled'=>true,'audience'=>'all','roles'=>[],'revision'=>0]),409);
        $this->denied(fn ()=>$this->policy->save($this->trainer,$this->tenant,['feature'=>'assistant','enabled'=>true,'audience'=>'all','roles'=>[],'revision'=>1]));
        $this->assertSame(1,DB::connection('clubunio')->table('clubora.tenant_ai_events')->count());
        $this->assertFalse($this->policy->snapshot($this->tenant)['assistant']['enabled']);
    }

    public function test_platform_stop_and_privacy_gate_override_club_permissions(): void
    {
        $platform=Account::findOrFail(3);
        $this->assertTrue($this->policy->snapshotPlatform()['training_plan']['legacy']);
        $this->save('training_plan',['audience'=>'all']);
        $this->denied(fn ()=>$this->policy->savePlatform($platform,['feature'=>'training_plan','enabled'=>true,'privacy_reviewed'=>false,'revision'=>0]),422);
        $this->policy->savePlatform($platform,['feature'=>'training_plan','enabled'=>false,'privacy_reviewed'=>false,'revision'=>0]);
        $this->assertFalse($this->policy->allows($this->trainer,$this->tenant,'training_plan'));
        $this->policy->savePlatform($platform,['feature'=>'training_plan','enabled'=>true,'privacy_reviewed'=>true,'revision'=>1]);
        $this->assertTrue($this->policy->allows($this->trainer,$this->tenant,'training_plan'));
        $this->denied(fn ()=>$this->policy->savePlatform($this->admin,['feature'=>'training_plan','enabled'=>false,'privacy_reviewed'=>false,'revision'=>2]));
    }

    public function test_impersonation_and_malformed_roles_fail_closed(): void
    {
        $this->save('expense_ocr',['audience'=>'roles','roles'=>['trainer']]);
        request()->attributes->set('clubunio_impersonation',(object)[]);
        $this->assertFalse($this->policy->allows($this->trainer,$this->tenant,'expense_ocr'));
        request()->attributes->remove('clubunio_impersonation');
        DB::connection('clubunio')->table('clubora.tenant_ai_policies')->where('feature','expense_ocr')->update(['roles'=>'invalid']);
        $this->assertFalse($this->policy->allows($this->trainer,$this->tenant,'expense_ocr'));
    }

    public function test_revocation_blocks_the_actual_gateway_before_credentials_or_http(): void
    {
        $this->save('chat_translate',['audience'=>'all']);
        $this->policy->authorize($this->trainer,$this->tenant,'chat_translate');
        $this->save('chat_translate',['enabled'=>false]);
        $this->denied(fn () => app(\App\ClubUnio\Services\TenantAiGateway::class)->respond($this->tenant,'mobile',[]));
        Http::assertNothingSent();
        $this->assertSame(0,DB::connection('clubunio')->table('clubora.tenant_ai_usage')->count());
    }

    public function test_text_provider_cannot_reuse_translation_permission_for_another_operation(): void
    {
        $this->save('chat_translate',['audience'=>'all']);
        $this->save('chat_friendly',['enabled'=>false]);
        $this->policy->authorize($this->trainer,$this->tenant,'chat_translate');
        $provider=new \App\ClubUnio\Mobile\OpenAiTextProvider(tenant:$this->tenant);
        $this->denied(fn ()=>$provider->transform('friendly','Synthetic draft','en'));
        Http::assertNothingSent();
    }

    public function test_support_platform_stop_returns_local_help_without_provider_usage(): void
    {
        $this->policy->savePlatform(Account::findOrFail(3),['feature'=>'support_help','enabled'=>false,'privacy_reviewed'=>false,'revision'=>0]);
        config(['clubunio-support.openai_key'=>'synthetic','clubunio-support.openai_project'=>'proj_synthetic','clubunio-support.model'=>\App\ClubUnio\Services\OpenAiModels::TEXT]);
        $answer=app(\App\ClubUnio\Services\SupportGuide::class)->answer('Passkey','en');
        $this->assertSame('login',$answer['source']);
        $this->assertFalse($answer['ai']);
        Http::assertNothingSent();
    }

    public function test_available_actions_and_operation_metadata_reflect_policy_without_mutating_context(): void
    {
        config(['clubunio-mobile.ai.enabled'=>true,'clubunio-assistant.enabled'=>true]);
        $assistant=app(\App\ClubUnio\Assistant\AssistantAccess::class);
        $this->assertTrue($assistant->allows($this->admin,$this->tenant));
        $this->save('assistant',['enabled'=>false]);
        $this->assertFalse($assistant->allows($this->admin,$this->tenant));
        $this->save('clubhouse_menu_import',['enabled'=>false]);
        $this->assertFalse(app(\App\ClubUnio\Services\ClubhouseMenuImports::class)->supportsQueuedStart($this->admin,$this->tenant));
        $this->save('chat_correct',['enabled'=>false]);
        $operations=$this->policy->chatOperations($this->trainer,$this->tenant);
        $this->assertTrue($operations['translate']);
        $this->assertFalse($operations['correct']);
        $this->assertTrue($operations['friendly']);
        $this->assertFalse($this->policy->capabilities($this->admin,$this->tenant)['assistant']);
        $this->assertFalse($this->policy->capabilities($this->admin,$this->tenant)['import_mapping']);
        $this->assertTrue($this->policy->capabilities(Account::findOrFail(3),$this->tenant)['import_mapping']);
        Http::assertNothingSent();
    }

    public function test_reviewed_central_assistant_gate_replaces_legacy_business_flags_but_preserves_module_and_tenant_gates(): void
    {
        $db=DB::connection('clubunio');
        $db->statement('CREATE TABLE clubora.tenant_ai_connections (tenant_id INTEGER PRIMARY KEY, mode TEXT, project_id TEXT, encrypted_key TEXT, key_hash TEXT, enabled INTEGER, privacy_reviewed INTEGER, verified_fingerprint TEXT, revision INTEGER, monthly_limit_microusd INTEGER)');
        $key='sk-synthetic-policy-key'; $hash=hash('sha256',$key); $project='proj_synthetic_policy';
        $db->table('clubora.tenant_ai_connections')->insert(['tenant_id'=>$this->tenant->id,'mode'=>'own','project_id'=>$project,
            'encrypted_key'=>\Illuminate\Support\Facades\Crypt::encryptString($key),'key_hash'=>$hash,'enabled'=>1,'privacy_reviewed'=>1,
            'verified_fingerprint'=>hash('sha256',$project.'|'.$hash),'revision'=>1,'monthly_limit_microusd'=>30000000]);
        config(['clubunio-assistant.enabled'=>true,'clubunio-assistant.provider_enabled'=>false,'clubunio-assistant.privacy_reviewed'=>false,
            'clubunio-tenant-ai.emergency_stop'=>false]);
        $provider=app(\App\ClubUnio\Assistant\AssistantProvider::class);
        $this->assertNull($this->policy->platformDecision('assistant'));
        $this->assertFalse($provider->enabled($this->tenant));
        config(['clubunio-assistant.provider_enabled'=>true,'clubunio-assistant.privacy_reviewed'=>true]);
        $this->assertTrue($provider->enabled($this->tenant));
        config(['clubunio-assistant.provider_enabled'=>false,'clubunio-assistant.privacy_reviewed'=>false]);
        $this->policy->savePlatform(Account::findOrFail(3),['feature'=>'assistant','enabled'=>true,'privacy_reviewed'=>true,'revision'=>0]);
        $this->assertFalse($provider->enabled($this->tenant));
        $this->assertFalse($this->policy->snapshot($this->tenant)['assistant']['enabled']);
        $this->assertTrue($this->policy->allows($this->admin,$this->tenant,'assistant')); // Local queries remain available.
        $this->policy->authorize($this->admin,$this->tenant,'assistant');
        $this->denied(fn ()=>$this->policy->gateway($this->tenant,'assistant'));
        $this->save('assistant',['enabled'=>true]);
        $this->assertTrue($provider->enabled($this->tenant));
        $db->table('clubora.platform_ai_policies')->where('feature','assistant')->update(['privacy_reviewed'=>0]);
        $this->assertFalse($provider->enabled($this->tenant));
        $db->table('clubora.platform_ai_policies')->where('feature','assistant')->update(['privacy_reviewed'=>1]);
        $db->table('clubora.tenant_ai_connections')->where('tenant_id',$this->tenant->id)->update(['privacy_reviewed'=>0]);
        $this->assertFalse($provider->enabled($this->tenant));
        $db->table('clubora.tenant_ai_connections')->where('tenant_id',$this->tenant->id)->update(['privacy_reviewed'=>1]);
        config(['clubunio-assistant.enabled'=>false]);
        $this->assertFalse($provider->enabled($this->tenant));
        config(['clubunio-assistant.enabled'=>true,'clubunio-tenant-ai.emergency_stop'=>true]);
        $this->assertFalse($provider->enabled($this->tenant));
        foreach (TenantAiFeatures::ALL as $feature) $this->assertFalse($this->policy->allows($this->admin,$this->tenant,$feature));
        $this->denied(fn ()=>$this->policy->gateway($this->tenant,'assistant'),503);
        Http::assertNothingSent();
    }

    public function test_mobile_capability_projection_fails_closed_without_platform_administration_schema(): void
    {
        DB::connection('clubunio')->statement('DROP TABLE clubora.platform_admins');
        $capabilities=$this->policy->capabilities($this->admin,$this->tenant);
        $this->assertFalse($capabilities['import_mapping']);
        $this->assertTrue($capabilities['expense_ocr']);
    }
}
