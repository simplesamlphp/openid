<?php

declare(strict_types=1);

namespace SimpleSAML\OpenID\Federation;

use SimpleSAML\OpenID\Codebooks\EntityTypesEnum;
use SimpleSAML\OpenID\Exceptions\OpenIdException;
use SimpleSAML\OpenID\Exceptions\TrustChainException;

/**
 * @see \SimpleSAML\Test\OpenID\Federation\TrustChainBagTest
 */
class TrustChainBag
{
    /** @var \SimpleSAML\OpenID\Federation\TrustChain[] */
    protected array $trustChains = [];


    public function __construct(TrustChain $trustChain, TrustChain ...$trustChains)
    {
        $this->add($trustChain, ...$trustChains);
    }


    public function add(TrustChain $trustChain, TrustChain ...$trustChains): void
    {
        $this->trustChains[] = $trustChain;
        $this->trustChains = array_merge($this->trustChains, $trustChains);

        // Order the chains from shortest to longest one.
        usort(
            $this->trustChains,
            fn(TrustChain $a, TrustChain $b): int => $a->getResolvedLength() <=> $b->getResolvedLength(),
        );
    }


    /**
     * @throws \SimpleSAML\OpenID\Exceptions\TrustChainException
     */
    public function getShortest(): TrustChain
    {
        ($shortestChain = reset($this->trustChains)) || throw new TrustChainException('Invalid trust chain bag.');
        return $shortestChain;
    }


    /**
     * Get the shortest Trust Chain prioritized by Trust Anchor ID. Returns null if none of the given Trust Anchor IDs
     * is found.
     *
     * @throws \SimpleSAML\OpenID\Exceptions\EntityStatementException
     * @throws \SimpleSAML\OpenID\Exceptions\TrustChainException
     * @throws \SimpleSAML\OpenID\Exceptions\JwsException
     */
    public function getShortestByTrustAnchorPriority(string $trustAnchorId, string ...$trustAnchorIds): ?TrustChain
    {
        // Map of trust anchor identifiers to their order.
        $prioritizedTrustAnchorIds = array_flip([$trustAnchorId, ...$trustAnchorIds]);

        $prioritizedChains = $this->trustChains;

        usort($prioritizedChains, function (TrustChain $a, TrustChain $b) use ($prioritizedTrustAnchorIds): int {
            // Get defined position, or default to high value if not found.
            $posA = $prioritizedTrustAnchorIds[$a->getResolvedTrustAnchor()->getIssuer()] ?? PHP_INT_MAX;
            $posB = $prioritizedTrustAnchorIds[$b->getResolvedTrustAnchor()->getIssuer()] ?? PHP_INT_MAX;

            return $posA <=> $posB;
        });

        ($prioritizedChain = reset($prioritizedChains)) || throw new TrustChainException('Invalid trust chain bag.');
        return array_key_exists($prioritizedChain->getResolvedTrustAnchor()->getIssuer(), $prioritizedTrustAnchorIds) ?
        $prioritizedChain : null;
    }


    /**
     * The Trust Chains which resolve to metadata of the given Entity Type, or null if there are none. The constraints
     * of a chain can leave a type out which another chain of the same Entity has, and an error in the metadata policies
     * of a chain makes that chain invalid (OpenID Federation 1.0 sections 6.2 and 6.1.4), so the shortest of all chains
     * need not be one the Entity can be used with in its role. One which has expired in the meantime is left out too.
     */
    public function forEntityType(EntityTypesEnum $entityType): ?self
    {
        $trustChains = [];

        foreach ($this->trustChains as $trustChain) {
            try {
                if (!is_null($trustChain->getResolvedMetadata($entityType))) {
                    $trustChains[] = $trustChain;
                }
            } catch (OpenIdException) {
                // Not one to use.
            }
        }

        // Once all policies are applied, which takes its time.
        $trustChains = array_values(array_filter(
            $trustChains,
            static function (TrustChain $trustChain): bool {
                try {
                    $trustChain->validateExpirationTime();
                } catch (OpenIdException) {
                    return false;
                }

                return true;
            },
        ));

        return $trustChains === [] ? null : new self(...$trustChains);
    }


    /**
     * @return \SimpleSAML\OpenID\Federation\TrustChain[]
     */
    public function getAll(): array
    {
        return $this->trustChains;
    }


    public function getCount(): int
    {
        return count($this->trustChains);
    }
}
