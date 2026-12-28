<?php

declare(strict_types=1);

namespace SimpleSAML\Test\OpenID\Utils;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SimpleSAML\OpenID\Utils\JsonValue;

#[CoversClass(JsonValue::class)]
final class JsonValueTest extends TestCase
{
    /**
     * @return \Iterator<string, array{string, string, bool}>
     */
    public static function valueProvider(): \Iterator
    {
        yield 'strings' => ['"a"', '"a"', true];
        yield 'strings which look like the same number' => ['"1"', '"1.0"', false];
        yield 'a string and a number' => ['"1"', '1', false];
        yield 'a number written in two ways' => ['3600', '3600.0', true];
        yield 'two numbers' => ['1', '1.5', false];
        yield 'the largest integer and the next number' =>
        [(string)PHP_INT_MAX, sprintf('%.1F', -(float)PHP_INT_MIN), false];
        yield 'the number after the largest integer and the smallest one' =>
        [sprintf('%.1F', -(float)PHP_INT_MIN), (string)PHP_INT_MIN, false];
        yield 'the smallest integer as a float' => [(string)PHP_INT_MIN, sprintf('%.1F', PHP_INT_MIN), true];

        // As floats, which is what PHP has for them with 32 bits, the first two are the same.
        if (PHP_INT_SIZE > 4) {
            yield 'large integers' => ['9007199254740993', '9007199254740992', false];
            yield 'a large integer and the float next to it' => ['9007199254740993', '9007199254740992.0', false];
            yield 'a large integer as a float' => ['9007199254740992', '9007199254740992.0', true];
        }

        yield 'floats without an integer' => ['1e300', '1e300', true];
        yield 'a number and a boolean' => ['1', 'true', false];
        yield 'null and false' => ['null', 'false', false];
        yield 'an empty string and null' => ['""', 'null', false];
        yield 'arrays' => ['["a", 1]', '["a", 1.0]', true];
        yield 'arrays in another order' => ['["a", "b"]', '["b", "a"]', false];
        yield 'an array and the start of it' => ['["a", "b"]', '["a"]', false];
        yield 'objects in another order' => ['{"a": {"b": 1, "c": 2}, "d": 3}', '{"d":3,"a":{"c":2,"b":1}}', true];
        yield 'objects with another member' => ['{"a": null}', '{"b": null}', false];
        yield 'objects with another value' => ['{"a": 1}', '{"a": "1"}', false];
        yield 'an object with numbers for names, and an array' => ['{"1": "b", "0": "a"}', '["a", "b"]', false];
        yield 'an array and a string' => ['["a"]', '"a"', false];
    }


    #[DataProvider('valueProvider')]
    public function testComparesAsJsonHasIt(string $value, string $other, bool $isSame): void
    {
        $value = json_decode($value, true, 512, JSON_THROW_ON_ERROR);
        $other = json_decode($other, true, 512, JSON_THROW_ON_ERROR);

        $this->assertSame($isSame, JsonValue::isSame($value, $other));
        $this->assertSame($isSame, JsonValue::isSame($other, $value));
        $this->assertSame($isSame, JsonValue::isIn($value, ['something else', $other]));
    }


    public function testComparesObjectsByTheirMembers(): void
    {
        $value = json_decode('{"1": "b", "0": {"a": 1}}');

        $this->assertTrue(JsonValue::isSame($value, json_decode('{"0": {"a": 1.0}, "1": "b"}')));
        $this->assertFalse(JsonValue::isSame($value, json_decode('{"0": {"a": 2}, "1": "b"}')));
        $this->assertFalse(JsonValue::isSame($value, json_decode('[{"a": 1}, "b"]')));
        $this->assertFalse(JsonValue::isSame($value, json_decode('{"1": "b"}')));
        // However PHP has the object.
        $this->assertTrue(JsonValue::isSame($value, json_decode('{"1": "b", "0": {"a": 1}}', true)));
    }


    public function testNothingIsInAnEmptyArray(): void
    {
        $this->assertFalse(JsonValue::isIn(null, []));
        $this->assertFalse(JsonValue::containsAll([], [null]));
        $this->assertTrue(JsonValue::containsAll([], []));
    }


    public function testListsValuesOnceInTheirOrder(): void
    {
        $this->assertSame(
            ['b', 1, '1', ['x' => 1, 'y' => 2], ['a', 'b'], null, 'a'],
            JsonValue::unique([
                'b', 1, 1.0, '1', ['x' => 1, 'y' => 2], ['y' => 2.0, 'x' => 1], ['a', 'b'], null, 'b', null, 'a',
            ]),
        );
        $this->assertSame([], JsonValue::unique([]));
    }


    public function testListsTheValuesWhichAreAmongTheOthersToo(): void
    {
        $this->assertSame(['c', 2, 'a'], JsonValue::intersect(['c', 2, 'x', 'a', '3'], ['a', 'b', 'c', 2.0, 3]));
        $this->assertSame([], JsonValue::intersect(['a'], []));
    }


    /**
     * Not one string for two values, whatever is in them.
     */
    public function testTellsNestedValuesApart(): void
    {
        $values = [
            ['a,s1:b'], ['a,sb'], ['a', 'b'], [['a'], 'b'], [['a', 'b']], ['a' => 'b'], [['a' => 'b']], ['a' => ['b']],
            ['a' => 'b', 'c' => 'd'], ['a' => 'b,1:c=s1:d'], ['a=s1:b,c' => 'd'],
            'l[s1:a]', ['a'], 'null', null, 'true', true, 'i1', 1,
        ];

        $this->assertSame($values, JsonValue::unique($values));
    }
}
