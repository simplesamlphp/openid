<?php

declare(strict_types=1);

namespace SimpleSAML\Test\OpenID\VerifiableCredentials\Mdoc;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use SimpleSAML\OpenID\Algorithms\SignatureAlgorithmBag;
use SimpleSAML\OpenID\Algorithms\SignatureAlgorithmEnum;
use SimpleSAML\OpenID\Cbor\Decoder;
use SimpleSAML\OpenID\Cbor\DecodingLimits;
use SimpleSAML\OpenID\Cbor\MajorTypeEnum;
use SimpleSAML\OpenID\Cbor\Values\ArrayValue;
use SimpleSAML\OpenID\Cbor\Values\BooleanValue;
use SimpleSAML\OpenID\Cbor\Values\ByteString;
use SimpleSAML\OpenID\Cbor\Values\DateTimeValue;
use SimpleSAML\OpenID\Cbor\Values\EmbeddedCbor;
use SimpleSAML\OpenID\Cbor\Values\FullDate;
use SimpleSAML\OpenID\Cbor\Values\IntegerValue;
use SimpleSAML\OpenID\Cbor\Values\MapEntry;
use SimpleSAML\OpenID\Cbor\Values\MapValue;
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
use SimpleSAML\OpenID\VerifiableCredentials\Mdoc\Factories\IssuerSignedFactory;
use SimpleSAML\OpenID\VerifiableCredentials\Mdoc\IssuerNameSpace;
use SimpleSAML\OpenID\VerifiableCredentials\Mdoc\IssuerSigned;
use SimpleSAML\OpenID\VerifiableCredentials\Mdoc\IssuerSignedItem;
use SimpleSAML\OpenID\VerifiableCredentials\Mdoc\MobileSecurityObject;
use SimpleSAML\OpenID\VerifiableCredentials\Mdoc\ValidityInfo;
use SimpleSAML\OpenID\VerifiableCredentials\Mdoc\ValueDigests;
use SimpleSAML\OpenID\X509\Certificate;
use SimpleSAML\OpenID\X509\CertificateChain;
use SimpleSAML\OpenID\X509\Factories\CertificateFactory;
use SimpleSAML\Test\OpenID\X509\CertificateBuilder;

#[CoversClass(IssuerSigned::class)]
#[UsesClass(SignatureAlgorithmBag::class)]
#[UsesClass(SignatureAlgorithmEnum::class)]
#[UsesClass(Decoder::class)]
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
#[UsesClass(IssuerSignedFactory::class)]
#[UsesClass(IssuerNameSpace::class)]
#[UsesClass(IssuerSignedItem::class)]
#[UsesClass(MobileSecurityObject::class)]
#[UsesClass(ValidityInfo::class)]
#[UsesClass(ValueDigests::class)]
#[UsesClass(Certificate::class)]
#[UsesClass(CertificateChain::class)]
#[UsesClass(CertificateFactory::class)]
final class IssuerSignedTest extends TestCase
{
    public function testHasTheDataElementsByNameSpace(): void
    {
        $dataElements = new MapValue(
            // Names PHP makes integers of as array keys.
            new MapEntry('0', new MapValue(new MapEntry('0', new TextString('a')))),
            new MapEntry('org.example', new MapValue(
                new MapEntry('1', new IntegerValue(1)),
                new MapEntry('01', new IntegerValue(2)),
            )),
        );
        $issuerSigned = (new MdocBuilder(CertificateBuilder::ecKey()))->issue($dataElements);

        $this->assertSame(MdocBuilder::DOC_TYPE, $issuerSigned->getDocType());
        $this->assertSame($dataElements->toCbor(), $issuerSigned->getDataElements()->toCbor());
        $this->assertEquals(
            new TextString('a'),
            $issuerSigned->getIssuerNameSpaces()[0]->getItems()[0]->getElementValue(),
        );
    }


    public function testIsWrittenAsAMapOfItsItemsAndTheSignedMessage(): void
    {
        $issuerSigned = (new MdocBuilder(CertificateBuilder::ecKey()))->issue();
        [$nameSpace] = $issuerSigned->getIssuerNameSpaces();
        [$first, $second] = $nameSpace->getItems();

        // {"issuerAuth": [...], "nameSpaces": {"org.example.document.1.elements": [24(h'...'), 24(h'...')]}}
        $encoding = "\xa2" . "\x6a" . 'issuerAuth' . $issuerSigned->getIssuerAuth()->toCborValue()->toCbor() .
        "\x6a" . 'nameSpaces' . "\xa1" . "\x78\x1f" . MdocBuilder::NAME_SPACE . "\x82" .
        $first->toCborValue()->toCbor() . $second->toCborValue()->toCbor();

        $this->assertSame(bin2hex($encoding), bin2hex($issuerSigned->toCborValue()->toCbor()));
        $this->assertSame(
            rtrim(strtr(base64_encode($encoding), '+/', '-_'), '='),
            $issuerSigned->toBase64Url(),
        );
    }


    public function testHasNoNameSpacesWithoutDataElements(): void
    {
        $issued = (new MdocBuilder(CertificateBuilder::ecKey()))->issue();
        $issuerSigned = new IssuerSigned(new Helpers(), $issued->getIssuerAuth(), $issued->getMobileSecurityObject());

        $this->assertSame([], $issuerSigned->getIssuerNameSpaces());
        $this->assertCount(0, $issuerSigned->getDataElements());
        $this->assertFalse($issuerSigned->toCborValue()->has('nameSpaces'));
        $this->assertTrue($issuerSigned->toCborValue()->has('issuerAuth'));
    }


    public function testRefusesANameSpaceTwice(): void
    {
        $issued = (new MdocBuilder(CertificateBuilder::ecKey()))->issue();
        [$nameSpace] = $issued->getIssuerNameSpaces();

        $this->expectException(MdocException::class);
        $this->expectExceptionMessage('a namespace more than once');

        new IssuerSigned(
            new Helpers(),
            $issued->getIssuerAuth(),
            $issued->getMobileSecurityObject(),
            $nameSpace,
            $nameSpace,
        );
    }
}
