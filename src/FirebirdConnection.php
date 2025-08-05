<?php

namespace ITDK\Firebird;

use Exception;
use Generator;
use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use InvalidArgumentException;
use ITDK\Firebird\Query\FirebirdQueryBuilder;
use ITDK\Firebird\Query\Grammars\FirebirdQueryGrammar;
use ITDK\Firebird\Query\Processors\FirebirdProcessor;
use ITDK\Firebird\Schema\FirebirdSchemaBuilder;
use ITDK\Firebird\Schema\Grammars\FirebirdSchemaGrammar;
use RuntimeException;
use Throwable;

use function fwrite;
use function ibase_affected_rows;
use function ibase_blob_close;
use function ibase_blob_create;
use function ibase_blob_get;
use function ibase_blob_import;
use function ibase_blob_info;
use function ibase_blob_open;
use function ibase_close;
use function ibase_commit;
use function ibase_errmsg;
use function ibase_execute;
use function ibase_fetch_assoc;
use function ibase_free_result;
use function ibase_prepare;
use function ibase_query;
use function ibase_rollback;
use function ibase_server_info;
use function ibase_trans;
use function is_resource;
use function strtoupper;

use const IBASE_FETCH_BLOBS;
use const IBASE_SVC_SERVER_VERSION;

/**
 * Class FirebirdConnection
 *
 * Represents a custom database connection implementation for Firebird.
 */
class FirebirdConnection extends Connection
{
    /**
     * The active Firebird connection resource.
     *
     * @var resource
     */
    protected $pdo;

    /**
     * The active Firebird transaction resource.
     *
     * @var resource|null
     */
    protected $transaction;

    /**
     * Defines the default size, in bytes, for data chunks to be processed.
     */
    private const DEFAULT_CHUNK_SIZE = 8192;

    /**
     * Create a new database connection instance.
     *
     * @param  resource  $ibase_connection
     * @param  string  $database
     * @param  string  $tablePrefix
     * @param  array  $config
     * @noinspection PhpMissingParentConstructorInspection
     */
    public function __construct($ibase_connection, $database = '', $tablePrefix = '', array $config = [])
    {
        $this->pdo = $ibase_connection;
        $this->database = $database;
        $this->tablePrefix = $tablePrefix;
        $this->config = $config;

        $this->useDefaultQueryGrammar();
        $this->useDefaultSchemaGrammar();
        $this->useDefaultPostProcessor();
    }

    /**
     * Get the default query grammar.
     *
     * @return FirebirdQueryGrammar
     */
    protected function getDefaultQueryGrammar(): FirebirdQueryGrammar
    {
        return new FirebirdQueryGrammar($this);
    }

    /**
     * Get the default schema grammar.
     *
     * @return FirebirdSchemaGrammar
     */
    protected function getDefaultSchemaGrammar(): FirebirdSchemaGrammar
    {
        return new FirebirdSchemaGrammar($this);
    }

    /**
     * Get the default post-processor.
     *
     * @return FirebirdProcessor
     */
    protected function getDefaultPostProcessor(): FirebirdProcessor
    {
        return new FirebirdProcessor();
    }

    /**
     * Get the schema builder for Firebird.
     *
     * @return FirebirdSchemaBuilder
     */
    public function getSchemaBuilder(): FirebirdSchemaBuilder
    {
        if (is_null($this->schemaGrammar)) {
            $this->useDefaultSchemaGrammar();
        }

        return new FirebirdSchemaBuilder($this);
    }

    /**
     * Get a new query builder instance.
     *
     * @return FirebirdQueryBuilder
     */
    public function query(): FirebirdQueryBuilder
    {
        return new FirebirdQueryBuilder(
            $this, $this->getQueryGrammar(), $this->getPostProcessor()
        );
    }

    /**
     * Run a select statement and return results as an array of objects.
     *
     * @param  string  $query
     * @param  array  $bindings
     * @param  bool  $useReadPdo
     * @return array
     */
    public function select($query, $bindings = [], $useReadPdo = true): array
    {
        return $this->run($query, $bindings, function ($query, $bindings) {
            if ($this->pretending()) {
                return [];
            }

            $result = $this->prepareAndExecuteStatement($query, $bindings);

            $results = [];
            while ($row = ibase_fetch_assoc($result, IBASE_FETCH_BLOBS)) {
                $results[] = (object) $row;
            }

            ibase_free_result($result);

            return $results;
        });
    }

    /**
     * Run a select statement and return a generator for streamed results.
     *
     * @param string $query
     * @param array $bindings
     * @param true $useReadPdo
     * @return Generator
     */
    public function cursor($query, $bindings = [], $useReadPdo = true): Generator
    {
        $result = $this->run($query, $bindings, function ($query, $bindings) {
            if ($this->pretending()) {
                return [];
            }

            return $this->prepareAndExecuteStatement($query, $bindings);
        });

        while ($record = ibase_fetch_assoc($result, IBASE_FETCH_BLOBS)) {
            yield (object) $record;
        }

        ibase_free_result($result);
    }

    /**
     * Execute an SQL statement and return a boolean result.
     *
     * @param  string  $query
     * @param  array  $bindings
     * @return bool
     */
    public function statement($query, $bindings = []): bool
    {
        return $this->run($query, $bindings, function ($query, $bindings) {
            if ($this->pretending()) {
                return true;
            }

            $this->prepareAndExecuteStatement($query, $bindings);

            return true;
        });
    }

    /**
     * Execute an affecting statement and return the number of affected rows.
     *
     * @param  string  $query
     * @param  array  $bindings
     * @return int
     */
    public function affectingStatement($query, $bindings = []): int
    {
        return $this->run($query, $bindings, function ($query, $bindings) {
            if ($this->pretending()) {
                return 0;
            }

            $this->prepareAndExecuteStatement($query, $bindings);

            return ibase_affected_rows($this->getPdo());
        });
    }

    /**
     * Execute a raw, unprepared query.
     *
     * @param  string  $query
     * @return bool
     */
    public function unprepared($query): bool
    {
        return $this->run($query, [], function ($query) {
            if ($this->pretending()) {
                return true;
            }

            $result = ibase_query($this->getPdo(), $this->transaction, $query);

            if ($result === false) {
                throw new QueryException($this->getName(), $query, [], new Exception(ibase_errmsg()));
            }

            return true;
        });
    }

    /**
     * Prepare and execute a query statement.
     *
     * @param  string  $query
     * @param  array  $bindings
     * @return resource
     * @throws QueryException
     */
    private function prepareAndExecuteStatement(string $query, array $bindings)
    {
        /** @noinspection PhpMethodParametersCountMismatchInspection */
        $statement = ibase_prepare($this->getReadPdo(), $this->transaction, $query);

        if ($statement === false) {
            throw new QueryException($this->getName(), $query, $bindings, new Exception(ibase_errmsg()));
        }

        $result = ibase_execute($statement, ...$bindings);

        if ($result === false) {
            throw new QueryException($this->getName(), $query, $bindings, new Exception(ibase_errmsg()));
        }

        return $result;
    }

    //======================================================================
    // BLOB Handling
    //======================================================================

    /**
     * Streams BLOB data from the specified table and column into a destination stream.
     *
     * @param string $table The name of the table containing the BLOB.
     * @param string $blobColumn The column name where the BLOB data is stored.
     * @param string $whereColumn The column used to identify the specific row containing the BLOB.
     * @param mixed $whereValue The value for the column used in the where condition to locate the row.
     * @param resource $destinationStream The stream where the BLOB data will be output.
     * @param int $chunkSize The size of the chunks in which the BLOB data will be streamed. Defaults to the defined chunk size.
     *
     * @return int The number of bytes successfully streamed.
     */
    public function streamBlob(
        string $table,
        string $blobColumn,
        string $whereColumn,
        mixed  $whereValue,
               $destinationStream,
        int    $chunkSize = self::DEFAULT_CHUNK_SIZE
    ): int
    {
        $blobQuery = $this->query()
            ->from($table)
            ->where($whereColumn, '=', $whereValue);

        return $this->streamBlobFromQuery($blobQuery, $blobColumn, $destinationStream, $chunkSize);
    }

    /**
     * Streams binary large object (BLOB) data from a query result to a writable stream.
     *
     * @param FirebirdQueryBuilder $query The query builder instance used to fetch the BLOB.
     * @param string $blobColumn The name of the column containing the BLOB identifier.
     * @param resource $destinationStream A writable stream resource where BLOB data will be written.
     * @param int $chunkSize The size, in bytes, of each chunk to read and write. Defaults to the class's default chunk size.
     * @return int The total number of bytes written to the destination stream.
     * @throws InvalidArgumentException If the destination stream is not a valid and writable stream resource.
     * @throws ModelNotFoundException If the query returns no results for the specified BLOB column.
     * @throws QueryException If there is an error streaming the BLOB data.
     */
    public function streamBlobFromQuery(
        FirebirdQueryBuilder $query,
        string               $blobColumn,
                             $destinationStream,
        int                  $chunkSize = self::DEFAULT_CHUNK_SIZE
    ): int
    {
        $this->validateFileResource($destinationStream);

        $result = $query->select($blobColumn)->first();
        if (!$result) {
            throw new ModelNotFoundException('The query returned no results for the specified BLOB column.');
        }

        $blobId = $result->{strtoupper($blobColumn)};
        if (!$blobId) {
            return 0;
        }

        try {
            $blobHandle = $this->openBlobHandle($blobId);
            $bytesWritten = 0;

            while (($chunk = ibase_blob_get($blobHandle, $chunkSize)) !== false) {
                fwrite($destinationStream, $chunk);
                $bytesWritten += strlen($chunk);
            }

            ibase_blob_close($blobHandle);
            return $bytesWritten;
        } catch (Exception $e) {
            throw new QueryException(
                $this->getName(),
                $query->toSql(),
                $query->getBindings(),
                new RuntimeException('Failed to stream the BLOB data.', 0, $e)
            );
        }
    }

    /**
     * Inserts a BLOB into the database from a specified file.
     *
     * @param string $table The name of the table where the BLOB will be stored.
     * @param string $blobColumn The column name where the BLOB data will be stored.
     * @param string $sourceFilePath The path to the file containing the BLOB data.
     * @return bool Returns true if the BLOB was successfully inserted, otherwise throws an exception.
     * @throws Exception If the file cannot be opened or an error occurs during the transaction.
     * @throws Throwable
     */
    public function insertBlobFromFile(string $table, string $blobColumn, string $sourceFilePath): bool
    {
        $fileHandle = fopen($sourceFilePath, 'r');
        if (!$fileHandle) {
            throw new Exception("Failed to open source file at: $sourceFilePath");
        }

        $this->beginTransaction();

        try {
            $blobId = $this->importBlob($fileHandle);
            $this->table($table)->insert([$blobColumn => $blobId]);
            $this->commit();

            return true;
        } catch (Exception $e) {
            $this->rollBack();
            throw $e;
        } finally {
            fclose($fileHandle);
        }
    }

    /**
     * Imports the content of a file into a BLOB and returns the BLOB's identifier.
     *
     * @param resource $fileHandle The open file resource to read content from.
     * @return string The identifier of the created BLOB.
     * @throws RuntimeException If there is an issue creating, importing to, or closing the BLOB.
     */
    private function importBlob($fileHandle): string
    {
        $this->validateFileResource($fileHandle);

        $blobHandle = ibase_blob_create($this->getPdo());
        if ($blobHandle === false) {
            throw new RuntimeException('Failed to create a new BLOB for import.');
        }

        if (!ibase_blob_import($blobHandle, $fileHandle)) {
            throw new RuntimeException('Failed to import file content into the BLOB.');
        }

        $blobId = ibase_blob_close($blobHandle);
        if (!$blobId) {
            throw new RuntimeException('Failed to close and finalize the BLOB during import.');
        }

        return $blobId;
    }

    /**
     * Retrieves metadata about a specific BLOB, such as its size.
     *
     * @param FirebirdQueryBuilder $query A pre-configured Query Builder instance to locate the row.
     * @param string $blobColumn The name of the BLOB column.
     * @return array|null An associative array with BLOB info or null if the field is empty.
     * @throws ModelNotFoundException If the query returns no results.
     */
    public function getBlobInfo(FirebirdQueryBuilder $query, string $blobColumn): ?array
    {
        $result = $query->select($blobColumn)->first();

        if (!$result) {
            throw new ModelNotFoundException('The provided query returned no results.');
        }

        $blobId = $result->{strtoupper($blobColumn)};

        if (!$blobId) {
            return null;
        }

        try {
            $info = ibase_blob_info($this->getReadPdo(), $blobId);

            return [
                'length' => $info[0],
                'num_segments' => $info[1],
                'max_segment_size' => $info[2],
                'type' => $info[3] === 1 ? 'segmented' : 'streamed',
            ];
        } catch (Exception $e) {
            throw new QueryException(
                $this->getName(),
                $query->toSql(),
                $query->getBindings(),
                $e
            );
        }
    }

    /**
     * Validates that the provided file handle is a readable resource.
     *
     * @param mixed $fileHandle The file resource to validate.
     * @throws InvalidArgumentException If the provided resource is not valid or not readable.
     */
    private function validateFileResource(mixed $fileHandle): void
    {
        if (!is_resource($fileHandle) || get_resource_type($fileHandle) !== 'stream') {
            throw new InvalidArgumentException('The source file must be a valid, readable stream resource.');
        }
    }

    /**
     * Opens a BLOB handle for the specified BLOB ID.
     *
     * @param string $blobId The ID of the BLOB to open.
     * @return resource The BLOB handle resource.
     * @throws RuntimeException If unable to open the BLOB handle.
     */
    private function openBlobHandle(string $blobId)
    {
        $blobHandle = ibase_blob_open($this->getReadPdo(), $blobId);
        if ($blobHandle === false) {
            throw new RuntimeException('Unable to open the BLOB handle: ' . (ibase_errmsg() ?: 'Unknown error'));
        }
        return $blobHandle;
    }

    //======================================================================
    // Transaction Handling
    //======================================================================

    /**
     * Begin a database transaction.
     *
     * @return void
     * @throws Throwable
     */
    public function beginTransaction(): void
    {
        if ($this->transaction) {
            return;
        }

        try {
            $this->transaction = ibase_trans(IBASE_DEFAULT, $this->getPdo());
        } catch (Throwable $e) {
            $this->transaction = null;
            throw $e;
        }
    }

    /**
     * Commit a database transaction.
     *
     * @return void
     */
    public function commit(): void
    {
        if ($this->transaction) {
            ibase_commit($this->transaction);
            $this->transaction = null;
        }
    }

    /**
     * Roll back a database transaction.
     *
     * @return void
     */
    public function rollBack(): void
    {
        if ($this->transaction) {
            ibase_rollback($this->transaction);
            $this->transaction = null;
        }
    }

    /**
     * Get the current transaction level.
     *
     * @return int
     */
    public function transactionLevel(): int
    {
        return $this->transaction ? 1 : 0;
    }

    //======================================================================
    // Connection Management & Info
    //======================================================================

    /**
     * Disconnect from the Firebird database and roll back the active DEFAULT transaction.
     *
     * @return void
     */
    public function disconnect(): void
    {
        if ($this->transaction) {
            ibase_rollback($this->transaction);
            $this->transaction = null;
        }

        @ibase_close($this->getPdo());
    }

    /**
     * Get the current PDO resource.
     *
     * @return resource
     */
    public function getPdo()
    {
        return $this->pdo;
    }

    /**
     * Get the read PDO resource (same as getPdo for Firebird).
     *
     * @return resource
     */
    public function getReadPdo()
    {
        return $this->getPdo();
    }

    /**
     * Get the driver name.
     *
     * @return string
     */
    public function getDriverName(): string
    {
        return 'firebird';
    }

    /**
     * Get the driver title.
     *
     * @return string
     */
    public function getDriverTitle(): string
    {
        return 'Firebird';
    }

    /**
     * Get the Firebird server version.
     *
     * @return string
     */
    public function getServerVersion(): string
    {
        if (!$this->getPdo()) {
            return '';
        }

        $version = @ibase_server_info($this->getPdo(), IBASE_SVC_SERVER_VERSION);

        return $version ?: '';
    }
}