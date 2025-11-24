<?php

declare(strict_types=1);

namespace Aton;

use Aton\Compression\CompressionEngine;
use Aton\Enums\ATONType;
use Aton\Enums\CompressionMode;
use Aton\Exceptions\ATONEncodingException;
use Aton\Exceptions\ATONQueryException;

/**
 * ATON Encoder - Encodes PHP arrays to ATON format
 */
class Encoder
{
    private bool $optimize;
    private CompressionMode $compression;
    private bool $queryable;
    private bool $validate;
    private CompressionEngine $compressionEngine;
    private QueryEngine $queryEngine;

    public function __construct(
        bool $optimize = true,
        CompressionMode $compression = CompressionMode::BALANCED,
        bool $queryable = false,
        bool $validate = true
    ) {
        $this->optimize = $optimize;
        $this->compression = $compression;
        $this->queryable = $queryable;
        $this->validate = $validate;
        $this->compressionEngine = new CompressionEngine($compression);
        $this->queryEngine = new QueryEngine();
    }

    /**
     * Encode data to ATON format
     *
     * @param array<string, array> $data
     */
    public function encode(array $data, bool $compress = true): string
    {
        try {
            if ($this->validate) {
                $this->validateData($data);
            }

            $compressedData = $data;
            $dictionary = [];

            if ($compress && $this->compression !== CompressionMode::FAST) {
                $result = $this->compressionEngine->compress($data);
                $compressedData = $result['compressed'];
                $dictionary = $result['metadata']['dictionary'] ?? [];
            }

            $parts = [];

            if (!empty($dictionary)) {
                $parts[] = $this->formatDictionary($dictionary);
                $parts[] = '';
            }

            foreach ($compressedData as $tableName => $records) {
                if (!is_array($records)) {
                    continue;
                }

                $schema = !empty($records) ? $this->inferSchema($records[0]) : [];
                $defaults = $this->optimize ? $this->inferDefaults($records) : [];

                $parts[] = $this->formatSchema($schema);

                if (!empty($defaults)) {
                    $parts[] = $this->formatDefaults($defaults);
                }

                if ($this->queryable) {
                    $parts[] = "@queryable[{$tableName}]";
                }

                $parts[] = '';
                $parts[] = "{$tableName}(" . count($records) . "):";

                foreach ($records as $record) {
                    $row = $this->formatRecord($record, $schema, $defaults);
                    $parts[] = '  ' . $row;
                }
            }

            return implode("\n", $parts);

        } catch (\Throwable $e) {
            throw new ATONEncodingException("Encoding failed: " . $e->getMessage());
        }
    }

    /**
     * Encode with query filter
     */
    public function encodeWithQuery(array $data, string $queryString): string
    {
        try {
            $query = $this->queryEngine->parse("@query[{$queryString}]");
            $filteredRecords = $this->queryEngine->execute($data, $query);
            $filteredData = [$query->table => $filteredRecords];

            $aton = $this->encode($filteredData);
            return "@query[{$queryString}]\n\n{$aton}";

        } catch (\Throwable $e) {
            throw new ATONQueryException("Query encoding failed: " . $e->getMessage());
        }
    }

    /**
     * Estimate token count
     */
    public function estimateTokens(string $text): int
    {
        $words = count(preg_split('/\s+/', $text));
        $chars = strlen($text);
        $punctuation = preg_match_all('/[,.;:()\[\]{}]/', $text);

        return (int) floor($chars / 4 + $punctuation / 2 + $words / 3);
    }

    /**
     * Get compression statistics
     *
     * @return array{originalTokens: int, compressedTokens: int, compressionRatio: float, modeUsed: string, dictionarySize: int, encodingTimeMs: float, savingsPercent: float}
     */
    public function getCompressionStats(array $originalData): array
    {
        $startTime = microtime(true);

        $originalAton = $this->encode($originalData, false);
        $originalTokens = $this->estimateTokens($originalAton);

        $result = $this->compressionEngine->compress($originalData);
        $compressedAton = $this->encode($result['compressed'], true);
        $compressedTokens = $this->estimateTokens($compressedAton);

        return [
            'originalTokens' => $originalTokens,
            'compressedTokens' => $compressedTokens,
            'compressionRatio' => $compressedTokens / $originalTokens,
            'modeUsed' => $this->compression->value,
            'dictionarySize' => count($result['metadata']['dictionary'] ?? []),
            'encodingTimeMs' => (microtime(true) - $startTime) * 1000,
            'savingsPercent' => (($originalTokens - $compressedTokens) / $originalTokens) * 100,
        ];
    }

    private function validateData(array $data): void
    {
        if (empty($data)) {
            throw new ATONEncodingException('Data must not be empty');
        }

        foreach ($data as $tableName => $records) {
            if (!is_string($tableName)) {
                throw new ATONEncodingException('Table names must be strings');
            }
            if (!is_array($records)) {
                throw new ATONEncodingException("Table '{$tableName}' must be an array");
            }
            foreach ($records as $i => $record) {
                if (!is_array($record)) {
                    throw new ATONEncodingException("Record {$i} in '{$tableName}' must be an array");
                }
            }
        }
    }

    private function formatDictionary(array $dictionary): string
    {
        $entries = [];
        ksort($dictionary);
        foreach ($dictionary as $key => $value) {
            $escaped = str_replace('"', '\\"', $value);
            $entries[] = "{$key}:\"{$escaped}\"";
        }
        return '@dict[' . implode(', ', $entries) . ']';
    }

    private function formatSchema(array $schema): string
    {
        $fields = array_map(fn($s) => "{$s[0]}:{$s[1]}", $schema);
        return '@schema[' . implode(', ', $fields) . ']';
    }

    private function formatDefaults(array $defaults): string
    {
        $entries = [];
        ksort($defaults);
        foreach ($defaults as $key => $value) {
            if (is_string($value)) {
                $escaped = str_replace('"', '\\"', $value);
                $entries[] = "{$key}:\"{$escaped}\"";
            } elseif (is_bool($value)) {
                $entries[] = "{$key}:" . ($value ? 'true' : 'false');
            } elseif ($value === null) {
                $entries[] = "{$key}:null";
            } else {
                $entries[] = "{$key}:{$value}";
            }
        }
        return '@defaults[' . implode(', ', $entries) . ']';
    }

    private function formatRecord(array $record, array $schema, array $defaults): string
    {
        $values = [];

        foreach ($schema as [$fieldName, $type]) {
            $value = $record[$fieldName] ?? null;

            if (array_key_exists($fieldName, $defaults) && $value === $defaults[$fieldName]) {
                continue;
            }

            if ($value === null) {
                $values[] = 'null';
            } elseif (is_bool($value)) {
                $values[] = $value ? 'true' : 'false';
            } elseif (is_string($value)) {
                if (str_starts_with($value, '#')) {
                    $values[] = $value;
                } else {
                    $escaped = str_replace('"', '\\"', $value);
                    $values[] = "\"{$escaped}\"";
                }
            } else {
                $values[] = (string) $value;
            }
        }

        return implode(', ', $values);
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
}
