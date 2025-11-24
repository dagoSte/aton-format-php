<?php

declare(strict_types=1);

namespace Aton;

use Aton\Enums\SortOrder;
use Aton\Exceptions\ATONQueryException;
use Aton\Query\ParsedQuery;
use Aton\Query\QueryParser;

/**
 * Query engine for executing ATON queries
 */
class QueryEngine
{
    private QueryParser $parser;

    public function __construct()
    {
        $this->parser = new QueryParser();
    }

    public function parse(string $queryString): ParsedQuery
    {
        return $this->parser->parse($queryString);
    }

    /**
     * Execute a parsed query against data
     *
     * @param array<string, array> $data
     * @return array
     */
    public function execute(array $data, ParsedQuery $query): array
    {
        if (!isset($data[$query->table])) {
            throw new ATONQueryException("Table '{$query->table}' not found");
        }

        $records = $data[$query->table];

        // Apply WHERE filter
        if ($query->whereExpression !== null) {
            $records = array_filter($records, fn($r) => $query->whereExpression->evaluate($r));
            $records = array_values($records);
        }

        // Apply SELECT projection
        if ($query->selectFields !== null) {
            $records = array_map(function ($record) use ($query) {
                $projected = [];
                foreach ($query->selectFields as $field) {
                    if (array_key_exists($field, $record)) {
                        $projected[$field] = $record[$field];
                    }
                }
                return $projected;
            }, $records);
        }

        // Apply ORDER BY
        if ($query->orderBy !== null) {
            $orderField = $query->orderBy;
            $reverse = $query->orderDirection === SortOrder::DESC;

            usort($records, function ($a, $b) use ($orderField, $reverse) {
                $aVal = $a[$orderField] ?? 0;
                $bVal = $b[$orderField] ?? 0;
                $result = $aVal <=> $bVal;
                return $reverse ? -$result : $result;
            });
        }

        // Apply OFFSET
        if ($query->offset > 0) {
            $records = array_slice($records, $query->offset);
        }

        // Apply LIMIT
        if ($query->limit !== null) {
            $records = array_slice($records, 0, $query->limit);
        }

        return $records;
    }
}
