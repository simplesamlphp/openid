<?php

declare(strict_types=1);

namespace SimpleSAML\Test\OpenID\Cose;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use SimpleSAML\OpenID\Cose\CurveEnum;
use SimpleSAML\Test\OpenID\X509\CertificateBuilder;
use SpomkyLabs\Pki\CryptoTypes\Asymmetric\EC\ECPublicKey;

#[CoversClass(CurveEnum::class)]
final class CurveEnumTest extends TestCase
{
    /**
     * The orders of the generators, NIST SP 800-186 section 3.2.1.
     */
    private const ORDERS = [
        'P-256' => 'ffffffff00000000ffffffffffffffffbce6faada7179e84f3b9cac2fc632551',
        'P-384' => 'ffffffffffffffffffffffffffffffffffffffffffffffffc7634d81f4372ddf581a0db248b0a77aecec196accc52973',
        'P-521' => '01fffffffffffffffffffffffffffffffffffffffffffffffffffffffffffffffffa' .
        '51868783bf2f966b7fcc0148f709a5d03bb5c9b8899c47aebb6fb71e91386409',
    ];


    /**
     * @return iterable<string,array{\SimpleSAML\OpenID\Cose\CurveEnum, string}>
     */
    public static function weierstrassCurveProvider(): iterable
    {
        yield 'P-256' => [CurveEnum::P256, 'prime256v1'];
        yield 'P-384' => [CurveEnum::P384, 'secp384r1'];
        yield 'P-521' => [CurveEnum::P521, 'secp521r1'];
    }


    #[TestWith([1, CurveEnum::P256, true, 32])]
    #[TestWith([2, CurveEnum::P384, true, 48])]
    #[TestWith([3, CurveEnum::P521, true, 66])]
    #[TestWith([6, CurveEnum::Ed25519, false, 32])]
    public function testIsFoundByItsCoseIdentifier(
        int $identifier,
        CurveEnum $curve,
        bool $hasTwoCoordinates,
        int $octets,
    ): void {
        $this->assertSame($curve, CurveEnum::fromCoseIdentifier($identifier));
        $this->assertSame($identifier, $curve->getCoseIdentifier());
        $this->assertSame($hasTwoCoordinates, $curve->hasTwoCoordinates());
        $this->assertSame($hasTwoCoordinates, is_string($curve->getObjectIdentifier()));
        $this->assertSame($octets, $curve->getOctets());
    }


    /**
     * X25519, X448, Ed448 and secp256k1 are in the registry, and not here.
     */
    #[TestWith([0])]
    #[TestWith([4])]
    #[TestWith([5])]
    #[TestWith([7])]
    #[TestWith([8])]
    public function testKnowsNoOtherCurve(int $identifier): void
    {
        $this->assertNull(CurveEnum::fromCoseIdentifier($identifier));
    }


    /**
     * The points are OpenSSL's, so the parameters written down here are held to those of another implementation.
     */
    #[DataProvider('weierstrassCurveProvider')]
    public function testTellsThePointsOfACurve(CurveEnum $curve, string $openSslName): void
    {
        $publicKey = CertificateBuilder::ecKey($openSslName)->publicKeyInfo()->publicKey();
        $this->assertInstanceOf(ECPublicKey::class, $publicKey);
        $this->assertSame($curve->getObjectIdentifier(), $publicKey->namedCurve());
        [$x, $y] = $publicKey->curvePointOctets();

        $this->assertTrue($curve->hasPoint($x, $y));

        $last = $curve->getOctets() - 1;
        $otherY = $y;
        $otherY[$last] = chr(ord($y[$last]) ^ 1);
        $this->assertFalse($curve->hasPoint($x, $otherY));
        $this->assertFalse($curve->hasPoint($x, str_repeat("\0", $last + 1)));
        $this->assertFalse($curve->hasPoint(str_repeat("\0", $last + 1), str_repeat("\0", $last + 1)));
        $this->assertFalse($curve->hasPoint("\0" . $x, $y));
        $this->assertFalse($curve->hasPoint($x, "\0" . $y));
    }


    /**
     * On P-521 the coordinates have seven bits to spare, so a point has a second spelling with the prime added.
     */
    public function testRefusesACoordinateNotBelowThePrime(): void
    {
        $publicKey = CertificateBuilder::ecKey('secp521r1')->publicKeyInfo()->publicKey();
        $this->assertInstanceOf(ECPublicKey::class, $publicKey);
        [$x, $y] = $publicKey->curvePointOctets();
        $prime = gmp_sub(gmp_pow(2, 521), 1);
        $add = static fn(string $octets): string => str_pad(
            gmp_export(gmp_add(gmp_import($octets), $prime)),
            66,
            "\0",
            STR_PAD_LEFT,
        );

        $this->assertTrue(CurveEnum::P521->hasPoint($x, $y));
        $this->assertFalse(CurveEnum::P521->hasPoint($add($x), $y));
        $this->assertFalse(CurveEnum::P521->hasPoint($x, $add($y)));
    }


    #[DataProvider('weierstrassCurveProvider')]
    public function testTellsThePrivateKeysOfACurve(CurveEnum $curve): void
    {
        $octets = $curve->getOctets();
        $order = gmp_init(self::ORDERS[$curve->value], 16);
        $spell = static fn(\GMP $number): string => str_pad(gmp_export($number), $octets, "\0", STR_PAD_LEFT);

        $this->assertTrue($curve->hasPrivateKey($spell(gmp_init(1))));
        $this->assertTrue($curve->hasPrivateKey($spell(gmp_sub($order, 1))));
        $this->assertFalse($curve->hasPrivateKey($spell($order)));
        $this->assertFalse($curve->hasPrivateKey($spell(gmp_add($order, 1))));
        $this->assertFalse($curve->hasPrivateKey(str_repeat("\0", $octets)));
        $this->assertFalse($curve->hasPrivateKey(str_repeat("\1", $octets - 1)));
        $this->assertFalse($curve->hasPrivateKey("\0" . $spell(gmp_init(1))));
    }


    public function testTakesAnyPrivateKeyOf32OctetsForEd25519AndJudgesNoPoint(): void
    {
        $this->assertTrue(CurveEnum::Ed25519->hasPrivateKey(str_repeat("\xff", 32)));
        $this->assertFalse(CurveEnum::Ed25519->hasPrivateKey(str_repeat("\xff", 31)));
        $this->assertFalse(CurveEnum::Ed25519->hasPoint(str_repeat("\1", 32), str_repeat("\1", 32)));
    }
}
