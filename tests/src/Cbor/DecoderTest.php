<?php

declare(strict_types=1);

namespace SimpleSAML\Test\OpenID\Cbor;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use SimpleSAML\OpenID\Cbor\ByteReader;
use SimpleSAML\OpenID\Cbor\Decoder;
use SimpleSAML\OpenID\Cbor\DecodingBudget;
use SimpleSAML\OpenID\Cbor\DecodingLimits;
use SimpleSAML\OpenID\Cbor\MajorTypeEnum;
use SimpleSAML\OpenID\Cbor\TagEnum;
use SimpleSAML\OpenID\Cbor\Values\ArrayValue;
use SimpleSAML\OpenID\Cbor\Values\BooleanValue;
use SimpleSAML\OpenID\Cbor\Values\ByteString;
use SimpleSAML\OpenID\Cbor\Values\CborValueInterface;
use SimpleSAML\OpenID\Cbor\Values\DateTimeValue;
use SimpleSAML\OpenID\Cbor\Values\EmbeddedCbor;
use SimpleSAML\OpenID\Cbor\Values\FullDate;
use SimpleSAML\OpenID\Cbor\Values\IntegerValue;
use SimpleSAML\OpenID\Cbor\Values\MapEntry;
use SimpleSAML\OpenID\Cbor\Values\MapValue;
use SimpleSAML\OpenID\Cbor\Values\NullValue;
use SimpleSAML\OpenID\Cbor\Values\TaggedValue;
use SimpleSAML\OpenID\Cbor\Values\TextString;
use SimpleSAML\OpenID\Exceptions\CborException;

#[CoversClass(Decoder::class)]
#[UsesClass(ArrayValue::class)]
#[UsesClass(BooleanValue::class)]
#[UsesClass(ByteReader::class)]
#[UsesClass(ByteString::class)]
#[UsesClass(DateTimeValue::class)]
#[UsesClass(DecodingBudget::class)]
#[UsesClass(DecodingLimits::class)]
#[UsesClass(EmbeddedCbor::class)]
#[UsesClass(FullDate::class)]
#[UsesClass(IntegerValue::class)]
#[UsesClass(MajorTypeEnum::class)]
#[UsesClass(MapEntry::class)]
#[UsesClass(MapValue::class)]
#[UsesClass(NullValue::class)]
#[UsesClass(TaggedValue::class)]
#[UsesClass(TextString::class)]
final class DecoderTest extends TestCase
{
    private static function int(int $value): IntegerValue
    {
        return new IntegerValue($value);
    }


    private static function text(string $value): TextString
    {
        return new TextString($value);
    }


    private function decode(string $hex, ?DecodingLimits $limits = null): CborValueInterface
    {
        return (new Decoder($limits ?? new DecodingLimits()))->decode((string)hex2bin($hex));
    }


    private function assertRefused(string $hex, string $message, ?DecodingLimits $limits = null): void
    {
        try {
            $this->decode($hex, $limits);
        } catch (CborException $cborException) {
            $this->assertStringContainsString($message, $cborException->getMessage(), $hex);

            return;
        }

        $this->fail(sprintf('%s was accepted.', $hex));
    }


    /**
     * The examples of RFC 8949 Appendix A of what this library reads. Each of them is in deterministic encoding, so
     * each value encodes back to it.
     *
     * @return iterable<string,array{string, \SimpleSAML\OpenID\Cbor\Values\CborValueInterface}>
     */
    public static function rfc8949ExampleProvider(): iterable
    {
        yield '0' => ['00', self::int(0)];
        yield '1' => ['01', self::int(1)];
        yield '10' => ['0a', self::int(10)];
        yield '23' => ['17', self::int(23)];
        yield '24' => ['1818', self::int(24)];
        yield '25' => ['1819', self::int(25)];
        yield '100' => ['1864', self::int(100)];
        yield '1000' => ['1903e8', self::int(1000)];
        yield '1000000' => ['1a000f4240', self::int(1000000)];
        yield '1000000000000' => ['1b000000e8d4a51000', self::int(1000000000000)];
        yield '-1' => ['20', self::int(-1)];
        yield '-10' => ['29', self::int(-10)];
        yield '-100' => ['3863', self::int(-100)];
        yield '-1000' => ['3903e7', self::int(-1000)];
        yield 'false' => ['f4', new BooleanValue(false)];
        yield 'true' => ['f5', new BooleanValue(true)];
        yield 'null' => ['f6', new NullValue()];
        yield '0("2013-03-21T20:04:00Z")' => [
            'c074323031332d30332d32315432303a30343a30305a',
            new DateTimeValue('2013-03-21T20:04:00Z'),
        ];
        yield "24(h'6449455446')" => ['d818456449455446', EmbeddedCbor::fromValue(self::text('IETF'))];
        yield "h''" => ['40', new ByteString('')];
        yield "h'01020304'" => ['4401020304', new ByteString("\x01\x02\x03\x04")];
        yield '""' => ['60', self::text('')];
        yield '"a"' => ['6161', self::text('a')];
        yield '"IETF"' => ['6449455446', self::text('IETF')];
        yield '"\"\\\\"' => ['62225c', self::text('"\\')];
        yield '"\u00fc"' => ['62c3bc', self::text("\u{fc}")];
        yield '"\u6c34"' => ['63e6b0b4', self::text("\u{6c34}")];
        yield '"\ud800\udd51"' => ['64f0908591', self::text("\u{10151}")];
        yield '[]' => ['80', new ArrayValue()];
        yield '[1, 2, 3]' => ['83010203', new ArrayValue(self::int(1), self::int(2), self::int(3))];
        yield '[1, [2, 3], [4, 5]]' => [
            '8301820203820405',
            new ArrayValue(
                self::int(1),
                new ArrayValue(self::int(2), self::int(3)),
                new ArrayValue(self::int(4), self::int(5)),
            ),
        ];
        yield '[1, 2, ..., 25]' => [
            '98190102030405060708090a0b0c0d0e0f101112131415161718181819',
            new ArrayValue(...array_map(self::int(...), range(1, 25))),
        ];
        yield '{}' => ['a0', new MapValue()];
        yield '{1: 2, 3: 4}' => [
            'a201020304',
            new MapValue(new MapEntry(1, self::int(2)), new MapEntry(3, self::int(4))),
        ];
        yield '{"a": 1, "b": [2, 3]}' => [
            'a26161016162820203',
            new MapValue(
                new MapEntry('a', self::int(1)),
                new MapEntry('b', new ArrayValue(self::int(2), self::int(3))),
            ),
        ];
        yield '["a", {"b": "c"}]' => [
            '826161a161626163',
            new ArrayValue(self::text('a'), new MapValue(new MapEntry('b', self::text('c')))),
        ];
        yield '{"a": "A", "b": "B", "c": "C", "d": "D", "e": "E"}' => [
            'a56161614161626142616361436164614461656145',
            new MapValue(...array_map(
                static fn(string $letter): MapEntry => new MapEntry($letter, self::text(strtoupper($letter))),
                ['a', 'b', 'c', 'd', 'e'],
            )),
        ];
    }


    #[DataProvider('rfc8949ExampleProvider')]
    public function testReadsTheExamplesOfRfc8949AndWritesThemBack(string $hex, CborValueInterface $expected): void
    {
        $value = $this->decode($hex);

        $this->assertEquals($expected, $value);
        $this->assertSame($hex, bin2hex($value->toCbor()));
        $this->assertSame($hex, bin2hex($expected->toCbor()));
    }


    /**
     * Some of the other examples of RFC 8949 Appendix A, which encode what this library does not read.
     *
     * @return iterable<string,array{string, string}>
     */
    public static function unsupportedRfc8949ExampleProvider(): iterable
    {
        foreach (
            [
                '18446744073709551615' => '1bffffffffffffffff',
                '-18446744073709551616' => '3bffffffffffffffff',
            ] as $diagnostic => $hex
        ) {
            yield (string)$diagnostic => [$hex, 'no int for'];
        }

        foreach (
            [
                '18446744073709551616' => 'c249010000000000000000',
                '-18446744073709551617' => 'c349010000000000000000',
                '1(1363896240)' => 'c11a514b67b0',
                '1(1363896240.5)' => 'c1fb41d452d9ec200000',
                "23(h'01020304')" => 'd74401020304',
                '32("http://www.example.com")' => 'd82076687474703a2f2f7777772e6578616d706c652e636f6d',
            ] as $diagnostic => $hex
        ) {
            yield (string)$diagnostic => [$hex, 'tag not supported'];
        }

        foreach (
            [
                '0.0' => 'f90000',
                '-0.0' => 'f98000',
                '1.0' => 'f93c00',
                '1.1' => 'fb3ff199999999999a',
                '100000.0' => 'fa47c35000',
                'Infinity' => 'f97c00',
                'NaN' => 'f97e00',
                'undefined' => 'f7',
                'simple(16)' => 'f0',
                'simple(255)' => 'f8ff',
            ] as $diagnostic => $hex
        ) {
            yield (string)$diagnostic => [$hex, 'floating-point numbers, and simple values'];
        }

        foreach (
            [
                "(_ h'0102', h'030405')" => '5f42010243030405ff',
                '(_ "strea", "ming")' => '7f657374726561646d696e67ff',
                '[_ ]' => '9fff',
                '[1, [2, 3], [_ 4, 5]]' => '83018202039f0405ff',
                '{_ "a": 1, "b": [_ 2, 3]}' => 'bf61610161629f0203ffff',
                '["a", {_ "b": "c"}]' => '826161bf61626163ff',
            ] as $diagnostic => $hex
        ) {
            yield (string)$diagnostic => [$hex, 'indefinite length'];
        }
    }


    #[DataProvider('unsupportedRfc8949ExampleProvider')]
    public function testRefusesWhatItDoesNotSupport(string $hex, string $message): void
    {
        $this->assertRefused($hex, $message);
    }


    /**
     * @return iterable<string,array{string, string}>
     */
    public static function malformedDataProvider(): iterable
    {
        yield 'no data' => ['', 'ends inside'];
        yield 'an argument cut short' => ['19ff', 'ends inside'];
        yield 'a byte string cut short' => ['4401', 'ends inside'];
        yield 'a byte string of an impossible length' => ['5b7fffffffffffffff', 'ends inside'];
        yield 'a byte string of a length over the int range' => ['5bffffffffffffffff', 'no int for'];
        yield 'an array cut short' => ['8301', 'ends inside'];
        yield 'an array of an impossible length' => ['9b7fffffffffffffff', 'ends inside'];
        yield 'a map without its last value' => ['a10a', 'ends inside'];
        yield 'a tag without its content' => ['d818', 'ends inside'];
        yield 'an item after the first' => ['0101', 'goes on after'];
        yield 'a break on its own' => ['ff', 'simple values'];
        yield 'reserved additional information 28' => ['1c', 'reserved'];
        yield 'reserved additional information 29' => ['5d', 'reserved'];
        yield 'reserved additional information 30' => ['9e', 'reserved'];
        yield 'an integer of indefinite length' => ['1f', 'indefinite length'];
        yield 'text which is not UTF-8' => ['61ff', 'not UTF-8'];
        yield 'text with a surrogate' => ['63eda080', 'not UTF-8'];
        yield 'text with an overlong character' => ['62c0af', 'not UTF-8'];
        yield 'a map key which is not UTF-8' => ['a161ff01', 'not UTF-8'];
        yield 'an integer key twice' => ['a201010102', 'more than once'];
        yield 'an integer key twice, in two spellings' => ['a20101180102', 'more than once'];
        yield 'a text key twice' => ['a2616101616102', 'more than once'];
        yield 'a text key twice, in two spellings' => ['a261610178016102', 'more than once'];
        yield 'a key twice in a map inside' => ['81a201010102', 'more than once'];
        yield 'a byte string as a map key' => ['a1416101', 'map keys other than'];
        yield 'an array as a map key' => ['a1800a', 'map keys other than'];
        yield 'false as a map key' => ['a1f401', 'map keys other than'];
        yield 'a date and time which is not text' => ['c001', 'not a text string'];
        yield 'a date and time which is not one' => ['c069796573746572646179', 'tag 0'];
        yield 'a date which is not text' => ['d903ec4a323032362d31322d3234', 'not a text string'];
        yield 'a date which is not one' => ['d903ec6a323032362d30322d3330', 'tag 1004'];
        yield 'an embedded item which is not in a byte string' => ['d81801', 'not in a byte string'];
        yield 'an embedded item which is no CBOR' => ['d81840', 'ends inside'];
        yield 'an embedded item cut short' => ['d8184119', 'ends inside'];
        yield 'an embedded item followed by another' => ['d818420101', 'goes on after'];
        yield 'an embedded map with a key twice' => ['d81845a201010102', 'more than once'];
        yield 'an embedded text which is not UTF-8' => ['d8184261ff', 'not UTF-8'];
    }


    #[DataProvider('malformedDataProvider')]
    public function testRefusesMalformedData(string $hex, string $message): void
    {
        $this->assertRefused($hex, $message);
    }


    public function testReadsTheWholeRangeOfInt(): void
    {
        $this->assertEquals(self::int(PHP_INT_MAX), $this->decode('1b7fffffffffffffff'));
        $this->assertEquals(self::int(PHP_INT_MIN), $this->decode('3b7fffffffffffffff'));
        $this->assertRefused('1b8000000000000000', 'no int for');
        $this->assertRefused('3b8000000000000000', 'no int for');
    }


    public function testReadsArgumentsInALongerFormThanTheyNeed(): void
    {
        $this->assertEquals(self::int(1), $this->decode('1b0000000000000001'));
        $this->assertEquals(self::text('a'), $this->decode('790001' . '61'));

        // The keys stay in the order they came in, which assertEquals() does not look at.
        $map = $this->decode('b900020201180101');
        $this->assertInstanceOf(MapValue::class, $map);
        $this->assertSame(
            [2, 1],
            array_map(static fn(MapEntry $entry): int|string => $entry->getKey(), $map->getEntries()),
        );
    }


    /**
     * PHP would make an integer key and its text one array key, and a list out of either.
     */
    public function testKeepsIntegerAndTextKeysApart(): void
    {
        $map = $this->decode('a200613061306130');

        $this->assertInstanceOf(MapValue::class, $map);
        $this->assertCount(2, $map);
        $this->assertSame([0, '0'], array_map(
            static fn(MapEntry $entry): int|string => $entry->getKey(),
            $map->getEntries(),
        ));
    }


    public function testReadsACoseSign1TagAsATagWithItsContent(): void
    {
        $value = $this->decode('d28440a04040');

        $this->assertInstanceOf(TaggedValue::class, $value);
        $this->assertSame(TagEnum::CoseSign1, $value->getTag());
        $this->assertEquals(
            new ArrayValue(new ByteString(''), new MapValue(), new ByteString(''), new ByteString('')),
            $value->getContent(),
        );
    }


    /**
     * What a COSE_Sign1 looks like is for the COSE classes to say.
     */
    public function testTakesAnyContentOfACoseSign1Tag(): void
    {
        $this->assertEquals(new TaggedValue(TagEnum::CoseSign1, self::int(1)), $this->decode('d201'));
    }


    public function testReadsAFullDate(): void
    {
        $value = $this->decode('d903ec6a313934302d31302d3039');

        $this->assertEquals(new FullDate('1940-10-09'), $value);
    }


    /**
     * A digest over an embedded item covers the octets it was sent in, whatever this library would have written: the
     * tag number, the length of the byte string and the integer inside are all in a longer form than they need here.
     */
    public function testKeepsTheOctetsAnEmbeddedItemWasReceivedIn(): void
    {
        $array = $this->decode('8301' . 'd90018' . '5802' . '1801' . '02');

        $this->assertInstanceOf(ArrayValue::class, $array);
        $embedded = $array->get(1);
        $this->assertInstanceOf(EmbeddedCbor::class, $embedded);
        $this->assertEquals(self::int(1), $embedded->getValue());
        $this->assertSame('1801', bin2hex($embedded->getEmbeddedBytes()));
        $this->assertSame('d9001858021801', bin2hex($embedded->toCbor()));
        $this->assertSame('8301d900185802180102', bin2hex($array->toCbor()));
    }


    public function testReadsAnEmbeddedItemInsideAnother(): void
    {
        $inner = EmbeddedCbor::fromValue(self::int(5));
        $outer = EmbeddedCbor::fromValue(new ArrayValue($inner, self::int(6)));

        $this->assertEquals($outer, (new Decoder())->decode($outer->toCbor()));
    }


    public function testRefusesDataOverALimit(): void
    {
        // [[1]], three levels and three items.
        $this->assertRefused('818101', 'deeper than 2 levels', new DecodingLimits(maxDepth: 2));
        $this->assertRefused('818101', 'more than 2 data items', new DecodingLimits(maxItems: 2));
        $this->assertRefused('818101', 'more than 2 octets', new DecodingLimits(maxBytes: 2));
        // The keys of a map are items, and the values are a level below it.
        $this->assertRefused('a10102', 'more than 2 data items', new DecodingLimits(maxItems: 2));
        $this->assertRefused('a10102', 'deeper than 1 levels', new DecodingLimits(maxDepth: 1));
        $this->assertRefused('a1018102', 'deeper than 2 levels', new DecodingLimits(maxDepth: 2));

        $this->assertInstanceOf(ArrayValue::class, $this->decode('818101', new DecodingLimits(3, 3, 3, 0)));
        $this->assertInstanceOf(MapValue::class, $this->decode('a10102', new DecodingLimits(3, 2, 3, 0)));
    }


    /**
     * An embedded item is held to what the data around it leaves of the limits: 24(h'8101'), which is the tag, its
     * byte string, the array inside and the integer in that, five octets and the two inside once more.
     */
    public function testHoldsAnEmbeddedItemToTheLimitsOfTheWhole(): void
    {
        $hex = 'd818428101';

        $this->assertRefused($hex, 'more than 6 octets', new DecodingLimits(maxBytes: 6));
        $this->assertRefused($hex, 'deeper than 3 levels', new DecodingLimits(maxDepth: 3));
        $this->assertRefused($hex, 'more than 3 data items', new DecodingLimits(maxItems: 3));
        $this->assertRefused($hex, 'more than 0 tags', new DecodingLimits(maxTags: 0));

        $this->assertInstanceOf(EmbeddedCbor::class, $this->decode($hex, new DecodingLimits(7, 4, 4, 1)));

        // 24(h'D28440A04040'), with a tag inside too.
        $hex = 'd81846d28440a04040';

        $this->assertRefused($hex, 'more than 1 tags', new DecodingLimits(maxTags: 1));
        $this->assertInstanceOf(EmbeddedCbor::class, $this->decode($hex, new DecodingLimits(maxTags: 2)));
    }


    public function testRefusesDataNestedToExhaustTheStack(): void
    {
        $this->assertRefused(str_repeat('81', 100000) . '01', 'deeper than 32 levels');
        $this->assertRefused(str_repeat('d2', 100000) . '01', 'deeper than 32 levels');

        $this->assertInstanceOf(
            ArrayValue::class,
            $this->decode(str_repeat('81', 63) . '01', new DecodingLimits(maxDepth: DecodingLimits::HIGHEST_MAX_DEPTH)),
        );
    }


    /**
     * The parts of one message, decoded one after the other, share its budget.
     */
    public function testSpendsAGivenBudgetAcrossCalls(): void
    {
        $decoder = new Decoder(new DecodingLimits(maxItems: 3));
        $budget = $decoder->newBudget();
        $decoder->decode("\x81\x01", $budget);
        $decoder->decode("\x01", $budget);

        $this->assertEquals(self::int(1), $decoder->decode("\x01"));

        $this->expectException(CborException::class);
        $this->expectExceptionMessage('more than 3 data items');

        $decoder->decode("\x01", $budget);
    }


    public function testSpendsTheTagsOfAGivenBudgetAcrossCalls(): void
    {
        $decoder = new Decoder(new DecodingLimits(maxTags: 1));
        $budget = $decoder->newBudget();
        $decoder->decode("\xd2\x01", $budget);

        $this->expectException(CborException::class);
        $this->expectExceptionMessage('more than 1 tags');

        $decoder->decode("\xd2\x01", $budget);
    }


    /**
     * The octets count before the first is read, so those of data which is refused are spent as well.
     */
    public function testSpendsTheOctetsOfRefusedData(): void
    {
        $decoder = new Decoder(new DecodingLimits(maxBytes: 2));
        $budget = $decoder->newBudget();
        $messages = [];

        foreach (["\x01\x01", "\x01"] as $bytes) {
            try {
                $decoder->decode($bytes, $budget);
            } catch (CborException $cborException) {
                $messages[] = $cborException->getMessage();
            }
        }

        $this->assertCount(2, $messages);
        $this->assertStringNotContainsString('more than 2 octets', $messages[0]);
        $this->assertStringContainsString('more than 2 octets', $messages[1]);
    }
}
