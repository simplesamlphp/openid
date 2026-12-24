<?php

declare(strict_types=1);

namespace SimpleSAML\Test\OpenID\Cose;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use SimpleSAML\OpenID\Algorithms\SignatureAlgorithmEnum;
use SimpleSAML\OpenID\Cose\CoseAlgorithmEnum;
use SimpleSAML\OpenID\Cose\CurveEnum;

#[CoversClass(CoseAlgorithmEnum::class)]
#[UsesClass(CurveEnum::class)]
#[UsesClass(SignatureAlgorithmEnum::class)]
final class CoseAlgorithmEnumTest extends TestCase
{
    #[TestWith([-7, SignatureAlgorithmEnum::ES256, CurveEnum::P256, -9, 64])]
    #[TestWith([-35, SignatureAlgorithmEnum::ES384, CurveEnum::P384, -51, 96])]
    #[TestWith([-36, SignatureAlgorithmEnum::ES512, CurveEnum::P521, -52, 132])]
    #[TestWith([-8, SignatureAlgorithmEnum::EdDSA, CurveEnum::Ed25519, -19, 64])]
    public function testPairsAnAlgorithmWithItsCurve(
        int $identifier,
        SignatureAlgorithmEnum $signatureAlgorithm,
        CurveEnum $curve,
        int $fullySpecifiedIdentifier,
        int $signatureOctets,
    ): void {
        $algorithm = CoseAlgorithmEnum::from($identifier);

        $this->assertSame($signatureAlgorithm, $algorithm->getSignatureAlgorithm());
        $this->assertSame($algorithm, CoseAlgorithmEnum::fromSignatureAlgorithm($signatureAlgorithm));
        $this->assertSame($curve, $algorithm->getCurve());
        $this->assertSame($algorithm, $curve->getAlgorithm());
        $this->assertSame($fullySpecifiedIdentifier, $algorithm->getFullySpecifiedIdentifier());
        $this->assertSame($signatureOctets, $algorithm->getSignatureOctets());
    }


    public function testKnowsNoOtherAlgorithm(): void
    {
        $known = array_filter(
            SignatureAlgorithmEnum::cases(),
            static fn(SignatureAlgorithmEnum $algorithm): bool =>
            CoseAlgorithmEnum::fromSignatureAlgorithm($algorithm) instanceof CoseAlgorithmEnum,
        );

        $this->assertCount(4, $known);
    }


    public function testNeedsSodiumForEdDsaOnly(): void
    {
        $this->assertTrue(CoseAlgorithmEnum::ES256->isSupported());
        $this->assertTrue(CoseAlgorithmEnum::ES384->isSupported());
        $this->assertTrue(CoseAlgorithmEnum::ES512->isSupported());
        $this->assertSame(extension_loaded('sodium'), CoseAlgorithmEnum::EdDSA->isSupported());
    }
}
