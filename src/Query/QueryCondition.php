<?php

declare(strict_types=1);

namespace Aton\Query;

use Aton\Enums\QueryOperator;

/**
 * Represents a single query condition
 */
class QueryCondition
{
    public function __construct(
        public readonly string $field,
        public readonly QueryOperator $operator,
        public readonly mixed $value,
        public readonly mixed $value2 = null
    ) {}

    /**
     * Evaluate the condition against a record
     */
    public function evaluate(array $record): bool
    {
        if (!array_key_exists($this->field, $record)) {
            return false;
        }

        $recordValue = $record[$this->field];

        return match ($this->operator) {
            QueryOperator::EQ => $recordValue === $this->value,
            QueryOperator::NEQ => $recordValue !== $this->value,
            QueryOperator::LT => $recordValue < $this->value,
            QueryOperator::GT => $recordValue > $this->value,
            QueryOperator::LTE => $recordValue <= $this->value,
            QueryOperator::GTE => $recordValue >= $this->value,
            QueryOperator::LIKE => $this->evaluateLike($recordValue),
            QueryOperator::IN => in_array($recordValue, (array) $this->value, true),
            QueryOperator::NOT_IN => !in_array($recordValue, (array) $this->value, true),
            QueryOperator::BETWEEN => $recordValue >= $this->value && $recordValue <= $this->value2,
        };
    }

    private function evaluateLike(mixed $recordValue): bool
    {
        $pattern = str_replace(['%', '_'], ['.*', '.'], (string) $this->value);
        return (bool) preg_match('/^' . $pattern . '$/i', (string) $recordValue);
    }
}
