<?php

declare(strict_types=1);

namespace SimpleSAML\OpenID\Cbor;

use SimpleSAML\OpenID\Exceptions\CborException;

/**
 * The major types of RFC 8949 section 3.1, the three high-order bits of the byte every data item starts with.
 *
 * @see \SimpleSAML\Test\OpenID\Cbor\MajorTypeEnumTest
 */
enum MajorTypeEnum: int
{
    case UnsignedInteger = 0;

    case NegativeInteger = 1;

    case ByteString = 2;

    case TextString = 3;

    case Array = 4;

    case Map = 5;

    case Tag = 6;

    case SimpleOrFloat = 7;


    /**
     * The head of a data item: its major type and its argument, which is the value of an unsigned integer, -1 minus
     * the value of a negative one, the length of a string, an array or a map, or the number of a tag. The argument
     * takes the shortest form that holds it, as RFC 8949 section 4.2.1 has deterministic encoding use. For
     * SimpleOrFloat it is a simple value, and only those in the initial octet are written, not floating-point numbers.
     *
     * @throws \SimpleSAML\OpenID\Exceptions\CborException
     */
    public function encodeHead(int $argument): string
    {
        if ($argument < 0) {
            throw new CborException('The argument of a CBOR data item is never negative.');
        }

        if ($this === self::SimpleOrFloat && $argument > 23) {
            throw new CborException('CBOR simple values over 23 are not supported.');
        }

        $majorType = $this->value << 5;

        return match (true) {
            $argument < 24 => pack('C', $majorType | $argument),
            $argument <= 0xff => pack('CC', $majorType | 24, $argument),
            $argument <= 0xffff => pack('Cn', $majorType | 25, $argument),
            $argument <= 0xffffffff => pack('CN', $majorType | 26, $argument),
            default => pack('CJ', $majorType | 27, $argument),
        };
    }
}
