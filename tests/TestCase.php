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
        return parent::createApplication();
    }
}
