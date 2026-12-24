<?php

declare(strict_types=1);

namespace SimpleSAML\Test\OpenID\Cbor\Values;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use SimpleSAML\OpenID\Cbor\MajorTypeEnum;
use SimpleSAML\OpenID\Cbor\Values\ByteString;
use SimpleSAML\OpenID\Cbor\Values\EmbeddedCbor;
use SimpleSAML\OpenID\Cbor\Values\IntegerValue;

#[CoversClass(EmbeddedCbor::class)]
#[UsesClass(ByteString::class)]
#[UsesClass(IntegerValue::class)]
#[UsesClass(MajorTypeEnum::class)]
final class EmbeddedCborTest extends TestCase
{
    public function testEmbedsAValueInItsDeterministicEncoding(): void
    {
        $value = new IntegerValue(1);
        $embedded = EmbeddedCbor::fromValue($value);

        $this->assertSame($value, $embedded->getValue());
        $this->assertSame('01', bin2hex($embedded->getEmbeddedBytes()));
        $this->assertSame('d8184101', bin2hex($embedded->toCbor()));
    }


    public function testGivesBackTheOctetsItWasReceivedIn(): void
    {
        $embedded = EmbeddedCbor::fromReceived(new IntegerValue(1), "\x18\x01", "\xd8\x18\x58\x02\x18\x01");

        $this->assertSame('1801', bin2hex($embedded->getEmbeddedBytes()));
        $this->assertSame('d81858021801', bin2hex($embedded->toCbor()));
    }
}
