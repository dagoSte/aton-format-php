<?php

declare(strict_types=1);

namespace Aton\Query;

use Aton\Enums\LogicalOperator;
use Aton\Enums\QueryOperator;
use Aton\Enums\SortOrder;
use Aton\Exceptions\ATONQueryException;

/**
 * Parser for ATON query language
 */
class QueryParser
{
    private QueryTokenizer $tokenizer;
    private array $tokens = [];
    private int $pos = 0;

    public function __construct()
    {
        $this->tokenizer = new QueryTokenizer();
    }

    public function parse(string $queryString): ParsedQuery
    {
        // Extract query from @query[] wrapper if present
        if (preg_match('/@query\[(.*)\]/is', $queryString, $match)) {
            $queryString = $match[1];
        }

        $this->tokens = $this->tokenizer->tokenize($queryString);
        $this->pos = 0;

        $table = $this->parseTable();
        $selectFields = $this->peek('SELECT') ? $this->parseSelect() : null;
        $whereExpr = $this->peek('WHERE') ? $this->parseWhere() : null;
        [$orderBy, $orderDir] = $this->peek('ORDER') ? $this->parseOrderBy() : [null, SortOrder::ASC];
        $limit = $this->peek('LIMIT') ? $this->parseLimit() : null;
        $offset = $this->peek('OFFSET') ? $this->parseOffset() : 0;

        return new ParsedQuery(
            table: $table,
            selectFields: $selectFields,
            whereExpression: $whereExpr,
            orderBy: $orderBy,
            orderDirection: $orderDir,
            limit: $limit,
            offset: $offset
        );
    }

    private function current(): ?array
    {
        return $this->pos < count($this->tokens) ? $this->tokens[$this->pos] : null;
    }

    private function peek(string $type): bool
    {
        $token = $this->current();
        return $token !== null && $token['type'] === $type;
    }

    private function consume(string $type): string
    {
        $token = $this->current();
        if ($token === null || $token['type'] !== $type) {
            $found = $token ? $token['type'] : 'EOF';
            throw new ATONQueryException("Expected {$type}, got {$found}");
        }
        $this->pos++;
        return $token['value'];
    }

    private function parseTable(): string
    {
        return $this->consume('IDENTIFIER');
    }

    private function parseSelect(): array
    {
        $this->consume('SELECT');
        $fields = [$this->consume('IDENTIFIER')];

        while ($this->peek('COMMA')) {
            $this->consume('COMMA');
            $fields[] = $this->consume('IDENTIFIER');
        }

        return $fields;
    }

    private function parseWhere(): QueryExpression
    {
        $this->consume('WHERE');
        return $this->parseOrExpression();
    }

    private function parseOrExpression(): QueryExpression
    {
        $left = $this->parseAndExpression();

        if ($this->peek('OR')) {
            $conditions = [$left];
            while ($this->peek('OR')) {
                $this->consume('OR');
                $conditions[] = $this->parseAndExpression();
            }
            return new QueryExpression($conditions, LogicalOperator::OR);
        }

        return $left;
    }

    private function parseAndExpression(): QueryExpression
    {
        $conditions = [$this->parseCondition()];

        while ($this->peek('AND')) {
            $this->consume('AND');
            $conditions[] = $this->parseCondition();
        }

        return new QueryExpression($conditions, LogicalOperator::AND);
    }

    private function parseCondition(): QueryCondition|QueryExpression
    {
        if ($this->peek('LPAREN')) {
            $this->consume('LPAREN');
            $expr = $this->parseOrExpression();
            $this->consume('RPAREN');
            return $expr;
        }

        if ($this->peek('NOT')) {
            $this->consume('NOT');
            $inner = $this->parseCondition();
            return new QueryExpression([$inner], LogicalOperator::NOT);
        }

        $field = $this->consume('IDENTIFIER');

        if ($this->peek('IN') || $this->peek('LIKE') || $this->peek('BETWEEN')) {
            return $this->parseSpecialCondition($field);
        }

        $opStr = $this->consume('OPERATOR');
        $opMap = [
            '=' => QueryOperator::EQ,
            '!=' => QueryOperator::NEQ,
            '<>' => QueryOperator::NEQ,
            '<' => QueryOperator::LT,
            '>' => QueryOperator::GT,
            '<=' => QueryOperator::LTE,
            '>=' => QueryOperator::GTE,
        ];

        $operator = $opMap[$opStr] ?? null;
        if ($operator === null) {
            throw new ATONQueryException("Unknown operator: {$opStr}");
        }

        $value = $this->parseValue();
        return new QueryCondition($field, $operator, $value);
    }

    private function parseSpecialCondition(string $field): QueryCondition
    {
        if ($this->peek('IN')) {
            $this->consume('IN');
            $this->consume('LPAREN');

            $values = [$this->parseValue()];
            while ($this->peek('COMMA')) {
                $this->consume('COMMA');
                $values[] = $this->parseValue();
            }

            $this->consume('RPAREN');
            return new QueryCondition($field, QueryOperator::IN, $values);
        }

        if ($this->peek('LIKE')) {
            $this->consume('LIKE');
            $pattern = $this->parseValue();
            return new QueryCondition($field, QueryOperator::LIKE, $pattern);
        }

        if ($this->peek('BETWEEN')) {
            $this->consume('BETWEEN');
            $val1 = $this->parseValue();
            $this->consume('AND');
            $val2 = $this->parseValue();
            return new QueryCondition($field, QueryOperator::BETWEEN, $val1, $val2);
        }

        throw new ATONQueryException('Invalid special condition');
    }

    private function parseValue(): mixed
    {
        if ($this->peek('STRING')) {
            $value = $this->consume('STRING');
            return substr($value, 1, -1);
        }

        if ($this->peek('NUMBER')) {
            $value = $this->consume('NUMBER');
            return str_contains($value, '.') ? (float) $value : (int) $value;
        }

        if ($this->peek('IDENTIFIER')) {
            $value = $this->consume('IDENTIFIER');
            $upper = strtoupper($value);
            if ($upper === 'TRUE') return true;
            if ($upper === 'FALSE') return false;
            if ($upper === 'NULL') return null;
            return $value;
        }

        throw new ATONQueryException('Expected value');
    }

    private function parseOrderBy(): array
    {
        $this->consume('ORDER');
        $field = $this->consume('IDENTIFIER');

        $direction = SortOrder::ASC;
        if ($this->peek('ASC')) {
            $this->consume('ASC');
        } elseif ($this->peek('DESC')) {
            $this->consume('DESC');
            $direction = SortOrder::DESC;
        }

        return [$field, $direction];
    }

    private function parseLimit(): int
    {
        $this->consume('LIMIT');
        return (int) $this->consume('NUMBER');
    }

    private function parseOffset(): int
    {
        $this->consume('OFFSET');
        return (int) $this->consume('NUMBER');
    }
}
