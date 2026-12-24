<?php

declare(strict_types=1);

namespace SimpleSAML\OpenID\Cose;

use SimpleSAML\OpenID\Algorithms\SignatureAlgorithmEnum;

/**
 * The signature algorithms this library signs and verifies COSE messages with, by the identifier the "alg" header
 * parameter carries (RFC 9053 sections 2.1 and 2.2). Each is paired with one curve: RFC 9053 section 2.1 suggests the
 * pairs for ECDSA "to promote interoperability", and of the curves of EdDSA only Ed25519 is taken.
 *
 * @see \SimpleSAML\Test\OpenID\Cose\CoseAlgorithmEnumTest
 */
enum CoseAlgorithmEnum: int
{
    case ES256 = -7;

    case ES384 = -35;

    case ES512 = -36;

    case EdDSA = -8;


    /**
     * The algorithm the library knows under the given JOSE name; null for one COSE messages are not signed with
     * here.
     */
    public static function fromSignatureAlgorithm(SignatureAlgorithmEnum $signatureAlgorithm): ?self
    {
        return match ($signatureAlgorithm) {
            SignatureAlgorithmEnum::ES256 => self::ES256,
            SignatureAlgorithmEnum::ES384 => self::ES384,
            SignatureAlgorithmEnum::ES512 => self::ES512,
            SignatureAlgorithmEnum::EdDSA => self::EdDSA,
            default => null,
        };
    }


    public function getSignatureAlgorithm(): SignatureAlgorithmEnum
    {
        return match ($this) {
            self::ES256 => SignatureAlgorithmEnum::ES256,
            self::ES384 => SignatureAlgorithmEnum::ES384,
            self::ES512 => SignatureAlgorithmEnum::ES512,
            self::EdDSA => SignatureAlgorithmEnum::EdDSA,
        };
    }


    public function getCurve(): CurveEnum
    {
        return match ($this) {
            self::ES256 => CurveEnum::P256,
            self::ES384 => CurveEnum::P384,
            self::ES512 => CurveEnum::P521,
            self::EdDSA => CurveEnum::Ed25519,
        };
    }


    /**
     * The identifier of the fully-specified algorithm (RFC 9864 sections 2.1 and 2.2) which is this algorithm with
     * its curve: ESP256, ESP384, ESP512 or Ed25519. A message is not signed under it here; it is for metadata that
     * lists both.
     */
    public function getFullySpecifiedIdentifier(): int
    {
        return match ($this) {
            self::ES256 => -9,
            self::ES384 => -51,
            self::ES512 => -52,
            self::EdDSA => -19,
        };
    }


    /**
     * Whether this host can sign and verify with the algorithm. EdDSA needs PHP's "sodium" extension.
     */
    public function isSupported(): bool
    {
        return $this !== self::EdDSA || extension_loaded('sodium');
    }


    /**
     * The length of a signature: two integers of the curve's size for ECDSA (RFC 9053 section 2.1), and 64 octets
     * for Ed25519 (RFC 8032 section 5.1.6), which is twice its size as well.
     */
    public function getSignatureOctets(): int
    {
        return 2 * $this->getCurve()->getOctets();
    }
}
