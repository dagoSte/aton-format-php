<?php

declare(strict_types=1);

namespace Aton\Enums;

/**
 * Logical operators for query expressions
 */
enum LogicalOperator: string
{
    case AND = 'AND';
    case OR = 'OR';
    case NOT = 'NOT';
}
