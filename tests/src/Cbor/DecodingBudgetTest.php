<?php

declare(strict_types=1);

namespace SimpleSAML\Test\OpenID\Cbor;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use SimpleSAML\OpenID\Cbor\DecodingBudget;
use SimpleSAML\OpenID\Cbor\DecodingLimits;
use SimpleSAML\OpenID\Exceptions\CborException;

#[CoversClass(DecodingBudget::class)]
#[UsesClass(DecodingLimits::class)]
final class DecodingBudgetTest extends TestCase
{
    public function testAddsUpWhatIsSpent(): void
    {
        $budget = new DecodingBudget(new DecodingLimits(maxBytes: 10));
        $budget->spendBytes(4);
        $budget->spendBytes(6);
        $budget->spendBytes(0);

        $this->expectException(CborException::class);
        $this->expectExceptionMessage('more than 10 octets');

        $budget->spendBytes(1);
    }


    public function testDoesNotOverflow(): void
    {
        $budget = new DecodingBudget(new DecodingLimits(maxBytes: PHP_INT_MAX));
        $budget->spendBytes(1);

        $this->expectException(CborException::class);

        $budget->spendBytes(PHP_INT_MAX);
    }


    public function testGivesNothingBackForANegativeCount(): void
    {
        $budget = new DecodingBudget(new DecodingLimits(maxBytes: 10));

        try {
            $budget->spendBytes(-1);
            $this->fail('A negative count was taken.');
        } catch (CborException $cborException) {
            $this->assertStringContainsString('never negative', $cborException->getMessage());
        }

        $this->expectException(CborException::class);
        $this->expectExceptionMessage('more than 10 octets');

        $budget->spendBytes(11);
    }


    public function testCountsItemsUpToTheirDepth(): void
    {
        $budget = new DecodingBudget(new DecodingLimits(maxDepth: 2, maxItems: 5));
        $budget->spendItem(1);
        $budget->spendItem(2);

        $this->expectException(CborException::class);
        $this->expectExceptionMessage('deeper than 2 levels');

        $budget->spendItem(3);
    }


    public function testCountsItems(): void
    {
        $budget = new DecodingBudget(new DecodingLimits(maxItems: 2));
        $budget->spendItem(1);
        $budget->spendItem(1);

        $this->expectException(CborException::class);
        $this->expectExceptionMessage('more than 2 data items');

        $budget->spendItem(1);
    }


    public function testCountsTags(): void
    {
        $budget = new DecodingBudget(new DecodingLimits(maxTags: 1));
        $budget->spendTag();

        $this->expectException(CborException::class);
        $this->expectExceptionMessage('more than 1 tags');

        $budget->spendTag();
    }
}
