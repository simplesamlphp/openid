<?php

declare(strict_types=1);

namespace SimpleSAML\OpenID\Federation;

use SimpleSAML\OpenID\Codebooks\ClaimsEnum;
use SimpleSAML\OpenID\Federation\EntityCollection\EntityCollectionFilter;
use SimpleSAML\OpenID\Federation\EntityCollection\EntityCollectionPaginator;
use SimpleSAML\OpenID\Federation\EntityCollection\EntityCollectionSorter;

/**
 * @see \SimpleSAML\Test\OpenID\Federation\EntityCollectionTest
 */
class EntityCollection
{
    /**
     * @param array<string, array<string, mixed>> $entities  Keyed by entity ID,
     * value is JWT payload
     */
    public function __construct(
        protected readonly EntityCollectionFilter $entityCollectionFilter,
        protected readonly EntityCollectionSorter $entityCollectionSorter,
        protected readonly EntityCollectionPaginator $entityCollectionPaginator,
        protected array $entities,
        protected ?string $nextPageToken = null,
        protected ?int $lastUpdated = null,
    ) {
    }


    /**
     * @return array<string, array<string, mixed>>
     */
    public function getEntities(): array
    {
        return $this->entities;
    }


    public function getLastUpdated(): ?int
    {
        return $this->lastUpdated;
    }


    /**
     * @return array{
     *     entities: array<int, array<string, mixed>>,
     *     next?: string,
     *     last_updated?: int
     * }
     */
    public function toCollectionEndpointResponseArray(): array
    {
        $entities = [];
        foreach ($this->entities as $entityId => $payload) {
            $metadata = $payload[ClaimsEnum::Metadata->value] ?? [];
            if (!is_array($metadata)) {
                $metadata = [];
            }

            $entry = [
                // An identifier which is a number is one as a key too.
                ClaimsEnum::EntityId->value => (string)$entityId,
                ClaimsEnum::EntityTypes->value => array_keys($metadata),
            ];

            if ($metadata !== []) {
                $entry[ClaimsEnum::UiInfos->value] = $metadata;
            }

            if (isset($payload[ClaimsEnum::TrustMarks->value])) {
                $entry[ClaimsEnum::TrustMarks->value] = $payload[ClaimsEnum::TrustMarks->value];
            }

            $entities[] = $entry;
        }

        $data = [
            ClaimsEnum::Entities->value => $entities,
        ];

        if (!is_null($this->nextPageToken)) {
            $data[ClaimsEnum::Next->value] = $this->nextPageToken;
        }

        if (!is_null($this->lastUpdated)) {
            $data[ClaimsEnum::LastUpdated->value] = $this->lastUpdated;
        }

        return $data;
    }


    /**
     * Apply filters to the collection. Supported criteria keys:
     * - entity_type: array of entity types to include, or one of them
     * (e.g. ['openid_relying_party'])
     * - trust_mark_type: array of trust mark types to include, or one of them
     * (e.g. ['https://example.com/marks/approved']). The Trust Marks are not validated.
     * - query: string to search for in display_name, organization_name,
     * and entity_id (case-insensitive)
     *
     * @param array{
     *    entity_type?: string|string[],
     *    trust_mark_type?: string|string[],
     *    query?: string,
     *  } $criteria
     */
    public function filter(array $criteria): static
    {
        $this->entities = $this->entityCollectionFilter->filter($this->entities, $criteria);

        return $this;
    }


    /**
     * @param non-empty-array<int, non-empty-string[]> $claimPaths
     * @param 'asc'|'desc' $sortOrder
     */
    public function sort(array $claimPaths, string $sortOrder): static
    {
        $this->entities = $this->entityCollectionSorter->sort(
            $this->entities,
            $claimPaths,
            $sortOrder,
        );

        return $this;
    }


    /**
     * @param positive-int $limit Maximum number of entries to return
     * @param string|null $from Opaque cursor (base64 encoded entity ID to start AFTER)
     * @throws \SimpleSAML\OpenID\Exceptions\EntityDiscoveryException If the cursor is not, or no longer, known. A
     * federation_collection_endpoint has the error "page_not_found" for it.
     */
    public function paginate(int $limit, ?string $from = null): static
    {
        [
            'entities' => $this->entities,
            'next' => $this->nextPageToken,
            ] = $this->entityCollectionPaginator->paginate(
                $this->entities,
                $limit,
                $from,
            );

        return $this;
    }


    public function getNextPageToken(): ?string
    {
        return $this->nextPageToken;
    }
}
