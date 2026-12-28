<?php

declare(strict_types=1);

namespace SimpleSAML\OpenID\Federation;

use Psr\Log\LoggerInterface;
use SimpleSAML\OpenID\Codebooks\WellKnownEnum;
use SimpleSAML\OpenID\Decorators\CacheDecorator;
use SimpleSAML\OpenID\Decorators\DateIntervalDecorator;
use SimpleSAML\OpenID\Exceptions\EntityStatementException;
use SimpleSAML\OpenID\Exceptions\TrustChainException;
use SimpleSAML\OpenID\Exceptions\TrustChainResolutionBudgetException;
use SimpleSAML\OpenID\Federation\Factories\TrustChainBagFactory;
use SimpleSAML\OpenID\Federation\Factories\TrustChainFactory;
use SimpleSAML\OpenID\Utils\ValueFormatter;
use Throwable;

/**
 * @see \SimpleSAML\Test\OpenID\Federation\TrustChainResolverTest
 */
class TrustChainResolver
{
    /**
     * First element of the key of the cached Trust Chains of an Entity and a Trust Anchor. Earlier releases kept one
     * chain of the two, with another first element or none, so what they left in a cache is not used.
     */
    protected const CACHE_KEY_PREFIX = 'openid.federation.trust-chains';


    protected int $maxTrustChainDepth;

    protected int $maxAuthorityHints;

    protected int $maxTrustChainFetches;

    protected int $trustChainResolveTimeout;

    /**
     * Number of entity statement fetches still allowed for the resolution currently in progress, or null if no
     * resolution is in progress.
     */
    protected ?int $remainingTrustChainFetches = null;

    /**
     * Timestamp (seconds, with microsecond fraction) after which the resolution currently in progress must abort,
     * or null if no resolution is in progress.
     */
    protected ?float $trustChainResolveDeadline = null;


    public function __construct(
        protected readonly EntityStatementFetcher $entityStatementFetcher,
        protected readonly TrustChainFactory $trustChainFactory,
        protected readonly TrustChainBagFactory $trustChainBagFactory,
        protected readonly DateIntervalDecorator $maxCacheDurationDecorator,
        protected readonly ?CacheDecorator $cacheDecorator = null,
        protected readonly ?LoggerInterface $logger = null,
        int $maxTrustChainDepth = 10,
        int $maxAuthorityHints = 6,
        int $maxTrustChainFetches = 100,
        int $trustChainResolveTimeout = 30,
    ) {
        $this->maxTrustChainDepth = min(20, max(1, $maxTrustChainDepth));
        $this->maxAuthorityHints = min(12, max(1, $maxAuthorityHints));
        $this->maxTrustChainFetches = min(1000, max(1, $maxTrustChainFetches));
        $this->trustChainResolveTimeout = min(300, max(1, $trustChainResolveTimeout));
    }


    /**
     * Current timestamp, in seconds with microsecond fraction. Extracted so it can be controlled in tests.
     */
    protected function currentTimestamp(): float
    {
        return microtime(true);
    }


    /**
     * Open a budget window for a single resolution. Depth and authority hints are per-node limits, so on their own
     * they still allow a node count that is exponential in the depth. These two are the resolution-wide limits.
     */
    protected function startResolutionBudget(): void
    {
        $this->remainingTrustChainFetches = $this->maxTrustChainFetches;
        $this->trustChainResolveDeadline = $this->currentTimestamp() + $this->trustChainResolveTimeout;
    }


    protected function clearResolutionBudget(): void
    {
        $this->remainingTrustChainFetches = null;
        $this->trustChainResolveDeadline = null;
    }


    protected function isResolutionBudgetActive(): bool
    {
        return !is_null($this->remainingTrustChainFetches);
    }


    /**
     * Check the wall clock deadline of the resolution in progress, without charging a fetch against the budget.
     * Use before work that is potentially slow but is not an entity statement fetch.
     *
     * @param array<string,mixed> $debugInfo
     * @throws \SimpleSAML\OpenID\Exceptions\TrustChainResolutionBudgetException
     */
    protected function checkResolutionDeadline(array $debugInfo = []): void
    {
        $deadline = $this->trustChainResolveDeadline;

        // No resolution in progress, or still within the deadline.
        if (is_null($deadline) || ($this->currentTimestamp() <= $deadline)) {
            return;
        }

        $message = sprintf(
            'Trust chain resolution exceeded the maximum allowed duration of %s seconds.',
            $this->trustChainResolveTimeout,
        );
        $this->logger?->error($message, $debugInfo);
        throw new TrustChainResolutionBudgetException($message);
    }


    /**
     * The deadline of the resolution in progress, or null when none is in progress.
     *
     * Handed down as a ceiling for individual fetches. The deadline can only be checked between fetches, so
     * without this a single fetch that never returns would keep a worker for as long as its own timeout
     * allows, which is unbounded for a client the consumer built and configured without one.
     *
     * An absolute point in time rather than a remaining duration, so that time spent on the way to the
     * request counts against it instead of the request starting a fresh allowance.
     */
    protected function resolutionDeadline(): ?float
    {
        return $this->trustChainResolveDeadline;
    }


    /**
     * Account for a single entity statement fetch against the budget of the resolution in progress.
     *
     * Cache hits are charged as well as network fetches. A warm cache removes the network cost, but the recursion
     * itself (a JWS parse and claim validation per node, plus a chain accumulated per path) is what needs bounding.
     *
     * @param array<string,mixed> $debugInfo
     * @throws \SimpleSAML\OpenID\Exceptions\TrustChainResolutionBudgetException
     */
    protected function consumeResolutionBudget(array $debugInfo = []): void
    {
        $this->checkResolutionDeadline($debugInfo);

        $remainingFetches = $this->remainingTrustChainFetches;

        if (is_null($remainingFetches)) {
            // No resolution in progress, so there is no budget to account against.
            return;
        }

        if ($remainingFetches < 1) {
            $message = sprintf(
                'Trust chain resolution exceeded the maximum allowed number of %s entity statement fetches.',
                $this->maxTrustChainFetches,
            );
            $this->logger?->error($message, $debugInfo);
            throw new TrustChainResolutionBudgetException($message);
        }

        $this->remainingTrustChainFetches = $remainingFetches - 1;
    }


    /**
     * Get entity configuration statements chains up to given Trust Anchors.
     *
     * @param non-empty-string $entityId
     * @param non-empty-array<non-empty-string> $trustAnchorIds
     * @param \SimpleSAML\OpenID\Federation\EntityStatement[] $populatedChain Recursively populated with configuration
     * entity statements for one chain path.
     * @param int $depth Recursively defined chain depth.
     * @return array<array<non-empty-string,\SimpleSAML\OpenID\Federation\EntityStatement>>
     * @throws \SimpleSAML\OpenID\Exceptions\TrustChainResolutionBudgetException
     */
    public function getConfigurationChains(
        string $entityId,
        array $trustAnchorIds,
        array $populatedChain = [],
        int $depth = 1,
    ): array {
        // Only the outermost call opens (and closes) the budget window, so that a call made from within for()
        // shares the budget already opened there instead of starting a fresh one.
        $ownsResolutionBudget = !$this->isResolutionBudgetActive();

        if ($ownsResolutionBudget) {
            $this->startResolutionBudget();
        }

        try {
            return $this->populateConfigurationChains($entityId, $trustAnchorIds, $populatedChain, $depth);
        } finally {
            if ($ownsResolutionBudget) {
                $this->clearResolutionBudget();
            }
        }
    }


    /**
     * Recursive worker behind getConfigurationChains(). Expects a resolution budget to be open.
     *
     * @param non-empty-string $entityId
     * @param non-empty-array<non-empty-string> $trustAnchorIds
     * @param \SimpleSAML\OpenID\Federation\EntityStatement[] $populatedChain
     * @return array<array<non-empty-string,\SimpleSAML\OpenID\Federation\EntityStatement>>
     * @throws \SimpleSAML\OpenID\Exceptions\TrustChainResolutionBudgetException
     */
    protected function populateConfigurationChains(
        string $entityId,
        array $trustAnchorIds,
        array $populatedChain = [],
        int $depth = 1,
    ): array {
        $populatedChainEntityIds = array_keys($populatedChain);
        $debugStartInfo = [
            'depth' => $depth,
            'entityId' => $entityId,
            'trustAnchorIds' => $trustAnchorIds,
            'populatedChainEntityIds' => $populatedChainEntityIds,
        ];
        $this->logger?->debug('Start getting configuration chains.', $debugStartInfo);

        $configurationChains = [];

        try {
            $this->validateStart($entityId, $trustAnchorIds);
        } catch (Throwable $throwable) {
            $this->logger?->error(
                'Error validating configuration chain fetch start condition: ' .
                ValueFormatter::formatMessage($throwable),
                $debugStartInfo,
            );
            return $configurationChains;
        }

        // Check for maximum allowed depth.
        if ($depth > $this->getMaxTrustChainDepth()) {
            $this->logger?->error(
                'Maximum allowed depth reached while getting configuration chains.',
                $debugStartInfo,
            );
            return $configurationChains;
        }

        // Avoid cycles, and possibility for entities declaring authority over themselves.
        if (in_array($entityId, $populatedChainEntityIds)) {
            $this->logger?->error(
                'Possible loop detected. Duplicate configuration in chain path encountered, disregarding path.',
                $debugStartInfo,
            );
            return $configurationChains;
        }

        // Deliberately outside the try below, so that budget exhaustion aborts the resolution instead of being
        // handled as a fetch error for this path.
        $this->consumeResolutionBudget($debugStartInfo);

        try {
            $this->logger?->debug('Fetching entity configuration statement.', $debugStartInfo);
            // Positional on purpose: a subclass of the fetcher may name its parameters differently, and a
            // named argument would then fail against that override.
            $entityConfig = $this->entityStatementFetcher->fromCacheOrWellKnownEndpoint(
                $entityId,
                WellKnownEnum::OpenIdFederation,
                $this->resolutionDeadline(),
            );
            $this->logger?->debug(
                'Fetched entity configuration statement.',
                [...$debugStartInfo, 'entityConfigPayload' => $entityConfig->getPayload(),],
            );
            $this->enforceStatement($entityConfig, $entityId, $entityId);
        } catch (Throwable $throwable) {
            $this->logger?->error(
                'Unable to fetch entity configuration statement, error was: ' .
                ValueFormatter::formatMessage($throwable),
                $debugStartInfo,
            );

            // The fetch is bounded by what is left of the budget, so it may well have failed because that ran
            // out. Report the real cause instead of letting it look like an ordinary problem with this path.
            $this->checkResolutionDeadline($debugStartInfo);

            return $configurationChains;
        }

        if (in_array($entityId, $trustAnchorIds, true)) {
            $this->logger?->info(
                'Common trust anchor found: ' . $entityId,
                $debugStartInfo,
            );
            /** @var array<non-empty-string, \SimpleSAML\OpenID\Federation\EntityStatement> $fullConfigChain */
            $fullConfigChain = array_merge($populatedChain, [$entityId => $entityConfig]);
            $configurationChains[] = $fullConfigChain;
            $this->logger?->debug(
                'Returning configuration chain.',
                [...$debugStartInfo, 'returnedConfigChainEntityIds' => array_keys($fullConfigChain),],
            );
            return $configurationChains;
        }

        try {
            $entityAuthorityHints = $entityConfig->getAuthorityHints();

            if ((!is_array($entityAuthorityHints)) || $entityAuthorityHints === []) {
                $this->logger?->info('No common trust anchor in this path.', $debugStartInfo);
                return $configurationChains;
            }

            $this->logger?->debug(
                'There are more authority hints to process on this path.',
                [$debugStartInfo, 'entityAuthorityHints' => $entityAuthorityHints],
            );

            // One which is there twice leads to the same chains.
            $entityAuthorityHints = array_unique($entityAuthorityHints);

            if (
                ($entityAuthorityHintsCount = count($entityAuthorityHints)) >
                $this->maxAuthorityHints
            ) {
                $message = sprintf(
                    'Encountered %s entity authority hints, while max %s is allowed, stopping with this path.',
                    $entityAuthorityHintsCount,
                    $this->maxAuthorityHints,
                );

                $this->logger?->error($message, $debugStartInfo);
                return $configurationChains;
            }

            foreach ($entityAuthorityHints as $authorityHint) {
                /** @var array<non-empty-string, \SimpleSAML\OpenID\Federation\EntityStatement> $currentPath */
                $currentPath = array_merge($populatedChain, [$entityId => $entityConfig]);
                $configurationChains = array_merge(
                    $configurationChains,
                    $this->populateConfigurationChains($authorityHint, $trustAnchorIds, $currentPath, $depth + 1),
                );
            }
        } catch (TrustChainResolutionBudgetException $trustChainResolutionBudgetException) {
            // The resolution-wide budget is spent, so the whole resolution has to stop, not only this path.
            throw $trustChainResolutionBudgetException;
        } catch (Throwable $throwable) {
            $this->logger?->error(
                'Unable to handle entity authority hints, error was: ' . ValueFormatter::formatMessage($throwable),
                $debugStartInfo,
            );
        }

        return $configurationChains;
    }


    /**
     * Resolve trust chains for given entity and trust anchor IDs.
     *
     * @param non-empty-string $entityId ID of the leaf (subject) entity for which to resolve the trust chain.
     * @param non-empty-array<non-empty-string> $validTrustAnchorIds IDs of the valid trust anchors.
     *
     * @throws \SimpleSAML\OpenID\Exceptions\TrustChainException
     */
    public function for(string $entityId, array $validTrustAnchorIds): TrustChainBag
    {
        // Every call gets its own budget window, so a long lived resolver instance (a worker reused across
        // requests) is not left with the budget spent by an earlier resolution.
        $this->startResolutionBudget();

        try {
            return $this->resolveTrustChainBag($entityId, $validTrustAnchorIds);
        } finally {
            $this->clearResolutionBudget();
        }
    }


    /**
     * Worker behind for(). Expects a resolution budget to be open.
     *
     * @param non-empty-string $entityId
     * @param non-empty-array<non-empty-string> $validTrustAnchorIds
     * @throws \SimpleSAML\OpenID\Exceptions\TrustChainException
     */
    protected function resolveTrustChainBag(string $entityId, array $validTrustAnchorIds): TrustChainBag
    {
        $validTrustAnchorIds = array_unique($validTrustAnchorIds);
        $this->validateStart($entityId, $validTrustAnchorIds);
        $debugStartInfo = ['entityId' => $entityId, 'validTrustAnchorIds' => $validTrustAnchorIds];
        $this->logger?->debug('Trust chain resolving started.', $debugStartInfo);

        $resolvedChains = [];

        $trustAnchorIdsToResolve = $validTrustAnchorIds;

        foreach ($validTrustAnchorIds as $index => $validTrustAnchorId) {
            $debugCacheQueryInfo = ['entityId' => $entityId, 'validTrustAnchorId' => $validTrustAnchorId];
            // A cache lookup does not fetch anything, but it is not free either: a slow cache backend and a JWS
            // parse per cached trust chain still have to stay inside the deadline. Checked outside the try below
            // so that budget exhaustion is not handled as a cache error.
            $this->checkResolutionDeadline($debugCacheQueryInfo);
            $this->logger?->debug('Checking if trust chains exist in cache.', $debugCacheQueryInfo);
            try {
                $cachedChains = $this->getCachedTrustChains($entityId, $validTrustAnchorId, $validTrustAnchorIds);
            } catch (TrustChainResolutionBudgetException $trustChainResolutionBudgetException) {
                throw $trustChainResolutionBudgetException;
            } catch (Throwable $exception) {
                $this->logger?->warning(
                    'Error while trying to get trust chains from cache: ' . ValueFormatter::formatMessage($exception),
                    $debugCacheQueryInfo,
                );
                continue;
            }

            if ($cachedChains === []) {
                $this->logger?->debug('Trust chains do not exist in cache.', $debugCacheQueryInfo);
                continue;
            }

            $this->logger?->debug(
                sprintf('Using %s trust chains from cache.', count($cachedChains)),
                $debugCacheQueryInfo,
            );
            $resolvedChains = [...$resolvedChains, ...$cachedChains];
            unset($trustAnchorIdsToResolve[$index]);
        }

        if ($trustAnchorIdsToResolve !== []) {
            $debugStandardResolveInfo = ['entityId' => $entityId, 'validTrustAnchorIds' => $trustAnchorIdsToResolve];
            $this->logger?->debug(
                'Continuing with standard resolving for remaining valid trust anchor IDs.',
                $debugStandardResolveInfo,
            );

            $this->logger?->debug('Start fetching all configuration chains.', $debugStandardResolveInfo);
            // A path ends at the first Trust Anchor on it, so this is about all of them, and the paths to those whose
            // chains were in the cache are left out afterwards. Else the cache would make a difference to the others.
            $configurationChains = array_filter(
                $this->getConfigurationChains($entityId, $validTrustAnchorIds),
                static fn(array $configurationChain): bool =>
                in_array((string)array_key_last($configurationChain), $trustAnchorIdsToResolve, true),
            );
            $this->logger?->debug(
                sprintf('Fetched %s configuration chains.', count($configurationChains)),
                $debugStandardResolveInfo,
            );

            /** @var array<string,non-empty-list<\SimpleSAML\OpenID\Federation\TrustChain>> $chainsToCache */
            $chainsToCache = [];

            foreach ($configurationChains as $configurationChain) {
                $debugConfigChainResolveInfo = [
                    ...$debugStandardResolveInfo,
                    'configurationChainEntityIds' => array_keys($configurationChain),
                ];
                $this->logger?->debug('Start resolving for configuration chain.', $debugConfigChainResolveInfo);
                try {
                    // If we only have one element in the configuration chain, check if we are dealing with the
                    // Trust Chain for Trust Anchor itself.
                    if (
                        (count($configurationChain) === 1) &&
                        (array_key_first($configurationChain) === $entityId)
                    ) {
                        // Handle the special Trust Anchor Trust Chain case.
                        $trustAnchorStatement = current($configurationChain);
                        $resolvedChains[] = $this->trustChainFactory->forTrustAnchor($trustAnchorStatement);
                    } else {
                        // Handle normal Trust Chain resolution.
                        // Reverse order so we can start from the Trust Anchor.
                        $configurationChain = array_reverse($configurationChain);
                        $currenChainElements = [];
                        $previousEntity = null;
                        foreach ($configurationChain as $id => $configurationStatement) {
                            if (array_key_first($configurationChain) === $id) {
                                // This is Trust Anchor configuration statement, we need to add it.
                                array_unshift($currenChainElements, $configurationStatement);
                            } elseif (!is_null($previousEntity)) {
                                // We have moved on from the first configuration entity in the chain, so we need to
                                // start populating subordinate statements.
                                $this->consumeResolutionBudget($debugConfigChainResolveInfo);
                                $subordinateStatement = $this->entityStatementFetcher->fromCacheOrFetchEndpoint(
                                    $id,
                                    $previousEntity,
                                    $this->resolutionDeadline(),
                                );
                                $this->enforceStatement($subordinateStatement, $id, $previousEntity->getIssuer());
                                array_unshift($currenChainElements, $subordinateStatement);
                            }

                            // We need to add leaf entity configuration statement as the last item in the trust chain.
                            if (array_key_last($configurationChain) === $id) {
                                array_unshift($currenChainElements, $configurationStatement);
                            }

                            $previousEntity = $configurationStatement;
                        }

                        $trustChain = $this->trustChainFactory->fromStatements(...$currenChainElements);
                        $resolvedChains[] = $trustChain;
                        $chainsToCache[(string)array_key_first($configurationChain)][] = $trustChain;
                    }
                } catch (TrustChainResolutionBudgetException $trustChainResolutionBudgetException) {
                    // The resolution-wide budget is spent, so stop instead of moving on to the next chain.
                    throw $trustChainResolutionBudgetException;
                } catch (Throwable $exception) {
                    $this->logger?->error(
                        sprintf(
                            'Error resolving trust chain from configuration chain, skipping. Error was: %s',
                            ValueFormatter::formatMessage($exception),
                        ),
                        $debugConfigChainResolveInfo,
                    );

                    // As above: a subordinate statement fetch is bounded by the remaining budget, so check
                    // whether running out of it is what actually went wrong here.
                    $this->checkResolutionDeadline($debugConfigChainResolveInfo);

                    continue;
                }
            }

            foreach ($chainsToCache as $trustAnchorId => $trustChains) {
                $this->cacheTrustChains($entityId, (string)$trustAnchorId, $validTrustAnchorIds, ...$trustChains);
            }
        }

        $resolvedChains = $this->inOrderOfTrustAnchors(
            $this->withoutExpiredTrustChains($resolvedChains, $debugStartInfo),
            $validTrustAnchorIds,
        );

        if ($resolvedChains === []) {
            $message = 'Could not resolve trust chains or no common trust anchors found.';
            $this->logger?->error($message, $debugStartInfo);
            throw new TrustChainException($message);
        }

        $this->logger?->debug(
            sprintf('Found %s trust chains, building its bag.', count($resolvedChains)),
            $debugStartInfo,
        );

        try {
            $trustChainBag = $this->trustChainBagFactory->build(...$resolvedChains);
        } catch (Throwable $throwable) {
            $message = 'Error building Trust Chain Bag: ' . ValueFormatter::formatMessage($throwable);
            $this->logger?->error($message, $debugStartInfo);
            throw new TrustChainException($message, $throwable->getCode(), $throwable);
        }

        return $trustChainBag;
    }


    /**
     * @throws \SimpleSAML\OpenID\Exceptions\TrustChainException
     * @phpstan-ignore missingType.iterableValue (We validate it here)
     */
    protected function validateStart(string $entityId, array $validTrustAnchorIds): void
    {
        $errors = [];

        if ($entityId === '' || $entityId === '0') {
            $errors[] = 'Empty entity ID.';
        }

        if ($validTrustAnchorIds === []) {
            $errors[] = 'No valid Trust Anchors provided.';
        }

        if ($errors !== []) {
            $message = 'Validation errors encountered: ' . implode(', ', $errors);
            $this->logger?->error($message);
            throw new TrustChainException($message);
        }
    }


    /**
     * Enforces that a statement is about the Entity it was fetched for, and from the one it was fetched from. That an
     * Entity Configuration comes from the Entity's own well-known location is what ties the Entity Identifier to the
     * keys in it. A Trust Chain only shows that its statements fit each other, so an Entity which answers in the name
     * of another, with an Intermediate which plays along, makes a valid chain about that other Entity.
     *
     * @throws \SimpleSAML\OpenID\Exceptions\EntityStatementException
     * @throws \SimpleSAML\OpenID\Exceptions\JwsException
     */
    protected function enforceStatement(EntityStatement $entityStatement, string $subject, string $issuer): void
    {
        if ($entityStatement->getSubject() !== $subject || $entityStatement->getIssuer() !== $issuer) {
            throw new EntityStatementException(sprintf(
                'Expected a statement about %s issued by %s, got one about %s issued by %s.',
                ValueFormatter::format($subject),
                ValueFormatter::format($issuer),
                ValueFormatter::format($entityStatement->getSubject()),
                ValueFormatter::format($entityStatement->getIssuer()),
            ));
        }
    }


    public function getMaxTrustChainDepth(): int
    {
        return $this->maxTrustChainDepth;
    }


    public function getMaxAuthorityHints(): int
    {
        return $this->maxAuthorityHints;
    }


    public function getMaxTrustChainFetches(): int
    {
        return $this->maxTrustChainFetches;
    }


    public function getTrustChainResolveTimeout(): int
    {
        return $this->trustChainResolveTimeout;
    }


    /**
     * A chain was valid when it was built, or taken from the cache, but can have expired while others were resolved.
     *
     * @param \SimpleSAML\OpenID\Federation\TrustChain[] $trustChains
     * @param array<string,mixed> $debugInfo
     * @return \SimpleSAML\OpenID\Federation\TrustChain[]
     */
    protected function withoutExpiredTrustChains(array $trustChains, array $debugInfo): array
    {
        return array_values(array_filter(
            $trustChains,
            function (TrustChain $trustChain) use ($debugInfo): bool {
                try {
                    $trustChain->validateExpirationTime();
                } catch (TrustChainException $trustChainException) {
                    $this->logger?->warning(
                        'Trust chain expired while others were resolved: ' . $trustChainException->getMessage(),
                        $debugInfo,
                    );

                    return false;
                }

                return true;
            },
        ));
    }


    /**
     * Chains to the first of the Trust Anchors come first, and those to the same one stay in the order they were found
     * in. So the order does not depend on which of them were in the cache.
     *
     * @param \SimpleSAML\OpenID\Federation\TrustChain[] $trustChains
     * @param string[] $trustAnchorIds
     * @return \SimpleSAML\OpenID\Federation\TrustChain[]
     */
    protected function inOrderOfTrustAnchors(array $trustChains, array $trustAnchorIds): array
    {
        $positions = array_flip(array_values(array_unique($trustAnchorIds)));

        usort(
            $trustChains,
            static fn(TrustChain $a, TrustChain $b): int =>
            ($positions[$a->getResolvedTrustAnchor()->getIssuer()] ?? PHP_INT_MAX) <=>
            ($positions[$b->getResolvedTrustAnchor()->getIssuer()] ?? PHP_INT_MAX),
        );

        return $trustChains;
    }


    /**
     * The chains to a Trust Anchor depend on which others there are, since a path ends at the first one on it, and on
     * the limits of the resolver, since one with other limits can use the same cache.
     *
     * @param string[] $validTrustAnchorIds
     * @return non-empty-list<string>
     */
    protected function cacheKeyElements(string $entityId, string $trustAnchorId, array $validTrustAnchorIds): array
    {
        $validTrustAnchorIds = array_unique($validTrustAnchorIds);
        sort($validTrustAnchorIds, SORT_STRING);

        return [
            self::CACHE_KEY_PREFIX,
            $entityId,
            $trustAnchorId,
            sprintf(
                '%d-%d-%d',
                $this->getMaxTrustChainDepth(),
                $this->getMaxAuthorityHints(),
                $this->getMaxTrustChainFetches(),
            ),
            ...$validTrustAnchorIds,
        ];
    }


    /**
     * All Trust Chains of the Entity and the Trust Anchor in the cache, or none if one of them can not be used.
     *
     * @param string[] $validTrustAnchorIds
     * @return \SimpleSAML\OpenID\Federation\TrustChain[]
     * @throws \Psr\SimpleCache\InvalidArgumentException
     * @throws \SimpleSAML\OpenID\Exceptions\OpenIdException
     */
    protected function getCachedTrustChains(
        string $entityId,
        string $trustAnchorId,
        array $validTrustAnchorIds,
    ): array {
        $tokensOfTrustChains = $this->cacheDecorator?->get(
            null,
            ...$this->cacheKeyElements($entityId, $trustAnchorId, $validTrustAnchorIds),
        );

        if (is_null($tokensOfTrustChains)) {
            return [];
        }

        $debugInfo = ['entityId' => $entityId, 'trustAnchorId' => $trustAnchorId];
        $trustChains = [];

        foreach ($this->enforceList($tokensOfTrustChains) as $tokens) {
            // Every signature in the chain is verified again.
            $this->checkResolutionDeadline($debugInfo);
            $trustChain = $this->trustChainFactory->fromTokens(...$this->enforceStrings($tokens));
            $this->enforceStatement($trustChain->getResolvedLeaf(), $entityId, $entityId);
            $this->enforceStatement($trustChain->getResolvedTrustAnchor(), $trustAnchorId, $trustAnchorId);
            $trustChains[] = $trustChain;
        }

        // The last one took its time too, and the first can have expired in it. Then all of them are resolved anew.
        foreach ($trustChains as $trustChain) {
            $trustChain->validateExpirationTime();
        }

        $this->checkResolutionDeadline($debugInfo);

        return $trustChains;
    }


    /**
     * @return list<string>
     * @throws \SimpleSAML\OpenID\Exceptions\TrustChainException
     */
    protected function enforceStrings(mixed $value): array
    {
        $strings = array_values(array_filter($this->enforceList($value), is_string(...)));

        return $strings === $value ? $strings : throw new TrustChainException(
            'A cached trust chain has something else than tokens.',
        );
    }


    /**
     * What this class writes to the cache are lists. An array which is not one has lost some of what was in it.
     *
     * @return list<mixed>
     * @throws \SimpleSAML\OpenID\Exceptions\TrustChainException
     */
    protected function enforceList(mixed $value): array
    {
        return is_array($value) && array_is_list($value) ? $value : throw new TrustChainException(
            'Cached trust chains are not in the form they were cached in.',
        );
    }


    /**
     * Keeps the Trust Chains just resolved for the Entity and the Trust Anchor, until the first of them expires: which
     * one an application can use depends on what it needs, since the constraints of a chain can leave an Entity Type
     * out which another chain has.
     *
     * The chain of a Trust Anchor itself is not kept, being its Entity Configuration, which is cached on its own.
     *
     * @param string[] $validTrustAnchorIds
     */
    protected function cacheTrustChains(
        string $entityId,
        string $trustAnchorId,
        array $validTrustAnchorIds,
        TrustChain ...$trustChains,
    ): void {
        if (is_null($this->cacheDecorator) || $trustChains === []) {
            return;
        }

        try {
            $isCached = $this->cacheDecorator->set(
                array_map(
                    static fn(TrustChain $trustChain): array => $trustChain->jsonSerialize(),
                    array_values($trustChains),
                ),
                $this->maxCacheDurationDecorator->lowestInSecondsComparedToExpirationTime(
                    min(array_map(
                        static fn(TrustChain $trustChain): int => $trustChain->getResolvedExpirationTime(),
                        array_values($trustChains),
                    )),
                ),
                ...$this->cacheKeyElements($entityId, $trustAnchorId, $validTrustAnchorIds),
            );

            if (!$isCached) {
                throw new TrustChainException('The cache did not take them.');
            }
        } catch (Throwable $throwable) {
            $this->logger?->warning(
                'Error while trying to cache trust chains: ' . ValueFormatter::formatMessage($throwable),
                ['entityId' => $entityId, 'trustAnchorId' => $trustAnchorId],
            );
        }
    }
}
