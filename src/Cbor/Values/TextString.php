<?php

declare(strict_types=1);

namespace SimpleSAML\OpenID\Cbor\Values;

use SimpleSAML\OpenID\Cbor\MajorTypeEnum;
use SimpleSAML\OpenID\Exceptions\CborException;

/**
 * A text string, which is UTF-8 (RFC 8949 section 3.1): checked here, whether it was decoded or is to be encoded,
 * since a PHP string can hold any octets.
 *
 * @see \SimpleSAML\Test\OpenID\Cbor\Values\TextStringTest
 */
class TextString implements CborValueInterface
{
    /**
     * @throws \SimpleSAML\OpenID\Exceptions\CborException
     */
    public function __construct(
        protected readonly string $value,
    ) {
        if (!mb_check_encoding($value, 'UTF-8')) {
            throw new CborException('A CBOR text string is not UTF-8.');
        }
    }


    public function getValue(): string
    {
        return $this->value;
    }


    public function toCbor(): string
    {
        return MajorTypeEnum::TextString->encodeHead(strlen($this->value)) . $this->value;
    }
}
