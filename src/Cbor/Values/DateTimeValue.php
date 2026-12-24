<?php

declare(strict_types=1);

namespace SimpleSAML\OpenID\Cbor\Values;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use SimpleSAML\OpenID\Cbor\MajorTypeEnum;
use SimpleSAML\OpenID\Cbor\TagEnum;
use SimpleSAML\OpenID\Exceptions\CborException;
use Throwable;

/**
 * A date and time, tag 0: the text of an RFC 3339 "date-time" with an upper case "T", and an upper case "Z" where it
 * has no offset (RFC 8949 section 3.4.1, by RFC 4287 section 3.3). A leap second, with the seconds at 60, is refused
 * although RFC 3339 has it: PHP has no moment for one.
 *
 * @see \SimpleSAML\Test\OpenID\Cbor\Values\DateTimeValueTest
 */
class DateTimeValue implements CborValueInterface
{
    protected const PATTERN = '/^(?<date>[0-9]{4}-[0-9]{2}-[0-9]{2})T(?<hour>[0-9]{2}):(?<minute>[0-9]{2}):' .
    '(?<second>[0-9]{2})(?:\.(?<fraction>[0-9]+))?' .
    '(?<offset>Z|[+-](?<offsetHour>[0-9]{2}):(?<offsetMinute>[0-9]{2}))\z/';


    protected readonly DateTimeImmutable $dateTime;


    /**
     * @throws \SimpleSAML\OpenID\Exceptions\CborException
     */
    public function __construct(
        protected readonly string $text,
    ) {
        if (
            preg_match(self::PATTERN, $text, $parts) !== 1 ||
            !FullDate::isFullDate($parts['date']) ||
            (int)$parts['hour'] > 23 ||
            (int)$parts['minute'] > 59 ||
            (int)$parts['second'] > 59 ||
            (int)($parts['offsetHour'] ?? 0) > 23 ||
            (int)($parts['offsetMinute'] ?? 0) > 59
        ) {
            throw new CborException('The text of a CBOR date and time (tag 0) is not one.');
        }

        try {
            // PHP rounds a long fraction up to the next second, and from some 300 digits on it reads another year.
            $this->dateTime = new DateTimeImmutable(sprintf(
                '%sT%s:%s:%s.%s%s',
                $parts['date'],
                $parts['hour'],
                $parts['minute'],
                $parts['second'],
                str_pad(substr($parts['fraction'], 0, 6), 6, '0'),
                $parts['offset'],
            ));
        } catch (Throwable $throwable) {
            throw new CborException(
                'Unable to read a CBOR date and time (tag 0).',
                (int)$throwable->getCode(),
                $throwable,
            );
        }
    }


    /**
     * The moment in UTC and whole seconds, such as "2026-12-24T13:00:00Z". A fraction of a second is cut off, so the
     * text is never later than the moment given.
     *
     * @throws \SimpleSAML\OpenID\Exceptions\CborException For a year the text has no four digits for.
     */
    public static function fromDateTime(DateTimeInterface $dateTime): self
    {
        $utc = DateTimeImmutable::createFromInterface($dateTime)->setTimezone(new DateTimeZone('UTC'));

        if (preg_match('/^[0-9]{4}\z/', $utc->format('Y')) !== 1) {
            throw new CborException('A CBOR date and time (tag 0) has a year of four digits.');
        }

        return new self($utc->format('Y-m-d\TH:i:s\Z'));
    }


    /**
     * The text as it was received, or as fromDateTime() wrote it.
     */
    public function getText(): string
    {
        return $this->text;
    }


    /**
     * The moment the text names, cut off after the microseconds.
     */
    public function getDateTime(): DateTimeImmutable
    {
        return $this->dateTime;
    }


    public function toCbor(): string
    {
        return MajorTypeEnum::Tag->encodeHead(TagEnum::DateTime->value) . (new TextString($this->text))->toCbor();
    }
}
