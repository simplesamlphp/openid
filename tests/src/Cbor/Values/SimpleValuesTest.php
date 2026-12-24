<?php

declare(strict_types=1);

namespace SimpleSAML\Test\OpenID\Cbor\Values;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use SimpleSAML\OpenID\Cbor\MajorTypeEnum;
use SimpleSAML\OpenID\Cbor\Values\BooleanValue;
use SimpleSAML\OpenID\Cbor\Values\NullValue;

#[CoversClass(BooleanValue::class)]
#[CoversClass(NullValue::class)]
#[UsesClass(MajorTypeEnum::class)]
final class SimpleValuesTest extends TestCase
{
    public function testEncodesEachInItsInitialByte(): void
    {
        $this->assertSame('f4', bin2hex((new BooleanValue(false))->toCbor()));
        $this->assertSame('f5', bin2hex((new BooleanValue(true))->toCbor()));
        $this->assertSame('f6', bin2hex((new NullValue())->toCbor()));
        $this->assertTrue((new BooleanValue(true))->getValue());
        $this->assertFalse((new BooleanValue(false))->getValue());
    }
}
