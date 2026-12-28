<?php

declare(strict_types=1);

namespace SimpleSAML\OpenID\Federation\Claims;

use JsonSerializable;
use SimpleSAML\OpenID\Codebooks\ClaimsEnum;
use SimpleSAML\OpenID\Codebooks\EntityTypesEnum;
use SimpleSAML\OpenID\Exceptions\InvalidValueException;
use stdClass;

/**
 * The "constraints" claim of a Subordinate Statement: OpenID Federation 1.0 section 6.2. It applies to the subject of
 * the statement and to every Entity subordinate to it (section 3.1.3). A constraint parameter which that section does
 * not define is not kept: "If they are not understood, they MUST be ignored."
 *
 * @see \SimpleSAML\Test\OpenID\Federation\Claims\ConstraintsClaimValueTest
 */
class ConstraintsClaimValue implements JsonSerializable
{
    /**
     * The allowed types as keys. Every type of the subject of a Trust Chain is looked up here, and how many there are
     * of either is up to other parties.
     *
     * @var array<array-key,int>
     */
    protected readonly array $allowedEntityTypePositions;


    /**
     * @param ?int $maxPathLength Null if not constrained.
     * @param ?list<non-empty-string> $allowedEntityTypes Null if any Entity Type is allowed. With an empty array, only
     * "federation_entity" is.
     * @throws \SimpleSAML\OpenID\Exceptions\InvalidValueException
     */
    public function __construct(
        protected readonly ?int $maxPathLength = null,
        protected readonly ?NamingConstraintsClaimValue $namingConstraints = null,
        protected readonly ?array $allowedEntityTypes = null,
    ) {
        // Section 6.2.1: "The max_path_length constraint MUST have a value greater than or equal to zero."
        if (is_int($this->maxPathLength) && $this->maxPathLength < 0) {
            throw new InvalidValueException('The max_path_length constraint is lower than zero.');
        }

        // Section 6.2.3: "The federation_entity Entity Type Identifier [...] is always allowed and MUST NOT be
        // included in the constraint."
        $this->allowedEntityTypePositions = array_flip($this->allowedEntityTypes ?? []);

        if (isset($this->allowedEntityTypePositions[EntityTypesEnum::FederationEntity->value])) {
            throw new InvalidValueException('The allowed_entity_types constraint includes federation_entity.');
        }
    }


    public function getMaxPathLength(): ?int
    {
        return $this->maxPathLength;
    }


    public function getNamingConstraints(): ?NamingConstraintsClaimValue
    {
        return $this->namingConstraints;
    }


    /**
     * @return ?list<non-empty-string>
     */
    public function getAllowedEntityTypes(): ?array
    {
        return $this->allowedEntityTypes;
    }


    /**
     * @param int $numberOfIntermediates Intermediate Entities between the Entity setting the constraint and the Trust
     * Chain subject.
     */
    public function allowsPathLength(int $numberOfIntermediates): bool
    {
        return is_null($this->maxPathLength) || $numberOfIntermediates <= $this->maxPathLength;
    }


    public function allowsEntityIdentifier(string $entityIdentifier): bool
    {
        return is_null($this->namingConstraints) || $this->namingConstraints->isSatisfiedBy($entityIdentifier);
    }


    /**
     * @param \SimpleSAML\OpenID\Codebooks\EntityTypesEnum|string $entityType The identifier, if there is no case.
     */
    public function allowsEntityType(EntityTypesEnum|string $entityType): bool
    {
        $entityTypeId = is_string($entityType) ? $entityType : $entityType->value;

        return is_null($this->allowedEntityTypes) ||
        $entityTypeId === EntityTypesEnum::FederationEntity->value ||
        isset($this->allowedEntityTypePositions[$entityTypeId]);
    }


    /**
     * An object, since one without any constraint would be written as a JSON array otherwise.
     */
    public function jsonSerialize(): stdClass
    {
        $data = [];

        if (!is_null($this->maxPathLength)) {
            $data[ClaimsEnum::MaxPathLength->value] = $this->maxPathLength;
        }

        if (!is_null($this->namingConstraints)) {
            $data[ClaimsEnum::NamingConstraints->value] = $this->namingConstraints;
        }

        if (!is_null($this->allowedEntityTypes)) {
            $data[ClaimsEnum::AllowedEntityTypes->value] = $this->allowedEntityTypes;
        }

        return (object)$data;
    }
}
