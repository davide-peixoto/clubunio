<?php

namespace App\ClubUnio\Database;

use Illuminate\Database\Connectors\PostgresConnector;
use PDO;
use PDOException;

class DevPostgresConnector extends PostgresConnector
{
    public function __construct(private readonly bool $enabled, private readonly string $url) {}

    public function eligible(array $config): bool
    {
        return $this->enabled
            && $this->url === 'https://dev.clubunio.ch'
            && ($config['name'] ?? '') === 'clubunio'
            && ($config['driver'] ?? '') === 'pgsql'
            && ($config['database'] ?? '') === 'clubunio_dev'
            && ($config['username'] ?? '') === 'clubunio_dev_app'
            && ($config['host'] ?? '') === 'clubunio.com;hostaddr=127.0.0.1'
            && (string) ($config['port'] ?? '') === '15432'
            && ($config['search_path'] ?? '') === 'clubunio'
            && ($config['sslmode'] ?? '') === 'verify-full'
            && ! empty($config['sslrootcert'])
            && empty($config['connect_via_database'])
            && empty($config['connect_via_port']);
    }

    public function connect(array $config)
    {
        if (! $this->eligible($config)) {
            return parent::connect($config);
        }

        // Startup defaults survive DISCARD ALL, unlike a later SET search_path.
        $config['server_options']['search_path'] = 'clubunio';
        unset($config['search_path'], $config['schema']);
        $config['application_name'] = 'clubunio-dev-reuse-v1';
        $config['_clubunio_dev_reset'] = true;
        $config['options'][PDO::ATTR_PERSISTENT] = $this->usesPersistentConnection();

        return parent::connect($config);
    }

    protected function usesPersistentConnection(): bool
    {
        // Queue/Artisan processes already reuse Laravel's connection within a job.
        return PHP_SAPI === 'fpm-fcgi';
    }

    public function createConnection($dsn, array $config, array $options)
    {
        $pdo = parent::createConnection($dsn, $config, $options);
        if (($config['_clubunio_dev_reset'] ?? false) && ($options[PDO::ATTR_PERSISTENT] ?? false)) {
            try {
                $this->resetSession($pdo);
            } catch (PDOException $error) {
                $state = (string) ($error->errorInfo[0] ?? $error->getCode());
                if (! str_starts_with($state, '08') && ! in_array($state, ['57P01', '57P02', '57P03'], true)
                    && ! $this->causedByLostConnection($error)) {
                    throw $error;
                }
                // Only connection checkout is retried, never a business write.
                $pdo = null;
                $pdo = parent::createConnection($dsn, $config, $options);
                $this->resetSession($pdo);
                $this->reportReconnect();
            }
        }

        return $pdo;
    }

    protected function reportReconnect(): void
    {
        logger()->warning('DEV PostgreSQL session replaced after connection loss during checkout');
    }

    protected function resetSession(PDO $pdo): void
    {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        // Fail closed if cleanup fails; never return another request's state.
        $pdo->exec('DISCARD ALL');
    }
}
