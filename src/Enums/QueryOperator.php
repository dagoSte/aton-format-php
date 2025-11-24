<?php

declare(strict_types=1);

namespace Aton\Enums;

/**
 * Query operators for ATON query language
 */
enum QueryOperator: string
{
    case EQ = '=';
    case NEQ = '!=';
    case LT = '<';
    case GT = '>';
    case LTE = '<=';
    case GTE = '>=';
    case LIKE = 'LIKE';
    case IN = 'IN';
    case NOT_IN = 'NOT IN';
    case BETWEEN = 'BETWEEN';
}
