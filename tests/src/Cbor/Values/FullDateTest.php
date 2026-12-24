<?php

declare(strict_types=1);

namespace SimpleSAML\Test\OpenID\Cbor\Values;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use SimpleSAML\OpenID\Cbor\MajorTypeEnum;
use SimpleSAML\OpenID\Cbor\Values\FullDate;
use SimpleSAML\OpenID\Cbor\Values\TextString;
use SimpleSAML\OpenID\Exceptions\CborException;

#[CoversClass(FullDate::class)]
#[UsesClass(MajorTypeEnum::class)]
#[UsesClass(TextString::class)]
final class FullDateTest extends TestCase
{
    #[TestWith(['1940-10-09'])]
    #[TestWith(['2024-02-29'])]
    #[TestWith(['0000-02-29'])]
    #[TestWith(['9999-12-31'])]
    public function testHoldsADayOfTheCalendar(string $text): void
    {
        $date = new FullDate($text);

        $this->assertSame($text, $date->getText());
        $this->assertSame('d903ec6a' . bin2hex($text), bin2hex($date->toCbor()));
    }


    #[TestWith([''])]
    #[TestWith(['1940-10-9'])]
    #[TestWith(['1940-13-01'])]
    #[TestWith(['1940-00-01'])]
    #[TestWith(['1940-10-32'])]
    #[TestWith(['1940-10-00'])]
    #[TestWith(['2023-02-29'])]
    #[TestWith(['1900-02-29'])]
    #[TestWith(["1940-10-09\n"])]
    #[TestWith(['1940-10-09T00:00:00Z'])]
    #[TestWith(['19401009'])]
    public function testRefusesTextWhichIsNoDate(string $text): void
    {
        $this->expectException(CborException::class);

        new FullDate($text);
    }
}
