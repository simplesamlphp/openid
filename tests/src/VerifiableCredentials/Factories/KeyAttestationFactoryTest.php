<?php

declare(strict_types=1);

namespace SimpleSAML\Test\OpenID\VerifiableCredentials\Factories;

use DateInterval;
use Jose\Component\Core\JWK;
use Jose\Component\KeyManagement\JWKFactory;
use Jose\Component\Signature\Algorithm\ES256;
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
use SimpleSAML\OpenID\Serializers\JwsSerializerBag;
use SimpleSAML\OpenID\Serializers\JwsSerializerEnum;
use SimpleSAML\OpenID\Serializers\JwsSerializerManagerDecorator;
use SimpleSAML\OpenID\SupportedAlgorithms;
use SimpleSAML\OpenID\SupportedSerializers;
use SimpleSAML\OpenID\Utils\ValueFormatter;
use SimpleSAML\OpenID\VerifiableCredentials\Factories\KeyAttestationFactory;
use SimpleSAML\OpenID\VerifiableCredentials\KeyAttestation;

#[CoversClass(KeyAttestationFactory::class)]
#[UsesClass(ParsedJwsFactory::class)]
#[UsesClass(ParsedJws::class)]
#[UsesClass(KeyAttestation::class)]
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
final class KeyAttestationFactoryTest extends TestCase
{
    protected const HEADER = '{"typ":"key-attestation+jwt","alg":"ES256"}';


    protected Helpers $helpers;

    protected JWK $attestedKey;

    /** @var array<string,mixed> */
    protected array $samplePayload;


    protected function setUp(): void
    {
        $this->helpers = new Helpers();

        $this->attestedKey = JWKFactory::createECKey('P-256');

        // The claims of OpenID4VCI 1.0 Appendix D.1.
        $this->samplePayload = [
            'iss' => 'https://wallet-provider.example',
            'iat' => time(),
            'exp' => time() + 3600,
            'key_storage' => ['iso_18045_moderate'],
            'user_authentication' => ['iso_18045_moderate'],
            'attested_keys' => [$this->helpers->jwk()->getRequiredMembers($this->attestedKey->toPublic()->all())],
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
    ): KeyAttestationFactory {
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

        return new KeyAttestationFactory(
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
        $this->assertInstanceOf(KeyAttestationFactory::class, $this->sut());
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
            static fn(): JWK => JWKFactory::createECKey('P-256', ['kid' => 'k1', 'use' => 'sig']),
            SignatureAlgorithmEnum::ES256,
        ];
        yield 'ES384 with P-384' => [
            static fn(): JWK => JWKFactory::createECKey('P-384'),
            SignatureAlgorithmEnum::ES384,
        ];
        yield 'PS256 with RSA 2048' => [
            static fn(): JWK => JWKFactory::createRSAKey(2048),
            SignatureAlgorithmEnum::PS256,
        ];
        yield 'EdDSA with Ed25519' => [
            static fn(): JWK => JWKFactory::createOKPKey('Ed25519'),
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

        $keyAttestation = $sut->fromData(
            new JwkDecorator($key),
            $algorithm,
            $this->samplePayload,
            ['kid' => 'wallet-provider-key-1'],
        );

        $this->assertSame('key-attestation+jwt', $keyAttestation->getType());
        $this->assertSame($algorithm->value, $keyAttestation->getAlgorithm());
        $this->assertSame('wallet-provider-key-1', $keyAttestation->getKeyId());
        $keyAttestation->verifyWithKey($key->toPublic()->all());

        $parsed = $sut->fromToken($keyAttestation->getToken());
        $parsed->verifyWithKey($key->toPublic()->all());

        $this->assertSame('https://wallet-provider.example', $parsed->getIssuer());
        $this->assertSame($this->samplePayload['iat'], $parsed->getIssuedAt());
        $this->assertSame($this->samplePayload['exp'], $parsed->getExpirationTime());
        $this->assertSame(['iso_18045_moderate'], $parsed->getKeyStorage());
        $this->assertSame(['iso_18045_moderate'], $parsed->getUserAuthentication());
        $this->assertSame($this->samplePayload['attested_keys'], $parsed->getAttestedKeys());
    }


    public function testCanTellTheAttestedKeyFromTheTokenOnceTheTokenIsParsed(): void
    {
        $sut = $this->sut();

        $keyAttestation = $sut->fromData(
            new JwkDecorator(JWKFactory::createECKey('P-256')),
            SignatureAlgorithmEnum::ES256,
            $this->samplePayload,
        );

        $parsed = $sut->fromToken($keyAttestation->getToken());

        $this->assertTrue($keyAttestation->hasAttestedKey($this->attestedKey->toPublic()->all()));
        $this->assertTrue($parsed->hasAttestedKey($this->attestedKey->toPublic()->all()));
        $this->assertFalse($parsed->hasAttestedKey(JWKFactory::createECKey('P-256')->toPublic()->all()));
        $this->assertFalse($parsed->hasAttestedKey($this->attestedKey->all()));
    }


    public function testCanAttestSeveralKeysOfDifferentTypes(): void
    {
        $keys = [
            JWKFactory::createECKey('P-256'),
            JWKFactory::createRSAKey(2048),
            JWKFactory::createOKPKey('Ed25519'),
        ];
        $this->samplePayload['attested_keys'] = array_map(
            fn(JWK $key): array => $this->helpers->jwk()->getRequiredMembers($key->toPublic()->all()),
            $keys,
        );

        $sut = $this->sut();

        $keyAttestation = $sut->fromData(
            new JwkDecorator(JWKFactory::createECKey('P-256')),
            SignatureAlgorithmEnum::ES256,
            $this->samplePayload,
        );
        $parsed = $sut->fromToken($keyAttestation->getToken());

        foreach ($keys as $key) {
            $this->assertTrue($parsed->hasAttestedKey($key->toPublic()->all()));
        }

        $this->assertFalse($parsed->hasAttestedKey($this->attestedKey->toPublic()->all()));
    }


    public function testTheTypeHeaderCanNotBeOverridden(): void
    {
        $sut = $this->sut();

        $keyAttestation = $sut->fromData(
            new JwkDecorator(JWKFactory::createECKey('P-256')),
            SignatureAlgorithmEnum::ES256,
            $this->samplePayload,
            ['typ' => 'JWT', 'kid' => 'wallet-provider-key-1'],
        );

        $this->assertSame('key-attestation+jwt', $keyAttestation->getType());
        $this->assertSame('wallet-provider-key-1', $keyAttestation->getKeyId());

        $token = $keyAttestation->getToken();
        $header = $this->helpers->json()->decode($this->helpers->base64Url()->decode(explode('.', $token)[0]));

        $this->assertIsArray($header);
        $this->assertSame('key-attestation+jwt', $header['typ']);
        $this->assertSame('key-attestation+jwt', $sut->fromToken($token)->getType());
    }


    public function testCarriesTheCertificateChainOfTheSigner(): void
    {
        $x5c = ['bGVhZi1jZXJ0aWZpY2F0ZQ==', 'Y2EtY2VydGlmaWNhdGU='];
        $sut = $this->sut();

        $keyAttestation = $sut->fromData(
            new JwkDecorator(JWKFactory::createECKey('P-256')),
            SignatureAlgorithmEnum::ES256,
            $this->samplePayload,
            ['x5c' => $x5c],
        );

        $this->assertSame($x5c, $keyAttestation->getX509CertificateChain());
        $this->assertSame($x5c, $sut->fromToken($keyAttestation->getToken())->getX509CertificateChain());
    }


    public function testFromDataRefusesAnIncompletePayload(): void
    {
        unset($this->samplePayload['attested_keys']);

        $this->expectException(JwsException::class);
        $this->expectExceptionMessage('No Attested Keys claim found.');

        $this->sut()->fromData(
            new JwkDecorator(JWKFactory::createECKey('P-256')),
            SignatureAlgorithmEnum::ES256,
            $this->samplePayload,
        );
    }


    public function testFromDataRefusesAPrivateAttestedKey(): void
    {
        $this->samplePayload['attested_keys'] = [$this->attestedKey->all()];

        $this->expectException(JwsException::class);
        $this->expectExceptionMessage('not part of a public EC key (attested_keys)');

        $this->sut()->fromData(
            new JwkDecorator(JWKFactory::createECKey('P-256')),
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
            new JwkDecorator(JWKFactory::createECKey('P-256')),
            SignatureAlgorithmEnum::ES256,
            $this->samplePayload,
        );
    }


    public function testRefusesASignatureOfAnotherKeyThanTheSigners(): void
    {
        $keyAttestation = $this->sut()->fromData(
            new JwkDecorator(JWKFactory::createECKey('P-256')),
            SignatureAlgorithmEnum::ES256,
            $this->samplePayload,
        );

        $this->expectException(JwsException::class);
        $this->expectExceptionMessage('Could not verify JWS signature.');

        $keyAttestation->verifyWithKey(JWKFactory::createECKey('P-256')->toPublic()->all());
    }


    public function testRefusesAnAttestationWithATamperedPayload(): void
    {
        $key = JWKFactory::createECKey('P-256');
        $otherKey = JWKFactory::createECKey('P-256');
        $sut = $this->sut();

        $token = $sut->fromData(new JwkDecorator($key), SignatureAlgorithmEnum::ES256, $this->samplePayload)
            ->getToken();

        [$header, , $signature] = explode('.', $token);
        $payload = $this->helpers->base64Url()->encode(
            $this->helpers->json()->encode(
                ['attested_keys' => [$this->helpers->jwk()->getRequiredMembers($otherKey->toPublic()->all())]] +
                $this->samplePayload,
            ),
        );

        $keyAttestation = $sut->fromToken($header . '.' . $payload . '.' . $signature);

        $this->assertTrue($keyAttestation->hasAttestedKey($otherKey->toPublic()->all()));

        $this->expectException(JwsException::class);
        $this->expectExceptionMessage('Could not verify JWS signature.');

        $keyAttestation->verifyWithKey($key->toPublic()->all());
    }


    public function testFromTokenRefusesAJwtOfAnotherType(): void
    {
        $key = JWKFactory::createECKey('P-256');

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


    /**
     * A compact token of exactly the given header and payload, signed by no one: nothing is verified on parsing.
     */
    protected function compactToken(string $payload, string $header = self::HEADER, string $signature = 'c2ln'): string
    {
        return implode('.', [
            $this->helpers->base64Url()->encode($header),
            $this->helpers->base64Url()->encode($payload),
            $signature,
        ]);
    }


    /**
     * The sample payload with the given members, each in JSON, instead of or beside its own.
     *
     * @param array<string,string> $members
     */
    protected function payloadWith(array $members): string
    {
        $members += array_map($this->helpers->json()->encode(...), $this->samplePayload);

        return '{' . implode(',', array_map(
            fn(string $name, string $value): string => $this->helpers->json()->encode($name) . ':' . $value,
            array_keys($members),
            $members,
        )) . '}';
    }


    protected function refusal(string $token, int $maxAttestedKeys = 1): JwsException
    {
        try {
            $this->sut()->fromCompactToken($token, $maxAttestedKeys);
        } catch (JwsException $jwsException) {
            return $jwsException;
        }

        $this->fail('The attestation was accepted.');
    }


    public function testFromCompactTokenGivesAnAttestationWhichVerifies(): void
    {
        $key = JWKFactory::createECKey('P-256');
        $this->samplePayload['status'] = ['status_list' => ['idx' => 412, 'uri' => 'https://example.com/lists/1']];
        $token = $this->sut()->fromData(
            new JwkDecorator($key),
            SignatureAlgorithmEnum::ES256,
            $this->samplePayload,
            ['x5c' => ['bGVhZi1jZXJ0aWZpY2F0ZQ==']],
        )->getToken();

        $keyAttestation = $this->sut()->fromCompactToken($token, 1);
        $keyAttestation->verifyWithKey($key->toPublic()->all());

        $this->assertSame($token, $keyAttestation->getToken());
        $this->assertSame($this->samplePayload, $keyAttestation->getPayload());
        $this->assertSame($this->samplePayload['attested_keys'], $keyAttestation->getAttestedKeys());
        $this->assertSame(['iso_18045_moderate'], $keyAttestation->getKeyStorage());
        $this->assertSame(['iso_18045_moderate'], $keyAttestation->getUserAuthentication());
        $this->assertSame($this->samplePayload['status'], $keyAttestation->getStatus());
        $this->assertSame(['bGVhZi1jZXJ0aWZpY2F0ZQ=='], $keyAttestation->getX509CertificateChain());
    }


    public function testFromCompactTokenDoesNotVouchForTheSignature(): void
    {
        $keyAttestation = $this->sut()->fromCompactToken($this->compactToken($this->payloadWith([])), 1);

        $this->expectException(JwsException::class);
        $this->expectExceptionMessage('Could not verify JWS signature');

        $keyAttestation->verifyWithKey(JWKFactory::createECKey('P-256')->toPublic()->all());
    }


    public function testFromCompactTokenRefusesTheJsonSerializations(): void
    {
        $serializers = (new JwsSerializerManagerDecoratorFactory())->build(new SupportedSerializers(
            new JwsSerializerBag(
                JwsSerializerEnum::Compact,
                JwsSerializerEnum::JsonFlattened,
                JwsSerializerEnum::JsonGeneral,
            ),
        ));
        $algorithms = (new AlgorithmManagerDecoratorFactory())->build(
            new SupportedAlgorithms(new SignatureAlgorithmBag(SignatureAlgorithmEnum::ES256)),
        );
        $sut = new KeyAttestationFactory(
            (new JwsDecoratorBuilderFactory())->build($serializers, $algorithms, $this->helpers),
            (new JwsVerifierDecoratorFactory())->build($algorithms),
            new JwksDecoratorFactory(),
            $serializers,
            new DateIntervalDecorator(new DateInterval('PT1M')),
            $this->helpers,
            new ClaimFactory($this->helpers),
        );
        [$header, $payload, $signature] = explode('.', $this->compactToken($this->payloadWith([])));
        $token = $this->helpers->json()->encode(
            ['payload' => $payload, 'protected' => $header, 'signature' => $signature],
        );

        // The factory reads it otherwise.
        $this->assertInstanceOf(KeyAttestation::class, $sut->fromToken($token));

        $this->expectException(JwsParseException::class);
        $this->expectExceptionMessage('not a JWS in the compact serialization');

        $sut->fromCompactToken($token, 1);
    }


    /**
     * @return \Iterator<string, array{string}>
     */
    public static function notCompactProvider(): \Iterator
    {
        yield 'empty' => [''];
        yield 'one part' => ['e30'];
        yield 'two parts' => ['e30.e30'];
        yield 'four parts' => ['e30.e30.c2ln.c2ln'];
        yield 'no header' => ['.e30.c2ln'];
        yield 'no payload' => ['e30..c2ln'];
        yield 'padding' => ['e30=.e30=.c2ln'];
        yield 'base64, not base64url' => ['e30.e30.c2+n'];
        yield 'a line end after it' => ["e30.e30.c2ln\n"];
        yield 'a space before it' => [' e30.e30.c2ln'];
    }


    #[DataProvider('notCompactProvider')]
    public function testFromCompactTokenRefusesWhatIsNotACompactJws(string $token): void
    {
        $refusal = $this->refusal($token);

        $this->assertInstanceOf(JwsParseException::class, $refusal);
        $this->assertSame('The token is not a JWS in the compact serialization.', $refusal->getMessage());
    }


    /**
     * @return \Iterator<string, array{string, bool, string}>
     */
    public static function refusedHeaderProvider(): \Iterator
    {
        $header = static fn(string $member): string => substr(self::HEADER, 0, -1) . ',' . $member . '}';

        yield 'not JSON' => ['{', true, 'Unable to parse token.'];
        yield 'an array' => ['["key-attestation+jwt","ES256"]', true, 'The protected header is not a JSON object.'];
        yield 'an empty array' => ['[]', true, 'The protected header is not a JSON object.'];
        yield 'a string' => ['"ES256"', true, 'Unable to parse token.'];
        yield 'b64 false' => [$header('"b64":false'), false, 'Token carries the b64 header parameter'];
        yield 'b64 false, critical' => [
            $header('"b64":false,"crit":["b64"]'),
            false,
            'Token carries the b64 header parameter',
        ];
        yield 'b64 true' => [$header('"b64":true'), false, 'Token carries the b64 header parameter'];
        yield 'b64 null' => [$header('"b64":null'), false, 'Token carries the b64 header parameter'];
        yield 'b64, its name escaped' => [
            $header('"\u0062\u0036\u0034":false'),
            false,
            'Token carries the b64 header parameter',
        ];
        yield 'x5c an object with the members of a list' => [
            $header('"x5c":{"0":"bGVhZg=="}'),
            false,
            'x5c is not a JSON array.',
        ];
        yield 'x5c an empty object' => [$header('"x5c":{}'), false, 'x5c is not a JSON array.'];
        yield 'x5c a string' => [$header('"x5c":"bGVhZg=="'), false, 'x5c is not a JSON array.'];
        yield 'x5c null' => [$header('"x5c":null'), false, 'x5c is not a JSON array.'];
        yield 'x5c an empty array' => [$header('"x5c":[]'), false, 'Context: x5c '];
        yield 'x5c with an empty string' => [$header('"x5c":[""]'), false, 'Context: x5c '];
        yield 'another type' => ['{"typ":"JWT","alg":"ES256"}', false, 'Invalid Type header claim'];
        yield 'no algorithm' => ['{"typ":"key-attestation+jwt"}', false, 'No Algorithm header claim found.'];
        yield 'algorithm none' => ['{"typ":"key-attestation+jwt","alg":"none"}', false, 'JWS not valid'];
        yield 'a critical parameter' => [$header('"crit":["exp"]'), false, 'marks header parameters as critical'];
    }


    #[DataProvider('refusedHeaderProvider')]
    public function testFromCompactTokenRefusesTheHeader(string $header, bool $isParseFailure, string $message): void
    {
        $refusal = $this->refusal($this->compactToken($this->payloadWith([]), $header));

        $this->assertSame($isParseFailure, $refusal instanceof JwsParseException);
        $this->assertStringContainsString($message, $refusal->getMessage());
    }


    /**
     * The payload of such a token is the text of its second part, which is why the header is checked first.
     */
    public function testFromCompactTokenReadsNoPayloadWhichIsNotEncoded(): void
    {
        $token = $this->helpers->base64Url()->encode('{"typ":"key-attestation+jwt","alg":"ES256","b64":false}') .
        '.123.c2ln';

        $this->assertStringContainsString('b64', $this->refusal($token)->getMessage());
    }


    /**
     * @return \Iterator<string, array{string, string}>
     */
    public static function refusedPayloadProvider(): \Iterator
    {
        yield 'not JSON' => ['{', 'Unable to decode the payload.'];
        yield 'an array' => ['[]', 'The payload is not a JSON object.'];
        yield 'a number' => ['0', 'The payload is not a JSON object.'];
        yield 'null' => ['null', 'The payload is not a JSON object.'];
        yield 'an object with no members' => ['{}', 'No Attested Keys claim found.'];
    }


    #[DataProvider('refusedPayloadProvider')]
    public function testFromCompactTokenRefusesThePayload(string $payload, string $message): void
    {
        $this->assertStringContainsString($message, $this->refusal($this->compactToken($payload))->getMessage());
    }


    /**
     * @return \Iterator<string, array{string, string, string}>
     */
    public static function refusedClaimProvider(): \Iterator
    {
        // By the JSON type.
        yield 'attested_keys an object' => [
            'attested_keys',
            '{"0":{"kty":"EC"}}',
            'attested_keys is not a JSON array.',
        ];
        yield 'attested_keys null' => ['attested_keys', 'null', 'attested_keys is not a JSON array.'];
        yield 'key_storage an object' => ['key_storage', '{"0":"iso_18045_high"}', 'key_storage is not a JSON array.'];
        yield 'key_storage a string' => ['key_storage', '"iso_18045_high"', 'key_storage is not a JSON array.'];
        yield 'user_authentication an object' => [
            'user_authentication',
            '{"0":"iso_18045_high"}',
            'user_authentication is not a JSON array.',
        ];
        yield 'status an empty array' => ['status', '[]', 'status is not a JSON object.'];
        yield 'status an array' => ['status', '[{"status_list":{}}]', 'status is not a JSON object.'];
        yield 'status a string' => ['status', '"valid"', 'status is not a JSON object.'];
        yield 'status null' => ['status', 'null', 'status is not a JSON object.'];

        // By what fromToken() checks.
        yield 'attested_keys empty' => ['attested_keys', '[]', 'Attested Keys claim is not a non-empty JSON array.'];
        yield 'attested_keys with no key' => ['attested_keys', '["key"]', '(attested_keys)'];
        yield 'key_storage empty' => ['key_storage', '[]', 'Context: key_storage '];
        yield 'key_storage with an empty string' => ['key_storage', '[""]', 'Context: key_storage '];
        yield 'key_storage with a number' => ['key_storage', '[1]', 'Context: key_storage '];
        yield 'user_authentication empty' => ['user_authentication', '[]', 'Context: user_authentication '];
        yield 'user_authentication with an empty string' => [
            'user_authentication',
            '[""]',
            'Context: user_authentication ',
        ];
        yield 'iss empty' => ['iss', '""', 'Context: iss '];
        yield 'iss a number' => ['iss', '1', 'Context: iss '];
        yield 'iss null' => ['iss', 'null', 'Claim iss is present and null'];
        yield 'iat a string' => ['iat', '"1700000000"', 'Context: iat '];
        yield 'iat ahead' => ['iat', '99999999999', 'Issued At claim'];
        yield 'exp passed' => ['exp', '1700000000', 'Expiration Time claim'];
        yield 'exp null' => ['exp', 'null', 'Claim exp is present and null'];
        yield 'nbf ahead' => ['nbf', '99999999999', 'Not Before claim'];
        yield 'nbf null' => ['nbf', 'null', 'Claim nbf is present and null'];
        yield 'certification no URI' => ['certification', '"none"', 'Context: certification '];
        yield 'certification null' => ['certification', 'null', 'Claim certification is present and null'];
        yield 'nonce a number' => ['nonce', '1', 'Context: nonce '];
        yield 'nonce null' => ['nonce', 'null', 'Claim nonce is present and null'];
    }


    #[DataProvider('refusedClaimProvider')]
    public function testFromCompactTokenRefusesTheClaim(string $claim, string $value, string $message): void
    {
        $refusal = $this->refusal($this->compactToken($this->payloadWith([$claim => $value])));

        $this->assertNotInstanceOf(JwsParseException::class, $refusal);
        $this->assertStringContainsString($message, $refusal->getMessage());
    }


    /**
     * @return \Iterator<string, array{string, array<array-key,mixed>, bool}>
     */
    public static function statusObjectProvider(): \Iterator
    {
        yield 'no members' => ['{}', [], true];
        yield 'a member named 0' => ['{"0":"a"}', ['a'], false];
        yield 'members named 0 and 1' => ['{"0":"a","1":{"b":1}}', ['a', ['b' => 1]], false];
        yield 'a status list' => ['{"status_list":{"idx":1}}', ['status_list' => ['idx' => 1]], true];
    }


    /**
     * Appendix D.1 puts no limit on the names of the members of "status".
     *
     * @param array<array-key,mixed> $status
     */
    #[DataProvider('statusObjectProvider')]
    public function testFromCompactTokenTakesAnyObjectAsTheStatus(
        string $json,
        array $status,
        bool $isTakenByFromToken,
    ): void {
        $token = $this->compactToken($this->payloadWith(['status' => $json]));

        $this->assertSame($status, $this->sut()->fromCompactToken($token, 1)->getStatus());

        if (!$isTakenByFromToken) {
            $this->expectException(JwsException::class);
            $this->expectExceptionMessage('Status claim is not a JSON object.');
        }

        $this->assertSame($status, $this->sut()->fromToken($token)->getStatus());
    }


    public function testFromCompactTokenTakesAsManyKeysAsTheLimit(): void
    {
        $key = $this->samplePayload['attested_keys'][0];
        $this->samplePayload['attested_keys'] = [$key, $key, $key];
        $token = $this->compactToken($this->payloadWith([]));

        $this->assertCount(3, $this->sut()->fromCompactToken($token, 3)->getAttestedKeys());
        $this->assertSame(
            'Too many attested keys: 3, with a limit of 2.',
            $this->refusal($token, 2)->getMessage(),
        );
    }


    /**
     * The message is of the limit alone: with a key checked, the construction would report that none of these is one.
     */
    public function testFromCompactTokenChecksNoKeyOfTooMany(): void
    {
        $token = $this->compactToken($this->payloadWith(['attested_keys' => '[1,2,3]']));

        $this->assertSame('Too many attested keys: 3, with a limit of 2.', $this->refusal($token, 2)->getMessage());
    }


    public function testFromCompactTokenTakesATokenAsLongAsTheLimit(): void
    {
        $token = $this->compactToken($this->payloadWith([]));
        $length = strlen($token);

        $this->assertSame($token, $this->sut()->fromCompactToken($token, 1, $length)->getToken());

        $this->expectException(JwsParseException::class);
        $this->expectExceptionMessage(
            sprintf('The token is too long: %d bytes, with a limit of %d.', $length, $length - 1),
        );

        $this->sut()->fromCompactToken($token, 1, $length - 1);
    }


    /**
     * What is refused for its length was not looked at: it is no token at all.
     */
    public function testFromCompactTokenHasALimitOnTheLengthUnlessTold(): void
    {
        $limit = 262144;

        $this->assertSame(
            'The token is not a JWS in the compact serialization.',
            $this->refusal(str_repeat('{', $limit))->getMessage(),
        );
        $this->assertSame(
            sprintf('The token is too long: %d bytes, with a limit of %d.', $limit + 1, $limit),
            $this->refusal(str_repeat('{', $limit + 1))->getMessage(),
        );
    }


    /**
     * Without the limit the second message is some 50 kilobytes long, for a token of 600 bytes, and four times that
     * for a token of twice the depth.
     */
    public function testFromCompactTokenHasALimitOnTheDepth(): void
    {
        $nested = static fn(int $depth): string => str_repeat('[', $depth) . '0' . str_repeat(']', $depth);

        // The payload is the first level.
        $keyAttestation = $this->sut()->fromCompactToken(
            $this->compactToken($this->payloadWith(['other' => $nested(15)])),
            1,
        );
        $this->assertArrayHasKey('other', $keyAttestation->getPayload());

        foreach (['other' => 16, 'iat' => 128] as $claim => $depth) {
            $this->assertSame(
                'Unable to decode the payload.',
                $this->refusal($this->compactToken($this->payloadWith([$claim => $nested($depth)])))->getMessage(),
            );
        }

        $header = substr(self::HEADER, 0, -1) . ',"other":' . $nested(16) . '}';
        $this->assertSame(
            'Unable to decode the protected header.',
            $this->refusal($this->compactToken($this->payloadWith([]), $header))->getMessage(),
        );
    }


    /**
     * The signature is over the token as it came, not over what was read from it.
     */
    public function testFromCompactTokenKeepsTheOctetsWhichAreSigned(): void
    {
        $key = JWKFactory::createECKey('P-256');
        $encode = $this->helpers->base64Url()->encode(...);
        $header = $encode('{ "\u0074yp": "key-attestation+jwt", "alg": "ES256" }');
        $payload = $this->payloadWith([]);
        $signature = $encode((new ES256())->sign($key, $header . '.' . $encode($payload . ' ')));
        $attestation = fn(string $payload): KeyAttestation => $this->sut()->fromCompactToken(
            $header . '.' . $encode($payload) . '.' . $signature,
            1,
        );

        $attestation($payload . ' ')->verifyWithKey($key->toPublic()->all());

        $this->expectException(JwsException::class);
        $this->expectExceptionMessage('Could not verify JWS signature');

        $attestation($payload)->verifyWithKey($key->toPublic()->all());
    }


    public function testFromCompactTokenAcceptsNothingWithALimitOfNone(): void
    {
        $token = $this->compactToken($this->payloadWith([]));

        $this->assertStringContainsString('Too many attested keys', $this->refusal($token, 0)->getMessage());
        $this->assertStringContainsString('Too many attested keys', $this->refusal($token, -1)->getMessage());
    }


    public function testTheLeewayIsTheFactorys(): void
    {
        $this->samplePayload['iat'] = time() + 30;
        $key = new JwkDecorator(JWKFactory::createECKey('P-256'));

        $this->assertInstanceOf(
            KeyAttestation::class,
            $this->sut('PT1M')->fromData($key, SignatureAlgorithmEnum::ES256, $this->samplePayload),
        );

        $this->expectException(JwsException::class);
        $this->expectExceptionMessage('Issued At claim');

        $this->sut('PT10S')->fromData($key, SignatureAlgorithmEnum::ES256, $this->samplePayload);
    }
}
