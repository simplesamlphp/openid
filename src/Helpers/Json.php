<?php

declare(strict_types=1);

namespace SimpleSAML\OpenID\Helpers;

use JsonException;

/**
 * @see \SimpleSAML\Test\OpenID\Helpers\JsonTest
 */
class Json
{
    /** PHP's own default nesting limit, kept as the default here so existing callers are unaffected. */
    public const DEFAULT_MAX_DEPTH = 512;

    /**
     * The deepest json_decode() accepts. Past it, and below one, it raises ValueError rather than the
     * JsonException callers here are told to expect, so both ends are clamped instead of passed through.
     */
    public const MAX_DEPTH = 2147483647;


    /**
     * @param int $maxDepth How deeply the document may nest. Worth lowering for a document that arrives from
     *        the network and has a known shape, so that one written to make the parser do the work is
     *        refused rather than parsed. Clamped to what json_decode accepts, so that a depth chosen badly
     *        is a depth that still decodes rather than an error outside this method's contract.
     * @throws \JsonException
     */
    public function decode(string $json, int $maxDepth = self::DEFAULT_MAX_DEPTH): mixed
    {
        return json_decode($json, true, min(self::MAX_DEPTH, max(1, $maxDepth)), JSON_THROW_ON_ERROR);
    }


    /**
     * Same as decode(), but a JSON object becomes a \stdClass, for where an empty object has to be told from an empty
     * array, or an object with the names "0", "1" and so on from a list.
     *
     * PHP has no property whose name starts with a NUL, and json_decode() refuses a document with such a member name,
     * which decode() takes. Here the member gets U+FFFD put before its name.
     *
     * @throws \JsonException
     */
    public function decodeToObjects(string $json, int $maxDepth = self::DEFAULT_MAX_DEPTH): mixed
    {
        $maxDepth = min(self::MAX_DEPTH, max(1, $maxDepth));

        try {
            return json_decode($json, false, $maxDepth, JSON_THROW_ON_ERROR);
        } catch (JsonException $jsonException) {
            if ($jsonException->getCode() !== JSON_ERROR_INVALID_PROPERTY_NAME) {
                throw $jsonException;
            }
        }

        // Every string of the document in turn, with the colon which follows it if it is a member name. JSON has one
        // way to write a NUL.
        $json = preg_replace_callback(
            '~"[^"\\\\]*+(?:\\\\.[^"\\\\]*+)*+"(?:\s*+:)?~s',
            static fn(array $matches): string =>
                str_starts_with($matches[0], '"\u0000') && str_ends_with($matches[0], ':') ?
                '"\ufffd' . substr($matches[0], 1) :
                $matches[0],
            $json,
        ) ?? throw $jsonException;

        return json_decode($json, false, $maxDepth, JSON_THROW_ON_ERROR);
    }


    /**
     * @throws \JsonException
     */
    public function encode(mixed $value): string
    {
        return json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    }
}
