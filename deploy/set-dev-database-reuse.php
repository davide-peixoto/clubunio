<?php

use App\ClubUnio\Database\DevPostgresConnector;
use App\Providers\DevDatabaseServiceProvider;

// DEV-only opt-in. Without a pinned --enable/--disable token this is read-only.
if (PHP_SAPI !== 'cli' || ! function_exists('posix_geteuid') || posix_geteuid() !== 0
    || gethostname() !== 'svs-pi-server') {
    throw new RuntimeException('Root on the DEV Pi required');
}
$root = realpath('/var/www/svs-laravel/current');
require $root.'/vendor/autoload.php';
$cache = realpath($root.'/bootstrap/cache/config.php');
$env = realpath($root.'/.env');
$before = file_get_contents($cache);
$environment = file_get_contents($env);
$config = require $cache;
$connector = new DevPostgresConnector(true, $config['app']['url'] ?? '');
if (! $connector->eligible(array_replace($config['clubunio']['connection'], ['name' => 'clubunio']))
    || ! in_array(DevDatabaseServiceProvider::class, $config['app']['providers'] ?? [], true)) {
    throw new RuntimeException('Reviewed DEV configuration/provider required');
}
$pin = hash('sha256', $before."\0".$environment);
$argument = $argv[1] ?? '';
if ($argument === '') {
    echo json_encode(['preflight' => $pin, 'enabled' => $config['clubunio-dev-database']['enabled'] ?? false]).PHP_EOL;
    exit;
}
if (! preg_match('/^--(enable|disable)=([a-f0-9]{64})$/D', $argument, $matches) || ! hash_equals($pin, $matches[2])) {
    throw new RuntimeException('Fresh preflight pin required');
}
$enabled = $matches[1] === 'enable';
$pattern = '/^[ \t]*(?:export[ \t]+)?CLUBUNIO_DEV_DATABASE_REUSE[ \t]*=[^\r\n]*(?:\r?\n|$)/m';
if (preg_match_all($pattern, $environment) > 1) {
    throw new RuntimeException('Duplicate DEV flag');
}
$line = 'CLUBUNIO_DEV_DATABASE_REUSE='.($enabled ? 'true' : 'false').PHP_EOL;
$updated = preg_match($pattern, $environment)
    ? preg_replace_callback($pattern, fn () => $line, $environment)
    : $environment.(str_ends_with($environment, "\n") ? '' : PHP_EOL).$line;
$config['clubunio-dev-database'] = ['enabled' => $enabled];
$newCache = "<?php\nreturn ".var_export($config, true).";\n";
umask(0077);
$backup = '/var/www/svs-laravel/shared/dev-database-reuse-'.gmdate('Ymd-His').'-'.bin2hex(random_bytes(3));
mkdir($backup, 0700);
file_put_contents($backup.'/config-before.php', $before);
file_put_contents($backup.'/env-before', $environment);
$replace = static function (string $path, string $contents, string $expected): void {
    if (! hash_equals(hash('sha256', $expected), hash_file('sha256', $path))) {
        throw new RuntimeException('Concurrent runtime change; stop');
    }
    $stat = stat($path);
    $temp = tempnam(dirname($path), '.dev-db-');
    try {
        if (file_put_contents($temp, $contents) !== strlen($contents)
            || ! chown($temp, $stat['uid']) || ! chgrp($temp, $stat['gid'])
            || ! chmod($temp, $stat['mode'] & 0777) || ! rename($temp, $path)) {
            throw new RuntimeException('Atomic DEV flag update failed');
        }
    } finally {
        if (is_file($temp)) {
            unlink($temp);
        }
    }
};
$replace($env, $updated, $environment);
$replace($cache, $newCache, $before);
echo json_encode(['enabled' => $enabled, 'private_backup' => $backup, 'database_migrations' => 0]).PHP_EOL;
