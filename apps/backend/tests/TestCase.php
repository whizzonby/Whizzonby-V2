<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Fail loudly if a test would ever reach a non-test database.
        if (config('database.connections.pgsql.database') !== 'whizzonby_test' && config('database.default') === 'pgsql') {
            throw new \RuntimeException('Refusing to run tests against a non-test database.');
        }
    }
}
