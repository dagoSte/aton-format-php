<?php

declare(strict_types=1);

namespace Aton\Tests;

use Aton\Encoder;
use Aton\Enums\CompressionMode;
use Aton\Exceptions\ATONEncodingException;
use PHPUnit\Framework\TestCase;

class EncoderTest extends TestCase
{
    private Encoder $encoder;

    protected function setUp(): void
    {
        $this->encoder = new Encoder();
    }

    public function testEncodeSimpleData(): void
    {
        $data = [
            'users' => [
                ['id' => 1, 'name' => 'Alice', 'active' => true],
                ['id' => 2, 'name' => 'Bob', 'active' => false],
            ]
        ];

        $result = $this->encoder->encode($data);

        $this->assertStringContainsString('@schema[', $result);
        $this->assertStringContainsString('users(2):', $result);
        $this->assertStringContainsString('"Alice"', $result);
        $this->assertStringContainsString('"Bob"', $result);
    }

    public function testEncodeWithDifferentTypes(): void
    {
        $data = [
            'items' => [
                [
                    'int_val' => 42,
                    'float_val' => 3.14,
                    'str_val' => 'hello',
                    'bool_val' => true,
                    'null_val' => null,
                ],
            ]
        ];

        $result = $this->encoder->encode($data);

        $this->assertStringContainsString('int_val:int', $result);
        $this->assertStringContainsString('float_val:float', $result);
        $this->assertStringContainsString('str_val:str', $result);
        $this->assertStringContainsString('bool_val:bool', $result);
        $this->assertStringContainsString('null_val:null', $result);
    }

    public function testEncodeWithCompression(): void
    {
        $data = [
            'products' => [
                ['name' => 'Repeated Value', 'category' => 'Electronics'],
                ['name' => 'Repeated Value', 'category' => 'Electronics'],
                ['name' => 'Repeated Value', 'category' => 'Electronics'],
                ['name' => 'Repeated Value', 'category' => 'Electronics'],
            ]
        ];

        $encoder = new Encoder(compression: CompressionMode::ULTRA);
        $result = $encoder->encode($data);

        // With enough repetition, dictionary compression should kick in
        $this->assertIsString($result);
    }

    public function testEncodeWithFastCompression(): void
    {
        $data = [
            'test' => [
                ['value' => 'test'],
            ]
        ];

        $encoder = new Encoder(compression: CompressionMode::FAST);
        $result = $encoder->encode($data);

        $this->assertStringNotContainsString('@dict[', $result);
    }

    public function testEncodeWithDefaults(): void
    {
        $data = [
            'items' => [
                ['status' => 'active', 'count' => 1],
                ['status' => 'active', 'count' => 2],
                ['status' => 'active', 'count' => 3],
                ['status' => 'active', 'count' => 4],
            ]
        ];

        $result = $this->encoder->encode($data);

        // With optimization, 'active' should become a default
        $this->assertStringContainsString('@defaults[', $result);
    }

    public function testEncodeEmptyDataThrowsException(): void
    {
        $this->expectException(ATONEncodingException::class);
        $this->encoder->encode([]);
    }

    public function testGetCompressionStats(): void
    {
        $data = [
            'items' => [
                ['value' => 'test string here'],
                ['value' => 'test string here'],
            ]
        ];

        $stats = $this->encoder->getCompressionStats($data);

        $this->assertArrayHasKey('originalTokens', $stats);
        $this->assertArrayHasKey('compressedTokens', $stats);
        $this->assertArrayHasKey('compressionRatio', $stats);
        $this->assertArrayHasKey('modeUsed', $stats);
        $this->assertArrayHasKey('dictionarySize', $stats);
        $this->assertArrayHasKey('encodingTimeMs', $stats);
        $this->assertArrayHasKey('savingsPercent', $stats);
    }

    public function testEstimateTokens(): void
    {
        $text = "Hello, world! This is a test.";
        $tokens = $this->encoder->estimateTokens($text);

        $this->assertIsInt($tokens);
        $this->assertGreaterThan(0, $tokens);
    }

    public function testEncodeWithQueryable(): void
    {
        $encoder = new Encoder(queryable: true);
        $data = [
            'users' => [
                ['id' => 1, 'name' => 'Test'],
            ]
        ];

        $result = $encoder->encode($data);

        $this->assertStringContainsString('@queryable[users]', $result);
    }
}
