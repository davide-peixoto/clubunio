<?php

declare(strict_types=1);

use Composer\Autoload\ClassLoader;
use Illuminate\Foundation\Application;
use Illuminate\Http\Request;

$root = dirname(__DIR__, 2);
$requestHost = $_SERVER['HTTP_HOST'] ?? '';
if (PHP_SAPI !== 'cli' && $requestHost !== 'dev.clubunio.ch') {
    http_response_code(404);
    exit;
}

require $root.'/vendor/autoload.php';
$loader = new ClassLoader;
$loader->setPsr4('App\\', $root.'/app/');
$loader->register(prepend: true);
$app = Application::configure(basePath: $root)
    ->withRouting(api: $root.'/routes/clubunio-website-embeds.php')
    ->withMiddleware()
    ->withExceptions()
    ->create();
$app->useLangPath($root.'/lang');

$app->booting(function (Application $app): void {
    $config = json_decode(file_get_contents('/etc/clubunio-website-pilot/runtime.json'), true, flags: JSON_THROW_ON_ERROR);
    $app['config']->set([
        'app.debug' => false,
        'app.env' => 'development',
        'app.key' => $config['app_key'],
        'app.url' => 'https://dev.clubunio.ch',
        'cache.default' => 'file',
        'cors.paths' => [],
        'database.default' => 'clubunio',
        'database.connections.clubunio' => [
            'driver' => 'pgsql', 'host' => '127.0.0.1', 'port' => 15492,
            'database' => 'clubunio_website_pilot', 'username' => 'clubunio_website_reader',
            'password' => $config['reader_password'], 'charset' => 'utf8',
        ],
        'session.driver' => 'array',
        'view.compiled' => $app->storagePath('framework/views'),
        'clubunio-website-embeds.enabled' => true,
        'clubunio-website-embeds.publications' => require __DIR__.'/publications.php',
    ]);
});

$app->handleRequest(Request::capture());
