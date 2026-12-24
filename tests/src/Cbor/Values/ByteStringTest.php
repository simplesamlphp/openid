<?php

declare(strict_types=1);

namespace SimpleSAML\Test\OpenID\Cbor\Values;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use SimpleSAML\OpenID\Cbor\MajorTypeEnum;
use SimpleSAML\OpenID\Cbor\Values\ByteString;

#[CoversClass(ByteString::class)]
#[UsesClass(MajorTypeEnum::class)]
final class ByteStringTest extends TestCase
{
    public function testHoldsAnyOctets(): void
    {
        $byteString = new ByteString("\xff\x00");

        $this->assertSame("\xff\x00", $byteString->getValue());
        $this->assertSame('42ff00', bin2hex($byteString->toCbor()));
        $this->assertSame('5818' . str_repeat('00', 24), bin2hex((new ByteString(str_repeat("\0", 24)))->toCbor()));
    }
}
