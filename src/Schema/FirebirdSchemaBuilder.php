<?php

namespace ITDK\Firebird\Schema;

use Closure;
use Illuminate\Database\Schema\Builder;
use Illuminate\Support\Facades\DB;
use ITDK\Firebird\Schema\Grammars\FirebirdSchemaGrammar;
use LogicException;

/**
 * FirebirdSchemaBuilder extends Laravel's Schema Builder to provide
 * custom functionality specific to Firebird, such as using a custom
 * FirebirdBlueprint and managing database-specific objects.
 */
class FirebirdSchemaBuilder extends Builder
{
    /**
     * Create a new database.
     *
     * @param  string  $name
     * @return bool
     * @throws LogicException
     */
    public function createDatabase($name): bool
    {
        throw new LogicException('Database creation is an administrative task in Firebird and is not supported via the Schema builder. Please use the FirebirdAdmin facade or your preferred database tool.');
    }

    /**
     * Drop a database if it exists.
     *
     * @param  string  $name
     * @return bool
     * @throws LogicException
     */
    public function dropDatabaseIfExists($name): bool
    {
        throw new LogicException('Database deletion is an administrative task in Firebird and is not supported via the Schema builder. Please use the FirebirdAdmin facade or your preferred database tool.');
    }

    /**
     * Drop all tables from the database.
     *
     * For Firebird, this requires dropping all foreign key constraints first
     * to avoid dependency errors, then dropping the tables.
     *
     * @return void
     */
    public function dropAllTables(): void
    {
        // Use the standard getTables() method which exists on the base Builder.
        $tables = $this->getTables();

        if (empty($tables)) {
            return;
        }

        // Drop all foreign key constraints to avoid dependency issues.
        foreach ($tables as $table) {
            // The getForeignKeys method returns an array of arrays.
            $foreignKeys = $this->getForeignKeys($table['name']);
            foreach ($foreignKeys as $foreignKey) {
                // The base Builder has a dropForeign method.
                $this->dropForeign($table['name'], $foreignKey['index']);
            }
        }

        // Drop all the tables.
        foreach ($tables as $table) {
            $this->drop($table['name']);
        }
    }

    /**
     * Drop all views from the database.
     *
     * @return void
     */
    public function dropAllViews(): void
    {
        // Use the standard getViews() method.
        $views = $this->getViews();

        if (empty($views)) {
            return;
        }

        foreach ($views as $view) {
            // The base Builder has a dropView method.
            $this->dropView($view['name']);
        }
    }

    /**
     * Drop all triggers from the database.
     *
     * @return void
     */
    public function dropAllTriggers(): void
    {
        $triggers = $this->getTriggers();

        if (empty($triggers)) {
            return;
        }

        $grammar = $this->connection->getSchemaGrammar();

        foreach ($triggers as $trigger) {
            // Use the grammar's wrap() method to properly quote the identifier.
            $statement = "DROP TRIGGER " . $grammar->wrap($trigger['name']);
            DB::statement($statement);
        }
    }

    /**
     * Drop all generators (sequences) from the database.
     *
     * @return void
     */
    public function dropAllGenerators(): void
    {
        $generators = $this->getGenerators();

        if (empty($generators)) {
            return;
        }

        $grammar = $this->connection->getSchemaGrammar();

        foreach ($generators as $generator) {
            // Use the grammar's wrap() method to properly quote the identifier.
            $statement = "DROP SEQUENCE " . $grammar->wrap($generator['name']);
            DB::statement($statement);
        }
    }

    /**
     * Get all of the trigger names for the database.
     *
     * @return array
     */
    public function getTriggers(): array
    {
        // Ensure we cast the grammar to our specific type to access custom methods.
        /** @var FirebirdSchemaGrammar $grammar */
        $grammar = $this->connection->getSchemaGrammar();

        return $this->connection->select(
            $grammar->compileTriggers()
        );
    }

    /**
     * Get all of the generator (sequence) names for the database.
     *
     * @return array
     */
    public function getGenerators(): array
    {
        // Ensure we cast the grammar to our specific type to access custom methods.
        /** @var FirebirdSchemaGrammar $grammar */
        $grammar = $this->connection->getSchemaGrammar();

        return $this->connection->select(
            $grammar->compileGenerators()
        );
    }

    /**
     * Create a new FirebirdBlueprint for table definition.
     *
     * This method ensures that the custom FirebirdBlueprint is used for
     * all schema operations such as creating, modifying, and dropping tables.
     *
     * @param  string  $table  The name of the table.
     * @param  Closure|null  $callback  A callback defining the schema structure.
     * @return FirebirdBlueprint  The custom blueprint instance.
     */
    protected function createBlueprint($table, Closure $callback = null): FirebirdBlueprint
    {
        return new FirebirdBlueprint($this->connection, $table, $callback);
    }
}
