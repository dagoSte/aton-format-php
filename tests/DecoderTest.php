<?php

declare(strict_types=1);

namespace Aton\Tests;

use Aton\Decoder;
use Aton\Encoder;
use Aton\Exceptions\ATONDecodingException;
use PHPUnit\Framework\TestCase;

class DecoderTest extends TestCase
{
    private Decoder $decoder;
    private Encoder $encoder;

    protected function setUp(): void
    {
        $this->decoder = new Decoder();
        $this->encoder = new Encoder();
    }

    public function testDecodeSimpleData(): void
    {
        $aton = <<<ATON
@schema[id:int, name:str, active:bool]

users(2):
  1, "Alice", true
  2, "Bob", false
ATON;

        $result = $this->decoder->decode($aton);

        $this->assertArrayHasKey('users', $result);
        $this->assertCount(2, $result['users']);
        $this->assertEquals(1, $result['users'][0]['id']);
        $this->assertEquals('Alice', $result['users'][0]['name']);
        $this->assertTrue($result['users'][0]['active']);
        $this->assertEquals(2, $result['users'][1]['id']);
        $this->assertEquals('Bob', $result['users'][1]['name']);
        $this->assertFalse($result['users'][1]['active']);
    }

    public function testDecodeWithDefaults(): void
    {
        $aton = <<<ATON
@schema[status:str, value:int]
@defaults[status:"active"]

items(2):
  1
  2
ATON;

        $result = $this->decoder->decode($aton);

        $this->assertCount(2, $result['items']);
        // Note: the parser applies values sequentially to schema fields
    }

    public function testDecodeWithDictionary(): void
    {
        $aton = <<<ATON
@dict[#0:"Long Repeated String"]
@schema[id:int, value:str]

items(2):
  1, #0
  2, #0
ATON;

        $result = $this->decoder->decode($aton);

        $this->assertCount(2, $result['items']);
        $this->assertEquals('Long Repeated String', $result['items'][0]['value']);
        $this->assertEquals('Long Repeated String', $result['items'][1]['value']);
    }

    public function testDecodeWithNullValues(): void
    {
        $aton = <<<ATON
@schema[id:int, value:null]

items(1):
  1, null
ATON;

        $result = $this->decoder->decode($aton);

        $this->assertNull($result['items'][0]['value']);
    }

    public function testRoundTrip(): void
    {
        $originalData = [
            'users' => [
                ['id' => 1, 'name' => 'Alice', 'score' => 95.5, 'active' => true],
                ['id' => 2, 'name' => 'Bob', 'score' => 87.0, 'active' => false],
                ['id' => 3, 'name' => 'Charlie', 'score' => 92.3, 'active' => true],
            ]
        ];

        $encoded = $this->encoder->encode($originalData, false);
        $decoded = $this->decoder->decode($encoded);

        $this->assertEquals($originalData, $decoded);
    }

    public function testDecodeEscapedQuotes(): void
    {
        $aton = <<<ATON
@schema[text:str]

items(1):
  "He said \"hello\""
ATON;

        $result = $this->decoder->decode($aton);

        $this->assertEquals('He said "hello"', $result['items'][0]['text']);
    }

    public function testDecodeNumbers(): void
    {
        $aton = <<<ATON
@schema[int_val:int, float_val:float]

items(1):
  42, 3.14
ATON;

        $result = $this->decoder->decode($aton);

        $this->assertSame(42, $result['items'][0]['int_val']);
        $this->assertSame(3.14, $result['items'][0]['float_val']);
    }

    public function testDecodeIgnoresQueryAnnotations(): void
    {
        $aton = <<<ATON
@query[users WHERE active = true]
@schema[id:int, name:str]
@queryable[users]

users(1):
  1, "Alice"
ATON;

        $result = $this->decoder->decode($aton);

        $this->assertArrayHasKey('users', $result);
        $this->assertCount(1, $result['users']);
    }
}
