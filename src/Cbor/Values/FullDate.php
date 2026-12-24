<?php

declare(strict_types=1);

namespace SimpleSAML\OpenID\Cbor\Values;

use SimpleSAML\OpenID\Cbor\MajorTypeEnum;
use SimpleSAML\OpenID\Cbor\TagEnum;
use SimpleSAML\OpenID\Exceptions\CborException;

/**
 * A date without a time, tag 1004: the text of an RFC 3339 "full-date" (RFC 8943 section 2.1), a day the Gregorian
 * calendar has.
 *
 * @see \SimpleSAML\Test\OpenID\Cbor\Values\FullDateTest
 */
class FullDate implements CborValueInterface
{
    /**
     * @throws \SimpleSAML\OpenID\Exceptions\CborException
     */
    public function __construct(
        protected readonly string $text,
    ) {
        if (!self::isFullDate($text)) {
            throw new CborException('The text of a CBOR date (tag 1004) is not one.');
        }
    }


    public static function isFullDate(string $text): bool
    {
        if (preg_match('/^([0-9]{4})-([0-9]{2})-([0-9]{2})\z/', $text, $parts) !== 1) {
            return false;
        }

        // checkdate() knows no year 0, which has the calendar of the year 2000.
        return checkdate((int)$parts[2], (int)$parts[3], (int)$parts[1] ?: 2000);
    }


    /**
     * The date, such as "2026-12-24".
     */
    public function getText(): string
    {
        return $this->text;
    }


    public function toCbor(): string
    {
        return MajorTypeEnum::Tag->encodeHead(TagEnum::FullDate->value) . (new TextString($this->text))->toCbor();
    }
}
