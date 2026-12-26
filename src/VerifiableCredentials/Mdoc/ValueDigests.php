<?php

declare(strict_types=1);

namespace SimpleSAML\OpenID\VerifiableCredentials\Mdoc;

use SimpleSAML\OpenID\Cbor\Values\ByteString;
use SimpleSAML\OpenID\Cbor\Values\CborValueInterface;
use SimpleSAML\OpenID\Cbor\Values\MapEntry;
use SimpleSAML\OpenID\Cbor\Values\MapValue;
use SimpleSAML\OpenID\Exceptions\CborException;
use SimpleSAML\OpenID\Exceptions\MdocException;

/**
 * The digests of all data elements the issuer signed, by namespace and digest ID. An mdoc which was received may
 * have fewer data elements than there are digests, never one without a digest.
 *
 * @see \SimpleSAML\Test\OpenID\VerifiableCredentials\Mdoc\ValueDigestsTest
 */
class ValueDigests
{
    /**
     * @param \SimpleSAML\OpenID\Cbor\Values\MapValue $nameSpaces Of each namespace, a map from digest IDs to digests.
     * @throws \SimpleSAML\OpenID\Exceptions\MdocException
     */
    protected function __construct(
        protected readonly DigestAlgorithmEnum $digestAlgorithm,
        protected readonly MapValue $nameSpaces,
    ) {
        if (count($nameSpaces) === 0) {
            throw new MdocException('The mdoc has no digests.');
        }

        foreach ($nameSpaces->getEntries() as $nameSpace) {
            $digests = $nameSpace->getValue();

            if (!is_string($nameSpace->getKey()) || $nameSpace->getKey() === '') {
                throw new MdocException('The digests of the mdoc have a namespace without a name.');
            }

            if (!$digests instanceof MapValue || count($digests) === 0) {
                throw new MdocException('The digests of an mdoc namespace are not a map with at least one of them.');
            }

            foreach ($digests->getEntries() as $digest) {
                $this->enforceDigest($digest);
            }
        }
    }


    /**
     * @throws \SimpleSAML\OpenID\Exceptions\MdocException
     */
    public static function fromIssuerNameSpaces(
        DigestAlgorithmEnum $digestAlgorithm,
        IssuerNameSpace ...$issuerNameSpaces,
    ): self {
        $entries = array_map(
            static fn(IssuerNameSpace $issuerNameSpace): MapEntry => new MapEntry(
                $issuerNameSpace->getName(),
                new MapValue(...array_map(
                    static fn(IssuerSignedItem $item): MapEntry => new MapEntry(
                        $item->getDigestId(),
                        new ByteString($item->getDigest($digestAlgorithm)),
                    ),
                    $issuerNameSpace->getItems(),
                )),
            ),
            array_values($issuerNameSpaces),
        );

        try {
            $nameSpaces = new MapValue(...$entries);
        } catch (CborException $cborException) {
            throw new MdocException(
                'The digests are for a namespace more than once.',
                (int)$cborException->getCode(),
                $cborException,
            );
        }

        return new self($digestAlgorithm, $nameSpaces);
    }


    /**
     * @throws \SimpleSAML\OpenID\Exceptions\MdocException
     */
    public static function fromCborValue(DigestAlgorithmEnum $digestAlgorithm, ?CborValueInterface $value): self
    {
        if (!$value instanceof MapValue) {
            throw new MdocException('The digests of the mdoc are missing, or are not a map.');
        }

        return new self($digestAlgorithm, $value);
    }


    public function getDigestAlgorithm(): DigestAlgorithmEnum
    {
        return $this->digestAlgorithm;
    }


    /**
     * The digest under the ID in the namespace, as octets; null when there is none.
     */
    public function getDigest(string $nameSpace, int $digestId): ?string
    {
        $digests = $this->nameSpaces->get($nameSpace);
        $digest = $digests instanceof MapValue ? $digests->get($digestId) : null;

        return $digest instanceof ByteString ? $digest->getValue() : null;
    }


    /**
     * Whether the item is one of those the issuer signed in the namespace: the digest under its ID is its own.
     */
    public function hasItem(string $nameSpace, IssuerSignedItem $item): bool
    {
        $digest = $this->getDigest($nameSpace, $item->getDigestId());

        return is_string($digest) && hash_equals($digest, $item->getDigest($this->digestAlgorithm));
    }


    public function toCborValue(): MapValue
    {
        return $this->nameSpaces;
    }


    /**
     * @throws \SimpleSAML\OpenID\Exceptions\MdocException
     */
    protected function enforceDigest(MapEntry $digest): void
    {
        $digestId = $digest->getKey();
        $octets = $digest->getValue();

        if (!is_int($digestId) || $digestId < 0 || $digestId > IssuerSignedItem::MAX_DIGEST_ID) {
            throw new MdocException(sprintf(
                'The mdoc has a digest under an ID which is not from 0 to %d.',
                IssuerSignedItem::MAX_DIGEST_ID,
            ));
        }

        if (!$octets instanceof ByteString || strlen($octets->getValue()) !== $this->digestAlgorithm->getOctets()) {
            throw new MdocException(
                sprintf('The mdoc has a digest which is not one of %s.', $this->digestAlgorithm->value),
            );
        }
    }
}
