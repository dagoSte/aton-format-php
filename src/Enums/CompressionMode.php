<?php

declare(strict_types=1);

namespace Aton\Enums;

/**
 * Compression modes for ATON encoding
 */
enum CompressionMode: string
{
    case FAST = 'fast';
    case BALANCED = 'balanced';
    case ULTRA = 'ultra';
    case ADAPTIVE = 'adaptive';
}
