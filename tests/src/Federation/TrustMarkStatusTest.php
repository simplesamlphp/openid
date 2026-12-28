<?php

declare(strict_types=1);

namespace SimpleSAML\Test\OpenID\Federation;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SimpleSAML\OpenID\Algorithms\SignatureAlgorithmEnum;
use SimpleSAML\OpenID\Exceptions\TrustMarkStatusException;
use SimpleSAML\OpenID\Federation;
use SimpleSAML\OpenID\Federation\EntityStatement;
use SimpleSAML\OpenID\Federation\TrustMark;
use SimpleSAML\OpenID\Federation\TrustMarkStatusResponseFetcher;
use SimpleSAML\OpenID\Federation\TrustMarkValidator;
use SimpleSAML\OpenID\Jwk;
use SimpleSAML\OpenID\Jwk\JwkDecorator;

/**
 * What a Trust Mark Status endpoint answers, held to the Trust Mark Issuer and the Trust Mark which was asked about.
 */
#[CoversNothing]
final class TrustMarkStatusTest extends TestCase
{
    private const ISSUER = 'https://issuer.example.org/';


    /** @var array<string,\SimpleSAML\OpenID\Jwk\JwkDecorator> */
    private static array $keys = [];


    private static function key(string $name): JwkDecorator
    {
        if (!isset(self::$keys[$name])) {
            openssl_pkey_export(openssl_pkey_new(['private_key_bits' => 2048]), $pem);
            self::$keys[$name] = (new Jwk())->jwkDecoratorFactory()->fromPkcs1Or8Key($pem, null, ['kid' => 'key']);
        }

        return self::$keys[$name];
    }


    private static function trustMark(string $subject): TrustMark
    {
        return (new Federation())->trustMarkFactory()->fromData(
            self::key('issuer'),
            SignatureAlgorithmEnum::RS256,
            ['iss' => self::ISSUER, 'sub' => $subject, 'iat' => 1735300000, 'trust_mark_type' => 'type'],
            ['kid' => 'key'],
        );
    }


    private function issuerConfiguration(): EntityStatement
    {
        return (new Federation())->entityStatementFactory()->fromData(
            self::key('issuer'),
            SignatureAlgorithmEnum::RS256,
            [
                'iss' => self::ISSUER,
                'sub' => self::ISSUER,
                'iat' => time(),
                'exp' => time() + 60,
                'jwks' => ['keys' => [self::key('issuer')->jwk()->toPublic()->all()]],
            ],
            ['kid' => 'key'],
        );
    }


    /**
     * @param array<non-empty-string,mixed> $claims
     */
    private function validate(array $claims, string $signingKey): void
    {
        $federation = new Federation();
        $trustMark = self::trustMark('https://leaf.example.org/');

        $trustMarkStatusResponseFetcher = $this->createMock(TrustMarkStatusResponseFetcher::class);
        $trustMarkStatusResponseFetcher->expects($this->once())->method('fromFederationTrustMarkStatusEndpoint')
            ->willReturn($federation->trustMarkStatusResponseFactory()->fromData(
                self::key($signingKey),
                SignatureAlgorithmEnum::RS256,
                [
                    'iss' => self::ISSUER,
                    'iat' => time(),
                    'trust_mark' => $trustMark->getToken(),
                    'status' => 'active',
                    ...$claims,
                ],
                ['kid' => 'key'],
            ));

        (new TrustMarkValidator(
            $federation->trustChainResolver(),
            $federation->trustMarkFactory(),
            $federation->trustMarkDelegationFactory(),
            $trustMarkStatusResponseFetcher,
            $federation->maxCacheDurationDecorator(),
        ))->validateUsingTrustMarkStatusEndpoint($trustMark, $this->issuerConfiguration());
    }


    public function testTakesTheStatusTheTrustMarkIssuerStates(): void
    {
        $this->validate([], 'issuer');
    }


    /**
     * @return \Iterator<string, array{array<non-empty-string,mixed>, string, string}>
     */
    public static function refusedResponseProvider(): \Iterator
    {
        yield 'signed with another key' => [[], 'other', 'Could not verify JWS signature'];
        yield 'issued by another Entity' => [
            ['iss' => 'https://leaf.example.org/'],
            'issuer',
            'it is issued by "https://leaf.example.org/", not by "https://issuer.example.org/"',
        ];
        yield 'about another Trust Mark' => [
            ['trust_mark' => self::trustMark('https://other.example.org/')->getToken()],
            'issuer',
            'it is about another Trust Mark',
        ];
    }


    /**
     * @param array<non-empty-string,mixed> $claims
     */
    #[DataProvider('refusedResponseProvider')]
    public function testRefusesAStatusTheTrustMarkIssuerDidNotState(
        array $claims,
        string $signingKey,
        string $message,
    ): void {
        $this->expectException(TrustMarkStatusException::class);
        $this->expectExceptionMessage('Trust Mark Status response is not valid: ' . $message);

        $this->validate($claims, $signingKey);
    }
}
