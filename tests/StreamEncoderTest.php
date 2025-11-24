<?php

declare(strict_types=1);

namespace Aton\Tests;

use Aton\Enums\CompressionMode;
use Aton\Exceptions\ATONEncodingException;
use Aton\StreamEncoder;
use PHPUnit\Framework\TestCase;

class StreamEncoderTest extends TestCase
{
    public function testStreamEncodeCreatesChunks(): void
    {
        $data = [
            'users' => array_map(
                fn($i) => ['id' => $i, 'name' => "User $i"],
                range(1, 50)
            )
        ];

        $encoder = new StreamEncoder(chunkSize: 10);
        $chunks = iterator_to_array($encoder->streamEncode($data));

        $this->assertCount(5, $chunks);
    }

    public function testFirstChunkContainsSchema(): void
    {
        $data = [
            'users' => [
                ['id' => 1, 'name' => 'Test'],
            ]
        ];

        $encoder = new StreamEncoder(chunkSize: 10);
        $chunks = iterator_to_array($encoder->streamEncode($data));

        $this->assertTrue($chunks[0]['isFirst']);
        $this->assertStringContainsString('@schema', $chunks[0]['data']);
    }

    public function testLastChunkIsMarked(): void
    {
        $data = [
            'users' => array_map(
                fn($i) => ['id' => $i, 'name' => "User $i"],
                range(1, 25)
            )
        ];

        $encoder = new StreamEncoder(chunkSize: 10);
        $chunks = iterator_to_array($encoder->streamEncode($data));

        $this->assertCount(3, $chunks);
        $this->assertTrue($chunks[2]['isLast']);
        $this->assertFalse($chunks[0]['isLast']);
    }

    public function testChunkMetadata(): void
    {
        $data = [
            'items' => array_map(
                fn($i) => ['id' => $i],
                range(1, 100)
            )
        ];

        $encoder = new StreamEncoder(chunkSize: 25);
        $chunks = iterator_to_array($encoder->streamEncode($data));

        $this->assertCount(4, $chunks);

        // Check first chunk metadata
        $this->assertEquals(0, $chunks[0]['chunkId']);
        $this->assertEquals(4, $chunks[0]['totalChunks']);
        $this->assertEquals('items', $chunks[0]['metadata']['table']);
        $this->assertEquals(25, $chunks[0]['metadata']['recordsInChunk']);
        $this->assertEquals(0, $chunks[0]['metadata']['startIdx']);
        $this->assertEquals(25, $chunks[0]['metadata']['endIdx']);
        $this->assertEquals(100, $chunks[0]['metadata']['totalRecords']);
        $this->assertEquals(0.25, $chunks[0]['metadata']['progress']);

        // Check last chunk metadata
        $this->assertEquals(3, $chunks[3]['chunkId']);
        $this->assertEquals(1.0, $chunks[3]['metadata']['progress']);
    }

    public function testStreamEncodeWithTableName(): void
    {
        $data = [
            'users' => [['id' => 1]],
            'orders' => [['id' => 1]],
        ];

        $encoder = new StreamEncoder();
        $chunks = iterator_to_array($encoder->streamEncode($data, 'users'));

        $this->assertStringContainsString('users', $chunks[0]['data']);
    }

    public function testStreamEncodeThrowsForMultipleTablesWithoutName(): void
    {
        $this->expectException(ATONEncodingException::class);
        $this->expectExceptionMessage('Multiple tables');

        $data = [
            'users' => [['id' => 1]],
            'orders' => [['id' => 1]],
        ];

        $encoder = new StreamEncoder();
        iterator_to_array($encoder->streamEncode($data));
    }

    public function testStreamEncodeWithCompression(): void
    {
        $data = [
            'items' => array_map(
                fn($i) => ['id' => $i, 'name' => 'Repeated Name'],
                range(1, 20)
            )
        ];

        $encoder = new StreamEncoder(chunkSize: 10, compression: CompressionMode::ULTRA);
        $chunks = iterator_to_array($encoder->streamEncode($data));

        $this->assertCount(2, $chunks);
    }
}
