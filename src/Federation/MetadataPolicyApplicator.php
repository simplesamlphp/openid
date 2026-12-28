<?php

declare(strict_types=1);

namespace SimpleSAML\OpenID\Federation;

use SimpleSAML\OpenID\Codebooks\ClaimsEnum;
use SimpleSAML\OpenID\Codebooks\MetadataPolicyOperatorsEnum;
use SimpleSAML\OpenID\Exceptions\MetadataPolicyException;
use SimpleSAML\OpenID\Helpers;
use SimpleSAML\OpenID\Utils\JsonValue;
use SimpleSAML\OpenID\Utils\ValueFormatter;

/**
 * @see \SimpleSAML\Test\OpenID\Federation\MetadataPolicyApplicatorTest
 */
class MetadataPolicyApplicator
{
    public function __construct(
        protected readonly Helpers $helpers,
    ) {
    }


    /**
     * @param array<string,array<string,mixed>> $resolvedMetadataPolicy Resolved (validated) metadata policy.
     * @param array<string,mixed> $metadata
     * @return array<string,mixed> Metadata with applied policies.
     * @throws \SimpleSAML\OpenID\Exceptions\MetadataPolicyException
     * @throws \SimpleSAML\OpenID\Exceptions\OpenIdException
     */
    public function for(
        array $resolvedMetadataPolicy,
        array $metadata,
    ): array {
        foreach ($resolvedMetadataPolicy as $policyParameterName => $policyOperations) {
            // The value which is checked is the one which is returned, also if no operator changes it.
            $value = $metadata[$policyParameterName] ?? null;
            if ($policyParameterName === ClaimsEnum::Scope->value && is_string($value)) {
                $metadata[$policyParameterName] = trim((string)preg_replace('/ {2,}/', ' ', $value), ' ');
            }

            foreach (MetadataPolicyOperatorsEnum::cases() as $metadataPolicyOperatorEnum) {
                if (!array_key_exists($metadataPolicyOperatorEnum->value, $policyOperations)) {
                    continue;
                }

                $operatorValue = $policyOperations[$metadataPolicyOperatorEnum->value];
                /** @var array<string,mixed> $metadata */
                $metadataParameterValueBeforePolicy = $this->resolveParameterValueBeforePolicy(
                    $metadata,
                    $policyParameterName,
                );

                if ($metadataPolicyOperatorEnum === MetadataPolicyOperatorsEnum::Value) {
                    // The metadata parameter MUST be assigned the value of the operator. When the value of the operator
                    // is null, the metadata parameter MUST be removed.
                    if (is_null($operatorValue)) {
                        unset($metadata[$policyParameterName]);
                        continue;
                    }

                    $this->helpers->arr()->setNestedValue(
                        $metadata,
                        $this->resolveParameterValueAfterPolicy(
                            $operatorValue,
                            $policyParameterName,
                        ),
                        $policyParameterName,
                    );
                } elseif ($metadataPolicyOperatorEnum === MetadataPolicyOperatorsEnum::Add) {
                    // The value or values of this operator MUST be added to the metadata parameter. Values that are
                    // already present in the metadata parameter MUST NOT be added another time. If the metadata
                    // parameter is absent, it MUST be initialized with the value of this operator.
                    if (!isset($metadata[$policyParameterName])) {
                        // But one which the operator 'value' has just removed stays so.
                        if (array_key_exists(MetadataPolicyOperatorsEnum::Value->value, $policyOperations)) {
                            continue;
                        }

                        $metadata[$policyParameterName] = $this->resolveParameterValueAfterPolicy(
                            $operatorValue,
                            $policyParameterName,
                        );
                        continue;
                    }

                    $metadataPolicyOperatorEnum->validateMetadataParameterValueType(
                        $metadataParameterValueBeforePolicy,
                        $policyParameterName,
                    );

                    /** @var array<mixed> $metadataParameterValueBeforePolicy */
                    /** @var array<mixed> $operatorValue */
                    $metadata[$policyParameterName] = $this->resolveParameterValueAfterPolicy(
                        JsonValue::unique(array_merge($metadataParameterValueBeforePolicy, $operatorValue)),
                        $policyParameterName,
                    );
                } elseif ($metadataPolicyOperatorEnum === MetadataPolicyOperatorsEnum::Default) {
                    $metadata[$policyParameterName] ??= $this->resolveParameterValueAfterPolicy(
                        $operatorValue,
                        $policyParameterName,
                    );
                } elseif ($metadataPolicyOperatorEnum === MetadataPolicyOperatorsEnum::OneOf) {
                    // If the metadata parameter is present, its value MUST be one of those listed in the operator
                    // value.
                    if (!isset($metadata[$policyParameterName])) {
                        continue;
                    }

                    $metadataPolicyOperatorEnum->validateMetadataParameterValueType(
                        $metadataParameterValueBeforePolicy,
                        $policyParameterName,
                    );

                    /** @var array<mixed> $operatorValue Set bc of phpstan */
                    if (!JsonValue::isIn($metadataParameterValueBeforePolicy, $operatorValue)) {
                        throw new MetadataPolicyException(
                            sprintf(
                                'Metadata parameter %s, value %s is not one of %s.',
                                ValueFormatter::format($policyParameterName),
                                ValueFormatter::format($metadataParameterValueBeforePolicy),
                                ValueFormatter::format($operatorValue),
                            ),
                        );
                    }
                } elseif ($metadataPolicyOperatorEnum === MetadataPolicyOperatorsEnum::SubsetOf) {
                    // Action: If the metadata parameter is present, it is assigned the intersection between the values
                    // of the operator and the metadata parameter. Note that the resulting intersection may thus be an
                    // empty array []. Also note that subset_of is a potential value modifier in addition to it being
                    // a value check.
                    if (!isset($metadata[$policyParameterName])) {
                        continue;
                    }

                    $metadataPolicyOperatorEnum->validateMetadataParameterValueType(
                        $metadataParameterValueBeforePolicy,
                        $policyParameterName,
                    );

                    /** @var array<mixed> $metadataParameterValueBeforePolicy */
                    /** @var array<mixed> $operatorValue */
                    $metadata[$policyParameterName] = $this->resolveParameterValueAfterPolicy(
                        JsonValue::intersect($metadataParameterValueBeforePolicy, $operatorValue),
                        $policyParameterName,
                    );
                } elseif ($metadataPolicyOperatorEnum === MetadataPolicyOperatorsEnum::SupersetOf) {
                    // If the metadata parameter is present, its values MUST contain those specified in the operator
                    // value. By mathematically defining supersets, equality is included.
                    if (!isset($metadata[$policyParameterName])) {
                        continue;
                    }

                    $metadataPolicyOperatorEnum->validateMetadataParameterValueType(
                        $metadataParameterValueBeforePolicy,
                        $policyParameterName,
                    );

                    /** @var array<mixed> $operatorValue  Set bc of phpstan */
                    if (
                        !$metadataPolicyOperatorEnum->isValueSupersetOf(
                            $metadataParameterValueBeforePolicy,
                            $operatorValue,
                        )
                    ) {
                        throw new MetadataPolicyException(
                            sprintf(
                                'Parameter %s, operator %s, value %s is not superset of %s.',
                                ValueFormatter::format($policyParameterName),
                                $metadataPolicyOperatorEnum->value,
                                ValueFormatter::format($metadataParameterValueBeforePolicy),
                                ValueFormatter::format($operatorValue),
                            ),
                        );
                    }
                } else {
                    // This is operator 'essential'
                    // If the value of this operator is true, then the metadata parameter MUST be present. If false,
                    // the metadata parameter is voluntary and may be absent. If the essential operator is omitted,
                    // this is equivalent to including it with a value of false.
                    if (!$operatorValue) {
                        continue;
                    }

                    if (!isset($metadata[$policyParameterName])) {
                        throw new MetadataPolicyException(
                            sprintf(
                                'Parameter %s is marked as essential by policy, but not present in metadata.',
                                ValueFormatter::format($policyParameterName),
                            ),
                        );
                    }
                }
            }
        }

        /** @var array<string,mixed> $metadata */
        return $metadata;
    }


    /**
     * @param array<string,mixed> $metadata
     */
    protected function resolveParameterValueBeforePolicy(array $metadata, string $parameter): mixed
    {
        $value = $metadata[$parameter] ?? null;

        // Special case for the 'scope' parameter, which needs to be converted to array before policy application.
        if (($parameter === ClaimsEnum::Scope->value) && is_string($value)) {
            return array_values(array_filter(explode(' ', $value), static fn(string $scope): bool => $scope !== ''));
        }

        return $value;
    }


    /**
     * @throws \SimpleSAML\OpenID\Exceptions\MetadataPolicyException
     */
    protected function resolveParameterValueAfterPolicy(mixed $value, string $parameter): mixed
    {
        if ($parameter !== ClaimsEnum::Scope->value) {
            return $value;
        }

        // Special case for the 'scope' parameter, which needs to be converted to string after policy application.
        // An empty list becomes an empty string. Without the parameter there would be no limit to the scope any more.
        $scopes = is_string($value) ? explode(' ', $value) : $value;
        $scopeTokens = [];

        foreach (is_array($scopes) && array_is_list($scopes) ? $scopes : [$scopes] as $scope) {
            // RFC 6749 section 3.3: scope-token = 1*( %x21 / %x23-5B / %x5D-7E )
            if (!is_string($scope) || preg_match('/^[\x21\x23-\x5B\x5D-\x7E]+$/D', $scope) !== 1) {
                throw new MetadataPolicyException(
                    sprintf('Metadata parameter scope can not have the value %s.', ValueFormatter::format($scope)),
                );
            }

            $scopeTokens[] = $scope;
        }

        return implode(' ', $scopeTokens);
    }
}
