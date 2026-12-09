<?php

namespace Tests\Feature;

use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class ClubhouseExpansionMigrationEmitterTest extends TestCase
{
    public static function targets(): array { return [['clubunio_dev'], ['clubunio_stage']]; }

    #[DataProvider('targets')]
    public function test_only_reviewed_instance_owner_can_install_additive_tables(string $database): void
    {
        $process = new Process([PHP_BINARY, base_path('deploy/emit-clubhouse-expansion-migration.php'), $database]);
        $process->mustRun();
        $sql = $process->getOutput();
        $this->assertStringContainsString("current_database()<>'{$database}'", $sql);
        $this->assertStringContainsString("current_user<>'postgres'", $sql);
        foreach (['menu_imports', 'requests', 'notification_intents'] as $table) {
            $this->assertStringContainsString('CREATE TABLE clubunio.clubhouse_'.$table, $sql);
        }
        $this->assertStringContainsString('TO '.$database.'_app;', $sql);
        $this->assertStringNotContainsString('clubora.', $sql);
        $this->assertStringNotContainsString('GRANT ALL', $sql);
        $this->assertStringNotContainsString('GRANT CREATE', $sql);
        $this->assertStringContainsString('conkey', $sql);
        $this->assertStringContainsString('COMMIT;', $sql);
    }

    public function test_prod_is_not_a_release_target(): void
    {
        $process = new Process([PHP_BINARY, base_path('deploy/emit-clubhouse-expansion-migration.php'), 'clubunio_prod']);
        $process->run();
        $this->assertSame(1, $process->getExitCode());
        $this->assertSame('', $process->getOutput());
    }
}
