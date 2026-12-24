<?php

declare(strict_types=1);

namespace SimpleSAML\OpenID\Cbor;

use SimpleSAML\OpenID\Exceptions\CborException;

/**
 * How much work Decoder does for data sent by anyone. None of the limits is one a specification sets. The defaults
 * leave room for a credential with a portrait and hundreds of data elements.
 *
 * @see \SimpleSAML\Test\OpenID\Cbor\DecodingLimitsTest
 */
class DecodingLimits
{
    public const DEFAULT_MAX_BYTES = 4194304;

    public const DEFAULT_MAX_DEPTH = 32;

    public const DEFAULT_MAX_ITEMS = 20000;

    public const DEFAULT_MAX_TAGS = 2000;

    /**
     * The highest $maxDepth taken. Decoder calls itself for each level, so more of them would need more stack than
     * every PHP has; Xdebug, for one, stops at 256 nested calls by default.
     */
    public const HIGHEST_MAX_DEPTH = 64;


    /**
     * @param int $maxBytes The most octets given to decode. All of them count before the first is read, also when the
     * data turns out not to be valid. Those of an embedded data item (tag 24) count once as the byte string that holds
     * them and once more as the item they encode.
     * @param int $maxDepth How deep data items nest: the outermost is at depth 1, and the elements of an array, the
     * keys and values of a map, the content of a tag and an embedded data item are each one level below what holds
     * them. No more than HIGHEST_MAX_DEPTH.
     * @param int $maxItems The most data items, map keys included.
     * @param int $maxTags The most tags among them.
     * @throws \SimpleSAML\OpenID\Exceptions\CborException
     */
    public function __construct(
        public readonly int $maxBytes = self::DEFAULT_MAX_BYTES,
        public readonly int $maxDepth = self::DEFAULT_MAX_DEPTH,
        public readonly int $maxItems = self::DEFAULT_MAX_ITEMS,
        public readonly int $maxTags = self::DEFAULT_MAX_TAGS,
    ) {
        if (min($maxBytes, $maxDepth, $maxItems) < 1 || $maxTags < 0) {
            throw new CborException('A CBOR decoding limit is too low for any data item.');
        }

        if ($maxDepth > self::HIGHEST_MAX_DEPTH) {
            throw new CborException(
                sprintf('CBOR data nested deeper than %d levels is not supported.', self::HIGHEST_MAX_DEPTH),
            );
        }
    }
}
