<?php

declare(strict_types=1);

namespace SimpleSAML\Test\OpenID\Federation;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SimpleSAML\OpenID\Algorithms\SignatureAlgorithmEnum;
use SimpleSAML\OpenID\Exceptions\JwsException;
use SimpleSAML\OpenID\Federation;
use SimpleSAML\OpenID\Jwk;
use SimpleSAML\OpenID\Jwk\JwkDecorator;
use SimpleSAML\OpenID\Jwks;
use SimpleSAML\OpenID\Jws\ParsedJws;

/**
 * The tokens which OpenID Federation 1.0 has verified with the key their "kid" header parameter names, and no other.
 */
#[CoversNothing]
final class NamedKeyTest extends TestCase
{
    /** @var array<string,\SimpleSAML\OpenID\Jwk\JwkDecorator> */
    private static array $keys = [];


    private function key(string $name): JwkDecorator
    {
        if (!isset(self::$keys[$name])) {
            openssl_pkey_export(openssl_pkey_new(['private_key_bits' => 2048]), $pem);
            self::$keys[$name] = (new Jwk())->jwkDecoratorFactory()->fromPkcs1Or8Key($pem);
        }

        return self::$keys[$name];
    }


    /**
     * @return array<string,mixed>
     */
    private function publicKey(string $name, ?string $keyId): array
    {
        return [...$this->key($name)->jwk()->toPublic()->all(), ...(is_null($keyId) ? [] : ['kid' => $keyId])];
    }


    /**
     * A token signed with the key "signing", which its header names "a".
     *
     * @param class-string<\SimpleSAML\OpenID\Jws\ParsedJws> $class
     */
    private function token(string $class): ParsedJws
    {
        $federation = new Federation();
        [$factory, $claims] = match ($class) {
            Federation\EntityStatement::class => [
                $federation->entityStatementFactory(),
                ['jwks' => ['keys' => [$this->publicKey('signing', 'a')]], 'exp' => time() + 60],
            ],
            Federation\TrustMark::class => [$federation->trustMarkFactory(), ['trust_mark_type' => 'type']],
            Federation\TrustMarkDelegation::class => [
                $federation->trustMarkDelegationFactory(),
                ['trust_mark_type' => 'type'],
            ],
            Federation\TrustMarkStatusResponse::class => [
                $federation->trustMarkStatusResponseFactory(),
                ['trust_mark' => 'token', 'status' => 'active'],
            ],
            Jwks\SignedJwks::class => [
                (new Jwks())->signedJwksFactory(),
                ['keys' => [$this->publicKey('other', 'published')]],
            ],
            default => throw new \LogicException('Not a token of this test: ' . $class),
        };

        return $factory->fromData(
            $this->key('signing'),
            SignatureAlgorithmEnum::RS256,
            ['iss' => 'https://a.example.org/', 'sub' => 'https://a.example.org/', 'iat' => time(), ...$claims],
            ['kid' => 'a'],
        );
    }


    /**
     * @return \Iterator<string, array{class-string<\SimpleSAML\OpenID\Jws\ParsedJws>}>
     */
    public static function tokenProvider(): \Iterator
    {
        yield 'Entity Statement' => [Federation\EntityStatement::class];
        yield 'Trust Mark' => [Federation\TrustMark::class];
        yield 'Trust Mark delegation' => [Federation\TrustMarkDelegation::class];
        yield 'Trust Mark status response' => [Federation\TrustMarkStatusResponse::class];
        yield 'signed JWKS' => [Jwks\SignedJwks::class];
    }


    /**
     * @param class-string<\SimpleSAML\OpenID\Jws\ParsedJws> $class
     */
    #[DataProvider('tokenProvider')]
    public function testVerifiesWithTheKeyWhichIsNamed(string $class): void
    {
        $token = $this->token($class);
        $this->assertInstanceOf($class, $token);

        $token->verifyWithKeySet(['keys' => [$this->publicKey('other', 'b'), $this->publicKey('signing', 'a')]]);
    }


    /**
     * @param class-string<\SimpleSAML\OpenID\Jws\ParsedJws> $class
     */
    #[DataProvider('tokenProvider')]
    public function testDoesNotVerifyWithAKeyWhichIsNotNamed(string $class): void
    {
        $token = $this->token($class);
        $refused = [
            'under another Key ID' => [$this->publicKey('signing', 'b')],
            'without a Key ID' => [$this->publicKey('signing', null)],
            'next to another one with the Key ID' => [$this->publicKey('other', 'a'), $this->publicKey('signing', 'b')],
            'as one of two with the Key ID' => [$this->publicKey('signing', 'a'), $this->publicKey('other', 'a')],
        ];

        foreach ($refused as $description => $keys) {
            try {
                // The key set for an Entity Statement can come from a superior, which has "kid" values of its own.
                $token instanceof Federation\EntityStatement ?
                $token->verifyWithKeyNamedInHeader(['keys' => $keys]) :
                $token->verifyWithKeySet(['keys' => $keys]);
                $this->fail('Verified with the key ' . $description . '.');
            } catch (JwsException $jwsException) {
                $this->assertStringStartsWith('Could not verify JWS signature', $jwsException->getMessage());
            }
        }
    }


    /**
     * The caller chose the key, and one of a certificate has no "kid".
     *
     * @param class-string<\SimpleSAML\OpenID\Jws\ParsedJws> $class
     */
    #[DataProvider('tokenProvider')]
    public function testVerifiesWithAGivenKeyWhateverItsKeyId(string $class): void
    {
        $token = $this->token($class);

        $token->verifyWithKey($this->publicKey('signing', null));
        $token->verifyWithKey($this->publicKey('signing', 'b'));

        $this->expectException(JwsException::class);
        $token->verifyWithKey($this->publicKey('other', 'a'));
    }


    public function testRefusesAnUnusableKeySet(): void
    {
        $key = $this->publicKey('signing', 'a');
        $unusable = [
            'no list' => 'none',
            'an object' => ['a' => $key],
            'with something else than a key' => [$key, 'key'],
        ];

        foreach ($unusable as $description => $keys) {
            try {
                $this->token(Federation\TrustMark::class)->verifyWithKeySet(['keys' => $keys]);
                $this->fail('Verified with a key set which is unusable: ' . $description . '.');
            } catch (JwsException $jwsException) {
                $this->assertStringContainsString('the JWKS has no list of keys', $jwsException->getMessage());
            }
        }

        $this->expectException(JwsException::class);
        $this->expectExceptionMessage('0 keys with the Key ID "a"');

        $this->token(Federation\TrustMark::class)->verifyWithKeySet(['keys' => []]);
    }


    /**
     * @param array<string,mixed> $jwk The key of the subject, as the issuer lists it.
     */
    private function statement(string $issuer, string $subject, string $signingKey, string $keyId, array $jwk): string
    {
        return (new Federation())->entityStatementFactory()->fromData(
            $this->key($signingKey),
            SignatureAlgorithmEnum::RS256,
            [
                'iss' => $issuer,
                'sub' => $subject,
                'iat' => time(),
                'exp' => time() + 60,
                'jwks' => ['keys' => [$jwk]],
            ],
            ['kid' => $keyId],
        )->getToken();
    }


    /**
     * OpenID Federation 1.0 section 3.2 has "kid" name a key in the Entity Configuration of the issuer, and section
     * 10.2 has a statement verify with a key in the next one.
     */
    public function testASuperiorCanListAKeyUnderAnotherKeyId(): void
    {
        $leaf = 'https://leaf.example.org/';
        $trustAnchor = 'https://ta.example.org/';
        $chain = (new Federation())->trustChainFactory()->fromTokens(
            $this->statement($leaf, $leaf, 'leaf', 'local', $this->publicKey('leaf', 'local')),
            $this->statement($trustAnchor, $leaf, 'anchor', 'anchor', $this->publicKey('leaf', 'registered')),
            $this->statement($trustAnchor, $trustAnchor, 'anchor', 'anchor', $this->publicKey('anchor', 'anchor')),
        );

        $this->assertSame($leaf, $chain->getResolvedLeaf()->getIssuer());
    }


    public function testTheStatementOfATrustAnchorNamesAKeyInItsConfiguration(): void
    {
        $leaf = 'https://leaf.example.org/';
        $trustAnchor = 'https://ta.example.org/';

        $this->expectException(JwsException::class);
        $this->expectExceptionMessage('0 keys with the Key ID "old"');

        (new Federation())->trustChainFactory()->fromTokens(
            $this->statement($leaf, $leaf, 'leaf', 'local', $this->publicKey('leaf', 'local')),
            $this->statement($trustAnchor, $leaf, 'anchor', 'old', $this->publicKey('leaf', 'local')),
            $this->statement($trustAnchor, $trustAnchor, 'anchor', 'anchor', $this->publicKey('anchor', 'anchor')),
        );
    }


    public function testAnEntityConfigurationNamesAKeyOfItsOwn(): void
    {
        $entity = 'https://entity.example.org/';
        $factory = (new Federation())->entityStatementFactory();
        $jwk = $this->publicKey('leaf', 'local');

        $factory->fromToken($this->statement($entity, $entity, 'leaf', 'local', $jwk))->verifyWithKeySet();

        $this->expectException(JwsException::class);
        $this->expectExceptionMessage('0 keys with the Key ID "other"');

        $factory->fromToken($this->statement($entity, $entity, 'leaf', 'other', $jwk))->verifyWithKeySet();
    }


    public function testRefusesASignedJwksWhichNamesNoKey(): void
    {
        $signedJwks = (new Jwks())->signedJwksFactory()->fromData(
            $this->key('signing'),
            SignatureAlgorithmEnum::RS256,
            [
                'iss' => 'https://a.example.org/',
                'sub' => 'https://a.example.org/',
                'keys' => [$this->publicKey('other', 'published')],
            ],
            [],
        );

        $this->expectException(JwsException::class);
        $this->expectExceptionMessage('No Key ID header parameter');

        $signedJwks->verifyWithKeySet(['keys' => [$this->publicKey('signing', 'a')]]);
    }
}
