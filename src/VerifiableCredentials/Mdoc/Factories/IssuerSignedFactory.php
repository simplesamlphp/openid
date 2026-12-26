<?php

declare(strict_types=1);

namespace SimpleSAML\OpenID\VerifiableCredentials\Mdoc\Factories;

use SimpleSAML\OpenID\Cbor\Values\EmbeddedCbor;
use SimpleSAML\OpenID\Cbor\Values\MapValue;
use SimpleSAML\OpenID\Cose\CoseKey;
use SimpleSAML\OpenID\Cose\Factories\CoseKeyFactory;
use SimpleSAML\OpenID\Cose\Factories\CoseSign1Factory;
use SimpleSAML\OpenID\Exceptions\CoseException;
use SimpleSAML\OpenID\Exceptions\MdocException;
use SimpleSAML\OpenID\Exceptions\X509Exception;
use SimpleSAML\OpenID\Helpers;
use SimpleSAML\OpenID\Jwk\JwkDecorator;
use SimpleSAML\OpenID\VerifiableCredentials\Mdoc\DigestAlgorithmEnum;
use SimpleSAML\OpenID\VerifiableCredentials\Mdoc\IssuerNameSpace;
use SimpleSAML\OpenID\VerifiableCredentials\Mdoc\IssuerSigned;
use SimpleSAML\OpenID\VerifiableCredentials\Mdoc\IssuerSignedItem;
use SimpleSAML\OpenID\VerifiableCredentials\Mdoc\MobileSecurityObject;
use SimpleSAML\OpenID\VerifiableCredentials\Mdoc\ValidityInfo;
use SimpleSAML\OpenID\VerifiableCredentials\Mdoc\ValueDigests;
use SimpleSAML\OpenID\X509\CertificateChain;

/**
 * Issues mdoc credentials.
 *
 * @see \SimpleSAML\Test\OpenID\VerifiableCredentials\Mdoc\Factories\IssuerSignedFactoryTest
 */
class IssuerSignedFactory
{
    /**
     * The length of the random value of a data element.
     */
    protected const RANDOM_OCTETS = 32;


    public function __construct(
        protected readonly CoseSign1Factory $coseSign1Factory,
        protected readonly CoseKeyFactory $coseKeyFactory,
        protected readonly Helpers $helpers,
    ) {
    }


    /**
     * Signs the data elements for the device key. Each call uses new random values and new digest IDs, drawn at random
     * so that they do not say which data elements there are.
     *
     * @param \SimpleSAML\OpenID\Jwk\JwkDecorator $signingKey The private key of the signer.
     * @param \SimpleSAML\OpenID\X509\CertificateChain $x5chain The certificate of that key, and any between it and the
     * trust anchor, which itself is left out. No certificate in it may be self-signed. Whether it is one an issuer of
     * the document type may use is not checked.
     * @param \SimpleSAML\OpenID\Cbor\Values\MapValue $dataElements A map from the namespaces to maps from element
     * identifiers to values, none of them empty.
     * @param \SimpleSAML\OpenID\Cose\CoseKey $deviceKey The key of the device the mdoc is for, from
     * CoseKeyFactory::fromHolderJwk(), which refuses the keys that are refused here too. Only its public key goes into
     * the mdoc, not what it is restricted to.
     * @param \SimpleSAML\OpenID\VerifiableCredentials\Mdoc\ValidityInfo $validityInfo Within the validity period of
     * the signer's certificate.
     * @throws \SimpleSAML\OpenID\Exceptions\MdocException
     */
    public function fromData(
        #[\SensitiveParameter]
        JwkDecorator $signingKey,
        CertificateChain $x5chain,
        string $docType,
        MapValue $dataElements,
        CoseKey $deviceKey,
        ValidityInfo $validityInfo,
        DigestAlgorithmEnum $digestAlgorithm = DigestAlgorithmEnum::Sha256,
    ): IssuerSigned {
        if (!$deviceKey->getCurve()->hasTwoCoordinates()) {
            throw new MdocException(
                sprintf('A %s key is not accepted as a device key.', $deviceKey->getCurve()->value),
            );
        }

        try {
            $this->enforceCertificates($signingKey, $x5chain);
            $validityInfo->enforceWithin($x5chain->getLeaf());

            $issuerNameSpaces = $this->buildNameSpaces($dataElements);
            $mobileSecurityObject = new MobileSecurityObject(
                $docType,
                ValueDigests::fromIssuerNameSpaces($digestAlgorithm, ...$issuerNameSpaces),
                new CoseKey($deviceKey->getCurve(), $deviceKey->getX(), $deviceKey->getY()),
                $validityInfo,
            );

            $issuerAuth = $this->coseSign1Factory->sign(
                EmbeddedCbor::fromValue($mobileSecurityObject->toCborValue())->toCbor(),
                $signingKey,
                $x5chain,
                // An mdoc has the certificate in the unprotected header, and implementations write no "x5t" with it.
                hasX5t: false,
            );
        } catch (CoseException | X509Exception $exception) {
            throw new MdocException(
                'Unable to sign an mdoc: ' . $exception->getMessage(),
                (int)$exception->getCode(),
                $exception,
            );
        }

        return new IssuerSigned($this->helpers, $issuerAuth, $mobileSecurityObject, ...$issuerNameSpaces);
    }


    /**
     * @throws \SimpleSAML\OpenID\Exceptions\MdocException
     * @throws \SimpleSAML\OpenID\Exceptions\CoseException
     * @throws \SimpleSAML\OpenID\Exceptions\X509Exception
     */
    protected function enforceCertificates(
        #[\SensitiveParameter]
        JwkDecorator $signingKey,
        CertificateChain $x5chain,
    ): void {
        $certificateKey = $this->coseKeyFactory->fromPublicJwk($x5chain->getLeaf()->getPublicKeyJwk());

        if (!$this->coseKeyFactory->fromPrivateJwk($signingKey->jwk()->all())->hasSameKeyMaterialAs($certificateKey)) {
            throw new MdocException('The first certificate for the mdoc is not one of the signing key.');
        }

        foreach ($x5chain->getCertificates() as $certificate) {
            if ($certificate->isSelfSigned()) {
                throw new MdocException('A self-signed certificate is not put in an mdoc.');
            }
        }
    }


    /**
     * @return non-empty-list<\SimpleSAML\OpenID\VerifiableCredentials\Mdoc\IssuerNameSpace>
     * @throws \SimpleSAML\OpenID\Exceptions\MdocException
     */
    protected function buildNameSpaces(MapValue $dataElements): array
    {
        $issuerNameSpaces = [];

        foreach ($dataElements->getEntries() as $nameSpace) {
            $elements = $nameSpace->getValue();

            if (!is_string($nameSpace->getKey()) || !$elements instanceof MapValue) {
                throw new MdocException('A namespace for the mdoc is not a name with a map of data elements.');
            }

            $issuerNameSpaces[] = new IssuerNameSpace($nameSpace->getKey(), ...$this->buildItems($elements));
        }

        if ($issuerNameSpaces === []) {
            throw new MdocException('There are no data elements for the mdoc.');
        }

        return $issuerNameSpaces;
    }


    /**
     * @return list<\SimpleSAML\OpenID\VerifiableCredentials\Mdoc\IssuerSignedItem>
     * @throws \SimpleSAML\OpenID\Exceptions\MdocException
     */
    protected function buildItems(MapValue $elements): array
    {
        $items = [];

        foreach ($elements->getEntries() as $element) {
            if (!is_string($element->getKey())) {
                throw new MdocException('The identifier of a data element for the mdoc is not text.');
            }

            do {
                $digestId = $this->drawDigestId();
            } while (array_key_exists($digestId, $items));

            $items[$digestId] = IssuerSignedItem::fromData(
                $digestId,
                random_bytes(self::RANDOM_OCTETS),
                $element->getKey(),
                $element->getValue(),
            );
        }

        return array_values($items);
    }


    protected function drawDigestId(): int
    {
        return random_int(0, IssuerSignedItem::MAX_DIGEST_ID);
    }
}
