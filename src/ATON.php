<?php

declare(strict_types=1);

namespace Aton;

use Aton\Enums\CompressionMode;

/**
 * ATON - Adaptive Token-Oriented Notation
 *
 * Main facade class for easy access to ATON functionality
 *
 * @version 2.0.2
 * @author Stefano D'Agostino
 * @license MIT
 */
class ATON
{
    public const VERSION = '2.0.2';

    private static ?Encoder $encoder = null;
    private static ?Decoder $decoder = null;
    private static ?QueryEngine $queryEngine = null;

    /**
     * Encode data to ATON format
     *
     * @param array<string, array> $data
     */
    public static function encode(
        array $data,
        bool $compress = true,
        CompressionMode $compression = CompressionMode::BALANCED
    ): string {
        $encoder = new Encoder(compression: $compression);
        return $encoder->encode($data, $compress);
    }

    /**
     * Decode ATON string to array
     *
     * @return array<string, array>
     */
    public static function decode(string $atonString): array
    {
        self::$decoder ??= new Decoder();
        return self::$decoder->decode($atonString);
    }

    /**
     * Encode with query filter
     */
    public static function encodeWithQuery(array $data, string $queryString): string
    {
        self::$encoder ??= new Encoder();
        return self::$encoder->encodeWithQuery($data, $queryString);
    }

    /**
     * Get compression statistics
     */
    public static function getCompressionStats(
        array $data,
        CompressionMode $compression = CompressionMode::BALANCED
    ): array {
        $encoder = new Encoder(compression: $compression);
        return $encoder->getCompressionStats($data);
    }

    /**
     * Create a new encoder instance
     */
    public static function createEncoder(
        bool $optimize = true,
        CompressionMode $compression = CompressionMode::BALANCED,
        bool $queryable = false,
        bool $validate = true
    ): Encoder {
        return new Encoder($optimize, $compression, $queryable, $validate);
    }

    /**
     * Create a new decoder instance
     */
    public static function createDecoder(bool $validate = true): Decoder
    {
        return new Decoder($validate);
    }

    /**
     * Create a new stream encoder instance
     */
    public static function createStreamEncoder(
        int $chunkSize = 100,
        CompressionMode $compression = CompressionMode::BALANCED
    ): StreamEncoder {
        return new StreamEncoder($chunkSize, $compression);
    }

    /**
     * Create a new query engine instance
     */
    public static function createQueryEngine(): QueryEngine
    {
        return new QueryEngine();
    }
}
