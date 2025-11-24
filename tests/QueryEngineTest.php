<?php

declare(strict_types=1);

namespace Aton\Tests;

use Aton\Exceptions\ATONQueryException;
use Aton\QueryEngine;
use PHPUnit\Framework\TestCase;

class QueryEngineTest extends TestCase
{
    private QueryEngine $engine;
    private array $testData;

    protected function setUp(): void
    {
        $this->engine = new QueryEngine();
        $this->testData = [
            'users' => [
                ['id' => 1, 'name' => 'Alice', 'age' => 30, 'active' => true],
                ['id' => 2, 'name' => 'Bob', 'age' => 25, 'active' => false],
                ['id' => 3, 'name' => 'Charlie', 'age' => 35, 'active' => true],
                ['id' => 4, 'name' => 'Diana', 'age' => 28, 'active' => true],
            ]
        ];
    }

    public function testParseSimpleQuery(): void
    {
        $query = $this->engine->parse('users WHERE age > 25');

        $this->assertEquals('users', $query->table);
        $this->assertNotNull($query->whereExpression);
    }

    public function testExecuteWhereEquals(): void
    {
        $query = $this->engine->parse('users WHERE id = 1');
        $result = $this->engine->execute($this->testData, $query);

        $this->assertCount(1, $result);
        $this->assertEquals('Alice', $result[0]['name']);
    }

    public function testExecuteWhereGreaterThan(): void
    {
        $query = $this->engine->parse('users WHERE age > 28');
        $result = $this->engine->execute($this->testData, $query);

        $this->assertCount(2, $result);
    }

    public function testExecuteWhereLessThan(): void
    {
        $query = $this->engine->parse('users WHERE age < 30');
        $result = $this->engine->execute($this->testData, $query);

        $this->assertCount(2, $result);
    }

    public function testExecuteWhereAnd(): void
    {
        $query = $this->engine->parse('users WHERE age > 25 AND active = true');
        $result = $this->engine->execute($this->testData, $query);

        $this->assertCount(3, $result);
    }

    public function testExecuteWhereOr(): void
    {
        $query = $this->engine->parse('users WHERE id = 1 OR id = 2');
        $result = $this->engine->execute($this->testData, $query);

        $this->assertCount(2, $result);
    }

    public function testExecuteWhereLike(): void
    {
        $query = $this->engine->parse("users WHERE name LIKE 'A%'");
        $result = $this->engine->execute($this->testData, $query);

        $this->assertCount(1, $result);
        $this->assertEquals('Alice', $result[0]['name']);
    }

    public function testExecuteWhereIn(): void
    {
        $query = $this->engine->parse('users WHERE id IN (1, 3)');
        $result = $this->engine->execute($this->testData, $query);

        $this->assertCount(2, $result);
    }

    public function testExecuteWhereBetween(): void
    {
        $query = $this->engine->parse('users WHERE age BETWEEN 25 AND 30');
        $result = $this->engine->execute($this->testData, $query);

        $this->assertCount(3, $result);
    }

    public function testExecuteWithSelect(): void
    {
        $query = $this->engine->parse('users SELECT id, name WHERE active = true');
        $result = $this->engine->execute($this->testData, $query);

        $this->assertCount(3, $result);
        $this->assertArrayHasKey('id', $result[0]);
        $this->assertArrayHasKey('name', $result[0]);
        $this->assertArrayNotHasKey('age', $result[0]);
        $this->assertArrayNotHasKey('active', $result[0]);
    }

    public function testExecuteWithOrderByAsc(): void
    {
        $query = $this->engine->parse('users ORDER BY age ASC');
        $result = $this->engine->execute($this->testData, $query);

        $this->assertEquals('Bob', $result[0]['name']);
        $this->assertEquals('Charlie', $result[3]['name']);
    }

    public function testExecuteWithOrderByDesc(): void
    {
        $query = $this->engine->parse('users ORDER BY age DESC');
        $result = $this->engine->execute($this->testData, $query);

        $this->assertEquals('Charlie', $result[0]['name']);
        $this->assertEquals('Bob', $result[3]['name']);
    }

    public function testExecuteWithLimit(): void
    {
        $query = $this->engine->parse('users LIMIT 2');
        $result = $this->engine->execute($this->testData, $query);

        $this->assertCount(2, $result);
    }

    public function testExecuteWithOffset(): void
    {
        $query = $this->engine->parse('users LIMIT 2 OFFSET 1');
        $result = $this->engine->execute($this->testData, $query);

        $this->assertCount(2, $result);
        $this->assertEquals('Bob', $result[0]['name']);
    }

    public function testExecuteTableNotFound(): void
    {
        $this->expectException(ATONQueryException::class);

        $query = $this->engine->parse('nonexistent WHERE id = 1');
        $this->engine->execute($this->testData, $query);
    }

    public function testParseQueryWithWrapper(): void
    {
        $query = $this->engine->parse('@query[users WHERE active = true]');

        $this->assertEquals('users', $query->table);
        $this->assertNotNull($query->whereExpression);
    }
}
