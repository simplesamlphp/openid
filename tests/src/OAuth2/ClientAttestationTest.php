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
use ReflectionProperty;
use SimpleSAML\OpenID\Algorithms\SignatureAlgorithmEnum;
use SimpleSAML\OpenID\Decorators\DateIntervalDecorator;
use SimpleSAML\OpenID\Exceptions\ClientAttestationException;
use SimpleSAML\OpenID\Exceptions\InvalidValueException;
use SimpleSAML\OpenID\Exceptions\JwsException;
use SimpleSAML\OpenID\Factories\ClaimFactory;
use SimpleSAML\OpenID\Helpers;
use SimpleSAML\OpenID\Jwks\Factories\JwksDecoratorFactory;
use SimpleSAML\OpenID\Jws\JwsDecorator;
use SimpleSAML\OpenID\Jws\JwsVerifierDecorator;
use SimpleSAML\OpenID\Jws\ParsedJws;
use SimpleSAML\OpenID\OAuth2\ClientAttestation;
use SimpleSAML\OpenID\Serializers\JwsSerializerManagerDecorator;
use SimpleSAML\OpenID\Utils\ValueFormatter;

#[CoversClass(ClientAttestation::class)]
#[UsesClass(DateIntervalDecorator::class)]
#[UsesClass(Helpers::class)]
#[UsesClass(Helpers\Json::class)]
#[UsesClass(Helpers\Jwk::class)]
#[UsesClass(Helpers\MediaType::class)]
#[UsesClass(Helpers\Type::class)]
#[UsesClass(ParsedJws::class)]
#[UsesClass(SignatureAlgorithmEnum::class)]
#[UsesClass(ValueFormatter::class)]
final class ClientAttestationTest extends TestCase
{
    /**
     * The clock the attestations are held against, unless a test says otherwise. A whole second, so that a fraction
     * in a claim is the only fraction in a comparison.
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

    /**
     * The "jkt" RFC 9449 section 6.1 gives for that key.
     */
    protected const JWK_THUMBPRINT = '0ZcOCORZNYy-DWpqq30jZyJGHTN0d2HglBV3uiguA4I';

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

        // The attester signs; the header names its algorithm and key, the key it signs with is not in the token.
        $this->sampleHeader = [
            'typ' => 'oauth-client-attestation+jwt',
            'alg' => 'ES256',
            'kid' => 'attester-key-1',
        ];

        $this->samplePayload = [
            'iss' => 'https://attester.example.com',
            'sub' => 'https://client.example.org',
            'exp' => (int)self::NOW + 3600,
            'cnf' => ['jwk' => self::JWK],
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
    ): ClientAttestation {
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
            return new ClientAttestation(...$arguments);
        }

        return new class ($now, ...$arguments) extends ClientAttestation {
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
        $this->assertInstanceOf(ClientAttestation::class, $this->sut());
    }


    public function testCanGetTheRequiredHeaderAndClaims(): void
    {
        $sut = $this->sut();

        $this->assertSame('oauth-client-attestation+jwt', $sut->getType());
        $this->assertSame('ES256', $sut->getAlgorithm());
        $this->assertSame('https://attester.example.com', $sut->getIssuer());
        $this->assertSame('https://client.example.org', $sut->getSubject());
        $this->assertSame((int)self::NOW + 3600, $sut->getExpirationTime());
        $this->assertSame((int)self::NOW + 3600, $sut->getExpirationTimeNumericDate());
        $this->assertSame(self::JWK, $sut->getConfirmationJsonWebKey());
        $this->assertSame(self::JWK_THUMBPRINT, $sut->getConfirmationJwkThumbprint());
    }


    public function testTheOptionalClaimsAreNullWhenAbsent(): void
    {
        $sut = $this->sut();

        $this->assertNull($sut->getIssuedAt());
        $this->assertNull($sut->getNotBefore());
        $this->assertNull($sut->getX509CertificateChain());
    }


    public function testCanGetTheOptionalClaims(): void
    {
        $this->samplePayload['iat'] = (int)self::NOW - 5;
        $this->samplePayload['nbf'] = (int)self::NOW - 10;
        $this->sampleHeader['x5c'] = self::X5C;

        $sut = $this->sut();

        $this->assertSame((int)self::NOW - 5, $sut->getIssuedAt());
        $this->assertSame((int)self::NOW - 10, $sut->getNotBefore());
        $this->assertSame(self::X5C, $sut->getX509CertificateChain());
    }


    public function testKeepsTheFractionOfTheExpirationTime(): void
    {
        $this->samplePayload['exp'] = self::NOW + 3600.5;

        $sut = $this->sut();

        $this->assertSame(self::NOW + 3600.5, $sut->getExpirationTimeNumericDate());
        $this->assertSame((int)self::NOW + 3600, $sut->getExpirationTime());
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
        yield 'as registered' => ['oauth-client-attestation+jwt'];
        yield 'upper case' => ['OAUTH-CLIENT-ATTESTATION+JWT'];
        yield 'full media type' => ['application/oauth-client-attestation+jwt'];
        yield 'full media type, mixed case' => ['Application/OAuth-Client-Attestation+JWT'];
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
        yield 'type of the PoP' => [
            ['typ' => 'oauth-client-attestation-pop+jwt'],
            'Invalid Type header claim ("oauth-client-attestation-pop+jwt")',
        ];
        yield 'type with a parameter' => [
            ['typ' => 'oauth-client-attestation+jwt;v=1'],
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
     * @return \Iterator<string, array{string, bool}>
     */
    public static function nullOptionalClaimProvider(): \Iterator
    {
        yield 'iat' => ['iat', false];
        yield 'nbf' => ['nbf', false];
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
        $this->samplePayload['iat'] = null;
        $this->samplePayload['nbf'] = null;
        $this->sampleHeader['x5c'] = null;

        $message = $this->constructionFailure();

        foreach (['iat', 'nbf', 'x5c'] as $claim) {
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
        yield 'no Issuer' => [['iss' => null], 'No Issuer claim found.'];
        yield 'Issuer that is not a string' => [['iss' => 12345], 'Value is not a string'];
        yield 'empty Issuer' => [['iss' => ''], 'Empty string value encountered'];
        yield 'no Subject' => [['sub' => null], 'No Subject claim found.'];
        yield 'Subject that is not a string' => [['sub' => ['client']], 'Value is not a string'];
        yield 'empty Subject' => [['sub' => ''], 'Empty string value encountered'];
        yield 'no Expiration Time' => [['exp' => null], 'No Expiration Time claim found.'];
        yield 'Expiration Time as a numeric string' => [['exp' => '1700003600'], 'Value is not a number'];
        yield 'Expiration Time beyond the NumericDate range' => [['exp' => 1e100], 'not a usable NumericDate'];
        yield 'Issued At as a numeric string' => [['iat' => '1699999995'], 'Value is not a number'];
        yield 'Not Before as a numeric string' => [['nbf' => '1699999995'], 'Value is not a number'];
        yield 'no Confirmation' => [['cnf' => null], 'No Confirmation claim found.'];
        yield 'Confirmation that is a string' => [['cnf' => 'jwk'], 'Confirmation claim is not a JSON object.'];
        yield 'Confirmation that is a list' => [
            ['cnf' => [self::JWK]],
            'Confirmation claim is not a JSON object.',
        ];
        yield 'Confirmation that is empty' => [['cnf' => []], 'Confirmation claim is not a JSON object.'];
        yield 'Confirmation without a JWK' => [
            ['cnf' => ['jkt' => self::JWK_THUMBPRINT]],
            'Confirmation claim has no JWK member.',
        ];
        yield 'Confirmation with a null JWK' => [['cnf' => ['jwk' => null]], 'Confirmation claim has no JWK member.'];
        yield 'JWK that is not an object' => [
            ['cnf' => ['jwk' => 'eyJrdHkiOiJFQyJ9']],
            'JWK is not a JSON object (cnf)',
        ];
        yield 'JWK that is a list' => [['cnf' => ['jwk' => [self::JWK]]], 'JWK is not a JSON object (cnf)'];
        yield 'private EC key' => [
            ['cnf' => ['jwk' => self::JWK + ['d' => 'jpsQnnGQmL-YBIffH1136cspYG6-0iY7X1fCE9-E9LI']]],
            'not part of a public EC key (cnf)',
        ];
        yield 'private RSA key' => [
            ['cnf' => ['jwk' => ['kty' => 'RSA', 'n' => 'AQAB', 'e' => 'AQAB', 'd' => 'AQAB', 'p' => 'AQAB']]],
            'not part of a public RSA key (cnf)',
        ];
        yield 'symmetric key' => [
            ['cnf' => ['jwk' => ['kty' => 'oct', 'k' => 'c2VjcmV0']]],
            'not of an asymmetric key type',
        ];
        yield 'key without a type' => [
            ['cnf' => ['jwk' => array_diff_key(self::JWK, ['kty' => true])]],
            'not of an asymmetric key type',
        ];
        yield 'key on a curve the library does not know' => [
            ['cnf' => ['jwk' => ['crv' => 'secp256k1'] + self::JWK]],
            'not on a curve this library knows',
        ];
        yield 'key without a coordinate' => [
            ['cnf' => ['jwk' => array_diff_key(self::JWK, ['y' => true])]],
            'JWK has no y member',
        ];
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


    public function testAcceptsOtherMembersOfTheConfirmationClaim(): void
    {
        // Section 5.1 asks for the "jwk" member; what else "cnf" carries is not looked at.
        $this->samplePayload['cnf'] = ['jkt' => self::JWK_THUMBPRINT, 'jwk' => self::JWK];

        $this->assertSame(self::JWK, $this->sut()->getConfirmationJsonWebKey());
    }


    public function testReportsEveryFailureAtOnce(): void
    {
        $this->sampleHeader['typ'] = 'JWT';
        unset($this->samplePayload['sub'], $this->samplePayload['cnf']);
        $this->samplePayload['exp'] = (int)self::NOW - 3600;

        $message = $this->constructionFailure();

        $this->assertStringContainsString('Invalid Type header claim', $message);
        $this->assertStringContainsString('No Subject claim found.', $message);
        $this->assertStringContainsString('No Confirmation claim found.', $message);
        $this->assertStringContainsString('Expiration Time claim', $message);
    }


    public function testTheFailuresAreClientAttestationExceptions(): void
    {
        unset($this->samplePayload['iss']);

        try {
            $this->sut();
            $this->fail('The attestation was accepted.');
        } catch (JwsException $jwsException) {
            $this->assertStringContainsString(
                ClientAttestationException::class . ': No Issuer claim found.',
                $jwsException->getMessage(),
            );
        }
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
        yield 'ahead' => [self::NOW + 3600, true];
        yield 'passed by less than the leeway' => [self::NOW - 59.5, true];
        yield 'passed by exactly the leeway' => [self::NOW - 60, false];
        yield 'passed by the leeway and a fraction' => [self::NOW - 60.25, false];
        yield 'long passed' => [self::NOW - 86400, false];
    }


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


    public function testTheThumbprintTakesOnlyTheRequiredMembers(): void
    {
        // RFC 7638 section 3.2.2: optional members are left out "so that their absence or presence in the JWK does
        // not alter the resulting value".
        $this->samplePayload['cnf'] = ['jwk' => ['kid' => 'key-1', 'use' => 'sig', 'alg' => 'ES256'] + self::JWK];

        $this->assertSame(self::JWK_THUMBPRINT, $this->sut()->getConfirmationJwkThumbprint());
    }


    public function testTheThumbprintDoesNotDependOnTheOrderOfTheMembers(): void
    {
        $this->samplePayload['cnf'] = ['jwk' => array_reverse(self::JWK, true)];

        $this->assertSame(self::JWK_THUMBPRINT, $this->sut()->getConfirmationJwkThumbprint());
    }


    public function testAFailureToComputeTheThumbprintIsAClientAttestationException(): void
    {
        $sut = $this->sut();

        // The constructor refuses such a payload, so it is put in place afterwards, as a payload that changed
        // under the object would be.
        (new ReflectionProperty(ParsedJws::class, 'payload'))->setValue($sut, ['cnf' => ['jwk' => 'not a key']]);

        try {
            $sut->getConfirmationJwkThumbprint();
            $this->fail('A thumbprint was computed.');
        } catch (ClientAttestationException $clientAttestationException) {
            $this->assertSame(
                'Unable to compute the thumbprint of the Client Instance Key.',
                $clientAttestationException->getMessage(),
            );
            $this->assertInstanceOf(InvalidValueException::class, $clientAttestationException->getPrevious());
        }
    }
}
