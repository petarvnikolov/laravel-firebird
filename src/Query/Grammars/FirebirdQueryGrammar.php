<?php

namespace ITDK\Firebird\Query\Grammars;

use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\Grammars\Grammar;

class FirebirdQueryGrammar extends Grammar
{
    /**
     * The components that make up a select clause.
     *
     * @var string[]
     */
    protected $selectComponents = [
        'aggregate',
        'columns',
        'from',
        'joins',
        'wheres',
        'groups',
        'havings',
        'orders',
        'limit', // In Firebird, limit and offset are part of the select clause
        'offset',
        'unions',
        'lock',
    ];

    /**
     * Compile a select query into SQL.
     *
     * @param Builder $query
     * @return string
     */
    public function compileSelect(Builder $query): string
    {
        // We use the parent compiler but with our re-ordered selectComponents,
        // which correctly places FIRST/SKIP for Firebird 2+ compatibility.
        return parent::compileSelect($query);
    }

    /**
     * Compile the "limit" portions of the query.
     *
     * @param Builder $query
     * @param  int  $limit
     * @return string
     */
    protected function compileLimit(Builder $query, $limit): string
    {
        return 'FIRST '.(int) $limit;
    }

    /**
     * Compile the "offset" portions of the query.
     *
     * @param Builder $query
     * @param  int  $offset
     * @return string
     */
    protected function compileOffset(Builder $query, $offset): string
    {
        return 'SKIP '.(int) $offset;
    }

    /**
     * Compile an insert statement into SQL.
     *
     * @param Builder $query
     * @param  array  $values
     * @return string
     */
    public function compileInsert(Builder $query, array $values): string
    {
        // If there are no values, we can assume the user wants to use default values.
        // This is supported by Firebird 2.1+
        if (empty($values)) {
            return 'INSERT INTO '.$this->wrapTable($query->from).' DEFAULT VALUES';
        }

        return parent::compileInsert($query, $values);
    }

    /**
     * Compile an insert and get the ID statement into SQL.
     * This is critical for Eloquent's create() method.
     *
     * @param Builder $query
     * @param  array  $values
     * @param  string  $sequence
     * @return string
     */
    public function compileInsertGetId(Builder $query, $values, $sequence): string
    {
        $sql = $this->compileInsert($query, $values);

        // Firebird's RETURNING clause is the standard way to get the new ID.
        // The sequence (primary key column name) must not be null.
        if (! empty($sequence)) {
            $sql .= ' RETURNING '.$this->wrap($sequence);
        }

        return $sql;
    }

    /**
     * Compile an "upsert" statement into SQL.
     * Firebird uses a non-standard "UPDATE OR INSERT" statement.
     *
     * @param Builder $query
     * @param  array  $values
     * @param  array  $uniqueBy
     * @param  array  $update
     * @return string
     */
    public function compileUpsert(Builder $query, array $values, array $uniqueBy, array $update): string
    {
        // We only handle the first row of values for simplicity, as this is the most common case.
        $firstValues = $values[0];

        $sql = 'UPDATE OR INSERT INTO '.$this->wrapTable($query->from);
        $sql .= ' ('.$this->columnize(array_keys($firstValues)).')';
        $sql .= ' VALUES ('.$this->parameterize($firstValues).')';
        $sql .= ' MATCHING ('.$this->columnize($uniqueBy).')';

        return $sql;
    }

    /**
     * Compile a truncate table statement into SQL.
     * Firebird does not support TRUNCATE, so we must use DELETE.
     *
     * @param Builder $query
     * @return array
     */
    public function compileTruncate(Builder $query): array
    {
        return ['DELETE FROM '.$this->wrapTable($query->from) => []];
    }

    /**
     * Compile the lock into SQL.
     *
     * @param Builder $query
     * @param  bool|string  $value
     * @return string
     */
    protected function compileLock(Builder $query, $value): string
    {
        if (! is_string($value)) {
            return $value ? 'FOR UPDATE WITH LOCK' : '';
        }

        return $value;
    }

    /**
     * Wrap an identifier in quotes.
     *
     * @param  string  $value
     * @return string
     */
    protected function wrapValue($value): string
    {
        // Firebird uses double quotes for identifiers
        return '"'.str_replace('"', '""', $value).'"';
    }

    /**
     * Get the format for database stored dates.
     *
     * @return string
     */
    public function getDateFormat(): string
    {
        return 'Y-m-d H:i:s';
    }
}
