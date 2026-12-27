<?php

namespace Tests\Feature;

use App\ClubUnio\Services\KeycloakInvitationRoute;
use Illuminate\Support\Facades\{Crypt, DB};
use Tests\TestCase;

final class KeycloakInvitationRouteTest extends TestCase
{
    public function test_only_the_verified_inviting_tenant_can_select_its_transport(): void
    {
        $domain = ['tenant'=>'alpha', 'client'=>'dedicated', 'secret'=>'synthetic'];
        config(['app.key'=>'base64:'.base64_encode(random_bytes(32)), 'database.connections.clubunio'=>['driver'=>'sqlite','database'=>':memory:'],
            'clubunio-verein-oidc.domains'=>['https://my.alpha.test'=>$domain],
            'clubunio-verein-oidc.client'=>'shared']);
        DB::purge('clubunio');
        $db = DB::connection('clubunio');
        foreach ([
            "ATTACH DATABASE ':memory:' AS clubora",
            'CREATE TABLE clubora.tenants (id integer primary key, slug text)',
            "INSERT INTO clubora.tenants VALUES (1,'alpha'),(2,'other')",
            'CREATE TABLE clubora.tenant_domains (tenant_id integer, host text, active integer, ownership_verified integer, dns_verified integer, tls_verified integer)',
            "INSERT INTO clubora.tenant_domains VALUES (1,'my.alpha.test',1,1,1,1)",
            'CREATE TABLE clubora.platform_tenant_smtp (tenant_id integer, enabled integer, encrypted_config text)',
        ] as $sql) $db->statement($sql);
        $route = app(KeycloakInvitationRoute::class);
        self::assertSame([], $route->forTenant(null));
        self::assertSame([], $route->forTenant(1));
        $db->table('clubora.platform_tenant_smtp')->insert(['tenant_id'=>1,'enabled'=>true,
            'encrypted_config'=>Crypt::encryptString(json_encode(['from_address'=>'mail@alpha.test']))]);
        self::assertSame([], $route->forTenant(2));
        self::assertSame(['client_id'=>'dedicated','clubunio_sender'=>'mail@alpha.test',
            'redirect_uri'=>'https://my.alpha.test/vereinslogin/oidc/callback'], $route->forTenant(1));
        foreach (['active','ownership_verified','dns_verified','tls_verified'] as $flag) {
            $db->table('clubora.tenant_domains')->update([$flag=>false]);
            self::assertSame([], $route->forTenant(1));
            $db->table('clubora.tenant_domains')->update([$flag=>true]);
        }
        self::assertSame([], KeycloakInvitationRoute::approved('dedicated','notalpha.test','mail@alpha.test'));
        config(['clubunio-verein-oidc.client'=>'dedicated']);
        self::assertSame([], $route->forTenant(1));
    }
}
