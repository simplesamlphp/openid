<?php

declare(strict_types=1);

namespace SimpleSAML\Test\OpenID\Federation;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SimpleSAML\OpenID\Algorithms\SignatureAlgorithmEnum;
use SimpleSAML\OpenID\Exceptions\JwsException;
use SimpleSAML\OpenID\Exceptions\TrustChainException;
use SimpleSAML\OpenID\Federation;
use SimpleSAML\OpenID\Jwk;
use SimpleSAML\OpenID\Jwk\JwkDecorator;

/**
 * Trust Chains of signed Entity Statements given by another party, held to a Trust Anchor the caller knows.
 */
#[CoversNothing]
final class TrustChainForTrustAnchorTest extends TestCase
{
    private const LEAF = 'https://leaf.example.com/';

    private const TRUST_ANCHOR = 'https://ta.example.org/';


    /** @var array<string,\SimpleSAML\OpenID\Jwk\JwkDecorator> */
    private static array $keys = [];


    private function key(string $name): JwkDecorator
    {
        if (!isset(self::$keys[$name])) {
            openssl_pkey_export(openssl_pkey_new(['private_key_bits' => 2048]), $pem);
            self::$keys[$name] = (new Jwk())->jwkDecoratorFactory()->fromPkcs1Or8Key($pem, null, ['kid' => $name]);
        }

        return self::$keys[$name];
    }


    /**
     * @return array{keys: list<array<string,mixed>>}
     */
    private function jwks(string ...$names): array
    {
        return ['keys' => array_map(
            fn(string $name): array => $this->key($name)->jwk()->toPublic()->all(),
            array_values($names),
        )];
    }


    private function statement(string $issuer, string $subject, string $signingKey, string ...$subjectKeys): string
    {
        return (new Federation())->entityStatementFactory()->fromData(
            $this->key($signingKey),
            SignatureAlgorithmEnum::RS256,
            [
                'iss' => $issuer,
                'sub' => $subject,
                'iat' => time(),
                'exp' => time() + 3600,
                'jwks' => $this->jwks(...$subjectKeys),
                ...($issuer === self::LEAF && $subject === self::LEAF ?
                ['authority_hints' => [self::TRUST_ANCHOR]] :
                []),
            ],
            ['kid' => $signingKey],
        )->getToken();
    }


    /**
     * @return list<string>
     */
    private function tokens(string $trustAnchor, string $trustAnchorKey): array
    {
        return [
            $this->statement(self::LEAF, self::LEAF, 'leaf', 'leaf'),
            $this->statement($trustAnchor, self::LEAF, $trustAnchorKey, 'leaf'),
            $this->statement($trustAnchor, $trustAnchor, $trustAnchorKey, $trustAnchorKey),
        ];
    }


    public function testBuildsAChainWhichEndsInTheTrustAnchor(): void
    {
        $trustChain = (new Federation())->trustChainFactory()->fromTokensForTrustAnchor(
            self::TRUST_ANCHOR,
            $this->jwks('anchor'),
            ...$this->tokens(self::TRUST_ANCHOR, 'anchor'),
        );

        $this->assertSame(self::TRUST_ANCHOR, $trustChain->getResolvedTrustAnchor()->getIssuer());
        $this->assertSame(self::LEAF, $trustChain->getResolvedLeaf()->getIssuer());
    }


    public function testBuildsTheChainOfTheTrustAnchorItself(): void
    {
        $configuration = $this->statement(self::TRUST_ANCHOR, self::TRUST_ANCHOR, 'anchor', 'anchor');

        $trustChain = (new Federation())->trustChainFactory()
            ->fromTokensForTrustAnchor(self::TRUST_ANCHOR, $this->jwks('anchor'), $configuration);

        $this->assertSame([$configuration], $trustChain->jsonSerialize());
    }


    public function testRefusesTheMadeUpConfigurationOfTheTrustAnchorItself(): void
    {
        $this->expectException(JwsException::class);
        $this->expectExceptionMessage('Could not verify JWS signature');

        (new Federation())->trustChainFactory()->fromTokensForTrustAnchor(
            self::TRUST_ANCHOR,
            $this->jwks('anchor'),
            $this->statement(self::TRUST_ANCHOR, self::TRUST_ANCHOR, 'other', 'other'),
        );
    }


    /**
     * @return \Iterator<string, array{list<string>}> Entity Identifiers from the one directly above the leaf up to the
     * one directly below the Trust Anchor.
     */
    public static function loopProvider(): \Iterator
    {
        yield 'of an Intermediate' => [['https://a.example.com/', 'https://b.example.com/', 'https://a.example.com/']];
        yield 'of the leaf' => [['https://a.example.com/', self::LEAF]];
        yield 'of the Trust Anchor' => [['https://a.example.com/', self::TRUST_ANCHOR, 'https://b.example.com/']];
    }


    /**
     * @param list<string> $intermediates
     */
    #[DataProvider('loopProvider')]
    public function testRefusesAChainWithALoop(array $intermediates): void
    {
        $tokens = [$this->statement(self::LEAF, self::LEAF, 'anchor', 'anchor')];
        $subject = self::LEAF;
        // One key for all of them, so that every link verifies.
        foreach ([...$intermediates, self::TRUST_ANCHOR] as $issuer) {
            $tokens[] = $this->statement($issuer, $subject, 'anchor', 'anchor');
            $subject = $issuer;
        }

        $tokens[] = $this->statement(self::TRUST_ANCHOR, self::TRUST_ANCHOR, 'anchor', 'anchor');

        $this->expectException(TrustChainException::class);
        $this->expectExceptionMessage('loop');

        (new Federation())->trustChainFactory()
            ->fromTokensForTrustAnchor(self::TRUST_ANCHOR, $this->jwks('anchor'), ...$tokens);
    }


    public function testRefusesAChainMadeUpUnderTheTrustAnchorsName(): void
    {
        $tokens = $this->tokens(self::TRUST_ANCHOR, 'other');
        // Consistent in itself, so it builds as long as nobody says which Trust Anchor is trusted.
        $this->assertSame(3, (new Federation())->trustChainFactory()->fromTokens(...$tokens)->getResolvedLength());

        $this->expectException(JwsException::class);
        $this->expectExceptionMessage('Could not verify JWS signature');

        (new Federation())->trustChainFactory()
            ->fromTokensForTrustAnchor(self::TRUST_ANCHOR, $this->jwks('anchor'), ...$tokens);
    }


    public function testHoldsTheStatementOfTheTrustAnchorToTheKnownKeysToo(): void
    {
        $tokens = [
            $this->statement(self::LEAF, self::LEAF, 'leaf', 'leaf'),
            $this->statement(self::TRUST_ANCHOR, self::LEAF, 'new', 'leaf'),
            $this->statement(self::TRUST_ANCHOR, self::TRUST_ANCHOR, 'anchor', 'anchor', 'new'),
        ];
        $trustChainFactory = (new Federation())->trustChainFactory();

        // Both keys are known, as they should be while the Trust Anchor rolls them over.
        $this->assertSame($tokens, $trustChainFactory->fromTokensForTrustAnchor(
            self::TRUST_ANCHOR,
            $this->jwks('anchor', 'new'),
            ...$tokens,
        )->jsonSerialize());

        $this->expectException(JwsException::class);
        $this->expectExceptionMessage('Could not verify JWS signature');

        $trustChainFactory->fromTokensForTrustAnchor(self::TRUST_ANCHOR, $this->jwks('anchor'), ...$tokens);
    }


    public function testRefusesAChainIfNoKeyOfTheTrustAnchorIsKnown(): void
    {
        $this->expectException(JwsException::class);

        (new Federation())->trustChainFactory()->fromTokensForTrustAnchor(
            self::TRUST_ANCHOR,
            ['keys' => []],
            ...$this->tokens(self::TRUST_ANCHOR, 'anchor'),
        );
    }


    public function testRefusesAChainWhichEndsInAnotherTrustAnchor(): void
    {
        $this->expectException(TrustChainException::class);
        $this->expectExceptionMessage('ends in "https://other.example.org/", not in "https://ta.example.org/"');

        (new Federation())->trustChainFactory()->fromTokensForTrustAnchor(
            self::TRUST_ANCHOR,
            $this->jwks('anchor'),
            ...$this->tokens('https://other.example.org/', 'anchor'),
        );
    }
}
