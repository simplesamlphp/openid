<?php

declare(strict_types=1);

namespace SimpleSAML\Test\OpenID\Federation\EntityCollection;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use SimpleSAML\OpenID\Federation\EntityCollection\InMemoryEntityCollectionStore;

#[CoversClass(InMemoryEntityCollectionStore::class)]
final class InMemoryEntityCollectionStoreTest extends TestCase
{
    private InMemoryEntityCollectionStore $store;


    protected function setUp(): void
    {
        $this->store = new InMemoryEntityCollectionStore();
    }


    public function testStoreAndGet(): void
    {
        $entities = ['id1' => ['sub' => 'id1']];
        $this->store->store('anchor', $entities, 3600);

        $this->assertSame($entities, $this->store->get('anchor'));
    }


    public function testGetExpired(): void
    {
        $entities = ['id1' => ['sub' => 'id1']];
        // Store with negative TTL so it's immediately expired
        $this->store->store('anchor', $entities, -10);

        $this->assertNull($this->store->get('anchor'));
    }


    public function testGetNonExistent(): void
    {
        $this->assertNull($this->store->get('non-existent'));
    }


    public function testClear(): void
    {
        $entities = ['id1' => ['sub' => 'id1']];
        $this->store->store('anchor', $entities, 3600);
        $this->store->clear('anchor');

        $this->assertNull($this->store->get('anchor'));
    }


    public function testLastUpdated(): void
    {
        $timestamp = 123456789;
        $this->store->storeLastUpdated('anchor', $timestamp, 3600);

        $this->assertSame($timestamp, $this->store->getLastUpdated('anchor'));

        $this->store->clearLastUpdated('anchor');
        $this->assertNull($this->store->getLastUpdated('anchor'));
    }


    /**
     * There can be any number of filters.
     */
    public function testKeepsALimitedNumberOfCollections(): void
    {
        $this->store->store('first', [], 3600);
        $this->store->store('second', [], 3600);

        foreach (range(1, 98) as $number) {
            $this->store->store('anchor#' . $number, [], 3600);
        }

        // It is the newest one now.
        $this->store->store('first', ['id1' => ['sub' => 'id1']], 3600);
        $this->assertSame([], $this->store->get('second'));

        $this->store->store('anchor#99', [], 3600);

        $this->assertNull($this->store->get('second'));
        $this->assertSame(['id1' => ['sub' => 'id1']], $this->store->get('first'));
        $this->assertSame([], $this->store->get('anchor#1'));
    }


    public function testKeepsALimitedNumberOfEntities(): void
    {
        $entities = array_fill_keys(range(1, 4000), []);
        $this->store->store('first', $entities, 3600);
        $this->store->store('second', $entities, 3600);
        $this->store->store('third', [], 3600);
        $this->store->store('fourth', array_fill_keys(range(1, 2000), []), 3600);

        $this->assertNotNull($this->store->get('first'));

        $this->store->store('fifth', ['id' => []], 3600);

        $this->assertNull($this->store->get('first'));
        $this->assertNotNull($this->store->get('second'));

        // However many it has, the newest one stays.
        $this->store->store('sixth', array_fill_keys(range(1, 10001), []), 3600);

        $this->assertNull($this->store->get('fifth'));
        $this->assertCount(10001, $this->store->get('sixth') ?? []);
    }


    public function testExpiredCollectionsMakeRoomFirst(): void
    {
        $this->store->store('valid', [], 3600);

        foreach (range(1, 100) as $number) {
            $this->store->store('anchor#' . $number, [], -10);
            $this->store->storeLastUpdated('anchor#' . $number, 1, -10);
        }

        $this->assertSame([], $this->store->get('valid'));
    }


    public function testLastUpdatedExpiresWithTheEntities(): void
    {
        $this->store->storeLastUpdated('anchor', 123456789, -10);

        $this->assertNull($this->store->getLastUpdated('anchor'));
    }
}
