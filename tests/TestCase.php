<?php

namespace Tests;

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use LogicException;

abstract class TestCase extends BaseTestCase
{
    public function createApplication(): Application
    {
        $app = parent::createApplication();
        $config = $app['config'];
        $sqlite = $config->get('database.connections.sqlite');
        if (! $app->environment('testing') || $config->get('database.default') !== 'sqlite'
            || ($sqlite['database'] ?? null) !== ':memory:' || ! empty($sqlite['url'])) {
            throw new LogicException('The test suite requires a testing application and an in-memory SQLite database.');
        }

        return $app;
    }
}
