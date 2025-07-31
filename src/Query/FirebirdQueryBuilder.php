<?php

namespace ITDK\Firebird\Query;

use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\Expression;

class FirebirdQueryBuilder extends Builder
{
    /**
     * Set the table for the query to be a selectable stored procedure.
     *
     * @param  string  $procedure
     * @param  array  $bindings
     * @return $this
     */
    public function fromProcedure(string $procedure, array $bindings = [])
    {
        // We will format the procedure call as a raw expression.
        // The grammar knows how to handle raw expressions correctly.
        $grammar = $this->getGrammar();

        // Create the placeholder string, e.g., "(?, ?, ?)"
        $placeholder = $grammar->parameterize($bindings);

        // Wrap the procedure name in quotes
        $procedure = $grammar->wrap($procedure);

        // Set the "from" clause to the raw procedure call
        $this->from = new Expression("{$procedure} ({$placeholder})");

        // Add the bindings for the procedure's parameters
        $this->addBinding($bindings, 'from');

        return $this;
    }
}
