<?php

declare(strict_types=1);

namespace SimpleSAML\Test\OpenID\VerifiableCredentials\Mdoc;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use SimpleSAML\OpenID\Algorithms\SignatureAlgorithmBag;
use SimpleSAML\OpenID\Algorithms\SignatureAlgorithmEnum;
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
use SimpleSAML\OpenID\Cose;
use SimpleSAML\OpenID\Cose\CoseAlgorithmEnum;
use SimpleSAML\OpenID\Cose\CoseKey;
use SimpleSAML\OpenID\Cose\CoseSign1;
use SimpleSAML\OpenID\Cose\CurveEnum;
use SimpleSAML\OpenID\Cose\Factories\CoseKeyFactory;
use SimpleSAML\OpenID\Cose\Factories\CoseSign1Factory;
use SimpleSAML\OpenID\Cose\ProtectedHeader;
use SimpleSAML\OpenID\Decorators\DateIntervalDecorator;
use SimpleSAML\OpenID\Exceptions\MdocException;
use SimpleSAML\OpenID\Factories\DateIntervalDecoratorFactory;
use SimpleSAML\OpenID\Helpers;
use SimpleSAML\OpenID\Jwk\JwkDecorator;
use SimpleSAML\OpenID\Serializers\JwsSerializerBag;
use SimpleSAML\OpenID\SupportedAlgorithms;
use SimpleSAML\OpenID\SupportedSerializers;
use SimpleSAML\OpenID\VerifiableCredentials;
use SimpleSAML\OpenID\VerifiableCredentials\Mdoc\DigestAlgorithmEnum;
use SimpleSAML\OpenID\VerifiableCredentials\Mdoc\IssuerNameSpace;
use SimpleSAML\OpenID\VerifiableCredentials\Mdoc\IssuerSigned;
use SimpleSAML\OpenID\VerifiableCredentials\Mdoc\IssuerSignedItem;
use SimpleSAML\OpenID\VerifiableCredentials\Mdoc\IssuerSignedParser;
use SimpleSAML\OpenID\VerifiableCredentials\Mdoc\MobileSecurityObject;
use SimpleSAML\OpenID\VerifiableCredentials\Mdoc\ValidityInfo;
use SimpleSAML\OpenID\VerifiableCredentials\Mdoc\ValueDigests;
use SimpleSAML\OpenID\X509\Certificate;
use SimpleSAML\OpenID\X509\CertificateChain;
use SimpleSAML\Test\OpenID\X509\CertificateBuilder;

#[CoversClass(IssuerSignedParser::class)]
#[UsesClass(SignatureAlgorithmBag::class)]
#[UsesClass(SignatureAlgorithmEnum::class)]
#[UsesClass(ByteReader::class)]
#[UsesClass(Decoder::class)]
#[UsesClass(DecodingBudget::class)]
#[UsesClass(DecodingLimits::class)]
#[UsesClass(MajorTypeEnum::class)]
#[UsesClass(ArrayValue::class)]
#[UsesClass(BooleanValue::class)]
#[UsesClass(ByteString::class)]
#[UsesClass(DateTimeValue::class)]
#[UsesClass(EmbeddedCbor::class)]
#[UsesClass(FullDate::class)]
#[UsesClass(IntegerValue::class)]
#[UsesClass(MapEntry::class)]
#[UsesClass(MapValue::class)]
#[UsesClass(NullValue::class)]
#[UsesClass(TextString::class)]
#[UsesClass(Cose::class)]
#[UsesClass(CoseAlgorithmEnum::class)]
#[UsesClass(CoseKey::class)]
#[UsesClass(CoseSign1::class)]
#[UsesClass(CurveEnum::class)]
#[UsesClass(CoseKeyFactory::class)]
#[UsesClass(CoseSign1Factory::class)]
#[UsesClass(ProtectedHeader::class)]
#[UsesClass(DateIntervalDecorator::class)]
#[UsesClass(DateIntervalDecoratorFactory::class)]
#[UsesClass(Helpers::class)]
#[UsesClass(Helpers\Base64Url::class)]
#[UsesClass(Helpers\Jwk::class)]
#[UsesClass(JwkDecorator::class)]
#[UsesClass(JwsSerializerBag::class)]
#[UsesClass(SupportedAlgorithms::class)]
#[UsesClass(SupportedSerializers::class)]
#[UsesClass(VerifiableCredentials::class)]
#[UsesClass(DigestAlgorithmEnum::class)]
#[UsesClass(IssuerNameSpace::class)]
#[UsesClass(IssuerSigned::class)]
#[UsesClass(IssuerSignedItem::class)]
#[UsesClass(MobileSecurityObject::class)]
#[UsesClass(ValidityInfo::class)]
#[UsesClass(ValueDigests::class)]
#[UsesClass(Certificate::class)]
#[UsesClass(CertificateChain::class)]
#[UsesClass(TaggedValue::class)]
final class IssuerSignedParserTest extends TestCase
{
    private static MdocBuilder $builder;

    private static IssuerSigned $issued;


    public static function setUpBeforeClass(): void
    {
        self::$builder = new MdocBuilder(CertificateBuilder::ecKey());
        self::$issued = self::$builder->issue();
    }


    private function parse(CborValueInterface $value): IssuerSigned
    {
        return self::$builder->tools->issuerSignedParser()->fromCbor($value->toCbor());
    }


    public function testReadsWhatWasIssued(): void
    {
        $issuerSigned = self::$builder->tools->issuerSignedParser()->fromBase64Url(self::$issued->toBase64Url());

        $this->assertSame(MdocBuilder::DOC_TYPE, $issuerSigned->getDocType());
        $this->assertSame(
            MdocBuilder::dataElements()->toCbor(),
            $issuerSigned->getDataElements()->toCbor(),
        );
        $this->assertSame(
            self::$issued->getMobileSecurityObject()->toCborValue()->toCbor(),
            $issuerSigned->getMobileSecurityObject()->toCborValue()->toCbor(),
        );
        $this->assertSame(self::$issued->toBase64Url(), $issuerSigned->toBase64Url());
    }


    public function testTakesOneWithoutDataElements(): void
    {
        $issuerSigned = $this->parse(MdocBuilder::with(self::$issued->toCborValue(), 'nameSpaces', null));

        $this->assertSame([], $issuerSigned->getIssuerNameSpaces());
        $this->assertSame(MdocBuilder::DOC_TYPE, $issuerSigned->getDocType());
    }


    public function testTakesATaggedMessage(): void
    {
        $issuerSigned = $this->parse(MdocBuilder::with(
            self::$issued->toCborValue(),
            'issuerAuth',
            new TaggedValue(TagEnum::CoseSign1, self::$issued->getIssuerAuth()->toCborValue()),
        ));

        $this->assertTrue($issuerSigned->getIssuerAuth()->isTagged());
        $this->assertSame(MdocBuilder::DOC_TYPE, $issuerSigned->getDocType());
    }


    public function testIgnoresMembersItDoesNotKnow(): void
    {
        $mobileSecurityObject = MdocBuilder::with(
            self::$issued->getMobileSecurityObject()->toCborValue(),
            'status',
            MdocBuilder::map(status_list: new NullValue()),
        );
        $issuerSigned = $this->parse(MdocBuilder::with(
            self::$builder->resign(self::$issued, EmbeddedCbor::fromValue($mobileSecurityObject)),
            'other',
            new NullValue(),
        ));

        $this->assertSame(MdocBuilder::DOC_TYPE, $issuerSigned->getDocType());
    }


    /**
     * @return iterable<string,array{string}>
     */
    public static function provideWhatIsNotBase64Url(): iterable
    {
        yield 'padding' => ['oA=='];
        yield 'the other alphabet' => ['+/8A'];
        yield 'bits after the last octet' => ['oB'];
        yield 'white space' => ["oA\n"];
        yield 'a length there is not' => ['oAAAA'];
    }


    #[DataProvider('provideWhatIsNotBase64Url')]
    public function testRefusesWhatIsNotBase64Url(string $credential): void
    {
        $this->expectException(MdocException::class);
        $this->expectExceptionMessage('not in base64url without padding');

        self::$builder->tools->issuerSignedParser()->fromBase64Url($credential);
    }


    /**
     * @return iterable<string,array{string, ?\SimpleSAML\OpenID\Cbor\Values\CborValueInterface, string}>
     */
    public static function provideWhatIsNoMdoc(): iterable
    {
        $item = IssuerSignedItem::fromData(1, MdocBuilder::RANDOM, 'a', new NullValue())->toCborValue();

        yield 'no signed message' => ['issuerAuth', null, 'not a map with an "issuerAuth"'];
        yield 'something else for the signed message' => [
            'issuerAuth',
            new NullValue(),
            'not usable: A COSE_Sign1 is not an array',
        ];
        yield 'no map of namespaces' => ['nameSpaces', new ArrayValue(), 'not a map with at least one'];
        yield 'no namespace' => ['nameSpaces', new MapValue(), 'not a map with at least one'];
        yield 'a namespace with a number for a name' => [
            'nameSpaces',
            new MapValue(new MapEntry(1, new ArrayValue($item))),
            'not a name with an array',
        ];
        yield 'a namespace which is no array' => [
            'nameSpaces',
            MdocBuilder::map(a: $item),
            'not a name with an array',
        ];
        yield 'a namespace without items' => [
            'nameSpaces',
            MdocBuilder::map(a: new ArrayValue()),
            'no data elements',
        ];
        yield 'an item which is none' => [
            'nameSpaces',
            MdocBuilder::map(a: new ArrayValue(new NullValue())),
            'not a map embedded in a byte string',
        ];
        yield 'an item twice' => [
            'nameSpaces',
            MdocBuilder::map(a: new ArrayValue($item, $item)),
            'a data element more than once',
        ];
    }


    #[DataProvider('provideWhatIsNoMdoc')]
    public function testRefusesWhatIsNoMdoc(string $member, ?CborValueInterface $value, string $message): void
    {
        $this->expectException(MdocException::class);
        $this->expectExceptionMessage($message);

        $this->parse(MdocBuilder::with(self::$issued->toCborValue(), $member, $value));
    }


    public function testRefusesAnArray(): void
    {
        $this->expectException(MdocException::class);
        $this->expectExceptionMessage('not a map with an "issuerAuth"');

        $this->parse(new ArrayValue(self::$issued->toCborValue()));
    }


    /**
     * @return iterable<string,array{string, ?\SimpleSAML\OpenID\Cbor\Values\CborValueInterface, string}>
     */
    public static function provideWhatIsNoMobileSecurityObject(): iterable
    {
        yield 'without a version' => ['version', null, 'no "version" in text'];
        yield 'of another version' => ['version', new TextString('1.1'), 'not of version 1.0'];
        yield 'without a digest algorithm' => ['digestAlgorithm', null, 'no "digestAlgorithm" in text'];
        yield 'with another digest algorithm' => [
            'digestAlgorithm',
            new TextString('SHA-1'),
            'digest algorithm of the mdoc is not supported',
        ];
        yield 'with the digests of another algorithm' => [
            'digestAlgorithm',
            new TextString('SHA-512'),
            'not one of SHA-512',
        ];
        yield 'without digests' => ['valueDigests', null, 'digests of the mdoc are missing'];
        yield 'without anything about the device key' => ['deviceKeyInfo', null, 'has no device key'];
        yield 'with an array about the device key' => ['deviceKeyInfo', new ArrayValue(), 'has no device key'];
        yield 'without a device key' => ['deviceKeyInfo', new MapValue(), 'has no device key'];
        yield 'with something else for the device key' => [
            'deviceKeyInfo',
            MdocBuilder::map(deviceKey: new MapValue()),
            'device key of the mdoc is not usable',
        ];
        yield 'without a document type' => ['docType', null, 'no "docType" in text'];
        yield 'with an empty document type' => ['docType', new TextString(''), 'document type of the mdoc is empty'];
        yield 'without the validity' => ['validityInfo', null, 'validity of the mdoc is missing'];
    }


    #[DataProvider('provideWhatIsNoMobileSecurityObject')]
    public function testRefusesWhatIsNoMobileSecurityObject(
        string $member,
        ?CborValueInterface $value,
        string $message,
    ): void {
        $mdoc = self::$builder->resign(self::$issued, EmbeddedCbor::fromValue(
            MdocBuilder::with(self::$issued->getMobileSecurityObject()->toCborValue(), $member, $value),
        ));

        $this->expectException(MdocException::class);
        $this->expectExceptionMessage($message);

        $this->parse($mdoc);
    }


    /**
     * @return iterable<string,array{\SimpleSAML\OpenID\Cbor\Values\CborValueInterface}>
     */
    public static function provideOtherPayloads(): iterable
    {
        yield 'a map which is not embedded' => [new MapValue()];
        yield 'a map in a byte string without a tag' => [new ByteString((new MapValue())->toCbor())];
        yield 'an embedded array' => [EmbeddedCbor::fromValue(new ArrayValue())];
    }


    #[DataProvider('provideOtherPayloads')]
    public function testRefusesAnotherPayload(CborValueInterface $payload): void
    {
        $this->expectException(MdocException::class);
        $this->expectExceptionMessage('not a map embedded in a byte string');

        $this->parse(self::$builder->resign(self::$issued, $payload));
    }


    public function testRefusesWhatIsNoCbor(): void
    {
        $this->expectException(MdocException::class);
        $this->expectExceptionMessage('not the CBOR it has to be');

        self::$builder->tools->issuerSignedParser()->fromCbor(self::$issued->toCborValue()->toCbor() . "\x00");
    }


    /**
     * The payload is taken from the limits of the message it is in: a message and a payload which are each within
     * them are refused when both are not.
     */
    public function testHoldsThePayloadToTheLimitsOfTheMessage(): void
    {
        $bytes = self::$issued->toCborValue()->toCbor();
        $payload = self::$issued->getIssuerAuth()->getPayload();
        $parser = static fn(int $maxBytes): IssuerSignedParser => (new VerifiableCredentials(
            decodingLimits: new DecodingLimits(maxBytes: $maxBytes),
        ))->issuerSignedParser();

        $this->assertInstanceOf(
            IssuerSigned::class,
            $parser(3 * strlen($bytes))->fromCbor($bytes),
        );

        $this->expectException(MdocException::class);
        $this->expectExceptionMessage('not the CBOR it has to be');

        $parser(strlen($bytes) + strlen($payload) - 1)->fromCbor($bytes);
    }


    /**
     * Something over the limit is refused for that, whatever is in it, so before it is decoded.
     */
    public function testHoldsBase64UrlToTheLimitBeforeItIsDecoded(): void
    {
        $parser = (new VerifiableCredentials(
            decodingLimits: new DecodingLimits(maxBytes: 5),
        ))->issuerSignedParser();

        foreach (['*******' => 'not in base64url', '********' => 'more than 5 octets'] as $credential => $message) {
            try {
                $parser->fromBase64Url($credential);
                $this->fail('Taken: ' . $credential);
            } catch (MdocException $mdocException) {
                $this->assertStringContainsString($message, $mdocException->getMessage());
            }
        }
    }
}
