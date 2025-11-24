<?php

declare(strict_types=1);

namespace Aton\Enums;

/**
 * Sort order for query results
 */
enum SortOrder: string
{
    case ASC = 'ASC';
    case DESC = 'DESC';
}
