<?php

namespace Tests\Feature;

use App\ClubUnio\Services\SupportPilotAssignment;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class SupportPilotAssignmentTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        parent::setUp();
        $this->root = storage_path('framework/testing/editor-'.bin2hex(random_bytes(8)));
        mkdir($this->root.'/app/private', 0700, true);
        $this->app->useStoragePath($this->root);
        config(['database.connections.clubunio'=>['driver'=>'sqlite','database'=>':memory:', 'prefix'=>''],
            'clubunio-platform-oidc.enabled'=>true, 'clubunio-platform-oidc.legacy_allowed'=>false,
            'clubunio-platform-oidc.mfa_acr'=>'test-mfa',
            'clubunio-platform-oidc.issuer'=>'https://auth.clubunio.com/realms/clubunio',
            'clubunio-platform-oidc.subjects'=>['subject'=>19]]);
        DB::purge('clubunio');
        DB::connection('clubunio')->unprepared(<<<'SQL'
ATTACH DATABASE ':memory:' AS clubora;
CREATE TABLE clubora.tenants (id int, slug text);
CREATE TABLE clubora.tenant_domains (tenant_id int, host text, active int);
CREATE TABLE clubora.accounts (id int, username text, active int, api_only int);
CREATE TABLE clubora.platform_admins (account_id int, active int);
INSERT INTO clubora.tenants VALUES(4,'sv-sissach'), (3,'sv-sissach-refresh');
INSERT INTO clubora.tenant_domains VALUES(4,'dev-clubunio.svsissach.ch',1), (3,'stage-clubunio.svsissach.ch',1);
INSERT INTO clubora.accounts VALUES(19,'agent@example.invalid',1,0);
INSERT INTO clubora.platform_admins VALUES(19,1);
SQL);
    }

    protected function tearDown(): void
    {
        $path = $this->root.'/app/private/owner-support-editor.json';
        if (is_file($path)) unlink($path);
        rmdir($this->root.'/app/private');
        rmdir($this->root.'/app');
        rmdir($this->root);
        parent::tearDown();
    }

    #[\PHPUnit\Framework\Attributes\TestWith(['dev', 4, 'https://dev.clubunio.ch'])]
    #[\PHPUnit\Framework\Attributes\TestWith(['stage', 3, 'https://stage.clubunio.com'])]
    public function test_only_the_confirmed_active_platform_account_receives_new_svs_escalations(
        string $env, int $tenant, string $origin
    ): void {
        $client = 'clubunio-platform-'.$env;
        config(['clubunio-platform-oidc.client'=>$client,'clubunio-platform-oidc.origin'=>$origin]);
        $db = DB::connection('clubunio');
        $service = app(SupportPilotAssignment::class);
        $path = storage_path('app/private/owner-support-editor.json');
        $this->assertNull($service->defaultEditor($tenant));
        file_put_contents($path, 'bad');
        $this->assertNull($service->defaultEditor($tenant));
        $pin = hash('sha256', implode("\0", [$client,$tenant,19,'agent@example.invalid','subject']));
        file_put_contents($path,json_encode(compact('client','tenant','pin')+['account'=>19]));
        $this->assertSame(19,$service->defaultEditor($tenant));
        $this->assertNull($service->defaultEditor(7-$tenant));
        foreach ([['other'=>19], ['subject'=>19,'duplicate'=>19], ['subject'=>20], []] as $subjects) {
            config(['clubunio-platform-oidc.subjects'=>$subjects]);
            $this->assertNull($service->defaultEditor($tenant));
        }
        config(['clubunio-platform-oidc.subjects'=>['subject'=>19]]);
        foreach (['platform_admins SET active = 0','accounts SET active = 0','accounts SET api_only = 1',
            "accounts SET username = 'other'",'tenant_domains SET active = 0',"tenants SET slug = 'other'"] as $change) {
            $db->beginTransaction();
            $db->statement('UPDATE clubora.'.$change);
            $this->assertNull($service->defaultEditor($tenant));
            $db->rollBack();
            $this->assertSame(19,$service->defaultEditor($tenant));
        }
        config(['clubunio-platform-oidc.client'=>'clubunio-platform-prod']);
        $this->assertNull($service->defaultEditor($tenant));
    }
}
