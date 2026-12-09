<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

/** Keep theme navigation security cases in the mandatory full offline suite. */
class KeycloakRegistrationReturnScriptTest extends TestCase
{
    public function test_only_reviewed_queryless_info_links_can_return_to_clubunio(): void
    {
        $process = new Process(['node', 'tools/test-keycloak-registration-return.js'], dirname(__DIR__, 2));
        $process->setTimeout(20)->run();
        $this->assertTrue($process->isSuccessful(), $process->getErrorOutput());
        $result = json_decode($process->getOutput(), true, 16, JSON_THROW_ON_ERROR);
        $this->assertSame(['checks'=>15,'passed'=>true,'live_requests'=>0], $result);
    }
}
