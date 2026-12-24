<?php

declare(strict_types=1);

namespace SimpleSAML\Test\OpenID;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use SimpleSAML\OpenID\Cbor;
use SimpleSAML\OpenID\Cbor\ByteReader;
use SimpleSAML\OpenID\Cbor\Decoder;
use SimpleSAML\OpenID\Cbor\DecodingBudget;
use SimpleSAML\OpenID\Cbor\DecodingLimits;
use SimpleSAML\OpenID\Cbor\MajorTypeEnum;
use SimpleSAML\OpenID\Cbor\Values\ByteString;
use SimpleSAML\OpenID\Cbor\Values\IntegerValue;
use SimpleSAML\OpenID\Exceptions\CborException;

#[CoversClass(Cbor::class)]
#[UsesClass(ByteReader::class)]
#[UsesClass(ByteString::class)]
#[UsesClass(Decoder::class)]
#[UsesClass(DecodingBudget::class)]
#[UsesClass(DecodingLimits::class)]
#[UsesClass(IntegerValue::class)]
#[UsesClass(MajorTypeEnum::class)]
final class CborTest extends TestCase
{
    public function testGivesOneDecoderWithinTheGivenLimits(): void
    {
        $cbor = new Cbor(new DecodingLimits(maxBytes: 1));

        $this->assertSame($cbor->decoder(), $cbor->decoder());
        $this->assertEquals(new IntegerValue(1), $cbor->decoder()->decode("\x01"));

        $this->expectException(CborException::class);
        $this->expectExceptionMessage('more than 1 octets');

        $cbor->decoder()->decode("\x18\x18");
    }


    public function testHasDefaultLimits(): void
    {
        // A byte string which takes 5 octets more than it holds.
        $atTheLimit = "\x5a" . pack('N', 4194299) . str_repeat("\0", 4194299);
        $this->assertInstanceOf(ByteString::class, (new Cbor())->decoder()->decode($atTheLimit));

        $this->expectException(CborException::class);
        $this->expectExceptionMessage('more than 4194304 octets');

        (new Cbor())->decoder()->decode("\x5a" . pack('N', 4194300) . str_repeat("\0", 4194300));
    }
}
