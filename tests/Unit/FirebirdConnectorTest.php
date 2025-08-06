<?php
/** @noinspection LaravelFunctionsInspection */

namespace Tests\Unit;

use PetarNikolov\Firebird\FirebirdConnector;
use RuntimeException;
use Tests\TestCase;

class FirebirdConnectorTest extends TestCase
{
    private FirebirdConnector $connector;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('database.default', 'firebird');
        config()->set('database.connections.firebird', [
            'driver' => 'firebird',
            'host' => env('DB_HOST', 'localhost'),
            'port' => env('DB_PORT', '3050'),
            'database' => env('DB_DATABASE', '/tmp/test.fdb'),
            'username' => env('DB_USERNAME', 'SYSDBA'),
            'password' => env('DB_PASSWORD', 'masterkey'),
            'charset' => env('DB_CHARSET', 'UTF8')
        ]);

        $this->connector = new FirebirdConnector();

        if (!extension_loaded('interbase')) {
            $this->markTestSkipped('Firebird extension not available');
        }
    }

    public function test_can_connect_with_env_config()
    {
        try {
            $connection = $this->connector->connect(config('database.connections.firebird'));
            $this->assertIsResource($connection);

            if (is_resource($connection)) {
                ibase_close($connection);
            }
        } catch (\Exception $e) {
            $this->markTestSkipped('Firebird server not available: ' . $e->getMessage());
        }
    }

    public function test_can_connect_with_minimal_config_using_defaults()
    {
        $minimalConfig = [
            'host' => env('DB_HOST', 'localhost'),
            'database' => env('DB_DATABASE', '/tmp/test.fdb'),
            'password' => env('DB_PASSWORD', 'masterkey'),
        ];

        try {
            $connection = $this->connector->connect($minimalConfig);
            $this->assertIsResource($connection);

            if (is_resource($connection)) {
                ibase_close($connection);
            }
        } catch (\Exception $e) {
            $this->markTestSkipped('Firebird server not available: ' . $e->getMessage());
        }
    }

    public function test_connect_throws_exception_for_missing_host()
    {
        $config = [
            'database' => '/tmp/test.fdb',
            'password' => 'masterkey',
        ];

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage("Database configuration is missing the required 'host' option.");

        $this->connector->connect($config);
    }

    public function test_connect_throws_exception_for_missing_database()
    {
        $config = [
            'host' => 'localhost',
            'password' => 'masterkey',
        ];

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage("Database configuration is missing the required 'database' option.");

        $this->connector->connect($config);
    }

    public function test_connect_throws_exception_for_missing_password()
    {
        $config = [
            'host' => 'localhost',
            'database' => '/tmp/test.fdb',
        ];

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage("Database configuration is missing the required 'password' option.");

        $this->connector->connect($config);
    }
}