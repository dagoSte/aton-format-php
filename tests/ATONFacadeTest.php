<?php

declare(strict_types=1);

namespace Aton\Tests;

use Aton\ATON;
use Aton\Decoder;
use Aton\Encoder;
use Aton\Enums\CompressionMode;
use Aton\QueryEngine;
use Aton\StreamEncoder;
use PHPUnit\Framework\TestCase;

class ATONFacadeTest extends TestCase
{
    public function testVersion(): void
    {
        $this->assertEquals('2.0.2', ATON::VERSION);
    }

    public function testStaticEncode(): void
    {
        $data = [
            'users' => [
                ['id' => 1, 'name' => 'Test'],
            ]
        ];

        $result = ATON::encode($data);

        $this->assertIsString($result);
        $this->assertStringContainsString('users', $result);
    }

    public function testStaticDecode(): void
    {
        $aton = <<<ATON
@schema[id:int, name:str]

users(1):
  1, "Test"
ATON;

        $result = ATON::decode($aton);

        $this->assertArrayHasKey('users', $result);
        $this->assertEquals(1, $result['users'][0]['id']);
    }

    public function testRoundTripViaFacade(): void
    {
        $original = [
            'items' => [
                ['id' => 1, 'value' => 'test'],
            ]
        ];

        $encoded = ATON::encode($original, false);
        $decoded = ATON::decode($encoded);

        $this->assertEquals($original, $decoded);
    }

    public function testEncodeWithQuery(): void
    {
        $data = [
            'users' => [
                ['id' => 1, 'name' => 'Alice', 'active' => true],
                ['id' => 2, 'name' => 'Bob', 'active' => false],
            ]
        ];

        $result = ATON::encodeWithQuery($data, 'users WHERE active = true');

        $this->assertStringContainsString('@query[users WHERE active = true]', $result);
        $this->assertStringContainsString('Alice', $result);
        $this->assertStringNotContainsString('Bob', $result);
    }

    public function testGetCompressionStats(): void
    {
        $data = [
            'items' => [
                ['value' => 'test'],
            ]
        ];

        $stats = ATON::getCompressionStats($data);

        $this->assertArrayHasKey('originalTokens', $stats);
        $this->assertArrayHasKey('savingsPercent', $stats);
    }

    public function testCreateEncoder(): void
    {
        $encoder = ATON::createEncoder(
            optimize: true,
            compression: CompressionMode::ULTRA,
            queryable: true
        );

        $this->assertInstanceOf(Encoder::class, $encoder);
    }

    public function testCreateDecoder(): void
    {
        $decoder = ATON::createDecoder(validate: true);

        $this->assertInstanceOf(Decoder::class, $decoder);
    }

    public function testCreateStreamEncoder(): void
    {
        $streamEncoder = ATON::createStreamEncoder(
            chunkSize: 50,
            compression: CompressionMode::FAST
        );

        $this->assertInstanceOf(StreamEncoder::class, $streamEncoder);
    }

    public function testCreateQueryEngine(): void
    {
        $queryEngine = ATON::createQueryEngine();

        $this->assertInstanceOf(QueryEngine::class, $queryEngine);
    }

    public function testEncodeWithDifferentCompressionModes(): void
    {
        $data = [
            'items' => [
                ['value' => 'test'],
            ]
        ];

        $fast = ATON::encode($data, true, CompressionMode::FAST);
        $balanced = ATON::encode($data, true, CompressionMode::BALANCED);
        $ultra = ATON::encode($data, true, CompressionMode::ULTRA);
        $adaptive = ATON::encode($data, true, CompressionMode::ADAPTIVE);

        $this->assertIsString($fast);
        $this->assertIsString($balanced);
        $this->assertIsString($ultra);
        $this->assertIsString($adaptive);
    }
}
