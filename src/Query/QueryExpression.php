<?php

declare(strict_types=1);

namespace Aton\Query;

use Aton\Enums\LogicalOperator;

/**
 * Represents a compound query expression
 */
class QueryExpression
{
    /**
     * @param array<QueryCondition|QueryExpression> $conditions
     */
    public function __construct(
        public readonly array $conditions,
        public readonly LogicalOperator $logicalOp = LogicalOperator::AND
    ) {}

    /**
     * Evaluate the expression against a record
     */
    public function evaluate(array $record): bool
    {
        $results = array_map(
            fn($item) => $item->evaluate($record),
            $this->conditions
        );

        return match ($this->logicalOp) {
            LogicalOperator::AND => !in_array(false, $results, true),
            LogicalOperator::OR => in_array(true, $results, true),
            LogicalOperator::NOT => !$results[0],
        };
    }
}
