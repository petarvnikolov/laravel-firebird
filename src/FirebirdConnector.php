<?php

namespace ITDK\Firebird;

use Illuminate\Database\Connectors\Connector;
use Illuminate\Database\Connectors\ConnectorInterface;
use InvalidArgumentException;
use RuntimeException;

use function array_key_exists;
use function config;
use function ibase_connect;
use function ibase_errmsg;
use function ibase_server_info;
use function implode;
use function in_array;
use function ini_set;
use function sprintf;
use function str_contains;

use const IBASE_SVC_IMPLEMENTATION;
use const IBASE_SVC_SERVER_VERSION;


class FirebirdConnector extends Connector implements ConnectorInterface
{
    /**
     * The major server versions officially supported by this driver.
     */
    protected const SUPPORTED_MAJOR_VERSIONS = [2, 3, 4];

    /**
     * Establish a database connection.
     *
     * @param  array  $config The specific connection's config from database.php
     * @return resource
     */
    public function connect(array $config)
    {
        $this->validateConfig($config);
        $this->setRuntimeConfig(); // No longer passes $config
        $connection = $this->establishRawConnection($config);
        $this->validateServer($connection);

        return $connection;
    }

    /**
     * Validate the database configuration array.
     *
     * @param  array  $config
     * @throws InvalidArgumentException
     */
    protected function validateConfig(array $config): void
    {
        // Password is required in the specific connection config, along with host and database.
        // Other options can fall back to the global firebird.php defaults.
        $requiredKeys = ['host', 'database', 'password'];

        foreach ($requiredKeys as $key) {
            // Use array_key_exists to allow for null or empty string values,
            // which might be valid for some configurations (e.g., null password).
            if (! array_key_exists($key, $config)) {
                throw new InvalidArgumentException("Database configuration is missing the required '$key' option.");
            }
        }
    }

    /**
     * Set any runtime-configurable INI settings from the global firebird.php config.
     */
    protected function setRuntimeConfig(): void
    {
        $options = [
            'ibase.timestampformat' => config('firebird.timestamp_format'),
            'ibase.dateformat' => config('firebird.date_format'),
            'ibase.timeformat' => config('firebird.time_format'),
        ];

        foreach ($options as $key => $value) {
            if ($value !== null) {
                ini_set($key, $value);
            }
        }
    }

    /**
     * Create the raw ibase connection resource.
     *
     * @param  array  $config
     * @return resource
     * @throws RuntimeException
     */
    protected function establishRawConnection(array $config)
    {
        $dsn = $config['host'];

        // Append the port to the host if it is configured.
        // The format is: hostname/port:database_path
        if (! empty($config['port'])) {
            $dsn .= '/' . $config['port'];
        }

        $dsn .= ':' . $config['database'];

        // Establish the connection, falling back to the global defaults from
        // config/firebird.php for any non-mandatory options.
        $connection = @ibase_connect(
            $dsn,
            $config['username'] ?? config('firebird.default_username'),
            $config['password'], // This is mandatory and comes directly from the connection config.
            $config['charset'] ?? config('firebird.default_charset'),
            $config['buffers'] ?? config('firebird.buffers'),
            $config['dialect'] ?? config('firebird.default_dialect'),
            $config['role'] ?? config('firebird.default_role')
        );

        if ($connection === false) {
            $error = ibase_errmsg();
            throw new RuntimeException("Firebird connection failed: $error");
        }

        return $connection;
    }

    /**
     * Run checks on the live connection to ensure it's a valid and supported Firebird server.
     *
     * @param  resource  $connection
     * @throws RuntimeException
     */
    protected function validateServer($connection): void
    {
        $implementation = ibase_server_info($connection, IBASE_SVC_IMPLEMENTATION);
        if (!str_contains($implementation, 'Firebird')) {
            throw new RuntimeException('The connected database server does not appear to be a Firebird server.');
        }

        $serverVersionString = ibase_server_info($connection, IBASE_SVC_SERVER_VERSION);
        $serverMajorVersion = (int) $serverVersionString;

        if (! in_array($serverMajorVersion, self::SUPPORTED_MAJOR_VERSIONS)) {
            throw new RuntimeException(
                sprintf(
                    'Firebird server version %s (major: %d) is not supported. Supported major versions are: %s.',
                    $serverVersionString,
                    $serverMajorVersion,
                    implode(', ', self::SUPPORTED_MAJOR_VERSIONS)
                )
            );
        }
    }
}
