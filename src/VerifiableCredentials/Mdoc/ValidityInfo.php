<?php

declare(strict_types=1);

namespace SimpleSAML\OpenID\VerifiableCredentials\Mdoc;

use DateTimeInterface;
use SimpleSAML\OpenID\Cbor\Values\CborValueInterface;
use SimpleSAML\OpenID\Cbor\Values\DateTimeValue;
use SimpleSAML\OpenID\Cbor\Values\MapEntry;
use SimpleSAML\OpenID\Cbor\Values\MapValue;
use SimpleSAML\OpenID\Exceptions\CborException;
use SimpleSAML\OpenID\Exceptions\MdocException;
use SimpleSAML\OpenID\X509\Certificate;

/**
 * When a mobile security object was signed, and from when until when it is valid. Each time is in UTC and whole
 * seconds; it is not valid before it was signed, and it ends after it starts.
 *
 * @see \SimpleSAML\Test\OpenID\VerifiableCredentials\Mdoc\ValidityInfoTest
 */
class ValidityInfo
{
    protected const KEY_SIGNED = 'signed';

    protected const KEY_VALID_FROM = 'validFrom';

    protected const KEY_VALID_UNTIL = 'validUntil';

    protected const KEY_EXPECTED_UPDATE = 'expectedUpdate';


    /**
     * @param ?\SimpleSAML\OpenID\Cbor\Values\DateTimeValue $expectedUpdate When the issuer expects to sign the data
     * again, if it says so.
     * @throws \SimpleSAML\OpenID\Exceptions\MdocException
     */
    public function __construct(
        protected readonly DateTimeValue $signed,
        protected readonly DateTimeValue $validFrom,
        protected readonly DateTimeValue $validUntil,
        protected readonly ?DateTimeValue $expectedUpdate = null,
    ) {
        foreach ([$signed, $validFrom, $validUntil, $expectedUpdate] as $dateTime) {
            if ($dateTime instanceof DateTimeValue && preg_match('/:[0-9]{2}Z\z/', $dateTime->getText()) !== 1) {
                throw new MdocException('A time of the mdoc validity is not in UTC and whole seconds.');
            }
        }

        if ($validFrom->getDateTime() < $signed->getDateTime()) {
            throw new MdocException('The mdoc is valid from before it was signed.');
        }

        if ($validUntil->getDateTime() <= $validFrom->getDateTime()) {
            throw new MdocException('The validity of the mdoc does not end after it starts.');
        }
    }


    /**
     * The times given, each with a fraction of a second cut off.
     *
     * @throws \SimpleSAML\OpenID\Exceptions\MdocException
     */
    public static function fromDateTimes(
        DateTimeInterface $signed,
        DateTimeInterface $validFrom,
        DateTimeInterface $validUntil,
        ?DateTimeInterface $expectedUpdate = null,
    ): self {
        try {
            return new self(
                DateTimeValue::fromDateTime($signed),
                DateTimeValue::fromDateTime($validFrom),
                DateTimeValue::fromDateTime($validUntil),
                $expectedUpdate instanceof DateTimeInterface ? DateTimeValue::fromDateTime($expectedUpdate) : null,
            );
        } catch (CborException $cborException) {
            throw new MdocException(
                'Unable to use a time for the mdoc validity: ' . $cborException->getMessage(),
                (int)$cborException->getCode(),
                $cborException,
            );
        }
    }


    /**
     * @throws \SimpleSAML\OpenID\Exceptions\MdocException
     */
    public static function fromCborValue(?CborValueInterface $value): self
    {
        if (!$value instanceof MapValue) {
            throw new MdocException('The validity of the mdoc is missing, or is not a map.');
        }

        $signed = $value->get(self::KEY_SIGNED);
        $validFrom = $value->get(self::KEY_VALID_FROM);
        $validUntil = $value->get(self::KEY_VALID_UNTIL);
        $expectedUpdate = $value->get(self::KEY_EXPECTED_UPDATE);

        if (
            !$signed instanceof DateTimeValue ||
            !$validFrom instanceof DateTimeValue ||
            !$validUntil instanceof DateTimeValue ||
            (!is_null($expectedUpdate) && !$expectedUpdate instanceof DateTimeValue)
        ) {
            throw new MdocException('The validity of the mdoc lacks a time, or has something else in its place.');
        }

        return new self($signed, $validFrom, $validUntil, $expectedUpdate);
    }


    public function getSigned(): DateTimeInterface
    {
        return $this->signed->getDateTime();
    }


    public function getValidFrom(): DateTimeInterface
    {
        return $this->validFrom->getDateTime();
    }


    public function getValidUntil(): DateTimeInterface
    {
        return $this->validUntil->getDateTime();
    }


    public function getExpectedUpdate(): ?DateTimeInterface
    {
        return $this->expectedUpdate?->getDateTime();
    }


    /**
     * Whether the moment lies within the validity, both ends included.
     */
    public function isValidAt(DateTimeInterface $dateTime): bool
    {
        return $this->getValidFrom() <= $dateTime && $dateTime <= $this->getValidUntil();
    }


    /**
     * Enforces that the certificate of the signer was valid when the object was signed, and is for as long as the
     * object is.
     *
     * @throws \SimpleSAML\OpenID\Exceptions\MdocException
     * @throws \SimpleSAML\OpenID\Exceptions\X509Exception
     */
    public function enforceWithin(Certificate $certificate): void
    {
        if (!$certificate->isValidAt($this->getSigned()->getTimestamp())) {
            throw new MdocException('The mdoc was signed outside the validity period of its certificate.');
        }

        if (!$certificate->isValidAt($this->getValidUntil()->getTimestamp())) {
            throw new MdocException('The mdoc is valid for longer than its certificate.');
        }
    }


    public function toCborValue(): MapValue
    {
        $entries = [
            new MapEntry(self::KEY_SIGNED, $this->signed),
            new MapEntry(self::KEY_VALID_FROM, $this->validFrom),
            new MapEntry(self::KEY_VALID_UNTIL, $this->validUntil),
        ];

        if ($this->expectedUpdate instanceof DateTimeValue) {
            $entries[] = new MapEntry(self::KEY_EXPECTED_UPDATE, $this->expectedUpdate);
        }

        return new MapValue(...$entries);
    }
}
