<?php

declare(strict_types=1);

namespace SimpleSAML\Test\OpenID\Utils;

use Jose\Component\Core\JWK;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SimpleSAML\OpenID\Codebooks\JwtTypesEnum;
use SimpleSAML\OpenID\Exceptions\JwsException;
use SimpleSAML\OpenID\Utils\ValueFormatter;

#[CoversClass(ValueFormatter::class)]
final class ValueFormatterTest extends TestCase
{
    /**
     * @return \Iterator<string,array{mixed,string}>
     */
    public static function valueProvider(): \Iterator
    {
        yield 'null' => [null, 'null'];
        yield 'boolean' => [false, 'false'];
        yield 'integer' => [-1, '-1'];
        yield 'float' => [1.0, '1.0'];
        yield 'float with a fraction' => [0.1, '0.1'];
        yield 'not a number' => [NAN, 'NAN'];
        yield 'infinite, as JSON has 1e400' => [[json_decode('1e400'), -INF], '[INF,-INF]'];
        yield 'string' => ['https://rp.example.org', '"https://rp.example.org"'];
        yield 'empty string' => ['', '""'];
        yield 'string of more than one line' => ["a\r\nb\u{2028}c", '"a\r\nb\u2028c"'];
        yield 'control characters' => ["\0\t\x1B\x7F", '"\u0000\t\u001b\u007f"'];
        yield 'string which is not ASCII' => ["\u{202E}ž", '"\u202e\u017e"'];
        yield 'string which is not UTF-8' => ["a\xFF", '"a\ufffd"'];
        yield 'list' => [['RS256', 1, null], '["RS256",1,null]'];
        yield 'object of JSON' => [['a' => ['b' => []]], '{"a":{"b":[]}}'];
        yield 'keys which are integers' => [[1 => 'a', 5 => 'b'], '{"1":"a","5":"b"}'];
        yield 'keys of a list in another order' => [[1 => 'a', 0 => 'b'], '{"1":"a","0":"b"}'];
        yield 'keys with a gap' => [[0 => 'a', 2 => 'b', 3 => 'c'], '{"0":"a","2":"b","3":"c"}'];
        yield 'control characters in a key' => [["\n\x7F" => 1], '{"\n\u007f":1}'];
        yield 'enum' => [JwtTypesEnum::JwkSetJwt, '"SimpleSAML\\\\OpenID\\\\Codebooks\\\\JwtTypesEnum"'];
        yield 'object' => [new JWK(['kty' => 'oct', 'k' => 'secret']), '"Jose\\\\Component\\\\Core\\\\JWK"'];
        yield 'object in a list' => [
            [[new JWK(['kty' => 'oct', 'k' => 'secret'])]],
            '[["Jose\\\\Component\\\\Core\\\\JWK"]]',
        ];
        yield 'resource' => [STDIN, '"resource (stream)"'];
        yield 'as long as it can be' => [str_repeat('a', 498), '"' . str_repeat('a', 498) . '"'];
        yield 'too long' => [str_repeat('a', 499), '"' . str_repeat('a', 499) . '...'];
        yield 'too long, more than a byte each' => [
            str_repeat('ž', 1000),
            '"' . str_repeat('\u017e', 83) . '\\...',
        ];
        yield 'too many' => [array_fill(0, 1000, 1), '[' . str_repeat('1,', 249) . '1...'];
    }


    #[DataProvider('valueProvider')]
    public function testFormatsAValue(mixed $value, string $expected): void
    {
        $this->assertSame($expected, ValueFormatter::format($value));
    }


    public function testDoesNotGrowWithTheDepthOfAValue(): void
    {
        $value = '';
        for ($depth = 0; $depth < 1000; ++$depth) {
            $value = [$value];
        }

        $this->assertSame(
            str_repeat('[', 32) . '[...]' . str_repeat(']', 32),
            ValueFormatter::format($value),
        );
    }


    public function testDoesNotCopyALargeValue(): void
    {
        $value = ['list' => range(1, 500000), 'string' => str_repeat('a', 5000000)];

        memory_reset_peak_usage();
        $before = memory_get_usage();
        ValueFormatter::format($value);
        ValueFormatter::format($value['string']);

        $this->assertLessThan(100000, memory_get_peak_usage() - $before);
    }


    public function testFormatsAnArrayWhichHoldsItself(): void
    {
        $value = ['a' => 1];
        $value['self'] = &$value;

        $this->assertStringStartsWith('{"a":1,"self":{"a":1,"self":{', ValueFormatter::format($value));
    }


    public function testFormatsTheMessageOfAnExceptionWhichIsNotOfThisLibrary(): void
    {
        $this->assertSame('"a\nb"', ValueFormatter::formatMessage(new \ValueError("a\nb")));
        $this->assertSame('No "a\nb".', ValueFormatter::formatMessage(new JwsException('No "a\nb".')));
    }


    public function testLeavesTheLastJsonErrorAsItIs(): void
    {
        json_decode('{');

        ValueFormatter::format([null, "\xFF", 1.5]);

        $this->assertSame(JSON_ERROR_SYNTAX, json_last_error());
    }


    public function testLeavesTheValueAsItIs(): void
    {
        $jwk = new JWK(['kty' => 'oct', 'k' => 'secret']);
        $value = ['key' => &$jwk];

        ValueFormatter::format($value);

        $this->assertInstanceOf(JWK::class, $jwk);
        $this->assertSame($jwk, $value['key']);
    }
}
