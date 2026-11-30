<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

class RepresentativeBillingActivationSmokeCliTest extends TestCase
{
    public function test_unapproved_release_root_fails_before_bootstrap_without_details(): void
    {
        $process = new Process([PHP_BINARY, dirname(__DIR__, 2).'/deploy/check-representative-billing-activation.php',
            dirname(__DIR__, 2)]);
        $process->setTimeout(10);
        $process->run();
        $this->assertSame(1, $process->getExitCode());
        $this->assertSame('', $process->getOutput());
        $this->assertSame('Billing activation smoke failed: arguments'.PHP_EOL, $process->getErrorOutput());
    }

    public function test_extra_arguments_fail_without_any_db_or_framework_bootstrap(): void
    {
        $process = new Process([PHP_BINARY, dirname(__DIR__, 2).'/deploy/check-representative-billing-activation.php',
            'unusable-root', 'unusable-argument']);
        $process->setTimeout(10);
        $process->run();
        $this->assertSame(1, $process->getExitCode());
        $this->assertSame('', $process->getOutput());
        $this->assertSame('Billing activation smoke failed: arguments'.PHP_EOL, $process->getErrorOutput());
    }
}
