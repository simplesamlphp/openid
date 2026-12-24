<?php

declare(strict_types=1);

namespace SimpleSAML\Test\OpenID\Cbor\Values;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use SimpleSAML\OpenID\Cbor\MajorTypeEnum;
use SimpleSAML\OpenID\Cbor\TagEnum;
use SimpleSAML\OpenID\Cbor\Values\ArrayValue;
use SimpleSAML\OpenID\Cbor\Values\NullValue;
use SimpleSAML\OpenID\Cbor\Values\TaggedValue;
use SimpleSAML\OpenID\Exceptions\CborException;

#[CoversClass(TaggedValue::class)]
#[UsesClass(ArrayValue::class)]
#[UsesClass(MajorTypeEnum::class)]
#[UsesClass(NullValue::class)]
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
     * A TaggedValue takes any content, also what these tags can not have.
     */
    #[TestWith([TagEnum::DateTime])]
    #[TestWith([TagEnum::FullDate])]
    #[TestWith([TagEnum::EmbeddedCbor])]
    public function testRefusesATagWithAClassOfItsOwn(TagEnum $tag): void
    {
        $this->expectException(CborException::class);

        new TaggedValue($tag, new NullValue());
    }
}
