<?php

declare(strict_types=1);

namespace SimpleSAML\OpenID\Federation;

use Psr\Log\LoggerInterface;
use SimpleSAML\OpenID\Codebooks\ClaimsEnum;
use SimpleSAML\OpenID\Codebooks\ContentTypesEnum;
use SimpleSAML\OpenID\Codebooks\HttpMethodsEnum;
use SimpleSAML\OpenID\Codebooks\WellKnownEnum;
use SimpleSAML\OpenID\Decorators\DateIntervalDecorator;
use SimpleSAML\OpenID\Exceptions\EntityStatementException;
use SimpleSAML\OpenID\Exceptions\FetchException;
use SimpleSAML\OpenID\Federation\Factories\EntityStatementFactory;
use SimpleSAML\OpenID\Helpers;
use SimpleSAML\OpenID\Jws\JwsFetcher;
use SimpleSAML\OpenID\Utils\ArtifactFetcher;
use SimpleSAML\OpenID\Utils\ValueFormatter;

/**
 * @see \SimpleSAML\Test\OpenID\Federation\EntityStatementFetcherTest
 */
class EntityStatementFetcher extends JwsFetcher
{
    public function __construct(
        private readonly EntityStatementFactory $parsedJwsFactory,
        ArtifactFetcher $artifactFetcher,
        DateIntervalDecorator $maxCacheDuration,
        Helpers $helpers,
        ?LoggerInterface $logger = null,
    ) {
        parent::__construct($parsedJwsFactory, $artifactFetcher, $maxCacheDuration, $helpers, $logger);
    }


    protected function buildJwsInstance(string $token): EntityStatement
    {
        return $this->parsedJwsFactory->fromToken($token);
    }


    public function getExpectedContentTypeHttpHeader(): string
    {
        return ContentTypesEnum::ApplicationEntityStatementJwt->value;
    }


    /**
     * Fetch entity statement from a well-known URI. By default, this will be openid-federation (entity configuration).
     * Fetch will first check if the entity statement is available in cache. If not, it will do a network fetch.
     *
     * @param non-empty-string $entityId
     * @throws \SimpleSAML\OpenID\Exceptions\FetchException
     * @throws \SimpleSAML\OpenID\Exceptions\JwsException
     */
    public function fromCacheOrWellKnownEndpoint(
        string $entityId,
        WellKnownEnum $wellKnownEnum = WellKnownEnum::OpenIdFederation,
        ?float $deadlineTimestamp = null,
    ): EntityStatement {
        $wellKnownUri = $wellKnownEnum->uriFor($entityId);
        $this->logger?->debug(
            'Entity statement fetch from cache or well-known endpoint.',
            ['entityId' => $entityId, 'wellKnownUri' => $wellKnownUri, 'wellKnownEnum' => $wellKnownEnum],
        );

        return $this->fromCacheAbout($wellKnownUri, $entityId, $entityId) ??
        $this->fromNetworkAbout($wellKnownUri, $entityId, $entityId, $deadlineTimestamp);
    }


    /**
     * Same as fromCacheOrWellKnownEndpoint(), without a look in the cache. What is fetched is cached.
     *
     * @param non-empty-string $entityId
     * @throws \SimpleSAML\OpenID\Exceptions\FetchException
     * @throws \SimpleSAML\OpenID\Exceptions\JwsException
     */
    public function fromWellKnownEndpoint(
        string $entityId,
        WellKnownEnum $wellKnownEnum = WellKnownEnum::OpenIdFederation,
        ?float $deadlineTimestamp = null,
    ): EntityStatement {
        $wellKnownUri = $wellKnownEnum->uriFor($entityId);
        $this->logger?->debug(
            'Entity statement fetch from well-known endpoint.',
            ['entityId' => $entityId, 'wellKnownUri' => $wellKnownUri, 'wellKnownEnum' => $wellKnownEnum],
        );

        return $this->fromNetworkAbout($wellKnownUri, $entityId, $entityId, $deadlineTimestamp);
    }


    /**
     * @param \SimpleSAML\OpenID\Federation\EntityStatement $entityConfiguration Entity from which to use the fetch
     * endpoint (issuer).
     * @throws \SimpleSAML\OpenID\Exceptions\JwsException
     * @throws \SimpleSAML\OpenID\Exceptions\FetchException
     */
    public function fromCacheOrFetchEndpoint(
        string $subjectId,
        EntityStatement $entityConfiguration,
        ?float $deadlineTimestamp = null,
    ): EntityStatement {
        $fetchEndpointUri = $entityConfiguration->getFederationFetchEndpoint() ??
        throw new EntityStatementException('No fetch endpoint found in entity configuration.');

        $this->logger?->debug(
            'Entity statement fetch from cache or fetch endpoint.',
            ['subjectId' => $subjectId, 'fetchEndpointUri' => $fetchEndpointUri],
        );

        $uri = $this->helpers->url()->withParams($fetchEndpointUri, [ClaimsEnum::Sub->value => $subjectId]);
        $issuerId = $entityConfiguration->getIssuer();

        return $this->fromCacheAbout($uri, $subjectId, $issuerId) ??
        $this->fromNetworkAbout($uri, $subjectId, $issuerId, $deadlineTimestamp);
    }


    /**
     * The statement in the cache, or null if there is none, or one which is about or from another Entity.
     *
     * @throws \SimpleSAML\OpenID\Exceptions\JwsException
     * @throws \SimpleSAML\OpenID\Exceptions\FetchException
     */
    protected function fromCacheAbout(string $uri, string $subject, string $issuer): ?EntityStatement
    {
        $entityStatement = $this->fromCache($uri);

        try {
            return is_null($entityStatement) ? null : $this->enforceStatement($entityStatement, $subject, $issuer);
        } catch (EntityStatementException $entityStatementException) {
            $this->logger?->warning(
                'Not using an entity statement from the cache: ' . $entityStatementException->getMessage(),
                ['uri' => $uri],
            );

            return null;
        }
    }


    /**
     * It is cached once it is known to be the one asked for, so another one does not replace what is in the cache.
     *
     * @throws \SimpleSAML\OpenID\Exceptions\JwsException
     * @throws \SimpleSAML\OpenID\Exceptions\FetchException
     */
    protected function fromNetworkAbout(
        string $uri,
        string $subject,
        string $issuer,
        ?float $deadlineTimestamp,
    ): EntityStatement {
        $entityStatement = $this->enforceStatement(
            $this->fromNetwork(
                $uri,
                HttpMethodsEnum::GET,
                $this->timeoutCeilingOptions($deadlineTimestamp),
                false,
            ),
            $subject,
            $issuer,
        );
        $this->cacheJws($entityStatement, $entityStatement->getToken(), $uri);

        return $entityStatement;
    }


    /**
     * What is at a URL can be the genuine statement about another Entity.
     *
     * @throws \SimpleSAML\OpenID\Exceptions\EntityStatementException
     * @throws \SimpleSAML\OpenID\Exceptions\JwsException
     */
    protected function enforceStatement(
        EntityStatement $entityStatement,
        string $subject,
        string $issuer,
    ): EntityStatement {
        if ($entityStatement->getSubject() !== $subject || $entityStatement->getIssuer() !== $issuer) {
            throw new EntityStatementException(sprintf(
                'Expected a statement about %s issued by %s, got one about %s issued by %s.',
                ValueFormatter::format($subject),
                ValueFormatter::format($issuer),
                ValueFormatter::format($entityStatement->getSubject()),
                ValueFormatter::format($entityStatement->getIssuer()),
            ));
        }

        return $entityStatement;
    }


    /**
     * @param ?float $deadlineTimestamp Point in time the network fetch must not run past, if one is reached for.
     * @param string ...$additionalCacheKeyElements Additional string elements to be used as cache key.
     * @throws \SimpleSAML\OpenID\Exceptions\JwsException
     * @throws \SimpleSAML\OpenID\Exceptions\FetchException
     */
    public function fromCacheOrNetwork(
        string $uri,
        ?float $deadlineTimestamp = null,
        string ...$additionalCacheKeyElements,
    ): EntityStatement {
        return $this->fromCache($uri, ...$additionalCacheKeyElements) ?? $this->fromNetwork(
            $uri,
            HttpMethodsEnum::GET,
            $this->timeoutCeilingOptions($deadlineTimestamp),
            $this->isCachedByDefault(),
            ...$additionalCacheKeyElements,
        );
    }


    /**
     * Fetch entity statement from cache, if available. URI is used as cache key.
     *
     * @param string ...$additionalCacheKeyElements Those it was cached with, see fromNetwork().
     * @throws \SimpleSAML\OpenID\Exceptions\JwsException
     * @throws \SimpleSAML\OpenID\Exceptions\FetchException
     */
    public function fromCache(string $uri, string ...$additionalCacheKeyElements): ?EntityStatement
    {
        $entityStatement = parent::fromCache($uri, ...$additionalCacheKeyElements);

        if (is_null($entityStatement)) {
            return null;
        }

        if ($entityStatement instanceof \SimpleSAML\OpenID\Federation\EntityStatement) {
            return $entityStatement;
        }

        // @codeCoverageIgnoreStart
        $message = 'Unexpected entity statement instance encountered for cache fetch.';
        $this->logger?->error(
            $message,
            ['uri' => $uri, 'entityStatement' => $entityStatement],
        );

        throw new FetchException($message);
        // @codeCoverageIgnoreEnd
    }


    /**
     * Fetch entity statement from network.
     *
     * @param array<string, mixed> $options See https://docs.guzzlephp.org/en/stable/request-options.html
     * @param bool $shouldCache If true, each successful fetch will be cached, with URI being used as a cache key.
     * @param string ...$additionalCacheKeyElements Additional string elements to be used as cache key.
     * @throws \SimpleSAML\OpenID\Exceptions\FetchException
     * @throws \SimpleSAML\OpenID\Exceptions\JwsException
     */
    public function fromNetwork(
        string $uri,
        HttpMethodsEnum $httpMethodsEnum = HttpMethodsEnum::GET,
        array $options = [],
        bool $shouldCache = true,
        string ...$additionalCacheKeyElements,
    ): EntityStatement {
        $entityStatement = parent::fromNetwork(
            $uri,
            $httpMethodsEnum,
            $options,
            $shouldCache,
            ...$additionalCacheKeyElements,
        );

        if ($entityStatement instanceof \SimpleSAML\OpenID\Federation\EntityStatement) {
            return $entityStatement;
        }

        // @codeCoverageIgnoreStart
        $message = 'Unexpected entity statement instance encountered for network fetch.';
        $this->logger?->error(
            $message,
            ['uri' => $uri, 'entityStatement' => $entityStatement],
        );

        throw new FetchException($message);
        // @codeCoverageIgnoreEnd
    }
}
