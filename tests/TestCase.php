<?php

namespace Tests;

use Orchestra\Testbench\TestCase as BaseTestCase;
use PetarNikolov\Firebird\FirebirdServiceProvider;
use Dotenv\Dotenv;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        if (file_exists(dirname(__DIR__).'/.env')) {
            Dotenv::createImmutable(dirname(__DIR__))->load();
        }
    }

    protected function getPackageProviders($app): array
    {
        return [
            FirebirdServiceProvider::class,
        ];
    }

    protected function getEnvironmentSetUp($app): void
    {
        $app['config']->set('firebird', require __DIR__ . '/../config/firebird.php');

        $app['config']->set('database.default', 'firebird');
        $app['config']->set('database.connections.firebird', [
            'driver' => 'firebird',
            'host' => env('host'),
            'port' => env('port'),
            'database' => env('database'),
            'username' => env('username'),
            'password' => env('password'),
            'charset' => env('charset'),
            'dialect' => env('dialect'),
            'role' => env('role'),
        ]);
    }

    protected function defineEnvironment($app): void
    {
        $app->loadEnvironmentFrom('.env.testing');
    }
}