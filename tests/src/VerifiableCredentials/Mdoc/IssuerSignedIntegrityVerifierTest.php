<?php

declare(strict_types=1);

namespace SimpleSAML\Test\OpenID\VerifiableCredentials\Mdoc;

use DateTimeImmutable;
use Jose\Component\Signature\Algorithm\ES256;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DoesNotPerformAssertions;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use SimpleSAML\OpenID\Algorithms\SignatureAlgorithmBag;
use SimpleSAML\OpenID\Algorithms\SignatureAlgorithmEnum;
use SimpleSAML\OpenID\Cbor\ByteReader;
use SimpleSAML\OpenID\Cbor\Decoder;
use SimpleSAML\OpenID\Cbor\DecodingBudget;
use SimpleSAML\OpenID\Cbor\DecodingLimits;
use SimpleSAML\OpenID\Cbor\MajorTypeEnum;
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
use SimpleSAML\OpenID\VerifiableCredentials\Mdoc\IssuerSignedIntegrityVerifier;
use SimpleSAML\OpenID\VerifiableCredentials\Mdoc\IssuerSignedItem;
use SimpleSAML\OpenID\VerifiableCredentials\Mdoc\IssuerSignedParser;
use SimpleSAML\OpenID\VerifiableCredentials\Mdoc\MobileSecurityObject;
use SimpleSAML\OpenID\VerifiableCredentials\Mdoc\ValidityInfo;
use SimpleSAML\OpenID\VerifiableCredentials\Mdoc\ValueDigests;
use SimpleSAML\OpenID\X509\Certificate;
use SimpleSAML\OpenID\X509\CertificateChain;
use SimpleSAML\OpenID\X509\Factories\CertificateFactory;
use SimpleSAML\Test\OpenID\X509\CertificateBuilder;

#[CoversClass(IssuerSignedIntegrityVerifier::class)]
#[UsesClass(SignatureAlgorithmEnum::class)]
#[UsesClass(ByteReader::class)]
#[UsesClass(Decoder::class)]
#[UsesClass(DecodingBudget::class)]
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
#[UsesClass(Helpers::class)]
#[UsesClass(Helpers\Base64Url::class)]
#[UsesClass(Helpers\Jwk::class)]
#[UsesClass(JwkDecorator::class)]
#[UsesClass(VerifiableCredentials::class)]
#[UsesClass(DigestAlgorithmEnum::class)]
#[UsesClass(IssuerNameSpace::class)]
#[UsesClass(IssuerSigned::class)]
#[UsesClass(IssuerSignedItem::class)]
#[UsesClass(IssuerSignedParser::class)]
#[UsesClass(MobileSecurityObject::class)]
#[UsesClass(ValidityInfo::class)]
#[UsesClass(ValueDigests::class)]
#[UsesClass(Certificate::class)]
#[UsesClass(CertificateChain::class)]
#[UsesClass(CertificateFactory::class)]
#[UsesClass(SignatureAlgorithmBag::class)]
#[UsesClass(DecodingLimits::class)]
#[UsesClass(DateIntervalDecorator::class)]
#[UsesClass(DateIntervalDecoratorFactory::class)]
#[UsesClass(JwsSerializerBag::class)]
#[UsesClass(SupportedAlgorithms::class)]
#[UsesClass(SupportedSerializers::class)]
#[UsesClass(IssuerSignedFactory::class)]
final class IssuerSignedIntegrityVerifierTest extends TestCase
{
    private static MdocBuilder $builder;

    private static IssuerSigned $issued;


    public static function setUpBeforeClass(): void
    {
        self::$builder = new MdocBuilder(CertificateBuilder::ecKey());
        self::$issued = self::$builder->issue();
    }


    private function verify(IssuerSigned|MapValue $mdoc, ?DateTimeImmutable $dateTime = null): void
    {
        self::$builder->tools->issuerSignedIntegrityVerifier()->verify(
            $mdoc instanceof MapValue ? self::$builder->tools->issuerSignedParser()->fromCbor($mdoc->toCbor()) : $mdoc,
            $dateTime ?? new DateTimeImmutable(),
        );
    }


    private function expectRefusal(string $message): void
    {
        $this->expectException(MdocException::class);
        $this->expectExceptionMessage($message);
    }


    /**
     * The four values of the "issuerAuth", with another one in the place given.
     */
    private function withIssuerAuthValue(int $index, CborValueInterface $value): MapValue
    {
        $issuerAuth = self::$issued->getIssuerAuth()->toCborValue();
        $this->assertInstanceOf(ArrayValue::class, $issuerAuth);
        $values = $issuerAuth->getValues();
        $values[$index] = $value;

        return MdocBuilder::with(self::$issued->toCborValue(), 'issuerAuth', new ArrayValue(...$values));
    }


    #[DoesNotPerformAssertions]
    public function testAcceptsWhatWasIssued(): void
    {
        $this->verify(self::$issued);
        $this->verify(self::$issued->toCborValue());
        // The holder may leave data elements out.
        $this->verify(MdocBuilder::with(self::$issued->toCborValue(), 'nameSpaces', MdocBuilder::map(...[
            MdocBuilder::NAME_SPACE => new ArrayValue(
                self::$issued->getIssuerNameSpaces()[0]->getItems()[1]->toCborValue(),
            ),
        ])));
    }


    /**
     * The certificate can be in the protected header too, and be marked as critical there: it is processed.
     */
    #[DoesNotPerformAssertions]
    public function testAcceptsACriticalCertificateInTheProtectedHeader(): void
    {
        $issuerAuth = self::$issued->getIssuerAuth();
        $protectedHeader = ProtectedHeader::fromParameters(new MapValue(
            new MapEntry(1, new IntegerValue(-7)),
            new MapEntry(2, new ArrayValue(new IntegerValue(33))),
            new MapEntry(33, new ByteString(self::$builder->x5chain->getLeaf()->getDer())),
        ));

        $this->verify(new IssuerSigned(
            new Helpers(),
            new CoseSign1(
                $protectedHeader,
                new MapValue(),
                $issuerAuth->getPayload(),
                (new ES256())->sign(
                    self::$builder->signingKey->jwk(),
                    CoseSign1::encodeSignatureInput($protectedHeader->getBytes(), $issuerAuth->getPayload(), ''),
                ),
            ),
            self::$issued->getMobileSecurityObject(),
            ...self::$issued->getIssuerNameSpaces(),
        ));
    }


    public function testRefusesOneWithoutACertificate(): void
    {
        $this->expectRefusal('does not bring the certificate of its signer');
        $this->verify($this->withIssuerAuthValue(1, new MapValue()));
    }


    public function testRefusesACertificateWhichIsNone(): void
    {
        $this->expectRefusal('Unable to verify the mdoc with its certificate');
        $this->verify($this->withIssuerAuthValue(1, new MapValue(
            new MapEntry(33, new ByteString('certificate')),
        )));
    }


    public function testRefusesASignatureOfAnotherKey(): void
    {
        $other = (new MdocBuilder(CertificateBuilder::ecKey()))->issue();

        $this->expectRefusal('does not verify');
        $this->verify($this->withIssuerAuthValue(1, $other->getIssuerAuth()->getUnprotectedHeader()));
    }


    public function testRefusesAPayloadWhichWasNotSigned(): void
    {
        $this->expectRefusal('does not verify');
        $this->verify($this->withIssuerAuthValue(2, new ByteString(EmbeddedCbor::fromValue(MdocBuilder::with(
            self::$issued->getMobileSecurityObject()->toCborValue(),
            'docType',
            new TextString('org.example.document.2'),
        ))->toCbor())));
    }


    public function testRefusesADataElementWithAnotherValue(): void
    {
        [$first, $second] = self::$issued->getIssuerNameSpaces()[0]->getItems();

        $this->expectRefusal('a data element its issuer did not sign');
        $this->verify(MdocBuilder::with(self::$issued->toCborValue(), 'nameSpaces', MdocBuilder::map(...[
            MdocBuilder::NAME_SPACE => new ArrayValue(
                $first->toCborValue(),
                IssuerSignedItem::fromData(
                    $second->getDigestId(),
                    $second->getRandom(),
                    $second->getElementIdentifier(),
                    new TextString('another'),
                )->toCborValue(),
            ),
        ])));
    }


    public function testRefusesADataElementInAnotherNameSpace(): void
    {
        $this->expectRefusal('a data element its issuer did not sign');
        $this->verify(MdocBuilder::with(self::$issued->toCborValue(), 'nameSpaces', MdocBuilder::map(
            other: new ArrayValue(self::$issued->getIssuerNameSpaces()[0]->getItems()[0]->toCborValue()),
        )));
    }


    /**
     * An object put together by hand, whose mobile security object has the digests of its data elements, but is not
     * the one in the signed payload.
     */
    public function testRefusesAnObjectWhichSaysSomethingElseThanWhatWasSigned(): void
    {
        $other = self::$builder->issue(MdocBuilder::map(...[
            MdocBuilder::NAME_SPACE => MdocBuilder::map(family_name: new TextString('Another')),
        ]));

        $this->expectRefusal('a data element its issuer did not sign');
        $this->verify(new IssuerSigned(
            new Helpers(),
            self::$issued->getIssuerAuth(),
            $other->getMobileSecurityObject(),
            ...$other->getIssuerNameSpaces(),
        ));
    }


    public function testRefusesOneWhichOutlivesItsCertificate(): void
    {
        $now = new DateTimeImmutable();
        $validityInfo = ValidityInfo::fromDateTimes($now, $now, $now->modify('+2 days'));

        $this->expectRefusal('valid for longer than its certificate');
        $this->verify(self::$builder->resign(self::$issued, EmbeddedCbor::fromValue(MdocBuilder::with(
            self::$issued->getMobileSecurityObject()->toCborValue(),
            'validityInfo',
            $validityInfo->toCborValue(),
        ))));
    }


    public function testRefusesOneWhichIsNotValidAtTheTime(): void
    {
        $validUntil = self::$issued->getMobileSecurityObject()->getValidityInfo()->getValidUntil();

        $this->expectRefusal('not valid at the given time');
        $this->verify(self::$issued, DateTimeImmutable::createFromInterface($validUntil)->modify('+1 second'));
    }
}
