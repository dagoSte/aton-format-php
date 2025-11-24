<?php

declare(strict_types=1);

namespace Aton;

use Aton\Exceptions\ATONDecodingException;

/**
 * ATON Decoder - Decodes ATON format to PHP arrays
 */
class Decoder
{
    private bool $validate;
    private array $dictionary = [];

    public function __construct(bool $validate = true)
    {
        $this->validate = $validate;
    }

    /**
     * Decode ATON string to array
     *
     * @return array<string, array>
     */
    public function decode(string $atonString): array
    {
        try {
            // Use rtrim to preserve data rows that are whitespace-only (all defaults)
            $lines = explode("\n", rtrim($atonString, "\r\n"));
            $result = [];
            $currentTable = null;
            $schema = [];
            $defaults = [];
            $expectedRecords = 0;
            $recordsFound = 0;
            $inTable = false;

            foreach ($lines as $line) {
                $trimmedLine = trim($line);

                if (str_starts_with($trimmedLine, '@dict')) {
                    $this->dictionary = $this->parseDictionary($trimmedLine);
                    $inTable = false;
                } elseif (str_starts_with($trimmedLine, '@schema')) {
                    $schema = $this->parseSchema($trimmedLine);
                    $inTable = false;
                } elseif (str_starts_with($trimmedLine, '@defaults')) {
                    $defaults = $this->parseDefaults($trimmedLine);
                    $inTable = false;
                } elseif (str_starts_with($trimmedLine, '@query') || str_starts_with($trimmedLine, '@queryable')) {
                    $inTable = false;
                    continue;
                } elseif (str_contains($trimmedLine, '(') && str_ends_with($trimmedLine, '):') && !str_contains($trimmedLine, '+(')) {
                    // Parse table header like "users(3):"
                    if (preg_match('/^([a-zA-Z_][a-zA-Z0-9_]*)\((\d+)\):$/', $trimmedLine, $matches)) {
                        $currentTable = $matches[1];
                        $expectedRecords = (int) $matches[2];
                        $recordsFound = 0;
                        $result[$currentTable] = [];
                        $inTable = true;
                    }
                } elseif (str_contains($trimmedLine, '+(') && str_ends_with($trimmedLine, '):')) {
                    // Continuation chunk - just update expected count
                    if (preg_match('/\+\((\d+)\):$/', $trimmedLine, $matches)) {
                        $expectedRecords = (int) $matches[1];
                        $recordsFound = 0;
                    }
                    continue;
                } elseif ($inTable && $currentTable !== null && $recordsFound < $expectedRecords) {
                    // This is a data row (may be empty if all defaults)
                    $record = $this->parseRecord($trimmedLine, $schema, $defaults);
                    if ($record !== null) {
                        $result[$currentTable][] = $record;
                        $recordsFound++;
                    }
                } elseif ($trimmedLine === '') {
                    // Empty line between sections
                    continue;
                }
            }

            if ($this->validate) {
                $this->validateDecoded($result);
            }

            return $result;

        } catch (\Throwable $e) {
            throw new ATONDecodingException("Decoding failed: " . $e->getMessage());
        }
    }

    private function parseDictionary(string $line): array
    {
        $content = $this->extractBrackets($line);
        $dictionary = [];
        $entries = $this->smartSplit($content, ',');

        foreach ($entries as $entry) {
            if (str_contains($entry, ':')) {
                [$key, $value] = explode(':', $entry, 2);
                $unquoted = trim($value);
                $unquoted = preg_replace('/^"|"$/', '', $unquoted);
                $unquoted = str_replace('\\"', '"', $unquoted);
                $dictionary[trim($key)] = $unquoted;
            }
        }

        return $dictionary;
    }

    /**
     * @return array<array{string, string}>
     */
    private function parseSchema(string $line): array
    {
        $content = $this->extractBrackets($line);
        $schema = [];
        $fields = $this->smartSplit($content, ',');

        foreach ($fields as $field) {
            if (str_contains($field, ':')) {
                [$name, $type] = explode(':', $field, 2);
                $schema[] = [trim($name), trim($type)];
            }
        }

        return $schema;
    }

    private function parseDefaults(string $line): array
    {
        $content = $this->extractBrackets($line);
        $defaults = [];
        $entries = $this->smartSplit($content, ',');

        foreach ($entries as $entry) {
            if (str_contains($entry, ':')) {
                [$key, $value] = explode(':', $entry, 2);
                $defaults[trim($key)] = $this->parseValue(trim($value));
            }
        }

        return $defaults;
    }

    private function parseRecord(string $line, array $schema, array $defaults): ?array
    {
        $line = trim($line);
        $record = [];

        // Apply defaults first
        foreach ($schema as [$fieldName, $type]) {
            if (array_key_exists($fieldName, $defaults)) {
                $record[$fieldName] = $defaults[$fieldName];
            }
        }

        // If line is empty, return record with just defaults
        if ($line === '') {
            return empty($record) ? null : $record;
        }

        $values = $this->smartSplit($line, ',');

        // Apply parsed values
        $valueIdx = 0;
        foreach ($schema as [$fieldName, $type]) {
            if ($valueIdx < count($values)) {
                $parsedValue = $this->parseValue(trim($values[$valueIdx]));

                // Resolve dictionary reference
                if (is_string($parsedValue)
                    && str_starts_with($parsedValue, '#')
                    && isset($this->dictionary[$parsedValue])) {
                    $parsedValue = $this->dictionary[$parsedValue];
                }

                $record[$fieldName] = $parsedValue;
                $valueIdx++;
            }
        }

        return $record;
    }

    private function parseValue(string $value): mixed
    {
        if ($value === 'null') return null;
        if ($value === 'true') return true;
        if ($value === 'false') return false;

        // Quoted string
        if (str_starts_with($value, '"') && str_ends_with($value, '"')) {
            $unquoted = substr($value, 1, -1);
            return str_replace('\\"', '"', $unquoted);
        }

        // Dictionary reference
        if (str_starts_with($value, '#')) {
            return $value;
        }

        // Number
        if (is_numeric($value)) {
            return str_contains($value, '.') ? (float) $value : (int) $value;
        }

        return $value;
    }

    private function extractBrackets(string $line): string
    {
        $start = strpos($line, '[') + 1;
        $end = strrpos($line, ']');
        return substr($line, $start, $end - $start);
    }

    private function smartSplit(string $text, string $delimiter): array
    {
        $parts = [];
        $current = '';
        $inQuotes = false;

        for ($i = 0; $i < strlen($text); $i++) {
            $char = $text[$i];

            if ($char === '"') {
                $inQuotes = !$inQuotes;
                $current .= $char;
            } elseif ($char === $delimiter && !$inQuotes) {
                if (trim($current) !== '') {
                    $parts[] = trim($current);
                }
                $current = '';
            } else {
                $current .= $char;
            }
        }

        if (trim($current) !== '') {
            $parts[] = trim($current);
        }

        return $parts;
    }

    private function validateDecoded(array $data): void
    {
        if (empty($data)) {
            throw new ATONDecodingException('Decoded data must not be empty');
        }

        foreach ($data as $tableName => $records) {
            if (!is_array($records)) {
                throw new ATONDecodingException("Table '{$tableName}' must be an array");
            }
            foreach ($records as $record) {
                if (!is_array($record)) {
                    throw new ATONDecodingException("Invalid record in '{$tableName}'");
                }
            }
        }
    }
}
