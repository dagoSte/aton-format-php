<?php

declare(strict_types=1);

namespace Aton\Query;

use Aton\Enums\SortOrder;

/**
 * Represents a parsed query
 */
class ParsedQuery
{
    public function __construct(
        public readonly string $table,
        public readonly ?array $selectFields = null,
        public readonly ?QueryExpression $whereExpression = null,
        public readonly ?string $orderBy = null,
        public readonly SortOrder $orderDirection = SortOrder::ASC,
        public readonly ?int $limit = null,
        public readonly int $offset = 0
    ) {}
}
