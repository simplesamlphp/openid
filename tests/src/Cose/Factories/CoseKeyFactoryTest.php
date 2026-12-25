<?php

declare(strict_types=1);

namespace SimpleSAML\Test\OpenID\Cose\Factories;

use Jose\Component\KeyManagement\JWKFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use SimpleSAML\OpenID\Algorithms\SignatureAlgorithmEnum;
use SimpleSAML\OpenID\Cbor\ByteReader;
use SimpleSAML\OpenID\Cbor\Decoder;
use SimpleSAML\OpenID\Cbor\DecodingBudget;
use SimpleSAML\OpenID\Cbor\DecodingLimits;
use SimpleSAML\OpenID\Cbor\MajorTypeEnum;
use SimpleSAML\OpenID\Cbor\Values\ArrayValue;
use SimpleSAML\OpenID\Cbor\Values\BooleanValue;
use SimpleSAML\OpenID\Cbor\Values\ByteString;
use SimpleSAML\OpenID\Cbor\Values\CborValueInterface;
use SimpleSAML\OpenID\Cbor\Values\IntegerValue;
use SimpleSAML\OpenID\Cbor\Values\MapEntry;
use SimpleSAML\OpenID\Cbor\Values\MapValue;
use SimpleSAML\OpenID\Cbor\Values\TextString;
use SimpleSAML\OpenID\Cose\CoseAlgorithmEnum;
use SimpleSAML\OpenID\Cose\CoseKey;
use SimpleSAML\OpenID\Cose\CurveEnum;
use SimpleSAML\OpenID\Cose\Factories\CoseKeyFactory;
use SimpleSAML\OpenID\Exceptions\CoseException;
use SimpleSAML\OpenID\Helpers;
use SimpleSAML\Test\OpenID\Cose\CoseVectors;

#[CoversClass(CoseKeyFactory::class)]
#[UsesClass(ArrayValue::class)]
#[UsesClass(BooleanValue::class)]
#[UsesClass(ByteReader::class)]
#[UsesClass(ByteString::class)]
#[UsesClass(CoseAlgorithmEnum::class)]
#[UsesClass(CoseKey::class)]
#[UsesClass(CurveEnum::class)]
#[UsesClass(Decoder::class)]
#[UsesClass(DecodingBudget::class)]
#[UsesClass(DecodingLimits::class)]
#[UsesClass(Helpers::class)]
#[UsesClass(Helpers\Base64Url::class)]
#[UsesClass(Helpers\Jwk::class)]
#[UsesClass(IntegerValue::class)]
#[UsesClass(MajorTypeEnum::class)]
#[UsesClass(MapEntry::class)]
#[UsesClass(MapValue::class)]
#[UsesClass(SignatureAlgorithmEnum::class)]
#[UsesClass(TextString::class)]
final class CoseKeyFactoryTest extends TestCase
{
    private static function sut(): CoseKeyFactory
    {
        return new CoseKeyFactory(new Helpers());
    }


    private static function base64Url(string $octets): string
    {
        return (new Helpers())->base64Url()->encode($octets);
    }


    /**
     * @param array<int,?\SimpleSAML\OpenID\Cbor\Values\CborValueInterface> $changes By label; null takes
     * the parameter away.
     */
    private static function p256Map(array $changes = []): MapValue
    {
        $parameters = array_replace([
            1 => new IntegerValue(2),
            -1 => new IntegerValue(1),
            -2 => new ByteString((new Helpers())->base64Url()->decode(CoseVectors::P256_KEY['x'])),
            -3 => new ByteString((new Helpers())->base64Url()->decode(CoseVectors::P256_KEY['y'])),
        ], $changes);
        $entries = [];

        foreach ($parameters as $label => $value) {
            if ($value instanceof CborValueInterface) {
                $entries[] = new MapEntry($label, $value);
            }
        }

        return new MapValue(...$entries);
    }


    /**
     * @return iterable<string,array{array<string,string>}>
     */
    public static function publicJwkProvider(): iterable
    {
        yield 'P-256' => [CoseVectors::P256_KEY];
        yield 'P-384' => [CoseVectors::P384_KEY];
        yield 'P-521' => [CoseVectors::P521_KEY];
        yield 'Ed25519' => [CoseVectors::ED25519_KEY];
    }


    /**
     * @param array<string,string> $jwk
     */
    #[DataProvider('publicJwkProvider')]
    public function testTakesAJwkToACoseKeyAndBack(array $jwk): void
    {
        $key = self::sut()->fromPublicJwk($jwk);

        $this->assertSame($jwk, $key->toJwk(new Helpers()));

        $received = self::sut()->fromCborValue((new Decoder())->decode($key->toCborValue()->toCbor()));

        $this->assertEquals($key, $received);
        $received->enforceVerifies($key->getCurve()->getAlgorithm());
    }


    public function testKeepsWhatACoseKeyIsRestrictedTo(): void
    {
        $signOnly = self::sut()->fromCborValue(self::p256Map([4 => new ArrayValue(new IntegerValue(1))]));
        $otherAlgorithm = self::sut()->fromCborValue(self::p256Map([3 => new TextString('other')]));
        // A parameter nobody here knows, and a key identifier.
        $fitting = self::sut()->fromCborValue(self::p256Map([
            2 => new ByteString('11'),
            3 => new IntegerValue(-7),
            4 => new ArrayValue(new TextString('other'), new IntegerValue(2)),
            -70001 => new BooleanValue(true),
        ]));

        $fitting->enforceVerifies(CoseAlgorithmEnum::ES256);

        foreach ([$signOnly, $otherAlgorithm, $fitting] as $key) {
            $this->assertEquals(
                $key,
                self::sut()->fromCborValue((new Decoder())->decode($key->toCborValue()->toCbor())),
            );
        }

        $this->assertStringContainsString('operations', $this->failure(
            static fn() => $signOnly->enforceVerifies(CoseAlgorithmEnum::ES256),
        ));
        $this->assertStringContainsString('another algorithm', $this->failure(
            static fn() => $otherAlgorithm->enforceVerifies(CoseAlgorithmEnum::ES256),
        ));
    }


    /**
     * @return iterable<string,array{\SimpleSAML\OpenID\Cbor\Values\CborValueInterface, string}>
     */
    public static function refusedCoseKeyProvider(): iterable
    {
        yield 'no map' => [new ArrayValue(), 'not a CBOR map'];
        yield 'an empty map' => [new MapValue(), 'curve'];
        yield 'a private key' => [self::p256Map([-4 => new ByteString(str_repeat("\1", 32))]), 'private key'];
        yield 'a private key of the wrong type' => [self::p256Map([-4 => new BooleanValue(false)]), 'private key'];
        yield 'an unknown curve' => [self::p256Map([-1 => new IntegerValue(8)]), 'curve'];
        yield 'a curve by its name' => [self::p256Map([-1 => new TextString('P-256')]), 'curve'];
        yield 'no key type' => [self::p256Map([1 => null]), 'key type'];
        yield 'another key type' => [self::p256Map([1 => new IntegerValue(1)]), 'key type'];
        yield 'no x' => [self::p256Map([-2 => null]), 'x coordinate'];
        yield 'an x of the wrong type' => [self::p256Map([-2 => new TextString('x')]), 'x coordinate'];
        yield 'a short x' => [self::p256Map([-2 => new ByteString('x')]), 'length'];
        yield 'no y' => [self::p256Map([-3 => null]), 'number of coordinates'];
        yield 'the sign of y' => [self::p256Map([-3 => new BooleanValue(false)]), 'y coordinate'];
        yield 'a point off the curve' => [self::p256Map([-3 => new ByteString(str_repeat("\1", 32))]), 'not a point'];
        yield 'an algorithm of the wrong type' => [self::p256Map([3 => new BooleanValue(true)]), 'algorithm'];
        yield 'operations of the wrong type' => [self::p256Map([4 => new IntegerValue(2)]), 'operations'];
        yield 'no operation' => [self::p256Map([4 => new ArrayValue()]), 'operations'];
        yield 'an operation of the wrong type' => [
            self::p256Map([4 => new ArrayValue(new IntegerValue(2), new BooleanValue(true))]),
            'operation',
        ];
    }


    #[DataProvider('refusedCoseKeyProvider')]
    public function testRefusesACoseKey(CborValueInterface $value, string $expectedMessage): void
    {
        $this->assertStringContainsString(
            $expectedMessage,
            $this->failure(static fn(): CoseKey => self::sut()->fromCborValue($value)),
        );
    }


    /**
     * @param array<string,mixed> $members
     */
    #[TestWith([['use' => 'sig']])]
    #[TestWith([['key_ops' => ['verify']]])]
    #[TestWith([['key_ops' => ['verify', 'deriveKey']]])]
    #[TestWith([['use' => 'sig', 'key_ops' => ['sign', 'verify']]])]
    #[TestWith([['key_ops' => ['verify', '01', '1']]])]
    #[TestWith([['alg' => 'ES256', 'kid' => 'some']])]
    public function testTakesAPublicJwkForVerifying(array $members): void
    {
        $this->assertSame(
            CoseVectors::P256_KEY,
            self::sut()->fromPublicJwk([...CoseVectors::P256_KEY, ...$members])->toJwk(new Helpers()),
        );
    }


    /**
     * @return iterable<string,array{mixed}>
     */
    public static function refusedPublicJwkProvider(): iterable
    {
        yield 'no JWK' => ['jwk'];
        yield 'a private key' => [[...CoseVectors::P256_KEY, 'd' => CoseVectors::P256_PRIVATE]];
        yield 'a point off the curve' => [[...CoseVectors::P256_KEY, 'x' => CoseVectors::P256_KEY['y']]];
        yield 'an encryption key' => [[...CoseVectors::P256_KEY, 'use' => 'enc']];
        yield 'a key for signing alone' => [[...CoseVectors::P256_KEY, 'key_ops' => ['sign']]];
        yield 'an operation twice' => [[...CoseVectors::P256_KEY, 'key_ops' => ['verify', 'verify']]];
        yield 'no operation' => [[...CoseVectors::P256_KEY, 'key_ops' => []]];
        yield 'operations against the use' => [
            [...CoseVectors::P256_KEY, 'use' => 'sig', 'key_ops' => ['verify', 'deriveKey']],
        ];
        yield 'the algorithm of another curve' => [[...CoseVectors::P256_KEY, 'alg' => 'ES384']];
        yield 'an algorithm for encryption' => [[...CoseVectors::P256_KEY, 'alg' => 'ECDH-ES']];
        yield 'EC with an Ed25519 algorithm name' => [[...CoseVectors::P256_KEY, 'alg' => 'Ed25519']];
        yield 'an RSA key' => [
            JWKFactory::createRSAKey(2048)->toPublic()->all(),
        ];
        yield 'an Ed448 key' => [
            ['kty' => 'OKP', 'crv' => 'Ed448', 'x' => self::base64Url(str_repeat("\1", 57))],
        ];
    }


    #[DataProvider('refusedPublicJwkProvider')]
    public function testRefusesAPublicJwk(mixed $jwk): void
    {
        $this->expectException(CoseException::class);

        self::sut()->fromPublicJwk($jwk);
    }


    public function testTakesAnEd25519KeyForEdDsaOnly(): void
    {
        $jwk = CoseVectors::ED25519_KEY;
        $key = self::sut()->fromPublicJwk([...$jwk, 'alg' => 'EdDSA']);

        $this->assertSame(CurveEnum::Ed25519, $key->getCurve());

        foreach (
            [
                static fn(): CoseKey => self::sut()->fromPublicJwk([...$jwk, 'alg' => 'Ed25519']),
                static fn(): CoseKey => self::sut()->fromPrivateJwk(
                    [...$jwk, 'd' => CoseVectors::ED25519_PRIVATE, 'alg' => 'Ed25519'],
                ),
            ] as $call
        ) {
            $this->assertStringContainsString('"alg"', $this->failure($call));
        }
    }


    public function testTakesNoEd25519KeyFromAHolder(): void
    {
        $this->assertSame(CurveEnum::P384, self::sut()->fromHolderJwk(CoseVectors::P384_KEY)->getCurve());
        $this->assertStringContainsString(
            'Ed25519',
            $this->failure(static fn(): CoseKey => self::sut()->fromHolderJwk(CoseVectors::ED25519_KEY)),
        );
    }


    #[TestWith(['P-256'])]
    #[TestWith(['P-384'])]
    #[TestWith(['P-521'])]
    public function testComputesThePublicKeyOfAPrivateOne(string $curve): void
    {
        /** @var array<string,mixed> $jwk */
        $jwk = JWKFactory::createECKey($curve, ['use' => 'sig', 'key_ops' => ['sign'], 'kid' => 'some'])->all();

        $this->assertSame(
            ['kty' => 'EC', 'crv' => $curve, 'x' => $jwk['x'], 'y' => $jwk['y']],
            self::sut()->fromPrivateJwk($jwk)->toJwk(new Helpers()),
        );
    }


    #[RequiresPhpExtension('sodium')]
    public function testComputesThePublicKeyOfAnEd25519Key(): void
    {
        $jwk = [...CoseVectors::ED25519_KEY, 'd' => CoseVectors::ED25519_PRIVATE];

        $this->assertSame(CoseVectors::ED25519_KEY, self::sut()->fromPrivateJwk($jwk)->toJwk(new Helpers()));

        $other = sodium_crypto_sign_publickey(sodium_crypto_sign_seed_keypair(str_repeat("\1", 32)));
        $this->assertStringContainsString('not the one of its private key', $this->failure(
            static fn(): CoseKey => self::sut()->fromPrivateJwk([...$jwk, 'x' => self::base64Url($other)]),
        ));
    }


    /**
     * PHP gives a coordinate without its leading zero octets; every second P-521 one has such an octet.
     */
    public function testKeepsTheLeadingZerosOfACoordinate(): void
    {
        $base64Url = (new Helpers())->base64Url();

        do {
            /** @var array<string,string> $jwk */
            $jwk = JWKFactory::createECKey('P-521')->all();
        } while ($base64Url->decode($jwk['x'])[0] !== "\0" || $base64Url->decode($jwk['y'])[0] !== "\0");

        $key = self::sut()->fromPrivateJwk($jwk);

        $this->assertSame($jwk['x'], $key->toJwk(new Helpers())['x']);
        $this->assertSame($jwk['y'], $key->toJwk(new Helpers())['y']);
    }


    /**
     * @return iterable<string,array{array<array-key,mixed>, string}>
     */
    public static function refusedPrivateJwkProvider(): iterable
    {
        $jwk = [...CoseVectors::P256_KEY, 'd' => CoseVectors::P256_PRIVATE];
        /** @var array<string,string> $other */
        $other = JWKFactory::createECKey('P-256')->all();
        $order = gmp_init('ffffffff00000000ffffffffffffffffbce6faada7179e84f3b9cac2fc632551', 16);
        // The generator, the public key of the private key 1, which the order plus 1 is another spelling of.
        $generator = [
            'kty' => 'EC',
            'crv' => 'P-256',
            'x' => 'axfR8uEsQkf4vOblY6RA8ncDfYEt6zOg9KE5RdiYwpY',
            'y' => 'T-NC4v4af5uO5-tKfA-eFivOM1drMV7Oy7ZAaDe_UfU',
        ];

        yield 'a public key' => [CoseVectors::P256_KEY, 'private P-256 key'];
        yield 'a private key of the wrong type' => [[...$jwk, 'd' => 1], 'private P-256 key'];
        yield 'the public key of another private key' => [
            [...$jwk, 'x' => $other['x'], 'y' => $other['y']],
            'not the one of its private key',
        ];
        yield 'the order plus 1' => [
            [...$generator, 'd' => self::base64Url(gmp_export(gmp_add($order, 1)))],
            'private P-256 key',
        ];
        yield 'a short private key' => [[...$generator, 'd' => 'AQ'], 'private P-256 key'];
        yield 'a private key with padding' => [[...$jwk, 'd' => CoseVectors::P256_PRIVATE . '='], 'private P-256 key'];
        yield 'a private key which is no base64url' => [[...$jwk, 'd' => '*'], 'private P-256 key'];
        yield 'a key for verifying alone' => [[...$jwk, 'key_ops' => ['verify']], '"sign"'];
        yield 'an encryption key' => [[...$jwk, 'use' => 'enc'], '"use"'];
        yield 'the algorithm of another curve' => [[...$jwk, 'alg' => 'ES512'], '"alg"'];
        yield 'an RSA key' => [JWKFactory::createRSAKey(2048)->all(), 'JWK'];
        yield 'a symmetric key' => [['kty' => 'oct', 'k' => 'AQ'], 'JWK'];
    }


    /**
     * @param array<array-key,mixed> $jwk
     */
    #[DataProvider('refusedPrivateJwkProvider')]
    public function testRefusesAPrivateJwk(array $jwk, string $expectedMessage): void
    {
        $message = $this->failure(static fn(): CoseKey => self::sut()->fromPrivateJwk($jwk));

        $this->assertStringContainsString($expectedMessage, $message);
    }


    public function testTakesTheSmallestPrivateKeyInItsFullLength(): void
    {
        $key = self::sut()->fromPrivateJwk([
            'kty' => 'EC',
            'crv' => 'P-256',
            'x' => 'axfR8uEsQkf4vOblY6RA8ncDfYEt6zOg9KE5RdiYwpY',
            'y' => 'T-NC4v4af5uO5-tKfA-eFivOM1drMV7Oy7ZAaDe_UfU',
            'd' => self::base64Url(str_repeat("\0", 31) . "\1"),
        ]);

        $this->assertSame(CurveEnum::P256, $key->getCurve());
    }


    private function failure(callable $call): string
    {
        try {
            $call();
        } catch (CoseException $coseException) {
            return $coseException->getMessage();
        }

        $this->fail('No CoseException was thrown.');
    }


    /**
     * A key given by mistake is refused, and what is secret of it is in none of this library's frames of the refusal,
     * nor of the exception it came from.
     *
     * @param array<string,string> $jwk Its secret members have a value which starts with "secret".
     */
    #[DataProvider('keyWithSecretsProvider')]
    public function testKeepsTheSecretsOfARefusedKeyOutOfTheTrace(string $method, array $jwk): void
    {
        $ignoreArguments = ini_set('zend.exception_ignore_args', '0');
        $arguments = [];

        try {
            (new CoseKeyFactory(new Helpers()))->{$method}($jwk);
            $this->fail('The key was taken.');
        } catch (CoseException $coseException) {
            foreach ([$coseException, $coseException->getPrevious()] as $exception) {
                foreach ($exception?->getTrace() ?? [] as $frame) {
                    if (str_starts_with($frame['class'] ?? '', 'SimpleSAML\OpenID\\')) {
                        $arguments[] = $frame['function'] . print_r($frame['args'] ?? [], true);
                    }
                }
            }
        } finally {
            ini_set('zend.exception_ignore_args', (string)$ignoreArguments);
        }

        $printed = implode('', $arguments);
        $this->assertStringContainsString($method, $printed);
        $this->assertStringContainsString('enforcePublicKey', $printed);
        $this->assertStringNotContainsString('secret', $printed);
    }


    /**
     * @return \Iterator<string,array{string,array<string,string>}>
     */
    public static function keyWithSecretsProvider(): \Iterator
    {
        $rsaKey = ['kty' => 'RSA', 'n' => 'AQAB', 'e' => 'AQAB'];

        foreach (['d', 'p', 'q', 'dp', 'dq', 'qi'] as $member) {
            $rsaKey[$member] = 'secret-' . $member;
        }

        $ecKey = [...CoseVectors::P256_KEY, 'd' => 'secret-d'];

        yield 'an RSA key to sign with' => ['fromPrivateJwk', $rsaKey];
        yield 'a symmetric key to sign with' => ['fromPrivateJwk', ['kty' => 'oct', 'k' => 'secret-k']];
        yield 'a private key as a public one' => ['fromPublicJwk', $ecKey];
        yield 'a private key as that of a holder' => ['fromHolderJwk', $ecKey];
    }
}
