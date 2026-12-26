<?php

declare(strict_types=1);

namespace SimpleSAML\OpenID;

use DateInterval;
use Psr\Log\LoggerInterface;
use SimpleSAML\OpenID\Algorithms\AlgorithmManagerDecorator;
use SimpleSAML\OpenID\Cbor\DecodingLimits;
use SimpleSAML\OpenID\Decorators\DateIntervalDecorator;
use SimpleSAML\OpenID\Factories\AlgorithmManagerDecoratorFactory;
use SimpleSAML\OpenID\Factories\ClaimFactory;
use SimpleSAML\OpenID\Factories\DateIntervalDecoratorFactory;
use SimpleSAML\OpenID\Factories\JwsSerializerManagerDecoratorFactory;
use SimpleSAML\OpenID\Jwks\Factories\JwksDecoratorFactory;
use SimpleSAML\OpenID\Jws\Factories\JwsDecoratorBuilderFactory;
use SimpleSAML\OpenID\Jws\Factories\JwsVerifierDecoratorFactory;
use SimpleSAML\OpenID\Jws\JwsDecoratorBuilder;
use SimpleSAML\OpenID\Jws\JwsVerifierDecorator;
use SimpleSAML\OpenID\SdJwt\Factories\DisclosureBagFactory;
use SimpleSAML\OpenID\SdJwt\Factories\DisclosureFactory;
use SimpleSAML\OpenID\Serializers\JwsSerializerManagerDecorator;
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

/**
 * @see \SimpleSAML\Test\OpenID\VerifiableCredentialsTest
 */
class VerifiableCredentials
{
    protected ?DateIntervalDecoratorFactory $dateIntervalDecoratorFactory = null;

    protected ?Helpers $helpers = null;

    protected ?ClaimsPathPointerResolver $claimsPathPointerResolver = null;

    protected ?JwtVcJsonFactory $jwtVcJsonFactory = null;

    protected DateIntervalDecorator $timestampValidationLeewayDecorator;

    protected ?JwsDecoratorBuilderFactory $jwsDecoratorBuilderFactory = null;

    protected ?ClaimFactory $claimFactory = null;

    protected ?JwsSerializerManagerDecoratorFactory $jwsSerializerManagerDecoratorFactory = null;

    protected ?JwksDecoratorFactory $jwksDecoratorFactory = null;

    protected ?JwsVerifierDecoratorFactory $jwsVerifierDecoratorFactory = null;

    protected ?JwsVerifierDecorator $jwsVerifierDecorator = null;

    protected ?JwsSerializerManagerDecorator $jwsSerializerManagerDecorator = null;

    protected ?AlgorithmManagerDecoratorFactory $algorithmManagerDecoratorFactory = null;

    protected ?JwsDecoratorBuilder $jwsDecoratorBuilder = null;

    protected ?AlgorithmManagerDecorator $algorithmManagerDecorator = null;

    protected ?CredentialOfferFactory $credentialOfferFactory = null;

    protected ?OpenId4VciProofFactory $openId4VciProofFactory = null;

    protected ?KeyAttestationFactory $keyAttestationFactory = null;

    protected ?DisclosureFactory $disclosureFactory = null;

    protected ?SdJwtVcFactory $sdJwtVcFactory = null;

    protected ?DisclosureBagFactory $disclosureBagFactory = null;

    protected ?VcSdJwtFactory $vcSdJwtFactory = null;

    protected ?TxCodeFactory $txCodeFactory = null;

    protected ?Cose $cose = null;

    protected ?CertificateFactory $certificateFactory = null;

    protected ?IssuerSignedFactory $issuerSignedFactory = null;

    protected ?IssuerSignedParser $issuerSignedParser = null;

    protected ?IssuerSignedIntegrityVerifier $issuerSignedIntegrityVerifier = null;


    /**
     * @param \SimpleSAML\OpenID\Cbor\DecodingLimits $decodingLimits For reading mdoc credentials.
     */
    public function __construct(
        protected readonly SupportedSerializers $supportedSerializers = new SupportedSerializers(),
        protected readonly SupportedAlgorithms $supportedAlgorithms = new SupportedAlgorithms(),
        protected readonly ?LoggerInterface $logger = null,
        DateInterval $timestampValidationLeeway = new DateInterval('PT1M'),
        protected readonly DecodingLimits $decodingLimits = new DecodingLimits(),
    ) {
        $this->timestampValidationLeewayDecorator = $this->dateIntervalDecoratorFactory()
            ->build($timestampValidationLeeway);
    }


    public function dateIntervalDecoratorFactory(): DateIntervalDecoratorFactory
    {
        return $this->dateIntervalDecoratorFactory ??= new DateIntervalDecoratorFactory();
    }


    public function helpers(): Helpers
    {
        return $this->helpers ??= new Helpers();
    }


    public function claimsPathPointerResolver(): ClaimsPathPointerResolver
    {
        return $this->claimsPathPointerResolver ??= new ClaimsPathPointerResolver(
            $this->helpers(),
        );
    }


    public function jwsDecoratorBuilderFactory(): JwsDecoratorBuilderFactory
    {
        return $this->jwsDecoratorBuilderFactory ??= new JwsDecoratorBuilderFactory();
    }


    public function jwsSerializerManagerDecoratorFactory(): JwsSerializerManagerDecoratorFactory
    {
        return $this->jwsSerializerManagerDecoratorFactory ??= new JwsSerializerManagerDecoratorFactory();
    }


    public function jwsSerializerManagerDecorator(): JwsSerializerManagerDecorator
    {
        return $this->jwsSerializerManagerDecorator ??= $this->jwsSerializerManagerDecoratorFactory()
            ->build($this->supportedSerializers);
    }


    public function algorithmManagerDecoratorFactory(): AlgorithmManagerDecoratorFactory
    {
        return $this->algorithmManagerDecoratorFactory ??= new AlgorithmManagerDecoratorFactory();
    }


    public function algorithmManagerDecorator(): AlgorithmManagerDecorator
    {
        return $this->algorithmManagerDecorator ??= $this->algorithmManagerDecoratorFactory()
            ->build($this->supportedAlgorithms);
    }


    public function jwsDecoratorBuilder(): JwsDecoratorBuilder
    {
        return $this->jwsDecoratorBuilder ??= $this->jwsDecoratorBuilderFactory()->build(
            $this->jwsSerializerManagerDecorator(),
            $this->algorithmManagerDecorator(),
            $this->helpers(),
        );
    }


    public function jwsVerifierDecoratorFactory(): JwsVerifierDecoratorFactory
    {
        return $this->jwsVerifierDecoratorFactory ??= new JwsVerifierDecoratorFactory();
    }


    public function jwsVerifierDecorator(): JwsVerifierDecorator
    {
        return $this->jwsVerifierDecorator ??= $this->jwsVerifierDecoratorFactory()->build(
            $this->algorithmManagerDecorator(),
        );
    }


    public function jwksDecoratorFactory(): JwksDecoratorFactory
    {
        return $this->jwksDecoratorFactory ??= new JwksDecoratorFactory();
    }


    public function claimFactory(): ClaimFactory
    {
        return $this->claimFactory ??= new ClaimFactory(
            $this->helpers(),
        );
    }


    public function jwtVcJsonFactory(): JwtVcJsonFactory
    {
        return $this->jwtVcJsonFactory ??= new JwtVcJsonFactory(
            $this->jwsDecoratorBuilder(),
            $this->jwsVerifierDecorator(),
            $this->jwksDecoratorFactory(),
            $this->jwsSerializerManagerDecorator(),
            $this->timestampValidationLeewayDecorator,
            $this->helpers(),
            $this->claimFactory(),
        );
    }


    public function credentialOfferFactory(): CredentialOfferFactory
    {
        return $this->credentialOfferFactory ??= new CredentialOfferFactory(
            $this->helpers(),
        );
    }


    public function openId4VciProofFactory(): OpenId4VciProofFactory
    {
        return $this->openId4VciProofFactory ??= new OpenId4VciProofFactory(
            $this->jwsDecoratorBuilder(),
            $this->jwsVerifierDecorator(),
            $this->jwksDecoratorFactory(),
            $this->jwsSerializerManagerDecorator(),
            $this->timestampValidationLeewayDecorator,
            $this->helpers(),
            $this->claimFactory(),
        );
    }


    public function keyAttestationFactory(): KeyAttestationFactory
    {
        return $this->keyAttestationFactory ??= new KeyAttestationFactory(
            $this->jwsDecoratorBuilder(),
            $this->jwsVerifierDecorator(),
            $this->jwksDecoratorFactory(),
            $this->jwsSerializerManagerDecorator(),
            $this->timestampValidationLeewayDecorator,
            $this->helpers(),
            $this->claimFactory(),
        );
    }


    public function disclosureFactory(): DisclosureFactory
    {
        return $this->disclosureFactory ??= new DisclosureFactory(
            $this->helpers(),
        );
    }


    public function disclosureBagFactory(): DisclosureBagFactory
    {
        return $this->disclosureBagFactory ??= new DisclosureBagFactory();
    }


    public function sdJwtVcFactory(): SdJwtVcFactory
    {
        return $this->sdJwtVcFactory ??= new SdJwtVcFactory(
            $this->jwsDecoratorBuilder(),
            $this->jwsVerifierDecorator(),
            $this->jwksDecoratorFactory(),
            $this->jwsSerializerManagerDecorator(),
            $this->timestampValidationLeewayDecorator,
            $this->helpers(),
            $this->claimFactory(),
            $this->disclosureFactory(),
        );
    }


    public function vcSdJwtFactory(): VcSdJwtFactory
    {
        return $this->vcSdJwtFactory ??= new VcSdJwtFactory(
            $this->jwsDecoratorBuilder(),
            $this->jwsVerifierDecorator(),
            $this->jwksDecoratorFactory(),
            $this->jwsSerializerManagerDecorator(),
            $this->timestampValidationLeewayDecorator,
            $this->helpers(),
            $this->claimFactory(),
            $this->disclosureFactory(),
        );
    }


    public function txCodeFactory(): TxCodeFactory
    {
        return $this->txCodeFactory ??= new TxCodeFactory();
    }


    /**
     * The COSE tools mdoc credentials are signed with, and device keys are read with.
     */
    public function cose(): Cose
    {
        return $this->cose ??= new Cose($this->decodingLimits);
    }


    public function certificateFactory(): CertificateFactory
    {
        return $this->certificateFactory ??= new CertificateFactory($this->helpers());
    }


    public function issuerSignedFactory(): IssuerSignedFactory
    {
        return $this->issuerSignedFactory ??= new IssuerSignedFactory(
            $this->cose()->coseSign1Factory(),
            $this->cose()->coseKeyFactory(),
            $this->helpers(),
        );
    }


    public function issuerSignedParser(): IssuerSignedParser
    {
        return $this->issuerSignedParser ??= new IssuerSignedParser(
            $this->cose()->cborDecoder(),
            $this->cose()->coseSign1Factory(),
            $this->cose()->coseKeyFactory(),
            $this->helpers(),
        );
    }


    public function issuerSignedIntegrityVerifier(): IssuerSignedIntegrityVerifier
    {
        return $this->issuerSignedIntegrityVerifier ??= new IssuerSignedIntegrityVerifier(
            $this->issuerSignedParser(),
            $this->cose()->coseSign1Verifier(),
            $this->cose()->coseKeyFactory(),
            $this->certificateFactory(),
        );
    }
}
