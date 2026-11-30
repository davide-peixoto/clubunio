<?php

namespace Tests\Feature;

use Symfony\Component\Process\Process;
use Tests\TestCase;

final class ClubRequirementsDdlTest extends TestCase
{
    public function test_dev_only_offline_compiler_includes_every_created_table_and_sequence(): void
    {
        $process = new Process([PHP_BINARY, base_path('deploy/emit-club-requirements.php'), 'clubunio_dev', 'representatives,chat,contributions,events,material,automatic-planning']);
        $process->mustRun();
        $sql = $process->getOutput();
        $this->assertStringContainsString("current_database()<>'clubunio_dev'", $sql);
        $this->assertStringContainsString("current_user<>'postgres'", $sql);
        $this->assertStringNotContainsString('clubora.', $sql);
        $this->assertStringNotContainsString('GRANT ALL', $sql);
        preg_match_all('/CREATE TABLE\s+(clubunio\.[a-z_]+)\s*\(([^;]*);/s', $sql, $tables, PREG_SET_ORDER);
        $this->assertGreaterThanOrEqual(13, count($tables));
        foreach ($tables as $table) {
            $this->assertStringContainsString('REVOKE ALL ON '.$table[1].' FROM clubunio_dev_app;', $sql);
            $this->assertMatchesRegularExpression('/GRANT [A-Z,]+ ON '.preg_quote($table[1], '/').' TO clubunio_dev_app;/', $sql);
            if (preg_match('/\bid\s+(?:bigserial|bigint\s+GENERATED)/i', $table[2])) {
                $this->assertStringContainsString($table[1].'_id_seq', $sql);
            }
        }
        $this->assertStringContainsString('GRANT SELECT,INSERT ON clubunio.team_material_events', $sql);
        $this->assertStringContainsString('GRANT SELECT,INSERT ON clubunio.chat_group_commands', $sql);
        $this->assertStringContainsString('clubunio.contribution_primary_teams_id_seq', $sql);
        $this->assertStringEndsWith("COMMIT;\n", $sql);
    }

    public function test_non_dev_and_unknown_or_duplicate_packages_emit_no_sql(): void
    {
        foreach ([['clubunio_stage', 'events'], ['clubunio_prod', 'events'], ['clubunio_dev', 'unknown'], ['clubunio_dev', 'events,events']] as $args) {
            $process = new Process([PHP_BINARY, base_path('deploy/emit-club-requirements.php'), ...$args]);
            $process->run();
            $this->assertSame(1, $process->getExitCode());
            $this->assertSame('', $process->getOutput());
        }
    }

    public function test_isolated_schema_only_qa_has_an_exact_separate_target_guard(): void
    {
        $process = new Process([PHP_BINARY, base_path('deploy/emit-club-requirements.php'), 'clubunio_requirements_qa_20261130', 'events']);
        $process->mustRun();
        $this->assertStringContainsString("current_database()<>'clubunio_requirements_qa_20261130'", $process->getOutput());
        $this->assertStringNotContainsString("current_database()<>'clubunio_dev'", $process->getOutput());
    }

    public function test_grant_hardening_probe_only_targets_existing_isolated_qa_and_rolls_back(): void
    {
        $process = new Process([PHP_BINARY, base_path('deploy/emit-club-requirements.php'), 'clubunio_requirements_qa_20261130_v2', 'chat,material,automatic-planning', '--verify-grants-only']);
        $process->mustRun();
        $sql = $process->getOutput();
        $this->assertStringContainsString('GRANT UPDATE,DELETE ON clubunio.team_material_events', $sql);
        $this->assertStringContainsString('REVOKE ALL ON clubunio.team_material_events FROM clubunio_dev_app', $sql);
        $this->assertStringNotContainsString('CREATE TABLE', $sql);
        $this->assertStringNotContainsString('INSERT INTO clubunio.migrations', $sql);
        $this->assertStringEndsWith("ROLLBACK;\n", $sql);
        $refused = new Process([PHP_BINARY, base_path('deploy/emit-club-requirements.php'), 'clubunio_dev', 'chat', '--verify-grants-only']);
        $refused->run();
        $this->assertSame(1, $refused->getExitCode());
        $this->assertSame('', $refused->getOutput());
    }
}
