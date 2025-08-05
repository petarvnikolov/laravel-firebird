<?php
/** @noinspection PhpUnused */
/** @noinspection PhpUndefinedFieldInspection */

namespace ITDK\Firebird\Schema;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Schema\ColumnDefinition;
use Illuminate\Support\Fluent;
use LogicException;

/**
 * FirebirdBlueprint extends Laravel's default Blueprint to add
 * Firebird-specific functionality while handling unsupported features.
 */
class FirebirdBlueprint extends Blueprint
{
    /**
     * The name of a custom generator (sequence) to use for auto-incrementing.
     *
     * @var string|null
     */
    public ?string $customGenerator = null;

    /**
     * The starting value for a newly created generator.
     *
     * @var int|null
     */
    public ?int $startingValue = null;

    /**
     * The increment value for a newly created generator.
     *
     * @var int|null
     */
    public ?int $incrementBy = null;

    /**
     * Add a new column to the blueprint.
     *
     * We override this method to ensure we are always working with our
     * custom FirebirdColumnDefinition class.
     *
     * @param  string  $type
     * @param  string  $name
     * @param  array  $parameters
     * @return FirebirdColumnDefinition
     */
    public function addColumn($type, $name, array $parameters = []): FirebirdColumnDefinition
    {
        return $this->addColumnDefinition(new FirebirdColumnDefinition(
            array_merge(compact('type', 'name'), $parameters)
        ));
    }

    /**
     * Add a new column definition to the blueprint.
     *
     * We override this protected method to provide a more specific return-type hint.
     * This resolves potential IDE confusion and provides better static analysis.
     *
     * @param  FirebirdColumnDefinition  $definition
     * @return FirebirdColumnDefinition
     */
    protected function addColumnDefinition($definition): FirebirdColumnDefinition
    {
        // The parent method does all the necessary work of adding the
        // column to the internal arrays. We just call it.
        parent::addColumnDefinition($definition);

        // The parent method returns the same $definition object it received.
        // We can simply return it here. Since we passed in a
        // FirebirdColumnDefinition, that's what will be returned.
        return $definition;
    }

    /**
     * Add the index commands fluently specified on columns.
     *
     * @return void
     */
    protected function addFluentIndexes(): void
    {
        foreach ($this->columns as $column) {
            // We only check for index types supported by Firebird.
            foreach (['primary', 'unique', 'index'] as $index) {
                if ($column->{$index} === true) {
                    $this->{$index}($column->name);
                    $column->{$index} = null;

                    continue 2;
                } elseif ($column->{$index} === false && $column->change) {
                    $this->{'drop'.ucfirst($index)}([$column->name]);
                    $column->{$index} = null;

                    continue 2;
                } elseif (isset($column->{$index})) {
                    $this->{$index}($column->name, $column->{$index});
                    $column->{$index} = null;

                    continue 2;
                }
            }
        }
    }

    //======================================================================
    // Firebird-Specific Object Management
    //======================================================================

    /**
     * Create a new trigger for the table.
     *
     * @param  string  $name  The name of the trigger.
     * @param  string  $event  The database event (e.g., 'AFTER INSERT', 'BEFORE UPDATE').
     * @param  string  $body  The PSQL body of the trigger.
     * @return Fluent
     */
    public function createTrigger(string $name, string $event, string $body): Fluent
    {
        return $this->addCommand('trigger', compact('name', 'event', 'body'));
    }

    /**
     * Drop an existing trigger from the table.
     *
     * @param  string  $name  The name of the trigger to drop.
     * @return Fluent
     */
    public function dropTrigger(string $name): Fluent
    {
        return $this->addCommand('dropTrigger', compact('name'));
    }

    /**
     * Create a new domain.
     *
     * @param  string  $name  The name of the domain.
     * @param  string  $type  The underlying data type for the domain.
     * @param  array  $options  Additional options like 'default', 'check', or 'collate'.
     * @return Fluent
     */
    public function createDomain(string $name, string $type, array $options = []): Fluent
    {
        return $this->addCommand('createDomain', array_merge(compact('name', 'type'), $options));
    }

    /**
     * Drop an existing domain.
     *
     * @param  string  $name  The name of the domain to drop.
     * @return Fluent
     */
    public function dropDomain(string $name): Fluent
    {
        return $this->addCommand('dropDomain', compact('name'));
    }

    /**
     * Create a new generator (sequence).
     *
     * @param  string  $name  The name of the generator.
     * @param  int|null  $startWith  The starting value for the generator.
     * @param  int|null  $incrementBy  The value by which the generator increments.
     * @return Fluent
     */
    public function createGenerator(string $name, ?int $startWith = null, ?int $incrementBy = null): Fluent
    {
        return $this->addCommand('createGenerator', compact('name', 'startWith', 'incrementBy'));
    }

    /**
     * Drop an existing generator (sequence).
     *
     * @param  string  $name  The name of the generator to drop.
     * @return Fluent
     */
    public function dropGenerator(string $name): Fluent
    {
        return $this->addCommand('dropGenerator', compact('name'));
    }

    /**
     * Add a check constraint to the table.
     *
     * @param  string  $name  The name of the check constraint.
     * @param  string  $expression  The condition for the constraint.
     * @return Fluent
     */
    public function createCheckConstraint(string $name, string $expression): Fluent
    {
        return $this->addCommand('check', compact('name', 'expression'));
    }

    /**
     * Drop a check constraint from the table.
     *
     * @param  string  $name  The name of the check constraint to drop.
     * @return Fluent
     */
    public function dropCheckConstraint(string $name): Fluent
    {
        return $this->addCommand('dropCheck', compact('name'));
    }

    //======================================================================
    // Comments
    //======================================================================

    /**
     * Add a comment to the most recent column.
     *
     * @param  string  $comment  The comment for the column.
     * @return static
     */
    public function comment($comment): self
    {
        if ($this->lastColumn) {
            $this->lastColumn->comment = $comment;
        }

        return $this;
    }

    /**
     * Set a comment for the table.
     *
     * @param  string  $comment  The comment for the table.
     * @return Fluent
     */
    public function tableComment(string $comment): Fluent
    {
        return $this->addCommand('tableComment', compact('comment'));
    }

    //======================================================================
    // Firebird-Specific Column Type Handling
    //======================================================================

    /**
     * Add a BLOB column with a specific subtype.
     *
     * @param  string  $name  The column name.
     * @param  string|null  $subtype  The subtype of the BLOB (e.g., 'TEXT').
     * @return ColumnDefinition
     */
    public function blob(string $name, ?string $subtype = 'TEXT'): ColumnDefinition
    {
        return $this->addColumn('blob', $name, compact('subtype'));
    }

    //======================================================================
    // Unsupported Column Type Handling
    //======================================================================

    /**
     * Handle unsupported JSON columns.
     *
     * @param  string  $column
     * @throws LogicException
     */
    public function json($column): void
    {
        throw new LogicException(
            'Firebird does not support native JSON columns. Use the text() column type and handle JSON parsing in your application layer.'
        );
    }

    /**
     * Handle unsupported JSONB columns.
     *
     * @param  string  $column
     */
    public function jsonb($column): void
    {
        $this->json($column);
    }

    /**
     * Handle unsupported UUID columns.
     *
     * @param  string  $column
     * @throws LogicException
     */
    public function uuid($column = 'uuid'): void
    {
        throw new LogicException(
            'Firebird does not support native UUID columns. Use char(36) instead.'
        );
    }

    /**
     * Handle unsupported IP Address columns.
     *
     * @param  string  $column
     * @throws LogicException
     */
    public function ipAddress($column = 'ip_address'): void
    {
        throw new LogicException(
            'Firebird does not support native IP Address columns. Use varchar(45) instead.'
        );
    }

    /**
     * Handle unsupported MAC Address columns.
     *
     * @param  string  $column
     * @throws LogicException
     */
    public function macAddress($column = 'mac_address'): void
    {
        throw new LogicException(
            'Firebird does not support native MAC Address columns. Use varchar(17) instead.'
        );
    }

    /**
     * Handle unsupported YEAR columns.
     *
     * @param  string  $column
     * @throws LogicException
     */
    public function year($column): void
    {
        throw new LogicException(
            'Firebird does not support native YEAR columns. Use smallint instead.'
        );
    }

    /**
     * Handle unsupported ENUM columns.
     *
     * @param  string  $column
     * @param  array  $allowed
     * @throws LogicException
     */
    public function enum($column, array $allowed): void
    {
        throw new LogicException(
            'Firebird does not support ENUM columns. Use varchar with a raw CHECK constraint instead.'
        );
    }

    /**
     * Handle unsupported SET columns.
     *
     * @param string $column
     * @param array $allowed
     * @throws LogicException
     */
    public function set($column, array $allowed): void
    {
        throw new LogicException('Firebird does not support SET column type.');
    }

    /**
     * Handle all unsupported spatial column types.
     *
     * @param string $column
     * @param string|null $subtype
     * @param int|null $srid
     * @throws LogicException
     */
    public function geometry($column, $subtype = null, $srid = 0): void
    {
        throw new LogicException('Firebird does not support spatial column types.');
    }

    public function point($column, $srid = null): void { $this->geometry($column, $srid); }
    public function lineString($column): void { $this->geometry($column); }
    public function polygon($column): void { $this->geometry($column); }
    public function geometryCollection($column): void { $this->geometry($column); }
    public function multiPoint($column): void { $this->geometry($column); }
    public function multiLineString($column): void { $this->geometry($column); }
    public function multiPolygon($column): void { $this->geometry($column); }

    /**
     * Handle unsupported FULLTEXT indexes.
     *
     * @param $columns
     * @param null $name
     * @param null $algorithm
     * @throws LogicException
     */
    public function fulltext($columns, $name = null, $algorithm = null): void
    {
        throw new LogicException(
            'Firebird does not support FULLTEXT indexes.'
        );
    }

    /**
     * Handle unsupported SPATIAL indexes.
     *
     * @param $columns
     * @param null $name
     * @param null $operatorClass
     * @throws LogicException
     */
    public function spatialIndex($columns, $name = null, $operatorClass = null): void
    {
        throw new LogicException(
            'Firebird does not support SPATIAL indexes.'
        );
    }
}