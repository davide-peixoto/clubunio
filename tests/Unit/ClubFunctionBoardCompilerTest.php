<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

class ClubFunctionBoardCompilerTest extends TestCase
{
    private function compile(array $rows, string $mode = 'preview', ?string $hash = null): Process
    {
        $path = tempnam(sys_get_temp_dir(), 'board-fixture-');
        file_put_contents($path, json_encode($rows, JSON_THROW_ON_ERROR));
        try {
            $process = new Process([PHP_BINARY, dirname(__DIR__, 2).'/deploy/emit-club-function-board.php',
                'clubunio_dev', $mode, $path, $hash ?? hash_file('sha256', $path), 'sv-sissach', 'fixture@example.test']);
            $process->run();

            return $process;
        } finally {
            unlink($path);
        }
    }

    public function test_same_label_does_not_merge_different_legacy_flags(): void
    {
        $process = $this->compile([
            ['FunktionsID' => 4, 'Bezeichnung' => 'Office', 'Vorstand' => 'J'],
            ['FunktionsID' => 24, 'Bezeichnung' => 'Office', 'Vorstand' => 'N'],
        ]);
        $this->assertTrue($process->isSuccessful(), $process->getErrorOutput());
        $sql = $process->getOutput();
        $this->assertStringContainsString('"legacy_id":4,"name":"Office","is_board":true', $sql);
        $this->assertStringContainsString('"legacy_id":24,"name":"Office","is_board":false', $sql);
        $this->assertStringContainsString('WHERE tenant_id=tenant AND legacy_id=item.legacy_id FOR UPDATE', $sql);
        $this->assertStringContainsString('Board flags already imported; preserve manual changes', $sql);
        $this->assertStringContainsString('clubunio.object_changes', $sql);
        $this->assertStringEndsWith("ROLLBACK;\n", str_replace("\r\n", "\n", $sql));
        $this->assertStringNotContainsString('legacy_prod.', $sql);
    }

    public function test_wrong_source_hash_is_rejected(): void
    {
        $this->assertFalse($this->compile([['FunktionsID' => 1, 'Bezeichnung' => 'Fixture', 'Vorstand' => 'J']], hash: str_repeat('0', 64))->isSuccessful());
    }

    public function test_duplicate_identity_and_unknown_flag_are_rejected(): void
    {
        $row = ['FunktionsID' => 1, 'Bezeichnung' => 'Fixture', 'Vorstand' => 'J'];
        $this->assertFalse($this->compile([$row, $row])->isSuccessful());
        $this->assertFalse($this->compile([array_replace($row, ['Vorstand' => null])])->isSuccessful());
        $this->assertFalse($this->compile([array_replace($row, ['Bezeichnung' => '$board$'])])->isSuccessful());
        $this->assertFalse($this->compile([array_replace($row, ['Bezeichnung' => '$payload$'])])->isSuccessful());
    }

    public function test_schema_sql_is_guarded_and_additive_for_every_environment(): void
    {
        foreach (['dev', 'stage', 'prod'] as $environment) {
            $process = new Process([PHP_BINARY, dirname(__DIR__, 2).'/deploy/emit-club-function-board.php', 'clubunio_'.$environment, 'schema']);
            $process->mustRun();
            $sql = $process->getOutput();
            $this->assertStringContainsString("current_database()<>'clubunio_$environment'", $sql);
            $this->assertStringContainsString("current_user<>'postgres'", $sql);
            $this->assertStringContainsString('ADD COLUMN is_board boolean NOT NULL DEFAULT false', $sql);
            $this->assertStringNotContainsString('DROP ', $sql);
        }
    }
}
