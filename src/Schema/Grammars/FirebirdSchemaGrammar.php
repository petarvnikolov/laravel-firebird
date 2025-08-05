<?php
/** @noinspection PhpUnused */
/** @noinspection PhpUnusedParameterInspection */
/** @noinspection PhpUndefinedFieldInspection */

namespace ITDK\Firebird\Schema\Grammars;

use Illuminate\Database\Connection;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Schema\Grammars\Grammar;
use Illuminate\Support\Fluent;
use Illuminate\Support\Str;
use LogicException;

class FirebirdSchemaGrammar extends Grammar
{
    /**
     * The possible column modifiers.
     *
     * @var string[]
     */
    protected $modifiers = ['Charset', 'Collate', 'Comment', 'ComputedAs', 'Default', 'Nullable', 'StartingValue'];

    /**
     * The possible column serials (auto-incrementing equivalents).
     *
     * @var string[]
     */
    protected array $serials = ['bigInteger', 'integer', 'mediumInteger', 'smallInteger', 'tinyInteger'];

    /**
     * Compile a "create table" query.
     *
     * @param Blueprint $blueprint
     * @param Fluent $command
     * @param Connection $connection
     * @return array
     */
    public function compileCreate(Blueprint $blueprint, Fluent $command, Connection $connection): array
    {
        if ($blueprint->temporary) {
            throw new LogicException('This database driver does not support temporary tables.');
        }

        $columns = implode(', ', $this->getColumns($blueprint));
        $sql = 'CREATE TABLE ' . $this->wrapTable($blueprint) . " ($columns)";
        $statements = [$sql];

        $statements = array_merge($statements, $this->compileAutoIncrements($blueprint));
        $statements = array_merge($statements, $this->compileColumnComments($blueprint));

        return array_filter($statements);
    }

    /**
     * Compile a drop table query.
     *
     * @param Blueprint $blueprint
     * @param Fluent $command
     * @return string
     */
    public function compileDrop(Blueprint $blueprint, Fluent $command): string
    {
        return 'DROP TABLE ' . $this->wrapTable($blueprint);
    }

    /**
     * Compile a "drop table if exists" query.
     *
     * @param Blueprint $blueprint
     * @param Fluent $command
     * @return string
     */
    public function compileDropIfExists(Blueprint $blueprint, Fluent $command): string
    {
        $tableName = $this->wrapValue(str_replace('"', '', $this->wrapTable($blueprint)));

        return "EXECUTE BLOCK AS BEGIN
            IF (EXISTS(SELECT 1 FROM RDB\$RELATIONS WHERE RDB\$RELATION_NAME = $tableName)) THEN
            EXECUTE STATEMENT 'DROP TABLE {$this->wrapTable($blueprint)}';
        END";
    }

    /**
     * Compile a query to see if a table exists.
     *
     * @param $schema
     * @param $table
     * @return string
     */
    public function compileTableExists($schema, $table): string
    {
        return "select 1 from rdb\$relations where rdb\$relation_name = upper(?)";
    }

    /**
     * Compile a query to get the columns for a given table.
     *
     * @param string $table
     * @return string
     */
    public function compileColumnListing(string $table): string
    {
        // We ensure the table name is uppercase for the system table query,
        // as Firebird stores unquoted identifiers in uppercase.
        return "select rdb\$field_name from rdb\$relation_fields where rdb\$relation_name = '" . strtoupper($table) . "'";
    }

    /**
     * Compile an add column command.
     *
     * @param Blueprint $blueprint
     * @param Fluent $command
     * @return array
     */
    public function compileAdd(Blueprint $blueprint, Fluent $command): array
    {
        $columns = $this->getColumns($blueprint);

        $statements = [];

        foreach ($columns as $column) {
            $statements[] = 'ALTER TABLE ' . $this->wrapTable($blueprint) . ' ADD ' . $column;
        }

        $statements = array_merge($statements, $this->compileAutoIncrements($blueprint));
        $statements = array_merge($statements, $this->compileColumnComments($blueprint));

        return array_filter($statements);
    }

    /**
     * Compile a primary key command.
     *
     * @param Blueprint $blueprint
     * @param Fluent $command
     * @return string
     */
    public function compilePrimary(Blueprint $blueprint, Fluent $command): string
    {
        return sprintf('ALTER TABLE %s ADD CONSTRAINT %s PRIMARY KEY (%s)',
            $this->wrapTable($blueprint),
            $this->wrap($this->truncateIdentifierBytes($command->index)),
            $this->columnize($command->columns)
        );
    }

    /**
     * Compile a unique key command.
     *
     * @param Blueprint $blueprint
     * @param Fluent $command
     * @return string
     */
    public function compileUnique(Blueprint $blueprint, Fluent $command): string
    {
        return sprintf('ALTER TABLE %s ADD CONSTRAINT %s UNIQUE (%s)',
            $this->wrapTable($blueprint),
            $this->wrap($this->truncateIdentifierBytes($command->index)),
            $this->columnize($command->columns)
        );
    }

    /**
     * Compile a plain index key command.
     *
     * @param Blueprint $blueprint
     * @param Fluent $command
     * @return string
     */
    public function compileIndex(Blueprint $blueprint, Fluent $command): string
    {
        return sprintf('CREATE INDEX %s ON %s (%s)',
            $this->wrap($this->truncateIdentifierBytes($command->index)),
            $this->wrapTable($blueprint),
            $this->columnize($command->columns)
        );
    }

    /**
     * Compile a foreign key command.
     *
     * @param Blueprint $blueprint
     * @param Fluent $command
     * @return string
     */
    public function compileForeign(Blueprint $blueprint, Fluent $command): string
    {
        // We start with the parent grammar's logic, which builds the main constraint structure.
        $sql = parent::compileForeign($blueprint, $command);

        // Then, we append Firebird-specific ON UPDATE and ON DELETE clauses.
        if (! is_null($command->onDelete)) {
            $sql .= " ON DELETE $command->onDelete";
        }

        if (! is_null($command->onUpdate)) {
            $sql .= " ON UPDATE $command->onUpdate";
        }

        return $sql;
    }

    /**
     * Compile a drop column command.
     *
     * @param Blueprint $blueprint
     * @param Fluent $command
     * @return string
     */
    public function compileDropColumn(Blueprint $blueprint, Fluent $command): string
    {
        $columns = $this->wrapArray($command->columns);

        return 'ALTER TABLE '.$this->wrapTable($blueprint).' DROP '.implode(', DROP ', $columns);
    }

    /**
     * Compile a drop primary key command.
     *
     * @param Blueprint $blueprint
     * @param Fluent $command
     * @return string
     */
    public function compileDropPrimary(Blueprint $blueprint, Fluent $command): string
    {
        return 'ALTER TABLE '.$this->wrapTable($blueprint).' DROP CONSTRAINT '.$this->wrap($this->truncateIdentifierBytes($command->index));
    }

    /**
     * Compile a drop unique key command.
     *
     * @param Blueprint $blueprint
     * @param Fluent $command
     * @return string
     */
    public function compileDropUnique(Blueprint $blueprint, Fluent $command): string
    {
        return 'ALTER TABLE '.$this->wrapTable($blueprint).' DROP CONSTRAINT '.$this->wrap($this->truncateIdentifierBytes($command->index));
    }

    /**
     * Compile a drop index command.
     *
     * @param Blueprint $blueprint
     * @param Fluent $command
     * @return string
     */
    public function compileDropIndex(Blueprint $blueprint, Fluent $command): string
    {
        return 'DROP INDEX '.$this->wrap($this->truncateIdentifierBytes($command->index));
    }

    /**
     * Compile a drop foreign key command.
     *
     * @param Blueprint $blueprint
     * @param Fluent $command
     * @return string
     */
    public function compileDropForeign(Blueprint $blueprint, Fluent $command): string
    {
        return 'ALTER TABLE '.$this->wrapTable($blueprint).' DROP CONSTRAINT '.$this->wrap($this->truncateIdentifierBytes($command->index));
    }

    /**
     * Compile the command to add a comment to a table.
     *
     * @param Blueprint $blueprint
     * @param Fluent $command
     * @return string
     */
    public function compileTableComment(Blueprint $blueprint, Fluent $command): string
    {
        return sprintf('COMMENT ON TABLE %s IS %s',
            $this->wrapTable($blueprint),
            "'".str_replace("'", "''", $command->comment)."'"
        );
    }

    /**
     * Compile the command to add comments to columns.
     *
     * @param Blueprint $blueprint
     * @return array
     */
    protected function compileColumnComments(Blueprint $blueprint): array
    {
        $statements = [];

        foreach ($blueprint->getColumns() as $column) {
            if (isset($column->comment)) {
                $statements[] = sprintf('COMMENT ON COLUMN %s.%s IS %s',
                    $this->wrapTable($blueprint),
                    $this->wrap($column->name),
                    "'".str_replace("'", "''", $column->comment)."'"
                );
            }
        }

        return $statements;
    }

    /**
     * Compile a rename table command.
     *
     * @param Blueprint $blueprint
     * @param Fluent $command
     * @return string
     */
    public function compileRename(Blueprint $blueprint, Fluent $command): string
    {
        // Firebird does not support renaming tables directly.
        // A simulation would require creating a new table, copying all data,
        // and dropping the old one, which is too complex and risky for a grammar.
        throw new LogicException("Firebird does not support renaming tables directly. Please use a raw DB statement to handle this manually.");
    }

    /**
     * Compile a rename column command.
     *
     * @param Blueprint $blueprint
     * @param Fluent $command
     * @return string
     */
    public function compileRenameColumn(Blueprint $blueprint, Fluent $command): string
    {
        // Firebird's lack of direct column renaming makes this a complex operation
        // that requires knowing the full column definition (type, default, etc.).
        // This is best handled with a raw statement in a migration.
        throw new LogicException("Renaming columns in Firebird is a complex operation that requires a procedural block (EXECUTE BLOCK). Please use a raw DB statement for this.");
    }

    /**
     * Compile a change column command.
     *
     * @param Blueprint $blueprint
     * @param Fluent $command
     * @return array
     */
    public function compileChange(Blueprint $blueprint, Fluent $command): array
    {
        $statements = [];

        foreach ($blueprint->getColumns() as $column) {
            // Firebird can alter some parts of a column, but not all.
            // This generates a basic ALTER COLUMN statement.
            $sql = 'ALTER TABLE '.$this->wrapTable($blueprint).' ALTER COLUMN ';
            $sql .= $this->wrap($column->name).' TYPE '.$this->getType($column);

            $statements[] = $sql;
        }

        return $statements;
    }

    // =================================================================
    // CUSTOM FIREBIRD COMMANDS
    // =================================================================

    public function compileTrigger(Blueprint $blueprint, Fluent $command): string
    {
        return "CREATE TRIGGER {$this->wrap($this->truncateIdentifierBytes($command->name))} FOR {$this->wrapTable($blueprint)} ACTIVE $command->event AS $command->body";
    }

    public function compileDropTrigger(Blueprint $blueprint, Fluent $command): string
    {
        return "DROP TRIGGER {$this->wrap($this->truncateIdentifierBytes($command->name))}";
    }

    public function compileCreateDomain(Blueprint $blueprint, Fluent $command): string
    {
        $sql = "CREATE DOMAIN {$this->wrap($this->truncateIdentifierBytes($command->name))} AS $command->type";

        if (isset($command->default)) {
            $sql .= ' DEFAULT '.$this->getDefaultValue($command->default);
        }

        if (isset($command->check)) {
            $sql .= " CHECK ($command->check)";
        }

        if (isset($command->collate)) {
            $sql .= " COLLATE {$this->wrapValue($command->collate)}";
        }

        return $sql;
    }

    public function compileDropDomain(Blueprint $blueprint, Fluent $command): string
    {
        return "DROP DOMAIN {$this->wrap($this->truncateIdentifierBytes($command->name))}";
    }

    public function compileCreateGenerator(Blueprint $blueprint, Fluent $command): string
    {
        $sql = "CREATE SEQUENCE {$this->wrap($this->truncateIdentifierBytes($command->name))}";

        if (isset($command->startWith)) {
            $sql .= " START WITH $command->startWith";
        }

        if (isset($command->incrementBy)) {
            $sql .= " INCREMENT BY $command->incrementBy";
        }

        return $sql;
    }

    public function compileDropGenerator(Blueprint $blueprint, Fluent $command): string
    {
        return "DROP SEQUENCE {$this->wrap($this->truncateIdentifierBytes($command->name))}";
    }

    // =================================================================
    // COLUMN MODIFIERS
    // =================================================================

    protected function modifyCharset(Blueprint $blueprint, Fluent $column): string
    {
        if (isset($column->charset)) {
            return ' CHARACTER SET '.$this->wrapValue($column->charset);
        }
        return '';
    }

    protected function modifyComputedAs(Blueprint $blueprint, Fluent $column): string
    {
        if (isset($column->virtualAs)) {
            return ' COMPUTED BY ('.$column->virtualAs.')';
        }

        if (isset($column->storedAs)) {
            return ' COMPUTED BY ('.$column->storedAs.')';
        }

        return '';
    }

    protected function modifyNullable(Blueprint $blueprint, Fluent $column): string
    {
        return $column->nullable ? '' : ' NOT NULL';
    }

    protected function modifyDefault(Blueprint $blueprint, Fluent $column): string
    {
        if (! is_null($column->default)) {
            return ' DEFAULT '.$this->getDefaultValue($column->default);
        }
        return '';
    }

    protected function modifyCollate(Blueprint $blueprint, Fluent $column): string
    {
        if (! is_null($column->collation)) {
            return ' COLLATE '.$this->wrapValue($column->collation);
        }
        return '';
    }

    protected function modifyComment(Blueprint $blueprint, Fluent $column): string
    {
        // This is handled by compileColumnComments() after the main statement.
        return '';
    }

    protected function modifyStartingValue(Blueprint $blueprint, Fluent $column): string
    {
        // This is handled by compileAutoIncrements(), not as an inline modifier.
        return '';
    }

    // =================================================================
    // DATA TYPE COMPILATION
    // =================================================================

    protected function typeChar(Fluent $column): string { return "CHAR($column->length)"; }
    protected function typeString(Fluent $column): string { return "VARCHAR($column->length)"; }
    protected function typeText(Fluent $column): string { return 'BLOB SUB_TYPE TEXT'; }
    protected function typeMediumText(Fluent $column): string { return $this->typeText($column); }
    protected function typeLongText(Fluent $column): string { return $this->typeText($column); }
    protected function typeInteger(Fluent $column): string { return 'INTEGER'; }
    protected function typeBigInteger(Fluent $column): string { return 'BIGINT'; }
    protected function typeMediumInteger(Fluent $column): string { return 'INTEGER'; }
    protected function typeTinyInteger(Fluent $column): string { return 'SMALLINT'; }
    protected function typeSmallInteger(Fluent $column): string { return 'SMALLINT'; }
    protected function typeFloat(Fluent $column): string { return 'FLOAT'; }
    protected function typeDouble(Fluent $column): string { return 'DOUBLE PRECISION'; }
    protected function typeDecimal(Fluent $column): string { return "DECIMAL($column->total, $column->places)"; }
    protected function typeBoolean(Fluent $column): string { return "CHAR(1) CHECK ({$this->wrap($column->name)} IN ('T', 'F'))"; }
    protected function typeDate(Fluent $column): string { return 'DATE'; }
    protected function typeDateTime(Fluent $column): string { return 'TIMESTAMP'; }
    protected function typeTime(Fluent $column): string { return 'TIME'; }
    protected function typeTimestamp(Fluent $column): string { return 'TIMESTAMP'; }
    protected function typeBinary(Fluent $column): string { return 'BLOB SUB_TYPE BINARY'; }
    protected function typeUuid(Fluent $column): string { return 'CHAR(36)'; }

    // =================================================================
    // HELPER METHODS
    // =================================================================

    /**
     * Compile the auto-incrementing column statements for the blueprint.
     *
     * @param Blueprint $blueprint
     * @return array
     */
    protected function compileAutoIncrements(Blueprint $blueprint): array
    {
        $statements = [];

        foreach ($blueprint->getColumns() as $column) {
            if ($column->autoIncrement) {
                $sequenceName = $column->customGenerator ?? $this->getAutoIncrementSequenceName($blueprint, $column);

                // Only create the sequence if a custom one wasn't provided.
                if (!isset($column->customGenerator)) {
                    $sequenceSql = "CREATE SEQUENCE {$this->wrap($sequenceName)}";

                    // Add the starting value if it was specified
                    if (isset($column->startingValue)) {
                        $sequenceSql .= " START WITH $column->startingValue";
                    }

                    $statements[] = $sequenceSql;
                }

                // Always create the trigger.
                $triggerName = $this->getAutoIncrementTriggerName($blueprint, $column);
                $triggerBody = "BEGIN NEW.{$this->wrap($column->name)} = NEXT VALUE FOR {$this->wrap($sequenceName)}; END";
                $statements[] = "CREATE TRIGGER {$this->wrap($triggerName)} FOR {$this->wrapTable($blueprint)} ACTIVE BEFORE INSERT POSITION 0 AS $triggerBody";
            }
        }

        return $statements;
    }

    /**
     * Get the name of the auto-increment sequence for a table and column.
     *
     * @param Blueprint $blueprint
     * @param Fluent $column
     * @return string
     */
    protected function getAutoIncrementSequenceName(Blueprint $blueprint, Fluent $column): string
    {
        $name = Str::of('GEN_'.$blueprint->getTable())
            ->append('_'.$column->name)
            ->upper()
            ->toString();

        return $this->truncateIdentifierBytes($name);
    }

    /**
     * Get the name of the auto-increment trigger for a table.
     *
     * @param Blueprint $blueprint
     * @param Fluent $column
     * @return string
     */
    protected function getAutoIncrementTriggerName(Blueprint $blueprint, Fluent $column): string
    {
        $name = Str::of($blueprint->getTable())
            ->append('_'.$column->name.'_INC_BI') // e.g., USERS_ID_AI_BI
            ->upper()
            ->toString();

        return $this->truncateIdentifierBytes($name);
    }

    /**
     * Truncates an identifier to the maximum length allowed by Firebird (31 chars).
     *
     * @param  string  $identifier
     * @return string
     */
    /**
     * Truncate a string to max byte length, preserving character boundaries.
     *
     * Assumes the string is already in the correct DB-compatible encoding.
     *
     * @param  string  $identifier
     * @param  int     $maxBytes
     * @return string
     */
    protected function truncateIdentifierBytes(string $identifier, int $maxBytes = 31): string
    {
        $bytes = 0;
        $result = '';

        // Use PHP 8+ string functions to avoid mb overhead if not needed
        foreach (preg_split('//u', $identifier, -1, PREG_SPLIT_NO_EMPTY) as $char) {
            $charBytes = strlen($char); // strlen() is byte count

            if ($bytes + $charBytes > $maxBytes) {
                break;
            }

            $result .= $char;
            $bytes += $charBytes;
        }

        return $result;
    }
}
