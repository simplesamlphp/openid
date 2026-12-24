<?php

declare(strict_types=1);

namespace SimpleSAML\Test\OpenID;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use SimpleSAML\OpenID\Cbor\Decoder;
use SimpleSAML\OpenID\Cbor\DecodingBudget;
use SimpleSAML\OpenID\Cbor\DecodingLimits;
use SimpleSAML\OpenID\Cose;
use SimpleSAML\OpenID\Cose\CoseSign1Verifier;
use SimpleSAML\OpenID\Cose\Factories\CoseKeyFactory;
use SimpleSAML\OpenID\Cose\Factories\CoseSign1Factory;
use SimpleSAML\OpenID\Exceptions\CborException;
use SimpleSAML\OpenID\Helpers;

#[CoversClass(Cose::class)]
#[UsesClass(CoseKeyFactory::class)]
#[UsesClass(CoseSign1Factory::class)]
#[UsesClass(CoseSign1Verifier::class)]
#[UsesClass(Decoder::class)]
#[UsesClass(DecodingBudget::class)]
#[UsesClass(DecodingLimits::class)]
#[UsesClass(Helpers::class)]
final class CoseTest extends TestCase
{
    public function testBuildsItsTools(): void
    {
        $cose = new Cose();

        $this->assertSame($cose->helpers(), $cose->helpers());
        $this->assertSame($cose->cborDecoder(), $cose->cborDecoder());
        $this->assertSame($cose->coseKeyFactory(), $cose->coseKeyFactory());
        $this->assertSame($cose->coseSign1Factory(), $cose->coseSign1Factory());
        $this->assertSame($cose->coseSign1Verifier(), $cose->coseSign1Verifier());
    }


    public function testDecodesWithTheLimitsGiven(): void
    {
        $this->expectException(CborException::class);
        $this->expectExceptionMessage('more than 1 octets');

        (new Cose(new DecodingLimits(maxBytes: 1)))->cborDecoder()->decode("\x18\x18");
    }
}
