<?php

namespace Tests\Unit;

use Symfony\Component\Process\Process;
use Tests\TestCase;

class BexioMemberInvoiceMigrationTest extends TestCase
{
    public function test_offline_contact_sql_has_exact_owner_target_tenant_fks_and_minimal_runtime_grants(): void
    {
        $process = new Process([PHP_BINARY, base_path('deploy/emit-bexio-member-invoices.php'), 'clubunio_stage', 'contacts']);
        $process->mustRun();
        $sql = $process->getOutput();
        $this->assertStringContainsString("current_database()<>'clubunio_stage'", $sql);
        $this->assertStringContainsString("current_user<>'postgres'", $sql);
        $this->assertStringContainsString('FOREIGN KEY (tenant_id,work_item_id)', $sql);
        $this->assertStringContainsString('UNIQUE (tenant_id,id)', $sql);
        $this->assertStringContainsString('TO clubunio_stage_app', $sql);
        $this->assertStringNotContainsString('clubora.', $sql);
        $this->assertStringNotContainsString('legacy_prod', $sql);
        $this->assertStringNotContainsString('GRANT ALL', $sql);
        $this->assertStringNotContainsString('GRANT DELETE', $sql);
        $this->assertStringEndsWith("COMMIT;\n", $sql);
    }

    public function test_unreviewed_database_name_is_rejected_before_generating_sql(): void
    {
        $process = new Process([PHP_BINARY, base_path('deploy/emit-bexio-member-invoices.php'), 'clubunio_stage; DROP SCHEMA public']);
        $process->run();
        $this->assertSame(1, $process->getExitCode());
        $this->assertSame('', $process->getOutput());
    }

    public function test_combined_offline_sql_contains_both_journals_and_provider_ownership_constraints(): void
    {
        $process = new Process([PHP_BINARY, base_path('deploy/emit-bexio-member-invoices.php'), 'clubunio_dev', 'both']);
        $process->mustRun();
        $sql = $process->getOutput();
        $this->assertStringContainsString('bexio_contact_operations', $sql);
        $this->assertStringContainsString('bexio_invoice_import_cursors', $sql);
        $this->assertStringContainsString('bexio_invoice_import_runs', $sql);
        $this->assertStringContainsString('bexio_invoice_import_identity', $sql);
        $this->assertStringContainsString('FOREIGN KEY (tenant_id,invoice_id)', $sql);
        $this->assertStringContainsString('CHECK (NOT provider_owned OR invoice_id IS NOT NULL)', $sql);
        $this->assertStringContainsString('TO clubunio_dev_app', $sql);
        $this->assertStringNotContainsString('clubora.', $sql);
        $this->assertStringNotContainsString('legacy_prod', $sql);
        $this->assertStringNotContainsString('migration_audit', $sql);
    }
}
