<?php

declare(strict_types=1);

namespace SimpleSAML\Test\OpenID\X509;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use SimpleSAML\OpenID\X509\Asn1Text;
use SpomkyLabs\Pki\ASN1\Element;

#[CoversClass(Asn1Text::class)]
final class Asn1TextTest extends TestCase
{
    #[TestWith([Element::TYPE_PRINTABLE_STRING, 'AB', 'AB'])]
    #[TestWith([Element::TYPE_IA5_STRING, 'a@b', 'a@b'])]
    #[TestWith([Element::TYPE_UTF8_STRING, "\u{010d}", "\u{010d}"])]
    #[TestWith([Element::TYPE_BMP_STRING, "\x01\x0d", "\u{010d}"])]
    #[TestWith([Element::TYPE_UNIVERSAL_STRING, "\x00\x00\x01\x0d", "\u{010d}"])]
    #[TestWith([Element::TYPE_T61_STRING, 'AB', null])]
    #[TestWith([Element::TYPE_IA5_STRING, "\xc4\x8d", null])]
    #[TestWith([Element::TYPE_UTF8_STRING, "\xff", null])]
    #[TestWith([Element::TYPE_BMP_STRING, "\xd8\x00", null])]
    #[TestWith([Element::TYPE_BMP_STRING, "\x01", null])]
    public function testReadsTheTextOfAString(int $tag, string $octets, ?string $expected): void
    {
        $this->assertSame($expected, Asn1Text::decode($tag, $octets));
    }
}
