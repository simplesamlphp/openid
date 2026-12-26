<?php

declare(strict_types=1);

namespace SimpleSAML\OpenID\VerifiableCredentials\Mdoc;

use SimpleSAML\OpenID\Cbor\Decoder;
use SimpleSAML\OpenID\Cbor\DecodingBudget;
use SimpleSAML\OpenID\Cbor\Values\ArrayValue;
use SimpleSAML\OpenID\Cbor\Values\CborValueInterface;
use SimpleSAML\OpenID\Cbor\Values\EmbeddedCbor;
use SimpleSAML\OpenID\Cbor\Values\MapValue;
use SimpleSAML\OpenID\Cbor\Values\TextString;
use SimpleSAML\OpenID\Cose\Factories\CoseKeyFactory;
use SimpleSAML\OpenID\Cose\Factories\CoseSign1Factory;
use SimpleSAML\OpenID\Exceptions\CborException;
use SimpleSAML\OpenID\Exceptions\CoseException;
use SimpleSAML\OpenID\Exceptions\MdocException;
use SimpleSAML\OpenID\Helpers;
use Throwable;

/**
 * Reads the issuer signed part of an mdoc, within the limits of the CBOR decoder. Its signature and its digests are
 * not checked here, see IssuerSignedIntegrityVerifier.
 *
 * Refused, beyond what is not an "IssuerSigned" at all: a namespace with a data element or a digest ID twice, or with
 * none; a data element with a random value too short to hide it; a mobile security object of another version than 1.0,
 * without a device key, or with one CoseKeyFactory does not read. Members this library does not know are ignored, such
 * as the "status" of a mobile security object, which says where to look up whether the mdoc was revoked.
 *
 * @see \SimpleSAML\Test\OpenID\VerifiableCredentials\Mdoc\IssuerSignedParserTest
 */
class IssuerSignedParser
{
    public function __construct(
        protected readonly Decoder $cborDecoder,
        protected readonly CoseSign1Factory $coseSign1Factory,
        protected readonly CoseKeyFactory $coseKeyFactory,
        protected readonly Helpers $helpers,
    ) {
    }


    /**
     * A credential in the form OpenID4VCI 1.0 Appendix A.2.4 has it in.
     *
     * @throws \SimpleSAML\OpenID\Exceptions\MdocException
     */
    public function fromBase64Url(string $credential): IssuerSigned
    {
        try {
            // The octets it decodes to, held to the limit before any work is done on them.
            $this->cborDecoder->newBudget()->spendBytes(intdiv(strlen($credential) * 3, 4));
            $bytes = $this->helpers->base64Url()->decode($credential);
        } catch (CborException $cborException) {
            throw new MdocException(
                'The mdoc is not the CBOR it has to be: ' . $cborException->getMessage(),
                (int)$cborException->getCode(),
                $cborException,
            );
        } catch (Throwable) {
            $bytes = null;
        }

        // The one spelling of the octets: without padding, and with no bits after the last octet.
        if (is_null($bytes) || $this->helpers->base64Url()->encode($bytes) !== $credential) {
            throw new MdocException('The mdoc is not in base64url without padding.');
        }

        return $this->fromCbor($bytes);
    }


    /**
     * @throws \SimpleSAML\OpenID\Exceptions\MdocException
     */
    public function fromCbor(string $bytes): IssuerSigned
    {
        // One for the message and what is encoded in it, so that the limits hold for all of it together.
        $budget = $this->cborDecoder->newBudget();
        $issuerSigned = $this->decode($bytes, $budget);
        $issuerAuth = $issuerSigned instanceof MapValue ? $issuerSigned->get(IssuerSigned::KEY_ISSUER_AUTH) : null;

        if (!$issuerSigned instanceof MapValue || is_null($issuerAuth)) {
            throw new MdocException('The mdoc is not a map with an "issuerAuth".');
        }

        try {
            $coseSign1 = $this->coseSign1Factory->fromCborValue($issuerAuth, $budget);
        } catch (CoseException $coseException) {
            throw new MdocException(
                'The "issuerAuth" of the mdoc is not usable: ' . $coseException->getMessage(),
                (int)$coseException->getCode(),
                $coseException,
            );
        }

        return new IssuerSigned(
            $this->helpers,
            $coseSign1,
            $this->parseMobileSecurityObject($this->decode($coseSign1->getPayload(), $budget)),
            ...$this->parseNameSpaces($issuerSigned->get(IssuerSigned::KEY_NAME_SPACES)),
        );
    }


    /**
     * @throws \SimpleSAML\OpenID\Exceptions\MdocException
     */
    protected function decode(string $bytes, DecodingBudget $budget): CborValueInterface
    {
        try {
            return $this->cborDecoder->decode($bytes, $budget);
        } catch (CborException $cborException) {
            throw new MdocException(
                'The mdoc is not the CBOR it has to be: ' . $cborException->getMessage(),
                (int)$cborException->getCode(),
                $cborException,
            );
        }
    }


    /**
     * @return list<\SimpleSAML\OpenID\VerifiableCredentials\Mdoc\IssuerNameSpace>
     * @throws \SimpleSAML\OpenID\Exceptions\MdocException
     */
    protected function parseNameSpaces(?CborValueInterface $value): array
    {
        if (is_null($value)) {
            return [];
        }

        if (!$value instanceof MapValue || count($value) === 0) {
            throw new MdocException('The namespaces of the mdoc are not a map with at least one of them.');
        }

        $nameSpaces = [];

        foreach ($value->getEntries() as $entry) {
            $items = $entry->getValue();

            if (!is_string($entry->getKey()) || !$items instanceof ArrayValue) {
                throw new MdocException('A namespace of the mdoc is not a name with an array of data elements.');
            }

            $nameSpaces[] = new IssuerNameSpace(
                $entry->getKey(),
                ...array_map(IssuerSignedItem::fromCborValue(...), $items->getValues()),
            );
        }

        return $nameSpaces;
    }


    /**
     * @throws \SimpleSAML\OpenID\Exceptions\MdocException
     */
    protected function parseMobileSecurityObject(CborValueInterface $payload): MobileSecurityObject
    {
        $value = $payload instanceof EmbeddedCbor ? $payload->getValue() : null;

        if (!$value instanceof MapValue) {
            throw new MdocException('The mobile security object of the mdoc is not a map embedded in a byte string.');
        }

        if ($this->getText($value, MobileSecurityObject::KEY_VERSION) !== MobileSecurityObject::VERSION) {
            throw new MdocException('The mobile security object of the mdoc is not of version 1.0.');
        }

        $digestAlgorithm = DigestAlgorithmEnum::tryFrom(
            $this->getText($value, MobileSecurityObject::KEY_DIGEST_ALGORITHM),
        ) ?? throw new MdocException('The digest algorithm of the mdoc is not supported.');

        $deviceKeyInfo = $value->get(MobileSecurityObject::KEY_DEVICE_KEY_INFO);
        $deviceKey = $deviceKeyInfo instanceof MapValue ?
        $deviceKeyInfo->get(MobileSecurityObject::KEY_DEVICE_KEY) :
        null;

        if (is_null($deviceKey)) {
            throw new MdocException('The mobile security object of the mdoc has no device key.');
        }

        try {
            $coseKey = $this->coseKeyFactory->fromCborValue($deviceKey);
        } catch (CoseException $coseException) {
            throw new MdocException(
                'The device key of the mdoc is not usable: ' . $coseException->getMessage(),
                (int)$coseException->getCode(),
                $coseException,
            );
        }

        return new MobileSecurityObject(
            $this->getText($value, MobileSecurityObject::KEY_DOC_TYPE),
            ValueDigests::fromCborValue($digestAlgorithm, $value->get(MobileSecurityObject::KEY_VALUE_DIGESTS)),
            $coseKey,
            ValidityInfo::fromCborValue($value->get(MobileSecurityObject::KEY_VALIDITY_INFO)),
        );
    }


    /**
     * @throws \SimpleSAML\OpenID\Exceptions\MdocException
     */
    protected function getText(MapValue $value, string $key): string
    {
        $text = $value->get($key);

        if (!$text instanceof TextString) {
            throw new MdocException(sprintf('The mobile security object of the mdoc has no "%s" in text.', $key));
        }

        return $text->getValue();
    }
}
