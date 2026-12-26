<?php

declare(strict_types=1);

namespace SimpleSAML\OpenID\VerifiableCredentials\Mdoc;

use SimpleSAML\OpenID\Cbor\Values\ByteString;
use SimpleSAML\OpenID\Cbor\Values\CborValueInterface;
use SimpleSAML\OpenID\Cbor\Values\EmbeddedCbor;
use SimpleSAML\OpenID\Cbor\Values\IntegerValue;
use SimpleSAML\OpenID\Cbor\Values\MapEntry;
use SimpleSAML\OpenID\Cbor\Values\MapValue;
use SimpleSAML\OpenID\Cbor\Values\TextString;
use SimpleSAML\OpenID\Exceptions\CborException;
use SimpleSAML\OpenID\Exceptions\MdocException;

/**
 * One data element of an mdoc: its identifier and value, with a random value that keeps the element from being
 * guessed from its digest, and the ID the mobile security object has that digest under.
 *
 * The digest covers the octets the item is encoded in, so one that was received keeps those it came in.
 *
 * @see \SimpleSAML\Test\OpenID\VerifiableCredentials\Mdoc\IssuerSignedItemTest
 */
class IssuerSignedItem
{
    /**
     * The highest digest ID taken. A reader may well keep the ID in a signed integer of 32 bits.
     */
    public const MAX_DIGEST_ID = 0x7fffffff;

    /**
     * The shortest random value taken, in octets. With less of it, a value there are few of, such as a date, could be
     * found from its digest by trying them all. Other implementations have the same minimum.
     */
    public const MIN_RANDOM_OCTETS = 16;

    protected const KEY_DIGEST_ID = 'digestID';

    protected const KEY_RANDOM = 'random';

    protected const KEY_ELEMENT_IDENTIFIER = 'elementIdentifier';

    protected const KEY_ELEMENT_VALUE = 'elementValue';


    /**
     * @throws \SimpleSAML\OpenID\Exceptions\MdocException
     */
    protected function __construct(
        protected readonly int $digestId,
        protected readonly string $random,
        protected readonly string $elementIdentifier,
        protected readonly CborValueInterface $elementValue,
        protected readonly EmbeddedCbor $embeddedCbor,
    ) {
        if ($digestId < 0 || $digestId > self::MAX_DIGEST_ID) {
            throw new MdocException(
                sprintf('The digest ID of an mdoc data element is not from 0 to %d.', self::MAX_DIGEST_ID),
            );
        }

        if (strlen($random) < self::MIN_RANDOM_OCTETS) {
            throw new MdocException(sprintf(
                'The random value of an mdoc data element is shorter than %d octets.',
                self::MIN_RANDOM_OCTETS,
            ));
        }

        if ($elementIdentifier === '') {
            throw new MdocException('The identifier of an mdoc data element is empty.');
        }
    }


    /**
     * A new item, in its deterministic encoding.
     *
     * @param string $random Octets nobody can guess, at least MIN_RANDOM_OCTETS of them, used for this item alone.
     * @throws \SimpleSAML\OpenID\Exceptions\MdocException
     */
    public static function fromData(
        int $digestId,
        string $random,
        string $elementIdentifier,
        CborValueInterface $elementValue,
    ): self {
        try {
            $embeddedCbor = EmbeddedCbor::fromValue(new MapValue(
                new MapEntry(self::KEY_DIGEST_ID, new IntegerValue($digestId)),
                new MapEntry(self::KEY_RANDOM, new ByteString($random)),
                new MapEntry(self::KEY_ELEMENT_IDENTIFIER, new TextString($elementIdentifier)),
                new MapEntry(self::KEY_ELEMENT_VALUE, $elementValue),
            ));
        } catch (CborException $cborException) {
            throw new MdocException(
                'Unable to encode an mdoc data element: ' . $cborException->getMessage(),
                (int)$cborException->getCode(),
                $cborException,
            );
        }

        return new self($digestId, $random, $elementIdentifier, $elementValue, $embeddedCbor);
    }


    /**
     * An item as it was received. Members of it this library does not know are ignored, but the digest covers them.
     *
     * @throws \SimpleSAML\OpenID\Exceptions\MdocException
     */
    public static function fromCborValue(CborValueInterface $value): self
    {
        $item = $value instanceof EmbeddedCbor ? $value->getValue() : null;

        if (!$value instanceof EmbeddedCbor || !$item instanceof MapValue) {
            throw new MdocException('An mdoc data element is not a map embedded in a byte string.');
        }

        $digestId = $item->get(self::KEY_DIGEST_ID);
        $random = $item->get(self::KEY_RANDOM);
        $elementIdentifier = $item->get(self::KEY_ELEMENT_IDENTIFIER);
        $elementValue = $item->get(self::KEY_ELEMENT_VALUE);

        if (
            !$digestId instanceof IntegerValue ||
            !$random instanceof ByteString ||
            !$elementIdentifier instanceof TextString ||
            is_null($elementValue)
        ) {
            throw new MdocException('An mdoc data element lacks a member, or has one of another type.');
        }

        return new self(
            $digestId->getValue(),
            $random->getValue(),
            $elementIdentifier->getValue(),
            $elementValue,
            $value,
        );
    }


    public function getDigestId(): int
    {
        return $this->digestId;
    }


    public function getRandom(): string
    {
        return $this->random;
    }


    public function getElementIdentifier(): string
    {
        return $this->elementIdentifier;
    }


    public function getElementValue(): CborValueInterface
    {
        return $this->elementValue;
    }


    /**
     * The digest of the item, over the tag and the byte string it is embedded in as well.
     */
    public function getDigest(DigestAlgorithmEnum $digestAlgorithm): string
    {
        return $digestAlgorithm->digest($this->embeddedCbor->toCbor());
    }


    public function toCborValue(): EmbeddedCbor
    {
        return $this->embeddedCbor;
    }
}
