<?php

declare(strict_types=1);

namespace SimpleSAML\OpenID\Cbor\Values;

/**
 * One key of a map with its value. The key is an integer or a text string, and the two never meet: 1 and "1" are two
 * keys, which a PHP array would make one.
 *
 * @see \SimpleSAML\Test\OpenID\Cbor\Values\MapValueTest
 */
class MapEntry
{
    protected readonly string $encodedKey;


    /**
     * @throws \SimpleSAML\OpenID\Exceptions\CborException When a text key is not UTF-8.
     */
    public function __construct(
        protected readonly int|string $key,
        protected readonly CborValueInterface $value,
    ) {
        $this->encodedKey = (is_int($key) ? new IntegerValue($key) : new TextString($key))->toCbor();
    }


    public function getKey(): int|string
    {
        return $this->key;
    }


    public function getValue(): CborValueInterface
    {
        return $this->value;
    }


    /**
     * The deterministic encoding of the key, which orders the entries of a map.
     */
    public function getEncodedKey(): string
    {
        return $this->encodedKey;
    }
}
