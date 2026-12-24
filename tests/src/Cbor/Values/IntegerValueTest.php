<?php

declare(strict_types=1);

namespace SimpleSAML\Test\OpenID\Cbor\Values;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use SimpleSAML\OpenID\Cbor\MajorTypeEnum;
use SimpleSAML\OpenID\Cbor\Values\IntegerValue;

#[CoversClass(IntegerValue::class)]
#[UsesClass(MajorTypeEnum::class)]
final class IntegerValueTest extends TestCase
{
    #[TestWith([0, '00'])]
    #[TestWith([-1, '20'])]
    #[TestWith([-24, '37'])]
    #[TestWith([-25, '3818'])]
    #[TestWith([-256, '38ff'])]
    #[TestWith([-257, '390100'])]
    #[TestWith([PHP_INT_MAX, '1b7fffffffffffffff'])]
    #[TestWith([PHP_INT_MIN, '3b7fffffffffffffff'])]
    public function testEncodesTheWholeRangeOfInt(int $value, string $expected): void
    {
        $integer = new IntegerValue($value);

        $this->assertSame($value, $integer->getValue());
        $this->assertSame($expected, bin2hex($integer->toCbor()));
    }
}
