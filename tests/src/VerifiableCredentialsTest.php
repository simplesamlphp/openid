<?php

declare(strict_types=1);

namespace SimpleSAML\Test\OpenID;

use DateInterval;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use SimpleSAML\OpenID\Algorithms\AlgorithmManagerDecorator;
use SimpleSAML\OpenID\Algorithms\SignatureAlgorithmBag;
use SimpleSAML\OpenID\Cbor\ByteReader;
use SimpleSAML\OpenID\Cbor\Decoder;
use SimpleSAML\OpenID\Cbor\DecodingBudget;
use SimpleSAML\OpenID\Cbor\DecodingLimits;
use SimpleSAML\OpenID\Cbor\Values\TextString;
use SimpleSAML\OpenID\Cose;
use SimpleSAML\OpenID\Cose\CoseSign1Verifier;
use SimpleSAML\OpenID\Cose\Factories\CoseKeyFactory;
use SimpleSAML\OpenID\Cose\Factories\CoseSign1Factory;
use SimpleSAML\OpenID\Decorators\DateIntervalDecorator;
use SimpleSAML\OpenID\Exceptions\CborException;
use SimpleSAML\OpenID\Factories\AlgorithmManagerDecoratorFactory;
use SimpleSAML\OpenID\Factories\ClaimFactory;
use SimpleSAML\OpenID\Factories\DateIntervalDecoratorFactory;
use SimpleSAML\OpenID\Factories\JwsSerializerManagerDecoratorFactory;
use SimpleSAML\OpenID\Helpers;
use SimpleSAML\OpenID\Jwks\Factories\JwksDecoratorFactory;
use SimpleSAML\OpenID\Jws\Factories\JwsDecoratorBuilderFactory;
use SimpleSAML\OpenID\Jws\Factories\JwsVerifierDecoratorFactory;
use SimpleSAML\OpenID\Jws\JwsDecoratorBuilder;
use SimpleSAML\OpenID\Jws\JwsVerifierDecorator;
use SimpleSAML\OpenID\SdJwt\Factories\DisclosureBagFactory;
use SimpleSAML\OpenID\SdJwt\Factories\DisclosureFactory;
use SimpleSAML\OpenID\Serializers\JwsSerializerBag;
use SimpleSAML\OpenID\Serializers\JwsSerializerManagerDecorator;
use SimpleSAML\OpenID\SupportedAlgorithms;
use SimpleSAML\OpenID\SupportedSerializers;
use SimpleSAML\OpenID\VerifiableCredentials;
use SimpleSAML\OpenID\VerifiableCredentials\ClaimsPathPointerResolver;
use SimpleSAML\OpenID\VerifiableCredentials\Factories\CredentialOfferFactory;
use SimpleSAML\OpenID\VerifiableCredentials\Factories\KeyAttestationFactory;
use SimpleSAML\OpenID\VerifiableCredentials\Factories\OpenId4VciProofFactory;
use SimpleSAML\OpenID\VerifiableCredentials\Factories\TxCodeFactory;
use SimpleSAML\OpenID\VerifiableCredentials\Mdoc\Factories\IssuerSignedFactory;
use SimpleSAML\OpenID\VerifiableCredentials\Mdoc\IssuerSignedIntegrityVerifier;
use SimpleSAML\OpenID\VerifiableCredentials\Mdoc\IssuerSignedParser;
use SimpleSAML\OpenID\VerifiableCredentials\SdJwtVc\Factories\SdJwtVcFactory;
use SimpleSAML\OpenID\VerifiableCredentials\VcDataModel\Factories\JwtVcJsonFactory;
use SimpleSAML\OpenID\VerifiableCredentials\VcDataModel2\Factories\VcSdJwtFactory;
use SimpleSAML\OpenID\X509\Factories\CertificateFactory;

#[\PHPUnit\Framework\Attributes\CoversClass(VerifiableCredentials::class)]
#[UsesClass(DateIntervalDecorator::class)]
#[UsesClass(DateIntervalDecoratorFactory::class)]
#[UsesClass(Helpers::class)]
#[UsesClass(ClaimsPathPointerResolver::class)]
#[UsesClass(JwsDecoratorBuilderFactory::class)]
#[UsesClass(JwsSerializerManagerDecoratorFactory::class)]
#[UsesClass(JwsSerializerManagerDecorator::class)]
#[UsesClass(AlgorithmManagerDecoratorFactory::class)]
#[UsesClass(AlgorithmManagerDecorator::class)]
#[UsesClass(JwsDecoratorBuilder::class)]
#[UsesClass(JwsVerifierDecoratorFactory::class)]
#[UsesClass(JwsVerifierDecorator::class)]
#[UsesClass(JwksDecoratorFactory::class)]
#[UsesClass(ClaimFactory::class)]
#[UsesClass(JwtVcJsonFactory::class)]
#[UsesClass(CredentialOfferFactory::class)]
#[UsesClass(OpenId4VciProofFactory::class)]
#[UsesClass(KeyAttestationFactory::class)]
#[UsesClass(DisclosureFactory::class)]
#[UsesClass(DisclosureBagFactory::class)]
#[UsesClass(SdJwtVcFactory::class)]
#[UsesClass(TxCodeFactory::class)]
#[UsesClass(SignatureAlgorithmBag::class)]
#[UsesClass(ByteReader::class)]
#[UsesClass(Decoder::class)]
#[UsesClass(DecodingBudget::class)]
#[UsesClass(DecodingLimits::class)]
#[UsesClass(TextString::class)]
#[UsesClass(Cose::class)]
#[UsesClass(JwsSerializerBag::class)]
#[UsesClass(SupportedAlgorithms::class)]
#[UsesClass(SupportedSerializers::class)]
#[UsesClass(CoseSign1Verifier::class)]
#[UsesClass(CoseKeyFactory::class)]
#[UsesClass(CoseSign1Factory::class)]
#[UsesClass(IssuerSignedFactory::class)]
#[UsesClass(IssuerSignedIntegrityVerifier::class)]
#[UsesClass(IssuerSignedParser::class)]
#[UsesClass(CertificateFactory::class)]
final class VerifiableCredentialsTest extends TestCase
{
    /**
     * @var \PHPUnit\Framework\MockObject\Stub&\SimpleSAML\OpenID\SupportedSerializers
     */
    protected \PHPUnit\Framework\MockObject\Stub $supportedSerializersMock;

    /**
     * @var \PHPUnit\Framework\MockObject\Stub&\SimpleSAML\OpenID\SupportedAlgorithms
     */
    protected \PHPUnit\Framework\MockObject\Stub $supportedAlgorithmsMock;

    /**
     * @var \PHPUnit\Framework\MockObject\Stub&\Psr\Log\LoggerInterface
     */
    protected \PHPUnit\Framework\MockObject\Stub $loggerMock;

    protected DateInterval $timestampValidationLeeway;


    protected function setUp(): void
    {
        $this->supportedSerializersMock = $this->createStub(SupportedSerializers::class);
        $this->supportedAlgorithmsMock = $this->createStub(SupportedAlgorithms::class);
        $this->loggerMock = $this->createStub(LoggerInterface::class);
        $this->timestampValidationLeeway = new DateInterval('PT1M');
    }


    protected function sut(
        ?SupportedSerializers $supportedSerializers = null,
        ?SupportedAlgorithms $supportedAlgorithms = null,
        ?LoggerInterface $logger = null,
        ?DateInterval $timestampValidationLeeway = null,
    ): VerifiableCredentials {
        $supportedSerializers ??= $this->supportedSerializersMock;
        $supportedAlgorithms ??= $this->supportedAlgorithmsMock;
        $logger ??= $this->loggerMock;
        $timestampValidationLeeway ??= $this->timestampValidationLeeway;

        return new VerifiableCredentials(
            $supportedSerializers,
            $supportedAlgorithms,
            $logger,
            $timestampValidationLeeway,
        );
    }


    public function testCanCreateInstance(): void
    {
        $this->assertInstanceOf(VerifiableCredentials::class, $this->sut());
    }


    public function testCanBuildTools(): void
    {
        $sut = $this->sut();

        $this->assertInstanceOf(
            DateIntervalDecoratorFactory::class,
            $sut->dateIntervalDecoratorFactory(),
        );

        $this->assertInstanceOf(
            Helpers::class,
            $sut->helpers(),
        );

        $this->assertInstanceOf(
            ClaimsPathPointerResolver::class,
            $sut->claimsPathPointerResolver(),
        );

        $this->assertInstanceOf(
            JwsDecoratorBuilderFactory::class,
            $sut->jwsDecoratorBuilderFactory(),
        );

        $this->assertInstanceOf(
            JwsSerializerManagerDecoratorFactory::class,
            $sut->jwsSerializerManagerDecoratorFactory(),
        );

        $this->assertInstanceOf(
            JwsDecoratorBuilderFactory::class,
            $sut->jwsDecoratorBuilderFactory(),
        );

        $this->assertInstanceOf(
            JwsSerializerManagerDecoratorFactory::class,
            $sut->jwsSerializerManagerDecoratorFactory(),
        );

        $this->assertInstanceOf(
            JwsSerializerManagerDecorator::class,
            $sut->jwsSerializerManagerDecorator(),
        );

        $this->assertInstanceOf(
            AlgorithmManagerDecoratorFactory::class,
            $sut->algorithmManagerDecoratorFactory(),
        );

        $this->assertInstanceOf(
            AlgorithmManagerDecorator::class,
            $sut->algorithmManagerDecorator(),
        );

        $this->assertInstanceOf(
            JwsDecoratorBuilder::class,
            $sut->jwsDecoratorBuilder(),
        );

        $this->assertInstanceOf(
            JwsVerifierDecoratorFactory::class,
            $sut->jwsVerifierDecoratorFactory(),
        );

        $this->assertInstanceOf(
            JwsVerifierDecorator::class,
            $sut->jwsVerifierDecorator(),
        );

        $this->assertInstanceOf(
            JwksDecoratorFactory::class,
            $sut->jwksDecoratorFactory(),
        );

        $this->assertInstanceOf(
            JwtVcJsonFactory::class,
            $sut->jwtVcJsonFactory(),
        );

        $this->assertInstanceOf(
            CredentialOfferFactory::class,
            $sut->credentialOfferFactory(),
        );

        $this->assertInstanceOf(
            OpenId4VciProofFactory::class,
            $sut->openId4VciProofFactory(),
        );

        $this->assertInstanceOf(
            KeyAttestationFactory::class,
            $sut->keyAttestationFactory(),
        );
        $this->assertSame($sut->keyAttestationFactory(), $sut->keyAttestationFactory());

        $this->assertInstanceOf(
            DisclosureFactory::class,
            $sut->disclosureFactory(),
        );

        $this->assertInstanceOf(
            DisclosureBagFactory::class,
            $sut->disclosureBagFactory(),
        );

        $this->assertInstanceOf(
            DisclosureFactory::class,
            $sut->disclosureFactory(),
        );

        $this->assertInstanceOf(
            DisclosureBagFactory::class,
            $sut->disclosureBagFactory(),
        );

        $this->assertInstanceOf(
            SdJwtVcFactory::class,
            $sut->sdJwtVcFactory(),
        );

        $this->assertInstanceOf(
            VcSdJwtFactory::class,
            $sut->vcSdJwtFactory(),
        );

        $this->assertInstanceOf(
            TxCodeFactory::class,
            $sut->txCodeFactory(),
        );
    }


    public function testCanBuildToolsForMdoc(): void
    {
        $sut = $this->sut();

        $this->assertInstanceOf(Cose::class, $sut->cose());
        $this->assertSame($sut->cose(), $sut->cose());
        $this->assertInstanceOf(CertificateFactory::class, $sut->certificateFactory());
        $this->assertSame($sut->certificateFactory(), $sut->certificateFactory());
        $this->assertInstanceOf(IssuerSignedFactory::class, $sut->issuerSignedFactory());
        $this->assertSame($sut->issuerSignedFactory(), $sut->issuerSignedFactory());
        $this->assertInstanceOf(IssuerSignedParser::class, $sut->issuerSignedParser());
        $this->assertSame($sut->issuerSignedParser(), $sut->issuerSignedParser());
        $this->assertInstanceOf(IssuerSignedIntegrityVerifier::class, $sut->issuerSignedIntegrityVerifier());
        $this->assertSame($sut->issuerSignedIntegrityVerifier(), $sut->issuerSignedIntegrityVerifier());
    }


    public function testReadsCborWithinTheGivenLimits(): void
    {
        $sut = new VerifiableCredentials(decodingLimits: new DecodingLimits(maxBytes: 2));

        $sut->cose()->cborDecoder()->decode("\x61a");

        $this->expectException(CborException::class);
        $sut->cose()->cborDecoder()->decode("\x62ab");
    }
}
