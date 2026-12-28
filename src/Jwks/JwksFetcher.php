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
        $this->logger?->debug(
            'Trying to get JWKS document from cache.',
            ['uri' => $uri],
        );

        try {
            /** @var ?string $jwksJson */
            $jwksJson = $this->cacheDecorator?->get(null, self::CACHE_KEY_PREFIX, $uri);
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
     * The cache has a Signed JWKS as it was signed, so it is verified each time, with the keys given now. One which
     * does not verify is fetched again: the keys may be new ones.
     *
     * @phpstan-ignore missingType.iterableValue (JWKS array is validated later)
     */
    protected function getCachedSigned(string $uri, array $federationJwks): ?JwksDecorator
    {
        if (!$this->cacheDecorator instanceof CacheDecorator) {
            return null;
        }

        $this->logger?->debug('Trying to get Signed JWKS from cache.', ['uri' => $uri]);

        try {
            $token = $this->cacheDecorator->get(null, ...$this->signedJwksCacheKeyElements($uri, $federationJwks));

            if (!is_string($token)) {
                $this->logger?->debug('Signed JWKS not found in cache.', ['uri' => $uri]);

                return null;
            }

            $signedJwks = $this->signedJwksFactory->fromToken($token);
            $signedJwks->verifyWithKeySet($federationJwks);
            $this->logger?->debug('Signed JWKS found in cache, signature verified.', ['uri' => $uri]);

            return $this->jwksDecoratorFactory->fromKeySetData($signedJwks->jsonSerialize());
        } catch (Throwable $throwable) {
            $this->logger?->warning(
                'Not using the Signed JWKS from cache: ' . $throwable->getMessage(),
                ['uri' => $uri],
            );

            return null;
        }
    }


    /**
     * The keys are in there so that those who have other ones for the same URI, as while an entity changes its keys,
     * don't take each other's entry away. It is not what an entry is trusted for: that is its signature.
     *
     * @return non-empty-list<string>
     * @throws \JsonException
     * @phpstan-ignore missingType.iterableValue (JWKS array is validated later)
     */
    protected function signedJwksCacheKeyElements(string $uri, array $federationJwks): array
    {
        // The order of the keys, or of the members of one, makes them no other keys.
        $keys = array_map(
            function (mixed $key): string {
                if (is_array($key)) {
                    ksort($key);
                }

                return $this->helpers->json()->encode($key);
            },
            array_values((array)($federationJwks[ClaimsEnum::Keys->value] ?? [])),
        );
        sort($keys, SORT_STRING);

        return [self::CACHE_KEY_PREFIX_SIGNED, $uri, ...$keys];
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

        // One which can not be used is not cached.
        $jwksDecorator = $this->jwksDecoratorFactory->fromKeySetData($signedJwks->jsonSerialize());

        if (!$this->cacheDecorator instanceof CacheDecorator) {
            return $jwksDecorator;
        }

        try {
            $signedJwksExpirationTime = $signedJwks->getExpirationTime();
            $cacheTtl = is_null($signedJwksExpirationTime) ?
            $this->maxCacheDurationDecorator->getInSeconds() :
            $this->maxCacheDurationDecorator->lowestInSecondsComparedToExpirationTime($signedJwksExpirationTime);
            $this->cacheDecorator->set(
                $token,
                $cacheTtl,
                ...$this->signedJwksCacheKeyElements($uri, $federationJwks),
            );
            $this->logger?->debug(
                'Signed JWKS successfully cached.',
                ['uri' => $uri, 'cacheTtl' => $cacheTtl],
            );
        } catch (Throwable $throwable) {
            $this->logger?->error(
                'Error setting Signed JWKS to cache: ' . $throwable->getMessage(),
                ['uri' => $uri],
            );
        }

        return $jwksDecorator;
    }
}
