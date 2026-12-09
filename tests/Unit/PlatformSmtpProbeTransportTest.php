<?php

namespace Tests\Unit;

use App\ClubUnio\Services\PlatformSmtpProbeTransport;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Mailer\Transport\Smtp\Stream\AbstractStream;

class PlatformSmtpProbeTransportTest extends TestCase
{
    private function stream(array $responses): AbstractStream
    {
        return new class($responses) extends AbstractStream {
            public array $commands=[];
            public function __construct(private array $responses) {}
            public function initialize(): void {}
            public function setHost(string $host): static {return $this;}
            public function setPort(int $port): static {return $this;}
            public function disableTls(): static {return $this;}
            public function isTLS(): bool {return true;}
            public function write(string $bytes,bool $debug=true): void {$this->commands[]=$bytes;}
            public function readLine(): string {return array_shift($this->responses)??'';}
            protected function getReadConnectionDescription(): string {return 'synthetic memory stream';}
        };
    }

    public function test_probe_authenticates_over_tls_without_any_message_command(): void
    {
        $stream=$this->stream(["220 synthetic\r\n","250-synthetic\r\n","250 AUTH PLAIN\r\n","235 authenticated\r\n","221 bye\r\n"]);
        $transport=new PlatformSmtpProbeTransport('smtp.example.org',465,true,null,null,$stream);
        $transport->setUsername('synthetic')->setPassword('synthetic-password')->setRequireTls(true);
        $transport->verifyAuthentication();$transport->stop();
        $commands=implode('',$stream->commands);
        $this->assertStringContainsString('AUTH PLAIN ',$commands);$this->assertStringContainsString('QUIT',$commands);
        foreach (['MAIL FROM','RCPT TO','DATA'] as $forbidden) $this->assertStringNotContainsString($forbidden,$commands);
    }

    public function test_successful_tls_without_auth_capability_is_not_a_pass(): void
    {
        $stream=$this->stream(["220 synthetic\r\n","250-synthetic\r\n","250 SIZE 10000\r\n","221 bye\r\n"]);
        $transport=new PlatformSmtpProbeTransport('smtp.example.org',465,true,null,null,$stream);
        $transport->setUsername('synthetic')->setPassword('synthetic-password')->setRequireTls(true);
        $this->expectException(\RuntimeException::class);
        try {$transport->verifyAuthentication();} finally {$transport->stop();}
    }
}
