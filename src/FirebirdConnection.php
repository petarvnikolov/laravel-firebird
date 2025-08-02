<?php

namespace ITDK\Firebird;

use Exception;
use Generator;
use Illuminate\Database\Connection;
use Illuminate\Database\QueryException;
use ITDK\Firebird\Query\FirebirdQueryBuilder;
use ITDK\Firebird\Query\Grammars\FirebirdQueryGrammar;
use ITDK\Firebird\Query\Processors\FirebirdProcessor;
use ITDK\Firebird\Schema\FirebirdSchemaBuilder;
use ITDK\Firebird\Schema\Grammars\FirebirdSchemaGrammar;
use Throwable;

use function ibase_affected_rows;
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

use const IBASE_FETCH_BLOBS;
use const IBASE_SVC_SERVER_VERSION;

class FirebirdConnection extends Connection
{
    /**
     * The active ibase connection.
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
     * @inheritdoc
     */
    protected function getDefaultQueryGrammar(): FirebirdQueryGrammar
    {
        return new FirebirdQueryGrammar($this);
    }

    /**
     * @inheritdoc
     */
    protected function getDefaultSchemaGrammar(): FirebirdSchemaGrammar
    {
        return new FirebirdSchemaGrammar($this);
    }

    /**
     * @inheritdoc
     */
    protected function getDefaultPostProcessor(): FirebirdProcessor
    {
        return new FirebirdProcessor();
    }

    /**
     * @inheritdoc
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
     * This method overrides the parent to return our custom builder.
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
     * @inheritdoc
     */
    public function select($query, $bindings = [], $useReadPdo = true)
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
     * Run a select statement against the database and return a generator.
     *
     * @param  string  $query
     * @param  array  $bindings
     * @param  bool  $useReadPdo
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
     * @inheritdoc
     */
    public function statement($query, $bindings = [])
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
     * @inheritdoc
     */
    public function affectingStatement($query, $bindings = [])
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
     * Execute an SQL statement and return the boolean result.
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
                // For unprepared, we can't show bindings, but we can show the error.
                throw new QueryException($this->getName(), $query, [], new Exception(ibase_errmsg()));
            }

            return true;
        });
    }

    /**
     * @inheritdoc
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
     * @inheritdoc
     */
    public function commit(): void
    {
        if ($this->transaction) {
            ibase_commit($this->transaction);
            $this->transaction = null;
        }
    }

    /**
     * @inheritdoc
     */
    public function rollBack(): void
    {
        if ($this->transaction) {
            ibase_rollback($this->transaction);
            $this->transaction = null;
        }
    }

    /**
     * @inheritdoc
     */
    public function transactionLevel(): int
    {
        return $this->transaction ? 1 : 0;
    }

    /**
     * @inheritdoc
     */
    public function disconnect(): void
    {
        @ibase_close($this->getPdo());
    }

    /**
     * Get the current connection resource.
     *
     * @return resource
     */
    public function getPdo()
    {
        return $this->pdo;
    }

    /**
     * Get the current connection resource for reading.
     *
     * @return resource
     */
    public function getReadPdo()
    {
        return $this->getPdo();
    }

    /**
     * @inheritdoc
     */
    public function getDriverName(): string
    {
        return 'firebird';
    }

    public function getDriverTitle(): string
    {
        return 'Firebird';
    }

    /**
     * @inheritdoc
     */
    public function getServerVersion(): string
    {
        if (! $this->getPdo()) {
            return '';
        }

        $version = @ibase_server_info($this->getPdo(), IBASE_SVC_SERVER_VERSION);

        return $version ?: '';
    }

    /**
     * Prepare and execute a statement.
     *
     * @param string $query
     * @param array $bindings
     * @return resource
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
}
