<?php

declare(strict_types=1);

namespace SimpleSAML\Test\OpenID\Cbor\Values;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use SimpleSAML\OpenID\Cbor\MajorTypeEnum;
use SimpleSAML\OpenID\Cbor\Values\ArrayValue;
use SimpleSAML\OpenID\Cbor\Values\IntegerValue;

#[CoversClass(ArrayValue::class)]
#[UsesClass(IntegerValue::class)]
#[UsesClass(MajorTypeEnum::class)]
final class ArrayValueTest extends TestCase
{
    public function testKeepsItsValuesInOrder(): void
    {
        $first = new IntegerValue(2);
        $second = new IntegerValue(1);
        $array = new ArrayValue($first, $second);

        $this->assertSame([$first, $second], $array->getValues());
        $this->assertSame($second, $array->get(1));
        $this->assertNull($array->get(2));
        $this->assertCount(2, $array);
        $this->assertSame('820201', bin2hex($array->toCbor()));
    }
}
