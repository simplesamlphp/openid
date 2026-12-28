<?php

declare(strict_types=1);

namespace SimpleSAML\Test\OpenID\VerifiableCredentials;

use DateInterval;
use Jose\Component\Signature\JWS;
use Jose\Component\Signature\Signature;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use SimpleSAML\OpenID\Algorithms\SignatureAlgorithmEnum;
use SimpleSAML\OpenID\Decorators\DateIntervalDecorator;
use SimpleSAML\OpenID\Exceptions\JwsException;
use SimpleSAML\OpenID\Exceptions\KeyAttestationException;
use SimpleSAML\OpenID\Factories\ClaimFactory;
use SimpleSAML\OpenID\Helpers;
use SimpleSAML\OpenID\Jwks\Factories\JwksDecoratorFactory;
use SimpleSAML\OpenID\Jws\JwsDecorator;
use SimpleSAML\OpenID\Jws\JwsVerifierDecorator;
use SimpleSAML\OpenID\Jws\ParsedJws;
use SimpleSAML\OpenID\Serializers\JwsSerializerManagerDecorator;
use SimpleSAML\OpenID\Utils\ValueFormatter;
use SimpleSAML\OpenID\VerifiableCredentials\KeyAttestation;

#[CoversClass(KeyAttestation::class)]
#[UsesClass(DateIntervalDecorator::class)]
#[UsesClass(Helpers::class)]
#[UsesClass(Helpers\Json::class)]
#[UsesClass(Helpers\Jwk::class)]
#[UsesClass(Helpers\MediaType::class)]
#[UsesClass(Helpers\Type::class)]
#[UsesClass(ParsedJws::class)]
#[UsesClass(SignatureAlgorithmEnum::class)]
#[UsesClass(ValueFormatter::class)]
final class KeyAttestationTest extends TestCase
{
    /**
     * The clock the attestations are held against, unless a test says otherwise. A whole second, so that a fraction
     * in a claim is the only fraction in a comparison.
     */
    protected const NOW = 1_700_000_000.0;

    /**
     * The public key of the DPoP proof in RFC 9449 section 4.2, Figure 4.
     */
    protected const JWK = [
        'kty' => 'EC',
        'x' => 'l8tFrhx-34tV3hRICRDY9zCkDlpBhF42UQUfWVAWBFs',
        'y' => '9VE4jf_Ok_o64zbTTlcuNJajHmt6v9TDVrU0CdvGRDA',
        'crv' => 'P-256',
    ];

    /**
     * The public key of the JWS in RFC 7515 Appendix A.3.
     */
    protected const OTHER_JWK = [
        'kty' => 'EC',
        'crv' => 'P-256',
        'x' => 'f83OJ3D2xF1Bg8vub9tLe1gHMzV76e8Tus9uPHvRVEU',
        'y' => 'x_FEzRu9m36HLN_tue659LNpXW6pCyStikYjKIWI5a0',
    ];

    /**
     * The public key of RFC 8037 Appendix A.2.
     */
    protected const ED25519_JWK = [
        'kty' => 'OKP',
        'crv' => 'Ed25519',
        'x' => '11qYAYKxCrfVS_7TyWQHOg7hcvPapiMlrwIaaPcHURo',
    ];

    /**
     * The "d" member of the private key of the DPoP proof in RFC 9449 section 4.2, Figure 4.
     */
    protected const PRIVATE_MEMBER = 'jpsQnnGQmL-YBIffH1136cspYG6-0iY7X1fCE9-E9LI';

    /**
     * Not certificates: the "x5c" getter hands the strings over as they are.
     */
    protected const X5C = ['bGVhZi1jZXJ0aWZpY2F0ZQ==', 'Y2EtY2VydGlmaWNhdGU='];


    protected MockObject $signatureMock;

    protected MockObject $jwsMock;

    protected MockObject $jwsDecoratorMock;

    protected Helpers $helpers;

    /** @var array<string,mixed> */
    protected array $sampleHeader;

    /** @var array<string,mixed> */
    protected array $samplePayload;


    protected function setUp(): void
    {
        $this->signatureMock = $this->createMock(Signature::class);

        $this->jwsMock = $this->createMock(JWS::class);
        $this->jwsMock->method('getSignature')->willReturn($this->signatureMock);

        $this->jwsDecoratorMock = $this->createMock(JwsDecorator::class);
        $this->jwsDecoratorMock->method('jws')->willReturn($this->jwsMock);

        // Real helpers, so the type strictness and the key checks are exercised rather than stubbed away.
        $this->helpers = new Helpers();

        // The header and claims of OpenID4VCI 1.0 Appendix D.1, created five seconds before NOW.
        $this->sampleHeader = [
            'typ' => 'key-attestation+jwt',
            'alg' => 'ES256',
            'kid' => 'wallet-provider-key-1',
        ];

        $this->samplePayload = [
            'iss' => 'https://wallet-provider.example',
            'iat' => (int)self::NOW - 5,
            'exp' => (int)self::NOW + 3600,
            'key_storage' => ['iso_18045_moderate'],
            'user_authentication' => ['iso_18045_moderate'],
            'attested_keys' => [self::JWK],
        ];
    }


    /**
     * An attestation held against a fixed clock, or against the real one when $now is null.
     *
     * @param ?array<string,mixed> $payload
     * @param ?array<string,mixed> $header
     */
    protected function sut(
        ?array $payload = null,
        ?array $header = null,
        int $leewaySeconds = 60,
        ?float $now = self::NOW,
    ): KeyAttestation {
        $payload ??= $this->samplePayload;
        $header ??= $this->sampleHeader;

        $this->jwsMock->method('getPayload')->willReturn(json_encode($payload));
        $this->signatureMock->method('getProtectedHeader')->willReturn($header);

        $arguments = [
            $this->jwsDecoratorMock,
            $this->createStub(JwsVerifierDecorator::class),
            $this->createStub(JwksDecoratorFactory::class),
            $this->createStub(JwsSerializerManagerDecorator::class),
            new DateIntervalDecorator(new DateInterval(sprintf('PT%dS', $leewaySeconds))),
            $this->helpers,
            $this->createStub(ClaimFactory::class),
        ];

        if (is_null($now)) {
            return new KeyAttestation(...$arguments);
        }

        return new class ($now, ...$arguments) extends KeyAttestation {
            public function __construct(
                private readonly float $fixedNow,
                JwsDecorator $jwsDecorator,
                JwsVerifierDecorator $jwsVerifierDecorator,
                JwksDecoratorFactory $jwksDecoratorFactory,
                JwsSerializerManagerDecorator $jwsSerializerManagerDecorator,
                DateIntervalDecorator $timestampValidationLeeway,
                Helpers $helpers,
                ClaimFactory $claimFactory,
            ) {
                parent::__construct(
                    $jwsDecorator,
                    $jwsVerifierDecorator,
                    $jwksDecoratorFactory,
                    $jwsSerializerManagerDecorator,
                    $timestampValidationLeeway,
                    $helpers,
                    $claimFactory,
                );
            }


            protected function currentTime(): float
            {
                return $this->fixedNow;
            }
        };
    }


    /**
     * The constructor's failure for the given payload and header, so a test can name the check it expects to
     * fail without the others failing alongside it unseen.
     *
     * @param ?array<string,mixed> $payload
     * @param ?array<string,mixed> $header
     */
    protected function constructionFailure(
        ?array $payload = null,
        ?array $header = null,
        int $leewaySeconds = 60,
    ): string {
        try {
            $this->sut($payload, $header, $leewaySeconds);
        } catch (JwsException $jwsException) {
            return $jwsException->getMessage();
        }

        $this->fail('The attestation was accepted.');
    }


    public function testCanCreateInstance(): void
    {
        $this->assertInstanceOf(KeyAttestation::class, $this->sut());
    }


    public function testCanGetTheRequiredHeaderAndClaims(): void
    {
        $sut = $this->sut();

        $this->assertSame('key-attestation+jwt', $sut->getType());
        $this->assertSame('ES256', $sut->getAlgorithm());
        $this->assertSame((int)self::NOW - 5, $sut->getIssuedAt());
        $this->assertSame((int)self::NOW - 5, $sut->getIssuedAtNumericDate());
        $this->assertSame([self::JWK], $sut->getAttestedKeys());
    }


    public function testCanGetTheOptionalClaimsOfTheExample(): void
    {
        $sut = $this->sut();

        $this->assertSame('https://wallet-provider.example', $sut->getIssuer());
        $this->assertSame((int)self::NOW + 3600, $sut->getExpirationTime());
        $this->assertSame(['iso_18045_moderate'], $sut->getKeyStorage());
        $this->assertSame(['iso_18045_moderate'], $sut->getUserAuthentication());
    }


    public function testTheOptionalClaimsAreNullWhenAbsent(): void
    {
        $this->samplePayload = [
            'iat' => (int)self::NOW - 5,
            'attested_keys' => [self::JWK],
        ];

        $sut = $this->sut();

        $this->assertNull($sut->getIssuer());
        $this->assertNull($sut->getExpirationTime());
        $this->assertNull($sut->getNotBefore());
        $this->assertNull($sut->getKeyStorage());
        $this->assertNull($sut->getUserAuthentication());
        $this->assertNull($sut->getCertification());
        $this->assertNull($sut->getNonce());
        $this->assertNull($sut->getStatus());
        $this->assertNull($sut->getX509CertificateChain());
    }


    public function testCanGetTheRestOfTheOptionalClaims(): void
    {
        $this->samplePayload['nbf'] = (int)self::NOW - 10;
        $this->samplePayload['certification'] = 'https://certification.example/storage-component-1';
        $this->samplePayload['nonce'] = 'eyJ7S_zG.eyJH0-Z.HX4w-7v';
        $this->samplePayload['status'] = ['status_list' => ['idx' => 412, 'uri' => 'https://example.com/lists/1']];
        $this->sampleHeader['x5c'] = self::X5C;

        $sut = $this->sut();

        $this->assertSame((int)self::NOW - 10, $sut->getNotBefore());
        $this->assertSame('https://certification.example/storage-component-1', $sut->getCertification());
        $this->assertSame('eyJ7S_zG.eyJH0-Z.HX4w-7v', $sut->getNonce());
        $this->assertSame(
            ['status_list' => ['idx' => 412, 'uri' => 'https://example.com/lists/1']],
            $sut->getStatus(),
        );
        $this->assertSame(self::X5C, $sut->getX509CertificateChain());
    }


    public function testCanGetSeveralAttestedKeysOfDifferentTypes(): void
    {
        $this->samplePayload['attested_keys'] = [self::JWK, self::OTHER_JWK, self::ED25519_JWK];

        $this->assertSame([self::JWK, self::OTHER_JWK, self::ED25519_JWK], $this->sut()->getAttestedKeys());
    }


    /**
     * Checking a key takes a while for an RSA one, and hasAttestedKey() is asked about key after key.
     */
    public function testChecksTheAttestedKeysOnce(): void
    {
        $jwkHelper = $this->createMock(Helpers\Jwk::class);
        $jwkHelper->expects($this->exactly(2))->method('enforcePublicKey')->willReturnArgument(0);

        $this->helpers = new class ($jwkHelper) extends Helpers {
            public function __construct(private readonly Helpers\Jwk $jwkHelper)
            {
            }


            public function jwk(): Helpers\Jwk
            {
                return $this->jwkHelper;
            }
        };
        $this->samplePayload['attested_keys'] = [self::JWK, self::OTHER_JWK];

        $sut = $this->sut();

        $this->assertSame([self::JWK, self::OTHER_JWK], $sut->getAttestedKeys());
        $this->assertSame([self::JWK, self::OTHER_JWK], $sut->getAttestedKeys());
    }


    public function testAnAttestedKeyKeepsItsMetadata(): void
    {
        $key = ['kid' => 'key-1', 'use' => 'sig', 'alg' => 'ES256'] + self::JWK;
        $this->samplePayload['attested_keys'] = [$key];

        $this->assertSame([$key], $this->sut()->getAttestedKeys());
    }


    /**
     * @return \Iterator<string, array{string, float, string}>
     */
    public static function fractionalTimestampProvider(): \Iterator
    {
        // Appendix D.1 has both an "Integer", where other token types take any NumericDate.
        yield 'Issued At' => ['iat', self::NOW - 0.25, 'Issued At claim (1699999999.75) is not an integer.'];
        yield 'Expiration Time' => [
            'exp',
            self::NOW + 3600.5,
            'Expiration Time claim (1700003600.5) is not an integer.',
        ];
    }


    #[DataProvider('fractionalTimestampProvider')]
    public function testRefusesATimestampWithAFraction(string $claim, float $value, string $message): void
    {
        $this->samplePayload[$claim] = $value;

        $this->assertStringContainsString($message, $this->constructionFailure());
    }


    /**
     * @return \Iterator<string, array{array<string,mixed>}>
     */
    public static function acceptedStatusProvider(): \Iterator
    {
        yield 'an empty object, which decodes into an empty array' => [[]];
        yield 'an object' => [['status_list' => ['idx' => 412, 'uri' => 'https://example.com/lists/1']]];
        yield 'an object of a mechanism not known here' => [['other_mechanism' => ['ref' => 'abc']]];
    }


    /**
     * @param array<string,mixed> $status
     */
    #[DataProvider('acceptedStatusProvider')]
    public function testCanGetTheStatusAsCarried(array $status): void
    {
        $this->samplePayload['status'] = $status;

        $this->assertSame($status, $this->sut()->getStatus());
    }


    /**
     * @return \Iterator<string, array{string}>
     */
    public static function acceptedAlgorithmProvider(): \Iterator
    {
        yield 'ES256' => ['ES256'];
        yield 'ES384' => ['ES384'];
        yield 'RS256' => ['RS256'];
        yield 'PS256' => ['PS256'];
        yield 'EdDSA' => ['EdDSA'];
    }


    #[DataProvider('acceptedAlgorithmProvider')]
    public function testAcceptsAnAsymmetricAlgorithm(string $alg): void
    {
        $this->sampleHeader['alg'] = $alg;

        $this->assertSame($alg, $this->sut()->getAlgorithm());
    }


    /**
     * @return \Iterator<string, array{string}>
     */
    public static function acceptedTypeProvider(): \Iterator
    {
        yield 'as registered' => ['key-attestation+jwt'];
        yield 'upper case' => ['KEY-ATTESTATION+JWT'];
        yield 'full media type' => ['application/key-attestation+jwt'];
        yield 'full media type, mixed case' => ['Application/Key-Attestation+JWT'];
    }


    #[DataProvider('acceptedTypeProvider')]
    public function testAcceptsEitherSpellingOfTheType(string $typ): void
    {
        $this->sampleHeader['typ'] = $typ;

        $this->assertSame($typ, $this->sut()->getType());
    }


    /**
     * @return \Iterator<string, array{array<string,mixed>, string}>
     */
    public static function invalidHeaderProvider(): \Iterator
    {
        yield 'no type' => [['typ' => null], 'No Type header claim found.'];
        yield 'type of a plain JWT' => [['typ' => 'JWT'], 'Invalid Type header claim ("JWT")'];
        yield 'type of a DPoP proof' => [['typ' => 'dpop+jwt'], 'Invalid Type header claim ("dpop+jwt")'];
        yield 'type of a Client Attestation' => [
            ['typ' => 'oauth-client-attestation+jwt'],
            'Invalid Type header claim ("oauth-client-attestation+jwt")',
        ];
        yield 'type with a parameter' => [['typ' => 'key-attestation+jwt;v=1'], 'Invalid Type header claim'];
        yield 'type that is not a string' => [['typ' => 1], 'Value is not a string'];
        yield 'empty type' => [['typ' => ''], 'Empty string value encountered'];
        yield 'no algorithm' => [['alg' => null], 'No Algorithm header claim found.'];
        yield 'algorithm none' => [['alg' => 'none'], 'Invalid Algorithm header claim (none).'];
        yield 'symmetric algorithm' => [['alg' => 'HS256'], 'Invalid Algorithm header claim.'];
        yield 'unknown algorithm' => [['alg' => 'ES999'], 'Invalid Algorithm header claim.'];
        yield 'algorithm that is not a string' => [['alg' => 256], 'Value is not a string'];
    }


    /**
     * @param array<string,mixed> $header
     */
    #[DataProvider('invalidHeaderProvider')]
    public function testRefusesAnInvalidHeader(array $header, string $message): void
    {
        $header = array_filter(
            array_merge($this->sampleHeader, $header),
            static fn(mixed $value): bool => !is_null($value),
        );

        $this->assertStringContainsString($message, $this->constructionFailure(null, $header));
    }


    /**
     * @return \Iterator<string, array{string, mixed}>
     */
    public static function refusedWhateverItsValueHeaderProvider(): \Iterator
    {
        yield 'crit as a list' => ['crit', ['exp']];
        yield 'crit as an empty list' => ['crit', []];
        yield 'crit as null' => ['crit', null];
        yield 'crit as a string' => ['crit', 'exp'];
        yield 'b64 false' => ['b64', false];
        yield 'b64 true' => ['b64', true];
        yield 'b64 null' => ['b64', null];
    }


    /**
     * RFC 7515 section 4.1.11 and RFC 7797 section 6: what is refused is the parameter's presence, so a value a
     * truthiness check would wave through is refused all the same.
     */
    #[DataProvider('refusedWhateverItsValueHeaderProvider')]
    public function testRefusesAHeaderParameterWhateverItsValue(string $parameter, mixed $value): void
    {
        $this->sampleHeader[$parameter] = $value;

        $this->assertStringContainsString(
            $parameter === 'crit' ? 'marks header parameters as critical' : 'carries the b64 header parameter',
            $this->constructionFailure(),
        );
    }


    /**
     * @return \Iterator<string, array{string, bool}>
     */
    public static function nullOptionalClaimProvider(): \Iterator
    {
        yield 'iss' => ['iss', false];
        yield 'exp' => ['exp', false];
        yield 'nbf' => ['nbf', false];
        yield 'key_storage' => ['key_storage', false];
        yield 'user_authentication' => ['user_authentication', false];
        yield 'certification' => ['certification', false];
        yield 'nonce' => ['nonce', false];
        yield 'status' => ['status', false];
        yield 'x5c' => ['x5c', true];
    }


    #[DataProvider('nullOptionalClaimProvider')]
    public function testAnOptionalClaimIsOptionalByBeingAbsentNotNull(string $claim, bool $inHeader): void
    {
        if ($inHeader) {
            $this->sampleHeader[$claim] = null;
        } else {
            $this->samplePayload[$claim] = null;
        }

        $this->assertStringContainsString(
            sprintf('Claim %s is present and null', $claim),
            $this->constructionFailure(),
        );
    }


    public function testReportsEveryNullOptionalClaimAtOnce(): void
    {
        $claims = ['iss', 'exp', 'nbf', 'key_storage', 'user_authentication', 'certification', 'nonce', 'status'];

        foreach ($claims as $claim) {
            $this->samplePayload[$claim] = null;
        }

        $this->sampleHeader['x5c'] = null;

        $message = $this->constructionFailure();

        foreach ([...$claims, 'x5c'] as $claim) {
            $this->assertStringContainsString(sprintf('Claim %s is present and null', $claim), $message);
        }
    }


    /**
     * @return \Iterator<string, array{mixed, string}>
     */
    public static function invalidCertificateChainProvider(): \Iterator
    {
        yield 'an object' => [['leaf' => 'bGVhZi1jZXJ0aWZpY2F0ZQ=='], 'Value is not a list'];
        yield 'a string' => ['bGVhZi1jZXJ0aWZpY2F0ZQ==', 'Value is not a list'];
        yield 'an empty list' => [[], 'Empty list encountered'];
        yield 'a list with an empty string' => [[''], 'Empty string value encountered'];
        yield 'a list with a number' => [[1], 'Value is not a string'];
        yield 'a list with a list' => [[['bGVhZi1jZXJ0aWZpY2F0ZQ==']], 'Value is not a string'];
    }


    #[DataProvider('invalidCertificateChainProvider')]
    public function testRefusesAnInvalidCertificateChain(mixed $x5c, string $message): void
    {
        $this->sampleHeader['x5c'] = $x5c;

        $this->assertStringContainsString($message, $this->constructionFailure());
    }


    /**
     * @return \Iterator<string, array{array<string,mixed>, string}>
     */
    public static function invalidPayloadProvider(): \Iterator
    {
        yield 'no Issued At' => [['iat' => null], 'No Issued At claim found.'];
        yield 'Issued At as a numeric string' => [['iat' => '1699999995'], 'Value is not a number'];
        yield 'Issued At beyond the NumericDate range' => [['iat' => 1e100], 'not a usable NumericDate'];
        yield 'Not Before as a numeric string' => [['nbf' => '1699999995'], 'Value is not a number'];
        yield 'Expiration Time as a numeric string' => [['exp' => '1700003600'], 'Value is not a number'];
        yield 'Issuer that is not a string' => [['iss' => 12345], 'Value is not a string'];
        yield 'empty Issuer' => [['iss' => ''], 'Empty string value encountered'];
        yield 'no Attested Keys' => [['attested_keys' => null], 'No Attested Keys claim found.'];
        yield 'Attested Keys that is an empty list' => [
            ['attested_keys' => []],
            'Attested Keys claim is not a non-empty JSON array.',
        ];
        yield 'Attested Keys that is an object' => [
            ['attested_keys' => ['first' => self::JWK]],
            'Attested Keys claim is not a non-empty JSON array.',
        ];
        yield 'Attested Keys that is one key rather than a list' => [
            ['attested_keys' => self::JWK],
            'Attested Keys claim is not a non-empty JSON array.',
        ];
        yield 'Attested Keys that is a string' => [
            ['attested_keys' => 'eyJrdHkiOiJFQyJ9'],
            'Attested Keys claim is not a non-empty JSON array.',
        ];
        yield 'attested key that is a string' => [
            ['attested_keys' => ['eyJrdHkiOiJFQyJ9']],
            'JWK is not a JSON object (attested_keys)',
        ];
        yield 'attested key that is a list' => [
            ['attested_keys' => [[self::JWK]]],
            'JWK is not a JSON object (attested_keys)',
        ];
        yield 'private key' => [
            ['attested_keys' => [self::JWK + ['d' => self::PRIVATE_MEMBER]]],
            'not part of a public EC key (attested_keys)',
        ];
        yield 'private key after a public one' => [
            ['attested_keys' => [self::JWK, self::OTHER_JWK + ['d' => self::PRIVATE_MEMBER]]],
            'not part of a public EC key (attested_keys)',
        ];
        yield 'symmetric key' => [
            ['attested_keys' => [['kty' => 'oct', 'k' => 'c2VjcmV0']]],
            'not of an asymmetric key type',
        ];
        yield 'key on a curve the library does not know' => [
            ['attested_keys' => [['crv' => 'secp256k1'] + self::JWK]],
            'not on a curve this library knows',
        ];
        yield 'key without a coordinate' => [
            ['attested_keys' => [array_diff_key(self::JWK, ['y' => true])]],
            'JWK has no y member',
        ];
        yield 'Key Storage that is an empty list' => [['key_storage' => []], 'Empty list encountered'];
        yield 'Key Storage that is a string' => [['key_storage' => 'iso_18045_moderate'], 'Value is not a list'];
        yield 'Key Storage that is an object' => [['key_storage' => ['level' => 'high']], 'Value is not a list'];
        yield 'Key Storage with an empty string' => [['key_storage' => ['']], 'Empty string value encountered'];
        yield 'Key Storage with a number' => [['key_storage' => [1]], 'Value is not a string'];
        yield 'User Authentication that is an empty list' => [['user_authentication' => []], 'Empty list encountered'];
        yield 'User Authentication that is a string' => [
            ['user_authentication' => 'iso_18045_moderate'],
            'Value is not a list',
        ];
        yield 'User Authentication that is an object' => [
            ['user_authentication' => ['level' => 'high']],
            'Value is not a list',
        ];
        yield 'User Authentication with an empty string' => [
            ['user_authentication' => ['']],
            'Empty string value encountered',
        ];
        yield 'User Authentication with a number' => [['user_authentication' => [1]], 'Value is not a string'];
        yield 'Certification that is not a URI' => [['certification' => 'not a uri'], 'URI regex match failed'];
        yield 'Certification that is relative' => [['certification' => '/certification'], 'URI regex match failed'];
        yield 'empty Certification' => [['certification' => ''], 'URI regex match failed'];
        yield 'Certification that is a number' => [['certification' => 5], 'URI regex match failed'];
        yield 'Certification that is a list' => [['certification' => ['https://a.example']], 'URI regex match failed'];
        yield 'Nonce that is not a string' => [['nonce' => 1], 'Value is not a string'];
        yield 'empty Nonce' => [['nonce' => ''], 'Empty string value encountered'];
        yield 'Status that is a list' => [['status' => ['status_list']], 'Status claim is not a JSON object.'];
        yield 'Status that is a list of objects' => [
            ['status' => [['idx' => 1]]],
            'Status claim is not a JSON object.',
        ];
        yield 'Status that is a string' => [['status' => 'revoked'], 'Status claim is not a JSON object.'];
        yield 'Status that is a number' => [['status' => 1], 'Status claim is not a JSON object.'];
        yield 'Status that is false' => [['status' => false], 'Status claim is not a JSON object.'];
    }


    /**
     * @param array<string,mixed> $payload
     */
    #[DataProvider('invalidPayloadProvider')]
    public function testRefusesAnInvalidPayload(array $payload, string $message): void
    {
        $payload = array_filter(
            array_merge($this->samplePayload, $payload),
            static fn(mixed $value): bool => !is_null($value),
        );

        $this->assertStringContainsString($message, $this->constructionFailure($payload));
    }


    public function testReportsEveryFailureAtOnce(): void
    {
        $this->sampleHeader['typ'] = 'JWT';
        unset($this->samplePayload['attested_keys']);
        $this->samplePayload['exp'] = (int)self::NOW - 3600;
        $this->samplePayload['nonce'] = '';

        $message = $this->constructionFailure();

        $this->assertStringContainsString('Invalid Type header claim', $message);
        $this->assertStringContainsString('No Attested Keys claim found.', $message);
        $this->assertStringContainsString('Expiration Time claim', $message);
        $this->assertStringContainsString('Empty string value encountered', $message);
    }


    public function testTheFailuresAreKeyAttestationExceptions(): void
    {
        unset($this->samplePayload['attested_keys']);

        $this->assertStringContainsString(
            KeyAttestationException::class . ': No Attested Keys claim found.',
            $this->constructionFailure(),
        );
    }


    /**
     * @return \Iterator<string, array{int|float, int, bool}>
     */
    public static function issuedAtProvider(): \Iterator
    {
        // Whole seconds as integers: JSON writes a float without a fraction as one, and it is read back as such.
        $now = (int)self::NOW;

        yield 'now' => [$now, 60, true];
        yield "long ago, which is the caller's window to judge" => [$now - 86400, 60, true];
        yield 'as far ahead as the leeway allows' => [$now + 60, 60, true];
        yield 'a second further' => [$now + 61, 60, false];
        yield 'ahead, with no leeway' => [$now + 1, 0, false];
        yield 'now, with no leeway' => [$now, 0, true];
    }


    #[DataProvider('issuedAtProvider')]
    public function testHoldsIssuedAtAgainstTheClock(int|float $iat, int $leeway, bool $accepted): void
    {
        $this->samplePayload['iat'] = $iat;

        if (!$accepted) {
            $this->assertStringContainsString(
                'is greater than current time',
                $this->constructionFailure(null, null, $leeway),
            );

            return;
        }

        $sut = $this->sut(null, null, $leeway);

        $this->assertSame($iat, $sut->getIssuedAtNumericDate());
        $this->assertSame((int)$iat, $sut->getIssuedAt());
    }


    /**
     * @return \Iterator<string, array{int|float, bool}>
     */
    public static function notBeforeProvider(): \Iterator
    {
        yield 'in the past' => [self::NOW - 10, true];
        yield 'as far ahead as the leeway allows' => [self::NOW + 60, true];
        yield 'half a second further' => [self::NOW + 60.5, false];
    }


    #[DataProvider('notBeforeProvider')]
    public function testHoldsNotBeforeAgainstTheClockWithItsFraction(int|float $nbf, bool $accepted): void
    {
        $this->samplePayload['nbf'] = $nbf;

        if (!$accepted) {
            $this->assertStringContainsString('Not Before claim', $this->constructionFailure());

            return;
        }

        $this->assertSame((int)$nbf, $this->sut()->getNotBefore());
    }


    /**
     * @return \Iterator<string, array{int|float, bool}>
     */
    public static function expirationTimeProvider(): \Iterator
    {
        // Whole seconds as integers, as Appendix D.1 has "exp".
        $now = (int)self::NOW;

        yield 'ahead' => [$now + 3600, true];
        yield 'passed by less than the leeway' => [$now - 59, true];
        yield 'passed by exactly the leeway' => [$now - 60, false];
        yield 'passed by more than the leeway' => [$now - 61, false];
        yield 'long passed' => [$now - 86400, false];
    }


    #[DataProvider('expirationTimeProvider')]
    public function testHoldsExpirationTimeAgainstTheClock(int|float $exp, bool $accepted): void
    {
        $this->samplePayload['exp'] = $exp;

        if (!$accepted) {
            $this->assertStringContainsString('is not after current time', $this->constructionFailure());

            return;
        }

        $this->assertSame((int)$exp, $this->sut()->getExpirationTime());
    }


    public function testHoldsTheTimestampsAgainstTheRealClock(): void
    {
        $this->samplePayload['iat'] = time();
        $this->samplePayload['exp'] = time() + 3600;

        $sut = $this->sut(null, null, 60, null);

        $this->assertSame($this->samplePayload['iat'], $sut->getIssuedAt());
        $this->assertSame($this->samplePayload['exp'], $sut->getExpirationTime());
    }


    public function testRefusesAnExpiredAttestationByTheRealClock(): void
    {
        $this->samplePayload['exp'] = time() - 3600;

        $this->expectException(JwsException::class);
        $this->expectExceptionMessage('Expiration Time claim');

        $this->sut(null, null, 60, null);
    }


    public function testRefusesAnAttestationFromTheFutureByTheRealClock(): void
    {
        $this->samplePayload['iat'] = time() + 3600;

        $this->expectException(JwsException::class);
        $this->expectExceptionMessage('Issued At claim');

        $this->sut(null, null, 60, null);
    }


    public function testHasTheAttestedKey(): void
    {
        $this->assertTrue($this->sut()->hasAttestedKey(self::JWK));
    }


    public function testHasTheAttestedKeyWhicheverOfSeveralItIs(): void
    {
        $this->samplePayload['attested_keys'] = [self::JWK, self::OTHER_JWK, self::ED25519_JWK];

        $sut = $this->sut();

        $this->assertTrue($sut->hasAttestedKey(self::JWK));
        $this->assertTrue($sut->hasAttestedKey(self::OTHER_JWK));
        $this->assertTrue($sut->hasAttestedKey(self::ED25519_JWK));
    }


    public function testHasNotAKeyThatIsNotAttested(): void
    {
        $sut = $this->sut();

        $this->assertFalse($sut->hasAttestedKey(self::OTHER_JWK));
        $this->assertFalse($sut->hasAttestedKey(self::ED25519_JWK));
    }


    public function testHasNotAKeyThatSharesOnlyAPartOfTheKeyMaterial(): void
    {
        $this->assertFalse($this->sut()->hasAttestedKey(['y' => self::OTHER_JWK['y']] + self::JWK));
        $this->assertFalse($this->sut()->hasAttestedKey(['x' => self::OTHER_JWK['x']] + self::JWK));
    }


    public function testMembersOtherThanTheKeyMaterialDoNotCount(): void
    {
        // RFC 7638 section 3.2.2: optional members are left out "so that their absence or presence in the JWK does
        // not alter the resulting value".
        $this->assertTrue(
            $this->sut()->hasAttestedKey(['kid' => 'key-1', 'use' => 'sig', 'alg' => 'ES256'] + self::JWK),
        );
    }


    public function testMembersOtherThanTheKeyMaterialOfTheAttestedKeyDoNotCountEither(): void
    {
        $this->samplePayload['attested_keys'] = [['kid' => 'key-1', 'use' => 'sig'] + self::JWK];

        $this->assertTrue($this->sut()->hasAttestedKey(self::JWK));
    }


    public function testTheOrderOfTheMembersDoesNotCount(): void
    {
        $this->assertTrue($this->sut()->hasAttestedKey(array_reverse(self::JWK, true)));
    }


    /**
     * @return \Iterator<string, array{array<mixed>}>
     */
    public static function malformedKeyProvider(): \Iterator
    {
        yield 'no key' => [[]];
        yield 'a list' => [[self::JWK]];
        yield 'a type only' => [['kty' => 'EC']];
        yield 'no type' => [array_diff_key(self::JWK, ['kty' => true])];
        yield 'a private key, whose public part is attested' => [self::JWK + ['d' => self::PRIVATE_MEMBER]];
        yield 'a symmetric key' => [['kty' => 'oct', 'k' => 'c2VjcmV0']];
        yield 'a key on a curve the library does not know' => [['crv' => 'secp256k1'] + self::JWK];
        yield 'a key without a coordinate' => [array_diff_key(self::JWK, ['y' => true])];
        yield 'a key with a coordinate that is not a string' => [['x' => 1] + self::JWK];
        yield 'a key with a coordinate of the wrong length' => [['x' => 'AAAA'] + self::JWK];
        yield 'a key with a member nobody defines' => [self::JWK + ['unknown' => 'member']];
    }


    /**
     * @param array<string,mixed> $key
     */
    #[DataProvider('malformedKeyProvider')]
    public function testHasNotAMalformedOrPrivateKeyAndDoesNotThrow(array $key): void
    {
        $this->assertFalse($this->sut()->hasAttestedKey($key));
    }
}
