<?php

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

final class KeycloakExecuteActionsEmailTest extends TestCase
{
    public static function languages(): array
    {
        return [['de'], ['en']];
    }

    #[DataProvider('languages')]
    public function test_only_action_bodies_are_overridden_with_the_supported_placeholders(string $language): void
    {
        $path = dirname(__DIR__, 2).'/deploy/keycloak/themes/clubunio/email/messages/messages_'.$language.'.properties';
        $properties = [];
        foreach (file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
            if (str_starts_with($line, '#')) continue;
            [$key, $value] = explode('=', $line, 2);
            $this->assertArrayNotHasKey($key, $properties, 'Duplicate Java property');
            $properties[$key] = $value;
        }
        $this->assertSame(['clubunioEmailAttribution', 'executeActionsBody', 'executeActionsBodyHtml'], array_keys($properties));
        $this->assertSame('Powered by ClubUnio', $properties['clubunioEmailAttribution']);
        foreach (['executeActionsBody', 'executeActionsBodyHtml'] as $key) {
            preg_match_all('/\{([^{}]+)\}/', $properties[$key], $matches);
            $this->assertSame(['2', '3', '0', '4'], $matches[1]);
            $this->assertStringNotContainsString('https://', $properties[$key], 'No hard-coded download or login links');
            $this->assertStringNotContainsString('http://', $properties[$key]);
        }
        $body = $properties['executeActionsBody'];
        $this->assertStringContainsString($language === 'de' ? 'Falls du eine Mitgliedschaft beantragt hast' : 'If you submitted a membership application', $body);
        $this->assertStringContainsString($language === 'de' ? 'erteilt keine Mitgliederrechte' : 'does not confirm admission or grant member rights', $body);
        $this->assertStringContainsString($language === 'de' ? 'zentrale ClubUnio-Anmeldung' : 'central ClubUnio sign-in', $body);
    }

    public function test_real_java_properties_and_message_format_render_both_email_variants(): void
    {
        $java = (new ExecutableFinder)->find('java');
        if ($java === null) {
            $this->markTestSkipped('Java 17+ is required for the native Keycloak message-format contract check.');
        }
        $root = dirname(__DIR__, 2);
        $process = new Process([$java, $root.'/tests/Fixtures/KeycloakEmailMessagesCheck.java', $root]);
        $process->setTimeout(30);
        $process->run();
        $this->assertSame(0, $process->getExitCode(), $process->getErrorOutput().$process->getOutput());
        $this->assertStringContainsString('de: Properties decoding, MessageFormat arguments and HTML/plaintext parity OK', $process->getOutput());
        $this->assertStringContainsString('en: Properties decoding, MessageFormat arguments and HTML/plaintext parity OK', $process->getOutput());
    }
}
