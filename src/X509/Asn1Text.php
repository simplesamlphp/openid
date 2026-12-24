<?php

declare(strict_types=1);

namespace SimpleSAML\OpenID\X509;

use SpomkyLabs\Pki\ASN1\Element;

/**
 * The text ASN.1 strings hold.
 *
 * @see \SimpleSAML\Test\OpenID\X509\Asn1TextTest
 */
class Asn1Text
{
    /**
     * The text, in UTF-8, the octets of a string of the given ASN.1 type hold; null for a type which holds no text
     * this method reads, or octets which are not valid in their type's encoding. For a PrintableString that is ASCII,
     * of which it may have only some characters: that is left to whoever read it. The decoding has to give the same
     * octets back when encoded again, so that nothing is replaced on the way (mbstring writes a character it can
     * not convert, such as a lone surrogate in a BMPString, as "?", which would equal the text "?").
     */
    public static function decode(int $tag, string $octets): ?string
    {
        $encoding = match ($tag) {
            Element::TYPE_PRINTABLE_STRING, Element::TYPE_IA5_STRING => 'ASCII',
            Element::TYPE_UTF8_STRING => 'UTF-8',
            Element::TYPE_BMP_STRING => 'UCS-2BE',
            Element::TYPE_UNIVERSAL_STRING => 'UCS-4BE',
            default => null,
        };

        if (is_null($encoding) || !mb_check_encoding($octets, $encoding)) {
            return null;
        }

        $text = mb_convert_encoding($octets, 'UTF-8', $encoding);

        if (mb_convert_encoding($text, $encoding, 'UTF-8') !== $octets) {
            return null;
        }

        return $text;
    }
}
