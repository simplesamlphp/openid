<?php

declare(strict_types=1);

namespace SimpleSAML\OpenID\Cbor\Values;

use SimpleSAML\OpenID\Cbor\MajorTypeEnum;
use SimpleSAML\OpenID\Cbor\TagEnum;

/**
 * A data item encoded in a byte string, tag 24 (RFC 8949 section 3.4.5.1), which fixes the octets it is encoded in
 * so that a digest or a signature can cover them.
 *
 * One that was decoded keeps the octets it was received in, those of the tag and the byte string's length included,
 * and toCbor() gives them back: whoever sent them may have encoded the item in a form this library would not.
 *
 * @see \SimpleSAML\Test\OpenID\Cbor\Values\EmbeddedCborTest
 */
class EmbeddedCbor implements CborValueInterface
{
    protected function __construct(
        protected readonly CborValueInterface $value,
        protected readonly string $embeddedBytes,
        protected readonly string $encoding,
    ) {
    }


    /**
     * The value, embedded in its deterministic encoding.
     */
    public static function fromValue(CborValueInterface $value): self
    {
        $embeddedBytes = $value->toCbor();

        return new self(
            $value,
            $embeddedBytes,
            MajorTypeEnum::Tag->encodeHead(TagEnum::EmbeddedCbor->value) . (new ByteString($embeddedBytes))->toCbor(),
        );
    }


    /**
     * For Decoder, which read the value from the octets given with it. Nothing here checks that they match.
     *
     * @param string $embeddedBytes The content of the byte string.
     * @param string $encoding The whole data item: the tag, and the byte string with its length.
     */
    public static function fromReceived(CborValueInterface $value, string $embeddedBytes, string $encoding): self
    {
        return new self($value, $embeddedBytes, $encoding);
    }


    public function getValue(): CborValueInterface
    {
        return $this->value;
    }


    /**
     * The octets the value is encoded in, without the tag and the byte string around them.
     */
    public function getEmbeddedBytes(): string
    {
        return $this->embeddedBytes;
    }


    /**
     * The whole data item: the tag and the byte string, as received where the item was decoded.
     */
    public function toCbor(): string
    {
        return $this->encoding;
    }
}
