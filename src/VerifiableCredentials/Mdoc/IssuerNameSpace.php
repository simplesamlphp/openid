<?php

declare(strict_types=1);

namespace SimpleSAML\OpenID\VerifiableCredentials\Mdoc;

use SimpleSAML\OpenID\Exceptions\MdocException;

/**
 * The data elements of one namespace of an mdoc: at least one of them, no identifier twice, and no digest ID twice.
 *
 * @see \SimpleSAML\Test\OpenID\VerifiableCredentials\Mdoc\IssuerNameSpaceTest
 */
class IssuerNameSpace
{
    /**
     * @var non-empty-list<\SimpleSAML\OpenID\VerifiableCredentials\Mdoc\IssuerSignedItem>
     */
    protected readonly array $items;


    /**
     * @throws \SimpleSAML\OpenID\Exceptions\MdocException
     */
    public function __construct(
        protected readonly string $name,
        IssuerSignedItem ...$items,
    ) {
        if ($name === '' || !mb_check_encoding($name, 'UTF-8')) {
            throw new MdocException('The name of an mdoc namespace is empty, or is not UTF-8.');
        }

        if ($items === []) {
            throw new MdocException('An mdoc namespace has no data elements.');
        }

        $elementIdentifiers = [];
        $digestIds = [];

        foreach ($items as $item) {
            $elementIdentifiers[$item->getElementIdentifier()] = true;
            $digestIds[$item->getDigestId()] = true;
        }

        if (count($elementIdentifiers) !== count($items)) {
            throw new MdocException('An mdoc namespace has a data element more than once.');
        }

        if (count($digestIds) !== count($items)) {
            throw new MdocException('Two data elements of an mdoc namespace have one digest ID.');
        }

        $this->items = array_values($items);
    }


    public function getName(): string
    {
        return $this->name;
    }


    /**
     * @return non-empty-list<\SimpleSAML\OpenID\VerifiableCredentials\Mdoc\IssuerSignedItem>
     */
    public function getItems(): array
    {
        return $this->items;
    }
}
