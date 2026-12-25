<?php

declare(strict_types=1);

namespace SimpleSAML\OpenID\Cbor\Values;

use Countable;
use SimpleSAML\OpenID\Cbor\MajorTypeEnum;
use SimpleSAML\OpenID\Exceptions\CborException;

/**
 * A map with integer and text keys, no key twice.
 *
 * @see \SimpleSAML\Test\OpenID\Cbor\Values\MapValueTest
 */
class MapValue implements CborValueInterface, Countable
{
    /**
     * The entries, each under its key's type and text (see getIndex()).
     *
     * @var array<string,\SimpleSAML\OpenID\Cbor\Values\MapEntry>
     */
    protected readonly array $entries;

    protected static ?string $indexSecret = null;


    /**
     * @throws \SimpleSAML\OpenID\Exceptions\CborException
     */
    public function __construct(MapEntry ...$entries)
    {
        $this->entries = self::indexEntries(...$entries);
    }


    /**
     * The entries in the order they were given in, or came in.
     *
     * @return list<\SimpleSAML\OpenID\Cbor\Values\MapEntry>
     */
    public function getEntries(): array
    {
        return array_values($this->entries);
    }


    /**
     * Whether the map has the key. An integer and its text are different keys.
     */
    public function has(int|string $key): bool
    {
        return array_key_exists(self::getIndex($key), $this->entries);
    }


    /**
     * The value under the key; null when the map does not have it. A key whose value is CBOR's null gives a
     * NullValue.
     */
    public function get(int|string $key): ?CborValueInterface
    {
        return ($this->entries[self::getIndex($key)] ?? null)?->getValue();
    }


    public function count(): int
    {
        return count($this->entries);
    }


    public function toCbor(): string
    {
        $entries = $this->getEntries();
        // strcmp() rather than a sort of array keys: PHP turns a key such as "0", the encoding of -17, into an int.
        usort(
            $entries,
            static fn(MapEntry $first, MapEntry $second): int => strcmp(
                $first->getEncodedKey(),
                $second->getEncodedKey(),
            ),
        );

        $encoded = MajorTypeEnum::Map->encodeHead(count($entries));

        foreach ($entries as $entry) {
            $encoded .= $entry->getEncodedKey() . $entry->getValue()->toCbor();
        }

        return $encoded;
    }


    /**
     * Without what the keys are found under, which another PHP process has another secret for. The entries are all
     * there is: a subclass with properties of its own has to write and restore them itself.
     *
     * @return list<\SimpleSAML\OpenID\Cbor\Values\MapEntry>
     */
    public function __serialize(): array
    {
        return $this->getEntries();
    }


    /**
     * @param list<\SimpleSAML\OpenID\Cbor\Values\MapEntry> $data
     * @throws \SimpleSAML\OpenID\Exceptions\CborException
     */
    public function __unserialize(array $data): void
    {
        $this->entries = self::indexEntries(...$data);
    }


    /**
     * What a key is found under: a digest of its type and its text. The two types are kept apart by it, and PHP turns
     * no digest into an int. It is keyed with a secret of the PHP process because PHP's own hash of an array key is
     * not: a sender could choose thousands of keys with one hash, and have every one of them compared to all others.
     */
    protected static function getIndex(int|string $key): string
    {
        self::$indexSecret ??= random_bytes(32);

        return hash_hmac('sha256', (is_int($key) ? 'int:' : 'text:') . $key, self::$indexSecret);
    }


    /**
     * @return array<string,\SimpleSAML\OpenID\Cbor\Values\MapEntry>
     * @throws \SimpleSAML\OpenID\Exceptions\CborException
     */
    protected static function indexEntries(MapEntry ...$entries): array
    {
        $indexed = [];

        foreach ($entries as $entry) {
            $index = self::getIndex($entry->getKey());

            if (array_key_exists($index, $indexed)) {
                throw new CborException('A CBOR map has a key more than once.');
            }

            $indexed[$index] = $entry;
        }

        return $indexed;
    }
}
