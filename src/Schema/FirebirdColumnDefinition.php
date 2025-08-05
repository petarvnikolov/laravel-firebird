<?php

namespace ITDK\Firebird\Schema;

use Illuminate\Database\Schema\ColumnDefinition;
use LogicException;

class FirebirdColumnDefinition extends ColumnDefinition
{
    /**
     * The name of a custom generator (sequence) to use for auto-incrementing.
     *
     * @var string|null
     */
    public ?string $generator = null;

    /**
     * The starting value for a newly created generator.
     *
     * @var int|null
     */
    public ?int $incrementFrom = null;

    /**
     * The increment value for a newly created generator.
     *
     * @var int|null
     */
    public ?int $incrementBy = null;

    /**
     * Indicates whether auto-increment functionality is enabled.
     *
     * @var bool
     */
    public bool $autoIncrement = false;

    /**
     * Specify that the column is an auto-incrementing column.
     *
     * @param string|null $generatorName The name of a pre-existing generator to use.
     * @return $this
     */
    public function autoIncrement(string $generatorName = null): self
    {
        $this->autoIncrement = true;

        if ($generatorName) {
            $this->generator = $generatorName;
        }

        return $this;
    }

    /**
     * Specify the starting value for a new auto-incrementing column's sequence.
     *
     * @param  int  $value
     * @return $this
     * @throws LogicException
     */
    public function incrementFrom(int $value): self
    {
        if (isset($this->generator)) {
            throw new LogicException('The incrementFrom() method cannot be used when a custom generator is specified.');
        }

        $this->incrementFrom = $value;

        return $this;
    }

    /**
     * Specify the increment value for a new auto-incrementing column's sequence.
     *
     * @param int $value
     * @return $this
     * @throws LogicException
     */
    public function incrementBy(int $value): self
    {
        if (isset($this->generator)) {
            throw new LogicException('The incrementBy() method cannot be used when a custom generator is specified.');
        }

        $this->incrementBy = $value;

        return $this;
    }
}
