<?php

namespace PetarNikolov\Firebird\Query\Grammars;

use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\Grammars\Grammar;
use Illuminate\Support\Str;
use RuntimeException;

use function str_replace;
use function is_string;
use function is_null;
use function array_keys;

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
        // 'limit' and 'offset' are handled in compileColumns() for correct Firebird syntax.
        'unions',
        'plan', // Add the new plan component
        'lock',
    ];

    /**
     * All the available clause operators.
     *
     * @var string[]
     */
    protected $operators = [
        '=', '<', '>', '<=', '>=', '<>', '!=',
        'like', 'not like', 'between', 'not between',
        'containing', 'not containing', 'starting with', 'not starting with',
        'similar to', 'not similar to', 'is distinct from', 'is not distinct from',
    ];

    /**
     * The grammar specific bitwise operators.
     *
     * @var array
     */
    protected $bitwiseOperators = [
        '&' => 'BIN_AND',
        '|' => 'BIN_OR',
        '^' => 'BIN_XOR',
    ];

    /**
     * Compile the columns for the query.
     * We override this to inject FIRST and SKIP at the correct position.
     *
     * @param Builder $query
     * @param  array  $columns
     * @return string|null
     */
    protected function compileColumns(Builder $query, $columns): ?string
    {
        if (! is_null($query->aggregate)) {
            return null;
        }

        $select = $query->distinct ? 'select distinct ' : 'select ';

        // Firebird requires FIRST and SKIP to be between SELECT and the column list.
        if ($query->limit > 0) {
            $select .= $this->compileLimit($query, $query->limit).' ';
        }

        if ($query->offset > 0) {
            $select .= $this->compileOffset($query, $query->offset).' ';
        }

        return $select.$this->columnize($columns);
    }

    /**
     * Compile an aggregated select clause.
     *
     * @param Builder $query
     * @param  array  $aggregate
     * @return string
     */
    protected function compileAggregate(Builder $query, $aggregate): string
    {
        // Wrap `aggregate` in double quotes to ensure the resultset returns the
        // column name as a lowercase string. This resolves compatibility with
        // the framework's paginator.
        return Str::replaceLast(
            'as aggregate', 'as "aggregate"', parent::compileAggregate($query, $aggregate)
        );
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
        if (empty($values)) {
            return 'INSERT INTO '.$this->wrapTable($query->from).' DEFAULT VALUES';
        }

        return parent::compileInsert($query, $values);
    }

    /**
     * Compile an insert and get an ID statement into SQL.
     *
     * @param Builder $query
     * @param  array  $values
     * @param  string  $sequence
     * @return string
     */
    public function compileInsertGetId(Builder $query, $values, $sequence): string
    {
        $sql = $this->compileInsert($query, $values);

        if (! empty($sequence)) {
            $sql .= ' RETURNING '.$this->wrap($sequence);
        }

        return $sql;
    }

    /**
     * Compile an "upsert" statement into SQL.
     *
     * @param Builder $query
     * @param  array  $values
     * @param  array  $uniqueBy
     * @param  array  $update
     * @return string
     */
    public function compileUpsert(Builder $query, array $values, array $uniqueBy, array $update): string
    {
        $firstValues = $values[0];

        $sql = 'UPDATE OR INSERT INTO '.$this->wrapTable($query->from);
        $sql .= ' ('.$this->columnize(array_keys($firstValues)).')';
        $sql .= ' VALUES ('.$this->parameterize($firstValues).')';
        $sql .= ' MATCHING ('.$this->columnize($uniqueBy).')';

        return $sql;
    }

    /**
     * Compile a truncate table statement into SQL.
     *
     * @param Builder $query
     * @return array
     */
    public function compileTruncate(Builder $query): array
    {
        return ['DELETE FROM '.$this->wrapTable($query->from) => []];
    }

    /**
     * Compile an update statement with joins into SQL.
     *
     * @param Builder $query
     * @param  string  $table
     * @param  string  $columns
     * @param  string  $where
     * @return string
     *
     * @throws RuntimeException
     */
    protected function compileUpdateWithJoins(Builder $query, $table, $columns, $where): string
    {
        throw new RuntimeException('Firebird does not support UPDATE statements with JOIN clauses directly. Use subqueries instead.');
    }

    /**
     * Compile a delete statement with joins into SQL.
     *
     * @param Builder $query
     * @param  string  $table
     * @param  string  $where
     * @return string
     *
     * @throws RuntimeException
     */
    protected function compileDeleteWithJoins(Builder $query, $table, $where): string
    {
        throw new RuntimeException('Firebird does not support DELETE statements with JOIN clauses directly. Use subqueries instead.');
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
     * Compile the query plan.
     *
     * @param  Builder  $query
     * @param  string  $plan
     * @return string
     */
    protected function compilePlan(Builder $query, string $plan): string
    {
        return 'PLAN ('.$plan.')';
    }

    /**
     * Compile a date based where clause.
     *
     * @param  string  $type
     * @param Builder $query
     * @param  array  $where
     * @return string
     */
    protected function dateBasedWhere($type, Builder $query, $where): string
    {
        $value = $this->parameter($where['value']);

        return 'EXTRACT('.$type.' FROM '.$this->wrap($where['column']).') '.$where['operator'].' '.$value;
    }

    /**
     * Compile the random statement into SQL.
     *
     * @param  string  $seed
     * @return string
     */
    public function compileRandom($seed): string
    {
        return 'RAND()';
    }

    /**
     * Wrap a union subquery in parentheses.
     *
     * @param  string  $sql
     * @return string
     */
    protected function wrapUnion($sql): string
    {
        // Firebird does not require UNION subqueries to be wrapped.
        return $sql;
    }

    /**
     * Wrap an identifier in quotes.
     *
     * @param  string  $value
     * @return string
     */
    protected function wrapValue($value): string
    {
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
