<?php

declare(strict_types=1);

namespace SimpleSAML\Test\OpenID\Cbor\Values;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use SimpleSAML\OpenID\Cbor\MajorTypeEnum;
use SimpleSAML\OpenID\Cbor\Values\IntegerValue;
use SimpleSAML\OpenID\Cbor\Values\MapEntry;
use SimpleSAML\OpenID\Cbor\Values\MapValue;
use SimpleSAML\OpenID\Cbor\Values\NullValue;
use SimpleSAML\OpenID\Cbor\Values\TextString;
use SimpleSAML\OpenID\Exceptions\CborException;

#[CoversClass(MapEntry::class)]
#[CoversClass(MapValue::class)]
#[UsesClass(IntegerValue::class)]
#[UsesClass(MajorTypeEnum::class)]
#[UsesClass(NullValue::class)]
#[UsesClass(TextString::class)]
final class MapValueTest extends TestCase
{
    private function mapOf(int|string ...$keys): MapValue
    {
        return new MapValue(...array_map(
            static fn(int|string $key): MapEntry => new MapEntry($key, new NullValue()),
            array_values($keys),
        ));
    }


    /**
     * @return list<int|string>
     */
    private function keysOf(MapValue $map): array
    {
        return array_map(static fn(MapEntry $entry): int|string => $entry->getKey(), $map->getEntries());
    }


    /**
     * The order RFC 8949 section 4.2.1 lists for the keys this library takes: 10, 100, -1, "z", "aa".
     */
    public function testSortsItsKeysByTheirEncodingWhenEncoded(): void
    {
        $map = $this->mapOf('aa', 'z', -1, 100, 10);

        $this->assertSame(['aa', 'z', -1, 100, 10], $this->keysOf($map));
        $this->assertSame('a5' . '0af6' . '1864f6' . '20f6' . '617af6' . '626161f6', bin2hex($map->toCbor()));
    }


    /**
     * Every key whose encoding is one octet, up to 3: the negative ones come after the others, the largest first.
     */
    public function testSortsKeysOfOneOctet(): void
    {
        $keys = range(-24, 3);
        $map = $this->mapOf(...$keys);

        $this->assertSame(
            'b81c' . '00f601f602f603f6' .
            implode('', array_map(static fn(int $octet): string => dechex($octet) . 'f6', range(0x20, 0x37))),
            bin2hex($map->toCbor()),
        );
    }


    /**
     * The encodings of -50 and -25905 are the characters "81" and "9e0", which PHP's <=> compares as the numbers 81
     * and 9.
     */
    public function testSortsKeysWhoseEncodingsCompareAsNumbers(): void
    {
        $this->assertSame('a2' . '3831f6' . '396530f6', bin2hex($this->mapOf(-25905, -50)->toCbor()));
    }


    public function testKeepsAnIntegerAndItsTextApart(): void
    {
        $map = new MapValue(
            new MapEntry(0, new IntegerValue(1)),
            new MapEntry('0', new IntegerValue(2)),
            new MapEntry('', new IntegerValue(3)),
        );

        $this->assertCount(3, $map);
        $this->assertSame([0, '0', ''], $this->keysOf($map));
        $this->assertEquals(new IntegerValue(1), $map->get(0));
        $this->assertEquals(new IntegerValue(2), $map->get('0'));
        $this->assertEquals(new IntegerValue(3), $map->get(''));
        $this->assertSame('a3' . '0001' . '6003' . '613002', bin2hex($map->toCbor()));
    }


    public function testTellsAMissingKeyFromANullValue(): void
    {
        $map = $this->mapOf(1);

        $this->assertTrue($map->has(1));
        $this->assertInstanceOf(NullValue::class, $map->get(1));
        $this->assertFalse($map->has('1'));
        $this->assertNull($map->get('1'));
    }


    /**
     * Another PHP process finds the keys under other digests, which clearing the secret stands in for.
     */
    public function testFindsItsKeysAfterBeingSerializedForAnotherProcess(): void
    {
        $serialized = serialize($this->mapOf('b', 1));
        $indexSecret = new ReflectionProperty(MapValue::class, 'indexSecret');
        $secret = $indexSecret->getValue();

        try {
            $indexSecret->setValue(null, null);
            $map = unserialize($serialized);

            $this->assertInstanceOf(MapValue::class, $map);
            $this->assertSame(['b', 1], $this->keysOf($map));
            $this->assertTrue($map->has('b'));
            $this->assertTrue($map->has(1));
        } finally {
            // The maps the data providers of other tests have built are found under it.
            $indexSecret->setValue(null, $secret);
        }
    }


    #[TestWith([1])]
    #[TestWith(['1'])]
    public function testRefusesAKeyTwice(int|string $key): void
    {
        $this->expectException(CborException::class);
        $this->expectExceptionMessage('more than once');

        $this->mapOf($key, 'other', $key);
    }


    public function testRefusesATextKeyWhichIsNotUtf8(): void
    {
        $this->expectException(CborException::class);
        $this->expectExceptionMessage('not UTF-8');

        $this->mapOf("\xff");
    }
}
