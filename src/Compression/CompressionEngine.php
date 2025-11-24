<?php

declare(strict_types=1);

namespace Aton\Compression;

use Aton\Enums\CompressionMode;

/**
 * Compression engine for ATON
 */
class CompressionEngine
{
    private CompressionMode $mode;

    public function __construct(CompressionMode $mode = CompressionMode::BALANCED)
    {
        $this->mode = $mode;
    }

    /**
     * Compress data
     *
     * @return array{compressed: array, metadata: array{dictionary: array, encodingTimeMs?: float}}
     */
    public function compress(array $data): array
    {
        $startTime = microtime(true);

        $result = match ($this->mode) {
            CompressionMode::FAST => $this->compressFast($data),
            CompressionMode::BALANCED => $this->compressBalanced($data),
            CompressionMode::ULTRA => $this->compressUltra($data),
            CompressionMode::ADAPTIVE => $this->compressAdaptive($data),
        };

        $result['metadata']['encodingTimeMs'] = (microtime(true) - $startTime) * 1000;
        return $result;
    }

    private function compressFast(array $data): array
    {
        return [
            'compressed' => $data,
            'metadata' => ['dictionary' => []],
        ];
    }

    private function compressBalanced(array $data): array
    {
        $algo = new DictionaryCompression(5, 3);
        $result = $algo->compress($data);
        return [
            'compressed' => $result['compressed'],
            'metadata' => ['dictionary' => $result['dictionary']],
        ];
    }

    private function compressUltra(array $data): array
    {
        $algo = new DictionaryCompression(3, 2);
        $result = $algo->compress($data);
        return [
            'compressed' => $result['compressed'],
            'metadata' => ['dictionary' => $result['dictionary']],
        ];
    }

    private function compressAdaptive(array $data): array
    {
        $size = strlen(json_encode($data));

        if ($size < 1000) {
            return $this->compressFast($data);
        } elseif ($size < 10000) {
            return $this->compressBalanced($data);
        } else {
            return $this->compressUltra($data);
        }
    }
}
