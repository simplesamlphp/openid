<?php

declare(strict_types=1);

namespace SimpleSAML\Test\OpenID\OAuth2;

use DateInterval;
use Jose\Component\Signature\JWS;
use Jose\Component\Signature\Signature;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use SimpleSAML\OpenID\Algorithms\SignatureAlgorithmEnum;
use SimpleSAML\OpenID\Decorators\DateIntervalDecorator;
use SimpleSAML\OpenID\Exceptions\ClientAttestationException;
use SimpleSAML\OpenID\Exceptions\InvalidValueException;
use SimpleSAML\OpenID\Exceptions\JwsException;
use SimpleSAML\OpenID\Factories\ClaimFactory;
use SimpleSAML\OpenID\Helpers;
use SimpleSAML\OpenID\Jwks\Factories\JwksDecoratorFactory;
use SimpleSAML\OpenID\Jwks\JwksDecorator;
use SimpleSAML\OpenID\Jws\JwsDecorator;
use SimpleSAML\OpenID\Jws\JwsVerifierDecorator;
use SimpleSAML\OpenID\Jws\ParsedJws;
use SimpleSAML\OpenID\OAuth2\ClientAttestation;
use SimpleSAML\OpenID\OAuth2\ClientAttestationPop;
use SimpleSAML\OpenID\Serializers\JwsSerializerManagerDecorator;
use SimpleSAML\OpenID\Utils\ValueFormatter;

#[CoversClass(ClientAttestationPop::class)]
#[UsesClass(DateIntervalDecorator::class)]
#[UsesClass(Helpers::class)]
#[UsesClass(Helpers\Json::class)]
#[UsesClass(Helpers\Jwk::class)]
#[UsesClass(Helpers\MediaType::class)]
#[UsesClass(Helpers\Type::class)]
#[UsesClass(ParsedJws::class)]
#[UsesClass(SignatureAlgorithmEnum::class)]
#[UsesClass(ValueFormatter::class)]
final class ClientAttestationPopTest extends TestCase
{
    /**
     * The clock the PoPs are held against, unless a test says otherwise. A whole second, so that a fraction in a
     * claim is the only fraction in a comparison.
     */
    protected const NOW = 1_700_000_000.0;

    /**
     * The public key of the DPoP proof in RFC 9449 section 4.2, Figure 4, here the Client Instance Key.
     */
    protected const JWK = [
        'kty' => 'EC',
        'x' => 'l8tFrhx-34tV3hRICRDY9zCkDlpBhF42UQUfWVAWBFs',
        'y' => '9VE4jf_Ok_o64zbTTlcuNJajHmt6v9TDVrU0CdvGRDA',
        'crv' => 'P-256',
    ];

    protected const CLIENT_ID = 'https://client.example.org';

    protected const AUTHORIZATION_SERVER = 'https://as.example.com';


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

        // The client instance signs, with the key the attestation names; the key is not in the token.
        $this->sampleHeader = [
            'typ' => 'oauth-client-attestation-pop+jwt',
            'alg' => 'ES256',
        ];

        $this->samplePayload = [
            'iss' => self::CLIENT_ID,
            'aud' => self::AUTHORIZATION_SERVER,
            'jti' => 'd25d00819e82c76a',
            'iat' => (int)self::NOW - 5,
        ];
    }


    /**
     * A PoP held against a fixed clock, or against the real one when $now is null.
     *
     * @param ?array<string,mixed> $payload
     * @param ?array<string,mixed> $header
     */
    protected function sut(
        ?array $payload = null,
        ?array $header = null,
        int $leewaySeconds = 60,
        ?float $now = self::NOW,
        ?JwsVerifierDecorator $jwsVerifierDecorator = null,
        ?JwksDecoratorFactory $jwksDecoratorFactory = null,
    ): ClientAttestationPop {
        $payload ??= $this->samplePayload;
        $header ??= $this->sampleHeader;

        $this->jwsMock->method('getPayload')->willReturn(json_encode($payload));
        $this->signatureMock->method('getProtectedHeader')->willReturn($header);

        $arguments = [
            $this->jwsDecoratorMock,
            $jwsVerifierDecorator ?? $this->createStub(JwsVerifierDecorator::class),
            $jwksDecoratorFactory ?? $this->createStub(JwksDecoratorFactory::class),
            $this->createStub(JwsSerializerManagerDecorator::class),
            new DateIntervalDecorator(new DateInterval(sprintf('PT%dS', $leewaySeconds))),
            $this->helpers,
            $this->createStub(ClaimFactory::class),
        ];

        if (is_null($now)) {
            return new ClientAttestationPop(...$arguments);
        }

        return new class ($now, ...$arguments) extends ClientAttestationPop {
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

        $this->fail('The PoP was accepted.');
    }


    /**
     * The attestation the PoP is verified with: only what verifyWithClientAttestation() asks of it.
     *
     * @param array<string,mixed> $key
     */
    protected function attestationStub(string $subject = self::CLIENT_ID, array $key = self::JWK): ClientAttestation
    {
        $clientAttestation = $this->createStub(ClientAttestation::class);
        $clientAttestation->method('getSubject')->willReturn($subject);
        $clientAttestation->method('getConfirmationJsonWebKey')->willReturn($key);

        return $clientAttestation;
    }


    public function testCanCreateInstance(): void
    {
        $this->assertInstanceOf(ClientAttestationPop::class, $this->sut());
    }


    public function testCanGetTheRequiredHeaderAndClaims(): void
    {
        $sut = $this->sut();

        $this->assertSame('oauth-client-attestation-pop+jwt', $sut->getType());
        $this->assertSame('ES256', $sut->getAlgorithm());
        $this->assertSame(self::CLIENT_ID, $sut->getIssuer());
        $this->assertSame([self::AUTHORIZATION_SERVER], $sut->getAudience());
        $this->assertSame('d25d00819e82c76a', $sut->getJwtId());
        $this->assertSame((int)self::NOW - 5, $sut->getIssuedAt());
        $this->assertSame((int)self::NOW - 5, $sut->getIssuedAtNumericDate());
    }


    public function testTheOptionalClaimsAreNullWhenAbsent(): void
    {
        $sut = $this->sut();

        $this->assertNull($sut->getChallenge());
        $this->assertNull($sut->getExpirationTime());
        $this->assertNull($sut->getNotBefore());
    }


    public function testCanGetTheOptionalClaims(): void
    {
        $this->samplePayload['challenge'] = '5c1e1f4d-0b8e-4f0f-9c36-1f3a4e2d7b90';
        $this->samplePayload['exp'] = (int)self::NOW + 60;
        $this->samplePayload['nbf'] = (int)self::NOW - 10;

        $sut = $this->sut();

        $this->assertSame('5c1e1f4d-0b8e-4f0f-9c36-1f3a4e2d7b90', $sut->getChallenge());
        $this->assertSame((int)self::NOW + 60, $sut->getExpirationTime());
        $this->assertSame((int)self::NOW - 10, $sut->getNotBefore());
    }


    public function testKeepsTheFractionOfTheIssuedAt(): void
    {
        $this->samplePayload['iat'] = self::NOW - 0.25;

        $sut = $this->sut();

        $this->assertSame(self::NOW - 0.25, $sut->getIssuedAtNumericDate());
        $this->assertSame((int)self::NOW - 1, $sut->getIssuedAt());
    }


    public function testTheAudienceIsAlwaysAnArray(): void
    {
        $this->assertSame([self::AUTHORIZATION_SERVER], $this->sut()->getAudience());
    }


    public function testCanGetAnAudienceOfSeveral(): void
    {
        $this->samplePayload['aud'] = [self::AUTHORIZATION_SERVER, 'https://other.example.com'];

        $this->assertSame(
            [self::AUTHORIZATION_SERVER, 'https://other.example.com'],
            $this->sut()->getAudience(),
        );
    }


    /**
     * @return \Iterator<string, array{string|list<string>, string, bool}>
     */
    public static function audienceProvider(): \Iterator
    {
        yield 'a string, the same' => [self::AUTHORIZATION_SERVER, self::AUTHORIZATION_SERVER, true];
        yield 'a list holding it' => [
            ['https://other.example.com', self::AUTHORIZATION_SERVER],
            self::AUTHORIZATION_SERVER,
            true,
        ];
        yield 'a list of one' => [[self::AUTHORIZATION_SERVER], self::AUTHORIZATION_SERVER, true];
        yield 'a string, another' => [self::AUTHORIZATION_SERVER, 'https://other.example.com', false];
        yield 'a list not holding it' => [
            ['https://other.example.com', 'https://third.example.com'],
            self::AUTHORIZATION_SERVER,
            false,
        ];
        yield 'a string, with a trailing slash' => [
            self::AUTHORIZATION_SERVER,
            self::AUTHORIZATION_SERVER . '/',
            false,
        ];
        yield 'a string, in another case' => [self::AUTHORIZATION_SERVER, 'HTTPS://AS.EXAMPLE.COM', false];
        yield 'a string, that is a prefix' => [
            self::AUTHORIZATION_SERVER . '/path',
            self::AUTHORIZATION_SERVER,
            false,
        ];
        yield 'a string, that is a part' => [self::AUTHORIZATION_SERVER, 'as.example.com', false];
        yield 'the empty string, against a string' => [self::AUTHORIZATION_SERVER, '', false];
        yield 'the empty string, against a list' => [[self::AUTHORIZATION_SERVER, 'x'], '', false];
    }


    /**
     * @param string|list<string> $aud
     */
    #[DataProvider('audienceProvider')]
    public function testCanTellWhetherAnIssuerIsAnAudience(string|array $aud, string $issuer, bool $expected): void
    {
        $this->samplePayload['aud'] = $aud;

        $this->assertSame($expected, $this->sut()->hasAudience($issuer));
    }


    public function testAnEmptyIssuerIsNoAudience(): void
    {
        $this->assertFalse($this->sut()->hasAudience(''));
    }


    /**
     * @return \Iterator<string, array{string}>
     */
    public static function acceptedTypeProvider(): \Iterator
    {
        yield 'as registered' => ['oauth-client-attestation-pop+jwt'];
        yield 'upper case' => ['OAUTH-CLIENT-ATTESTATION-POP+JWT'];
        yield 'full media type' => ['application/oauth-client-attestation-pop+jwt'];
        yield 'full media type, mixed case' => ['Application/OAuth-Client-Attestation-PoP+JWT'];
    }


    #[DataProvider('acceptedTypeProvider')]
    public function testAcceptsEitherSpellingOfTheType(string $typ): void
    {
        $this->sampleHeader['typ'] = $typ;

        $this->assertSame($typ, $this->sut()->getType());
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
     * @return \Iterator<string, array{array<string,mixed>, string}>
     */
    public static function invalidHeaderProvider(): \Iterator
    {
        yield 'no type' => [['typ' => null], 'No Type header claim found.'];
        yield 'type of a plain JWT' => [['typ' => 'JWT'], 'Invalid Type header claim ("JWT")'];
        yield 'type of a DPoP proof' => [['typ' => 'dpop+jwt'], 'Invalid Type header claim ("dpop+jwt")'];
        yield 'type of the attestation' => [
            ['typ' => 'oauth-client-attestation+jwt'],
            'Invalid Type header claim ("oauth-client-attestation+jwt")',
        ];
        yield 'type with a parameter' => [
            ['typ' => 'oauth-client-attestation-pop+jwt;v=1'],
            'Invalid Type header claim',
        ];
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
     * @return \Iterator<string, array{string}>
     */
    public static function optionalClaimProvider(): \Iterator
    {
        yield 'exp' => ['exp'];
        yield 'nbf' => ['nbf'];
        yield 'challenge' => ['challenge'];
    }


    #[DataProvider('optionalClaimProvider')]
    public function testAnOptionalClaimIsOptionalByBeingAbsentNotNull(string $claim): void
    {
        $this->samplePayload[$claim] = null;

        $this->assertStringContainsString(
            sprintf('Claim %s is present and null', $claim),
            $this->constructionFailure(),
        );
    }


    public function testReportsEveryNullOptionalClaimAtOnce(): void
    {
        foreach (['exp', 'nbf', 'challenge'] as $claim) {
            $this->samplePayload[$claim] = null;
        }

        $message = $this->constructionFailure();

        foreach (['exp', 'nbf', 'challenge'] as $claim) {
            $this->assertStringContainsString(sprintf('Claim %s is present and null', $claim), $message);
        }
    }


    /**
     * @return \Iterator<string, array{array<string,mixed>, string}>
     */
    public static function invalidPayloadProvider(): \Iterator
    {
        yield 'no Issuer' => [['iss' => null], 'No Issuer claim found.'];
        yield 'Issuer that is not a string' => [['iss' => 12345], 'Value is not a string'];
        yield 'empty Issuer' => [['iss' => ''], 'Empty string value encountered'];
        yield 'no Audience' => [['aud' => null], 'No Audience claim found.'];
        yield 'empty Audience' => [['aud' => ''], 'Empty string value encountered'];
        yield 'empty Audience list' => [['aud' => []], 'Empty list encountered'];
        yield 'Audience that is a number' => [['aud' => 42], 'Value is not a list'];
        yield 'Audience that is a boolean' => [['aud' => true], 'Value is not a list'];
        yield 'Audience that is an object' => [
            ['aud' => ['as' => 'https://as.example.com']],
            'Claim aud is a JSON object',
        ];
        yield 'Audience that is an object like a list' => [
            ['aud' => (object)['https://as.example.com']],
            'Claim aud is a JSON object',
        ];
        yield 'Audience list holding a list' => [['aud' => [['https://as.example.com']]], 'Value is not a string'];
        yield 'Audience list holding numbers' => [['aud' => [42, true]], 'Value is not a string'];
        yield 'Audience list holding an empty string' => [
            ['aud' => ['https://as.example.com', '']],
            'Empty string value encountered',
        ];
        yield 'no JWT ID' => [['jti' => null], 'No JWT ID claim found.'];
        yield 'JWT ID that is not a string' => [['jti' => 12345], 'Value is not a string'];
        yield 'empty JWT ID' => [['jti' => ''], 'Empty string value encountered'];
        yield 'no Issued At' => [['iat' => null], 'No Issued At claim found.'];
        yield 'Issued At as a numeric string' => [['iat' => '1699999995'], 'Value is not a number'];
        yield 'Issued At beyond the NumericDate range' => [['iat' => 1e100], 'not a usable NumericDate'];
        yield 'Not Before as a numeric string' => [['nbf' => '1699999995'], 'Value is not a number'];
        yield 'Expiration Time as a numeric string' => [['exp' => '1700000030'], 'Value is not a number'];
        yield 'challenge that is not a string' => [['challenge' => 1], 'Value is not a string'];
        yield 'empty challenge' => [['challenge' => ''], 'Empty string value encountered'];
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
        unset($this->samplePayload['jti'], $this->samplePayload['aud']);
        $this->samplePayload['iat'] = (int)self::NOW + 3600;
        $this->samplePayload['exp'] = (int)self::NOW - 3600;

        $message = $this->constructionFailure();

        $this->assertStringContainsString('Invalid Type header claim', $message);
        $this->assertStringContainsString('No Audience claim found.', $message);
        $this->assertStringContainsString('No JWT ID claim found.', $message);
        $this->assertStringContainsString('Issued At claim', $message);
        $this->assertStringContainsString('Expiration Time claim', $message);
    }


    public function testTheFailuresAreClientAttestationExceptions(): void
    {
        unset($this->samplePayload['jti']);

        $this->assertStringContainsString(
            ClientAttestationException::class . ': No JWT ID claim found.',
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
        yield 'with a fraction' => [self::NOW - 0.25, 60, true];
        yield 'as far ahead as the leeway allows' => [$now + 60, 60, true];
        yield 'half a second further, which a truncation would let through' => [self::NOW + 60.5, 60, false];
        yield 'a second further' => [$now + 61, 60, false];
        yield 'ahead, with no leeway' => [self::NOW + 0.5, 0, false];
        yield 'now, with no leeway' => [$now, 0, true];
    }


    #[DataProvider('issuedAtProvider')]
    public function testHoldsIssuedAtAgainstTheClockWithItsFraction(int|float $iat, int $leeway, bool $accepted): void
    {
        $this->samplePayload['iat'] = $iat;

        if (!$accepted) {
            $this->assertStringContainsString(
                'Issued At claim',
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
        yield 'ahead' => [self::NOW + 30, true];
        yield 'passed by less than the leeway' => [self::NOW - 59.5, true];
        yield 'passed by exactly the leeway' => [self::NOW - 60, false];
        yield 'passed by the leeway and a fraction' => [self::NOW - 60.25, false];
    }


    /**
     * Section 5.2 no longer lists "exp", but RFC 7519 lets any JWT carry one, and one that has passed is refused.
     */
    #[DataProvider('expirationTimeProvider')]
    public function testHoldsExpirationTimeAgainstTheClockWithItsFraction(int|float $exp, bool $accepted): void
    {
        $this->samplePayload['exp'] = $exp;

        if (!$accepted) {
            $this->assertStringContainsString('Expiration Time claim', $this->constructionFailure());

            return;
        }

        $this->assertSame((int)$exp, $this->sut()->getExpirationTime());
    }


    public function testHoldsTheTimestampsAgainstTheRealClock(): void
    {
        $this->samplePayload['iat'] = time();

        $this->assertSame($this->samplePayload['iat'], $this->sut(null, null, 60, null)->getIssuedAt());
    }


    public function testRefusesAPopFromTheFutureByTheRealClock(): void
    {
        $this->samplePayload['iat'] = time() + 3600;

        $this->expectException(JwsException::class);
        $this->expectExceptionMessage('Issued At claim');

        $this->sut(null, null, 60, null);
    }


    public function testVerifiesTheSignatureWithTheKeyOfTheAttestation(): void
    {
        $jwksDecorator = $this->createStub(JwksDecorator::class);

        $jwksDecoratorFactory = $this->createMock(JwksDecoratorFactory::class);
        $jwksDecoratorFactory->expects($this->once())
            ->method('fromKeySetData')
            ->with(['keys' => [self::JWK]])
            ->willReturn($jwksDecorator);

        $jwsVerifierDecorator = $this->createMock(JwsVerifierDecorator::class);
        $jwsVerifierDecorator->expects($this->once())
            ->method('verifyWithKeySet')
            ->with($this->jwsDecoratorMock, $jwksDecorator, 0)
            ->willReturn(true);

        $sut = $this->sut(null, null, 60, self::NOW, $jwsVerifierDecorator, $jwksDecoratorFactory);

        $sut->verifyWithClientAttestation($this->attestationStub());
    }


    public function testRefusesAPopOfAnotherClientThanTheAttestationsBeforeVerifying(): void
    {
        $jwsVerifierDecorator = $this->createMock(JwsVerifierDecorator::class);
        $jwsVerifierDecorator->expects($this->never())->method('verifyWithKeySet');

        $sut = $this->sut(null, null, 60, self::NOW, $jwsVerifierDecorator);

        $this->expectException(ClientAttestationException::class);
        $this->expectExceptionMessage(
            'The Issuer claim of the PoP is not the Subject claim of the Client Attestation.',
        );

        $sut->verifyWithClientAttestation($this->attestationStub('https://other-client.example.org'));
    }


    /**
     * @return \Iterator<string, array{string}>
     */
    public static function subjectNotTheIssuerProvider(): \Iterator
    {
        yield 'another client' => ['https://other-client.example.org'];
        yield 'in another case' => ['HTTPS://CLIENT.EXAMPLE.ORG'];
        yield 'with a trailing slash' => [self::CLIENT_ID . '/'];
        yield 'a prefix' => ['https://client.example'];
    }


    #[DataProvider('subjectNotTheIssuerProvider')]
    public function testComparesTheIssuerWithTheSubjectExactly(string $subject): void
    {
        $sut = $this->sut();

        $this->expectException(ClientAttestationException::class);
        $this->expectExceptionMessage('is not the Subject claim');

        $sut->verifyWithClientAttestation($this->attestationStub($subject));
    }


    /**
     * @return \Iterator<string, array{string}>
     */
    public static function algorithmTheKeyDoesNotFitProvider(): \Iterator
    {
        yield 'RSA algorithm, EC key' => ['RS256'];
        yield 'RSA-PSS algorithm, EC key' => ['PS256'];
        yield 'another curve' => ['ES384'];
        yield 'EdDSA algorithm, EC key' => ['EdDSA'];
    }


    #[DataProvider('algorithmTheKeyDoesNotFitProvider')]
    public function testRefusesAKeyThePopsAlgorithmCanNotBeUsedWith(string $alg): void
    {
        $this->sampleHeader['alg'] = $alg;

        $jwsVerifierDecorator = $this->createMock(JwsVerifierDecorator::class);
        $jwsVerifierDecorator->expects($this->never())->method('verifyWithKeySet');

        $sut = $this->sut(null, null, 60, self::NOW, $jwsVerifierDecorator);

        $this->expectException(ClientAttestationException::class);
        $this->expectExceptionMessage(
            sprintf(
                'Could not verify the Client Attestation PoP with the Client Instance Key: ' .
                'JWK is not a key algorithm %s can be used with (cnf).',
                $alg,
            ),
        );

        $sut->verifyWithClientAttestation($this->attestationStub());
    }


    public function testRefusesASignatureTheClientInstanceKeyDoesNotVerify(): void
    {
        $jwsVerifierDecorator = $this->createStub(JwsVerifierDecorator::class);
        $jwsVerifierDecorator->method('verifyWithKeySet')->willReturn(false);

        $sut = $this->sut(null, null, 60, self::NOW, $jwsVerifierDecorator);

        try {
            $sut->verifyWithClientAttestation($this->attestationStub());
            $this->fail('The signature was accepted.');
        } catch (ClientAttestationException $clientAttestationException) {
            $this->assertSame(
                'Could not verify the Client Attestation PoP with the Client Instance Key: ' .
                'Could not verify JWS signature.',
                $clientAttestationException->getMessage(),
            );
            $this->assertInstanceOf(JwsException::class, $clientAttestationException->getPrevious());
        }
    }


    public function testAFailureToReadTheKeyIsAFailedVerification(): void
    {
        $jwksDecoratorFactory = $this->createStub(JwksDecoratorFactory::class);
        $jwksDecoratorFactory->method('fromKeySetData')->willThrowException(new RuntimeException('unusable key'));

        $sut = $this->sut(null, null, 60, self::NOW, null, $jwksDecoratorFactory);

        $this->expectException(ClientAttestationException::class);
        $this->expectExceptionMessage(
            'Could not verify the Client Attestation PoP with the Client Instance Key: "unusable key"',
        );

        $sut->verifyWithClientAttestation($this->attestationStub());
    }


    public function testAFailureOfTheAttestationIsPassedOnAsItIs(): void
    {
        $failure = new ClientAttestationException('No Confirmation claim found.');

        $clientAttestation = $this->createStub(ClientAttestation::class);
        $clientAttestation->method('getSubject')->willReturn(self::CLIENT_ID);
        $clientAttestation->method('getConfirmationJsonWebKey')->willThrowException($failure);

        $sut = $this->sut();

        try {
            $sut->verifyWithClientAttestation($clientAttestation);
            $this->fail('The PoP was verified.');
        } catch (ClientAttestationException $clientAttestationException) {
            $this->assertSame($failure, $clientAttestationException);
        }
    }


    public function testAnotherFailureOfTheAttestationIsWrapped(): void
    {
        $failure = new InvalidValueException('JWK is not a JSON object (cnf).', 7);

        $clientAttestation = $this->createStub(ClientAttestation::class);
        $clientAttestation->method('getSubject')->willReturn(self::CLIENT_ID);
        $clientAttestation->method('getConfirmationJsonWebKey')->willThrowException($failure);

        $sut = $this->sut();

        try {
            $sut->verifyWithClientAttestation($clientAttestation);
            $this->fail('The PoP was verified.');
        } catch (ClientAttestationException $clientAttestationException) {
            $this->assertSame(
                'Could not verify the Client Attestation PoP with the Client Instance Key: ' .
                'JWK is not a JSON object (cnf).',
                $clientAttestationException->getMessage(),
            );
            $this->assertSame(7, $clientAttestationException->getCode());
            $this->assertSame($failure, $clientAttestationException->getPrevious());
        }
    }
}
