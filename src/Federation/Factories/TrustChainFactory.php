<?php

declare(strict_types=1);

namespace SimpleSAML\OpenID\Federation\Factories;

use SimpleSAML\OpenID\Decorators\DateIntervalDecorator;
use SimpleSAML\OpenID\Exceptions\TrustChainException;
use SimpleSAML\OpenID\Federation\EntityStatement;
use SimpleSAML\OpenID\Federation\MetadataPolicyApplicator;
use SimpleSAML\OpenID\Federation\MetadataPolicyResolver;
use SimpleSAML\OpenID\Federation\TrustChain;
use SimpleSAML\OpenID\Helpers;

/**
 * @see \SimpleSAML\Test\OpenID\Federation\Factories\TrustChainFactoryTest
 */
class TrustChainFactory
{
    public function __construct(
        protected readonly EntityStatementFactory $entityStatementFactory,
        protected readonly DateIntervalDecorator $timestampValidationLeeway,
        protected readonly MetadataPolicyResolver $metadataPolicyResolver,
        protected readonly MetadataPolicyApplicator $metadataPolicyApplicator,
        protected readonly Helpers $helpers,
    ) {
    }


    public function empty(): TrustChain
    {
        return new TrustChain(
            $this->timestampValidationLeeway,
            $this->metadataPolicyResolver,
            $this->metadataPolicyApplicator,
            $this->helpers,
        );
    }


    /**
     * Builds a Trust Chain out of statements the caller holds, the subject's Entity Configuration first and the Trust
     * Anchor's last.
     *
     * Each statement is checked against the next one, and the last one only against the keys it carries itself, so
     * anyone can make a chain which ends in a Trust Anchor of their own. For statements from another party, such as
     * those of a "trust_chain" header parameter, use fromStatementsForTrustAnchor().
     *
     * @throws \SimpleSAML\OpenID\Exceptions\TrustChainException
     * @throws \SimpleSAML\OpenID\Exceptions\JwsException
     */
    public function fromStatements(EntityStatement ...$statements): TrustChain
    {
        if (count($statements) < 3) {
            throw new TrustChainException(
                sprintf('TrustChain must have at least 3 statements, %s given.', count($statements)),
            );
        }

        $trustChain = $this->empty();

        // First item should be the leaf configuration.
        $trustChain->addLeaf(array_shift($statements));

        // Middle items should be subordinate statements.
        while (count($statements) > 1) {
            $trustChain->addSubordinate(array_shift($statements));
        }

        // Last item should be trust anchor configuration.
        ($trustAnchorStatement = array_shift($statements)) || throw new TrustChainException(
            'No Trust Anchor statement present.',
        );
        $trustChain->addTrustAnchor($trustAnchorStatement);

        return $trustChain;
    }


    /**
     * Builds a Trust Chain which has to end in the given Trust Anchor: one with that Entity Identifier, whose Entity
     * Configuration, and statement about the Entity directly below it, are signed with one of the given keys, which the
     * caller has from a source it trusts (OpenID Federation 1.0 section 4). A key which only the configuration lists is
     * not enough, so while the Trust Anchor rolls over its keys, both the old and the new ones have to be given.
     *
     * Which Entity the chain is about is for the caller to check: anyone can pass on the genuine chain of another one.
     * Compare getResolvedLeaf()->getIssuer() with the Entity the chain is used for.
     *
     * The Trust Anchor's Entity Configuration has to be there, as the last statement. On its own it is the chain of the
     * Trust Anchor itself, as from forTrustAnchor(). A chain with a loop is refused (section 17.1).
     *
     * @param mixed[] $trustAnchorJwks JWK Set
     * @throws \SimpleSAML\OpenID\Exceptions\TrustChainException
     * @throws \SimpleSAML\OpenID\Exceptions\JwsException
     */
    public function fromStatementsForTrustAnchor(
        string $trustAnchorId,
        array $trustAnchorJwks,
        EntityStatement ...$statements,
    ): TrustChain {
        // Spread from an array with string keys, they would be taken for the names of parameters below.
        $statements = array_values($statements);

        $trustChain = count($statements) === 1 ?
        $this->forTrustAnchor($statements[0]) :
        $this->fromStatements(...$statements);

        // The first two statements are about the same Entity, and each one after them is about the next one up.
        $entityIds = array_map(
            static fn(EntityStatement $entityStatement): string => $entityStatement->getSubject(),
            array_slice($statements, 1),
        );
        if (count(array_unique($entityIds)) !== count($entityIds)) {
            throw new TrustChainException('Trust Chain contains a loop.');
        }

        $trustAnchor = $trustChain->getResolvedTrustAnchor();

        if ($trustAnchor->getIssuer() !== $trustAnchorId) {
            throw new TrustChainException(
                sprintf('Trust Chain ends in %s, not in %s.', $trustAnchor->getIssuer(), $trustAnchorId),
            );
        }

        // The statement the Trust Anchor made about the Entity below it, unless the chain is its own, and its
        // configuration.
        foreach (array_slice($statements, -2) as $trustAnchorStatement) {
            $trustAnchorStatement->verifyWithKeySet($trustAnchorJwks);
        }

        return $trustChain;
    }


    /**
     * Same as fromStatements(), from the statements' tokens. The Trust Anchor is not verified here either.
     *
     * @throws \SimpleSAML\OpenID\Exceptions\JwsException
     * @throws \SimpleSAML\OpenID\Exceptions\TrustChainException
     */
    public function fromTokens(string ...$tokens): TrustChain
    {
        $statements = array_map(
            $this->entityStatementFactory->fromToken(...),
            $tokens,
        );

        return $this->fromStatements(...$statements);
    }


    /**
     * Same as fromStatementsForTrustAnchor(), from the statements' tokens.
     *
     * @param mixed[] $trustAnchorJwks JWK Set
     * @throws \SimpleSAML\OpenID\Exceptions\JwsException
     * @throws \SimpleSAML\OpenID\Exceptions\TrustChainException
     */
    public function fromTokensForTrustAnchor(
        string $trustAnchorId,
        array $trustAnchorJwks,
        string ...$tokens,
    ): TrustChain {
        $statements = array_map(
            $this->entityStatementFactory->fromToken(...),
            $tokens,
        );

        return $this->fromStatementsForTrustAnchor($trustAnchorId, $trustAnchorJwks, ...$statements);
    }


    /**
     * @throws \SimpleSAML\OpenID\Exceptions\JwsException
     * @throws \SimpleSAML\OpenID\Exceptions\TrustChainException
     */
    public function forTrustAnchor(EntityStatement $trustAnchorStatement): TrustChain
    {
        $trustChain = $this->empty();

        $trustChain->addForTrustAnchorOnly($trustAnchorStatement);

        return $trustChain;
    }
}
