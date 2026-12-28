<?php

declare(strict_types=1);

namespace SimpleSAML\Test\OpenID\OAuth2\Factories;

use DateInterval;
use Jose\Component\Core\JWK;
use Jose\Component\KeyManagement\JWKFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use SimpleSAML\OpenID\Algorithms\AlgorithmManagerDecorator;
use SimpleSAML\OpenID\Algorithms\SignatureAlgorithmBag;
use SimpleSAML\OpenID\Algorithms\SignatureAlgorithmEnum;
use SimpleSAML\OpenID\Decorators\DateIntervalDecorator;
use SimpleSAML\OpenID\Exceptions\JwsException;
use SimpleSAML\OpenID\Exceptions\JwsParseException;
use SimpleSAML\OpenID\Factories\AlgorithmManagerDecoratorFactory;
use SimpleSAML\OpenID\Factories\ClaimFactory;
use SimpleSAML\OpenID\Factories\JwsSerializerManagerDecoratorFactory;
use SimpleSAML\OpenID\Helpers;
use SimpleSAML\OpenID\Jwk\JwkDecorator;
use SimpleSAML\OpenID\Jwks\Factories\JwksDecoratorFactory;
use SimpleSAML\OpenID\Jwks\JwksDecorator;
use SimpleSAML\OpenID\Jws\Factories\JwsDecoratorBuilderFactory;
use SimpleSAML\OpenID\Jws\Factories\JwsVerifierDecoratorFactory;
use SimpleSAML\OpenID\Jws\Factories\ParsedJwsFactory;
use SimpleSAML\OpenID\Jws\JwsDecorator;
use SimpleSAML\OpenID\Jws\JwsDecoratorBuilder;
use SimpleSAML\OpenID\Jws\JwsVerifierDecorator;
use SimpleSAML\OpenID\Jws\ParsedJws;
use SimpleSAML\OpenID\OAuth2\ClientAttestation;
use SimpleSAML\OpenID\OAuth2\Factories\ClientAttestationFactory;
use SimpleSAML\OpenID\Serializers\JwsSerializerBag;
use SimpleSAML\OpenID\Serializers\JwsSerializerEnum;
use SimpleSAML\OpenID\Serializers\JwsSerializerManagerDecorator;
use SimpleSAML\OpenID\SupportedAlgorithms;
use SimpleSAML\OpenID\SupportedSerializers;
use SimpleSAML\OpenID\Utils\ValueFormatter;

#[CoversClass(ClientAttestationFactory::class)]
#[UsesClass(ParsedJwsFactory::class)]
#[UsesClass(ParsedJws::class)]
#[UsesClass(ClientAttestation::class)]
#[UsesClass(Helpers::class)]
#[UsesClass(Helpers\Base64Url::class)]
#[UsesClass(Helpers\Json::class)]
#[UsesClass(Helpers\Jwk::class)]
#[UsesClass(Helpers\MediaType::class)]
#[UsesClass(Helpers\Type::class)]
#[UsesClass(JwsDecorator::class)]
#[UsesClass(JwkDecorator::class)]
#[UsesClass(JwksDecorator::class)]
#[UsesClass(JwksDecoratorFactory::class)]
#[UsesClass(SignatureAlgorithmEnum::class)]
#[UsesClass(SignatureAlgorithmBag::class)]
#[UsesClass(AlgorithmManagerDecorator::class)]
#[UsesClass(AlgorithmManagerDecoratorFactory::class)]
#[UsesClass(DateIntervalDecorator::class)]
#[UsesClass(ClaimFactory::class)]
#[UsesClass(JwsSerializerManagerDecoratorFactory::class)]
#[UsesClass(JwsSerializerManagerDecorator::class)]
#[UsesClass(JwsSerializerBag::class)]
#[UsesClass(JwsSerializerEnum::class)]
#[UsesClass(JwsDecoratorBuilderFactory::class)]
#[UsesClass(JwsDecoratorBuilder::class)]
#[UsesClass(JwsVerifierDecoratorFactory::class)]
#[UsesClass(JwsVerifierDecorator::class)]
#[UsesClass(SupportedAlgorithms::class)]
#[UsesClass(SupportedSerializers::class)]
#[UsesClass(ValueFormatter::class)]
final class ClientAttestationFactoryTest extends TestCase
{
    protected Helpers $helpers;

    protected JWK $clientInstanceKey;

    /** @var array<string,mixed> */
    protected array $samplePayload;


    protected function setUp(): void
    {
        $this->helpers = new Helpers();

        $this->clientInstanceKey = (new JWKFactory())->ec('P-256');

        $this->samplePayload = [
            'iss' => 'https://attester.example.com',
            'sub' => 'https://client.example.org',
            'exp' => time() + 3600,
            'cnf' => ['jwk' => $this->helpers->jwk()->getRequiredMembers($this->clientInstanceKey->toPublic()->all())],
        ];
    }


    protected function jwsDecoratorBuilder(SignatureAlgorithmEnum ...$algorithms): JwsDecoratorBuilder
    {
        return (new JwsDecoratorBuilderFactory())->build(
            (new JwsSerializerManagerDecoratorFactory())->build(new SupportedSerializers()),
            (new AlgorithmManagerDecoratorFactory())->build(
                new SupportedAlgorithms(new SignatureAlgorithmBag(...$algorithms)),
            ),
            $this->helpers,
        );
    }


    protected function sut(
        string $leeway = 'PT1M',
        SignatureAlgorithmEnum ...$algorithms,
    ): ClientAttestationFactory {
        $algorithms = $algorithms === [] ? [
            SignatureAlgorithmEnum::ES256,
            SignatureAlgorithmEnum::ES384,
            SignatureAlgorithmEnum::PS256,
            SignatureAlgorithmEnum::RS256,
            SignatureAlgorithmEnum::EdDSA,
        ] : $algorithms;

        $jwsSerializerManagerDecorator = (new JwsSerializerManagerDecoratorFactory())
            ->build(new SupportedSerializers());
        $algorithmManagerDecorator = (new AlgorithmManagerDecoratorFactory())->build(
            new SupportedAlgorithms(new SignatureAlgorithmBag(...$algorithms)),
        );

        return new ClientAttestationFactory(
            $this->jwsDecoratorBuilder(...$algorithms),
            (new JwsVerifierDecoratorFactory())->build($algorithmManagerDecorator),
            new JwksDecoratorFactory(),
            $jwsSerializerManagerDecorator,
            new DateIntervalDecorator(new DateInterval($leeway)),
            $this->helpers,
            new ClaimFactory($this->helpers),
        );
    }


    public function testCanCreateInstance(): void
    {
        $this->assertInstanceOf(ClientAttestationFactory::class, $this->sut());
    }


    /**
     * @return \Iterator<
     *     string,
     *     array{\Closure(): \Jose\Component\Core\JWK, \SimpleSAML\OpenID\Algorithms\SignatureAlgorithmEnum}
     * >
     */
    public static function signingKeyProvider(): \Iterator
    {
        yield 'ES256 with P-256' => [
            static fn(): JWK => (new JWKFactory())->ec('P-256', ['kid' => 'k1', 'use' => 'sig']),
            SignatureAlgorithmEnum::ES256,
        ];
        yield 'ES384 with P-384' => [
            static fn(): JWK => (new JWKFactory())->ec('P-384'),
            SignatureAlgorithmEnum::ES384,
        ];
        yield 'PS256 with RSA 2048' => [
            static fn(): JWK => (new JWKFactory())->rsa(2048),
            SignatureAlgorithmEnum::PS256,
        ];
        yield 'EdDSA with Ed25519' => [
            static fn(): JWK => (new JWKFactory())->okp('Ed25519'),
            SignatureAlgorithmEnum::EdDSA,
        ];
    }


    /**
     * @param \Closure(): \Jose\Component\Core\JWK $signingKey
     */
    #[DataProvider('signingKeyProvider')]
    public function testCanBuildFromDataAndVerifyFromToken(
        \Closure $signingKey,
        SignatureAlgorithmEnum $algorithm,
    ): void {
        $key = $signingKey();
        $attesterKeys = ['keys' => [$key->toPublic()->all()]];
        $sut = $this->sut();

        $clientAttestation = $sut->fromData(
            new JwkDecorator($key),
            $algorithm,
            $this->samplePayload,
            ['kid' => 'attester-key-1'],
        );

        $this->assertSame('oauth-client-attestation+jwt', $clientAttestation->getType());
        $this->assertSame($algorithm->value, $clientAttestation->getAlgorithm());
        $this->assertSame('attester-key-1', $clientAttestation->getKeyId());
        $this->assertSame(
            $this->clientInstanceKey->thumbprint('sha256'),
            $clientAttestation->getConfirmationJwkThumbprint(),
        );
        $clientAttestation->verifyWithKeySet($attesterKeys);

        $parsed = $sut->fromToken($clientAttestation->getToken());
        $parsed->verifyWithKeySet($attesterKeys);

        $this->assertSame('oauth-client-attestation+jwt', $parsed->getType());
        $this->assertSame($algorithm->value, $parsed->getAlgorithm());
        $this->assertSame('https://attester.example.com', $parsed->getIssuer());
        $this->assertSame('https://client.example.org', $parsed->getSubject());
        $this->assertSame($this->samplePayload['exp'], $parsed->getExpirationTime());
        $this->assertSame($this->samplePayload['cnf']['jwk'], $parsed->getConfirmationJsonWebKey());
        $this->assertSame($this->clientInstanceKey->thumbprint('sha256'), $parsed->getConfirmationJwkThumbprint());
    }


    public function testTheTypeHeaderCanNotBeOverridden(): void
    {
        $key = (new JWKFactory())->ec('P-256');
        $sut = $this->sut();

        $clientAttestation = $sut->fromData(
            new JwkDecorator($key),
            SignatureAlgorithmEnum::ES256,
            $this->samplePayload,
            ['typ' => 'JWT', 'kid' => 'attester-key-1'],
        );

        $this->assertSame('oauth-client-attestation+jwt', $clientAttestation->getType());
        $this->assertSame('attester-key-1', $clientAttestation->getKeyId());

        $token = $clientAttestation->getToken();
        $header = $this->helpers->json()->decode($this->helpers->base64Url()->decode(explode('.', $token)[0]));

        $this->assertIsArray($header);
        $this->assertSame('oauth-client-attestation+jwt', $header['typ']);
        $this->assertSame('oauth-client-attestation+jwt', $sut->fromToken($token)->getType());
    }


    public function testCarriesTheCertificateChainOfTheAttester(): void
    {
        $x5c = ['bGVhZi1jZXJ0aWZpY2F0ZQ==', 'Y2EtY2VydGlmaWNhdGU='];
        $sut = $this->sut();

        $clientAttestation = $sut->fromData(
            new JwkDecorator((new JWKFactory())->ec('P-256')),
            SignatureAlgorithmEnum::ES256,
            $this->samplePayload,
            ['x5c' => $x5c],
        );

        $this->assertSame($x5c, $clientAttestation->getX509CertificateChain());
        $this->assertSame($x5c, $sut->fromToken($clientAttestation->getToken())->getX509CertificateChain());
    }


    public function testFromDataRefusesAnIncompletePayload(): void
    {
        unset($this->samplePayload['sub']);

        $this->expectException(JwsException::class);
        $this->expectExceptionMessage('No Subject claim found.');

        $this->sut()->fromData(
            new JwkDecorator((new JWKFactory())->ec('P-256')),
            SignatureAlgorithmEnum::ES256,
            $this->samplePayload,
        );
    }


    public function testFromDataRefusesAPrivateClientInstanceKey(): void
    {
        $this->samplePayload['cnf'] = ['jwk' => $this->clientInstanceKey->all()];

        $this->expectException(JwsException::class);
        $this->expectExceptionMessage('not part of a public EC key (cnf)');

        $this->sut()->fromData(
            new JwkDecorator((new JWKFactory())->ec('P-256')),
            SignatureAlgorithmEnum::ES256,
            $this->samplePayload,
        );
    }


    public function testFromDataRefusesAnExpiredAttestation(): void
    {
        $this->samplePayload['exp'] = time() - 3600;

        $this->expectException(JwsException::class);
        $this->expectExceptionMessage('Expiration Time claim');

        $this->sut()->fromData(
            new JwkDecorator((new JWKFactory())->ec('P-256')),
            SignatureAlgorithmEnum::ES256,
            $this->samplePayload,
        );
    }


    public function testRefusesASignatureOfAnotherKeyThanTheAttesters(): void
    {
        $clientAttestation = $this->sut()->fromData(
            new JwkDecorator((new JWKFactory())->ec('P-256')),
            SignatureAlgorithmEnum::ES256,
            $this->samplePayload,
        );

        $this->expectException(JwsException::class);
        $this->expectExceptionMessage('Could not verify JWS signature.');

        $clientAttestation->verifyWithKeySet(['keys' => [(new JWKFactory())->ec('P-256')->toPublic()->all()]]);
    }


    public function testRefusesAnAttestationWithATamperedPayload(): void
    {
        $key = (new JWKFactory())->ec('P-256');
        $sut = $this->sut();

        $token = $sut->fromData(new JwkDecorator($key), SignatureAlgorithmEnum::ES256, $this->samplePayload)
            ->getToken();

        [$header, , $signature] = explode('.', $token);
        $payload = $this->helpers->base64Url()->encode(
            $this->helpers->json()->encode(['sub' => 'https://other-client.example.org'] + $this->samplePayload),
        );

        $clientAttestation = $sut->fromToken($header . '.' . $payload . '.' . $signature);

        $this->assertSame('https://other-client.example.org', $clientAttestation->getSubject());

        $this->expectException(JwsException::class);
        $this->expectExceptionMessage('Could not verify JWS signature.');

        $clientAttestation->verifyWithKeySet(['keys' => [$key->toPublic()->all()]]);
    }


    public function testFromTokenRefusesAJwtOfAnotherType(): void
    {
        $key = (new JWKFactory())->ec('P-256');

        $jwsDecorator = $this->jwsDecoratorBuilder(SignatureAlgorithmEnum::ES256)->fromData(
            new JwkDecorator($key),
            SignatureAlgorithmEnum::ES256,
            $this->samplePayload,
            ['typ' => 'JWT'],
        );
        $token = (new JwsSerializerManagerDecoratorFactory())->build(new SupportedSerializers())
            ->serialize(JwsSerializerEnum::Compact->value, $jwsDecorator);

        $this->expectException(JwsException::class);
        $this->expectExceptionMessage('Invalid Type header claim');

        $this->sut()->fromToken($token);
    }


    public function testFromTokenRefusesATokenThatIsNotAJws(): void
    {
        $this->expectException(JwsParseException::class);

        $this->sut()->fromToken('this-is-not-a-jws');
    }


    public function testTheLeewayIsTheFactorys(): void
    {
        $this->samplePayload['exp'] = time() - 30;
        $key = new JwkDecorator((new JWKFactory())->ec('P-256'));

        $this->assertInstanceOf(
            ClientAttestation::class,
            $this->sut('PT1M')->fromData($key, SignatureAlgorithmEnum::ES256, $this->samplePayload),
        );

        $this->expectException(JwsException::class);
        $this->expectExceptionMessage('Expiration Time claim');

        $this->sut('PT10S')->fromData($key, SignatureAlgorithmEnum::ES256, $this->samplePayload);
    }
}
