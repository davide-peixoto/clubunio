<?php

namespace Tests\Unit;

use Tests\TestCase;

class ClubhouseRequestsMigrationTest extends TestCase
{
    public function test_offline_sql_contains_tenant_foreign_keys_safe_defaults_and_idempotency(): void
    {
        $migration = require database_path('clubunio/2026_12_01_010020_clubhouse_requests.php');
        $sql = $migration->sql();
        foreach (['UNIQUE (tenant_id,request_key)', 'requests_public_enabled boolean NOT NULL DEFAULT false',
            'requests_write boolean NOT NULL DEFAULT false', 'requests_approve boolean NOT NULL DEFAULT false',
            'FOREIGN KEY (tenant_id,resource_id)', 'FOREIGN KEY (tenant_id,owner_account_id)',
            'FOREIGN KEY (tenant_id,assigned_account_id)', 'FOREIGN KEY (tenant_id,status)',
            "CHECK (kind <> 'reservation' OR", 'CHECK ((starts_at IS NULL) = (ends_at IS NULL))',
            'actor_id bigint,', "WHERE status='confirmed' AND kind='reservation'",
            "('submitted','info',10)", "('processing','primary',20)", "('needs_information','warning',30)",
            "('confirmed','success',40)", "('rejected','danger',50)", "('cancelled','gray',60)"] as $fragment) {
            $this->assertStringContainsString($fragment, $sql);
        }
        $this->assertStringNotContainsString('UPDATE clubora.accounts', $sql);
        $this->expectException(\LogicException::class);
        $migration->down();
    }
}
