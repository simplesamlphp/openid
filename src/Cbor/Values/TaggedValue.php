<?php

declare(strict_types=1);

namespace SimpleSAML\OpenID\Cbor\Values;

use SimpleSAML\OpenID\Cbor\MajorTypeEnum;
use SimpleSAML\OpenID\Cbor\TagEnum;
use SimpleSAML\OpenID\Exceptions\CborException;

/**
 * A tag with its content, for the tags without a class of their own.
 *
 * @see \SimpleSAML\Test\OpenID\Cbor\Values\TaggedValueTest
 */
class TaggedValue implements CborValueInterface
{
    /**
     * @throws \SimpleSAML\OpenID\Exceptions\CborException For a tag which has a class of its own: DateTimeValue,
     * FullDate or EmbeddedCbor.
     */
    public function __construct(
        protected readonly TagEnum $tag,
        protected readonly CborValueInterface $content,
    ) {
        if (in_array($tag, [TagEnum::DateTime, TagEnum::FullDate, TagEnum::EmbeddedCbor], true)) {
            throw new CborException('The CBOR tag has a class of its own.');
        }
    }


    public function getTag(): TagEnum
    {
        return $this->tag;
    }


    public function getContent(): CborValueInterface
    {
        return $this->content;
    }


    public function toCbor(): string
    {
        return MajorTypeEnum::Tag->encodeHead($this->tag->value) . $this->content->toCbor();
    }
}
