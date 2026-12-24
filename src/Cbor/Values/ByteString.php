<?php

declare(strict_types=1);

namespace SimpleSAML\OpenID\Cbor\Values;

use SimpleSAML\OpenID\Cbor\MajorTypeEnum;

/**
 * @see \SimpleSAML\Test\OpenID\Cbor\Values\ByteStringTest
 */
class ByteString implements CborValueInterface
{
    public function __construct(
        protected readonly string $value,
    ) {
    }


    public function getValue(): string
    {
        return $this->value;
    }


    public function toCbor(): string
    {
        return MajorTypeEnum::ByteString->encodeHead(strlen($this->value)) . $this->value;
    }
}
