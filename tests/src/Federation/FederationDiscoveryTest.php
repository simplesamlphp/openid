<?php

declare(strict_types=1);

namespace SimpleSAML\Test\OpenID\Federation;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use SimpleSAML\OpenID\Decorators\DateIntervalDecorator;
use SimpleSAML\OpenID\Exceptions\EntityDiscoveryException;
use SimpleSAML\OpenID\Federation\EntityCollection;
use SimpleSAML\OpenID\Federation\EntityCollection\EntityCollectionStoreInterface;
use SimpleSAML\OpenID\Federation\EntityCollection\InMemoryEntityCollectionStore;
use SimpleSAML\OpenID\Federation\EntityStatementFetcher;
use SimpleSAML\OpenID\Federation\Factories\EntityCollectionFactory;
use SimpleSAML\OpenID\Federation\FederationDiscovery;
use SimpleSAML\OpenID\Federation\SubordinateListingFetcher;
use SimpleSAML\OpenID\Helpers;
use SimpleSAML\OpenID\Utils\ArtifactFetcher;
use SimpleSAML\OpenID\Utils\ValueFormatter;

#[CoversClass(FederationDiscovery::class)]
#[UsesClass(InMemoryEntityCollectionStore::class)]
#[UsesClass(ValueFormatter::class)]
final class FederationDiscoveryTest extends TestCase
{
    protected MockObject&EntityStatementFetcher $entityStatementFetcherMock;

    protected MockObject&SubordinateListingFetcher $subordinateListingFetcherMock;

    protected MockObject&EntityCollectionStoreInterface $entityCollectionStoreMock;

    protected MockObject&DateIntervalDecorator $maxCacheDurationDecoratorMock;

    protected MockObject&EntityCollectionFactory $entityCollectionFactoryMock;

    protected MockObject&ArtifactFetcher $artifactFetcherMock;

    protected MockObject&Helpers $helpersMock;

    protected MockObject&LoggerInterface $loggerMock;


    protected function setUp(): void
    {
        $this->entityStatementFetcherMock = $this->createMock(EntityStatementFetcher::class);
        $this->subordinateListingFetcherMock = $this->createMock(SubordinateListingFetcher::class);
        $this->entityCollectionStoreMock = $this->createMock(EntityCollectionStoreInterface::class);
        $this->maxCacheDurationDecoratorMock = $this->createMock(DateIntervalDecorator::class);
        $this->entityCollectionFactoryMock = $this->createMock(EntityCollectionFactory::class);
        $this->artifactFetcherMock = $this->createMock(ArtifactFetcher::class);
        $this->helpersMock = $this->createMock(Helpers::class);
        $this->loggerMock = $this->createMock(LoggerInterface::class);
    }


    protected function sut(
        int $maxDepth = 10,
        int $maxDiscoveredEntities = FederationDiscovery::DEFAULT_MAX_DISCOVERED_ENTITIES,
        int $maxFetchSizeBytes = FederationDiscovery::DEFAULT_MAX_FETCH_SIZE_BYTES,
        ?EntityCollectionStoreInterface $entityCollectionStore = null,
    ): FederationDiscovery {
        return new FederationDiscovery(
            $this->entityStatementFetcherMock,
            $this->subordinateListingFetcherMock,
            $entityCollectionStore ?? $this->entityCollectionStoreMock,
            $this->maxCacheDurationDecoratorMock,
            $this->entityCollectionFactoryMock,
            $this->artifactFetcherMock,
            $this->helpersMock,
            $this->loggerMock,
            $maxDepth,
            $maxDiscoveredEntities,
            $maxFetchSizeBytes,
        );
    }


    /**
     * Entity configuration stub that lists the given subordinates.
     *
     * @param string[] $subordinateIds
     */
    protected function entityConfigMock(string $entityId, array $subordinateIds = []): MockObject
    {
        $config = $this->createMock(\SimpleSAML\OpenID\Federation\EntityStatement::class);
        $config->method('getExpirationTime')->willReturn(time() + 3600);
        $config->method('getPayload')->willReturn(['sub' => $entityId]);
        $config->method('getFederationListEndpoint')
            ->willReturn($subordinateIds === [] ? null : $entityId . '/list');

        return $config;
    }


    public function testDiscoverReturnsCachedEntities(): void
    {
        $trustAnchorId = 'https://ta.example.org';
        $cachedEntities = ['https://entity.example.org' => ['sub' => 'https://entity.example.org']];
        $lastUpdated = 1234567890;
        $collection = $this->createStub(EntityCollection::class);

        $this->entityCollectionStoreMock->expects($this->once())
            ->method('get')
            ->with($trustAnchorId)
            ->willReturn($cachedEntities);

        $this->entityCollectionStoreMock->expects($this->once())
            ->method('getLastUpdated')
            ->with($trustAnchorId)
            ->willReturn($lastUpdated);

        $this->entityCollectionFactoryMock->expects($this->once())
            ->method('build')
            ->with($cachedEntities, $lastUpdated)
            ->willReturn($collection);

        $result = $this->sut()->discover($trustAnchorId);
        $this->assertSame($collection, $result);
    }


    public function testDiscoverBypassesCacheOnForceRefresh(): void
    {
        $trustAnchorId = 'https://ta.example.org';
        $taConfig = $this->createMock(\SimpleSAML\OpenID\Federation\EntityStatement::class);
        $taConfig->method('getExpirationTime')->willReturn(time() + 3600);
        $taConfig->method('getPayload')->willReturn(['sub' => $trustAnchorId]);
        $taConfig->method('getFederationListEndpoint')->willReturn(null);

        $this->entityCollectionStoreMock->expects($this->never())
            ->method('get');

        $this->entityStatementFetcherMock->expects($this->never())->method('fromCacheOrWellKnownEndpoint');
        $this->entityStatementFetcherMock->expects($this->once())
            ->method('fromWellKnownEndpoint')
            ->with($trustAnchorId)
            ->willReturn($taConfig);

        $this->maxCacheDurationDecoratorMock->method('lowestInSecondsComparedToExpirationTime')
            ->willReturn(3600);

        $collection = $this->createStub(EntityCollection::class);
        $this->entityCollectionFactoryMock->method('build')->willReturn($collection);

        $result = $this->sut()->discover($trustAnchorId, [], true);
        $this->assertSame($collection, $result);
    }


    public function testTakesNoConfigurationOfASubordinateFromTheCacheOnForceRefresh(): void
    {
        $this->entityStatementFetcherMock->expects($this->never())->method('fromCacheOrWellKnownEndpoint');
        $this->entityStatementFetcherMock->expects($this->exactly(2))->method('fromWellKnownEndpoint')
            ->willReturnCallback(fn(string $entityId): MockObject => $this->entityConfigMock(
                $entityId,
                $entityId === 'https://ta.example.org' ? ['https://leaf.example.org'] : [],
            ));
        $this->subordinateListingFetcherMock->method('fetch')
            ->with('https://ta.example.org/list', [], true)
            ->willReturn(['https://leaf.example.org']);

        $this->sut()->discover('https://ta.example.org', [], true);
    }


    /**
     * What is discovered with filters is not all there is, and was returned as if it were.
     */
    public function testStoresWhatIsDiscoveredWithFiltersApart(): void
    {
        $trustAnchorId = 'https://ta.example.org';
        $this->entityStatementFetcherMock->method('fromCacheOrWellKnownEndpoint')
            ->willReturnCallback(fn(string $entityId): MockObject => $this->entityConfigMock(
                $entityId,
                $entityId === $trustAnchorId ? ['some'] : [],
            ));
        $this->subordinateListingFetcherMock->method('fetch')->willReturnCallback(
            static fn(string $uri, array $filters): array =>
            $filters === [] ? ['https://op.example.org', 'https://rp.example.org'] : ['https://op.example.org'],
        );
        $this->maxCacheDurationDecoratorMock->method('lowestInSecondsComparedToExpirationTime')->willReturn(3600);
        $entityCollectionStore = new InMemoryEntityCollectionStore();
        $built = [];
        $this->entityCollectionFactoryMock->method('build')->willReturnCallback(
            function (array $entities, ?int $lastUpdated) use (&$built): EntityCollection {
                $built[] = array_keys($entities);
                $this->assertNotNull($lastUpdated);
                return $this->createStub(EntityCollection::class);
            },
        );

        $sut = $this->sut(entityCollectionStore: $entityCollectionStore);
        $filters = ['intermediate' => 'false', 'entity_type' => ['openid_provider']];
        $filtered = ['https://op.example.org', $trustAnchorId];
        $all = ['https://op.example.org', 'https://rp.example.org', $trustAnchorId];

        $sut->discover($trustAnchorId, $filters);
        $sut->discover($trustAnchorId);
        // From the store.
        $sut->discover($trustAnchorId, $filters);
        $sut->discover($trustAnchorId);

        $this->assertSame([$filtered, $all, $filtered, $all], $built);
    }


    public function testForgetsWhatWasDiscoveredWithTheGivenFiltersOnly(): void
    {
        $trustAnchorId = 'https://ta.example.org';
        $this->entityStatementFetcherMock->method('fromCacheOrWellKnownEndpoint')
            ->willReturnCallback(fn(string $entityId): MockObject => $this->entityConfigMock($entityId, ['some']));
        $this->maxCacheDurationDecoratorMock->method('lowestInSecondsComparedToExpirationTime')->willReturn(3600);
        // For the two collections, and for the one which was forgotten.
        $this->subordinateListingFetcherMock->expects($this->exactly(3))->method('fetch')->willReturn([]);
        $filters = ['entity_type' => ['openid_provider']];

        $sut = $this->sut(entityCollectionStore: new InMemoryEntityCollectionStore());
        $sut->discover($trustAnchorId);
        $sut->discover($trustAnchorId, $filters);
        $sut->clear($trustAnchorId, $filters);
        $sut->discover($trustAnchorId);
        $sut->discover($trustAnchorId, $filters);
    }


    public function testClearsTheTimeOfWhatItForgetsToo(): void
    {
        $this->entityCollectionStoreMock->expects($this->once())->method('clear')->with('https://ta.example.org');
        $this->entityCollectionStoreMock->expects($this->once())->method('clearLastUpdated')
            ->with('https://ta.example.org');

        $this->sut()->clear('https://ta.example.org');
    }


    /**
     * If the store does not take the new time, there must be none, rather than the one of the collection before.
     */
    public function testClearsTheTimeOfTheCollectionBeforeFirst(): void
    {
        $calls = [];
        $this->entityStatementFetcherMock->method('fromWellKnownEndpoint')
            ->willReturn($this->entityConfigMock('https://ta.example.org'));

        foreach (['clearLastUpdated', 'store', 'storeLastUpdated'] as $method) {
            $this->entityCollectionStoreMock->method($method)->willReturnCallback(
                static function () use (&$calls, $method): void {
                    $calls[] = $method;
                },
            );
        }

        $this->sut()->discover('https://ta.example.org', [], true);

        $this->assertSame(['clearLastUpdated', 'store', 'storeLastUpdated'], $calls);
    }


    /**
     * A list endpoint can have a query with the name of a filter, which a filter without values takes out.
     */
    public function testAFilterWithoutValuesIsAFilter(): void
    {
        $keys = [];
        $this->entityStatementFetcherMock->method('fromCacheOrWellKnownEndpoint')
            ->willReturn($this->entityConfigMock('https://ta.example.org'));
        $this->entityCollectionStoreMock->method('get')->willReturnCallback(
            static function (string $key) use (&$keys): ?array {
                $keys[] = $key;

                return null;
            },
        );

        foreach ([[], ['entity_type' => []], ['entity_type' => ['openid_provider']]] as $filters) {
            $this->sut()->discover('https://ta.example.org', $filters);
        }

        $this->assertCount(3, array_unique($keys));
        $this->assertSame('https://ta.example.org', $keys[0]);
        $this->assertStringStartsWith('https://ta.example.org#', $keys[1]);
        $this->assertStringStartsWith('https://ta.example.org#', $keys[2]);

        // A key is not a Trust Anchor.
        $this->sut()->discover($keys[2]);
        $this->assertNotSame($keys[2], $keys[3]);
    }


    public function testDiscoverWithTraversal(): void
    {
        $taId = 'https://ta.example.org';
        $subId = 'https://sub.example.org';
        $leafId = 'https://leaf.example.org';

        $taConfig = $this->createMock(\SimpleSAML\OpenID\Federation\EntityStatement::class);
        $taConfig->method('getExpirationTime')->willReturn(time() + 3600);
        $taConfig->method('getPayload')->willReturn(['sub' => $taId]);
        $taConfig->method('getFederationListEndpoint')->willReturn('https://ta.example.org/list');

        $subConfig = $this->createMock(\SimpleSAML\OpenID\Federation\EntityStatement::class);
        $subConfig->method('getPayload')->willReturn(['sub' => $subId]);
        $subConfig->method('getFederationListEndpoint')->willReturn('https://sub.example.org/list');

        $leafConfig = $this->createMock(\SimpleSAML\OpenID\Federation\EntityStatement::class);
        $leafConfig->method('getPayload')->willReturn(['sub' => $leafId]);
        $leafConfig->method('getFederationListEndpoint')->willReturn(null);

        $this->entityStatementFetcherMock->expects($this->exactly(3))->method('fromCacheOrWellKnownEndpoint')
            ->willReturnMap([
                [$taId, $taConfig],
                [$subId, $subConfig],
                [$leafId, $leafConfig],
            ]);

        $this->subordinateListingFetcherMock->expects($this->exactly(2))->method('fetch')
            ->willReturnMap([
                ['https://ta.example.org/list', [], false, [$subId]],
                ['https://sub.example.org/list', [], false, [$leafId]],
            ]);

        $this->maxCacheDurationDecoratorMock->method('lowestInSecondsComparedToExpirationTime')
            ->willReturn(3600);

        $expectedEntities = [
            $leafId => ['sub' => $leafId],
            $subId => ['sub' => $subId],
            $taId => ['sub' => $taId],
        ];

        $this->entityCollectionStoreMock->expects($this->once())
            ->method('store')
            ->with($taId, $expectedEntities, 3600);

        $this->sut()->discover($taId);
    }


    public function testDiscoverHandlesTraversalError(): void
    {
        $taId = 'https://ta.example.org';
        $subId = 'https://sub.example.org';

        $taConfig = $this->createMock(\SimpleSAML\OpenID\Federation\EntityStatement::class);
        $taConfig->method('getExpirationTime')->willReturn(time() + 3600);
        $taConfig->method('getPayload')->willReturn(['sub' => $taId]);
        $taConfig->method('getFederationListEndpoint')->willReturn('https://ta.example.org/list');

        $this->entityStatementFetcherMock->method('fromCacheOrWellKnownEndpoint')
            ->willReturnCallback(function (
                string $id,
            ) use (
                $taId,
                $taConfig,
): \PHPUnit\Framework\MockObject\MockObject {
                if ($id === $taId) {
                    return $taConfig;
                }

                throw new \Exception('Fetch failed');
            });

        $this->subordinateListingFetcherMock->method('fetch')
            ->with('https://ta.example.org/list')
            ->willReturn([$subId]);

        $this->maxCacheDurationDecoratorMock->method('lowestInSecondsComparedToExpirationTime')
            ->willReturn(3600);

        $expectedEntities = [
            $subId => ['sub' => $subId], // Should include subId with nothing else on failure
            $taId => ['sub' => $taId],
        ];

        $this->entityCollectionStoreMock->expects($this->once())
            ->method('store')
            ->with($taId, $expectedEntities, 3600);

        $this->sut()->discover($taId);
    }


    public function testFetchFromCollectionEndpointSuccess(): void
    {
        $endpointUri = 'https://example.org/collection';
        $filters = ['entity_type' => ['openid_provider']];
        $fullUri = 'https://example.org/collection?entity_type=openid_provider';
        $responseBody = json_encode([
            'entities' => [
                ['entity_id' => 'https://op1.example.org', 'ui_infos' => ['openid_provider' => ['name' => 'OP1']]],
            ],
            'next' => 'https://example.org/collection?from=op2',
            'last_updated' => 1234567890,
        ]);

        $urlHelper = $this->createMock(\SimpleSAML\OpenID\Helpers\Url::class);
        $urlHelper->method('withMultiValueParams')->with($endpointUri, $filters)->willReturn($fullUri);
        $this->helpersMock->method('url')->willReturn($urlHelper);

        $jsonHelper = $this->createMock(\SimpleSAML\OpenID\Helpers\Json::class);
        $jsonHelper->method('decode')->willReturn(json_decode($responseBody, true));
        $this->helpersMock->method('json')->willReturn($jsonHelper);

        $typeHelper = $this->createMock(\SimpleSAML\OpenID\Helpers\Type::class);
        $typeHelper->method('ensureNonEmptyString')->willReturn('https://op1.example.org');
        $typeHelper->method('ensureInt')->willReturn(1234567890);
        $this->helpersMock->method('type')->willReturn($typeHelper);

        $this->artifactFetcherMock->expects($this->once())
            ->method('fromCacheAsString')
            ->with($fullUri)
            ->willReturn(null);

        $this->artifactFetcherMock->expects($this->once())
            ->method('fromNetworkAsString')
            ->with($fullUri)
            ->willReturn($responseBody);

        $this->maxCacheDurationDecoratorMock->method('getInSeconds')->willReturn(3600);

        $this->artifactFetcherMock->expects($this->once())
            ->method('cacheIt')
            ->with($responseBody, 3600, $fullUri);

        $collection = $this->createStub(EntityCollection::class);
        $this->entityCollectionFactoryMock->expects($this->once())
            ->method('build')
            ->with(
                ['https://op1.example.org' => [
                    'sub' => 'https://op1.example.org',
                    'metadata' => ['openid_provider' => ['name' => 'OP1']],
                ]],
                1234567890,
                'https://example.org/collection?from=op2',
            )
            ->willReturn($collection);

        $result = $this->sut()->fetchFromCollectionEndpoint($endpointUri, $filters);
        $this->assertSame($collection, $result);
    }


    public function testFetchFromCollectionEndpointFailure(): void
    {
        $endpointUri = 'https://example.org/collection';
        // On one line in the message, since another party can have chosen it.
        $fullUri = "https://example.org/a\nb";

        $urlHelper = $this->createMock(\SimpleSAML\OpenID\Helpers\Url::class);
        $urlHelper->method('withMultiValueParams')->willReturn($fullUri);
        $this->helpersMock->method('url')->willReturn($urlHelper);

        $this->artifactFetcherMock->method('fromNetworkAsString')
            ->willThrowException(new \Exception('Network error'));

        $this->expectException(EntityDiscoveryException::class);
        $this->expectExceptionMessage('Unable to fetch entity collection from "https://example.org/a\nb". Error: ');

        $this->sut()->fetchFromCollectionEndpoint($endpointUri);
    }


    public function testDiscoverEntityIds(): void
    {
        $trustAnchorId = 'https://ta.example.org';
        $collection = $this->createMock(EntityCollection::class);
        $collection->method('getEntities')->willReturn([
            '7' => [],
            'https://e1.example.org' => [],
            'https://e2.example.org' => [],
        ]);

        $this->entityCollectionStoreMock->method('get')->willReturn(['some' => 'data']);
        $this->entityCollectionFactoryMock->method('build')->willReturn($collection);

        $result = $this->sut()->discoverEntityIds($trustAnchorId);
        $this->assertSame(['7', 'https://e1.example.org', 'https://e2.example.org'], $result);
    }


    public function testTraverseRespectsMaxDepth(): void
    {
        $taId = 'https://ta.example.org';
        $subId = 'https://sub.example.org';

        $taConfig = $this->createMock(\SimpleSAML\OpenID\Federation\EntityStatement::class);
        $taConfig->method('getExpirationTime')->willReturn(time() + 3600);
        $taConfig->method('getPayload')->willReturn(['sub' => $taId]);
        $taConfig->method('getFederationListEndpoint')->willReturn('https://ta.example.org/list');

        $this->entityStatementFetcherMock->method('fromCacheOrWellKnownEndpoint')->willReturn($taConfig);
        $this->subordinateListingFetcherMock->method('fetch')->willReturn([$subId]);

        // sut with maxDepth = 0
        $this->entityCollectionStoreMock->expects($this->once())
            ->method('store')
            ->with($taId, [$taId => ['sub' => $taId]], $this->anything());

        $this->sut(0)->discover($taId);
    }


    public function testTraverseAvoidsLoops(): void
    {
        $taId = 'https://ta.example.org';

        $taConfig = $this->createMock(\SimpleSAML\OpenID\Federation\EntityStatement::class);
        $taConfig->method('getExpirationTime')->willReturn(time() + 3600);
        $taConfig->method('getPayload')->willReturn(['sub' => $taId]);
        $taConfig->method('getFederationListEndpoint')->willReturn('https://ta.example.org/list');

        $this->entityStatementFetcherMock->method('fromCacheOrWellKnownEndpoint')->willReturn($taConfig);
        // List endpoint returns the TA ID itself (a loop)
        $this->subordinateListingFetcherMock->method('fetch')->willReturn([$taId]);

        $this->entityCollectionStoreMock->expects($this->once())
            ->method('store')
            ->with($taId, [$taId => ['sub' => $taId]], $this->anything());

        $this->sut()->discover($taId);
    }


    public function testDiscoverLogsErrorOnException(): void
    {
        $trustAnchorId = 'https://ta.example.org';
        $this->entityStatementFetcherMock->method('fromCacheOrWellKnownEndpoint')
            ->willThrowException(new \Exception('Critical failure'));

        $this->loggerMock->expects($this->once())
            ->method('error')
            ->with('Federation discovery failed.', $this->anything());

        $this->sut()->discover($trustAnchorId);
    }


    public function testFetchFromCollectionEndpointReturnsCached(): void
    {
        $endpointUri = 'https://example.org/collection';
        $responseBody = json_encode(['entities' => []]);

        $urlHelper = $this->createMock(\SimpleSAML\OpenID\Helpers\Url::class);
        $urlHelper->method('withMultiValueParams')->willReturn($endpointUri);
        $this->helpersMock->method('url')->willReturn($urlHelper);

        $this->artifactFetcherMock->expects($this->once())
            ->method('fromCacheAsString')
            ->with($endpointUri)
            ->willReturn($responseBody);

        $jsonHelper = $this->createMock(\SimpleSAML\OpenID\Helpers\Json::class);
        $jsonHelper->method('decode')->willReturn(['entities' => []]);
        $this->helpersMock->method('json')->willReturn($jsonHelper);

        $collection = $this->createStub(EntityCollection::class);
        $this->entityCollectionFactoryMock->method('build')->willReturn($collection);

        $result = $this->sut()->fetchFromCollectionEndpoint($endpointUri);
        $this->assertSame($collection, $result);
    }


    public function testBuildEntityCollectionFromResponseThrowsOnMissingEntities(): void
    {
        $endpointUri = 'https://example.org/collection';
        $responseBody = json_encode(['invalid' => 'data']);

        $urlHelper = $this->createMock(\SimpleSAML\OpenID\Helpers\Url::class);
        $urlHelper->method('withMultiValueParams')->willReturn($endpointUri);
        $this->helpersMock->method('url')->willReturn($urlHelper);

        $this->artifactFetcherMock->method('fromNetworkAsString')->willReturn($responseBody);

        $jsonHelper = $this->createMock(\SimpleSAML\OpenID\Helpers\Json::class);
        $jsonHelper->method('decode')->willReturn(['invalid' => 'data']);
        $this->helpersMock->method('json')->willReturn($jsonHelper);

        $this->expectException(EntityDiscoveryException::class);
        $this->expectExceptionMessage('missing "entities" array');

        $this->sut()->fetchFromCollectionEndpoint($endpointUri);
    }


    public function testBuildEntityCollectionFromResponseSkipsNonArrayEntries(): void
    {
        $endpointUri = 'https://example.org/collection';
        $responseBody = json_encode([
            'entities' => [
                'not-an-array',
                ['entity_id' => 'https://valid.example.org'],
            ],
        ]);

        $urlHelper = $this->createMock(\SimpleSAML\OpenID\Helpers\Url::class);
        $urlHelper->method('withMultiValueParams')->willReturn($endpointUri);
        $this->helpersMock->method('url')->willReturn($urlHelper);

        $this->artifactFetcherMock->method('fromNetworkAsString')->willReturn($responseBody);

        $jsonHelper = $this->createMock(\SimpleSAML\OpenID\Helpers\Json::class);
        $jsonHelper->method('decode')->willReturn([
            'entities' => [
                'not-an-array',
                ['entity_id' => 'https://valid.example.org'],
            ],
        ]);
        $this->helpersMock->method('json')->willReturn($jsonHelper);

        $typeHelper = $this->createMock(\SimpleSAML\OpenID\Helpers\Type::class);
        $typeHelper->method('ensureNonEmptyString')->willReturn('https://valid.example.org');
        $this->helpersMock->method('type')->willReturn($typeHelper);

        $this->entityCollectionFactoryMock->expects($this->once())
            ->method('build')
            ->with(['https://valid.example.org' => [
                'sub' => 'https://valid.example.org',
                'metadata' => [],
            ]])
            ->willReturn($this->createStub(EntityCollection::class));

        $this->sut()->fetchFromCollectionEndpoint($endpointUri);
    }


    public function testBuildEntityCollectionFromResponseWithTrustMarksAndLastUpdated(): void
    {
        $endpointUri = 'https://example.org/collection';
        $responseBody = json_encode([
            'entities' => [
                [
                    'entity_id' => 'https://valid.example.org',
                    'trust_marks' => [['id' => 'tm1']],
                ],
            ],
            'last_updated' => '1234567890',
        ]);

        $urlHelper = $this->createMock(\SimpleSAML\OpenID\Helpers\Url::class);
        $urlHelper->method('withMultiValueParams')->willReturn($endpointUri);
        $this->helpersMock->method('url')->willReturn($urlHelper);

        $this->artifactFetcherMock->method('fromNetworkAsString')->willReturn($responseBody);

        $jsonHelper = $this->createMock(\SimpleSAML\OpenID\Helpers\Json::class);
        $jsonHelper->method('decode')->willReturn(json_decode($responseBody, true));
        $this->helpersMock->method('json')->willReturn($jsonHelper);

        $typeHelper = $this->createMock(\SimpleSAML\OpenID\Helpers\Type::class);
        $typeHelper->method('ensureNonEmptyString')->willReturn('https://valid.example.org');
        $typeHelper->method('ensureInt')->willReturn(1234567890);
        $this->helpersMock->method('type')->willReturn($typeHelper);

        $this->entityCollectionFactoryMock->expects($this->once())
            ->method('build')
            ->with(
                ['https://valid.example.org' => [
                    'sub' => 'https://valid.example.org',
                    'metadata' => [],
                    'trust_marks' => [['id' => 'tm1']],
                ]],
                1234567890,
            )
            ->willReturn($this->createStub(EntityCollection::class));

        $this->sut()->fetchFromCollectionEndpoint($endpointUri);
    }


    public function testTraverseHandlesSubordinateListingFailure(): void
    {
        $taId = 'https://ta.example.org';

        $taConfig = $this->createMock(\SimpleSAML\OpenID\Federation\EntityStatement::class);
        $taConfig->method('getExpirationTime')->willReturn(time() + 3600);
        $taConfig->method('getPayload')->willReturn(['sub' => $taId]);
        $taConfig->method('getFederationListEndpoint')->willReturn('https://ta.example.org/list');

        $this->entityStatementFetcherMock->method('fromCacheOrWellKnownEndpoint')->willReturn($taConfig);
        $this->subordinateListingFetcherMock->method('fetch')->willThrowException(new \Exception('Listing failed'));

        $this->loggerMock->expects($this->once())
            ->method('error')
            ->with('Failed to fetch subordinate listing during discovery.', $this->anything());

        $this->sut()->discover($taId);
    }


    public function testExpandsAnEntityOnceEvenWhenSeveralAuthoritiesListIt(): void
    {
        // A diamond: the trust anchor lists two intermediates, and both list the same leaf.
        $taId = 'https://ta.example.org';
        $configs = [
            $taId => $this->entityConfigMock($taId, ['a', 'b']),
            'a' => $this->entityConfigMock('a', ['leaf']),
            'b' => $this->entityConfigMock('b', ['leaf']),
            'leaf' => $this->entityConfigMock('leaf'),
        ];

        $wellKnownFetches = [];

        $this->entityStatementFetcherMock->method('fromCacheOrWellKnownEndpoint')
            ->willReturnCallback(
                function (
                    string $entityId,
                ) use (
                    $configs,
                    &$wellKnownFetches,
                ): \PHPUnit\Framework\MockObject\MockObject {
                    $wellKnownFetches[] = $entityId;

                    return $configs[$entityId] ?? throw new \Exception('No entity.');
                },
            );

        $this->subordinateListingFetcherMock->method('fetch')
            ->willReturnCallback(fn(string $endpoint): array => match ($endpoint) {
                $taId . '/list' => ['a', 'b'],
                'a/list', 'b/list' => ['leaf'],
                default => [],
            });

        $this->sut()->discover($taId);

        // Without a traversal wide visited set, the leaf would be fetched once per authority listing it.
        $this->assertCount(1, array_keys($wellKnownFetches, 'leaf', true));
    }


    public function testStopsTraversingAtMaximumDiscoveredEntities(): void
    {
        $taId = 'https://ta.example.org';
        $configs = [
            $taId => $this->entityConfigMock($taId, ['a', 'b', 'c']),
            'a' => $this->entityConfigMock('a'),
            'b' => $this->entityConfigMock('b'),
            'c' => $this->entityConfigMock('c'),
        ];

        $this->entityStatementFetcherMock->method('fromCacheOrWellKnownEndpoint')
            ->willReturnCallback(
                fn(
                    string $entityId,
                ): \PHPUnit\Framework\MockObject\MockObject => $configs[$entityId] ?? throw new \Exception(
                    'No entity.',
                ),
            );

        $this->subordinateListingFetcherMock->method('fetch')->willReturn(['a', 'b', 'c']);

        $this->loggerMock->expects($this->atLeastOnce())
            ->method('warning')
            ->with($this->stringContains('maximum of 2 entities'), $this->anything());

        $this->entityCollectionStoreMock->expects($this->once())
            ->method('store')
            ->with($taId, $this->callback(function (array $entities): bool {
                // The trust anchor plus one subordinate, the rest is beyond the budget.
                $this->assertCount(2, $entities);
                return true;
            }), $this->anything());

        $this->sut(maxDiscoveredEntities: 2)->discover($taId);
    }


    public function testMaxDiscoveredEntitiesIsClamped(): void
    {
        $this->assertSame(1, $this->sut(maxDiscoveredEntities: 0)->getMaxDiscoveredEntities());
        $this->assertSame(1, $this->sut(maxFetchSizeBytes: 0)->getMaxFetchSizeBytes());
    }


    public function testDoesNotFetchSubordinatesBeyondTheEntityBudget(): void
    {
        $taId = 'https://ta.example.org';
        $configs = [
            $taId => $this->entityConfigMock($taId, ['a', 'b', 'c', 'd']),
            'a' => $this->entityConfigMock('a'),
            'b' => $this->entityConfigMock('b'),
            'c' => $this->entityConfigMock('c'),
            'd' => $this->entityConfigMock('d'),
        ];
        $fetched = [];

        $this->entityStatementFetcherMock->method('fromCacheOrWellKnownEndpoint')
            ->willReturnCallback(
                function (
                    string $entityId,
                ) use (
                    $configs,
                    &$fetched,
                ): \PHPUnit\Framework\MockObject\MockObject {
                    $fetched[] = $entityId;

                    return $configs[$entityId] ?? throw new \Exception('No entity.');
                },
            );

        $this->subordinateListingFetcherMock->method('fetch')->willReturn(['a', 'b', 'c', 'd']);

        $this->sut(maxDiscoveredEntities: 3)->discover($taId);

        // The trust anchor plus two subordinates. The remaining listed IDs must not be fetched at all:
        // the fetch is the cost, so checking the budget only after fetching would bound nothing.
        $this->assertSame([$taId, 'a', 'b'], $fetched);
    }


    public function testExpandsAgainWhenReachedByAShallowerPath(): void
    {
        // 'x' sits at the depth limit under 'deep', and directly under the trust anchor as well. Reached the
        // deep way first, its own subordinate is out of range; the shallow path has room for it.
        $taId = 'https://ta.example.org';
        $configs = [
            $taId => $this->entityConfigMock($taId, ['deep', 'x']),
            'deep' => $this->entityConfigMock('deep', ['x']),
            'x' => $this->entityConfigMock('x', ['leaf']),
            'leaf' => $this->entityConfigMock('leaf'),
        ];

        $this->entityStatementFetcherMock->method('fromCacheOrWellKnownEndpoint')
            ->willReturnCallback(
                fn(
                    string $entityId,
                ): \PHPUnit\Framework\MockObject\MockObject => $configs[$entityId] ?? throw new \Exception(
                    'No entity.',
                ),
            );

        $this->subordinateListingFetcherMock->method('fetch')
            ->willReturnCallback(fn(string $endpoint): array => match ($endpoint) {
                $taId . '/list' => ['deep', 'x'],
                'deep/list' => ['x'],
                'x/list' => ['leaf'],
                default => [],
            });

        $this->entityCollectionStoreMock->expects($this->once())
            ->method('store')
            ->with($taId, $this->callback(function (array $entities): bool {
                // Reachable within the depth limit through the trust anchor, so it has to be discovered.
                $this->assertArrayHasKey('leaf', $entities);
                return true;
            }), $this->anything());

        $this->sut(maxDepth: 2)->discover($taId);
    }


    public function testDoesNotSpendBudgetBelowTheDepthLimit(): void
    {
        // 'deep' sits at the depth limit, so its own subordinates are out of range. Fetching them anyway
        // would spend budget that 'sibling', which is within range, has a claim on.
        $taId = 'https://ta.example.org';
        $configs = [
            $taId => $this->entityConfigMock($taId, ['deep', 'sibling']),
            'deep' => $this->entityConfigMock('deep', ['tooDeep1', 'tooDeep2']),
            'sibling' => $this->entityConfigMock('sibling'),
        ];
        $fetched = [];

        $this->entityStatementFetcherMock->method('fromCacheOrWellKnownEndpoint')
            ->willReturnCallback(
                function (
                    string $entityId,
                ) use (
                    $configs,
                    &$fetched,
                ): \PHPUnit\Framework\MockObject\MockObject {
                    $fetched[] = $entityId;

                    return $configs[$entityId] ?? throw new \Exception('No entity.');
                },
            );

        $this->subordinateListingFetcherMock->method('fetch')
            ->willReturnCallback(fn(string $endpoint): array => match ($endpoint) {
                $taId . '/list' => ['deep', 'sibling'],
                'deep/list' => ['tooDeep1', 'tooDeep2'],
                default => [],
            });

        $this->sut(maxDepth: 1)->discover($taId);

        $this->assertSame([$taId, 'deep', 'sibling'], $fetched);
    }


    public function testCountsAnEntityOnceWhenReachableByTwoPaths(): void
    {
        // TA -> deep -> x, TA -> x, x -> leaf. Four unique entities, so a limit of four must fit them all
        // even though 'x' is named by two different authorities.
        $taId = 'https://ta.example.org';
        $configs = [
            $taId => $this->entityConfigMock($taId, ['deep', 'x']),
            'deep' => $this->entityConfigMock('deep', ['x']),
            'x' => $this->entityConfigMock('x', ['leaf']),
            'leaf' => $this->entityConfigMock('leaf'),
        ];

        $this->entityStatementFetcherMock->method('fromCacheOrWellKnownEndpoint')
            ->willReturnCallback(
                fn(
                    string $entityId,
                ): \PHPUnit\Framework\MockObject\MockObject => $configs[$entityId] ?? throw new \Exception(
                    'No entity.',
                ),
            );

        $this->subordinateListingFetcherMock->method('fetch')
            ->willReturnCallback(fn(string $endpoint): array => match ($endpoint) {
                $taId . '/list' => ['deep', 'x'],
                'deep/list' => ['x'],
                'x/list' => ['leaf'],
                default => [],
            });

        $this->loggerMock->expects($this->never())->method('warning');

        $this->entityCollectionStoreMock->expects($this->once())
            ->method('store')
            ->with($taId, $this->callback(function (array $entities) use ($taId): bool {
                $this->assertCount(4, $entities);
                foreach ([$taId, 'deep', 'x', 'leaf'] as $expectedId) {
                    $this->assertArrayHasKey($expectedId, $entities);
                }

                return true;
            }), $this->anything());

        $this->sut(maxDiscoveredEntities: 4)->discover($taId);
    }
}
