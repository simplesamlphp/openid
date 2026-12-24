<?php

declare(strict_types=1);

namespace SimpleSAML\Test\OpenID\Cbor;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use SimpleSAML\OpenID\Cbor\DecodingLimits;
use SimpleSAML\OpenID\Exceptions\CborException;

#[CoversClass(DecodingLimits::class)]
final class DecodingLimitsTest extends TestCase
{
    public function testHoldsWhatItIsGiven(): void
    {
        $limits = new DecodingLimits(1, 2, 3, 0);

        $this->assertSame([1, 2, 3, 0], [$limits->maxBytes, $limits->maxDepth, $limits->maxItems, $limits->maxTags]);
    }


    public function testHasDefaults(): void
    {
        $this->assertEquals(new DecodingLimits(4194304, 32, 20000, 2000), new DecodingLimits());
    }


    #[TestWith([0, 1, 1, 0])]
    #[TestWith([1, 0, 1, 0])]
    #[TestWith([1, 1, 0, 0])]
    #[TestWith([1, 1, 1, -1])]
    public function testRefusesALimitNoDataItemFits(int $bytes, int $depth, int $items, int $tags): void
    {
        $this->expectException(CborException::class);

        new DecodingLimits($bytes, $depth, $items, $tags);
    }


    public function testRefusesADepthTheStackMayNotHold(): void
    {
        $this->assertSame(64, (new DecodingLimits(maxDepth: 64))->maxDepth);

        $this->expectException(CborException::class);
        $this->expectExceptionMessage('deeper than 64 levels');

        new DecodingLimits(maxDepth: 65);
    }
}
