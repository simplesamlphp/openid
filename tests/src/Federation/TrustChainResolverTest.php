<?php

declare(strict_types=1);

namespace SimpleSAML\Test\OpenID\Federation;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\SimpleCache\CacheInterface;
use SimpleSAML\OpenID\Decorators\CacheDecorator;
use SimpleSAML\OpenID\Decorators\DateIntervalDecorator;
use SimpleSAML\OpenID\Exceptions\TrustChainException;
use SimpleSAML\OpenID\Exceptions\TrustChainResolutionBudgetException;
use SimpleSAML\OpenID\Federation\EntityStatement;
use SimpleSAML\OpenID\Federation\EntityStatementFetcher;
use SimpleSAML\OpenID\Federation\Factories\TrustChainBagFactory;
use SimpleSAML\OpenID\Federation\Factories\TrustChainFactory;
use SimpleSAML\OpenID\Federation\TrustChain;
use SimpleSAML\OpenID\Federation\TrustChainBag;
use SimpleSAML\OpenID\Federation\TrustChainResolver;
use SimpleSAML\OpenID\Utils\ValueFormatter;

#[CoversClass(TrustChainResolver::class)]
#[UsesClass(CacheDecorator::class)]
#[UsesClass(DateIntervalDecorator::class)]
#[UsesClass(TrustChainBagFactory::class)]
#[UsesClass(TrustChainBag::class)]
#[UsesClass(ValueFormatter::class)]
final class TrustChainResolverTest extends TestCase
{
    protected MockObject $entityStatementFetcherMock;

    protected MockObject $trustChainFactoryMock;

    protected MockObject $trustChainBagFactoryMock;

    /**
     * @var \PHPUnit\Framework\MockObject\Stub&\SimpleSAML\OpenID\Decorators\DateIntervalDecorator
     */
    protected \PHPUnit\Framework\MockObject\Stub $maxCacheDurationDecorator;

    protected MockObject $cacheDecoratorMock;

    protected MockObject $loggerMock;

    protected int $maxTrustChainDepth;

    protected int $maxAuthorityHints;

    protected int $maxTrustChainFetches;

    protected int $trustChainResolveTimeout;

    protected MockObject $leafEntityConfigurationMock;

    protected MockObject $intermediateEntityConfigurationMock;

    protected MockObject $trustAnchorEntityConfigurationMock;

    protected array $configChainSample = [];


    protected function setUp(): void
    {
        $this->entityStatementFetcherMock = $this->createMock(EntityStatementFetcher::class);
        $this->trustChainFactoryMock = $this->createMock(TrustChainFactory::class);
        $this->trustChainBagFactoryMock = $this->createMock(TrustChainBagFactory::class);
        $this->maxCacheDurationDecorator = $this->createStub(DateIntervalDecorator::class);
        $this->cacheDecoratorMock = $this->createMock(CacheDecorator::class);
        $this->loggerMock = $this->createMock(LoggerInterface::class);
        $this->maxTrustChainDepth = 5;
        $this->maxAuthorityHints = 3;
        $this->maxTrustChainFetches = 100;
        $this->trustChainResolveTimeout = 30;

        $this->leafEntityConfigurationMock = $this->createMock(EntityStatement::class);
        $this->intermediateEntityConfigurationMock = $this->createMock(EntityStatement::class);
        $this->trustAnchorEntityConfigurationMock = $this->createMock(EntityStatement::class);

        $this->configChainSample = [
            'l' => $this->leafEntityConfigurationMock,
            'i' => $this->intermediateEntityConfigurationMock,
            't' => $this->trustAnchorEntityConfigurationMock,
        ];

        foreach ($this->configChainSample as $entityId => $entityConfigurationMock) {
            $entityConfigurationMock->method('getIssuer')->willReturn($entityId);
            $entityConfigurationMock->method('getSubject')->willReturn($entityId);
        }

        $this->entityStatementFetcherMock
            ->method('fromCacheOrFetchEndpoint')
            ->willReturnCallback(fn(string $subjectId, EntityStatement $issuerConfiguration): EntityStatement =>
                $this->statement($issuerConfiguration->getIssuer(), $subjectId));
    }


    protected function statement(string $issuer, string $subject): EntityStatement
    {
        $statement = $this->createStub(EntityStatement::class);
        $statement->method('getIssuer')->willReturn($issuer);
        $statement->method('getSubject')->willReturn($subject);

        return $statement;
    }


    /**
     * @param string[] $authorityHints
     */
    protected function configuration(string $entityId, array $authorityHints): EntityStatement
    {
        $configuration = $this->createStub(EntityStatement::class);
        $configuration->method('getIssuer')->willReturn($entityId);
        $configuration->method('getSubject')->willReturn($entityId);
        $configuration->method('getAuthorityHints')->willReturn($authorityHints);

        return $configuration;
    }


    /**
     * @param string[] $tokens
     */
    protected function trustChain(
        string $leaf,
        string $trustAnchor,
        array $tokens = ['token'],
        int $expirationTime = PHP_INT_MAX,
    ): TrustChain&Stub {
        $trustChain = $this->createStub(TrustChain::class);
        $trustChain->method('getResolvedLeaf')->willReturn($this->statement($leaf, $leaf));
        $trustChain->method('getResolvedTrustAnchor')->willReturn($this->statement($trustAnchor, $trustAnchor));
        $trustChain->method('jsonSerialize')->willReturn($tokens);
        $trustChain->method('getResolvedExpirationTime')->willReturn($expirationTime);

        return $trustChain;
    }


    /**
     * @param array<string,mixed> $entries
     * @param int[] $ttls Populated with the TTL of each entry which is set.
     */
    protected function cacheDecorator(array $entries = [], array &$ttls = []): CacheDecorator
    {
        $cache = $this->createStub(CacheInterface::class);
        $cache->method('get')->willReturnCallback(
            function (string $key, mixed $default) use (&$entries): mixed {
                return $entries[$key] ?? $default;
            },
        );
        $cache->method('set')->willReturnCallback(
            function (string $key, mixed $value, int $ttl) use (&$entries, &$ttls): bool {
                $entries[$key] = $value;
                $ttls[] = $ttl;
                return true;
            },
        );

        return new CacheDecorator($cache);
    }


    protected function sut(
        ?EntityStatementFetcher $entityStatementFetcher = null,
        ?TrustChainFactory $trustChainFactory = null,
        ?TrustChainBagFactory $trustChainBagFactory = null,
        ?DateIntervalDecorator $maxCacheDurationDecorator = null,
        ?CacheDecorator $cacheDecorator = null,
        ?LoggerInterface $logger = null,
        ?int $maxTrustChainDepth = null,
        ?int $maxAuthorityHints = null,
        ?int $maxTrustChainFetches = null,
        ?int $trustChainResolveTimeout = null,
    ): TrustChainResolver {
        return new TrustChainResolver(
            ...$this->sutConstructorArgs(
                $entityStatementFetcher,
                $trustChainFactory,
                $trustChainBagFactory,
                $maxCacheDurationDecorator,
                $cacheDecorator,
                $logger,
                $maxTrustChainDepth,
                $maxAuthorityHints,
                $maxTrustChainFetches,
                $trustChainResolveTimeout,
            ),
        );
    }


    /**
     * @return array<int,mixed>
     */
    protected function sutConstructorArgs(
        ?EntityStatementFetcher $entityStatementFetcher = null,
        ?TrustChainFactory $trustChainFactory = null,
        ?TrustChainBagFactory $trustChainBagFactory = null,
        ?DateIntervalDecorator $maxCacheDurationDecorator = null,
        ?CacheDecorator $cacheDecorator = null,
        ?LoggerInterface $logger = null,
        ?int $maxTrustChainDepth = null,
        ?int $maxAuthorityHints = null,
        ?int $maxTrustChainFetches = null,
        ?int $trustChainResolveTimeout = null,
    ): array {
        return [
            $entityStatementFetcher ?? $this->entityStatementFetcherMock,
            $trustChainFactory ?? $this->trustChainFactoryMock,
            $trustChainBagFactory ?? $this->trustChainBagFactoryMock,
            $maxCacheDurationDecorator ?? $this->maxCacheDurationDecorator,
            $cacheDecorator ?? $this->cacheDecoratorMock,
            $logger ?? $this->loggerMock,
            $maxTrustChainDepth ?? $this->maxTrustChainDepth,
            $maxAuthorityHints ?? $this->maxAuthorityHints,
            $maxTrustChainFetches ?? $this->maxTrustChainFetches,
            $trustChainResolveTimeout ?? $this->trustChainResolveTimeout,
        ];
    }


    public function testCanCreateInstance(): void
    {
        $this->assertInstanceOf(TrustChainResolver::class, $this->sut());
    }


    public function testCanGetConfigurationChains(): void
    {
        $this->entityStatementFetcherMock
            ->expects($this->exactly(3))
            ->method('fromCacheOrWellKnownEndpoint')
            ->willReturnCallback(
                fn(string $entityId) =>
                    $this->configChainSample[$entityId] ?? throw new \Exception('No entity.'),
            );

        $this->leafEntityConfigurationMock
            ->expects($this->once())
            ->method('getAuthorityHints')
            ->willReturn(['i']);
        $this->intermediateEntityConfigurationMock
            ->expects($this->once())
            ->method('getAuthorityHints')
            ->willReturn(['t']);
        $this->trustAnchorEntityConfigurationMock
            ->expects($this->never())
            ->method('getAuthorityHints');

        $configurationChains = $this->sut()->getConfigurationChains('l', ['t']);

        $this->assertCount(1, $configurationChains);
        $this->assertCount(3, $configurationChains[0]);
    }


    public function testWontStartGettingConfigurationChainsIfNoTrustAnchorIds(): void
    {
        $this->loggerMock
            ->expects($this->atLeastOnce())
            ->method('error')
            ->with($this->stringContains('start condition'));

        $this->assertEmpty($this->sut()->getConfigurationChains('l', []));
    }


    public function testCanLimitMaximumConfigurationChainDepth(): void
    {
        $sut = $this->sut(maxTrustChainDepth: 2);

        $this->entityStatementFetcherMock
            ->expects($this->exactly(2))
            ->method('fromCacheOrWellKnownEndpoint')
            ->willReturnCallback(fn(string $entityId) =>
                $this->configChainSample[$entityId] ?? throw new \Exception('No entity.'));

        $this->leafEntityConfigurationMock
            ->method('getAuthorityHints')
            ->willReturn(['i']);
        $this->intermediateEntityConfigurationMock
            ->method('getAuthorityHints')
            ->willReturn(['t']);
        $this->trustAnchorEntityConfigurationMock
            ->expects($this->never())
            ->method('getPayloadClaim');

        $this->loggerMock
            ->expects($this->atLeastOnce())
            ->method('error')
            ->with($this->stringContains('depth'));

        $this->assertEmpty($sut->getConfigurationChains('l', ['t']));
    }


    public function testCanDetectLoopInConfigurationChains(): void
    {
        $this->entityStatementFetcherMock
            ->method('fromCacheOrWellKnownEndpoint')
            ->willReturnCallback(fn(string $entityId): \SimpleSAML\OpenID\Federation\EntityStatement =>
                $this->configChainSample[$entityId] ?? throw new \Exception('No entity.'));

        $this->leafEntityConfigurationMock
            ->method('getAuthorityHints')
            ->willReturn(['i', 'l']);

        $this->loggerMock
            ->expects($this->atLeastOnce())
            ->method('error')
            ->with($this->stringContains('loop'));

        $this->assertEmpty($this->sut()->getConfigurationChains('l', ['t']));
    }


    public function testConfigurationChainIsEmptyOnConfigurationFetchError(): void
    {
        $this->entityStatementFetcherMock->method('fromCacheOrWellKnownEndpoint')
            ->willThrowException(new \Exception('Error'));

        $this->assertEmpty($this->sut()->getConfigurationChains('l', ['t']));
    }


    public function testAnAuthorityHintWhichIsThereTwiceIsFollowedOnce(): void
    {
        $configurations = ['l' => $this->configuration('l', ['t', 't']), 't' => $this->configuration('t', [])];
        $this->entityStatementFetcherMock->expects($this->exactly(2))->method('fromCacheOrWellKnownEndpoint')
            ->willReturnCallback(static fn(string $entityId): EntityStatement => $configurations[$entityId]);

        // So it counts once too.
        $sut = $this->sut(maxAuthorityHints: 1);
        $this->assertSame([$configurations], $sut->getConfigurationChains('l', ['t']));
    }


    public function testCanBailOnMaxAuthorityHintsRule(): void
    {
        $sut = $this->sut(maxAuthorityHints: 1);

        $this->entityStatementFetcherMock
            ->method('fromCacheOrWellKnownEndpoint')
            ->willReturnCallback(fn(string $entityId): \SimpleSAML\OpenID\Federation\EntityStatement =>
                $this->configChainSample[$entityId] ?? throw new \Exception('No entity.'));

        $this->loggerMock
            ->expects($this->atLeastOnce())
            ->method('error')
            ->with($this->stringContains('kuku'));

        $this->leafEntityConfigurationMock
            ->method('getAuthorityHints')
            ->willReturn(['i', 'l']);

        $this->assertEmpty($sut->getConfigurationChains('l', ['t']));
    }


    public function testCanResolveTrustChain(): void
    {
        $this->entityStatementFetcherMock
            ->method('fromCacheOrWellKnownEndpoint')
            ->willReturnCallback(fn(string $entityId): \SimpleSAML\OpenID\Federation\EntityStatement =>
                $this->configChainSample[$entityId] ?? throw new \Exception('No entity.'));

        $this->leafEntityConfigurationMock
            ->expects($this->once())
            ->method('getAuthorityHints')
            ->willReturn(['i']);
        $this->intermediateEntityConfigurationMock
            ->expects($this->once())
            ->method('getAuthorityHints')
            ->willReturn(['t']);
        $this->trustAnchorEntityConfigurationMock
            ->expects($this->never())
            ->method('getAuthorityHints');

        $this->trustChainBagFactoryMock->expects($this->once())->method('build');
        $this->cacheDecoratorMock->expects($this->once())->method('set');

        $this->sut()->for('l', ['t']);
    }


    public function testCanResolveMultipleTrustChains(): void
    {
        $this->entityStatementFetcherMock
            ->method('fromCacheOrWellKnownEndpoint')
            ->willReturnCallback(fn(string $entityId): \SimpleSAML\OpenID\Federation\EntityStatement =>
                $this->configChainSample[$entityId] ?? throw new \Exception('No entity.'));

        $this->leafEntityConfigurationMock
            ->expects($this->once())
            ->method('getAuthorityHints')
            ->willReturn(['i', 't']);

        $this->trustChainBagFactoryMock->expects($this->once())->method('build');
        $this->cacheDecoratorMock->expects($this->exactly(2))->method('set');

        $this->sut()->for('l', ['i', 't']);
    }


    public function testCanResolveTrustChainForTrustAnchorOnly(): void
    {
        $this->entityStatementFetcherMock
            ->method('fromCacheOrWellKnownEndpoint')
            ->willReturnCallback(fn(string $entityId): \SimpleSAML\OpenID\Federation\EntityStatement =>
                $this->configChainSample[$entityId] ?? throw new \Exception('No entity.'));

        $this->trustChainFactoryMock->expects($this->once())->method('forTrustAnchor');

        $this->trustChainBagFactoryMock->expects($this->once())->method('build');
        // It is the Entity Configuration, which is cached on its own.
        $this->cacheDecoratorMock->expects($this->never())->method('set');

        $this->sut()->for('t', ['t']);
    }


    public function testTrustChainResolveChecksCacheFirst(): void
    {
        $this->cacheDecoratorMock
            ->expects($this->once())
            ->method('get')
            ->with(null, 'openid.federation.trust-chains', 'l', 't')
            ->willReturn([['token']]);

        $this->trustChainFactoryMock
            ->expects($this->once())
            ->method('fromTokens')
            ->with('token')
            ->willReturn($this->trustChain('l', 't'));

        $this->entityStatementFetcherMock
            ->expects($this->never())
            ->method('fromCacheOrWellKnownEndpoint');

        $this->sut()->for('l', ['t']);
    }


    public function testUsesTheTrustChainItCached(): void
    {
        $this->prepareFullConfigChainSample();
        $sut = $this->sut(cacheDecorator: $this->cacheDecorator());

        $this->trustChainFactoryMock->expects($this->once())->method('fromStatements')
            ->willReturn($this->trustChain('l', 't'));
        $this->trustChainFactoryMock->expects($this->once())->method('fromTokens')->with('token')
            ->willReturn($this->trustChain('l', 't'));

        $sut->for('l', ['t']);
        $sut->for('l', ['t']);
    }


    public function testUsesAllTheTrustChainsItCached(): void
    {
        // The leaf has two superiors, and both are under the Trust Anchor.
        $configurations = [
            'l' => $this->configuration('l', ['i', 'j']),
            'i' => $this->configuration('i', ['t']),
            'j' => $this->configuration('j', ['t']),
            't' => $this->configuration('t', []),
        ];
        $this->entityStatementFetcherMock->expects($this->exactly(5))->method('fromCacheOrWellKnownEndpoint')
            ->willReturnCallback(static fn(string $entityId): EntityStatement => $configurations[$entityId]);
        $now = time();
        $this->trustChainFactoryMock->expects($this->exactly(2))->method('fromStatements')
            ->willReturnOnConsecutiveCalls(
                $this->trustChain('l', 't', ['first'], $now + 1000),
                $this->trustChain('l', 't', ['second'], $now + 100),
            );
        $cachedChains = [$this->trustChain('l', 't'), $this->trustChain('l', 't')];
        $this->trustChainFactoryMock->expects($this->exactly(2))->method('fromTokens')
            ->willReturnCallback(fn(string $token): TrustChain => $cachedChains[$token === 'first' ? 0 : 1]);

        $ttls = [];
        $sut = $this->sut(
            trustChainBagFactory: new TrustChainBagFactory(),
            maxCacheDurationDecorator: new DateIntervalDecorator(new \DateInterval('PT500S')),
            cacheDecorator: $this->cacheDecorator(ttls: $ttls),
        );

        $this->assertCount(2, $sut->for('l', ['t'])->getAll());
        $this->assertSame($cachedChains, $sut->for('l', ['t'])->getAll());
        // Kept until the first of them expires, and not kept longer because they are used.
        $this->assertCount(1, $ttls);
        $this->assertEqualsWithDelta(100, $ttls[0], 5);
    }


    public function testResolvesAnewIfOneOfTheCachedTrustChainsCanNotBeUsed(): void
    {
        $this->cacheDecoratorMock->method('get')->willReturn([['good'], ['bad']]);
        $good = $this->trustChain('l', 't');
        $this->trustChainFactoryMock->method('fromTokens')->willReturnCallback(
            static fn(string $token): TrustChain => $token === 'good' ? $good : throw new TrustChainException('Bad.'),
        );
        $this->prepareFullConfigChainSample();
        $resolved = $this->trustChain('l', 't');
        $this->trustChainFactoryMock->expects($this->once())->method('fromStatements')->willReturn($resolved);

        $this->assertSame(
            [$resolved],
            $this->sut(trustChainBagFactory: new TrustChainBagFactory())->for('l', ['t'])->getAll(),
        );
    }


    /**
     * One of the chains is gone, and it can be the one an application needs.
     */
    #[DataProvider('damagedCacheEntryProvider')]
    public function testResolvesAnewIfTheCacheEntryIsDamaged(mixed $entry): void
    {
        $this->cacheDecoratorMock->method('get')->willReturn($entry);
        $this->trustChainFactoryMock->expects($this->never())->method('fromTokens');
        $this->prepareFullConfigChainSample();
        $resolved = $this->trustChain('l', 't');
        $this->trustChainFactoryMock->expects($this->once())->method('fromStatements')->willReturn($resolved);

        $this->assertSame(
            [$resolved],
            $this->sut(trustChainBagFactory: new TrustChainBagFactory())->for('l', ['t'])->getAll(),
        );
    }


    /**
     * @return \Iterator<string, array{mixed}>
     */
    public static function damagedCacheEntryProvider(): \Iterator
    {
        yield 'a string' => ['token'];
        yield 'no first chain' => [[1 => ['token']]];
        yield 'a chain which is a string' => [['token']];
        yield 'a chain without its first token' => [[[1 => 'token']]];
        yield 'a chain with something else than a token' => [[['token', null]]];
        yield 'a chain with a token which is not one' => [[[1]]];
    }


    /**
     * The first of two chains expires while the second one is verified.
     */
    public function testResolvesAnewIfOneOfTheCachedTrustChainsExpiredMeanwhile(): void
    {
        $this->cacheDecoratorMock->method('get')->willReturn([['first'], ['second']]);
        $expired = $this->trustChain('l', 't');
        $expired->method('validateExpirationTime')->willThrowException(new TrustChainException('Too late.'));
        $second = $this->trustChain('l', 't');
        $this->trustChainFactoryMock->method('fromTokens')->willReturnCallback(
            static fn(string $token): TrustChain => $token === 'first' ? $expired : $second,
        );
        $this->prepareFullConfigChainSample();
        $resolved = $this->trustChain('l', 't');
        $this->trustChainFactoryMock->expects($this->once())->method('fromStatements')->willReturn($resolved);

        $this->assertSame(
            [$resolved],
            $this->sut(trustChainBagFactory: new TrustChainBagFactory())->for('l', ['t'])->getAll(),
        );
    }


    /**
     * The leaf names its superiors in another order than the caller names the Trust Anchors.
     *
     * @param string[] $cached
     */
    #[DataProvider('cachedTrustAnchorsProvider')]
    public function testTheOrderOfTheTrustChainsDoesNotDependOnTheCache(array $cached): void
    {
        $configurations = [
            'l' => $this->configuration('l', ['a', 'b']),
            'a' => $this->configuration('a', []),
            'b' => $this->configuration('b', []),
        ];
        $this->entityStatementFetcherMock->method('fromCacheOrWellKnownEndpoint')
            ->willReturnCallback(static fn(string $entityId): EntityStatement => $configurations[$entityId]);
        $trustChains = ['a' => $this->trustChain('l', 'a'), 'b' => $this->trustChain('l', 'b')];
        $this->trustChainFactoryMock->method('fromStatements')->willReturnCallback(
            static fn(EntityStatement ...$statements): TrustChain =>
            $trustChains[$statements[array_key_last($statements)]->getIssuer()],
        );
        $this->trustChainFactoryMock->method('fromTokens')
            ->willReturnCallback(static fn(string $token): TrustChain => $trustChains[$token]);
        $this->cacheDecoratorMock->method('get')->willReturnCallback(
            static fn(mixed $default, string $prefix, string $entityId, string $trustAnchorId): ?array =>
            in_array($trustAnchorId, $cached, true) ? [[$trustAnchorId]] : null,
        );

        $this->assertSame(
            [$trustChains['b'], $trustChains['a']],
            $this->sut(trustChainBagFactory: new TrustChainBagFactory())->for('l', ['b', 'a'])->getAll(),
        );
    }


    /**
     * @return \Iterator<string, array{string[]}>
     */
    public static function cachedTrustAnchorsProvider(): \Iterator
    {
        yield 'none' => [[]];
        yield 'all' => [['a', 'b']];
        yield 'the first' => [['b']];
        yield 'the second' => [['a']];
    }


    #[DataProvider('cacheWriteFailureProvider')]
    public function testReturnsTheTrustChainsItCanNotCache(?\Exception $exception, string $message): void
    {
        $this->prepareFullConfigChainSample();
        $resolved = $this->trustChain('l', 't');
        $this->trustChainFactoryMock->method('fromStatements')->willReturn($resolved);
        $this->cacheDecoratorMock->expects($this->once())->method('set')->willReturnCallback(
            static fn(): bool => $exception instanceof \Exception ? throw $exception : false,
        );
        $this->loggerMock->expects($this->once())->method('warning')->with($this->stringContains($message));

        $this->assertSame(
            [$resolved],
            $this->sut(trustChainBagFactory: new TrustChainBagFactory())->for('l', ['t'])->getAll(),
        );
    }


    /**
     * @return \Iterator<string, array{?\Exception, string}>
     */
    public static function cacheWriteFailureProvider(): \Iterator
    {
        yield 'an exception' => [new \Exception('Full.'), 'Full.'];
        yield 'false' => [null, 'The cache did not take them.'];
    }


    /**
     * The first of two Trust Anchors has its chain in the cache, which expires while the one of the other is resolved.
     */
    public function testLeavesOutATrustChainWhichExpiredWhileOthersWereResolved(): void
    {
        $this->cacheDecoratorMock->method('get')->willReturnCallback(
            static fn(mixed $default, string $prefix, string $entityId, string $trustAnchorId): ?array =>
            $trustAnchorId === 'cached' ? [['token']] : null,
        );
        $expired = $this->trustChain('l', 'cached');
        $checks = 0;
        // It is still valid when it is taken from the cache.
        $expired->method('validateExpirationTime')->willReturnCallback(static function () use (&$checks): void {
            if ($checks++ > 0) {
                throw new TrustChainException('Too late.');
            }
        });
        $this->trustChainFactoryMock->method('fromTokens')->willReturn($expired);
        $this->prepareFullConfigChainSample();
        $resolved = $this->trustChain('l', 't');
        $this->trustChainFactoryMock->method('fromStatements')->willReturn($resolved);

        $this->assertSame(
            [$resolved],
            $this->sut(trustChainBagFactory: new TrustChainBagFactory())->for('l', ['cached', 't'])->getAll(),
        );
        $this->assertSame(2, $checks);
    }


    /**
     * There are two paths from the leaf to "b": through "i", and through "a", which is a Trust Anchor itself.
     *
     * @param \ArrayObject<string,mixed> $cache
     * @return array{\Closure(string...): list<string>, \ArrayObject<string,mixed>}
     */
    private function resolverOfTwoPaths(
        \ArrayObject $cache = new \ArrayObject(),
        ?int $maxTrustChainDepth = null,
        ?int $maxAuthorityHints = null,
        ?int $maxTrustChainFetches = null,
    ): array {
        $configurations = [
            'l' => $this->configuration('l', ['a', 'i']),
            'a' => $this->configuration('a', ['b']),
            'i' => $this->configuration('i', ['b']),
            'b' => $this->configuration('b', []),
        ];
        $this->entityStatementFetcherMock->method('fromCacheOrWellKnownEndpoint')
            ->willReturnCallback(static fn(string $entityId): EntityStatement => $configurations[$entityId]);
        // The tokens of a chain are the issuers on its path.
        $build = fn(string ...$issuers): TrustChain =>
        $this->trustChain('l', $issuers[array_key_last($issuers)], array_values($issuers));
        $this->trustChainFactoryMock->method('fromTokens')->willReturnCallback($build);
        $this->trustChainFactoryMock->method('fromStatements')->willReturnCallback(
            static fn(EntityStatement ...$statements): TrustChain =>
            $build(...array_map(static fn(EntityStatement $statement): string => $statement->getIssuer(), $statements)),
        );

        $cacheMock = $this->createStub(CacheInterface::class);
        $cacheMock->method('get')->willReturnCallback(
            static fn(string $key, mixed $default): mixed => $cache[$key] ?? $default,
        );
        $cacheMock->method('set')->willReturnCallback(static function (string $key, mixed $value) use ($cache): bool {
            $cache[$key] = $value;

            return true;
        });
        $sut = $this->sut(
            trustChainBagFactory: new TrustChainBagFactory(),
            cacheDecorator: new CacheDecorator($cacheMock),
            maxTrustChainDepth: $maxTrustChainDepth,
            maxAuthorityHints: $maxAuthorityHints,
            maxTrustChainFetches: $maxTrustChainFetches,
        );

        return [
            static fn(string ...$trustAnchorIds): array => array_map(
                static fn(TrustChain $trustChain): string => implode(' ', $trustChain->jsonSerialize()),
                $sut->for('l', $trustAnchorIds)->getAll(),
            ),
            $cache,
        ];
    }


    /**
     * A path ends at the first Trust Anchor on it, so there is no chain to "b" through "a".
     */
    public function testTheTrustChainsFoundDoNotDependOnWhichOnesAreInTheCache(): void
    {
        [$resolve, $cache] = $this->resolverOfTwoPaths();
        $expected = ['l a a', 'l i b b'];

        $this->assertSame($expected, $resolve('a', 'b'));
        $this->assertCount(2, $cache);

        foreach (array_keys($cache->getArrayCopy()) as $key) {
            $entry = $cache[$key];
            unset($cache[$key]);
            $this->assertSame($expected, $resolve('a', 'b'));
            $this->assertSame($entry, $cache[$key]);
        }
    }


    public function testTheTrustChainsFoundAreWithinTheLimitsOfTheResolverWhichIsAsked(): void
    {
        [$resolve, $cache] = $this->resolverOfTwoPaths();
        $this->assertSame(['l a b b', 'l i b b'], $resolve('b'));
        [$resolveWithShortChains] = $this->resolverOfTwoPaths($cache, 2);
        $this->assertSame(['l a a'], $resolveWithShortChains('a'));

        $others = [
            $resolveWithShortChains,
            $this->resolverOfTwoPaths($cache, maxAuthorityHints: 1)[0],
            $this->resolverOfTwoPaths($cache, maxTrustChainFetches: 2)[0],
        ];

        foreach ($others as $index => $resolveWithinLimits) {
            try {
                $resolveWithinLimits('b');
                $this->fail('Used the trust chains of a resolver with other limits: ' . $index);
            } catch (TrustChainException) {
                $this->addToAssertionCount(1);
            }
        }
    }


    public function testATrustAnchorWhichIsNamedTwiceMakesNoDifference(): void
    {
        [$resolve] = $this->resolverOfTwoPaths();

        // Neither when they are resolved nor when they come from the cache.
        $this->assertSame(['l a b b', 'l i b b'], $resolve('b', 'b'));
        $this->assertSame(['l a b b', 'l i b b'], $resolve('b', 'b'));
    }


    public function testTheTrustChainsFoundDoNotDependOnWhatWasCachedForOtherTrustAnchors(): void
    {
        [$resolve, $cache] = $this->resolverOfTwoPaths();

        $this->assertSame(['l a a', 'l i b b'], $resolve('a', 'b'));
        $this->assertSame(['l a b b', 'l i b b'], $resolve('b'));
        $this->assertCount(3, $cache);

        // The order of the Trust Anchors makes no difference to the chains, only to which come first.
        $this->assertSame(['l i b b', 'l a a'], $resolve('b', 'a'));
        $this->assertCount(3, $cache);
    }


    /**
     * @param string[][] $cachedTrustChains
     */
    #[DataProvider('cachedTrustChainsProvider')]
    public function testResolutionDeadlineIsCheckedAroundEachCachedTrustChain(array $cachedTrustChains): void
    {
        $this->cacheDecoratorMock->method('get')->willReturn($cachedTrustChains);

        $sut = $this->getMockBuilder(TrustChainResolver::class)
            ->setConstructorArgs($this->sutConstructorArgs(trustChainResolveTimeout: 10))
            ->onlyMethods(['currentTimestamp'])
            ->getMock();
        $now = 1000.0;
        $sut->method('currentTimestamp')->willReturnCallback(static function () use (&$now): float {
            return $now;
        });
        // Building the first one takes all the time there is, and more.
        $this->trustChainFactoryMock->expects($this->once())->method('fromTokens')->willReturnCallback(
            function () use (&$now): TrustChain {
                $now += 11.0;
                return $this->trustChain('l', 't');
            },
        );
        $this->entityStatementFetcherMock->expects($this->never())->method('fromCacheOrWellKnownEndpoint');

        $this->expectException(TrustChainResolutionBudgetException::class);

        $sut->for('l', ['t']);
    }


    /**
     * @return \Iterator<string, array{string[][]}>
     */
    public static function cachedTrustChainsProvider(): \Iterator
    {
        yield 'another one left' => [[['first'], ['second']]];
        yield 'none left' => [[['first']]];
    }


    public function testDoesNotUseATrustChainCachedByAReleaseWhichDidNotCheckItsSubject(): void
    {
        // Such a release resolved a chain for one Entity, and cached it under the name of the one the chain is about.
        // Later ones kept one chain where there can be more.
        $cacheDecorator = $this->cacheDecorator([
            CacheDecorator::keyFor('l', 't') => ['token'],
            CacheDecorator::keyFor('openid.federation.trust-chain', 'l', 't') => ['token'],
        ]);
        $this->prepareFullConfigChainSample();

        $this->trustChainFactoryMock->expects($this->never())->method('fromTokens');
        $this->trustChainFactoryMock->expects($this->once())->method('fromStatements')
            ->willReturn($this->trustChain('l', 't'));

        $this->sut(cacheDecorator: $cacheDecorator)->for('l', ['t']);
    }


    /**
     * @return \Iterator<string, array{string, string}>
     */
    public static function otherCachedTrustChainProvider(): \Iterator
    {
        yield 'about another leaf' => ['other', 't'];
        yield 'of another Trust Anchor' => ['l', 'other'];
    }


    #[DataProvider('otherCachedTrustChainProvider')]
    public function testDoesNotUseACachedTrustChainOtherThanTheOneAskedFor(string $leaf, string $trustAnchor): void
    {
        $this->cacheDecoratorMock->method('get')->willReturn([['token']]);
        $this->cacheDecoratorMock->method('set')->willReturn(true);
        $this->trustChainFactoryMock->method('fromTokens')->willReturn($this->trustChain($leaf, $trustAnchor));
        $this->prepareFullConfigChainSample();

        $this->loggerMock->expects($this->once())->method('warning')->with($this->stringContains('Expected'));
        // Resolved anew.
        $this->trustChainFactoryMock->expects($this->once())->method('fromStatements');

        $this->sut()->for('l', ['t']);
    }


    /**
     * @return \Iterator<string, array{string, string}>
     */
    public static function otherConfigurationProvider(): \Iterator
    {
        yield 'the configuration of another Entity' => ['other', 'other'];
        yield 'a statement about it which is not its own' => ['other', 'l'];
        yield 'a statement of its own about another Entity' => ['l', 'other'];
    }


    #[DataProvider('otherConfigurationProvider')]
    public function testRefusesAConfigurationOtherThanTheOneAskedFor(string $issuer, string $subject): void
    {
        $leafEntityConfiguration = $this->createMock(EntityStatement::class);
        $leafEntityConfiguration->method('getIssuer')->willReturn($issuer);
        $leafEntityConfiguration->method('getSubject')->willReturn($subject);
        $leafEntityConfiguration->expects($this->never())->method('getAuthorityHints');
        $this->configChainSample['l'] = $leafEntityConfiguration;
        $this->prepareFullConfigChainSample();

        $this->assertSame([], $this->sut()->getConfigurationChains('l', ['t']));
    }


    /**
     * @return \Iterator<string, array{string, string}>
     */
    public static function otherSubordinateStatementProvider(): \Iterator
    {
        yield 'about another Entity' => ['i', 'other'];
        yield 'of another issuer' => ['other', 'l'];
    }


    #[DataProvider('otherSubordinateStatementProvider')]
    public function testRefusesASubordinateStatementOtherThanTheOneAskedFor(string $issuer, string $subject): void
    {
        $this->prepareFullConfigChainSample();
        $entityStatementFetcherMock = $this->createMock(EntityStatementFetcher::class);
        $entityStatementFetcherMock->method('fromCacheOrWellKnownEndpoint')
            ->willReturnCallback(fn(string $entityId): EntityStatement => $this->configChainSample[$entityId]);
        $entityStatementFetcherMock->method('fromCacheOrFetchEndpoint')->willReturnCallback(
            fn(string $subjectId, EntityStatement $issuerConfiguration): EntityStatement => $subjectId === 'l' ?
            $this->statement($issuer, $subject) :
            $this->statement($issuerConfiguration->getIssuer(), $subjectId),
        );

        $this->trustChainFactoryMock->expects($this->never())->method('fromStatements');
        $this->cacheDecoratorMock->expects($this->never())->method('set');
        $this->expectException(TrustChainException::class);

        $this->sut($entityStatementFetcherMock)->for('l', ['t']);
    }


    public function testCanWarnOnCacheErrorDuringTrustChainResolution(): void
    {
        $this->cacheDecoratorMock
            ->expects($this->once())
            ->method('get')
            ->willThrowException(new \Exception('Error'));

        $this->trustChainFactoryMock
            ->expects($this->never())
            ->method('fromTokens');

        $this->loggerMock
            ->expects($this->atLeastOnce())
            ->method('warning')
            ->with($this->stringContains('cache'));

        $this->expectException(TrustChainException::class);
        $this->expectExceptionMessage('no common trust anchors');

        $this->sut()->for('l', ['t']);
    }


    public function testCanWarnOnTrustChainResolutionSubordinateStatementFetchError(): void
    {
        $this->entityStatementFetcherMock
            ->method('fromCacheOrWellKnownEndpoint')
            ->willReturnCallback(fn(string $entityId): \SimpleSAML\OpenID\Federation\EntityStatement =>
                $this->configChainSample[$entityId] ?? throw new \Exception('No entity.'));

        $this->entityStatementFetcherMock
            ->method('fromCacheOrFetchEndpoint')
            ->willThrowException(new \Exception('fetch error'));

        $this->leafEntityConfigurationMock
            ->expects($this->once())
            ->method('getAuthorityHints')
            ->willReturn(['i']);
        $this->intermediateEntityConfigurationMock
            ->expects($this->once())
            ->method('getAuthorityHints')
            ->willReturn(['t']);

        $this->loggerMock
            ->expects($this->atLeastOnce())
            ->method('error');

        $this->expectException(TrustChainException::class);

        $this->sut()->for('l', ['t']);
    }


    public function testTrustChainResolveThrowsOnTrustChainBagFactoryError(): void
    {
        $this->entityStatementFetcherMock
            ->method('fromCacheOrWellKnownEndpoint')
            ->willReturnCallback(fn(string $entityId): \SimpleSAML\OpenID\Federation\EntityStatement =>
                $this->configChainSample[$entityId] ?? throw new \Exception('No entity.'));

        $this->leafEntityConfigurationMock
            ->expects($this->once())
            ->method('getAuthorityHints')
            ->willReturn(['i']);
        $this->intermediateEntityConfigurationMock
            ->expects($this->once())
            ->method('getAuthorityHints')
            ->willReturn(['t']);

        $this->trustChainBagFactoryMock->expects($this->once())->method('build')
        ->willThrowException(new TrustChainException('Error'));

        $this->expectException(TrustChainException::class);
        $this->expectExceptionMessage('Bag');
        $this->loggerMock
            ->expects($this->atLeastOnce())
            ->method('error')
            ->with($this->stringContains('Bag'));

        $this->sut()->for('l', ['t']);
    }


    public function testTrustChainResolveThrowsOnValidationStartError(): void
    {
        $this->expectException(TrustChainException::class);
        $this->expectExceptionMessage('Validation error');

        $this->sut()->for('', []);
    }


    /**
     * Let the leaf and the intermediate both point to each other's authority, so the recursion has more paths to
     * walk than the budget allows.
     */
    protected function prepareFullConfigChainSample(): void
    {
        $this->entityStatementFetcherMock
            ->method('fromCacheOrWellKnownEndpoint')
            ->willReturnCallback(fn(string $entityId): EntityStatement =>
                $this->configChainSample[$entityId] ?? throw new \Exception('No entity.'));

        $this->leafEntityConfigurationMock
            ->method('getAuthorityHints')
            ->willReturn(['i']);
        $this->intermediateEntityConfigurationMock
            ->method('getAuthorityHints')
            ->willReturn(['t']);
    }


    public function testCanLimitTotalNumberOfConfigurationFetches(): void
    {
        // Resolving l -> i -> t needs three configuration fetches, so two is one short.
        $sut = $this->sut(maxTrustChainFetches: 2);

        $this->prepareFullConfigChainSample();

        $this->loggerMock
            ->expects($this->atLeastOnce())
            ->method('error')
            ->with($this->stringContains('entity statement fetches'));

        $this->expectException(TrustChainResolutionBudgetException::class);
        $this->expectExceptionMessage('maximum allowed number of 2 entity statement fetches');

        $sut->getConfigurationChains('l', ['t']);
    }


    public function testFetchBudgetAlsoCoversSubordinateStatements(): void
    {
        // Three configuration fetches are affordable, the subordinate statement fetches that follow are not.
        $sut = $this->sut(maxTrustChainFetches: 3);

        $this->prepareFullConfigChainSample();

        $this->entityStatementFetcherMock
            ->expects($this->never())
            ->method('fromCacheOrFetchEndpoint');

        $this->expectException(TrustChainResolutionBudgetException::class);

        $sut->for('l', ['t']);
    }


    public function testFetchBudgetIsResetForEachResolution(): void
    {
        // Exactly enough for one resolution: three configurations plus two subordinate statements.
        $sut = $this->sut(maxTrustChainFetches: 5);

        $this->prepareFullConfigChainSample();

        $this->trustChainBagFactoryMock->expects($this->exactly(2))->method('build');

        $sut->for('l', ['t']);
        // Would throw if the budget spent above was carried over.
        $sut->for('l', ['t']);
    }


    public function testFetchBudgetIsResetForEachConfigurationChainsCall(): void
    {
        $sut = $this->sut(maxTrustChainFetches: 3);

        $this->prepareFullConfigChainSample();

        $this->assertCount(1, $sut->getConfigurationChains('l', ['t']));
        // Would throw if the budget spent above was carried over.
        $this->assertCount(1, $sut->getConfigurationChains('l', ['t']));
    }


    public function testCanLimitTrustChainResolutionDuration(): void
    {
        $sut = $this->getMockBuilder(TrustChainResolver::class)
            ->setConstructorArgs($this->sutConstructorArgs(trustChainResolveTimeout: 30))
            ->onlyMethods(['currentTimestamp'])
            ->getMock();

        // First call sets the deadline at 0 + 30, the second one is well past it.
        $sut->method('currentTimestamp')->willReturnOnConsecutiveCalls(0.0, 1000.0);

        $this->prepareFullConfigChainSample();

        $this->loggerMock
            ->expects($this->atLeastOnce())
            ->method('error')
            ->with($this->stringContains('maximum allowed duration'));

        $this->expectException(TrustChainResolutionBudgetException::class);
        $this->expectExceptionMessage('maximum allowed duration of 30 seconds');

        $sut->getConfigurationChains('l', ['t']);
    }


    public function testResolutionDeadlineIsCheckedBeforeCachedTrustChainLookup(): void
    {
        $sut = $this->getMockBuilder(TrustChainResolver::class)
            ->setConstructorArgs($this->sutConstructorArgs(trustChainResolveTimeout: 30))
            ->onlyMethods(['currentTimestamp'])
            ->getMock();

        // First call sets the deadline at 0 + 30, the second one is well past it.
        $sut->method('currentTimestamp')->willReturnOnConsecutiveCalls(0.0, 1000.0);

        // The deadline has to be enforced before any per trust anchor work, cache lookups included.
        $this->cacheDecoratorMock->expects($this->never())->method('get');
        $this->entityStatementFetcherMock->expects($this->never())->method('fromCacheOrWellKnownEndpoint');

        $this->expectException(TrustChainResolutionBudgetException::class);
        $this->expectExceptionMessage('maximum allowed duration of 30 seconds');

        $sut->for('l', ['t']);
    }


    public function testResolutionBudgetValuesAreClamped(): void
    {
        $sut = $this->sut(maxTrustChainFetches: 0, trustChainResolveTimeout: 0);
        $this->assertSame(1, $sut->getMaxTrustChainFetches());
        $this->assertSame(1, $sut->getTrustChainResolveTimeout());

        $sut = $this->sut(maxTrustChainFetches: 100000, trustChainResolveTimeout: 100000);
        $this->assertSame(1000, $sut->getMaxTrustChainFetches());
        $this->assertSame(300, $sut->getTrustChainResolveTimeout());
    }


    public function testPassesResolutionDeadlineDownToEachFetch(): void
    {
        $sut = $this->sut(trustChainResolveTimeout: 30);
        $observedDeadlines = [];
        $startedAt = microtime(true);

        $this->entityStatementFetcherMock
            ->method('fromCacheOrWellKnownEndpoint')
            ->willReturnCallback(function (
                string $entityId,
                mixed $wellKnownEnum = null,
                ?float $deadlineTimestamp = null,
            ) use (&$observedDeadlines): EntityStatement {
                $observedDeadlines[] = $deadlineTimestamp;

                return $this->configChainSample[$entityId] ?? throw new \Exception('No entity.');
            });

        $this->leafEntityConfigurationMock->method('getAuthorityHints')->willReturn(['i']);
        $this->intermediateEntityConfigurationMock->method('getAuthorityHints')->willReturn(['t']);

        $sut->getConfigurationChains('l', ['t']);

        $this->assertCount(3, $observedDeadlines);

        foreach ($observedDeadlines as $deadline) {
            $this->assertNotNull($deadline, 'Every fetch has to be bounded by the resolution deadline.');
            $this->assertGreaterThan($startedAt, $deadline);
            // The budget opens once the call is under way, a moment after the time captured above.
            $this->assertLessThanOrEqual($startedAt + 31, $deadline);
        }
    }


    public function testFetchDeadlineDoesNotRestartAsBudgetIsSpent(): void
    {
        $sut = $this->getMockBuilder(TrustChainResolver::class)
            ->setConstructorArgs($this->sutConstructorArgs(trustChainResolveTimeout: 30))
            ->onlyMethods(['currentTimestamp'])
            ->getMock();

        // Budget opens at 0, so the deadline is at 30. Each fetch then takes 10 seconds of it.
        $now = 0.0;
        // Bound by reference: an arrow function would capture the starting value and never see it move.
        $sut->method('currentTimestamp')->willReturnCallback(function () use (&$now): float {
            return $now;
        });

        $observedDeadlines = [];

        $this->entityStatementFetcherMock
            ->method('fromCacheOrWellKnownEndpoint')
            ->willReturnCallback(function (
                string $entityId,
                mixed $wellKnownEnum = null,
                ?float $deadlineTimestamp = null,
            ) use (
                &$observedDeadlines,
                &$now,
            ): EntityStatement {
                $observedDeadlines[] = $deadlineTimestamp;
                $now += 10.0;

                return $this->configChainSample[$entityId] ?? throw new \Exception('No entity.');
            });

        $this->leafEntityConfigurationMock->method('getAuthorityHints')->willReturn(['i']);
        $this->intermediateEntityConfigurationMock->method('getAuthorityHints')->willReturn(['t']);

        $sut->getConfigurationChains('l', ['t']);

        // One fixed point in time for the whole resolution, so each fetch inherits what is genuinely left of
        // it rather than a fresh allowance worked out before the previous fetch had spent its share.
        $this->assertSame([30.0, 30.0, 30.0], $observedDeadlines);
    }


    public function testCanGetMaxAuthorityHints(): void
    {
        $this->assertSame($this->maxAuthorityHints, $this->sut()->getMaxAuthorityHints());
    }
}
