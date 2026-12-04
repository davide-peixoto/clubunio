<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    public function createApplication()
    {
        if (getenv('CLUBUNIO_ISOLATED_PG_CONFIG')) {
            if (getenv('CLUBUNIO_TEST_DB') !== '1') throw new \LogicException('Explicit PostgreSQL test opt-in required');
            return \Tests\Support\IsolatedPostgresTestCase::boot($this);
        }
        $app = parent::createApplication();
        // Legacy offline transport simulations explicitly opt in. No native/live
        // configuration is changed; MessageDeliveryGateTest exercises the lock.
        if ($app->environment('testing') && ! getenv('CLUBUNIO_TEST_DB')) {
            $app['config']->set('clubunio-message-delivery.enabled', true);
            $app['config']->set('clubunio-message-delivery.not_before', '1970-01-01T00:00:00Z');
        }
        return $app;
    }
}
