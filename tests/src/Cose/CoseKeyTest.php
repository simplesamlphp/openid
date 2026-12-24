<?php

declare(strict_types=1);

namespace SimpleSAML\Test\OpenID\Cose;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use SimpleSAML\OpenID\Cbor\MajorTypeEnum;
use SimpleSAML\OpenID\Cbor\Values\ArrayValue;
use SimpleSAML\OpenID\Cbor\Values\ByteString;
use SimpleSAML\OpenID\Cbor\Values\IntegerValue;
use SimpleSAML\OpenID\Cbor\Values\MapEntry;
use SimpleSAML\OpenID\Cbor\Values\MapValue;
use SimpleSAML\OpenID\Cbor\Values\TextString;
use SimpleSAML\OpenID\Cose\CoseAlgorithmEnum;
use SimpleSAML\OpenID\Cose\CoseKey;
use SimpleSAML\OpenID\Cose\CurveEnum;
use SimpleSAML\OpenID\Exceptions\CoseException;
use SimpleSAML\OpenID\Helpers;

#[CoversClass(CoseKey::class)]
#[UsesClass(ArrayValue::class)]
#[UsesClass(ByteString::class)]
#[UsesClass(CoseAlgorithmEnum::class)]
#[UsesClass(CurveEnum::class)]
#[UsesClass(Helpers::class)]
#[UsesClass(Helpers\Base64Url::class)]
#[UsesClass(IntegerValue::class)]
#[UsesClass(MajorTypeEnum::class)]
#[UsesClass(MapEntry::class)]
#[UsesClass(MapValue::class)]
#[UsesClass(TextString::class)]
final class CoseKeyTest extends TestCase
{
    private static function octets(string $base64Url): string
    {
        return (new Helpers())->base64Url()->decode($base64Url);
    }


    /**
     * @param ?list<int|string> $keyOperations
     */
    private function p256Key(int|string|null $algorithm = null, ?array $keyOperations = null): CoseKey
    {
        return new CoseKey(
            CurveEnum::P256,
            self::octets(CoseVectors::P256_KEY['x']),
            self::octets(CoseVectors::P256_KEY['y']),
            $algorithm,
            $keyOperations,
        );
    }


    public function testWritesACoseKeyAndAJwk(): void
    {
        $key = $this->p256Key();

        $this->assertSame(CurveEnum::P256, $key->getCurve());
        $this->assertSame(CoseVectors::P256_KEY, $key->toJwk(new Helpers()));
        $this->assertSame(
            'a4' . '0102' . '2001' . '215820' . bin2hex($key->getX()) . '225820' . bin2hex((string)$key->getY()),
            bin2hex($key->toCborValue()->toCbor()),
        );
    }


    /**
     * A key read and written keeps what it is restricted to, or it could be used for more afterwards. A JWK is written
     * for the key material alone.
     */
    public function testWritesWhatTheKeyIsRestrictedToInACoseKey(): void
    {
        $key = $this->p256Key(-7, [2, 'other']);
        $map = $key->toCborValue();

        $this->assertEquals(new IntegerValue(-7), $map->get(3));
        $this->assertEquals(new ArrayValue(new IntegerValue(2), new TextString('other')), $map->get(4));
        $this->assertCount(6, $map);
        $this->assertEquals(new TextString('ES256'), $this->p256Key('ES256')->toCborValue()->get(3));
        $this->assertSame(CoseVectors::P256_KEY, $key->toJwk(new Helpers()));
    }


    /**
     * @param ?list<int|string> $keyOperations
     */
    #[TestWith(["\xff", null])]
    #[TestWith([null, [2, "\xff"]])]
    public function testRefusesARestrictionWhichIsNoText(?string $algorithm, ?array $keyOperations): void
    {
        $this->expectException(CoseException::class);
        $this->expectExceptionMessage('UTF-8');

        $this->p256Key($algorithm, $keyOperations);
    }


    public function testRefusesAnEmptyListOfOperations(): void
    {
        $this->expectException(CoseException::class);
        $this->expectExceptionMessage('no operation');

        $this->p256Key(null, []);
    }


    public function testWritesAnEd25519Key(): void
    {
        $x = self::octets(CoseVectors::ED25519_KEY['x']);
        $key = new CoseKey(CurveEnum::Ed25519, $x, null);

        $this->assertNull($key->getY());
        $this->assertSame(CoseVectors::ED25519_KEY, $key->toJwk(new Helpers()));
        $this->assertSame('a3' . '0101' . '2006' . '215820' . bin2hex($x), bin2hex($key->toCborValue()->toCbor()));
    }


    /**
     * @return iterable<string,array{\SimpleSAML\OpenID\Cose\CurveEnum, string, ?string}>
     */
    public static function invalidKeyProvider(): iterable
    {
        $x = self::octets(CoseVectors::P256_KEY['x']);
        $y = self::octets(CoseVectors::P256_KEY['y']);

        yield 'a short x' => [CurveEnum::P256, substr($x, 1), $y];
        yield 'a short y' => [CurveEnum::P256, $x, substr($y, 1)];
        yield 'no y' => [CurveEnum::P256, $x, null];
        yield 'coordinates of another curve' => [CurveEnum::P384, $x, $y];
        yield 'a point off the curve' => [CurveEnum::P256, $y, $x];
        yield 'Ed25519 with a y' => [CurveEnum::Ed25519, $x, $y];
        yield 'a long Ed25519 key' => [CurveEnum::Ed25519, "\0" . $x, null];
    }


    #[DataProvider('invalidKeyProvider')]
    public function testRefusesWhatIsNoKeyOfTheCurve(CurveEnum $curve, string $x, ?string $y): void
    {
        $this->expectException(CoseException::class);

        new CoseKey($curve, $x, $y);
    }


    public function testComparesTheKeyMaterialAlone(): void
    {
        $x = self::octets(CoseVectors::P256_KEY['x']);
        $negatedY = gmp_export(
            gmp_sub(
                gmp_init('ffffffff00000001000000000000000000000000ffffffffffffffffffffffff', 16),
                gmp_import(self::octets(CoseVectors::P256_KEY['y'])),
            ),
        );

        $this->assertTrue($this->p256Key()->hasSameKeyMaterialAs($this->p256Key(-7, [2])));
        $this->assertFalse($this->p256Key()->hasSameKeyMaterialAs(new CoseKey(CurveEnum::P256, $x, $negatedY)));
        $this->assertFalse($this->p256Key()->hasSameKeyMaterialAs(new CoseKey(CurveEnum::Ed25519, $x, null)));
    }


    /**
     * @return iterable<string,array{int|string|null, ?list<int|string>}>
     */
    public static function fittingRestrictionProvider(): iterable
    {
        yield 'none' => [null, null];
        yield 'ES256' => [-7, null];
        yield 'verifying' => [null, [2]];
        yield 'signing and verifying' => [-7, [1, 2]];
        yield 'verifying and something unknown' => [null, ['other', 2]];
    }


    /**
     * @param ?list<int|string> $keyOperations
     */
    #[DataProvider('fittingRestrictionProvider')]
    public function testVerifiesWithTheAlgorithmOfItsCurve(int|string|null $algorithm, ?array $keyOperations): void
    {
        $this->expectNotToPerformAssertions();

        $this->p256Key($algorithm, $keyOperations)->enforceVerifies(CoseAlgorithmEnum::ES256);
    }


    /**
     * @return iterable<string,array{int|string|null, ?list<int|string>, \SimpleSAML\OpenID\Cose\CoseAlgorithmEnum}>
     */
    public static function otherRestrictionProvider(): iterable
    {
        yield 'another curve' => [null, null, CoseAlgorithmEnum::ES384];
        yield 'another curve of the same length' => [null, null, CoseAlgorithmEnum::EdDSA];
        yield 'another algorithm' => [-35, null, CoseAlgorithmEnum::ES256];
        yield 'ESP256, the fully-specified ES256' => [-9, null, CoseAlgorithmEnum::ES256];
        yield 'the name of the algorithm' => ['ES256', null, CoseAlgorithmEnum::ES256];
        yield 'signing' => [null, [1], CoseAlgorithmEnum::ES256];
        yield 'the name of the operation' => [null, ['verify'], CoseAlgorithmEnum::ES256];
        yield 'the number of the operation as text' => [null, ['2'], CoseAlgorithmEnum::ES256];
    }


    /**
     * @param ?list<int|string> $keyOperations
     */
    #[DataProvider('otherRestrictionProvider')]
    public function testDoesNotVerifyWithAnotherAlgorithmOrAgainstItsRestrictions(
        int|string|null $algorithm,
        ?array $keyOperations,
        CoseAlgorithmEnum $used,
    ): void {
        $this->expectException(CoseException::class);

        $this->p256Key($algorithm, $keyOperations)->enforceVerifies($used);
    }
}
