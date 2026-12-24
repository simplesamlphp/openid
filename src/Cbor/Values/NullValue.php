<?php

declare(strict_types=1);

namespace SimpleSAML\OpenID\Cbor\Values;

use SimpleSAML\OpenID\Cbor\MajorTypeEnum;

/**
 * @see \SimpleSAML\Test\OpenID\Cbor\Values\SimpleValuesTest
 */
class NullValue implements CborValueInterface
{
    public function toCbor(): string
    {
        // The simple value 22 (RFC 8949 section 3.3).
        return MajorTypeEnum::SimpleOrFloat->encodeHead(22);
    }
}
