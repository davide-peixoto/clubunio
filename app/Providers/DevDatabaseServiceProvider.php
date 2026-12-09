<?php

namespace App\Providers;

use App\ClubUnio\Database\DevPostgresConnector;
use Illuminate\Support\ServiceProvider;

class DevDatabaseServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind('db.connector.pgsql', fn ($app) => new DevPostgresConnector(
            (bool) $app['config']->get('clubunio-dev-database.enabled', false),
            (string) $app['config']->get('app.url', ''),
        ));
    }
}
