<?php

declare(strict_types=1);

namespace SimpleSAML\OpenID\VerifiableCredentials\Mdoc;

use SimpleSAML\OpenID\Cbor\Values\ArrayValue;
use SimpleSAML\OpenID\Cbor\Values\EmbeddedCbor;
use SimpleSAML\OpenID\Cbor\Values\MapEntry;
use SimpleSAML\OpenID\Cbor\Values\MapValue;
use SimpleSAML\OpenID\Cose\CoseSign1;
use SimpleSAML\OpenID\Exceptions\MdocException;
use SimpleSAML\OpenID\Helpers;

/**
 * The part of an mdoc its issuer signs, "IssuerSigned", which is what an issuer gives a wallet as the credential:
 * the data elements by namespace, and the signed mobile security object with their digests.
 *
 * Factories\IssuerSignedFactory issues one, and IssuerSignedParser reads one. What a parsed one says is only a claim
 * until IssuerSignedIntegrityVerifier::verify() accepts it, and until its signer is known to be trusted, which that
 * does not say.
 *
 * @see \SimpleSAML\Test\OpenID\VerifiableCredentials\Mdoc\IssuerSignedTest
 */
class IssuerSigned
{
    public const KEY_NAME_SPACES = 'nameSpaces';

    public const KEY_ISSUER_AUTH = 'issuerAuth';


    /**
     * @var list<\SimpleSAML\OpenID\VerifiableCredentials\Mdoc\IssuerNameSpace>
     */
    protected readonly array $issuerNameSpaces;


    /**
     * For the factory and the parser: nothing here checks that the mobile security object is the one in the payload
     * of the COSE_Sign1.
     *
     * @throws \SimpleSAML\OpenID\Exceptions\MdocException When a namespace is there twice.
     */
    public function __construct(
        protected readonly Helpers $helpers,
        protected readonly CoseSign1 $issuerAuth,
        protected readonly MobileSecurityObject $mobileSecurityObject,
        IssuerNameSpace ...$issuerNameSpaces,
    ) {
        $names = array_map(static fn(IssuerNameSpace $nameSpace): string => $nameSpace->getName(), $issuerNameSpaces);

        if (count(array_unique($names)) !== count($names)) {
            throw new MdocException('The mdoc has a namespace more than once.');
        }

        $this->issuerNameSpaces = array_values($issuerNameSpaces);
    }


    public function getDocType(): string
    {
        return $this->mobileSecurityObject->getDocType();
    }


    /**
     * The signed message, whose payload is the mobile security object.
     */
    public function getIssuerAuth(): CoseSign1
    {
        return $this->issuerAuth;
    }


    public function getMobileSecurityObject(): MobileSecurityObject
    {
        return $this->mobileSecurityObject;
    }


    /**
     * None when it came without data elements.
     *
     * @return list<\SimpleSAML\OpenID\VerifiableCredentials\Mdoc\IssuerNameSpace>
     */
    public function getIssuerNameSpaces(): array
    {
        return $this->issuerNameSpaces;
    }


    /**
     * The values of the data elements: a map from the namespaces to maps from element identifiers to values, the
     * form Factories\IssuerSignedFactory takes them in and ClaimsPathPointerResolver::forMdoc() looks in.
     */
    public function getDataElements(): MapValue
    {
        return new MapValue(...array_map(
            static fn(IssuerNameSpace $issuerNameSpace): MapEntry => new MapEntry(
                $issuerNameSpace->getName(),
                new MapValue(...array_map(
                    static fn(IssuerSignedItem $item): MapEntry => new MapEntry(
                        $item->getElementIdentifier(),
                        $item->getElementValue(),
                    ),
                    $issuerNameSpace->getItems(),
                )),
            ),
            $this->issuerNameSpaces,
        ));
    }


    public function toCborValue(): MapValue
    {
        $entries = [new MapEntry(self::KEY_ISSUER_AUTH, $this->issuerAuth->toCborValue())];

        if ($this->issuerNameSpaces !== []) {
            $entries[] = new MapEntry(self::KEY_NAME_SPACES, new MapValue(...array_map(
                static fn(IssuerNameSpace $issuerNameSpace): MapEntry => new MapEntry(
                    $issuerNameSpace->getName(),
                    new ArrayValue(...array_map(
                        static fn(IssuerSignedItem $item): EmbeddedCbor => $item->toCborValue(),
                        $issuerNameSpace->getItems(),
                    )),
                ),
                $this->issuerNameSpaces,
            )));
        }

        return new MapValue(...$entries);
    }


    /**
     * The credential in the form OpenID4VCI 1.0 Appendix A.2.4 has it in: base64url, without padding, of its CBOR.
     */
    public function toBase64Url(): string
    {
        return $this->helpers->base64Url()->encode($this->toCborValue()->toCbor());
    }
}
