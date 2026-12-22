<?php

namespace Tests;

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    /**
     * Stops before any test touches a database other than the in-memory SQLite one from phpunit.xml.
     *
     * A cached config (php artisan config:cache) ignores phpunit.xml, so RefreshDatabase would
     * otherwise wipe the real MySQL data. This check runs before RefreshDatabase does.
     */
    public function createApplication(): Application
    {
        $app = parent::createApplication();
        $connection = $app['config']->get('database.default');

        if ($connection !== 'sqlite' || $app['config']->get("database.connections.{$connection}.database") !== ':memory:') {
            throw new RuntimeException('Tests may only use the in-memory SQLite database. Run "php artisan config:clear", then run the tests again.');
        }

        return $app;
    }
}
