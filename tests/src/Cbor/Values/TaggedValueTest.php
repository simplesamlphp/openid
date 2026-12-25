<?php

declare(strict_types=1);

namespace SimpleSAML\Test\OpenID\Cbor\Values;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use SimpleSAML\OpenID\Cbor\MajorTypeEnum;
use SimpleSAML\OpenID\Cbor\TagEnum;
use SimpleSAML\OpenID\Cbor\Values\ArrayValue;
use SimpleSAML\OpenID\Cbor\Values\ByteString;
use SimpleSAML\OpenID\Cbor\Values\CborValueInterface;
use SimpleSAML\OpenID\Cbor\Values\NullValue;
use SimpleSAML\OpenID\Cbor\Values\TaggedValue;
use SimpleSAML\OpenID\Cbor\Values\TextString;
use SimpleSAML\OpenID\Exceptions\CborException;

#[CoversClass(TaggedValue::class)]
#[UsesClass(ArrayValue::class)]
#[UsesClass(ByteString::class)]
#[UsesClass(MajorTypeEnum::class)]
#[UsesClass(NullValue::class)]
#[UsesClass(TextString::class)]
final class TaggedValueTest extends TestCase
{
    public function testPutsTheTagBeforeItsContent(): void
    {
        $content = new ArrayValue();
        $tagged = new TaggedValue(TagEnum::CoseSign1, $content);

        $this->assertSame(TagEnum::CoseSign1, $tagged->getTag());
        $this->assertSame($content, $tagged->getContent());
        $this->assertSame('d280', bin2hex($tagged->toCbor()));
    }


    /**
     * @return \Iterator<
     *     string,
     *     array{\SimpleSAML\OpenID\Cbor\TagEnum, \SimpleSAML\OpenID\Cbor\Values\CborValueInterface}
     * >
     */
    public static function tagWithAClassOfItsOwnProvider(): \Iterator
    {
        yield 'a date and time' => [TagEnum::DateTime, new TextString('2026-12-24T13:00:00Z')];
        yield 'a full date' => [TagEnum::FullDate, new TextString('2026-12-24')];
        yield 'an embedded item' => [TagEnum::EmbeddedCbor, new ByteString("\x01")];
        yield 'content the tag can not have' => [TagEnum::EmbeddedCbor, new NullValue()];
    }


    /**
     * Whatever the content is: a TaggedValue takes any, also what these tags can not have.
     */
    #[DataProvider('tagWithAClassOfItsOwnProvider')]
    public function testRefusesATagWithAClassOfItsOwn(TagEnum $tag, CborValueInterface $content): void
    {
        $this->expectException(CborException::class);

        new TaggedValue($tag, $content);
    }
}
