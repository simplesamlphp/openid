<?php

declare(strict_types=1);

namespace SimpleSAML\OpenID\Federation\EntityCollection;

use InvalidArgumentException;
use SimpleSAML\OpenID\Codebooks\ClaimsEnum;
use SimpleSAML\OpenID\Exceptions\EntityDiscoveryException;
use SimpleSAML\OpenID\Helpers;

/**
 * @see \SimpleSAML\Test\OpenID\Federation\EntityCollection\EntityCollectionPaginatorTest
 */
class EntityCollectionPaginator
{
    public function __construct(
        protected readonly Helpers $helpers,
    ) {
    }


    /**
     * @param array<string, array<string, mixed>> $entities The list of entities
     * to be paginate, ordered (pre-sorted).
     * @param positive-int $limit Maximum number of entries to return
     * @param string|null  $from Opaque cursor (base64 encoded entity ID to start AFTER)
     * @return array{entities: array<string, array<string, mixed>>, next: ?string}
     * @throws \SimpleSAML\OpenID\Exceptions\EntityDiscoveryException If the cursor is not, or no longer, known.
     */
    public function paginate(array $entities, int $limit, ?string $from = null): array
    {
        // An identifier which is a number is one as a key too.
        $entityIds = array_map(strval(...), array_keys($entities));
        $offset = 0;

        // Clients send an empty cursor with their first request.
        if (!is_null($from) && $from !== '') {
            try {
                $index = array_search($this->helpers->base64Url()->decode($from), $entityIds, true);
            } catch (InvalidArgumentException) {
                $index = false;
            }

            // To start from the first page again would send who follows "next" round in circles.
            if ($index === false) {
                throw new EntityDiscoveryException('The page to start from is not known.');
            }

            $offset = $index + 1;
        }

        $pageItems = array_slice($entities, $offset, $limit, true);
        $next = null;

        if ($offset + $limit < count($entityIds)) {
            $lastIdInPage = array_key_last($pageItems);
            if ($lastIdInPage !== null) {
                $next = $this->helpers->base64Url()->encode((string)$lastIdInPage);
            }
        }

        return [
            ClaimsEnum::Entities->value => $pageItems,
            ClaimsEnum::Next->value => $next,
        ];
    }
}
