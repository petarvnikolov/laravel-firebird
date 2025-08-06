<?php

namespace PetarNikolov\Firebird;

use Illuminate\Database\Connectors\Connector;
use Illuminate\Database\Connectors\ConnectorInterface;
use InvalidArgumentException;
use RuntimeException;

use function array_key_exists;
use function array_merge;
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
     *
     * @var int[]
     */
    protected const SUPPORTED_MAJOR_VERSIONS = [2, 3, 4];

    /**
     * Create a new database connection from the configuration array.
     *
     * @param array $config The connection configuration array containing host, database, credentials and other options
     * @return resource The established database connection resource
     * @throws InvalidArgumentException When required config options are missing
     * @throws RuntimeException When connection fails or the server is not supported
     */
    public function connect(array $config)
    {
        // Merge the global defaults with the specific connection's config.
        $config = $this->mergeDefaults($config);

        $this->validateConfig($config);
        $this->setRuntimeConfig();
        $connection = $this->establishRawConnection($config);
        $this->validateServer($config);

        return $connection;
    }

    /**
     * Merge the global default options with the connection-specific options.
     *
     * @param  array  $config
     * @return array
     */
    protected function mergeDefaults(array $config): array
    {
        $defaults = config('firebird', []);

        $mapping = [
            'default_username' => 'username',
            'default_password' => 'password',
            'default_charset' => 'charset',
            'default_prefix' => 'prefix',
            'default_buffers' => 'buffers',
            'default_dialect' => 'dialect',
            'default_role' => 'role',
        ];

        foreach ($mapping as $defaultKey => $finalKey) {
            if (isset($defaults[$defaultKey])) {
                $defaults[$finalKey] = $defaults[$defaultKey];
            }

            unset($defaults[$defaultKey]);
        }

        unset($defaults['timestamp_format'], $defaults['date_format'], $defaults['time_format']);

        return array_merge($defaults, $config);
    }

    /**
     * Validate the database configuration array.
     *
     * @param array $config
     * @throws RuntimeException
     */
    protected function validateConfig(array $config): void
    {
        $requiredKeys = ['host', 'database', 'password'];

        foreach ($requiredKeys as $key) {
            if (!array_key_exists($key, $config)) {
                throw new RuntimeException("Database configuration is missing the required '$key' option.");
            }
        }
    }

    /**
     * Set any runtime-configurable INI settings from the global firebird.php config.
     *
     * @return void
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
     * Create the raw ibase connection resource from the final merged config.
     *
     * @param  array  $config
     * @return resource
     * @throws RuntimeException
     */
    protected function establishRawConnection(array $config)
    {
        $dsn = $config['host'] . (!empty($config['port']) ? '/' . $config['port'] : '') . ':' . $config['database'];

        $connection = @ibase_connect(
            $dsn,
            $config['username'],
            $config['password'],
            $config['charset'],
            $config['buffers'],
            $config['dialect'],
            $config['role']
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
     * @param  array  $config
     * @throws RuntimeException
     */
    protected function validateServer(array $config): void
    {
        $connection = ibase_service_attach($config['host'] . (!empty($config['port']) ? '/' . $config['port'] : ''), $config['username'], $config['password']);

        $implementation = ibase_server_info($connection, IBASE_SVC_IMPLEMENTATION);
        if (!str_contains($implementation, 'Firebird')) {
            throw new RuntimeException('The connected database server does not appear to be a Firebird server.');
        }

        $serverVersionString = ibase_server_info($connection, IBASE_SVC_SERVER_VERSION);
        $serverMajorVersion = 0;

        if (preg_match('/Firebird\s+(\d+)\./', $serverVersionString, $matches)) {
            $serverMajorVersion = (int) $matches[1];
        }

        elseif (preg_match('/(\d+)\.\d+\.\d+/', $serverVersionString, $matches)) {
            $serverMajorVersion = (int) $matches[1];
        }

        if ($serverMajorVersion === 0) {
            throw new RuntimeException('Could not determine the Firebird server major version from: ' . $serverVersionString);
        }

        if (!in_array($serverMajorVersion, self::SUPPORTED_MAJOR_VERSIONS)) {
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
