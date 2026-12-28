<?php

declare(strict_types=1);

namespace SimpleSAML\OpenID\Federation;

use Psr\Log\LoggerInterface;
use SimpleSAML\OpenID\Codebooks\JwtTypesEnum;
use SimpleSAML\OpenID\Codebooks\TrustMarkStatusEndpointUsagePolicyEnum;
use SimpleSAML\OpenID\Codebooks\TrustMarkStatusEnum;
use SimpleSAML\OpenID\Decorators\CacheDecorator;
use SimpleSAML\OpenID\Decorators\DateIntervalDecorator;
use SimpleSAML\OpenID\Exceptions\TrustMarkException;
use SimpleSAML\OpenID\Exceptions\TrustMarkStatusException;
use SimpleSAML\OpenID\Federation\Claims\TrustMarksClaimValue;
use SimpleSAML\OpenID\Federation\Factories\TrustMarkDelegationFactory;
use SimpleSAML\OpenID\Federation\Factories\TrustMarkFactory;
use SimpleSAML\OpenID\Utils\ValueFormatter;
use Throwable;

/**
 * @see \SimpleSAML\Test\OpenID\Federation\TrustMarkValidatorTest
 */
class TrustMarkValidator
{
    /**
     * First element of the key of every cached validation. Releases which could take the Trust Chain of another Entity
     * for the one of the Trust Mark Issuer had no such element, so the validations they left in a cache are not used.
     */
    protected const CACHE_KEY_PREFIX = 'openid.federation.trust-mark-validation';


    /**
     * // phpcs:ignore
     * @param \SimpleSAML\OpenID\Codebooks\TrustMarkStatusEndpointUsagePolicyEnum $defaultTrustMarkStatusEndpointUsagePolicyEnum Default
     * Trust Mark Status Endpoint Usage Policy to use when none is specified in a particular method. Defaults to
     * NotUsed, meaning that the Trust Mark Status Endpoint will not be used at all.
     */
    public function __construct(
        protected readonly TrustChainResolver $trustChainResolver,
        protected readonly TrustMarkFactory $trustMarkFactory,
        protected readonly TrustMarkDelegationFactory $trustMarkDelegationFactory,
        protected readonly TrustMarkStatusResponseFetcher $trustMarkStatusResponseFetcher,
        protected readonly DateIntervalDecorator $maxCacheDurationDecorator,
        protected readonly ?CacheDecorator $cacheDecorator = null,
        protected readonly ?LoggerInterface $logger = null,
        // phpcs:ignore
        protected readonly TrustMarkStatusEndpointUsagePolicyEnum $defaultTrustMarkStatusEndpointUsagePolicyEnum = TrustMarkStatusEndpointUsagePolicyEnum::NotUsed,
    ) {
    }


    /**
     * Whether this very Trust Mark has been validated for the Entity and with this very configuration of the Trust
     * Anchor, with the same policy for the Trust Mark Status Endpoint and the same additional statuses.
     *
     * @param non-empty-string[] $additionallyValidTrustMarkStatues Array of additional Trust Mark statuses that are
     * considered valid
     * @throws \Psr\SimpleCache\InvalidArgumentException
     * @throws \SimpleSAML\OpenID\Exceptions\JwsException
     * @throws \SimpleSAML\OpenID\Exceptions\TrustMarkException
     */
    public function isValidationCachedFor(
        TrustMark $trustMark,
        EntityStatement $leafEntityConfiguration,
        EntityStatement $trustAnchorEntityConfiguration,
        ?TrustMarkStatusEndpointUsagePolicyEnum $trustMarkStatusEndpointUsagePolicyEnum = null,
        array $additionallyValidTrustMarkStatues = [],
    ): bool {
        if (is_null($this->cacheDecorator)) {
            $this->logger?->debug('Cache not available, skipping.');
            return false;
        }

        $trustMarkType = $trustMark->getTrustMarkType();
        // The entry may be from a validation with a newer configuration of the leaf. This throws if the one given here
        // has expired, as the validation would.
        $leafEntityConfiguration->getExpirationTime();

        $isCached = $this->cacheDecorator->get(
            null,
            ...$this->cacheKeyElements(
                $trustMark,
                $leafEntityConfiguration,
                $trustAnchorEntityConfiguration,
                $trustMarkStatusEndpointUsagePolicyEnum ?? $this->getDefaultTrustMarkStatusEndpointUsagePolicyEnum(),
                $additionallyValidTrustMarkStatues,
            ),
        ) === $trustMarkType;

        $this->logger?->debug(
            sprintf(
                'Trust Mark %s validation %s for leaf entity %s under Trust Anchor %s.',
                ValueFormatter::format($trustMarkType),
                $isCached ? 'found in cache' : 'not cached',
                ValueFormatter::format($leafEntityConfiguration->getIssuer()),
                ValueFormatter::format($trustAnchorEntityConfiguration->getIssuer()),
            ),
        );

        return $isCached;
    }


    /**
     * Same as isValidationCachedFor(), for a Trust Mark which is not parsed yet. One which can not be is not cached
     * either, and what is wrong with it is for the validation to say.
     *
     * @param non-empty-string[] $additionallyValidTrustMarkStatues
     */
    protected function isClaimValueValidationCachedFor(
        TrustMarksClaimValue $trustMarksClaimValue,
        EntityStatement $leafEntityConfiguration,
        EntityStatement $trustAnchorEntityConfiguration,
        JwtTypesEnum $expectedJwtType,
        TrustMarkStatusEndpointUsagePolicyEnum $trustMarkStatusEndpointUsagePolicyEnum,
        array $additionallyValidTrustMarkStatues,
    ): bool {
        if (is_null($this->cacheDecorator)) {
            return false;
        }

        try {
            return $this->isValidationCachedFor(
                $this->validateTrustMarksClaimValue($trustMarksClaimValue, $expectedJwtType),
                $leafEntityConfiguration,
                $trustAnchorEntityConfiguration,
                $trustMarkStatusEndpointUsagePolicyEnum,
                $additionallyValidTrustMarkStatues,
            );
        } catch (Throwable $throwable) {
            $this->logger?->debug(
                'Not looking for a Trust Mark in the cache: ' . ValueFormatter::formatMessage($throwable),
            );

            return false;
        }
    }


    /**
     * All that the outcome of a validation depends on, but for time and what the other parties publish. The
     * configuration of the Trust Anchor is the caller's, and it says who may issue the Trust Mark, and who owns it.
     *
     * @param non-empty-string[] $additionallyValidTrustMarkStatues
     * @return non-empty-list<string>
     * @throws \SimpleSAML\OpenID\Exceptions\JwsException
     */
    protected function cacheKeyElements(
        TrustMark $trustMark,
        EntityStatement $leafEntityConfiguration,
        EntityStatement $trustAnchorEntityConfiguration,
        TrustMarkStatusEndpointUsagePolicyEnum $trustMarkStatusEndpointUsagePolicyEnum,
        array $additionallyValidTrustMarkStatues,
    ): array {
        $additionallyValidTrustMarkStatues = array_unique($additionallyValidTrustMarkStatues);
        sort($additionallyValidTrustMarkStatues);

        return [
            self::CACHE_KEY_PREFIX,
            $trustMark->getToken(),
            $leafEntityConfiguration->getIssuer(),
            $trustAnchorEntityConfiguration->getToken(),
            $trustMarkStatusEndpointUsagePolicyEnum->name,
            ...$additionallyValidTrustMarkStatues,
        ];
    }


    /**
     * @param non-empty-string[] $additionallyValidTrustMarkStatues Array of additional Trust Mark statuses that are
     * considered valid
     * @param non-empty-string $trustMarkType
     * @throws \SimpleSAML\OpenID\Exceptions\EntityStatementException
     * @throws \SimpleSAML\OpenID\Exceptions\InvalidValueException
     * @throws \SimpleSAML\OpenID\Exceptions\JwsException
     * @throws \SimpleSAML\OpenID\Exceptions\TrustMarkException
     * @throws \Psr\SimpleCache\InvalidArgumentException
     */
    public function fromCacheOrDoForTrustMarkType(
        string $trustMarkType,
        EntityStatement $leafEntityConfiguration,
        EntityStatement $trustAnchorEntityConfiguration,
        JwtTypesEnum $expectedJwtType = JwtTypesEnum::TrustMarkJwt,
        ?TrustMarkStatusEndpointUsagePolicyEnum $trustMarkStatusEndpointUsagePolicyEnum = null,
        array $additionallyValidTrustMarkStatues = [],
    ): void {
        $trustMarkStatusEndpointUsagePolicyEnum ??= $this->getDefaultTrustMarkStatusEndpointUsagePolicyEnum();

        // All of them before any is validated: one which is not valid would be validated in vain each time otherwise,
        // with all that is fetched for it, although a later one is in the cache.
        foreach ($leafEntityConfiguration->getTrustMarks()?->getAllFor($trustMarkType) ?? [] as $trustMarksClaimValue) {
            if (
                $this->isClaimValueValidationCachedFor(
                    $trustMarksClaimValue,
                    $leafEntityConfiguration,
                    $trustAnchorEntityConfiguration,
                    $expectedJwtType,
                    $trustMarkStatusEndpointUsagePolicyEnum,
                    $additionallyValidTrustMarkStatues,
                )
            ) {
                return;
            }
        }

        $this->doForTrustMarkType(
            $trustMarkType,
            $leafEntityConfiguration,
            $trustAnchorEntityConfiguration,
            $expectedJwtType,
            $trustMarkStatusEndpointUsagePolicyEnum,
            $additionallyValidTrustMarkStatues,
        );
    }


    /**
     * @param non-empty-string[] $additionallyValidTrustMarkStatues Array of additional Trust Mark statuses that are
     *  considered valid
     * @param non-empty-string $trustMarkType
     * @throws \SimpleSAML\OpenID\Exceptions\EntityStatementException
     * @throws \SimpleSAML\OpenID\Exceptions\InvalidValueException
     * @throws \SimpleSAML\OpenID\Exceptions\JwsException
     * @throws \SimpleSAML\OpenID\Exceptions\TrustMarkException
     */
    public function doForTrustMarkType(
        string $trustMarkType,
        EntityStatement $leafEntityConfiguration,
        EntityStatement $trustAnchorEntityConfiguration,
        JwtTypesEnum $expectedJwtType = JwtTypesEnum::TrustMarkJwt,
        ?TrustMarkStatusEndpointUsagePolicyEnum $trustMarkStatusEndpointUsagePolicyEnum = null,
        array $additionallyValidTrustMarkStatues = [],
    ): void {
        $this->logger?->debug(
            sprintf(
                'Validating Trust Mark %s for leaf entity %s under Trust Anchor %s.',
                ValueFormatter::format($trustMarkType),
                ValueFormatter::format($leafEntityConfiguration->getIssuer()),
                ValueFormatter::format($trustAnchorEntityConfiguration->getIssuer()),
            ),
        );

        $trustMarksClaimBag = $leafEntityConfiguration->getTrustMarks();

        if (is_null($trustMarksClaimBag)) {
            $error = sprintf(
                'Leaf entity %s does not have any Trust Marks available.',
                ValueFormatter::format($leafEntityConfiguration->getIssuer()),
            );

            $this->logger?->error($error);
            throw new TrustMarkException($error);
        }

        $this->logger?->debug(
            sprintf(
                'Leaf entity %s has Trust Marks available, checking for Trust Mark %s.',
                ValueFormatter::format($leafEntityConfiguration->getIssuer()),
                ValueFormatter::format($trustMarkType),
            ),
            ['trustMarksClaimBag' => $trustMarksClaimBag->jsonSerialize()],
        );

        $trustMarksClaimValues = $trustMarksClaimBag->getAllFor($trustMarkType);

        if ($trustMarksClaimValues === []) {
            $error = sprintf(
                'Leaf entity %s has no claims for Trust Mark %s.',
                ValueFormatter::format($leafEntityConfiguration->getIssuer()),
                ValueFormatter::format($trustMarkType),
            );
            $this->logger?->debug($error);
            throw new TrustMarkException($error);
        }

        $this->logger?->debug(
            sprintf(
                'Leaf entity %s has %s claim/claims for Trust Mark %s.',
                ValueFormatter::format($leafEntityConfiguration->getIssuer()),
                count($trustMarksClaimValues),
                ValueFormatter::format($trustMarkType),
            ),
        );

        $trustMarkStatusEndpointUsagePolicyEnum ??= $this->getDefaultTrustMarkStatusEndpointUsagePolicyEnum();

        foreach ($trustMarksClaimValues as $idx => $trustMarksClaimValue) {
            $this->logger?->debug(
                sprintf(
                    'Validating Trust Mark %s using claim %s for leaf entity %s, under Trust Anchor %s.',
                    ValueFormatter::format($trustMarkType),
                    $idx,
                    ValueFormatter::format($leafEntityConfiguration->getIssuer()),
                    ValueFormatter::format($trustAnchorEntityConfiguration->getIssuer()),
                ),
                ['trustMarkClaim' => $trustMarksClaimValue->jsonSerialize()],
            );

            try {
                $this->doForTrustMarksClaimValue(
                    $trustMarksClaimValue,
                    $leafEntityConfiguration,
                    $trustAnchorEntityConfiguration,
                    $expectedJwtType,
                    $trustMarkStatusEndpointUsagePolicyEnum,
                    $additionallyValidTrustMarkStatues,
                );

                $this->logger?->debug(
                    sprintf(
                        'Trust Mark %s validated using claim %s for leaf entity %s, under Trust Anchor %s.',
                        ValueFormatter::format($trustMarkType),
                        $idx,
                        ValueFormatter::format($leafEntityConfiguration->getIssuer()),
                        ValueFormatter::format($trustAnchorEntityConfiguration->getIssuer()),
                    ),
                );
                return;
            } catch (Throwable $exception) {
                $this->logger?->error(
                    sprintf(
                        'Trust Mark %s validation failed using claim %s for leaf entity %s, under Trust Anchor' .
                        ' %s. Error was %s. Trying next if available.',
                        ValueFormatter::format($trustMarkType),
                        $idx,
                        ValueFormatter::format($leafEntityConfiguration->getIssuer()),
                        ValueFormatter::format($trustAnchorEntityConfiguration->getIssuer()),
                        ValueFormatter::formatMessage($exception),
                    ),
                );
                continue;
            }
        }

        throw new TrustMarkException(
            sprintf(
                'Could not validate Trust Mark %s for leaf entity %s under Trust Anchor %s.',
                ValueFormatter::format($trustMarkType),
                ValueFormatter::format($leafEntityConfiguration->getIssuer()),
                ValueFormatter::format($trustAnchorEntityConfiguration->getIssuer()),
            ),
        );
    }


    /**
     * @param non-empty-string[] $additionallyValidTrustMarkStatues Array of additional Trust Mark statuses that are
     *  considered valid
     * @throws \SimpleSAML\OpenID\Exceptions\EntityStatementException
     * @throws \SimpleSAML\OpenID\Exceptions\InvalidValueException
     * @throws \SimpleSAML\OpenID\Exceptions\JwksException
     * @throws \SimpleSAML\OpenID\Exceptions\JwsException
     * @throws \SimpleSAML\OpenID\Exceptions\TrustChainException
     * @throws \SimpleSAML\OpenID\Exceptions\TrustMarkException
     * @throws \Psr\SimpleCache\InvalidArgumentException
     */
    public function fromCacheOrDoForTrustMarksClaimValue(
        TrustMarksClaimValue $trustMarksClaimValue,
        EntityStatement $leafEntityConfiguration,
        EntityStatement $trustAnchorEntityConfiguration,
        JwtTypesEnum $expectedJwtType = JwtTypesEnum::TrustMarkJwt,
        ?TrustMarkStatusEndpointUsagePolicyEnum $trustMarkStatusEndpointUsagePolicyEnum = null,
        array $additionallyValidTrustMarkStatues = [],
    ): void {
        $trustMarkStatusEndpointUsagePolicyEnum ??= $this->getDefaultTrustMarkStatusEndpointUsagePolicyEnum();

        if (
            $this->isClaimValueValidationCachedFor(
                $trustMarksClaimValue,
                $leafEntityConfiguration,
                $trustAnchorEntityConfiguration,
                $expectedJwtType,
                $trustMarkStatusEndpointUsagePolicyEnum,
                $additionallyValidTrustMarkStatues,
            )
        ) {
            return;
        }

        $this->doForTrustMarksClaimValue(
            $trustMarksClaimValue,
            $leafEntityConfiguration,
            $trustAnchorEntityConfiguration,
            $expectedJwtType,
            $trustMarkStatusEndpointUsagePolicyEnum,
            $additionallyValidTrustMarkStatues,
        );
    }


    /**
     * @param non-empty-string[] $additionallyValidTrustMarkStatues Array of additional Trust Mark statuses that are
     * considered valid
     * @throws \SimpleSAML\OpenID\Exceptions\EntityStatementException
     * @throws \SimpleSAML\OpenID\Exceptions\InvalidValueException
     * @throws \SimpleSAML\OpenID\Exceptions\JwksException
     * @throws \SimpleSAML\OpenID\Exceptions\JwsException
     * @throws \SimpleSAML\OpenID\Exceptions\TrustChainException
     * @throws \SimpleSAML\OpenID\Exceptions\TrustMarkDelegationException
     * @throws \SimpleSAML\OpenID\Exceptions\TrustMarkException
     */
    public function doForTrustMarksClaimValue(
        TrustMarksClaimValue $trustMarksClaimValue,
        EntityStatement $leafEntityConfiguration,
        EntityStatement $trustAnchorEntityConfiguration,
        JwtTypesEnum $expectedJwtType = JwtTypesEnum::TrustMarkJwt,
        ?TrustMarkStatusEndpointUsagePolicyEnum $trustMarkStatusEndpointUsagePolicyEnum = null,
        array $additionallyValidTrustMarkStatues = [],
    ): void {
        $trustMark = $this->validateTrustMarksClaimValue($trustMarksClaimValue, $expectedJwtType);

        $trustMarkStatusEndpointUsagePolicyEnum ??= $this->getDefaultTrustMarkStatusEndpointUsagePolicyEnum();

        $this->doForTrustMark(
            $trustMark,
            $leafEntityConfiguration,
            $trustAnchorEntityConfiguration,
            $trustMarkStatusEndpointUsagePolicyEnum,
            $additionallyValidTrustMarkStatues,
        );
    }


    /**
     * @throws \SimpleSAML\OpenID\Exceptions\JwsException
     * @throws \SimpleSAML\OpenID\Exceptions\TrustMarkException
     */
    public function validateTrustMarksClaimValue(
        TrustMarksClaimValue $trustMarksClaimValue,
        JwtTypesEnum $expectedJwtType = JwtTypesEnum::TrustMarkJwt,
    ): TrustMark {
        $this->logger?->debug(
            'Validating Trust Mark claim value.',
            [
                'type' => $trustMarksClaimValue->getTrustMarkType(),
                'trustMark' => $trustMarksClaimValue->getTrustMark(),
                'otherClaims' => $trustMarksClaimValue->getOtherClaims(),
            ],
        );

        $this->logger?->debug('Building Trust Mark instance.');

        $trustMark = $this->trustMarkFactory->fromToken(
            $trustMarksClaimValue->getTrustMark(),
            $expectedJwtType,
        );
        $trustMarkPayload = $trustMark->getPayload();

        $this->logger?->debug(
            'Trust Mark instance built.',
            ['trustMarkPayload' => $trustMarkPayload],
        );

        if ($trustMarksClaimValue->getTrustMarkType() !== $trustMark->getTrustMarkType()) {
            throw new TrustMarkException(
                sprintf(
                    'Invalid Trust Mark Type identifier: %s != %s.',
                    ValueFormatter::format($trustMarksClaimValue->getTrustMarkType()),
                    ValueFormatter::format($trustMark->getTrustMarkType()),
                ),
            );
        }

        // All the claims in the JSON object MUST have the same values as those contained in the Trust Mark JWT.
        $commonClaims = array_intersect_key($trustMarksClaimValue->getOtherClaims(), $trustMarkPayload);
        $this->logger?->debug(
            'Validating common values from Trust Mark instance and claim itself.',
            ['commonClaims' => $commonClaims],
        );

        foreach ($commonClaims as $key => $value) {
            if ($value !== $trustMarkPayload[$key]) {
                throw new TrustMarkException(
                    sprintf(
                        'Trust Mark Claim value for %s is different from Trust Mark JWT value: %s != %s',
                        ValueFormatter::format($key),
                        ValueFormatter::format($value),
                        ValueFormatter::format($trustMarkPayload[$key]),
                    ),
                );
            }
        }

        $this->logger?->debug('Trust Mark claim validated.');

        return $trustMark;
    }


    /**
     * @param non-empty-string[] $additionallyValidTrustMarkStatues Array of additional Trust Mark statuses that are
     * considered valid
     * @throws \SimpleSAML\OpenID\Exceptions\EntityStatementException
     * @throws \SimpleSAML\OpenID\Exceptions\JwsException
     * @throws \SimpleSAML\OpenID\Exceptions\TrustMarkException
     * @throws \SimpleSAML\OpenID\Exceptions\TrustChainException
     * @throws \SimpleSAML\OpenID\Exceptions\InvalidValueException
     * @throws \SimpleSAML\OpenID\Exceptions\JwksException
     * @throws \Psr\SimpleCache\InvalidArgumentException
     */
    public function fromCacheOrDoForTrustMark(
        TrustMark $trustMark,
        EntityStatement $leafEntityConfiguration,
        EntityStatement $trustAnchorEntityConfiguration,
        ?TrustMarkStatusEndpointUsagePolicyEnum $trustMarkStatusEndpointUsagePolicyEnum = null,
        array $additionallyValidTrustMarkStatues = [],
    ): void {
        $trustMarkStatusEndpointUsagePolicyEnum ??= $this->getDefaultTrustMarkStatusEndpointUsagePolicyEnum();

        if (
            $this->isValidationCachedFor(
                $trustMark,
                $leafEntityConfiguration,
                $trustAnchorEntityConfiguration,
                $trustMarkStatusEndpointUsagePolicyEnum,
                $additionallyValidTrustMarkStatues,
            )
        ) {
            return;
        }

        $this->doForTrustMark(
            $trustMark,
            $leafEntityConfiguration,
            $trustAnchorEntityConfiguration,
            $trustMarkStatusEndpointUsagePolicyEnum,
            $additionallyValidTrustMarkStatues,
        );
    }


    /**
     * @param non-empty-string[] $additionallyValidTrustMarkStatues Array of additional Trust Mark statuses that are
     * considered valid
     * @throws \SimpleSAML\OpenID\Exceptions\JwsException
     * @throws \SimpleSAML\OpenID\Exceptions\TrustMarkDelegationException
     * @throws \SimpleSAML\OpenID\Exceptions\TrustChainException
     * @throws \SimpleSAML\OpenID\Exceptions\EntityStatementException
     * @throws \SimpleSAML\OpenID\Exceptions\InvalidValueException
     * @throws \SimpleSAML\OpenID\Exceptions\TrustMarkException
     * @throws \SimpleSAML\OpenID\Exceptions\JwksException
     * @throws \SimpleSAML\OpenID\Exceptions\OpenIdException
     */
    public function doForTrustMark(
        TrustMark $trustMark,
        EntityStatement $leafEntityConfiguration,
        EntityStatement $trustAnchorEntityConfiguration,
        ?TrustMarkStatusEndpointUsagePolicyEnum $trustMarkStatusEndpointUsagePolicyEnum = null,
        array $additionallyValidTrustMarkStatues = [],
    ): void {
        $trustMarkStatusEndpointUsagePolicyEnum ??= $this->getDefaultTrustMarkStatusEndpointUsagePolicyEnum();

        $this->logger?->debug(
            'Validating Trust Mark.',
            [
                'trustMarkPayload' => $trustMark->getPayload(),
                'leafEntityConfigurationPayload' => $leafEntityConfiguration->getPayload(),
                'trustAnchorEntityConfigurationPayload' => $trustAnchorEntityConfiguration->getPayload(),
                'trustMarkStatusEndpointUsagePolicyEnum' => $trustMarkStatusEndpointUsagePolicyEnum->name,
            ],
        );

        $this->validateSubjectClaim($trustMark, $leafEntityConfiguration);
        $this->validateTrustMarkIssuers($trustMark, $trustAnchorEntityConfiguration);

        // If Trust Mark Issuer is the Trust Anchor itself, we don't have to resolve a chain, as Trust Anchor is trusted
        // out-of-band. Otherwise, we have to resolve trust for Trust Mark Issuer.
        $trustMarkIssuerChain = $trustMark->getIssuer() === $trustAnchorEntityConfiguration->getIssuer() ?
        null :
        $this->validateTrustChainForTrustMarkIssuer($trustMark, $trustAnchorEntityConfiguration);
        $trustMarkIssuerEntityConfiguration = $trustMarkIssuerChain?->getResolvedLeaf() ??
        $trustAnchorEntityConfiguration;

        $this->validateTrustMarkSignature($trustMark, $trustMarkIssuerEntityConfiguration);

        $trustMarkDelegation = $this->validateTrustMarkDelegation($trustMark, $trustAnchorEntityConfiguration);

        // Last, so that nothing is sent for a Trust Mark which is not valid in any case.
        $trustMarkStatusResponse = $this->shouldUseTrustMarkStatusEndpoint(
            $trustMark,
            $trustMarkIssuerEntityConfiguration,
            $trustMarkStatusEndpointUsagePolicyEnum,
        ) ? $this->validateUsingTrustMarkStatusEndpoint(
            $trustMark,
            $trustMarkIssuerEntityConfiguration,
            $additionallyValidTrustMarkStatues,
        ) : null;

        // The earliest of all the validation rests on. This throws for one which has expired by now: requests to other
        // parties were made after some of them were read.
        $trustMarkIssuerChain?->validateExpirationTime();
        $expirationTime = min(array_filter(
            [
                $leafEntityConfiguration->getExpirationTime(),
                $trustAnchorEntityConfiguration->getExpirationTime(),
                $trustMark->getExpirationTime(),
                $trustMarkDelegation?->getExpirationTime(),
                $trustMarkIssuerChain?->getResolvedExpirationTime(),
                $trustMarkStatusResponse?->getExpirationTime(),
            ],
            is_int(...),
        ));

        $this->logger?->debug(sprintf(
            'Trust Mark %s validated for leaf entity %s under Trust Anchor %s.',
            ValueFormatter::format($trustMark->getTrustMarkType()),
            ValueFormatter::format($leafEntityConfiguration->getIssuer()),
            ValueFormatter::format($trustAnchorEntityConfiguration->getIssuer()),
        ));

        if (!is_null($this->cacheDecorator)) {
            // No longer than that.
            $cacheTtl = $this->maxCacheDurationDecorator->lowestInSecondsComparedToExpirationTime($expirationTime);
            $this->logger?->debug(sprintf(
                'Caching Trust Mark %s validation for leaf entity %s under Trust Anchor %s with TTL %s.',
                ValueFormatter::format($trustMark->getTrustMarkType()),
                ValueFormatter::format($leafEntityConfiguration->getIssuer()),
                ValueFormatter::format($trustAnchorEntityConfiguration->getIssuer()),
                $cacheTtl,
            ));
            try {
                $isCached = $this->cacheDecorator->set(
                    $trustMark->getTrustMarkType(),
                    $cacheTtl,
                    ...$this->cacheKeyElements(
                        $trustMark,
                        $leafEntityConfiguration,
                        $trustAnchorEntityConfiguration,
                        $trustMarkStatusEndpointUsagePolicyEnum,
                        $additionallyValidTrustMarkStatues,
                    ),
                );

                if (!$isCached) {
                    throw new TrustMarkException('The cache did not take it.');
                }
            } catch (Throwable $exception) {
                $this->logger?->error(sprintf(
                    'Error caching Trust Mark %s validation for leaf entity %s under Trust Anchor %s with TTL' .
                    ' %s. Error was: %s.',
                    ValueFormatter::format($trustMark->getTrustMarkType()),
                    ValueFormatter::format($leafEntityConfiguration->getIssuer()),
                    ValueFormatter::format($trustAnchorEntityConfiguration->getIssuer()),
                    $cacheTtl,
                    ValueFormatter::formatMessage($exception),
                ));
            }
        }
    }


    /**
     * @throws \SimpleSAML\OpenID\Exceptions\EntityStatementException
     * @throws \SimpleSAML\OpenID\Exceptions\JwsException
     * @throws \SimpleSAML\OpenID\Exceptions\TrustMarkException
     */
    public function validateSubjectClaim(
        TrustMark $trustMark,
        EntityStatement $leafEntityConfiguration,
    ): void {
        $this->logger?->debug('Validating Trust Mark subject.');

        if ($trustMark->getSubject() !== $leafEntityConfiguration->getIssuer()) {
            $error = sprintf(
                'Leaf entity %s is different than the subject %s of Trust Mark %s',
                ValueFormatter::format($leafEntityConfiguration->getIssuer()),
                ValueFormatter::format($trustMark->getSubject()),
                ValueFormatter::format($trustMark->getTrustMarkType()),
            );
            $this->logger?->error($error);
            throw new TrustMarkException($error);
        }

        $this->logger?->debug(
            sprintf(
                'Leaf entity %s is the subject of the Trust Mark %s.',
                ValueFormatter::format($leafEntityConfiguration->getIssuer()),
                ValueFormatter::format($trustMark->getTrustMarkType()),
            ),
        );
    }


    /**
     * @throws \SimpleSAML\OpenID\Exceptions\EntityStatementException
     * @throws \SimpleSAML\OpenID\Exceptions\TrustMarkException
     * @throws \SimpleSAML\OpenID\Exceptions\JwsException
     */
    public function validateTrustMarkIssuers(
        TrustMark $trustMark,
        EntityStatement $trustAnchorEntityConfiguration,
    ): void {
        $this->logger?->debug('Validating Trust Mark Issuers.');

        if (is_null($trustMarkIssuersClaimBag = $trustAnchorEntityConfiguration->getTrustMarkIssuers())) {
            $this->logger?->debug(
                sprintf(
                    'Trust Anchor %s does not define Trust Mark Issuers. Skipping validation.',
                    ValueFormatter::format($trustAnchorEntityConfiguration->getIssuer()),
                ),
            );
            return;
        }

        $this->logger?->debug(
            sprintf(
                'Trust Anchor %s defines Trust Mark Issuers.',
                ValueFormatter::format($trustAnchorEntityConfiguration->getIssuer()),
            ),
            ['trustMarkIssuers' => $trustMarkIssuersClaimBag->jsonSerialize()],
        );

        $trustMarkIssuersClaimValue = $trustMarkIssuersClaimBag->get($trustMark->getTrustMarkType());

        if (is_null($trustMarkIssuersClaimValue)) {
            $this->logger?->debug(
                sprintf(
                    'Trust Anchor %s does not define issuers of Trust Mark %s. Skipping validation.',
                    ValueFormatter::format($trustAnchorEntityConfiguration->getIssuer()),
                    ValueFormatter::format($trustMark->getTrustMarkType()),
                ),
            );
            return;
        }

        if ($trustMarkIssuersClaimValue->getTrustMarkIssuers() === []) {
            $this->logger?->debug(
                sprintf(
                    'Trust Anchor %s defines any issuers of Trust Mark %s. Skipping validation.',
                    ValueFormatter::format($trustAnchorEntityConfiguration->getIssuer()),
                    ValueFormatter::format($trustMark->getTrustMarkType()),
                ),
            );
            return;
        }

        $this->logger?->debug(
            sprintf(
                'Trust Anchor %s defines issuers %s of Trust Mark %s.',
                ValueFormatter::format($trustAnchorEntityConfiguration->getIssuer()),
                ValueFormatter::format($trustMarkIssuersClaimValue->getTrustMarkIssuers()),
                ValueFormatter::format($trustMark->getTrustMarkType()),
            ),
        );

        if (!in_array($trustMark->getIssuer(), $trustMarkIssuersClaimValue->getTrustMarkIssuers(), true)) {
            $error = sprintf(
                'Trust Mark %s is not issued by any of the Trust Mark Issuers %s defined by Trust Anchor %s.',
                ValueFormatter::format($trustMark->getTrustMarkType()),
                ValueFormatter::format($trustMarkIssuersClaimValue->getTrustMarkIssuers()),
                ValueFormatter::format($trustAnchorEntityConfiguration->getIssuer()),
            );

            $this->logger?->error($error);
            throw new TrustMarkException($error);
        }

        $this->logger?->debug(
            sprintf(
                'Trust Mark %s is issued by one of the Trust Mark Issuers %s defined by Trust Anchor %s.',
                ValueFormatter::format($trustMark->getTrustMarkType()),
                ValueFormatter::format($trustMarkIssuersClaimValue->getTrustMarkIssuers()),
                ValueFormatter::format($trustAnchorEntityConfiguration->getIssuer()),
            ),
        );
    }


    /**
     * @throws \SimpleSAML\OpenID\Exceptions\EntityStatementException
     * @throws \SimpleSAML\OpenID\Exceptions\JwsException
     * @throws \SimpleSAML\OpenID\Exceptions\TrustMarkException
     * @throws \SimpleSAML\OpenID\Exceptions\TrustChainException
     */
    public function validateTrustChainForTrustMarkIssuer(
        TrustMark $trustMark,
        EntityStatement $trustAnchorEntityConfiguration,
    ): TrustChain {
        $this->logger?->debug(
            sprintf(
                'Validating Trust Mark Issuer %s by resolving its Trust Chain with Trust Anchor %s.',
                ValueFormatter::format($trustMark->getIssuer()),
                ValueFormatter::format($trustAnchorEntityConfiguration->getIssuer()),
            ),
        );

        try {
            $trustMarkIssuerChain = $this->trustChainResolver->for(
                $trustMark->getIssuer(),
                [$trustAnchorEntityConfiguration->getIssuer()],
            )->getShortest();
        } catch (Throwable $throwable) {
            $error = sprintf(
                'Error resolving Trust Chain for Issuer %s using Trust Anchor %s. Error was: %s',
                ValueFormatter::format($trustMark->getIssuer()),
                ValueFormatter::format($trustAnchorEntityConfiguration->getIssuer()),
                ValueFormatter::formatMessage($throwable),
            );

            $this->logger?->error($error);
            throw new TrustMarkException($error, $throwable->getCode(), $throwable);
        }

        $this->logger?->debug(
            sprintf(
                'Successfully resolved Trust Chain for Issuer %s using Trust Anchor %s',
                ValueFormatter::format($trustMark->getIssuer()),
                ValueFormatter::format($trustAnchorEntityConfiguration->getIssuer()),
            ),
            ['resolvedTrustChainForIssuer' => $trustMarkIssuerChain->jsonSerialize()],
        );

        return $trustMarkIssuerChain;
    }


    /**
     * @throws \SimpleSAML\OpenID\Exceptions\EntityStatementException
     * @throws \SimpleSAML\OpenID\Exceptions\InvalidValueException
     * @throws \SimpleSAML\OpenID\Exceptions\JwksException
     * @throws \SimpleSAML\OpenID\Exceptions\JwsException
     * @throws \SimpleSAML\OpenID\Exceptions\TrustMarkException
     */
    public function validateTrustMarkSignature(
        TrustMark $trustMark,
        EntityStatement $trustMarkIssuerEntityConfiguration,
    ): void {
        $this->logger?->debug('Validating Trust Mark signature.');
        try {
            $trustMark->verifyWithKeySet($trustMarkIssuerEntityConfiguration->getJwks()->getValue());
        } catch (Throwable $throwable) {
            $error = sprintf(
                'Trust Mark signature validation failed with error: %s',
                ValueFormatter::formatMessage($throwable),
            );
            $this->logger?->error(
                $error,
                ['trustMarkIssuerJwks' => $trustMarkIssuerEntityConfiguration->getJwks()],
            );
            throw new TrustMarkException($error, $throwable->getCode(), $throwable);
        }

        $this->logger?->debug('Trust Mark signature validated.');
    }


    /**
     * @return ?\SimpleSAML\OpenID\Federation\TrustMarkDelegation The delegation, or null if the Trust Anchor names no
     * owner of the Trust Mark, so that none is needed.
     * @throws \SimpleSAML\OpenID\Exceptions\JwsException
     * @throws \SimpleSAML\OpenID\Exceptions\TrustMarkDelegationException
     * @throws \SimpleSAML\OpenID\Exceptions\EntityStatementException
     * @throws \SimpleSAML\OpenID\Exceptions\InvalidValueException
     * @throws \SimpleSAML\OpenID\Exceptions\TrustMarkException
     */
    public function validateTrustMarkDelegation(
        TrustMark $trustMark,
        EntityStatement $trustAnchorEntityConfiguration,
    ): ?TrustMarkDelegation {
        $this->logger?->debug('Validating Trust Mark delegation.');
        // If the Trust Mark Type identifier appears in the trust_mark_owners claim of the Trust Anchor's Entity
        // Configuration, verify that the Trust Mark contains a delegation claim.
        $trustMarkOwnersBag = $trustAnchorEntityConfiguration->getTrustMarkOwners();

        if (is_null($trustMarkOwnersBag)) {
            $this->logger?->debug(
                sprintf(
                    'Trust Anchor %s does not define Trust Mark Owners. Skipping delegation validation.',
                    ValueFormatter::format($trustAnchorEntityConfiguration->getIssuer()),
                ),
            );
            return null;
        }

        $this->logger?->debug(
            sprintf(
                'Trust Anchor %s defines Trust Mark Owners.',
                ValueFormatter::format($trustAnchorEntityConfiguration->getIssuer()),
            ),
            ['trustMarkOwners' => $trustMarkOwnersBag->jsonSerialize()],
        );

        $trustMarkOwnersClaimValue = $trustMarkOwnersBag->get($trustMark->getTrustMarkType());

        if (is_null($trustMarkOwnersClaimValue)) {
            $this->logger?->debug(
                sprintf(
                    'Trust Anchor %s does not define owner of Trust Mark %s. Skipping delegation validation.',
                    ValueFormatter::format($trustAnchorEntityConfiguration->getIssuer()),
                    ValueFormatter::format($trustMark->getTrustMarkType()),
                ),
            );
            return null;
        }

        $this->logger?->debug(
            sprintf(
                'Trust Anchor %s defines owner %s of Trust Mark %s. Continuing delegation validation.',
                ValueFormatter::format($trustAnchorEntityConfiguration->getIssuer()),
                ValueFormatter::format($trustMarkOwnersClaimValue->getSubject()),
                ValueFormatter::format($trustMark->getTrustMarkType()),
            ),
        );

        $trustMarkDelegationClaim = $trustMark->getDelegation();

        if (is_null($trustMarkDelegationClaim)) {
            $error = sprintf(
                'Trust Mark %s is missing a Delegation claim.',
                ValueFormatter::format($trustMark->getTrustMarkType()),
            );
            $this->logger?->error($error);
            throw new TrustMarkException($error);
        }

        $this->logger?->debug(
            sprintf('Trust Mark %s has a Delegation claim.', ValueFormatter::format($trustMark->getTrustMarkType())),
            ['trustMarkDelegationClaim' => $trustMarkDelegationClaim],
        );

        $trustMarkDelegation = $this->trustMarkDelegationFactory->fromToken($trustMarkDelegationClaim);

        // The signature of the delegation JWT MUST verify with a key from jwks claim.
        $this->logger?->debug('Validating Trust Mark Delegation signature.');
        try {
            $trustMarkDelegation->verifyWithKeySet($trustMarkOwnersClaimValue->getJwks()->getValue());
        } catch (Throwable $throwable) {
            $error = sprintf(
                'Trust Mark Delegation signature validation failed with error: %s',
                ValueFormatter::formatMessage($throwable),
            );
            $this->logger?->error(
                $error,
                ['trustMarkOwnersJwks' => $trustMarkOwnersClaimValue->getJwks()->getValue()],
            );
            throw new TrustMarkException($error, $throwable->getCode(), $throwable);
        }

        $this->logger?->debug('Trust Mark Delegation signature validated.');

        // The issuer of the delegation JWT MUST match the sub value in this set of claims.
        $this->logger?->debug('Validating Trust Mark Delegation Issuer claim.');
        if ($trustMarkDelegation->getIssuer() !== $trustMarkOwnersClaimValue->getSubject()) {
            $error = sprintf(
                'Trust Mark Delegation Issuer claim validation failed. Value was %s, but expected %s.',
                ValueFormatter::format($trustMarkDelegation->getIssuer()),
                ValueFormatter::format($trustMarkOwnersClaimValue->getSubject()),
            );

            $this->logger?->error($error);
            throw new TrustMarkException($error);
        }

        $this->logger?->debug('Trust Mark Delegation Issuer claim validated.');

        // The subject of the delegation JWT MUST match the iss value in the Trust Mark.
        $this->logger?->debug('Validating Trust Mark Issuer claim.');
        if ($trustMark->getIssuer() !== $trustMarkDelegation->getSubject()) {
            $error = sprintf(
                'Trust Mark Issuer claim validation failed. Value was %s, but expected %s.',
                ValueFormatter::format($trustMark->getIssuer()),
                ValueFormatter::format($trustMarkDelegation->getSubject()),
            );

            $this->logger?->error($error);
            throw new TrustMarkException($error);
        }

        $this->logger?->debug('Trust Mark Issuer claim validated.');

        // The Type of the delegation JWT MUST match the Type value in the Trust Mark.
        $this->logger?->debug('Validating Trust Mark Type claim.');
        if ($trustMark->getTrustMarkType() !== $trustMarkDelegation->getTrustMarkType()) {
            $error = sprintf(
                'Trust Mark Type claim validation failed. Value was %s, but expected %s.',
                ValueFormatter::format($trustMark->getTrustMarkType()),
                ValueFormatter::format($trustMarkDelegation->getTrustMarkType()),
            );

            $this->logger?->error($error);
            throw new TrustMarkException($error);
        }

        $this->logger?->debug('Trust Mark Type claim validated.');

        $this->logger?->debug('Trust Mark delegation validated.');

        return $trustMarkDelegation;
    }


    public function getDefaultTrustMarkStatusEndpointUsagePolicyEnum(): TrustMarkStatusEndpointUsagePolicyEnum
    {
        return $this->defaultTrustMarkStatusEndpointUsagePolicyEnum;
    }


    /**
     * @throws \SimpleSAML\OpenID\Exceptions\JwsException
     * @throws \SimpleSAML\OpenID\Exceptions\InvalidValueException
     * @throws \SimpleSAML\OpenID\Exceptions\OpenIdException
     */
    public function shouldUseTrustMarkStatusEndpoint(
        TrustMark $trustMark,
        EntityStatement $trustMarkIssuerEntityConfiguration,
        ?TrustMarkStatusEndpointUsagePolicyEnum $trustMarkStatusEndpointUsagePolicyEnum = null,
    ): bool {
        $trustMarkStatusEndpointUsagePolicyEnum ??= $this->getDefaultTrustMarkStatusEndpointUsagePolicyEnum();

        if ($trustMarkStatusEndpointUsagePolicyEnum === TrustMarkStatusEndpointUsagePolicyEnum::Required) {
            return true;
        }

        if (
            $trustMarkStatusEndpointUsagePolicyEnum ===
            TrustMarkStatusEndpointUsagePolicyEnum::RequiredForNonExpiringTrustMarksOnly
        ) {
            return $trustMark->getExpirationTime() === null;
        }

        if (
            $trustMarkStatusEndpointUsagePolicyEnum ===
            TrustMarkStatusEndpointUsagePolicyEnum::RequiredIfEndpointProvided
        ) {
            return $trustMarkIssuerEntityConfiguration->getFederationTrustMarkStatusEndpoint() !== null;
        }

        if (
            $trustMarkStatusEndpointUsagePolicyEnum ===
            TrustMarkStatusEndpointUsagePolicyEnum::RequiredIfEndpointProvidedForNonExpiringTrustMarksOnly
        ) {
            return $trustMark->getExpirationTime() === null &&
            $trustMarkIssuerEntityConfiguration->getFederationTrustMarkStatusEndpoint() !== null;
        }

        return false;
    }


    /**
     * @param non-empty-string[] $additionallyValidStatues Array of additional statuses that are considered valid
     * in addition to those defined by the OpenID Federation specification.
     * @return \SimpleSAML\OpenID\Federation\TrustMarkStatusResponse The response with a status which is valid.
     * @throws \SimpleSAML\OpenID\Exceptions\JwsException
     * @throws \SimpleSAML\OpenID\Exceptions\TrustMarkException
     * @throws \SimpleSAML\OpenID\Exceptions\InvalidValueException
     * @throws \SimpleSAML\OpenID\Exceptions\TrustMarkStatusException
     */
    public function validateUsingTrustMarkStatusEndpoint(
        TrustMark $trustMark,
        EntityStatement $trustMarkIssuerEntityConfiguration,
        array $additionallyValidStatues = [],
    ): TrustMarkStatusResponse {
        $this->logger?->debug('Validating Trust Mark using Trust Mark Status Endpoint.');

        // The subject too, since the issuer can have made a statement about another Entity, with that one's keys.
        if (
            $trustMarkIssuerEntityConfiguration->getIssuer() !== $trustMark->getIssuer() ||
            $trustMarkIssuerEntityConfiguration->getSubject() !== $trustMark->getIssuer()
        ) {
            throw new TrustMarkException(sprintf(
                'Trust Mark is issued by %s, which can not be asked for its status with a statement of %s about %s.',
                ValueFormatter::format($trustMark->getIssuer()),
                ValueFormatter::format($trustMarkIssuerEntityConfiguration->getIssuer()),
                ValueFormatter::format($trustMarkIssuerEntityConfiguration->getSubject()),
            ));
        }

        try {
            $trustMarkStatusResponse = $this->trustMarkStatusResponseFetcher->fromFederationTrustMarkStatusEndpoint(
                $trustMark,
                $trustMarkIssuerEntityConfiguration,
            );
        } catch (Throwable $throwable) {
            $message = 'Error fetching Trust Mark Status from Trust Mark Status Endpoint';
            $this->logger?->error($message, [
                'error' => $throwable->getMessage(),
            ]);

            throw new TrustMarkException($message, $throwable->getCode(), $throwable);
        }

        $this->validateTrustMarkStatusResponse(
            $trustMarkStatusResponse,
            $trustMark,
            $trustMarkIssuerEntityConfiguration,
        );

        $this->logger?->debug(
            'Successfully fetched Trust Mark Status from Trust Mark Status Endpoint.',
            ['trustMarkStatus' => $trustMarkStatusResponse->getStatus()],
        );

        $trustMarkStatusEnum = TrustMarkStatusEnum::tryFrom($trustMarkStatusResponse->getStatus());

        if ($trustMarkStatusEnum instanceof TrustMarkStatusEnum) {
            $this->logger?->debug(
                'Trust Mark Status is one of the specified statuses, checking validity.',
                ['trustMarkStatusEnum' => $trustMarkStatusEnum],
            );

            if ($trustMarkStatusEnum->isValid()) {
                $this->logger?->debug('Trust Mark Status is valid.');
                return $trustMarkStatusResponse;
            }

            throw new TrustMarkStatusException(
                sprintf('Trust Mark Status is not valid. Reason: %s', $trustMarkStatusEnum->value),
            );
        }

        if ($additionallyValidStatues === []) {
            throw new TrustMarkStatusException(
                sprintf(
                    'Trust Mark Status %s is not valid.',
                    ValueFormatter::format($trustMarkStatusResponse->getStatus()),
                ),
            );
        }

        $this->logger?->debug(
            'Trust Mark Status is not one of the specified statuses, checking validity based on user-defined statuses.',
            ['additionallyValidStatues' => $additionallyValidStatues],
        );

        if (in_array($trustMarkStatusResponse->getStatus(), $additionallyValidStatues, true)) {
            $this->logger?->debug(
                'Trust Mark Status is valid based on user-defined statuses.',
                [
                    'trustMarkStatus' => $trustMarkStatusResponse->getStatus(),
                    'additionallyValidStatues' => $additionallyValidStatues,
                ],
            );
            return $trustMarkStatusResponse;
        }

        throw new TrustMarkStatusException(
            sprintf(
                'Trust Mark Status %s is not valid.',
                ValueFormatter::format($trustMarkStatusResponse->getStatus()),
            ),
        );
    }


    /**
     * OpenID Federation 1.0 section 8.4.2: the response is signed by the Trust Mark Issuer, and names the Trust Mark it
     * is about. So it is not enough that it comes from the URL of the endpoint.
     *
     * @throws \SimpleSAML\OpenID\Exceptions\TrustMarkStatusException
     */
    protected function validateTrustMarkStatusResponse(
        TrustMarkStatusResponse $trustMarkStatusResponse,
        TrustMark $trustMark,
        EntityStatement $trustMarkIssuerEntityConfiguration,
    ): void {
        try {
            $trustMarkStatusResponse->verifyWithKeySet($trustMarkIssuerEntityConfiguration->getJwks()->getValue());

            if ($trustMarkStatusResponse->getIssuer() !== $trustMarkIssuerEntityConfiguration->getIssuer()) {
                throw new TrustMarkStatusException(sprintf(
                    'it is issued by %s, not by %s',
                    ValueFormatter::format($trustMarkStatusResponse->getIssuer()),
                    ValueFormatter::format($trustMarkIssuerEntityConfiguration->getIssuer()),
                ));
            }

            if ($trustMarkStatusResponse->getTrustMark() !== $trustMark->getToken()) {
                throw new TrustMarkStatusException('it is about another Trust Mark');
            }
        } catch (Throwable $throwable) {
            $message = sprintf(
                'Trust Mark Status response is not valid: %s.',
                rtrim(ValueFormatter::formatMessage($throwable), '.'),
            );
            $this->logger?->error($message);

            throw new TrustMarkStatusException($message, (int)$throwable->getCode(), $throwable);
        }
    }
}
