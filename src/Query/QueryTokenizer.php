<?php

declare(strict_types=1);

namespace Aton\Query;

use Aton\Exceptions\ATONQueryException;

/**
 * Tokenizer for ATON query language
 */
class QueryTokenizer
{
    /**
     * Token patterns (name => pattern without delimiters)
     */
    private array $patterns = [
        'SELECT' => '\bSELECT\b',
        'FROM' => '\bFROM\b',
        'WHERE' => '\bWHERE\b',
        'ORDER' => '\bORDER\s+BY\b',
        'LIMIT' => '\bLIMIT\b',
        'OFFSET' => '\bOFFSET\b',
        'AND' => '\bAND\b',
        'OR' => '\bOR\b',
        'NOT' => '\bNOT\b',
        'IN' => '\bIN\b',
        'LIKE' => '\bLIKE\b',
        'BETWEEN' => '\bBETWEEN\b',
        'ASC' => '\bASC\b',
        'DESC' => '\bDESC\b',
        'IDENTIFIER' => '[a-zA-Z_][a-zA-Z0-9_]*',
        'NUMBER' => '-?\d+\.?\d*',
        'STRING' => '\'[^\']*\'|"[^"]*"',
        'OPERATOR' => '<=|>=|!=|<>|=|<|>',
        'COMMA' => ',',
        'LPAREN' => '\(',
        'RPAREN' => '\)',
        'WHITESPACE' => '\s+',
    ];

    /**
     * Tokenize query string
     *
     * @return array<array{type: string, value: string}>
     */
    public function tokenize(string $query): array
    {
        $tokens = [];
        $pos = 0;
        $length = strlen($query);

        while ($pos < $length) {
            $matched = false;

            foreach ($this->patterns as $name => $pattern) {
                if (preg_match('/^(' . $pattern . ')/i', substr($query, $pos), $match)) {
                    if ($name !== 'WHITESPACE') {
                        $tokens[] = ['type' => $name, 'value' => $match[0]];
                    }
                    $pos += strlen($match[0]);
                    $matched = true;
                    break;
                }
            }

            if (!$matched) {
                throw new ATONQueryException("Invalid character at position {$pos}: '{$query[$pos]}'");
            }
        }

        return $tokens;
    }
}
