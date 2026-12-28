<?php

declare(strict_types=1);

namespace SimpleSAML\OpenID\Jwks;

use Psr\Log\LoggerInterface;
use SimpleSAML\OpenID\Codebooks\ClaimsEnum;
use SimpleSAML\OpenID\Codebooks\HttpMethodsEnum;
use SimpleSAML\OpenID\Decorators\CacheDecorator;
use SimpleSAML\OpenID\Decorators\DateIntervalDecorator;
use SimpleSAML\OpenID\Decorators\HttpClientDecorator;
use SimpleSAML\OpenID\Exceptions\HttpException;
use SimpleSAML\OpenID\Exceptions\JwksException;
use SimpleSAML\OpenID\Factories\ClaimFactory;
use SimpleSAML\OpenID\Helpers;
use SimpleSAML\OpenID\Jwks\Factories\JwksDecoratorFactory;
use SimpleSAML\OpenID\Jwks\Factories\SignedJwksFactory;
use Throwable;

/**
 * @see \SimpleSAML\Test\OpenID\Jwks\JwksFetcherTest
 */
class JwksFetcher
{
    protected const CACHE_KEY_PREFIX = 'openid.jwks';

    protected const CACHE_KEY_PREFIX_SIGNED = 'openid.signed-jwks';

    /**
     * RFC 7517 section 4 and RFC 7518 section 6, without what is not used to verify a signature.
     */
    protected const KEY_MEMBERS_FOR_SIGNATURE = [
        'kty', 'use', 'key_ops', 'alg', 'kid', 'crv', 'x', 'y', 'n', 'e', 'k',
    ];

    /**
     * The key types whose members are among those.
     */
    protected const KEY_TYPES_FOR_SIGNATURE = ['RSA', 'EC', 'OKP', 'oct'];


    public function __construct(
        protected readonly HttpClientDecorator $httpClientDecorator,
        protected readonly JwksDecoratorFactory $jwksDecoratorFactory,
        protected readonly SignedJwksFactory $signedJwksFactory,
        protected readonly DateIntervalDecorator $maxCacheDurationDecorator,
        protected readonly Helpers $helpers,
        protected readonly ClaimFactory $claimFactory,
        protected readonly ?CacheDecorator $cacheDecorator = null,
        protected readonly ?LoggerInterface $logger = null,
    ) {
    }


    /**
     * @return array{keys:non-empty-array<array<string,mixed>>}
     * @throws \SimpleSAML\OpenID\Exceptions\JwksException
     * @throws \SimpleSAML\OpenID\Exceptions\InvalidValueException
     */
    protected function decodeJwksJson(string $jwksJson): array
    {
        try {
            $jwks = $this->helpers->json()->decode($jwksJson);
        } catch (\JsonException $jsonException) {
            $message = 'Error trying to decode JWKS JSON document: ' . $jsonException->getMessage();
            $this->logger?->error(
                $message,
                ['jwksJson' => $jwksJson],
            );
            throw new JwksException($message, $jsonException->getCode(), $jsonException);
        }

        return $this->claimFactory->buildJwks($jwks)->getValue();
    }


    /**
     * A JWKS which was fetched from the URI as it is. For a signed one, see fromCacheOrSignedJwksUri().
     */
    public function fromCache(string $uri): ?JwksDecorator
    {
        return $this->getCached($uri, self::CACHE_KEY_PREFIX, $uri);
    }


    /**
     * What the cache has of a Signed JWKS was verified when it was fetched, with the keys given then. So the entry is
     * found with the same keys only, and is not the one of a JWKS from the same URI which nobody signed.
     *
     * @return non-empty-list<string>
     * @throws \SimpleSAML\OpenID\Exceptions\JwksException
     * @phpstan-ignore missingType.iterableValue (JWKS array is validated later)
     */
    protected function signedJwksCacheKeyElements(string $uri, array $federationJwks): array
    {
        $keys = $federationJwks[ClaimsEnum::Keys->value] ?? null;

        if (!is_array($keys) || !array_is_list($keys)) {
            throw new JwksException('The federation JWKS has no list of keys.');
        }

        return [
            self::CACHE_KEY_PREFIX_SIGNED,
            $uri,
            hash('sha256', json_encode(
                array_map($this->getMembersForSignature(...), $keys),
                JSON_THROW_ON_ERROR,
            )),
        ];
    }


    /**
     * The members of a key which make a difference to what it verifies. Any other one is left out, so that it does not
     * matter for the cache. A key of a type whose members are not known here has none, so that a key set with one is
     * not looked for in the cache.
     *
     * @return array<string,list<string>> Each member as a list, which only "key_ops" is in a JWK.
     * @throws \SimpleSAML\OpenID\Exceptions\JwksException
     */
    protected function getMembersForSignature(mixed $key): array
    {
        if (!is_array($key) || !in_array($key['kty'] ?? null, self::KEY_TYPES_FOR_SIGNATURE, true)) {
            throw new JwksException('The federation JWKS has a key of a type which is not known here.');
        }

        $members = [];

        foreach (self::KEY_MEMBERS_FOR_SIGNATURE as $name) {
            if (!array_key_exists($name, $key)) {
                continue;
            }

            $values = $name === 'key_ops' ? $key[$name] : [$key[$name]];

            if (!is_array($values) || !array_is_list($values)) {
                $values = [null];
            }

            $strings = array_filter($values, is_string(...));

            if ($strings !== $values) {
                throw new JwksException(
                    sprintf('The federation JWKS has a key with an unusable member "%s".', $name),
                );
            }

            // The order of the operations means nothing (RFC 7517 section 4.3).
            sort($strings, SORT_STRING);
            $members[$name] = $strings;
        }

        return $members;
    }


    /**
     * @phpstan-ignore missingType.iterableValue (JWKS array is validated later)
     */
    protected function getCachedSigned(string $uri, array $federationJwks): ?JwksDecorator
    {
        if (!$this->cacheDecorator instanceof CacheDecorator) {
            return null;
        }

        try {
            $cacheKeyElements = $this->signedJwksCacheKeyElements($uri, $federationJwks);
        } catch (Throwable $throwable) {
            $this->logger?->error(
                'Error building the cache key of a Signed JWKS: ' . $throwable->getMessage(),
                ['uri' => $uri],
            );

            return null;
        }

        return $this->getCached($uri, ...$cacheKeyElements);
    }


    protected function getCached(string $uri, string $cacheKeyElement, string ...$cacheKeyElements): ?JwksDecorator
    {
        $this->logger?->debug(
            'Trying to get JWKS document from cache.',
            ['uri' => $uri],
        );

        try {
            /** @var ?string $jwksJson */
            $jwksJson = $this->cacheDecorator?->get(null, $cacheKeyElement, ...$cacheKeyElements);
        } catch (Throwable $throwable) {
            $this->logger?->error(
                'Error trying to get JWKS document from cache: ' . $throwable->getMessage(),
                ['uri' => $uri],
            );
            return null;
        }

        if (!is_string($jwksJson)) {
            $this->logger?->debug('JWKS JSON not found in cache.', ['uri' => $uri]);
            return null;
        }

        $this->logger?->debug(
            'JWKS JSON found in cache, trying to decode it.',
            ['uri' => $uri, 'jwksJson' => $jwksJson],
        );

        try {
            $jwks = $this->decodeJwksJson($jwksJson);
        } catch (JwksException $jwksException) {
            $this->logger?->error(
                'Error trying to decode JWKS JSON: ' . $jwksException->getMessage(),
                ['uri' => $uri, 'jwksJson' => $jwksJson],
            );
            return null;
        }

        $this->logger?->debug('JWKS JSON decoded, proceeding to instance building.', ['uri' => $uri, 'jwks' => $jwks]);

        return $this->jwksDecoratorFactory->fromKeySetData($jwks);
    }


    /**
     */
    public function fromCacheOrJwksUri(string $uri): ?JwksDecorator
    {
        return $this->fromCache($uri) ?? $this->fromJwksUri($uri);
    }


    /**
     */
    public function fromJwksUri(string $uri): ?JwksDecorator
    {
        $this->logger?->debug('Trying to get JWKS from URI.', ['uri' => $uri]);

        try {
            $response = $this->httpClientDecorator->request(HttpMethodsEnum::GET, $uri);
            $jwksJson = $this->httpClientDecorator->readResponseBodyAsString($response);
        } catch (HttpException $httpException) {
            $this->logger?->error(
                'Error trying to get JWKS from URI: ' . $httpException->getMessage(),
                ['uri' => $uri],
            );
            return null;
        }

        $this->logger?->info(
            'Successful HTTP response for JWKS URI fetch, trying to decode it.',
            ['uri' => $uri, 'jwksJson' => $jwksJson],
        );

        try {
            $jwks = $this->decodeJwksJson($jwksJson);
        } catch (JwksException $jwksException) {
            $this->logger?->error(
                'Error trying to decode JWKS document: ' . $jwksException->getMessage(),
                ['uri' => $uri, 'jwksJson' => $jwksJson],
            );
            return null;
        }

        $this->logger?->debug('JWKS JSON decoded, saving it to cache.', ['uri' => $uri, 'jwks' => $jwks]);

        try {
            $this->cacheDecorator?->set(
                $jwksJson,
                $this->maxCacheDurationDecorator->getInSeconds(),
                self::CACHE_KEY_PREFIX,
                $uri,
            );
            $this->logger?->debug('JWKS JSON saved to cache.', ['uri' => $uri, 'jwks' => $jwks]);
        } catch (Throwable $throwable) {
            $this->logger?->error(
                'Error setting JWKS JSON to cache: ' . $throwable->getMessage(),
                ['uri' => $uri, 'jwksJson' => $jwksJson],
            );
        }

        $this->logger?->debug('Proceeding to instance building.', ['uri' => $uri, 'jwks' => $jwks]);

        return $this->jwksDecoratorFactory->fromKeySetData($jwks);
    }


    /**
     * @throws \SimpleSAML\OpenID\Exceptions\JwsException
     * @phpstan-ignore missingType.iterableValue (JWKS array is validated later)
     */
    public function fromCacheOrSignedJwksUri(string $uri, array $federationJwks): ?JwksDecorator
    {
        return $this->getCachedSigned($uri, $federationJwks) ?? $this->fromSignedJwksUri($uri, $federationJwks);
    }


    /**
     * @param string $uri URI from which to fetch SignedJwks statement.
     * @param array $federationJwks Federation JWKS which will be used to check signature on SignedJwks statement.
     * @throws \SimpleSAML\OpenID\Exceptions\JwsException
     * @phpstan-ignore missingType.iterableValue (JWKS array is validated later)
     */
    public function fromSignedJwksUri(string $uri, array $federationJwks): ?JwksDecorator
    {
        $this->logger?->debug('Trying to get Signed JWKS from URI.', ['uri' => $uri]);

        try {
            $response = $this->httpClientDecorator->request(HttpMethodsEnum::GET, $uri);
            $token = $this->httpClientDecorator->readResponseBodyAsString($response);
        } catch (HttpException $httpException) {
            $this->logger?->error(
                'Error trying to get Signed JWKS from URI: ' . $httpException->getMessage(),
                ['uri' => $uri],
            );
            return null;
        }

        $this->logger?->info('Successful HTTP response for Signed JWKS fetch.', ['uri' => $uri, 'token' => $token]);
        $this->logger?->debug('Proceeding to Signed JWKS instance building.');

        $signedJwks = $this->signedJwksFactory->fromToken($token);
        $this->logger?->debug(
            'Signed JWKS instance built. Trying to verify signature.',
            ['uri' => $uri, 'token' => $token],
        );

        $signedJwks->verifyWithKeySet($federationJwks);
        $this->logger?->debug('Signed JWKS signature verified.', ['uri' => $uri, 'token' => $token]);

        $this->cacheSigned($uri, $signedJwks, $federationJwks);

        return $this->jwksDecoratorFactory->fromKeySetData($signedJwks->jsonSerialize());
    }


    /**
     * @phpstan-ignore missingType.iterableValue (JWKS array is validated later)
     */
    protected function cacheSigned(string $uri, SignedJwks $signedJwks, array $federationJwks): void
    {
        if (!$this->cacheDecorator instanceof CacheDecorator) {
            return;
        }

        try {
            $jwksJson = $this->helpers->json()->encode($signedJwks->jsonSerialize());
            $this->logger?->debug('Signed JWKS JSON decoded.', ['uri' => $uri, 'jwksJson' => $jwksJson]);
            $cacheKeyElements = $this->signedJwksCacheKeyElements($uri, $federationJwks);
            $signedJwksExpirationTime = $signedJwks->getExpirationTime();
            $cacheTtl = is_null($signedJwksExpirationTime) ?
            $this->maxCacheDurationDecorator->getInSeconds() :
            $this->maxCacheDurationDecorator->lowestInSecondsComparedToExpirationTime($signedJwksExpirationTime);
            $this->cacheDecorator->set($jwksJson, $cacheTtl, ...$cacheKeyElements);
            $this->logger?->debug(
                'Signed JWKS JSON successfully cached.',
                ['uri' => $uri, 'jwksJson' => $jwksJson, 'cacheTtl' => $cacheTtl],
            );
        } catch (Throwable $throwable) {
            $this->logger?->error(
                'Error setting Signed JWKS JSON to cache: ' . $throwable->getMessage(),
                ['uri' => $uri],
            );
        }
    }
}
