<?php

declare(strict_types=1);

namespace SimpleSAML\OpenID\VerifiableCredentials\Mdoc;

use DateTimeInterface;
use SimpleSAML\OpenID\Cose\CoseSign1Verifier;
use SimpleSAML\OpenID\Cose\Factories\CoseKeyFactory;
use SimpleSAML\OpenID\Cose\HeaderParameterEnum;
use SimpleSAML\OpenID\Exceptions\CoseException;
use SimpleSAML\OpenID\Exceptions\MdocException;
use SimpleSAML\OpenID\Exceptions\X509Exception;
use SimpleSAML\OpenID\X509\Factories\CertificateFactory;

/**
 * Checks that the issuer signed part of an mdoc is whole and belongs together, and nothing else: it is for an issuer
 * to check what it is about to give out, not for deciding whether to accept an mdoc from someone. The signature is
 * checked with the key of the certificate the mdoc brings itself, so anyone can make one that passes.
 *
 * Not checked, and not known when this returns: whether the certificate is one of an issuer to be trusted, and for the
 * document type; whether the certificate or the mdoc was revoked; whether whoever presents the mdoc has the device key.
 *
 * @see \SimpleSAML\Test\OpenID\VerifiableCredentials\Mdoc\IssuerSignedIntegrityVerifierTest
 */
class IssuerSignedIntegrityVerifier
{
    public function __construct(
        protected readonly IssuerSignedParser $issuerSignedParser,
        protected readonly CoseSign1Verifier $coseSign1Verifier,
        protected readonly CoseKeyFactory $coseKeyFactory,
        protected readonly CertificateFactory $certificateFactory,
    ) {
    }


    /**
     * Returns when all of these hold, and throws otherwise:
     * - the signature verifies with the key of the first certificate in the "x5chain" header parameter;
     * - every data element is one the mobile security object has the digest of;
     * - the certificate is valid at the time of signing, and until the mdoc stops being valid;
     * - the mdoc is valid at the given moment.
     * They are checked on what IssuerSignedParser reads from the encoded mdoc, and not on the objects given here, which
     * nothing keeps from saying something else than what was signed.
     *
     * @throws \SimpleSAML\OpenID\Exceptions\MdocException
     */
    public function verify(IssuerSigned $issuerSigned, DateTimeInterface $dateTime): void
    {
        $issuerSigned = $this->issuerSignedParser->fromCbor($issuerSigned->toCborValue()->toCbor());
        $issuerAuth = $issuerSigned->getIssuerAuth();
        $mobileSecurityObject = $issuerSigned->getMobileSecurityObject();

        try {
            $x5chain = $issuerAuth->getX5chain() ??
            throw new MdocException('The mdoc does not bring the certificate of its signer.');
            $certificate = $this->certificateFactory->fromDer($x5chain[0]);

            $this->coseSign1Verifier->verify(
                $issuerAuth,
                $this->coseKeyFactory->fromPublicJwk($certificate->getPublicKeyJwk()),
                processedLabels: [HeaderParameterEnum::X5chain->value],
            );

            $mobileSecurityObject->getValidityInfo()->enforceWithin($certificate);
        } catch (CoseException | X509Exception $exception) {
            throw new MdocException(
                'Unable to verify the mdoc with its certificate: ' . $exception->getMessage(),
                (int)$exception->getCode(),
                $exception,
            );
        }

        foreach ($issuerSigned->getIssuerNameSpaces() as $issuerNameSpace) {
            foreach ($issuerNameSpace->getItems() as $item) {
                if (!$mobileSecurityObject->getValueDigests()->hasItem($issuerNameSpace->getName(), $item)) {
                    throw new MdocException('The mdoc has a data element its issuer did not sign.');
                }
            }
        }

        if (!$mobileSecurityObject->getValidityInfo()->isValidAt($dateTime)) {
            throw new MdocException('The mdoc is not valid at the given time.');
        }
    }
}
