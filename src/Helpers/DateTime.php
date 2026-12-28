<?php

declare(strict_types=1);

namespace SimpleSAML\OpenID\Helpers;

use DateTimeImmutable;
use DateTimeZone;
use SimpleSAML\OpenID\Exceptions\InvalidValueException;
use SimpleSAML\OpenID\Utils\ValueFormatter;

/**
 * @see \SimpleSAML\Test\OpenID\Helpers\DateTimeTest
 */
class DateTime
{
    /**
     * A date and time as XML Schema has it, with a year from 0001 to 9999, as PHP can read them. Without a pattern of
     * our own PHP would take the expressions of strtotime() as well ("tomorrow", "+1 year"), and make another date out
     * of one there isn't (February 30).
     */
    protected const XS_DATE_TIME_PATTERN = '/^(?<year>[0-9]{4})-(?<month>[0-9]{2})-(?<day>[0-9]{2})' .
    'T(?:(?:[01][0-9]|2[0-3]):[0-5][0-9]:[0-5][0-9](?:\.[0-9]+)?|24:00:00(?:\.0+)?)' .
    '(?:Z|[+-](?:(?:0[0-9]|1[0-3]):[0-5][0-9]|14:00))?\z/';


    /**
     * @see https://www.w3.org/TR/xmlschema11-2/#dateTime
     *
     * @param ?\DateTimeZone $tz For an input without a time zone of its own, UTC if not given.
     * @throws \SimpleSAML\OpenID\Exceptions\InvalidValueException When it is not an XML Schema dateTime.
     * @throws \Exception
     */
    public function fromXsDateTime(string $input, ?DateTimeZone $tz = null): DateTimeImmutable
    {
        if (
            preg_match(self::XS_DATE_TIME_PATTERN, $input, $parts) !== 1 ||
            !checkdate((int)$parts['month'], (int)$parts['day'], (int)$parts['year'])
        ) {
            throw new InvalidValueException(
                sprintf('Not an XML Schema dateTime: %s.', ValueFormatter::format($input)),
            );
        }

        // PHP has microseconds, and makes another date out of a fraction with hundreds of digits.
        $input = (string)preg_replace('/(\.[0-9]{6})[0-9]+/', '$1', $input);

        return new DateTimeImmutable($input, $tz ?? new DateTimeZone('UTC'));
    }


    /**
     * @throws \Exception
     */
    public function getUtc(string $datetime = 'now'): DateTimeImmutable
    {
        return new DateTimeImmutable($datetime, new DateTimeZone('UTC'));
    }


    /**
     * @throws \Exception
     */
    public function fromTimestamp(int $timestamp): DateTimeImmutable
    {
        return $this->getUtc()->setTimestamp($timestamp);
    }
}
