<?php

declare(strict_types=1);

namespace SimpleSAML\Test\OpenID\Helpers;

use DateTimeImmutable as NativeDateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use SimpleSAML\OpenID\Exceptions\InvalidValueException;
use SimpleSAML\OpenID\Helpers\DateTime as DateTimeHelper;
use SimpleSAML\OpenID\Utils\ValueFormatter;

#[CoversClass(DateTimeHelper::class)]
#[UsesClass(ValueFormatter::class)]
final class DateTimeTest extends TestCase
{
    public function testFromXsDateTimeParsesRfc3339ExtendedWithMicrosecondsAndOffset(): void
    {
        $helper = new DateTimeHelper();
        $input = '2024-03-01T12:34:56.123456+02:00';

        $result = $helper->fromXsDateTime($input, new DateTimeZone('UTC'));
        $expected = new NativeDateTimeImmutable($input, new DateTimeZone('UTC'));

        $this->assertSame($expected->getTimestamp(), $result->getTimestamp());
        $this->assertSame($expected->format('u'), $result->format('u')); // microseconds
        $this->assertSame($expected->format('P'), $result->format('P')); // timezone offset
    }


    public function testFromXsDateTimeFallsBackToAtomWithoutMicroseconds(): void
    {
        $helper = new DateTimeHelper();
        $input = '2024-03-01T12:34:56+02:00';

        $result = $helper->fromXsDateTime($input, new DateTimeZone('UTC'));
        $expected = new NativeDateTimeImmutable($input, new DateTimeZone('UTC'));

        $this->assertSame($expected->getTimestamp(), $result->getTimestamp());
        $this->assertSame($expected->format('P'), $result->format('P'));
    }


    public function testFromXsDateTimeFallsBackToConstructorIso8601Zulu(): void
    {
        $helper = new DateTimeHelper();
        $input = '2024-03-01T12:34:56Z';

        $result = $helper->fromXsDateTime($input, new DateTimeZone('Europe/Prague'));
        $expected = new NativeDateTimeImmutable($input, new DateTimeZone('Europe/Prague'));

        $this->assertSame($expected->getTimestamp(), $result->getTimestamp());
        $this->assertSame('+00:00', $result->format('P'));
    }


    public function testFromXsDateTimeUsesProvidedTimezoneWhenInputHasNoOffset(): void
    {
        $helper = new DateTimeHelper();
        $input = '2024-03-01T12:34:56'; // no timezone info in the string
        $tz = new DateTimeZone('UTC');

        $result = $helper->fromXsDateTime($input, $tz);
        $expected = new NativeDateTimeImmutable($input, $tz);

        $this->assertSame($expected->getTimestamp(), $result->getTimestamp());
        $this->assertSame('+00:00', $result->format('P'));
    }


    public function testFromXsDateTimeTakesUtcWhenThereIsNoTimeZone(): void
    {
        $defaultTimeZone = date_default_timezone_get();
        date_default_timezone_set('America/New_York');

        try {
            $result = (new DateTimeHelper())->fromXsDateTime('2024-03-01T12:34:56');
        } finally {
            date_default_timezone_set($defaultTimeZone);
        }

        $this->assertSame('2024-03-01T12:34:56+00:00', $result->format('c'));
    }


    #[DataProvider('xsDateTimeProvider')]
    public function testFromXsDateTimeTakesEveryFormOfADateTime(string $input, string $expected): void
    {
        $this->assertSame($expected, (new DateTimeHelper())->fromXsDateTime($input)->format('c'));
    }


    /**
     * @return \Iterator<string, array{string, string}>
     */
    public static function xsDateTimeProvider(): \Iterator
    {
        yield 'midnight as the end of a day' => ['2024-02-29T24:00:00Z', '2024-03-01T00:00:00+00:00'];
        yield 'many digits of a second' => ['2024-03-01T12:34:56.1234567891234Z', '2024-03-01T12:34:56+00:00'];
        yield 'more of them than PHP can read' => [
            '2024-03-01T12:34:56.' . str_repeat('1', 1000) . 'Z',
            '2024-03-01T12:34:56+00:00',
        ];
        yield 'the largest offset' => ['2024-03-01T12:34:56+14:00', '2024-03-01T12:34:56+14:00'];
        yield 'an offset with minutes' => ['2024-03-01T12:34:56-09:30', '2024-03-01T12:34:56-09:30'];
    }


    #[DataProvider('notXsDateTimeProvider')]
    public function testFromXsDateTimeRefusesWhatIsNotADateTime(string $input): void
    {
        $this->expectException(InvalidValueException::class);
        $this->expectExceptionMessage('Not an XML Schema dateTime');

        (new DateTimeHelper())->fromXsDateTime($input);
    }


    /**
     * @return \Iterator<string, array{string}>
     */
    public static function notXsDateTimeProvider(): \Iterator
    {
        yield 'nothing' => [''];
        yield 'a word for a date' => ['tomorrow'];
        yield 'an interval' => ['+100 years'];
        yield 'a timestamp' => ['@1709296496'];
        yield 'a date alone' => ['2024-03-01'];
        yield 'a space for the T' => ['2024-03-01 12:34:56Z'];
        yield 'an interval after a date' => ['2024-03-01T12:34:56Z +1 year'];
        yield 'a line break at the end' => ["2024-03-01T12:34:56Z\n"];
        yield 'a day which the month does not have' => ['2024-02-30T12:34:56Z'];
        yield 'a month which there is not' => ['2024-13-01T12:34:56Z'];
        yield 'an hour which there is not' => ['2024-03-01T25:00:00Z'];
        yield 'a time after the end of the day' => ['2024-03-01T24:00:01Z'];
        yield 'the name of a time zone' => ['2024-03-01T12:34:56 Europe/Zagreb'];
        yield 'an offset without minutes' => ['2024-03-01T12:34:56+02'];
    }


    public function testGetUtcReturnsDateInUtc(): void
    {
        $helper = new DateTimeHelper();
        $input = '2024-03-01 12:00:00';

        $result = $helper->getUtc($input);
        $expected = new NativeDateTimeImmutable($input, new DateTimeZone('UTC'));

        $this->assertSame($expected->getTimestamp(), $result->getTimestamp());
        $this->assertSame('+00:00', $result->format('P'));
    }


    public function testFromTimestampCreatesUtcDateTime(): void
    {
        $helper = new DateTimeHelper();
        $timestamp = 1_728_000; // 20 days after epoch

        $result = $helper->fromTimestamp($timestamp);

        $this->assertSame($timestamp, $result->getTimestamp());
        $this->assertSame('+00:00', $result->format('P'));
    }
}
