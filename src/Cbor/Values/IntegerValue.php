<?php

declare(strict_types=1);

namespace SimpleSAML\OpenID\Cbor\Values;

use SimpleSAML\OpenID\Cbor\MajorTypeEnum;

/**
 * An integer PHP has an int for. CBOR's own integers (major types 0 and 1) have a wider range, and bignums (tags 2
 * and 3) are not supported.
 *
 * @see \SimpleSAML\Test\OpenID\Cbor\Values\IntegerValueTest
 */
class IntegerValue implements CborValueInterface
{
    public function __construct(
        protected readonly int $value,
    ) {
    }


    public function getValue(): int
    {
        return $this->value;
    }


    public function toCbor(): string
    {
        // A negative integer has -1 minus its value as the argument (RFC 8949 section 3.1), its complement, which
        // the lowest int has as well, unlike an absolute value.
        return $this->value >= 0 ?
        MajorTypeEnum::UnsignedInteger->encodeHead($this->value) :
        MajorTypeEnum::NegativeInteger->encodeHead(~$this->value);
    }
}
