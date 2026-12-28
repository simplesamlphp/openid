<?php

declare(strict_types=1);

namespace SimpleSAML\Test\OpenID\Did;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use SimpleSAML\OpenID\Codebooks\PublicKeyUseEnum;
use SimpleSAML\OpenID\Did\DidJwkResolver;
use SimpleSAML\OpenID\Did\PublicJwkValidator;
use SimpleSAML\OpenID\Exceptions\DidException;
use SimpleSAML\OpenID\Helpers;
use SimpleSAML\OpenID\Utils\ValueFormatter;

#[CoversClass(DidJwkResolver::class)]
#[UsesClass(Helpers::class)]
#[UsesClass(Helpers\Base64Url::class)]
#[UsesClass(Helpers\Json::class)]
#[UsesClass(DidException::class)]
#[UsesClass(PublicJwkValidator::class)]
#[UsesClass(ValueFormatter::class)]
final class DidJwkResolverTest extends TestCase
{
    protected DidJwkResolver $resolver;


    protected function setUp(): void
    {
        $this->resolver = new DidJwkResolver(new Helpers());
    }


    public function testExtractJwkFromDidJwkSucceeds(): void
    {
        // phpcs:ignore
        $didJwk = 'did:jwk:eyJrdHkiOiJPS1AiLCJjcnYiOiJFZDI1NTE5IiwieCI6IjExLU9fSjZfSzhfbXUyXzVfSzhfbXUyXzVfSzhfbXUyXzUifQ';
        $expectedJwk = [
            'kty' => 'OKP',
            'crv' => 'Ed25519',
            'x' => '11-O_J6_K8_mu2_5_K8_mu2_5_K8_mu2_5',
        ];

        $jwk = $this->resolver->extractJwkFromDidJwk($didJwk);
        $this->assertSame($expectedJwk, $jwk);
    }


    public function testExtractJwkFromDidJwkThrowsExceptionOnInvalidPrefix(): void
    {
        $this->expectException(DidException::class);
        $this->expectExceptionMessage('Invalid did:jwk format. Must start with "did:jwk:"');

        $this->resolver->extractJwkFromDidJwk('did:key:abc');
    }


    /**
     * The value arrives in a proof key identifier chosen by whoever is being authenticated, and both
     * decodes allocate in proportion to its length, so it is refused before either of them runs.
     */
    public function testExtractJwkFromDidJwkThrowsForAnOverLongEncodedValue(): void
    {
        $this->expectException(DidException::class);
        $this->expectExceptionMessage('longer than the 4096 characters');

        $this->resolver->extractJwkFromDidJwk(
            DidJwkResolver::PREFIX . str_repeat('A', DidJwkResolver::MAX_ENCODED_JWK_LENGTH + 1),
        );
    }


    public function testExtractJwkFromDidJwkAcceptsTheLongestPermittedValue(): void
    {
        // Long enough to be refused by the JSON decode rather than by the length bound.
        $this->expectException(DidException::class);
        $this->expectExceptionMessage('Error processing did:jwk:');

        $this->resolver->extractJwkFromDidJwk(
            DidJwkResolver::PREFIX . str_repeat('A', DidJwkResolver::MAX_ENCODED_JWK_LENGTH),
        );
    }


    public function testExtractJwkFromDidJwkThrowsExceptionOnInvalidBase64(): void
    {
        $this->expectException(DidException::class);
        $this->expectExceptionMessage('Error processing did:jwk:');

        $this->resolver->extractJwkFromDidJwk('did:jwk:!!!');
    }


    public function testExtractJwkFromDidJwkThrowsExceptionOnInvalidJson(): void
    {
        $this->expectException(DidException::class);
        $this->expectExceptionMessage('Error processing did:jwk:');

        // 'abc' in base64url is 'YWJj'
        $this->resolver->extractJwkFromDidJwk('did:jwk:YWJj');
    }


    public function testGenerateDidJwkFromJwkSucceeds(): void
    {
        // The public key of RFC 8037 appendix A.2.
        $jwk = [
            'kty' => 'OKP',
            'crv' => 'Ed25519',
            'x' => '11qYAYKxCrfVS_7TyWQHOg7hcvPapiMlrwIaaPcHURo',
        ];
        // phpcs:ignore
        $expectedDidJwk = 'did:jwk:eyJrdHkiOiJPS1AiLCJjcnYiOiJFZDI1NTE5IiwieCI6IjExcVlBWUt4Q3JmVlNfN1R5V1FIT2c3aGN2UGFwaU1scndJYWFQY0hVUm8ifQ';

        $didJwk = $this->resolver->generateDidJwkFromJwk($jwk);
        $this->assertSame($expectedDidJwk, $didJwk);
    }


    /**
     * The bound holds on both sides, so this class can never emit an identifier it would then refuse to
     * resolve. A JWK is free to carry a certificate chain, and PublicJwkValidator permits one, but a
     * verification method has no use for it and it is what pushes an encoded value past the bound.
     */
    public function testGenerateDidJwkFromJwkThrowsWhenTheResultWouldNotResolve(): void
    {
        $this->expectException(DidException::class);
        $this->expectExceptionMessage('more than the 4096 characters');

        $this->resolver->generateDidJwkFromJwk([
            'kty' => 'RSA',
            'n' => 'AQAB',
            'e' => 'AQAB',
            'x5c' => [str_repeat('A', DidJwkResolver::MAX_ENCODED_JWK_LENGTH)],
        ]);
    }


    /**
     * @return \Iterator<string, array{array<string,mixed>, string}>
     */
    public static function privateOrNonPublicKeyProvider(): \Iterator
    {
        yield 'EC private key' => [
            [
                'kty' => 'EC',
                'crv' => 'P-256',
                'x' => 'nUWAoAv3XZith8E7i19OdaxOLYFOwM-Z2EuM02TirT4',
                'y' => 'HskHU8BjUi1U9Xqi7Swmj8gwAK_0xkcDjEW_71SosEY',
                'd' => '870MB6gfuTJ4HtUnUvYMyJpr5eUZNP4Bk43bVdj3eAE',
            ],
            'JWK member "d" is not permitted for key type EC',
        ];
        yield 'OKP private key' => [
            [
                'kty' => 'OKP',
                'crv' => 'Ed25519',
                'x' => '11qYAYKxCrfVS_7TyWQHOg7hcvPapiMlrwIaaPcHURo',
                'd' => 'nWGxne_9WmC6hEr0kuwsxERJxWl7MmkZcDusAxyuf2A',
            ],
            'JWK member "d" is not permitted for key type OKP',
        ];
        yield 'RSA private key' => [
            [
                'kty' => 'RSA',
                'n' => 'AQAB',
                'e' => 'AQAB',
                'd' => 'AQAB',
            ],
            'JWK member "d" is not permitted for key type RSA',
        ];
        yield 'Symmetric key' => [
            [
                'kty' => 'oct',
                'k' => 'AyM1SysPpbyDfgZld3umj1qzKObwVMkoqQ-EstJQLr_T-1qS0gZH75aKtMN3Yj0iPS4hcgUuTwjAzZr1Z9CAow',
            ],
            'Unsupported JWK key type: oct.',
        ];
    }


    /**
     * The value is the identifier the holder is known by, so it is as public as anything gets, and a private key
     * encoded into it is disclosed to everyone the identifier reaches.
     *
     * @param array<string,mixed> $jwk
     */
    #[DataProvider('privateOrNonPublicKeyProvider')]
    public function testGenerateDidJwkFromJwkRefusesAKeyThatIsNotPublic(array $jwk, string $message): void
    {
        $this->expectException(DidException::class);
        $this->expectExceptionMessage($message);

        $this->resolver->generateDidJwkFromJwk($jwk);
    }


    /**
     * DidDocumentFactory refuses to build the document of such a key, so the identifier would not resolve.
     */
    public function testGenerateDidJwkFromJwkRefusesAUseNeitherSigNorEnc(): void
    {
        $this->expectException(DidException::class);
        $this->expectExceptionMessage('whose "use" is neither sig nor enc');

        $this->resolver->generateDidJwkFromJwk([
            'kty' => 'OKP',
            'crv' => 'Ed25519',
            'x' => '11qYAYKxCrfVS_7TyWQHOg7hcvPapiMlrwIaaPcHURo',
            'use' => 'other',
        ]);
    }


    /**
     * Encoding takes one level of nesting more than decoding at the same depth, so a JWK can encode to JSON which
     * resolution could not read back. The value is well within the length bound.
     */
    public function testGenerateDidJwkFromJwkRefusesAKeyResolutionCouldNotReadBack(): void
    {
        $nested = 'value';

        for ($level = 0; $level < Helpers\Json::DEFAULT_MAX_DEPTH - 1; ++$level) {
            $nested = [$nested];
        }

        $this->expectException(DidException::class);
        $this->expectExceptionMessage('The JWK can not be read back from JSON as resolution reads it');

        $this->resolver->generateDidJwkFromJwk([
            'kty' => 'OKP',
            'crv' => 'Ed25519',
            'x' => '11qYAYKxCrfVS_7TyWQHOg7hcvPapiMlrwIaaPcHURo',
            'x5c' => $nested,
        ]);
    }


    /**
     * The key is checked as resolution reads it back, so a value JSON encoding turns into an accepted one is
     * accepted.
     */
    public function testGenerateDidJwkFromJwkChecksTheKeyAsItWillBeRead(): void
    {
        $jwk = [
            'kty' => 'OKP',
            'crv' => 'Ed25519',
            'x' => '11qYAYKxCrfVS_7TyWQHOg7hcvPapiMlrwIaaPcHURo',
        ];

        $this->assertSame(
            [...$jwk, 'use' => 'sig'],
            $this->resolver->extractJwkFromDidJwk(
                $this->resolver->generateDidJwkFromJwk([...$jwk, 'use' => PublicKeyUseEnum::Signature]),
            ),
        );
    }


    /**
     * The "use" is held to exactly what DidDocumentFactory::relationshipsFor() accepts, whatever the validator
     * let through.
     */
    public function testGenerateDidJwkFromJwkRefusesAUseThatIsNotAStringWhateverTheValidator(): void
    {
        $validator = $this->createStub(PublicJwkValidator::class);

        $this->expectException(DidException::class);
        $this->expectExceptionMessage('whose "use" is neither sig nor enc');

        (new DidJwkResolver(new Helpers(), $validator))->generateDidJwkFromJwk([
            'kty' => 'OKP',
            'crv' => 'Ed25519',
            'x' => '11qYAYKxCrfVS_7TyWQHOg7hcvPapiMlrwIaaPcHURo',
            'use' => 1,
        ]);
    }


    /**
     * The bound is checked first, so a private key too large for it, such as a 4096-bit RSA one, is refused for
     * its size: the message names private members as well.
     */
    public function testGenerateDidJwkFromJwkNamesPrivateMembersWhenAKeyIsTooLong(): void
    {
        $this->expectException(DidException::class);
        $this->expectExceptionMessage('such as private key members or a certificate chain');

        $this->resolver->generateDidJwkFromJwk([
            'kty' => 'RSA',
            'n' => 'AQAB',
            'e' => 'AQAB',
            'd' => str_repeat('A', DidJwkResolver::MAX_ENCODED_JWK_LENGTH),
        ]);
    }


    public function testGenerateDidJwkFromJwkUsesTheGivenValidator(): void
    {
        $validator = $this->createMock(PublicJwkValidator::class);
        $validator->expects($this->once())
            ->method('validate')
            ->willThrowException(new DidException('Refused by the validator.'));

        $this->expectException(DidException::class);
        $this->expectExceptionMessage('Refused by the validator.');

        (new DidJwkResolver(new Helpers(), $validator))->generateDidJwkFromJwk([
            'kty' => 'OKP',
            'crv' => 'Ed25519',
            'x' => '11qYAYKxCrfVS_7TyWQHOg7hcvPapiMlrwIaaPcHURo',
        ]);
    }


    /**
     * @return \Iterator<string, array{array<string,mixed>}>
     */
    public static function publicKeyProvider(): \Iterator
    {
        yield 'Ed25519 key' => [
            [
                'kty' => 'OKP',
                'crv' => 'Ed25519',
                'x' => '11qYAYKxCrfVS_7TyWQHOg7hcvPapiMlrwIaaPcHURo',
            ],
        ];
        yield 'P-256 signing key with a key identifier' => [
            [
                'kty' => 'EC',
                'crv' => 'P-256',
                'x' => 'nUWAoAv3XZith8E7i19OdaxOLYFOwM-Z2EuM02TirT4',
                'y' => 'HskHU8BjUi1U9Xqi7Swmj8gwAK_0xkcDjEW_71SosEY',
                'kid' => 'key-1',
                'use' => 'sig',
            ],
        ];
        yield 'X25519 encryption key' => [
            [
                'kty' => 'OKP',
                'crv' => 'X25519',
                'x' => 'hSDwCYkwp1R0i33ctD73Wg2_Og0mOBr066SpjqqbTmo',
                'use' => 'enc',
            ],
        ];
        yield 'P-256 key exported by the Web Cryptography API' => [
            [
                'kty' => 'EC',
                'crv' => 'P-256',
                'x' => 'nUWAoAv3XZith8E7i19OdaxOLYFOwM-Z2EuM02TirT4',
                'y' => 'HskHU8BjUi1U9Xqi7Swmj8gwAK_0xkcDjEW_71SosEY',
                'key_ops' => ['verify'],
                'ext' => true,
            ],
        ];
    }


    /**
     * Only decodes the value back. That it resolves into a DID document is DidDocumentFactoryTest's
     * testForDidJwkBuildsTheDocumentOfAGeneratedValue(), over the same keys.
     *
     * @param array<string,mixed> $jwk
     */
    #[DataProvider('publicKeyProvider')]
    public function testGeneratedDidJwkDecodesBack(array $jwk): void
    {
        $this->assertSame(
            $jwk,
            $this->resolver->extractJwkFromDidJwk($this->resolver->generateDidJwkFromJwk($jwk)),
        );
    }
}
