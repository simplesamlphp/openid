<?php

declare(strict_types=1);

namespace SimpleSAML\Test\OpenID\VerifiableCredentials\Mdoc;

use DateTimeImmutable;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use SimpleSAML\OpenID\Algorithms\SignatureAlgorithmBag;
use SimpleSAML\OpenID\Cbor\ByteReader;
use SimpleSAML\OpenID\Cbor\Decoder;
use SimpleSAML\OpenID\Cbor\DecodingBudget;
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
use SimpleSAML\OpenID\Cose\CoseSign1Verifier;
use SimpleSAML\OpenID\Cose\CurveEnum;
use SimpleSAML\OpenID\Cose\EcdsaSignature;
use SimpleSAML\OpenID\Cose\Factories\CoseKeyFactory;
use SimpleSAML\OpenID\Cose\Factories\CoseSign1Factory;
use SimpleSAML\OpenID\Cose\ProtectedHeader;
use SimpleSAML\OpenID\Decorators\DateIntervalDecorator;
use SimpleSAML\OpenID\Factories\DateIntervalDecoratorFactory;
use SimpleSAML\OpenID\Helpers;
use SimpleSAML\OpenID\Serializers\JwsSerializerBag;
use SimpleSAML\OpenID\SupportedAlgorithms;
use SimpleSAML\OpenID\SupportedSerializers;
use SimpleSAML\OpenID\VerifiableCredentials;
use SimpleSAML\OpenID\VerifiableCredentials\Mdoc\DigestAlgorithmEnum;
use SimpleSAML\OpenID\VerifiableCredentials\Mdoc\IssuerNameSpace;
use SimpleSAML\OpenID\VerifiableCredentials\Mdoc\IssuerSigned;
use SimpleSAML\OpenID\VerifiableCredentials\Mdoc\IssuerSignedIntegrityVerifier;
use SimpleSAML\OpenID\VerifiableCredentials\Mdoc\IssuerSignedItem;
use SimpleSAML\OpenID\VerifiableCredentials\Mdoc\IssuerSignedParser;
use SimpleSAML\OpenID\VerifiableCredentials\Mdoc\MobileSecurityObject;
use SimpleSAML\OpenID\VerifiableCredentials\Mdoc\ValidityInfo;
use SimpleSAML\OpenID\VerifiableCredentials\Mdoc\ValueDigests;
use SimpleSAML\OpenID\X509\Certificate;
use SimpleSAML\OpenID\X509\Factories\CertificateFactory;

/**
 * Reads mdoc credentials another implementation issued, SUNET/vc. How they were made is in the README.md beside them.
 */
#[CoversClass(IssuerSignedParser::class)]
#[CoversClass(IssuerSignedIntegrityVerifier::class)]
#[UsesClass(SignatureAlgorithmBag::class)]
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
#[UsesClass(TextString::class)]
#[UsesClass(Cose::class)]
#[UsesClass(CoseAlgorithmEnum::class)]
#[UsesClass(CoseKey::class)]
#[UsesClass(CoseSign1::class)]
#[UsesClass(CoseSign1Verifier::class)]
#[UsesClass(CurveEnum::class)]
#[UsesClass(EcdsaSignature::class)]
#[UsesClass(CoseKeyFactory::class)]
#[UsesClass(CoseSign1Factory::class)]
#[UsesClass(ProtectedHeader::class)]
#[UsesClass(DateIntervalDecorator::class)]
#[UsesClass(DateIntervalDecoratorFactory::class)]
#[UsesClass(Helpers::class)]
#[UsesClass(Helpers\Base64Url::class)]
#[UsesClass(Helpers\Jwk::class)]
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
#[UsesClass(CertificateFactory::class)]
final class SunetVcInteropTest extends TestCase
{
    /**
     * @return iterable<string,array{array<string,string>}>
     */
    public static function provideCredentials(): iterable
    {
        $json = (string)file_get_contents(__DIR__ . '/../../../data/mdoc-sunet-vc/credentials.json');

        /** @var list<array<string,string>> $credentials */
        $credentials = json_decode($json, true, 512, JSON_THROW_ON_ERROR);

        foreach ($credentials as $credential) {
            yield $credential['name'] => [$credential];
        }
    }


    /**
     * @param array<string,string> $credential
     */
    #[DataProvider('provideCredentials')]
    public function testReadsAndVerifiesACredential(array $credential): void
    {
        $tools = new VerifiableCredentials();
        $issuerSigned = $tools->issuerSignedParser()->fromBase64Url($credential['credential']);

        $tools->issuerSignedIntegrityVerifier()->verify(
            $issuerSigned,
            new DateTimeImmutable($credential['verifyAt']),
        );

        $this->assertSame($credential['docType'], $issuerSigned->getDocType());
        $this->assertSame($credential['credential'], $issuerSigned->toBase64Url());

        $deviceKey = $issuerSigned->getMobileSecurityObject()->getDeviceKey();
        $this->assertSame($credential['deviceKeyX'], $tools->helpers()->base64Url()->encode($deviceKey->getX()));
        $this->assertSame(
            $credential['deviceKeyY'],
            $tools->helpers()->base64Url()->encode((string)$deviceKey->getY()),
        );

        $expected = new MapValue(
            new MapEntry($credential['docType'], new MapValue(
                new MapEntry('family_name', new TextString('Đurić')),
                new MapEntry('birth_date', new FullDate('1985-03-15')),
                new MapEntry('place_of_birth', new MapValue(
                    new MapEntry('locality', new TextString('Zagreb')),
                    new MapEntry('country', new TextString('HR')),
                )),
                new MapEntry('nationality', new ArrayValue(new TextString('HR'), new TextString('UT'))),
                new MapEntry('issuance_time', new DateTimeValue('2026-12-26T00:00:00Z')),
                new MapEntry('age_over_18', new BooleanValue(true)),
                new MapEntry('age_in_years', new IntegerValue(41)),
                new MapEntry('portrait', new ByteString("\xff\xd8\xff\xe0")),
            )),
            new MapEntry('org.example.other', new MapValue(new MapEntry('family_name', new TextString('Đurić')))),
        );
        $this->assertSame(bin2hex($expected->toCbor()), bin2hex($issuerSigned->getDataElements()->toCbor()));
    }
}
