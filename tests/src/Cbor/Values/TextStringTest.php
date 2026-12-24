<?php

declare(strict_types=1);

namespace SimpleSAML\Test\OpenID\Cbor\Values;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use SimpleSAML\OpenID\Cbor\MajorTypeEnum;
use SimpleSAML\OpenID\Cbor\Values\TextString;
use SimpleSAML\OpenID\Exceptions\CborException;

#[CoversClass(TextString::class)]
#[UsesClass(MajorTypeEnum::class)]
final class TextStringTest extends TestCase
{
    public function testHasItsLengthInOctets(): void
    {
        $textString = new TextString("\u{6c34}");

        $this->assertSame("\u{6c34}", $textString->getValue());
        $this->assertSame('63e6b0b4', bin2hex($textString->toCbor()));
    }


    #[TestWith(["\xff"])]
    #[TestWith(["Kr\xe8ko"])]
    #[TestWith(["\xed\xa0\x80"])]
    #[TestWith(["\xe6\xb0"])]
    public function testRefusesToBeAnythingButUtf8(string $value): void
    {
        $this->expectException(CborException::class);

        new TextString($value);
    }
}
