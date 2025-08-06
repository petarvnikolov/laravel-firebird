<?php

namespace PetarNikolov\Firebird\Query;

use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\Expression;

class FirebirdQueryBuilder extends Builder
{
    /**
     * The query plan.
     *
     * @var string
     */
    public string $plan;

    /**
     * Set the table for the query to be a selectable-stored procedure.
     *
     * This allows for expressive, chainable queries against Firebird's stored procedures.
     *
     * Example:
     * ```
     * DB::fromProcedure('GET_EMPLOYEES', ['SALES'])->where('SALARY', '>', 50000)->get();
     * ```
     *
     * @param  string  $procedure
     * @param  array  $bindings
     * @return $this
     */
    public function fromProcedure(string $procedure, array $bindings = []): FirebirdQueryBuilder
    {
        // We will format the procedure call as a raw expression.
        // The grammar knows how to handle raw expressions correctly in the 'from' clause.
        $grammar = $this->getGrammar();

        // Create the placeholder string for the bindings, e.g., "(?, ?, ?)"
        $placeholder = $grammar->parameterize($bindings);

        // Wrap the procedure name in quotes to respect case-sensitivity.
        $procedure = $grammar->wrap($procedure);

        // Set the "from" clause to the raw procedure call expression.
        $this->from = new Expression("$procedure ($placeholder)");

        // Add the bindings for the procedure's parameters to the query.
        // These will be merged with any other bindings (e.g., from 'where' clauses).
        $this->addBinding($bindings, 'from');

        return $this;
    }

    /**
     * Specify a query plan for the query.
     *
     * @param  string  $plan
     * @return $this
     */
    public function plan(string $plan): FirebirdQueryBuilder
    {
        $this->plan = $plan;

        return $this;
    }
}
