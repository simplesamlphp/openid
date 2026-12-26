<?php

declare(strict_types=1);

namespace SimpleSAML\Test\OpenID\VerifiableCredentials\Mdoc;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use SimpleSAML\OpenID\Cbor\MajorTypeEnum;
use SimpleSAML\OpenID\Cbor\Values\ArrayValue;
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
use SimpleSAML\OpenID\VerifiableCredentials\Mdoc\IssuerNameSpace;
use SimpleSAML\OpenID\VerifiableCredentials\Mdoc\IssuerSignedItem;
use SimpleSAML\OpenID\VerifiableCredentials\Mdoc\ValueDigests;

#[CoversClass(ValueDigests::class)]
#[UsesClass(MajorTypeEnum::class)]
#[UsesClass(ByteString::class)]
#[UsesClass(EmbeddedCbor::class)]
#[UsesClass(IntegerValue::class)]
#[UsesClass(MapEntry::class)]
#[UsesClass(MapValue::class)]
#[UsesClass(NullValue::class)]
#[UsesClass(TextString::class)]
#[UsesClass(DigestAlgorithmEnum::class)]
#[UsesClass(IssuerNameSpace::class)]
#[UsesClass(IssuerSignedItem::class)]
final class ValueDigestsTest extends TestCase
{
    private function item(string $elementIdentifier, int $digestId = 1): IssuerSignedItem
    {
        return IssuerSignedItem::fromData($digestId, MdocBuilder::RANDOM, $elementIdentifier, new NullValue());
    }


    public function testHasTheDigestsOfTheItemsOfEachNameSpace(): void
    {
        $a = $this->item('a');
        $b = $this->item('b', 2147483647);
        $c = $this->item('c');
        // "1", which PHP makes an int of as an array key, is a name like any other.
        $valueDigests = ValueDigests::fromIssuerNameSpaces(
            DigestAlgorithmEnum::Sha384,
            new IssuerNameSpace('1', $a, $b),
            new IssuerNameSpace('2', $c),
        );

        $this->assertSame(DigestAlgorithmEnum::Sha384, $valueDigests->getDigestAlgorithm());
        $this->assertSame($a->getDigest(DigestAlgorithmEnum::Sha384), $valueDigests->getDigest('1', 1));
        $this->assertSame($b->getDigest(DigestAlgorithmEnum::Sha384), $valueDigests->getDigest('1', 2147483647));
        $this->assertSame($c->getDigest(DigestAlgorithmEnum::Sha384), $valueDigests->getDigest('2', 1));
        $this->assertNull($valueDigests->getDigest('2', 2147483647));
        $this->assertNull($valueDigests->getDigest('3', 1));

        $this->assertTrue($valueDigests->hasItem('1', $a));
        $this->assertTrue($valueDigests->hasItem('2', $c));
        // One of another namespace, one with another value under the same ID, and one under an ID there is not.
        $this->assertFalse($valueDigests->hasItem('2', $a));
        $this->assertFalse($valueDigests->hasItem('1', $c));
        $this->assertFalse($valueDigests->hasItem('1', $this->item('a', 2)));
        $this->assertFalse($valueDigests->hasItem('3', $a));

        $this->assertEquals(
            $valueDigests,
            ValueDigests::fromCborValue(DigestAlgorithmEnum::Sha384, $valueDigests->toCborValue()),
        );
    }


    /**
     * @return iterable<string,array{?\SimpleSAML\OpenID\Cbor\Values\CborValueInterface, string}>
     */
    public static function provideWhatAreNoDigests(): iterable
    {
        $digest = new ByteString(str_repeat('a', 32));
        $nameSpace = static fn(MapEntry ...$digests): MapValue => new MapValue(
            new MapEntry('org.example', new MapValue(...$digests)),
        );

        yield 'nothing' => [null, 'are missing'];
        yield 'an array' => [new ArrayValue(), 'are not a map'];
        yield 'an empty map' => [new MapValue(), 'has no digests'];
        yield 'a namespace with a number for a name' => [
            new MapValue(new MapEntry(1, new MapValue(new MapEntry(1, $digest)))),
            'a namespace without a name',
        ];
        yield 'a namespace with an empty name' => [
            new MapValue(new MapEntry('', new MapValue(new MapEntry(1, $digest)))),
            'a namespace without a name',
        ];
        yield 'a namespace which is no map' => [
            new MapValue(new MapEntry('org.example', new ArrayValue($digest))),
            'not a map with at least one',
        ];
        yield 'a namespace without digests' => [$nameSpace(), 'not a map with at least one'];
        yield 'an ID in text' => [$nameSpace(new MapEntry('1', $digest)), 'an ID which is not from 0'];
        yield 'an ID below the range' => [$nameSpace(new MapEntry(-1, $digest)), 'an ID which is not from 0'];
        yield 'an ID above the range' => [
            $nameSpace(new MapEntry(1, $digest), new MapEntry(2147483648, $digest)),
            'an ID which is not from 0',
        ];
        yield 'a digest in text' => [
            $nameSpace(new MapEntry(1, new TextString(str_repeat('a', 32)))),
            'not one of SHA-256',
        ];
        yield 'a digest of another length' => [
            $nameSpace(new MapEntry(1, new ByteString(str_repeat('a', 31)))),
            'not one of SHA-256',
        ];
    }


    #[DataProvider('provideWhatAreNoDigests')]
    public function testRefusesWhatAreNoDigests(?CborValueInterface $value, string $message): void
    {
        $this->expectException(MdocException::class);
        $this->expectExceptionMessage($message);

        ValueDigests::fromCborValue(DigestAlgorithmEnum::Sha256, $value);
    }


    public function testRefusesANameSpaceTwice(): void
    {
        $this->expectException(MdocException::class);
        $this->expectExceptionMessage('a namespace more than once');

        ValueDigests::fromIssuerNameSpaces(
            DigestAlgorithmEnum::Sha256,
            new IssuerNameSpace('org.example', $this->item('a')),
            new IssuerNameSpace('org.example', $this->item('b')),
        );
    }
}
