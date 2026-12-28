<?php

declare(strict_types=1);

namespace SimpleSAML\OpenID\Federation;

use SimpleSAML\OpenID\Codebooks\EntityTypesEnum;
use SimpleSAML\OpenID\Codebooks\MetadataPolicyOperatorsEnum;
use SimpleSAML\OpenID\Exceptions\MetadataPolicyException;
use SimpleSAML\OpenID\Helpers;
use SimpleSAML\OpenID\Utils\JsonValue;
use SimpleSAML\OpenID\Utils\ValueFormatter;

/**
 * @see \SimpleSAML\Test\OpenID\Federation\MetadataPolicyResolverTest
 */
class MetadataPolicyResolver
{
    public function __construct(
        protected readonly Helpers $helpers,
    ) {
    }


    /**
     * @param array<mixed> $metadataPolicies
     * @return array<string,array<string,array<string,mixed>>>
     * @throws \SimpleSAML\OpenID\Exceptions\MetadataPolicyException
     */
    public function ensureFormat(array $metadataPolicies): array
    {
        foreach ($metadataPolicies as $entityType => $metadataPolicyEntityType) {
            if (!is_string($entityType)) {
                throw new MetadataPolicyException('Invalid metadata policy format (entity type key).');
            }

            if (!is_array($metadataPolicyEntityType)) {
                throw new MetadataPolicyException('Invalid metadata policy format (entity type value).');
            }

            foreach ($metadataPolicyEntityType as $parameter => $metadataPolicyParameter) {
                if (!is_string($parameter)) {
                    throw new MetadataPolicyException('Invalid metadata policy format (parameter key).');
                }

                if (!is_array($metadataPolicyParameter)) {
                    throw new MetadataPolicyException('Invalid metadata policy format (parameter value).');
                }

                $operators = array_keys($metadataPolicyParameter);
                foreach ($operators as $operator) {
                    if (!is_string($operator)) {
                        throw new MetadataPolicyException('Invalid metadata policy format (operator key).');
                    }
                }
            }
        }

        /** @var array<string,array<string,array<string,mixed>>> $metadataPolicies */
        return $metadataPolicies;
    }


    /**
     * OpenID Federation 1.0 section 3.1.3 has a statement which lists a critical operator that is not understood be
     * invalid, and the Trust Chain with it, whether a policy uses the operator or not. None is understood here: the
     * standard operators are, but section 3.2 doesn't let them be listed.
     *
     * To support an operator, override this method, and for() to do what the operator says. An operator of yours which
     * is still in a policy you give to for() of this class is refused there if it is critical.
     *
     * @param string[] $criticalMetadataPolicyOperators
     * @throws \SimpleSAML\OpenID\Exceptions\MetadataPolicyException
     */
    public function ensureSupportedCriticalOperators(array $criticalMetadataPolicyOperators): void
    {
        if ($criticalMetadataPolicyOperators !== []) {
            throw new MetadataPolicyException(
                'Unsupported critical metadata policy operator(s) encountered: ' .
                ValueFormatter::format(array_values(array_unique($criticalMetadataPolicyOperators))),
            );
        }
    }


    /**
     * @param \SimpleSAML\OpenID\Codebooks\EntityTypesEnum|string $entityType The identifier, if there is no case.
     * @param array<array<string,array<string,array<string,mixed>>>> $metadataPolicies
     * @param string[] $criticalMetadataPolicyOperators
     * @return array<string,array<string,mixed>>
     * @throws \SimpleSAML\OpenID\Exceptions\MetadataPolicyException
     * @throws \SimpleSAML\OpenID\Exceptions\OpenIdException
     */
    public function for(
        EntityTypesEnum|string $entityType,
        array $metadataPolicies,
        array $criticalMetadataPolicyOperators = [],
    ): array {
        $entityTypeId = is_string($entityType) ? $entityType : $entityType->value;

        /** @var array<string,array<string,mixed>> $currentPolicy */
        $currentPolicy = [];

        $this->ensureSupportedCriticalOperators($criticalMetadataPolicyOperators);
        $supportedOperators = array_flip(MetadataPolicyOperatorsEnum::values());

        foreach ($metadataPolicies as $metadataPolicy) {
            if (!array_key_exists($entityTypeId, $metadataPolicy)) {
                continue;
            }

            /** @phpstan-ignore booleanNot.alwaysFalse (Let's check for validity here.) */
            if (!is_array($nextPolicy = $metadataPolicy[$entityTypeId])) {
                continue;
            }

            // Go over each metadata parameter and resolve the policy.
            foreach ($nextPolicy as $nextPolicyParameter => $nextPolicyParameterOperations) {
                // The method above may know this operator, but nothing here does what it says.
                $unsupportedCriticalOperators = array_intersect(
                    array_keys(array_diff_key($nextPolicyParameterOperations, $supportedOperators)),
                    $criticalMetadataPolicyOperators,
                );

                if ($unsupportedCriticalOperators !== []) {
                    throw new MetadataPolicyException(
                        'Critical metadata policy operator(s) which can not be applied encountered: ' .
                        ValueFormatter::format(array_values($unsupportedCriticalOperators)),
                    );
                }

                // An operator which is not understood, and not critical, MUST be ignored (section 6.1.3.2), so it takes
                // no part in what the operators next to it can be combined with either.
                $nextPolicyParameterOperations = array_intersect_key(
                    $nextPolicyParameterOperations,
                    $supportedOperators,
                );

                MetadataPolicyOperatorsEnum::validateGeneralParameterOperationRules($nextPolicyParameterOperations);
                MetadataPolicyOperatorsEnum::validateSpecificParameterOperationRules($nextPolicyParameterOperations);

                // Check special merging rules, if any. If everything is ok, set it as is / merge with current policy.
                $nextPolicyParameterOperatorKeys = array_keys($nextPolicyParameterOperations);
                foreach (MetadataPolicyOperatorsEnum::cases() as $metadataPolicyOperatorEnum) {
                    if (!in_array($metadataPolicyOperatorEnum->value, $nextPolicyParameterOperatorKeys, true)) {
                        continue;
                    }

                    $operatorValue = $nextPolicyParameterOperations[$metadataPolicyOperatorEnum->value];

                    // If it doesn't exist, we can simply set it as is.
                    if (
                        (!isset($currentPolicy[$nextPolicyParameter])) ||
                        (!is_array($currentPolicy[$nextPolicyParameter])) ||
                        (!array_key_exists($metadataPolicyOperatorEnum->value, $currentPolicy[$nextPolicyParameter]))
                    ) {
                        $this->helpers->arr()->setNestedValue(
                            $currentPolicy,
                            $operatorValue,
                            $nextPolicyParameter,
                            $metadataPolicyOperatorEnum->value,
                        );

                        // It exists, so we have to check special cases for merging.
                    } elseif (
                        $metadataPolicyOperatorEnum === MetadataPolicyOperatorsEnum::Value ||
                        $metadataPolicyOperatorEnum === MetadataPolicyOperatorsEnum::Default
                    ) {
                        // These must have the same value in different policies.
                        if (
                            !JsonValue::isSame(
                                $currentPolicy[$nextPolicyParameter][$metadataPolicyOperatorEnum->value],
                                $operatorValue,
                            )
                        ) {
                            // The values are different, we have to throw.
                            throw new MetadataPolicyException(
                                sprintf(
                                    'Different operator values encountered for operator %s: %s !== %s.',
                                    $metadataPolicyOperatorEnum->value,
                                    ValueFormatter::format(
                                        $currentPolicy[$nextPolicyParameter][$metadataPolicyOperatorEnum->value],
                                    ),
                                    ValueFormatter::format($operatorValue),
                                ),
                            );
                        }

                        // Values are the same, so it's ok. We can continue.
                    } elseif (
                        $metadataPolicyOperatorEnum === MetadataPolicyOperatorsEnum::Add ||
                        $metadataPolicyOperatorEnum === MetadataPolicyOperatorsEnum::SupersetOf
                    ) {
                        // We merge with existing values.
                    /** @var array<mixed> $operatorValue */
                    /** @var array<mixed> $existingValue */
                        $existingValue = $currentPolicy[$nextPolicyParameter][$metadataPolicyOperatorEnum->value];

                        $currentPolicy[$nextPolicyParameter][$metadataPolicyOperatorEnum->value] =
                        JsonValue::unique(array_merge($operatorValue, $existingValue));
                    } elseif (
                        $metadataPolicyOperatorEnum === MetadataPolicyOperatorsEnum::OneOf
                    ) {
                        // The result of merging the values of two operators is the intersection of the
                        // operator values.
                        /** @var array<mixed> $operatorValue */
                        /** @var array<mixed> $existingValue */
                        $existingValue = $currentPolicy[$nextPolicyParameter][$metadataPolicyOperatorEnum->value];

                        $intersection = JsonValue::intersect($operatorValue, $existingValue);

                        if ($intersection === []) {
                            throw new MetadataPolicyException(
                                sprintf(
                                    'Empty intersection encountered for operator %s: %s | %s.',
                                    $metadataPolicyOperatorEnum->value,
                                    ValueFormatter::format(
                                        $currentPolicy[$nextPolicyParameter][$metadataPolicyOperatorEnum->value],
                                    ),
                                    ValueFormatter::format($operatorValue),
                                ),
                            );
                        }

                        // We have values in intersection, so set it as new operator value.
                        $currentPolicy[$nextPolicyParameter][$metadataPolicyOperatorEnum->value] =
                        $intersection;
                    } elseif (
                        $metadataPolicyOperatorEnum === MetadataPolicyOperatorsEnum::SubsetOf
                    ) {
                        // The result of merging the values of two operators is the intersection of the
                        // operator values.
                        /** @var array<mixed> $operatorValue */
                        /** @var array<mixed> $existingValue */
                        $existingValue = $currentPolicy[$nextPolicyParameter][$metadataPolicyOperatorEnum->value];

                        // Set it as new operator value, even if its empty.
                        $currentPolicy[$nextPolicyParameter][$metadataPolicyOperatorEnum->value] =
                        JsonValue::intersect($operatorValue, $existingValue);
                    } else {
                        // This is operator essential. The result of merging the values of two operators is the logical
                        // disjunction (OR) of the operator values, so what a Superior made essential stays so.
                        $currentPolicy[$nextPolicyParameter][$metadataPolicyOperatorEnum->value] =
                        $currentPolicy[$nextPolicyParameter][$metadataPolicyOperatorEnum->value] || $operatorValue;
                    }
                }

                // Check if the merged policy of the parameter is in a valid state.
                /** @var array<string,array<string,mixed>> $currentPolicy */
                $currentPolicyParameterOperations = $currentPolicy[$nextPolicyParameter] ?? [];
                MetadataPolicyOperatorsEnum::validateGeneralParameterOperationRules($currentPolicyParameterOperations);
                MetadataPolicyOperatorsEnum::validateSpecificParameterOperationRules($currentPolicyParameterOperations);
            }
        }

        return $currentPolicy;
    }
}
