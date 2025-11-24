<?php

declare(strict_types=1);

namespace Aton;

use Aton\Enums\ATONType;
use Aton\Enums\CompressionMode;
use Aton\Exceptions\ATONEncodingException;
use Generator;

/**
 * Streaming encoder for large datasets
 */
class StreamEncoder
{
    private int $chunkSize;
    private CompressionMode $compressionMode;
    private Encoder $baseEncoder;

    public function __construct(
        int $chunkSize = 100,
        CompressionMode $compression = CompressionMode::BALANCED
    ) {
        $this->chunkSize = $chunkSize;
        $this->compressionMode = $compression;
        $this->baseEncoder = new Encoder(compression: $compression);
    }

    /**
     * Stream encode data in chunks
     *
     * @param array<string, array> $data
     * @return Generator<array{chunkId: int, totalChunks: int, data: string, isFirst: bool, isLast: bool, metadata: array}>
     */
    public function streamEncode(array $data, ?string $tableName = null): Generator
    {
        if ($tableName === null) {
            $keys = array_keys($data);
            if (count($keys) !== 1) {
                throw new ATONEncodingException('Multiple tables, specify tableName');
            }
            $tableName = $keys[0];
        }

        $records = $data[$tableName];
        if (!is_array($records)) {
            throw new ATONEncodingException("Table '{$tableName}' must be an array");
        }

        $totalRecords = count($records);
        $totalChunks = (int) ceil($totalRecords / $this->chunkSize);

        $schema = !empty($records) ? $this->inferSchema($records[0]) : [];
        $defaults = $this->inferDefaults($records);

        for ($chunkId = 0; $chunkId < $totalChunks; $chunkId++) {
            $startIdx = $chunkId * $this->chunkSize;
            $endIdx = min($startIdx + $this->chunkSize, $totalRecords);
            $chunkRecords = array_slice($records, $startIdx, $endIdx - $startIdx);

            if ($chunkId === 0) {
                $chunkData = [$tableName => $chunkRecords];
                $atonChunk = $this->baseEncoder->encode($chunkData);
            } else {
                $atonChunk = $this->encodeRowsOnly($chunkRecords, $schema, $defaults, $tableName);
            }

            yield [
                'chunkId' => $chunkId,
                'totalChunks' => $totalChunks,
                'data' => $atonChunk,
                'isFirst' => $chunkId === 0,
                'isLast' => $chunkId === $totalChunks - 1,
                'metadata' => [
                    'table' => $tableName,
                    'recordsInChunk' => count($chunkRecords),
                    'startIdx' => $startIdx,
                    'endIdx' => $endIdx,
                    'totalRecords' => $totalRecords,
                    'progress' => ($chunkId + 1) / $totalChunks,
                ],
            ];
        }
    }

    /**
     * @return array<array{string, string}>
     */
    private function inferSchema(array $record): array
    {
        $schema = [];
        foreach ($record as $key => $value) {
            $schema[] = [$key, $this->inferType($value)];
        }
        return $schema;
    }

    private function inferDefaults(array $records): array
    {
        if (empty($records)) {
            return [];
        }

        $defaults = [];
        $sampleSize = min(100, count($records));
        $fieldValues = [];

        foreach (array_slice($records, 0, $sampleSize) as $record) {
            foreach ($record as $key => $value) {
                $fieldValues[$key][] = $value;
            }
        }

        foreach ($fieldValues as $field => $values) {
            $valueCounts = [];
            foreach ($values as $val) {
                $key = json_encode($val);
                $valueCounts[$key] = ($valueCounts[$key] ?? 0) + 1;
            }

            $maxCount = 0;
            $mostCommon = null;
            foreach ($valueCounts as $val => $count) {
                if ($count > $maxCount) {
                    $maxCount = $count;
                    $mostCommon = json_decode((string) $val, true);
                }
            }

            if ($maxCount / count($values) > 0.6) {
                $defaults[$field] = $mostCommon;
            }
        }

        return $defaults;
    }

    private function inferType(mixed $value): string
    {
        if ($value === null) return ATONType::NULL->value;
        if (is_bool($value)) return ATONType::BOOL->value;
        if (is_int($value)) return ATONType::INT->value;
        if (is_float($value)) return ATONType::FLOAT->value;
        if (is_string($value)) return ATONType::STR->value;
        if (is_array($value)) {
            return array_is_list($value) ? ATONType::ARRAY->value : ATONType::OBJECT->value;
        }
        return ATONType::STR->value;
    }

    private function encodeRowsOnly(array $records, array $schema, array $defaults, string $tableName): string
    {
        $lines = ["\n{$tableName}+(" . count($records) . "):"];

        foreach ($records as $record) {
            $values = [];
            foreach ($schema as [$fieldName, $type]) {
                $value = $record[$fieldName] ?? null;
                if (array_key_exists($fieldName, $defaults) && $value === $defaults[$fieldName]) {
                    continue;
                }
                $values[] = $this->formatValue($value);
            }
            if (!empty($values)) {
                $lines[] = '  ' . implode(', ', $values);
            }
        }

        return implode("\n", $lines);
    }

    private function formatValue(mixed $value): string
    {
        if ($value === null) return 'null';
        if (is_bool($value)) return $value ? 'true' : 'false';
        if (is_string($value)) {
            $escaped = str_replace('"', '\\"', $value);
            return "\"{$escaped}\"";
        }
        return (string) $value;
    }
}
