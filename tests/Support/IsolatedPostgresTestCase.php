<?php
namespace Tests\Support;

use Illuminate\Support\Facades\{DB, Http};

/** Synthetic-only cluster, explicitly fenced away from every application database. */
abstract class IsolatedPostgresTestCase extends \Tests\TestCase
{
    public static function boot(?\Tests\TestCase $test = null)
    {
        if (getenv('CLUBUNIO_TEST_DB') !== '1') throw new \LogicException('Explicit PostgreSQL test opt-in required');
        $path = getenv('CLUBUNIO_ISOLATED_PG_CONFIG');
        if (!$path || !is_file($path)) throw new \LogicException('Private isolated QA connection required');
        $connection = json_decode(file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
        if (($connection['host'] ?? '') !== '127.0.0.1' || (int)($connection['port'] ?? 0) !== 16483
            || ($connection['database'] ?? '') !== 'db_acdf8d_dclubora' || ($connection['username'] ?? '') !== 'clubunio_qa') {
            throw new \LogicException('Isolated QA endpoint required');
        }
        $app = require dirname(__DIR__, 2).'/bootstrap/app.php';
        if ($test) $test->traitsUsedByTest = array_flip(class_uses_recursive($test::class));
        $app->afterBootstrapping(\Illuminate\Foundation\Bootstrap\LoadConfiguration::class, function () use ($connection) {
            config(['clubunio.connection' => $connection, 'database.connections.clubunio' => $connection,
                'clubunio.outbound_enabled' => false, 'mail.default' => 'array', 'queue.default' => 'sync']);
        });
        $app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
        $db = DB::connection('clubunio');
        $marker = $db->selectOne("SELECT current_database() AS db, inet_server_port() AS port, (SELECT id FROM public.clubunio_qa_marker) AS marker");
        if ($marker->db !== 'db_acdf8d_dclubora' || (int)$marker->port !== 16483 || $marker->marker !== 'acceptance-20261203') throw new \LogicException('Isolated cluster marker mismatch');
        Http::preventStrayRequests();
        return $app;
    }
}
