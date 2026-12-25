<?php

declare(strict_types=1);

namespace SimpleSAML\OpenID\Cose;

/**
 * The curves of the keys COSE messages are signed with here, by the name the "crv" member of a JWK has for each (RFC
 * 7518 section 6.2.1.1 and RFC 8037 section 3.1).
 *
 * @see \SimpleSAML\Test\OpenID\Cose\CurveEnumTest
 */
enum CurveEnum: string
{
    case P256 = 'P-256';

    case P384 = 'P-384';

    case P521 = 'P-521';

    case Ed25519 = 'Ed25519';


    /**
     * The field prime p, the coefficient b and the order n of the generator of each Weierstrass curve
     * y^2 = x^3 - 3x + b, in hexadecimal (NIST SP 800-186 section 3.2.1).
     */
    private const DOMAIN_PARAMETERS = [
        'P-256' => [
            'p' => 'ffffffff00000001000000000000000000000000ffffffffffffffffffffffff',
            'b' => '5ac635d8aa3a93e7b3ebbd55769886bc651d06b0cc53b0f63bce3c3e27d2604b',
            'n' => 'ffffffff00000000ffffffffffffffffbce6faada7179e84f3b9cac2fc632551',
        ],
        'P-384' => [
            'p' => 'ffffffffffffffffffffffffffffffffffffffffffffffff' .
            'fffffffffffffffeffffffff0000000000000000ffffffff',
            'b' => 'b3312fa7e23ee7e4988e056be3f82d19181d9c6efe814112' .
            '0314088f5013875ac656398d8a2ed19d2a85c8edd3ec2aef',
            'n' => 'ffffffffffffffffffffffffffffffffffffffffffffffff' .
            'c7634d81f4372ddf581a0db248b0a77aecec196accc52973',
        ],
        'P-521' => [
            'p' => '01ffffffffffffffffffffffffffffffffffffffffffffffffffffffffffffffffff' .
            'ffffffffffffffffffffffffffffffffffffffffffffffffffffffffffffffff',
            'b' => '0051953eb9618e1c9a1f929a21a0b68540eea2da725b99b315f3b8b489918ef109e1' .
            '56193951ec7e937b1652c0bd3bb1bf073573df883d2c34f1ef451fd46b503f00',
            'n' => '01ffffffffffffffffffffffffffffffffffffffffffffffffffffffffffffffff' .
            'fa51868783bf2f966b7fcc0148f709a5d03bb5c9b8899c47aebb6fb71e91386409',
        ],
    ];


    /**
     * The curve of the given identifier in the "COSE Elliptic Curves" registry (RFC 9053 section 7.1).
     */
    public static function fromCoseIdentifier(int $identifier): ?self
    {
        foreach (self::cases() as $curve) {
            if ($curve->getCoseIdentifier() === $identifier) {
                return $curve;
            }
        }

        return null;
    }


    public function getCoseIdentifier(): int
    {
        return match ($this) {
            self::P256 => 1,
            self::P384 => 2,
            self::P521 => 3,
            self::Ed25519 => 6,
        };
    }


    /**
     * Whether a point of the curve is given by two coordinates, the key type "EC2" of COSE and "EC" of JOSE, rather
     * than by one octet string, the key type "OKP" of both.
     */
    public function hasTwoCoordinates(): bool
    {
        return $this !== self::Ed25519;
    }


    public function getAlgorithm(): CoseAlgorithmEnum
    {
        return match ($this) {
            self::P256 => CoseAlgorithmEnum::ES256,
            self::P384 => CoseAlgorithmEnum::ES384,
            self::P521 => CoseAlgorithmEnum::ES512,
            self::Ed25519 => CoseAlgorithmEnum::EdDSA,
        };
    }


    /**
     * The length of each coordinate, and of the private key.
     */
    public function getOctets(): int
    {
        return match ($this) {
            self::P256, self::Ed25519 => 32,
            self::P384 => 48,
            self::P521 => 66,
        };
    }


    /**
     * The object identifier of a curve with two coordinates (RFC 5480 section 2.1.1.1); null for Ed25519.
     */
    public function getObjectIdentifier(): ?string
    {
        return match ($this) {
            self::P256 => '1.2.840.10045.3.1.7',
            self::P384 => '1.3.132.0.34',
            self::P521 => '1.3.132.0.35',
            self::Ed25519 => null,
        };
    }


    /**
     * Whether the coordinates, given in the curve's full length, are a point of it: each below the field prime, and
     * the two on the curve. The curves have a cofactor of one, so each of their points but infinity, which has no
     * coordinates, is a valid public key. Always false for Ed25519, whose points this does not judge.
     */
    public function hasPoint(string $x, string $y): bool
    {
        $parameters = self::DOMAIN_PARAMETERS[$this->value] ?? null;

        if (is_null($parameters) || strlen($x) !== $this->getOctets() || strlen($y) !== $this->getOctets()) {
            return false;
        }

        $prime = gmp_init($parameters['p'], 16);
        $xNumber = gmp_import($x);
        $yNumber = gmp_import($y);

        if (gmp_cmp($xNumber, $prime) >= 0 || gmp_cmp($yNumber, $prime) >= 0) {
            return false;
        }

        // x^3 - 3x + b, as (x^2 - 3)x + b.
        $right = gmp_add(
            gmp_mul(gmp_sub(gmp_powm($xNumber, 2, $prime), 3), $xNumber),
            gmp_init($parameters['b'], 16),
        );

        return gmp_cmp(gmp_powm($yNumber, 2, $prime), gmp_mod($right, $prime)) === 0;
    }


    /**
     * Whether the octets are a private key of the curve in its one representation: of the full length, and for the
     * curves with two coordinates an integer from 1 to below the order of the generator. A larger one would be the
     * same key as its remainder.
     */
    public function hasPrivateKey(#[\SensitiveParameter] string $privateKey): bool
    {
        if (strlen($privateKey) !== $this->getOctets()) {
            return false;
        }

        $parameters = self::DOMAIN_PARAMETERS[$this->value] ?? null;

        if (is_null($parameters)) {
            return true;
        }

        $number = gmp_import($privateKey);

        return gmp_sign($number) > 0 && gmp_cmp($number, gmp_init($parameters['n'], 16)) < 0;
    }
}
