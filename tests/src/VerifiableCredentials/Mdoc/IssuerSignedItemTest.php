<?php

declare(strict_types=1);

namespace SimpleSAML\Test\OpenID\VerifiableCredentials\Mdoc;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use SimpleSAML\OpenID\Cbor\ByteReader;
use SimpleSAML\OpenID\Cbor\Decoder;
use SimpleSAML\OpenID\Cbor\DecodingBudget;
use SimpleSAML\OpenID\Cbor\DecodingLimits;
use SimpleSAML\OpenID\Cbor\MajorTypeEnum;
use SimpleSAML\OpenID\Cbor\Values\BooleanValue;
use SimpleSAML\OpenID\Cbor\Values\ByteString;
use SimpleSAML\OpenID\Cbor\Values\CborValueInterface;
use SimpleSAML\OpenID\Cbor\Values\EmbeddedCbor;
use SimpleSAML\OpenID\Cbor\Values\IntegerValue;
use SimpleSAML\OpenID\Cbor\Values\MapEntry;
use SimpleSAML\OpenID\Cbor\Values\MapValue;
use SimpleSAML\OpenID\Cbor\Values\NullValue;
use SimpleSAML\OpenID\Cbor\Values\TextString;
use SimpleSAML\OpenID\Exceptions\MdocException;
use SimpleSAML\OpenID\VerifiableCredentials\Mdoc\DigestAlgorithmEnum;
use SimpleSAML\OpenID\VerifiableCredentials\Mdoc\IssuerSignedItem;

#[CoversClass(IssuerSignedItem::class)]
#[UsesClass(ByteReader::class)]
#[UsesClass(Decoder::class)]
#[UsesClass(DecodingBudget::class)]
#[UsesClass(DecodingLimits::class)]
#[UsesClass(MajorTypeEnum::class)]
#[UsesClass(BooleanValue::class)]
#[UsesClass(ByteString::class)]
#[UsesClass(EmbeddedCbor::class)]
#[UsesClass(IntegerValue::class)]
#[UsesClass(MapEntry::class)]
#[UsesClass(MapValue::class)]
#[UsesClass(NullValue::class)]
#[UsesClass(TextString::class)]
#[UsesClass(DigestAlgorithmEnum::class)]
final class IssuerSignedItemTest extends TestCase
{
    private const RANDOM = "\x01\x02\x03\x04\x05\x06\x07\x08\x09\x0a\x0b\x0c\x0d\x0e\x0f\x10";

    /**
     * {"random": h'0102...10', "digestID": 7, "elementValue": true, "elementIdentifier": "a"}, in that order: the keys
     * by their length first, since the length is the first octet of each.
     */
    private const ENCODED = 'a4' . '6672616e646f6d' . '500102030405060708090a0b0c0d0e0f10' .
    '686469676573744944' . '07' . '6c656c656d656e7456616c7565' . 'f5' . '71656c656d656e744964656e746966696572' . '6161';


    public function testEncodesANewItem(): void
    {
        $item = IssuerSignedItem::fromData(7, self::RANDOM, 'a', new BooleanValue(true));

        $this->assertSame(7, $item->getDigestId());
        $this->assertSame(self::RANDOM, $item->getRandom());
        $this->assertSame('a', $item->getElementIdentifier());
        $this->assertEquals(new BooleanValue(true), $item->getElementValue());

        // The tag 24, and a byte string of 69 octets.
        $encoding = 'd818' . '5845' . self::ENCODED;
        $this->assertSame($encoding, bin2hex($item->toCborValue()->toCbor()));
        $this->assertSame(
            hash('sha256', (string)hex2bin($encoding)),
            bin2hex($item->getDigest(DigestAlgorithmEnum::Sha256)),
        );
    }


    public function testKeepsTheOctetsItCameIn(): void
    {
        // The members in another order, one this library does not know, the digest ID in more octets than it needs,
        // and the length of the byte string as well.
        $item = 'a5' . '686469676573744944' . '1807' .
        '6672616e646f6d' . '500102030405060708090a0b0c0d0e0f10' . '6178' . '01' .
        '71656c656d656e744964656e746966696572' . '6161' . '6c656c656d656e7456616c7565' . 'f5';
        $encoding = 'd818' . '590049' . $item;

        $received = IssuerSignedItem::fromCborValue((new Decoder())->decode((string)hex2bin($encoding)));

        $this->assertSame(7, $received->getDigestId());
        $this->assertSame(self::RANDOM, $received->getRandom());
        $this->assertSame('a', $received->getElementIdentifier());
        $this->assertEquals(new BooleanValue(true), $received->getElementValue());
        $this->assertSame($encoding, bin2hex($received->toCborValue()->toCbor()));
        $this->assertSame(
            hash('sha512', (string)hex2bin($encoding)),
            bin2hex($received->getDigest(DigestAlgorithmEnum::Sha512)),
        );
    }


    public function testTakesNullForAValue(): void
    {
        $item = IssuerSignedItem::fromCborValue(
            IssuerSignedItem::fromData(0, MdocBuilder::RANDOM, 'a', new NullValue())->toCborValue(),
        );

        $this->assertInstanceOf(NullValue::class, $item->getElementValue());
    }


    #[TestWith([0])]
    #[TestWith([2147483647])]
    public function testTakesTheEndsOfTheRangeOfDigestIds(int $digestId): void
    {
        $this->assertSame(
            $digestId,
            IssuerSignedItem::fromData($digestId, MdocBuilder::RANDOM, 'a', new NullValue())->getDigestId(),
        );
    }


    #[TestWith([-1])]
    #[TestWith([2147483648])]
    public function testRefusesADigestIdOutOfRange(int $digestId): void
    {
        $this->expectException(MdocException::class);
        $this->expectExceptionMessage('digest ID');

        IssuerSignedItem::fromData($digestId, MdocBuilder::RANDOM, 'a', new NullValue());
    }


    #[TestWith(['', 'is empty'])]
    #[TestWith(["\xff", 'not UTF-8'])]
    public function testRefusesAnIdentifierWhichIsNone(string $elementIdentifier, string $message): void
    {
        $this->expectException(MdocException::class);
        $this->expectExceptionMessage($message);

        IssuerSignedItem::fromData(1, MdocBuilder::RANDOM, $elementIdentifier, new NullValue());
    }


    /**
     * @return iterable<string,array{\SimpleSAML\OpenID\Cbor\Values\CborValueInterface}>
     */
    public static function provideWhatIsNoItem(): iterable
    {
        $members = [
            'digestID' => new IntegerValue(1),
            'random' => new ByteString(MdocBuilder::RANDOM),
            'elementIdentifier' => new TextString('a'),
            'elementValue' => new TextString('b'),
        ];

        yield 'a map which is not embedded' => [MdocBuilder::map(...$members)];
        yield 'something else embedded' => [EmbeddedCbor::fromValue(new TextString('a'))];
        yield 'an empty map' => [EmbeddedCbor::fromValue(new MapValue())];

        foreach (array_keys($members) as $name) {
            yield 'without ' . $name => [
                EmbeddedCbor::fromValue(MdocBuilder::map(...array_diff_key($members, [$name => true]))),
            ];
        }

        yield 'a digest ID in text' => [
            EmbeddedCbor::fromValue(MdocBuilder::map(...[...$members, 'digestID' => new TextString('1')])),
        ];
        yield 'a random value in text' => [
            EmbeddedCbor::fromValue(
                MdocBuilder::map(...[...$members, 'random' => new TextString(MdocBuilder::RANDOM)]),
            ),
        ];
        yield 'an identifier in octets' => [
            EmbeddedCbor::fromValue(MdocBuilder::map(...[...$members, 'elementIdentifier' => new ByteString('a')])),
        ];
    }


    #[DataProvider('provideWhatIsNoItem')]
    public function testRefusesWhatIsNoItem(CborValueInterface $value): void
    {
        $this->expectException(MdocException::class);
        $this->expectExceptionMessage('An mdoc data element');

        IssuerSignedItem::fromCborValue($value);
    }


    public function testRefusesARandomValueWhichIsTooShort(): void
    {
        $this->expectException(MdocException::class);
        $this->expectExceptionMessage('shorter than 16 octets');

        IssuerSignedItem::fromData(1, substr(MdocBuilder::RANDOM, 1), 'a', new NullValue());
    }
}
