<?php

namespace PetarNikolov\Firebird\Query\Processors;

use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\Processors\Processor;

use function is_object;
use function strtoupper;
use function is_numeric;

/**
 * The query processor for Firebird, providing Firebird-specific implementations for processing query results.
 */
class FirebirdProcessor extends Processor
{
    /**
     * Process the results of a SELECT query by converting column names to lowercase.
     *
     * @param Builder $query
     * @param array $results
     * @return array
     */
    public function processSelect(Builder $query, $results): array
    {
        return array_map(function ($result) {
            $result = (array) $result;
            return (object) array_change_key_case($result);
        }, $results);
    }

    /**
     * Process the result of an INSERT query with a RETURNING clause and return the generated ID.
     *
     * @param Builder $query
     * @param string $sql
     * @param array $values
     * @param string|null $sequence
     * @return int
     */
    public function processInsertGetId(Builder $query, $sql, $values, $sequence = null): int
    {
        $result = $query->getConnection()->selectFromWriteConnection($sql, $values);

        $sequence = $sequence ?: 'id';
        $id = is_object($result[0]) ? $result[0]->{strtoupper($sequence)} : null;

        return is_numeric($id) ? (int) $id : $id;
    }

    /**
     * Process and format the results of a column listing query for compatibility with Laravel.
     *
     * @param array $results
     * @return array
     */
    public function processColumnListing(array $results): array
    {
        return array_map(function ($result) {
            return trim(((object) $result)->{'RDB$FIELD_NAME'});
        }, $results);
    }
}