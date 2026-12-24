<?php

declare(strict_types=1);

namespace SimpleSAML\Test\OpenID\Cbor\Values;

use DateTimeImmutable;
use DateTimeInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use SimpleSAML\OpenID\Cbor\MajorTypeEnum;
use SimpleSAML\OpenID\Cbor\Values\DateTimeValue;
use SimpleSAML\OpenID\Cbor\Values\FullDate;
use SimpleSAML\OpenID\Cbor\Values\TextString;
use SimpleSAML\OpenID\Exceptions\CborException;

#[CoversClass(DateTimeValue::class)]
#[UsesClass(FullDate::class)]
#[UsesClass(MajorTypeEnum::class)]
#[UsesClass(TextString::class)]
final class DateTimeValueTest extends TestCase
{
    #[TestWith(['2026-12-24T13:00:00+00:00', '2026-12-24T13:00:00Z'])]
    #[TestWith(['2026-12-31T23:30:00-01:00', '2027-01-01T00:30:00Z'])]
    #[TestWith(['2026-12-24T13:00:00.999999Z', '2026-12-24T13:00:00Z'])]
    #[TestWith(['1969-12-31T23:59:59.5Z', '1969-12-31T23:59:59Z'])]
    #[TestWith(['0000-01-01T00:00:00Z', '0000-01-01T00:00:00Z'])]
    #[TestWith(['9999-12-31T23:59:59Z', '9999-12-31T23:59:59Z'])]
    public function testWritesAMomentInUtcAndWholeSeconds(string $moment, string $expected): void
    {
        $value = DateTimeValue::fromDateTime(new DateTimeImmutable($moment));

        $this->assertSame($expected, $value->getText());
        $this->assertSame('c074' . bin2hex($expected), bin2hex($value->toCbor()));
        $this->assertSame($expected, $value->getDateTime()->format('Y-m-d\TH:i:s\Z'));
        $this->assertSame('000000', $value->getDateTime()->format('u'));
    }


    /**
     * The year is that of the moment in UTC, not of the time zone it was given in.
     */
    #[TestWith(['9999-12-31T23:59:59-01:00'])]
    #[TestWith(['0000-01-01T00:00:00+01:00'])]
    public function testRefusesAMomentWhoseYearHasNoFourDigits(string $moment): void
    {
        $this->expectException(CborException::class);
        $this->expectExceptionMessage('four digits');

        DateTimeValue::fromDateTime(new DateTimeImmutable($moment));
    }


    #[TestWith(['2013-03-21T20:04:00Z', '2013-03-21T20:04:00+00:00'])]
    #[TestWith(['2013-03-21T20:04:00.25+01:30', '2013-03-21T20:04:00+01:30'])]
    #[TestWith(['2024-02-29T00:00:00-23:59', '2024-02-29T00:00:00-23:59'])]
    public function testReadsAnRfc3339DateTimeAndKeepsItsText(string $text, string $expected): void
    {
        $value = new DateTimeValue($text);

        $this->assertSame($text, $value->getText());
        $this->assertSame($expected, $value->getDateTime()->format(DateTimeInterface::ATOM));
        $this->assertSame(bin2hex($text), substr(bin2hex($value->toCbor()), -2 * strlen($text)));
    }


    /**
     * PHP itself rounds the first up to 20:04:01, and reads the second as a moment in the year -290264.
     */
    #[TestWith(['9', 18, '999999'])]
    #[TestWith(['1', 1000, '111111'])]
    #[TestWith(['5', 1, '500000'])]
    #[TestWith(['1234567', 1, '123456'])]
    public function testCutsAFractionOffAfterTheMicroseconds(string $digits, int $count, string $expected): void
    {
        $text = '2013-03-21T20:04:00.' . str_repeat($digits, $count) . 'Z';
        $value = new DateTimeValue($text);

        $this->assertSame('2013-03-21T20:04:00.' . $expected, $value->getDateTime()->format('Y-m-d\TH:i:s.u'));
        $this->assertSame($text, $value->getText());
    }


    /**
     * A leap second is refused too: PHP has no moment for it, and would read the next second.
     */
    #[TestWith([''])]
    #[TestWith(['2016-12-31T23:59:60Z'])]
    #[TestWith(['2013-03-21T20:04:60Z'])]
    #[TestWith(['yesterday'])]
    #[TestWith(['2013-03-21'])]
    #[TestWith(['2013-03-21T20:04:00'])]
    #[TestWith(['2013-03-21 20:04:00Z'])]
    #[TestWith(['2013-03-21t20:04:00Z'])]
    #[TestWith(['2013-03-21T20:04:00z'])]
    #[TestWith(["2013-03-21T20:04:00Z\n"])]
    #[TestWith(['2013-03-21T20:04Z'])]
    #[TestWith(['2013-03-21T20:04:00.Z'])]
    #[TestWith(['2013-02-29T20:04:00Z'])]
    #[TestWith(['2013-13-01T20:04:00Z'])]
    #[TestWith(['2013-03-21T24:00:00Z'])]
    #[TestWith(['2013-03-21T20:60:00Z'])]
    #[TestWith(['2013-03-21T20:04:61Z'])]
    #[TestWith(['2013-03-21T20:04:00+0100'])]
    #[TestWith(['2013-03-21T20:04:00+24:00'])]
    #[TestWith(['2013-03-21T20:04:00+01:60'])]
    #[TestWith(['12013-03-21T20:04:00Z'])]
    public function testRefusesTextWhichIsNoDateTime(string $text): void
    {
        $this->expectException(CborException::class);

        new DateTimeValue($text);
    }
}
