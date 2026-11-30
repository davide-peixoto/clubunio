<?php

namespace Tests\Unit;

use App\ClubUnio\Database\DevPostgresConnector;
use PDO;
use PHPUnit\Framework\TestCase;

class DevPostgresConnectorTest extends TestCase
{
    private function config(): array
    {
        return ['name' => 'clubunio', 'driver' => 'pgsql', 'database' => 'clubunio_dev',
            'username' => 'clubunio_dev_app', 'password' => 'synthetic',
            'host' => 'clubunio.com;hostaddr=127.0.0.1', 'port' => 15432,
            'search_path' => 'clubunio', 'sslmode' => 'verify-full', 'sslrootcert' => '/private/ca.pem',
            'options' => [PDO::ATTR_EMULATE_PREPARES => false]];
    }

    public function test_only_exact_opted_in_dev_connection_is_eligible(): void
    {
        $connector = new DevPostgresConnector(true, 'https://dev.clubunio.ch');
        $this->assertTrue($connector->eligible($this->config()));
        $this->assertFalse((new DevPostgresConnector(false, 'https://dev.clubunio.ch'))->eligible($this->config()));
        foreach (['https://stage.clubunio.com', 'https://clubunio.com', 'http://dev.clubunio.ch'] as $url) {
            $this->assertFalse((new DevPostgresConnector(true, $url))->eligible($this->config()));
        }
        foreach (['name' => 'import', 'driver' => 'sqlite', 'database' => 'clubunio_stage',
            'username' => 'root', 'host' => '127.0.0.1', 'port' => 5432, 'search_path' => 'public',
            'sslmode' => 'require', 'sslrootcert' => '', 'connect_via_database' => 'clubunio_prod',
            'connect_via_port' => 5432] as $key => $value) {
            $this->assertFalse($connector->eligible(array_replace($this->config(), [$key => $value])), $key);
        }
    }

    public function test_startup_schema_avoids_set_and_preserves_native_binding_and_tls(): void
    {
        $connector = new class(true, 'https://dev.clubunio.ch') extends DevPostgresConnector
        {
            public array $captured;

            protected function usesPersistentConnection(): bool
            {
                return true;
            }

            public function createConnection($dsn, array $config, array $options)
            {
                $this->captured = compact('dsn', 'config', 'options');

                return new class extends PDO
                {
                    public function __construct() {}
                };
            }
        };
        $connector->connect($this->config());
        $this->assertStringContainsString("options='-c search_path=clubunio'", $connector->captured['dsn']);
        $this->assertStringContainsString('sslmode=verify-full', $connector->captured['dsn']);
        $this->assertStringContainsString('sslrootcert=/private/ca.pem', $connector->captured['dsn']);
        $this->assertArrayNotHasKey('search_path', $connector->captured['config']);
        $this->assertTrue($connector->captured['options'][PDO::ATTR_PERSISTENT]);
        $this->assertFalse($connector->captured['options'][PDO::ATTR_EMULATE_PREPARES]);
    }

    public function test_reset_rolls_back_before_discard_and_propagates_failure(): void
    {
        $connector = new class(true, 'https://dev.clubunio.ch') extends DevPostgresConnector
        {
            public function reset(PDO $pdo): void
            {
                $this->resetSession($pdo);
            }
        };
        $pdo = $this->createMock(PDO::class);
        $pdo->method('inTransaction')->willReturn(true);
        $rolledBack = false;
        $pdo->expects($this->once())->method('rollBack')->willReturnCallback(function () use (&$rolledBack) {
            $rolledBack = true;

            return true;
        });
        $pdo->expects($this->once())->method('exec')->with('DISCARD ALL')->willReturnCallback(function () use (&$rolledBack) {
            $this->assertTrue($rolledBack);
            throw new \PDOException('Synthetic reset failure');
        });
        $this->expectException(\PDOException::class);
        $connector->reset($pdo);
    }

    public function test_non_transactional_session_is_also_reset(): void
    {
        $connector = new class(true, 'https://dev.clubunio.ch') extends DevPostgresConnector
        {
            public function reset(PDO $pdo): void
            {
                $this->resetSession($pdo);
            }
        };
        $pdo = $this->createMock(PDO::class);
        $pdo->method('inTransaction')->willReturn(false);
        $pdo->expects($this->never())->method('rollBack');
        $pdo->expects($this->once())->method('exec')->with('DISCARD ALL')->willReturn(0);
        $connector->reset($pdo);
    }

    public function test_cli_does_not_keep_persistent_connections(): void
    {
        $connector = new class(true, 'https://dev.clubunio.ch') extends DevPostgresConnector
        {
            public function persistent(): bool
            {
                return $this->usesPersistentConnection();
            }
        };
        $this->assertFalse($connector->persistent());
    }

    public function test_disabled_connector_preserves_existing_native_configuration(): void
    {
        $connector = new class(false, 'https://dev.clubunio.ch') extends DevPostgresConnector
        {
            public array $captured;

            public function createConnection($dsn, array $config, array $options)
            {
                $this->captured = compact('dsn', 'config', 'options');

                return new class extends PDO
                {
                    public function __construct() {}
                };
            }
        };
        $config = $this->config();
        unset($config['search_path']);
        $connector->connect($config);
        $this->assertSame($config, $connector->captured['config']);
        $this->assertArrayNotHasKey(PDO::ATTR_PERSISTENT, $connector->captured['options']);
        $this->assertStringNotContainsString('clubunio-dev-reuse-v1', $connector->captured['dsn']);
    }

    public function test_lost_checkout_is_retried_once_before_returning_connection(): void
    {
        $first = $this->createMock(PDO::class);
        $second = $this->createMock(PDO::class);
        $error = new \PDOException('Synthetic disconnected session');
        $error->errorInfo = ['08006'];
        $first->method('inTransaction')->willReturn(false);
        $first->expects($this->once())->method('exec')->with('DISCARD ALL')->willThrowException($error);
        $second->method('inTransaction')->willReturn(false);
        $second->expects($this->once())->method('exec')->with('DISCARD ALL')->willReturn(0);
        $connector = new class(true, 'https://dev.clubunio.ch') extends DevPostgresConnector
        {
            public array $connections = [];

            public int $reports = 0;

            protected function createPdoConnection($dsn, $username, #[\SensitiveParameter] $password, $options)
            {
                return array_shift($this->connections);
            }

            protected function reportReconnect(): void
            {
                $this->reports++;
            }
        };
        $connector->connections = [$first, $second];
        $this->assertSame($second, $connector->createConnection('synthetic', ['_clubunio_dev_reset' => true], [PDO::ATTR_PERSISTENT => true]));
        $this->assertSame([], $connector->connections);
        $this->assertSame(1, $connector->reports);
    }
}
