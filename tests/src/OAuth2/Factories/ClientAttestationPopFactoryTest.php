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
use SimpleSAML\OpenID\Exceptions\ClientAttestationException;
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
use SimpleSAML\OpenID\OAuth2\ClientAttestationPop;
use SimpleSAML\OpenID\OAuth2\Factories\ClientAttestationFactory;
use SimpleSAML\OpenID\OAuth2\Factories\ClientAttestationPopFactory;
use SimpleSAML\OpenID\Serializers\JwsSerializerBag;
use SimpleSAML\OpenID\Serializers\JwsSerializerEnum;
use SimpleSAML\OpenID\Serializers\JwsSerializerManagerDecorator;
use SimpleSAML\OpenID\SupportedAlgorithms;
use SimpleSAML\OpenID\SupportedSerializers;
use SimpleSAML\OpenID\Utils\ValueFormatter;

#[CoversClass(ClientAttestationPopFactory::class)]
#[UsesClass(ParsedJwsFactory::class)]
#[UsesClass(ParsedJws::class)]
#[UsesClass(ClientAttestation::class)]
#[UsesClass(ClientAttestationFactory::class)]
#[UsesClass(ClientAttestationPop::class)]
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
final class ClientAttestationPopFactoryTest extends TestCase
{
    protected const CLIENT_ID = 'https://client.example.org';


    protected Helpers $helpers;

    /** @var array<string,mixed> */
    protected array $samplePayload;


    protected function setUp(): void
    {
        $this->helpers = new Helpers();

        $this->samplePayload = [
            'iss' => self::CLIENT_ID,
            'aud' => 'https://as.example.com',
            'jti' => 'd25d00819e82c76a',
            'iat' => time(),
            'challenge' => '5c1e1f4d-0b8e-4f0f-9c36-1f3a4e2d7b90',
        ];
    }


    /**
     * @return list<\SimpleSAML\OpenID\Algorithms\SignatureAlgorithmEnum>
     */
    protected static function defaultAlgorithms(): array
    {
        return [
            SignatureAlgorithmEnum::ES256,
            SignatureAlgorithmEnum::ES384,
            SignatureAlgorithmEnum::PS256,
            SignatureAlgorithmEnum::RS256,
            SignatureAlgorithmEnum::EdDSA,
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


    /**
     * The arguments the Client Attestation and the Client Attestation PoP factories share.
     *
     * @return array{
     *     \SimpleSAML\OpenID\Jws\JwsDecoratorBuilder,
     *     \SimpleSAML\OpenID\Jws\JwsVerifierDecorator,
     *     \SimpleSAML\OpenID\Jwks\Factories\JwksDecoratorFactory,
     *     \SimpleSAML\OpenID\Serializers\JwsSerializerManagerDecorator,
     *     \SimpleSAML\OpenID\Decorators\DateIntervalDecorator,
     *     \SimpleSAML\OpenID\Helpers,
     *     \SimpleSAML\OpenID\Factories\ClaimFactory,
     * }
     */
    protected function arguments(string $leeway, SignatureAlgorithmEnum ...$algorithms): array
    {
        $algorithms = $algorithms === [] ? self::defaultAlgorithms() : $algorithms;

        $jwsSerializerManagerDecorator = (new JwsSerializerManagerDecoratorFactory())
            ->build(new SupportedSerializers());
        $algorithmManagerDecorator = (new AlgorithmManagerDecoratorFactory())->build(
            new SupportedAlgorithms(new SignatureAlgorithmBag(...$algorithms)),
        );

        return [
            $this->jwsDecoratorBuilder(...$algorithms),
            (new JwsVerifierDecoratorFactory())->build($algorithmManagerDecorator),
            new JwksDecoratorFactory(),
            $jwsSerializerManagerDecorator,
            new DateIntervalDecorator(new DateInterval($leeway)),
            $this->helpers,
            new ClaimFactory($this->helpers),
        ];
    }


    protected function sut(
        string $leeway = 'PT1M',
        SignatureAlgorithmEnum ...$algorithms,
    ): ClientAttestationPopFactory {
        return new ClientAttestationPopFactory(...$this->arguments($leeway, ...$algorithms));
    }


    protected function attestationFactory(): ClientAttestationFactory
    {
        return new ClientAttestationFactory(...$this->arguments('PT1M'));
    }


    /**
     * A Client Attestation which binds the given key as the Client Instance Key, as an attester would issue it.
     */
    protected function attestation(JWK $clientInstanceKey, string $subject = self::CLIENT_ID): ClientAttestation
    {
        return $this->attestationFactory()->fromData(
            new JwkDecorator((new JWKFactory())->ec('P-256')),
            SignatureAlgorithmEnum::ES256,
            [
                'iss' => 'https://attester.example.com',
                'sub' => $subject,
                'exp' => time() + 3600,
                'cnf' => ['jwk' => $this->helpers->jwk()->getRequiredMembers($clientInstanceKey->toPublic()->all())],
            ],
        );
    }


    public function testCanCreateInstance(): void
    {
        $this->assertInstanceOf(ClientAttestationPopFactory::class, $this->sut());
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
        $sut = $this->sut();

        $pop = $sut->fromData(new JwkDecorator($key), $algorithm, $this->samplePayload);

        $this->assertSame('oauth-client-attestation-pop+jwt', $pop->getType());
        $this->assertSame($algorithm->value, $pop->getAlgorithm());
        $pop->verifyWithKey($key->toPublic()->all());

        $parsed = $sut->fromToken($pop->getToken());
        $parsed->verifyWithKey($key->toPublic()->all());

        $this->assertSame(self::CLIENT_ID, $parsed->getIssuer());
        $this->assertSame(['https://as.example.com'], $parsed->getAudience());
        $this->assertTrue($parsed->hasAudience('https://as.example.com'));
        $this->assertSame('d25d00819e82c76a', $parsed->getJwtId());
        $this->assertSame($this->samplePayload['iat'], $parsed->getIssuedAt());
        $this->assertSame('5c1e1f4d-0b8e-4f0f-9c36-1f3a4e2d7b90', $parsed->getChallenge());
    }


    /**
     * @param \Closure(): \Jose\Component\Core\JWK $signingKey
     */
    #[DataProvider('signingKeyProvider')]
    public function testIsVerifiedWithTheClientAttestationBoundToTheKeyItIsSignedWith(
        \Closure $signingKey,
        SignatureAlgorithmEnum $algorithm,
    ): void {
        $clientInstanceKey = $signingKey();
        $clientAttestation = $this->attestation($clientInstanceKey);
        $sut = $this->sut();

        $pop = $sut->fromData(new JwkDecorator($clientInstanceKey), $algorithm, $this->samplePayload);

        $this->assertSame(
            $clientInstanceKey->thumbprint('sha256'),
            $clientAttestation->getConfirmationJwkThumbprint(),
        );
        $pop->verifyWithClientAttestation($clientAttestation);

        $parsed = $sut->fromToken($pop->getToken());
        $parsed->verifyWithClientAttestation($clientAttestation);

        $this->assertSame($clientAttestation->getSubject(), $parsed->getIssuer());
    }


    public function testIsVerifiedWithTheClientAttestationFromItsToken(): void
    {
        $clientInstanceKey = (new JWKFactory())->ec('P-256');
        $clientAttestation = $this->attestationFactory()->fromToken(
            $this->attestation($clientInstanceKey)->getToken(),
        );

        $pop = $this->sut()->fromToken(
            $this->sut()->fromData(
                new JwkDecorator($clientInstanceKey),
                SignatureAlgorithmEnum::ES256,
                ['iss' => $clientAttestation->getSubject()] + $this->samplePayload,
            )->getToken(),
        );

        $pop->verifyWithClientAttestation($clientAttestation);

        $this->assertSame($clientAttestation->getSubject(), $pop->getIssuer());
    }


    public function testRefusesAPopSignedWithAnotherKeyThanTheAttestationBinds(): void
    {
        $clientAttestation = $this->attestation((new JWKFactory())->ec('P-256'));

        $pop = $this->sut()->fromData(
            new JwkDecorator((new JWKFactory())->ec('P-256')),
            SignatureAlgorithmEnum::ES256,
            $this->samplePayload,
        );

        $this->expectException(ClientAttestationException::class);
        $this->expectExceptionMessage('Could not verify JWS signature.');

        $pop->verifyWithClientAttestation($clientAttestation);
    }


    public function testRefusesAPopOfAnotherClientThanTheAttestationsEvenWithTheRightKey(): void
    {
        $clientInstanceKey = (new JWKFactory())->ec('P-256');
        $clientAttestation = $this->attestation($clientInstanceKey, 'https://other-client.example.org');

        $pop = $this->sut()->fromData(
            new JwkDecorator($clientInstanceKey),
            SignatureAlgorithmEnum::ES256,
            $this->samplePayload,
        );

        $this->expectException(ClientAttestationException::class);
        $this->expectExceptionMessage('is not the Subject claim');

        $pop->verifyWithClientAttestation($clientAttestation);
    }


    public function testRefusesAPopWhoseAlgorithmTheBoundKeyCanNotBeUsedWith(): void
    {
        $clientAttestation = $this->attestation((new JWKFactory())->ec('P-256'));

        $pop = $this->sut()->fromData(
            new JwkDecorator((new JWKFactory())->ec('P-384')),
            SignatureAlgorithmEnum::ES384,
            $this->samplePayload,
        );

        $this->expectException(ClientAttestationException::class);
        $this->expectExceptionMessage('JWK is not a key algorithm ES384 can be used with (cnf).');

        $pop->verifyWithClientAttestation($clientAttestation);
    }


    public function testTheTypeHeaderCanNotBeOverridden(): void
    {
        $key = (new JWKFactory())->ec('P-256');
        $sut = $this->sut();

        $pop = $sut->fromData(
            new JwkDecorator($key),
            SignatureAlgorithmEnum::ES256,
            $this->samplePayload,
            ['typ' => 'JWT', 'kid' => 'client-instance-key-1'],
        );

        $this->assertSame('oauth-client-attestation-pop+jwt', $pop->getType());
        $this->assertSame('client-instance-key-1', $pop->getKeyId());

        $token = $pop->getToken();
        $header = $this->helpers->json()->decode($this->helpers->base64Url()->decode(explode('.', $token)[0]));

        $this->assertIsArray($header);
        $this->assertSame('oauth-client-attestation-pop+jwt', $header['typ']);
        $this->assertSame('oauth-client-attestation-pop+jwt', $sut->fromToken($token)->getType());
    }


    public function testFromDataRefusesAnIncompletePayload(): void
    {
        unset($this->samplePayload['jti']);

        $this->expectException(JwsException::class);
        $this->expectExceptionMessage('No JWT ID claim found.');

        $this->sut()->fromData(
            new JwkDecorator((new JWKFactory())->ec('P-256')),
            SignatureAlgorithmEnum::ES256,
            $this->samplePayload,
        );
    }


    public function testRefusesAPopWithATamperedPayload(): void
    {
        $key = (new JWKFactory())->ec('P-256');
        $sut = $this->sut();

        $token = $sut->fromData(new JwkDecorator($key), SignatureAlgorithmEnum::ES256, $this->samplePayload)
            ->getToken();

        [$header, , $signature] = explode('.', $token);
        $payload = $this->helpers->base64Url()->encode(
            $this->helpers->json()->encode(['aud' => 'https://other-as.example.com'] + $this->samplePayload),
        );

        $pop = $sut->fromToken($header . '.' . $payload . '.' . $signature);

        $this->assertTrue($pop->hasAudience('https://other-as.example.com'));

        $this->expectException(JwsException::class);
        $this->expectExceptionMessage('Could not verify JWS signature.');

        $pop->verifyWithKey($key->toPublic()->all());
    }


    public function testAnUnsupportedAlgorithmIsAFailedVerificationWithTheClientAttestation(): void
    {
        $clientInstanceKey = (new JWKFactory())->ec('P-384');
        $clientAttestation = $this->attestation($clientInstanceKey);

        $token = $this->sut()->fromData(
            new JwkDecorator($clientInstanceKey),
            SignatureAlgorithmEnum::ES384,
            $this->samplePayload,
        )->getToken();

        $pop = $this->sut('PT1M', SignatureAlgorithmEnum::ES256)->fromToken($token);

        $this->expectException(ClientAttestationException::class);
        $this->expectExceptionMessage(
            'Could not verify the Client Attestation PoP with the Client Instance Key: ' .
            'Could not verify JWS signature: "The algorithm \"ES384\" is not supported."',
        );

        $pop->verifyWithClientAttestation($clientAttestation);
    }


    public function testFromTokenRefusesAJwtOfAnotherType(): void
    {
        $token = $this->attestation((new JWKFactory())->ec('P-256'))->getToken();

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
        $this->samplePayload['iat'] = time() + 30;
        $key = new JwkDecorator((new JWKFactory())->ec('P-256'));

        $this->assertInstanceOf(
            ClientAttestationPop::class,
            $this->sut('PT1M')->fromData($key, SignatureAlgorithmEnum::ES256, $this->samplePayload),
        );

        $this->expectException(JwsException::class);
        $this->expectExceptionMessage('Issued At claim');

        $this->sut('PT10S')->fromData($key, SignatureAlgorithmEnum::ES256, $this->samplePayload);
    }
}
