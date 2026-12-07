<?php

namespace Tests\Unit;

use Symfony\Component\Process\Process;
use Tests\TestCase;

class ExpenseOpenAiProbeGuardTest extends TestCase
{
    public function test_probe_rejects_missing_opt_in_and_non_dev_root_before_boot_or_provider_access(): void
    {
        foreach ([['0','/var/www/svs-laravel/current'],['1','/home/runcloud/webapps/ClubUnioProd'],['1','/home/runcloud/webapps/ClubUnioStage']] as [$flag,$root]) {
            $process = new Process([PHP_BINARY,base_path('tools/expense-openai-native-probe.php'),$root,'1','1','11111111-2222-4333-8444-555555555555'],base_path(),['CLUBUNIO_EXPENSE_SYNTHETIC_OPENAI'=>$flag]);
            $process->run();
            $this->assertSame(2,$process->getExitCode());
            $this->assertSame('',$process->getOutput());
            $this->assertSame('',$process->getErrorOutput());
        }
    }
}
