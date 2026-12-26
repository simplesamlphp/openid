<?php

declare(strict_types=1);

namespace SimpleSAML\Test\OpenID\VerifiableCredentials\Mdoc;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use SimpleSAML\OpenID\Algorithms\SignatureAlgorithmBag;
use SimpleSAML\OpenID\Cbor\DecodingLimits;
use SimpleSAML\OpenID\Cbor\MajorTypeEnum;
use SimpleSAML\OpenID\Cbor\Values\ByteString;
use SimpleSAML\OpenID\Cbor\Values\DateTimeValue;
use SimpleSAML\OpenID\Cbor\Values\EmbeddedCbor;
use SimpleSAML\OpenID\Cbor\Values\FullDate;
use SimpleSAML\OpenID\Cbor\Values\IntegerValue;
use SimpleSAML\OpenID\Cbor\Values\MapEntry;
use SimpleSAML\OpenID\Cbor\Values\MapValue;
use SimpleSAML\OpenID\Cbor\Values\NullValue;
use SimpleSAML\OpenID\Cbor\Values\TextString;
use SimpleSAML\OpenID\Cose;
use SimpleSAML\OpenID\Cose\CoseKey;
use SimpleSAML\OpenID\Cose\CurveEnum;
use SimpleSAML\OpenID\Cose\Factories\CoseKeyFactory;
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
use SimpleSAML\OpenID\VerifiableCredentials\Mdoc\IssuerSignedItem;
use SimpleSAML\OpenID\VerifiableCredentials\Mdoc\MobileSecurityObject;
use SimpleSAML\OpenID\VerifiableCredentials\Mdoc\ValidityInfo;
use SimpleSAML\OpenID\VerifiableCredentials\Mdoc\ValueDigests;
use SimpleSAML\OpenID\X509\Certificate;
use SimpleSAML\OpenID\X509\CertificateChain;
use SimpleSAML\OpenID\X509\Factories\CertificateFactory;
use SimpleSAML\Test\OpenID\X509\CertificateBuilder;

#[CoversClass(MobileSecurityObject::class)]
#[UsesClass(SignatureAlgorithmBag::class)]
#[UsesClass(DecodingLimits::class)]
#[UsesClass(MajorTypeEnum::class)]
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
#[UsesClass(CoseKey::class)]
#[UsesClass(CurveEnum::class)]
#[UsesClass(CoseKeyFactory::class)]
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
#[UsesClass(IssuerSignedItem::class)]
#[UsesClass(ValidityInfo::class)]
#[UsesClass(ValueDigests::class)]
#[UsesClass(Certificate::class)]
#[UsesClass(CertificateChain::class)]
#[UsesClass(CertificateFactory::class)]
final class MobileSecurityObjectTest extends TestCase
{
    private function sut(string $docType): MobileSecurityObject
    {
        return new MobileSecurityObject(
            $docType,
            ValueDigests::fromIssuerNameSpaces(DigestAlgorithmEnum::Sha512, new IssuerNameSpace(
                'org.example',
                IssuerSignedItem::fromData(1, MdocBuilder::RANDOM, 'a', new NullValue()),
            )),
            (new MdocBuilder(CertificateBuilder::ecKey()))->deviceKey(),
            MdocBuilder::validityInfo(),
        );
    }


    public function testIsWrittenWithItsMembers(): void
    {
        $sut = $this->sut('org.example.1');

        $this->assertSame('org.example.1', $sut->getDocType());
        $this->assertSame(
            MdocBuilder::map(
                version: new TextString('1.0'),
                digestAlgorithm: new TextString('SHA-512'),
                valueDigests: $sut->getValueDigests()->toCborValue(),
                deviceKeyInfo: MdocBuilder::map(deviceKey: $sut->getDeviceKey()->toCborValue()),
                docType: new TextString('org.example.1'),
                validityInfo: $sut->getValidityInfo()->toCborValue(),
            )->toCbor(),
            $sut->toCborValue()->toCbor(),
        );
    }


    public function testRefusesAnEmptyDocumentType(): void
    {
        $this->expectException(MdocException::class);
        $this->expectExceptionMessage('document type of the mdoc is empty');

        $this->sut('');
    }


    public function testRefusesToWriteADocumentTypeWhichIsNotUtf8(): void
    {
        $sut = $this->sut("\xff");

        $this->expectException(MdocException::class);
        $this->expectExceptionMessage('document type of the mdoc is not UTF-8');

        $sut->toCborValue();
    }
}
