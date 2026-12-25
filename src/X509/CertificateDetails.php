<?php

declare(strict_types=1);

namespace SimpleSAML\OpenID\X509;

use Closure;
use SimpleSAML\OpenID\Exceptions\X509Exception;
use SpomkyLabs\Pki\ASN1\Type\BaseString;
use SpomkyLabs\Pki\ASN1\Type\Primitive\Integer;
use SpomkyLabs\Pki\X501\ASN1\Name;
use SpomkyLabs\Pki\X509\Certificate\Certificate as PkiCertificate;
use SpomkyLabs\Pki\X509\Certificate\Extension\DistributionPoint\DistributionPoint;
use SpomkyLabs\Pki\X509\GeneralName\GeneralName;
use SpomkyLabs\Pki\X509\GeneralName\GeneralNames;
use SpomkyLabs\Pki\X509\GeneralName\RFC822Name;
use SpomkyLabs\Pki\X509\GeneralName\UniformResourceIdentifier;
use Throwable;

/**
 * The parts of a certificate that profiles set rules for, such as the one of a credential's signer: which extensions
 * it has, what its names are encoded in, and so on. As with Certificate, they are given as they are, and nothing here
 * judges them. Certificate::getDetails() gives one.
 *
 * An extension a certificate does not have gives null, or an empty list where the certificate could not have an empty
 * one either.
 *
 * @see \SimpleSAML\Test\OpenID\X509\CertificateDetailsTest
 */
class CertificateDetails
{
    /**
     * @param \SpomkyLabs\Pki\X509\Certificate\Certificate $pkiCertificate One pki-framework writes back in the octets
     * it was read from, as Factories\CertificateFactory makes sure: the encodings given here are those it writes.
     */
    public function __construct(
        protected readonly PkiCertificate $pkiCertificate,
    ) {
    }


    /**
     * The version as it is called, which is one more than the number it is encoded as. A certificate with extensions
     * has to have version 3 (RFC 5280 section 4.1.2.1), and is read with another one too, also one over 3.
     *
     * @throws \SimpleSAML\OpenID\Exceptions\X509Exception
     */
    public function getVersion(): int
    {
        return $this->read(fn(): int => $this->pkiCertificate->tbsCertificate()->version() + 1, 'version');
    }


    /**
     * The octets of the serial number's INTEGER, in two's complement: a positive one whose first bit would be set has
     * a zero octet before it.
     *
     * @throws \SimpleSAML\OpenID\Exceptions\X509Exception
     */
    public function getSerialNumberBytes(): string
    {
        return $this->read(
            // After the tag and the length, one octet each: pki-framework takes no serial number over 64 octets.
            fn(): string => substr(
                Integer::create($this->pkiCertificate->tbsCertificate()->serialNumber())->toDER(),
                2,
            ),
            'serial number',
        );
    }


    /**
     * The object identifier of the algorithm the certificate says it is signed with, outside the signed part.
     *
     * @throws \SimpleSAML\OpenID\Exceptions\X509Exception
     */
    public function getSignatureAlgorithmOid(): string
    {
        return $this->read(
            fn(): string => $this->pkiCertificate->signatureAlgorithm()->oid(),
            'signature algorithm',
        );
    }


    /**
     * The one inside the signed part, which has to be the same (RFC 5280 section 4.1.1.2).
     *
     * @throws \SimpleSAML\OpenID\Exceptions\X509Exception
     */
    public function getSignedSignatureAlgorithmOid(): string
    {
        return $this->read(
            fn(): string => $this->pkiCertificate->tbsCertificate()->signature()->oid(),
            'signature algorithm',
        );
    }


    /**
     * The octets of the subjectPublicKey BIT STRING, without the algorithm. Their SHA-1 digest is the subject key
     * identifier by the first method of RFC 5280 section 4.2.1.2. For an EC key they are the point, which starts with
     * the octet 4 when it is uncompressed.
     *
     * @throws \SimpleSAML\OpenID\Exceptions\X509Exception Also for a BIT STRING which is not a whole number of octets.
     */
    public function getSubjectPublicKeyBytes(): string
    {
        return $this->read(function (): string {
            $bitString = $this->pkiCertificate->tbsCertificate()->subjectPublicKeyInfo()->publicKeyData();

            if ($bitString->unusedBits() !== 0) {
                throw new X509Exception('The subject public key is not a whole number of octets.');
            }

            return $bitString->string();
        }, 'subject public key');
    }


    /**
     * The subject name in DER, for comparing names octet by octet.
     *
     * @throws \SimpleSAML\OpenID\Exceptions\X509Exception
     */
    public function getSubjectNameDer(): string
    {
        return $this->read(
            fn(): string => $this->pkiCertificate->tbsCertificate()->subject()->toASN1()->toDER(),
            'subject name',
        );
    }


    /**
     * @throws \SimpleSAML\OpenID\Exceptions\X509Exception
     */
    public function getIssuerNameDer(): string
    {
        return $this->read(
            fn(): string => $this->pkiCertificate->tbsCertificate()->issuer()->toASN1()->toDER(),
            'issuer name',
        );
    }


    /**
     * The attributes of the subject name in the order they are encoded in. Which of them share a relative
     * distinguished name is not told.
     *
     * @return list<\SimpleSAML\OpenID\X509\NameAttribute>
     * @throws \SimpleSAML\OpenID\Exceptions\X509Exception
     */
    public function getSubjectAttributes(): array
    {
        return $this->read(
            fn(): array => $this->getAttributes($this->pkiCertificate->tbsCertificate()->subject()),
            'subject name',
        );
    }


    /**
     * The attributes of the issuer name, as getSubjectAttributes() gives those of the subject.
     *
     * @return list<\SimpleSAML\OpenID\X509\NameAttribute>
     * @throws \SimpleSAML\OpenID\Exceptions\X509Exception
     */
    public function getIssuerAttributes(): array
    {
        return $this->read(
            fn(): array => $this->getAttributes($this->pkiCertificate->tbsCertificate()->issuer()),
            'issuer name',
        );
    }


    /**
     * The object identifier of every extension, each with whether it is critical.
     *
     * @return array<string,bool>
     * @throws \SimpleSAML\OpenID\Exceptions\X509Exception
     */
    public function getExtensions(): array
    {
        return $this->read(function (): array {
            $extensions = [];

            foreach ($this->pkiCertificate->tbsCertificate()->extensions() as $extension) {
                $extensions[$extension->oid()] = $extension->isCritical();
            }

            return $extensions;
        }, 'extensions');
    }


    /**
     * The object identifiers of the critical extensions. A certificate with one its user does not process has to be
     * rejected (RFC 5280 section 4.2).
     *
     * @return list<string>
     * @throws \SimpleSAML\OpenID\Exceptions\X509Exception
     */
    public function getCriticalExtensionOids(): array
    {
        return array_keys(array_filter($this->getExtensions()));
    }


    /**
     * What the key usage extension allows; null without the extension, which then restricts nothing. The extended key
     * usage extension still may.
     *
     * @return ?list<\SimpleSAML\OpenID\X509\KeyUsageEnum>
     * @throws \SimpleSAML\OpenID\Exceptions\X509Exception
     */
    public function getKeyUsages(): ?array
    {
        return $this->read(function (): ?array {
            $extensions = $this->pkiCertificate->tbsCertificate()->extensions();

            if (!$extensions->hasKeyUsage()) {
                return null;
            }

            $keyUsage = $extensions->keyUsage();

            return array_values(array_filter(
                KeyUsageEnum::cases(),
                static fn(KeyUsageEnum $case): bool => match ($case) {
                    KeyUsageEnum::DigitalSignature => $keyUsage->isDigitalSignature(),
                    KeyUsageEnum::NonRepudiation => $keyUsage->isNonRepudiation(),
                    KeyUsageEnum::KeyEncipherment => $keyUsage->isKeyEncipherment(),
                    KeyUsageEnum::DataEncipherment => $keyUsage->isDataEncipherment(),
                    KeyUsageEnum::KeyAgreement => $keyUsage->isKeyAgreement(),
                    KeyUsageEnum::KeyCertSign => $keyUsage->isKeyCertSign(),
                    KeyUsageEnum::CrlSign => $keyUsage->isCRLSign(),
                    KeyUsageEnum::EncipherOnly => $keyUsage->isEncipherOnly(),
                    KeyUsageEnum::DecipherOnly => $keyUsage->isDecipherOnly(),
                },
            ));
        }, 'key usage extension');
    }


    /**
     * The object identifiers of the purposes the extended key usage extension lists; null without the extension.
     *
     * @return ?list<string>
     * @throws \SimpleSAML\OpenID\Exceptions\X509Exception
     */
    public function getExtendedKeyUsageOids(): ?array
    {
        return $this->read(function (): ?array {
            $extensions = $this->pkiCertificate->tbsCertificate()->extensions();

            return $extensions->hasExtendedKeyUsage() ?
            array_values($extensions->extendedKeyUsage()->purposes()) :
            null;
        }, 'extended key usage extension');
    }


    /**
     * The limit the basic constraints extension states for the intermediate certificates which follow this one in a
     * path, not counting self-issued ones; null when it states none, and without the extension. A certificate can state
     * one and not be a CA's, whose certificates nothing may follow: Certificate::isCertificateAuthority() tells that.
     *
     * @throws \SimpleSAML\OpenID\Exceptions\X509Exception
     */
    public function getPathLengthConstraint(): ?int
    {
        return $this->read(function (): ?int {
            $extensions = $this->pkiCertificate->tbsCertificate()->extensions();

            return $extensions->hasBasicConstraints() && $extensions->basicConstraints()->hasPathLen() ?
            $extensions->basicConstraints()->pathLen() :
            null;
        }, 'basic constraints extension');
    }


    /**
     * The octets of the subject key identifier; null without the extension.
     *
     * @throws \SimpleSAML\OpenID\Exceptions\X509Exception
     */
    public function getSubjectKeyIdentifier(): ?string
    {
        return $this->read(function (): ?string {
            $extensions = $this->pkiCertificate->tbsCertificate()->extensions();

            return $extensions->hasSubjectKeyIdentifier() ?
            $extensions->subjectKeyIdentifier()->keyIdentifier() :
            null;
        }, 'subject key identifier extension');
    }


    /**
     * The octets of the key identifier in the authority key identifier extension; null without the extension, and
     * for one without a key identifier: it can name the issuer's certificate instead, or be empty.
     *
     * @throws \SimpleSAML\OpenID\Exceptions\X509Exception
     */
    public function getAuthorityKeyIdentifier(): ?string
    {
        return $this->read(function (): ?string {
            $extensions = $this->pkiCertificate->tbsCertificate()->extensions();

            if (!$extensions->hasAuthorityKeyIdentifier()) {
                return null;
            }

            $authorityKeyIdentifier = $extensions->authorityKeyIdentifier();

            return $authorityKeyIdentifier->hasKeyIdentifier() ? $authorityKeyIdentifier->keyIdentifier() : null;
        }, 'authority key identifier extension');
    }


    /**
     * The uniformResourceIdentifier entries of the issuer alternative name extension, in order.
     *
     * @return list<string>
     * @throws \SimpleSAML\OpenID\Exceptions\X509Exception
     */
    public function getIssuerAlternativeNameUris(): array
    {
        return $this->read(
            fn(): array => $this->getUris($this->getIssuerAlternativeNames()),
            'issuer alternative name extension',
        );
    }


    /**
     * The rfc822Name entries of the issuer alternative name extension, e-mail addresses, in order.
     *
     * @return list<string>
     * @throws \SimpleSAML\OpenID\Exceptions\X509Exception
     */
    public function getIssuerAlternativeNameEmails(): array
    {
        return $this->read(function (): array {
            $emails = [];

            foreach ($this->getIssuerAlternativeNames()?->allOf(GeneralName::TAG_RFC822_NAME) ?? [] as $name) {
                if ($name instanceof RFC822Name) {
                    $emails[] = $name->email();
                }
            }

            return $emails;
        }, 'issuer alternative name extension');
    }


    /**
     * Whether the issuer alternative name extension has a name which is neither a URI nor an e-mail address.
     *
     * @throws \SimpleSAML\OpenID\Exceptions\X509Exception
     */
    public function hasOtherIssuerAlternativeNames(): bool
    {
        return $this->read(
            fn(): bool => $this->hasOtherNames(
                $this->getIssuerAlternativeNames(),
                GeneralName::TAG_URI,
                GeneralName::TAG_RFC822_NAME,
            ),
            'issuer alternative name extension',
        );
    }


    /**
     * The entries of the CRL distribution points extension, in order.
     *
     * @return list<\SimpleSAML\OpenID\X509\CrlDistributionPoint>
     * @throws \SimpleSAML\OpenID\Exceptions\X509Exception
     */
    public function getCrlDistributionPoints(): array
    {
        return $this->read(function (): array {
            $extensions = $this->pkiCertificate->tbsCertificate()->extensions();

            if (!$extensions->hasCRLDistributionPoints()) {
                return [];
            }

            return array_map(
                function (DistributionPoint $distributionPoint): CrlDistributionPoint {
                    // hasFullName() throws for a point which has no name at all.
                    $hasName = $distributionPoint->hasDistributionPointName();
                    $names = $hasName && $distributionPoint->hasFullName() ?
                    $distributionPoint->fullName()->names() :
                    null;

                    return new CrlDistributionPoint(
                        $this->getUris($names),
                        is_null($names) ? $hasName : $this->hasOtherNames($names, GeneralName::TAG_URI),
                        $distributionPoint->hasReasons(),
                        $distributionPoint->hasCRLIssuer(),
                    );
                },
                array_values($extensions->crlDistributionPoints()->distributionPoints()),
            );
        }, 'CRL distribution points extension');
    }


    protected function getIssuerAlternativeNames(): ?GeneralNames
    {
        $extensions = $this->pkiCertificate->tbsCertificate()->extensions();

        return $extensions->hasIssuerAlternativeName() ? $extensions->issuerAlternativeName()->names() : null;
    }


    /**
     * @return list<string>
     */
    protected function getUris(?GeneralNames $names): array
    {
        $uris = [];

        foreach ($names?->allOf(GeneralName::TAG_URI) ?? [] as $name) {
            if ($name instanceof UniformResourceIdentifier) {
                $uris[] = $name->uri();
            }
        }

        return $uris;
    }


    /**
     * Whether there is a name of a type other than those with the given tags.
     */
    protected function hasOtherNames(?GeneralNames $names, int ...$tags): bool
    {
        foreach ($names?->all() ?? [] as $name) {
            if (!in_array($name->tag(), $tags, true)) {
                return true;
            }
        }

        return false;
    }


    /**
     * @return list<\SimpleSAML\OpenID\X509\NameAttribute>
     */
    protected function getAttributes(Name $name): array
    {
        $attributes = [];

        foreach ($name->all() as $relativeDistinguishedName) {
            foreach ($relativeDistinguishedName->all() as $attribute) {
                $element = $attribute->value()->toASN1();
                // Anything else has a tag number too, which can be that of a string type: a string in parts has it.
                $string = $element instanceof BaseString ? $element : null;
                $attributes[] = new NameAttribute(
                    $attribute->oid(),
                    $string instanceof BaseString ? Asn1Text::decode($string->tag(), $string->string()) : null,
                    $string?->tag(),
                );
            }
        }

        return $attributes;
    }


    /**
     * @template T
     * @param \Closure(): T $reader
     * @return T
     * @throws \SimpleSAML\OpenID\Exceptions\X509Exception
     */
    protected function read(Closure $reader, string $part): mixed
    {
        try {
            return $reader();
        } catch (Throwable $throwable) {
            throw new X509Exception(
                sprintf('Unable to read the %s of a certificate.', $part),
                (int)$throwable->getCode(),
                $throwable,
            );
        }
    }
}
