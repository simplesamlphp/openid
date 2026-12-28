<?php

declare(strict_types=1);

namespace SimpleSAML\OpenID\Federation\EntityCollection;

/**
 * @see \SimpleSAML\Test\OpenID\Federation\EntityCollection\InMemoryEntityCollectionStoreTest
 */
class InMemoryEntityCollectionStore implements EntityCollectionStoreInterface
{
    /**
     * How many collections are kept. There is one for each combination of filters, so without a limit a process which
     * runs for long would keep any number of them.
     */
    protected const MAX_COLLECTIONS = 100;

    /**
     * How many entities all collections have together, unless the newest one alone has more. What an entity takes are
     * some kilobytes.
     */
    protected const MAX_ENTITIES = 10000;


    /** @var array<string, array{entities: array<string, array<string, mixed>>, expires: int}> */
    protected array $store = [];

    /** @var array<string, array{timestamp: int, expires: int}> */
    protected array $lastUpdatedStore = [];


    public function store(string $trustAnchorId, array $entities, int $ttl): void
    {
        $this->store = $this->withRoomForOneMore($this->store, $trustAnchorId);
        $this->store[$trustAnchorId] = [
            'entities' => $entities,
            'expires' => time() + $ttl,
        ];

        $numberOfEntities = array_sum(array_map(
            static fn(array $collection): int => count($collection['entities']),
            $this->store,
        ));

        // The oldest ones go first.
        foreach ($this->store as $key => $collection) {
            if ($numberOfEntities <= self::MAX_ENTITIES || (string)$key === $trustAnchorId) {
                break;
            }

            $numberOfEntities -= count($collection['entities']);
            unset($this->store[$key]);
        }
    }


    /**
     * Without the entry which is replaced, the expired ones, and the oldest ones if there are still too many.
     *
     * @template TEntry of array{expires: int}
     * @param array<string, TEntry> $entries
     * @return array<string, TEntry>
     */
    private function withRoomForOneMore(array $entries, string $trustAnchorId): array
    {
        unset($entries[$trustAnchorId]);

        foreach ($entries as $key => $entry) {
            if ($entry['expires'] < time()) {
                unset($entries[$key]);
            }
        }

        return array_slice($entries, -(self::MAX_COLLECTIONS - 1), null, true);
    }


    public function get(string $trustAnchorId): ?array
    {
        if (!isset($this->store[$trustAnchorId])) {
            return null;
        }

        if ($this->store[$trustAnchorId]['expires'] < time()) {
            unset($this->store[$trustAnchorId]);
            return null;
        }

        return $this->store[$trustAnchorId]['entities'];
    }


    public function clear(string $trustAnchorId): void
    {
        unset($this->store[$trustAnchorId]);
    }


    public function storeLastUpdated(string $trustAnchorId, int $timestamp, int $ttl): void
    {
        $this->lastUpdatedStore = $this->withRoomForOneMore($this->lastUpdatedStore, $trustAnchorId);
        $this->lastUpdatedStore[$trustAnchorId] = [
            'timestamp' => $timestamp,
            'expires' => time() + $ttl,
        ];
    }


    public function getLastUpdated(string $trustAnchorId): ?int
    {
        if (!isset($this->lastUpdatedStore[$trustAnchorId])) {
            return null;
        }

        if ($this->lastUpdatedStore[$trustAnchorId]['expires'] < time()) {
            unset($this->lastUpdatedStore[$trustAnchorId]);
            return null;
        }

        return $this->lastUpdatedStore[$trustAnchorId]['timestamp'];
    }


    public function clearLastUpdated(string $trustAnchorId): void
    {
        unset($this->lastUpdatedStore[$trustAnchorId]);
    }
}
