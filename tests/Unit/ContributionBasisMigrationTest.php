<?php

namespace Tests\Unit;

use Tests\TestCase;

class ContributionBasisMigrationTest extends TestCase
{
    public function test_sql_can_be_compiled_without_a_database_or_environment_lookup(): void
    {
        $migration = require database_path('clubunio/2026_11_30_020030_contribution_basis.php');
        $sql = $migration->sql();
        $this->assertSame($sql, $migration->sql());
        $this->assertSame(3, substr_count($sql, 'CREATE TABLE clubora.contribution_'));
        $this->assertStringContainsString('FOREIGN KEY(tenant_id,season_id,team_season_id) REFERENCES clubora.team_seasons(tenant_id,season_id,id)', $sql);
        $this->assertStringContainsString('FOREIGN KEY(tenant_id,price_id) REFERENCES clubora.contribution_prices(tenant_id,id)', $sql);
        $this->assertStringContainsString('UNIQUE(tenant_id,season_id,member_id)', $sql);
        $this->assertStringContainsString("CHECK(basis IN ('birth_year','team'))", $sql);
        $this->assertStringNotContainsString('INSERT ', $sql);
        $this->assertStringNotContainsString('UPDATE ', $sql);
        $this->assertStringNotContainsString('DROP ', $sql);
        $this->assertStringNotContainsString('?', $sql);
    }

    public function test_rollback_does_not_destroy_policies_or_audit(): void
    {
        $migration = require database_path('clubunio/2026_11_30_020030_contribution_basis.php');
        $this->expectException(\LogicException::class);
        $migration->down();
    }

    public function test_own_de_en_catalogues_have_matching_keys_and_placeholders(): void
    {
        $de = require base_path('lang/de/contribution_basis.php');
        $en = require base_path('lang/en/contribution_basis.php');
        $this->assertSame(array_keys($de), array_keys($en));
        foreach ($de as $key => $text) {
            $this->assertNotSame('', trim($text));
            $this->assertNotSame('', trim($en[$key]));
            preg_match_all('/:[a-z_]+/', $text, $left);
            preg_match_all('/:[a-z_]+/', $en[$key], $right);
            $this->assertEqualsCanonicalizing($left[0], $right[0], $key);
        }
    }
}
