<?php

declare(strict_types=1);

namespace SimpleSAML\Test\OpenID\VerifiableCredentials;

use Jose\Component\Signature\JWS;
use Jose\Component\Signature\Signature;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use SimpleSAML\OpenID\Algorithms\SignatureAlgorithmEnum;
use SimpleSAML\OpenID\Decorators\DateIntervalDecorator;
use SimpleSAML\OpenID\Exceptions\JwsException;
use SimpleSAML\OpenID\Factories\ClaimFactory;
use SimpleSAML\OpenID\Helpers;
use SimpleSAML\OpenID\Jwks\Factories\JwksDecoratorFactory;
use SimpleSAML\OpenID\Jws\JwsDecorator;
use SimpleSAML\OpenID\Jws\JwsVerifierDecorator;
use SimpleSAML\OpenID\Serializers\JwsSerializerManagerDecorator;
use SimpleSAML\OpenID\Utils\ValueFormatter;
use SimpleSAML\OpenID\VerifiableCredentials\OpenId4VciProof;

#[\PHPUnit\Framework\Attributes\CoversClass(OpenId4VciProof::class)]
#[UsesClass(SignatureAlgorithmEnum::class)]
#[UsesClass(Helpers\Jwk::class)]
#[UsesClass(ValueFormatter::class)]
final class OpenId4VciProofTest extends TestCase
{
    /**
     * The P-256 public key of the proof example in OpenID4VCI 1.0 appendix F.1.
     */
    protected const PUBLIC_JWK = [
        'kty' => 'EC',
        'crv' => 'P-256',
        'x' => 'nUWAoAv3XZith8E7i19OdaxOLYFOwM-Z2EuM02TirT4',
        'y' => 'HskHU8BjUi1U9Xqi7Swmj8gwAK_0xkcDjEW_71SosEY',
    ];


    protected MockObject $signatureMock;

    protected MockObject $jwsDecoratorMock;

    /**
     * @var \PHPUnit\Framework\MockObject\Stub&\SimpleSAML\OpenID\Jws\JwsVerifierDecorator
     */
    protected \PHPUnit\Framework\MockObject\Stub $jwsVerifierDecoratorMock;

    /**
     * @var \PHPUnit\Framework\MockObject\Stub&\SimpleSAML\OpenID\Jwks\Factories\JwksDecoratorFactory
     */
    protected \PHPUnit\Framework\MockObject\Stub $jwksDecoratorFactoryMock;

    /**
     * @var \PHPUnit\Framework\MockObject\Stub&\SimpleSAML\OpenID\Serializers\JwsSerializerManagerDecorator
     */
    protected \PHPUnit\Framework\MockObject\Stub $jwsSerializerManagerDecoratorMock;

    /**
     * @var \PHPUnit\Framework\MockObject\Stub&\SimpleSAML\OpenID\Decorators\DateIntervalDecorator
     */
    protected \PHPUnit\Framework\MockObject\Stub $dateIntervalDecoratorMock;

    protected MockObject $helpersMock;

    protected MockObject $jsonHelperMock;

    /**
     * @var \PHPUnit\Framework\MockObject\Stub&\SimpleSAML\OpenID\Factories\ClaimFactory
     */
    protected \PHPUnit\Framework\MockObject\Stub $claimFactoryMock;

    protected array $expiredPayload = [
        "iss" => "s6BhdRkqt3",
        "aud" => "https://credential-issuer.example.com",
        "iat" => 1701960444,
        "nonce" => "LarRGSbmUPYtRYO6BQ4yn8",
    ];

    protected array $sampleHeader = [
        'alg' => 'ES256',
        'typ' => 'openid4vci-proof+jwt',
        'kid' => 'F4VFObNusj3PHmrHxpqh4GNiuFHlfh-2s6xMJ95fLYA',
    ];

    protected array $validPayload;


    protected function setUp(): void
    {
        $this->signatureMock = $this->createMock(Signature::class);

        $jwsMock = $this->createMock(JWS::class);
        $jwsMock->method('getPayload')
            ->willReturn('json-payload-string'); // Just so we have non-empty value.
        $jwsMock->method('getSignature')->willReturn($this->signatureMock);

        $this->jwsDecoratorMock = $this->createMock(JwsDecorator::class);
        $this->jwsDecoratorMock->method('jws')->willReturn($jwsMock);

        $this->jwsVerifierDecoratorMock = $this->createStub(JwsVerifierDecorator::class);
        $this->jwksDecoratorFactoryMock = $this->createStub(JwksDecoratorFactory::class);
        $this->jwsSerializerManagerDecoratorMock = $this->createStub(JwsSerializerManagerDecorator::class);
        $this->dateIntervalDecoratorMock = $this->createStub(DateIntervalDecorator::class);

        $this->helpersMock = $this->createMock(Helpers::class);
        $this->jsonHelperMock = $this->createMock(Helpers\Json::class);
        $this->helpersMock->method('json')->willReturn($this->jsonHelperMock);
        $typeHelperMock = $this->createMock(Helpers\Type::class);
        $this->helpersMock->method('type')->willReturn($typeHelperMock);
        $this->helpersMock->method('arr')->willReturn($this->createStub(Helpers\Arr::class));
        $this->helpersMock->method('jwk')->willReturn(new Helpers\Jwk());

        $typeHelperMock->method('ensureNonEmptyString')->willReturnArgument(0);
        $typeHelperMock->method('enforceNonEmptyString')->willReturnArgument(0);
        $typeHelperMock->method('ensureInt')->willReturnArgument(0);
        $typeHelperMock->method('enforceNumericDate')->willReturnArgument(0);
        $typeHelperMock->method('ensureArray')->willReturnArgument(0);

        $this->claimFactoryMock = $this->createStub(ClaimFactory::class);

        $this->validPayload = $this->expiredPayload;
        $this->validPayload['exp'] = time() + 3600;
    }


    protected function sut(
        ?JwsDecorator $jwsDecorator = null,
        ?JwsVerifierDecorator $jwsVerifierDecorator = null,
        ?JwksDecoratorFactory $jwksDecoratorFactory = null,
        ?JwsSerializerManagerDecorator $jwsSerializerManagerDecorator = null,
        ?DateIntervalDecorator $dateIntervalDecorator = null,
        ?Helpers $helpers = null,
        ?ClaimFactory $claimFactory = null,
    ): OpenId4VciProof {
        $jwsDecorator ??= $this->jwsDecoratorMock;
        $jwsVerifierDecorator ??= $this->jwsVerifierDecoratorMock;
        $jwksDecoratorFactory ??= $this->jwksDecoratorFactoryMock;
        $jwsSerializerManagerDecorator ??= $this->jwsSerializerManagerDecoratorMock;
        $dateIntervalDecorator ??= $this->dateIntervalDecoratorMock;
        $helpers ??= $this->helpersMock;
        $claimFactory ??= $this->claimFactoryMock;

        return new OpenId4VciProof(
            $jwsDecorator,
            $jwsVerifierDecorator,
            $jwksDecoratorFactory,
            $jwsSerializerManagerDecorator,
            $dateIntervalDecorator,
            $helpers,
            $claimFactory,
        );
    }


    public function testCanCreateInstance(): void
    {
        $this->signatureMock->method('getProtectedHeader')->willReturn($this->sampleHeader);
        $this->jsonHelperMock->method('decode')->willReturn($this->validPayload);

        $this->assertInstanceOf(
            OpenId4VciProof::class,
            $this->sut(),
        );
    }


    public function testGetJsonWebKeyIsNullWithoutAJwkHeader(): void
    {
        $this->signatureMock->method('getProtectedHeader')->willReturn($this->sampleHeader);
        $this->jsonHelperMock->method('decode')->willReturn($this->validPayload);

        $this->assertNull($this->sut()->getJsonWebKey());
    }


    /**
     * An RSA public key with a modulus of exactly the given number of bits that passes the checks on a modulus
     * (odd, not a perfect power, no prime factor below 752), built as JwkTest builds one.
     *
     * @return array<string,string>
     */
    protected static function rsaKey(int $bits): array
    {
        $smallOddPrimesProduct = gmp_init(1);

        for ($candidate = 3; $candidate < 752; $candidate += 2) {
            if (gmp_prob_prime($candidate) > 0) {
                $smallOddPrimesProduct = gmp_mul($smallOddPrimesProduct, $candidate);
            }
        }

        $modulus = gmp_add(gmp_pow(2, $bits - 1), 1);

        while (gmp_cmp(gmp_gcd($modulus, $smallOddPrimesProduct), 1) !== 0 || gmp_perfect_power($modulus)) {
            $modulus = gmp_add($modulus, 2);
        }

        return [
            'kty' => 'RSA',
            'n' => rtrim(strtr(base64_encode(gmp_export($modulus)), '+/', '-_'), '='),
            'e' => 'AQAB',
        ];
    }


    /**
     * @return \Iterator<string, array{array<string,mixed>, string}>
     */
    public static function acceptedJwkProvider(): \Iterator
    {
        yield 'P-256 key for ES256' => [self::PUBLIC_JWK, 'ES256'];
        yield 'P-256 key exported by the Web Cryptography API' => [
            self::PUBLIC_JWK + ['key_ops' => ['verify'], 'ext' => true],
            'ES256',
        ];
        yield 'Ed25519 key for EdDSA' => [
            [
                'kty' => 'OKP',
                'crv' => 'Ed25519',
                'x' => '11qYAYKxCrfVS_7TyWQHOg7hcvPapiMlrwIaaPcHURo',
            ],
            'EdDSA',
        ];
        yield '2048-bit RSA key for RS256' => [self::rsaKey(2048), 'RS256'];
    }


    /**
     * @param array<string,mixed> $jwk
     */
    #[DataProvider('acceptedJwkProvider')]
    public function testGetJsonWebKeyReturnsThePublicKeyOfTheJwkHeader(array $jwk, string $algorithm): void
    {
        $header = $this->sampleHeader;
        unset($header['kid']);
        $header['alg'] = $algorithm;
        $header['jwk'] = $jwk;

        $this->signatureMock->method('getProtectedHeader')->willReturn($header);
        $this->jsonHelperMock->method('decode')->willReturn($this->validPayload);

        $this->assertSame($jwk, $this->sut()->getJsonWebKey());
    }


    /**
     * @return \Iterator<string, array{mixed, string, string}>
     */
    public static function unacceptableJwkProvider(): \Iterator
    {
        yield 'private key' => [
            [...self::PUBLIC_JWK, 'd' => '870MB6gfuTJ4HtUnUvYMyJpr5eUZNP4Bk43bVdj3eAE'],
            'ES256',
            'JWK carries members which are not part of a public EC key (jwk).',
        ];
        yield 'metadata of the wrong type' => [
            [...self::PUBLIC_JWK, 'key_ops' => 'verify'],
            'ES256',
            'JWK member key_ops is not an array of strings (jwk).',
        ];
        yield 'not a JSON object' => [
            'not-a-key',
            'ES256',
            'JWK is not a JSON object (jwk).',
        ];
        yield 'symmetric key' => [
            [
                'kty' => 'oct',
                'k' => 'AyM1SysPpbyDfgZld3umj1qzKObwVMkoqQ-EstJQLr_T-1qS0gZH75aKtMN3Yj0iPS4hcgUuTwjAzZr1Z9CAow',
            ],
            'ES256',
            'JWK is not of an asymmetric key type: EC, RSA or OKP (jwk).',
        ];
        yield 'key on another curve than the algorithm names' => [
            self::PUBLIC_JWK,
            'ES384',
            'JWK is not a key algorithm ES384 can be used with (jwk).',
        ];
        yield 'RSA key shorter than the algorithm requires' => [
            self::rsaKey(1024),
            'RS256',
            'RSA key of 1024 bits is shorter than the 2048 bits RS256 requires (jwk).',
        ];
        yield 'key of another type than the algorithm takes' => [
            self::PUBLIC_JWK,
            'RS256',
            'JWK is not a key algorithm RS256 can be used with (jwk).',
        ];
    }


    /**
     * OpenID4VCI 1.0 appendix F.4: the issuer must ensure that "the header parameter does not contain a private
     * key", and that the signature "verifies with the public key contained in the header parameter".
     */
    #[DataProvider('unacceptableJwkProvider')]
    public function testRefusesAJwkHeaderThatIsNotAPublicKeyOfTheAlgorithm(
        mixed $jwk,
        string $algorithm,
        string $message,
    ): void {
        $header = $this->sampleHeader;
        unset($header['kid']);
        $header['alg'] = $algorithm;
        $header['jwk'] = $jwk;

        $this->signatureMock->method('getProtectedHeader')->willReturn($header);
        $this->jsonHelperMock->method('decode')->willReturn($this->validPayload);

        $this->expectException(JwsException::class);
        $this->expectExceptionMessage($message);

        $this->sut();
    }
}
