<?php

declare(strict_types=1);

namespace SimpleSAML\OpenID\VerifiableCredentials\Mdoc;

use SimpleSAML\OpenID\Cbor\Values\MapEntry;
use SimpleSAML\OpenID\Cbor\Values\MapValue;
use SimpleSAML\OpenID\Cbor\Values\TextString;
use SimpleSAML\OpenID\Cose\CoseKey;
use SimpleSAML\OpenID\Exceptions\CborException;
use SimpleSAML\OpenID\Exceptions\MdocException;

/**
 * What the issuer of an mdoc signs, the mobile security object (MSO): the document type, the digests of the data
 * elements, the key of the device the mdoc is for, and the validity.
 *
 * @see \SimpleSAML\Test\OpenID\VerifiableCredentials\Mdoc\MobileSecurityObjectTest
 */
class MobileSecurityObject
{
    /**
     * The one version there is a reader for here.
     */
    public const VERSION = '1.0';

    public const KEY_VERSION = 'version';

    public const KEY_DIGEST_ALGORITHM = 'digestAlgorithm';

    public const KEY_VALUE_DIGESTS = 'valueDigests';

    public const KEY_DEVICE_KEY_INFO = 'deviceKeyInfo';

    public const KEY_DEVICE_KEY = 'deviceKey';

    public const KEY_DOC_TYPE = 'docType';

    public const KEY_VALIDITY_INFO = 'validityInfo';


    /**
     * @throws \SimpleSAML\OpenID\Exceptions\MdocException
     */
    public function __construct(
        protected readonly string $docType,
        protected readonly ValueDigests $valueDigests,
        protected readonly CoseKey $deviceKey,
        protected readonly ValidityInfo $validityInfo,
    ) {
        if ($docType === '') {
            throw new MdocException('The document type of the mdoc is empty.');
        }
    }


    public function getDocType(): string
    {
        return $this->docType;
    }


    public function getValueDigests(): ValueDigests
    {
        return $this->valueDigests;
    }


    /**
     * The public key of the device, which proves with the private one that the mdoc was issued to it.
     */
    public function getDeviceKey(): CoseKey
    {
        return $this->deviceKey;
    }


    public function getValidityInfo(): ValidityInfo
    {
        return $this->validityInfo;
    }


    /**
     * The object encoded anew. For one that was received, the octets which are signed are in the payload of the
     * COSE_Sign1, and may well be others.
     *
     * @throws \SimpleSAML\OpenID\Exceptions\MdocException
     */
    public function toCborValue(): MapValue
    {
        try {
            $docType = new TextString($this->docType);
        } catch (CborException $cborException) {
            throw new MdocException(
                'The document type of the mdoc is not UTF-8.',
                (int)$cborException->getCode(),
                $cborException,
            );
        }

        return new MapValue(
            new MapEntry(self::KEY_VERSION, new TextString(self::VERSION)),
            new MapEntry(
                self::KEY_DIGEST_ALGORITHM,
                new TextString($this->valueDigests->getDigestAlgorithm()->value),
            ),
            new MapEntry(self::KEY_VALUE_DIGESTS, $this->valueDigests->toCborValue()),
            new MapEntry(
                self::KEY_DEVICE_KEY_INFO,
                new MapValue(new MapEntry(self::KEY_DEVICE_KEY, $this->deviceKey->toCborValue())),
            ),
            new MapEntry(self::KEY_DOC_TYPE, $docType),
            new MapEntry(self::KEY_VALIDITY_INFO, $this->validityInfo->toCborValue()),
        );
    }
}
