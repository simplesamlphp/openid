<?php

declare(strict_types=1);

namespace SimpleSAML\OpenID\Cbor\Values;

use SimpleSAML\OpenID\Cbor\MajorTypeEnum;

/**
 * @see \SimpleSAML\Test\OpenID\Cbor\Values\SimpleValuesTest
 */
class BooleanValue implements CborValueInterface
{
    public function __construct(
        protected readonly bool $value,
    ) {
    }


    public function getValue(): bool
    {
        return $this->value;
    }


    public function toCbor(): string
    {
        // The simple values 20 and 21 (RFC 8949 section 3.3).
        return MajorTypeEnum::SimpleOrFloat->encodeHead($this->value ? 21 : 20);
    }
}
