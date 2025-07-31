<?php

namespace ITDK\Firebird;

use Illuminate\Database\DatabaseManager;
use Illuminate\Support\ServiceProvider;

class FirebirdServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Make the package's default options available under the 'firebird' config key.
        $this->mergeConfigFrom(
            __DIR__.'/../config/firebird.php', 'firebird'
        );

        // Register the driver factory with the DatabaseManager.
        $this->app->resolving('db', function (DatabaseManager $db) {
            $db->extend('firebird', function (array $config, string $name) {
                $config['name'] = $name;

                // The Connector will handle merging global defaults with this specific connection's config.
                $connector = new FirebirdConnector();
                $connection = $connector->connect($config);

                return new FirebirdConnection($connection, $config['database'], $config['prefix'] ?? '', $config);
            });
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Make the dedicated configuration file publishable.
        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__.'/../config/firebird.php' => config_path('firebird.php'),
            ], 'firebird-config');
        }
    }
}
