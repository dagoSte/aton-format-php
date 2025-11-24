<?php

declare(strict_types=1);

namespace Aton\Compression;

/**
 * Dictionary-based compression for ATON
 */
class DictionaryCompression
{
    private int $minLength;
    private int $minOccurrences;
    private array $dictionary = [];
    private int $refCounter = 0;

    public function __construct(int $minLength = 5, int $minOccurrences = 3)
    {
        $this->minLength = $minLength;
        $this->minOccurrences = $minOccurrences;
    }

    /**
     * Compress data using dictionary compression
     *
     * @return array{compressed: array, dictionary: array<string, string>}
     */
    public function compress(array $data): array
    {
        $strings = $this->extractStrings($data);
        $stringCounts = array_count_values($strings);

        $this->dictionary = [];
        $this->refCounter = 0;

        foreach ($stringCounts as $string => $count) {
            if (strlen((string) $string) >= $this->minLength
                && $count >= $this->minOccurrences
                && !str_starts_with((string) $string, '#')) {
                $ref = '#' . $this->refCounter++;
                $this->dictionary[$ref] = (string) $string;
            }
        }

        $reverseDict = array_flip($this->dictionary);
        $compressed = $this->replaceStrings($data, $reverseDict);

        return [
            'compressed' => $compressed,
            'dictionary' => $this->dictionary,
        ];
    }

    private function extractStrings(mixed $obj, array &$strings = []): array
    {
        if (is_string($obj)) {
            $strings[] = $obj;
        } elseif (is_array($obj)) {
            foreach ($obj as $item) {
                $this->extractStrings($item, $strings);
            }
        }
        return $strings;
    }

    private function replaceStrings(mixed $obj, array $refMap): mixed
    {
        if (is_string($obj) && isset($refMap[$obj])) {
            return $refMap[$obj];
        }

        if (is_array($obj)) {
            $result = [];
            foreach ($obj as $key => $value) {
                $result[$key] = $this->replaceStrings($value, $refMap);
            }
            return $result;
        }

        return $obj;
    }
}
