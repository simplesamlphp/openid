<?php

declare(strict_types=1);

namespace SimpleSAML\OpenID\X509;

use Jose\Component\Core\JWK;
use Jose\Component\KeyManagement\JWKFactory;
use OpenSSLCertificate;
use SimpleSAML\OpenID\Exceptions\X509Exception;
use SimpleSAML\OpenID\Helpers;
use SpomkyLabs\Pki\ASN1\Element;
use SpomkyLabs\Pki\ASN1\Type\BaseString;
use SpomkyLabs\Pki\X501\ASN1\Name;
use SpomkyLabs\Pki\X509\Certificate\Certificate as PkiCertificate;
use SpomkyLabs\Pki\X509\GeneralName\DNSName;
use SpomkyLabs\Pki\X509\GeneralName\GeneralName;
use SpomkyLabs\Pki\X509\GeneralName\UniformResourceIdentifier;
use Throwable;

/**
 * One X.509 certificate, read from its DER encoding by both OpenSSL and pki-framework: OpenSSL for what it
 * verifies (signatures, the validity period, path validation in CertificatePathValidator), pki-framework for the
 * names, which PHP's OpenSSL functions give only as display text. Build one with Factories\CertificateFactory,
 * which refuses an encoding the two would not read as the same certificate.
 *
 * Nothing here says a certificate can be trusted: that is CertificatePathValidator's to establish, and every
 * accessor here describes the certificate as it is, whoever signed it.
 *
 * @see \SimpleSAML\Test\OpenID\X509\CertificateTest
 */
class Certificate
{
    /**
     * @var ?array<string,mixed>
     */
    protected ?array $publicKeyJwk = null;


    public function __construct(
        protected readonly string $der,
        protected readonly OpenSSLCertificate $openSslCertificate,
        protected readonly PkiCertificate $pkiCertificate,
        protected readonly Helpers $helpers,
    ) {
    }


    public function getDer(): string
    {
        return $this->der;
    }


    public function getPem(): string
    {
        return "-----BEGIN CERTIFICATE-----\n" .
        chunk_split(base64_encode($this->der), 64, "\n") .
        "-----END CERTIFICATE-----\n";
    }


    /**
     * The certificate as an element of the "x5c" JOSE header parameter: RFC 7515 section 4.1.6 has "Each string in
     * the array is a base64-encoded (Section 4 of [RFC4648] -- not base64url-encoded) DER [ITU.X690.2008] PKIX
     * certificate value."
     *
     * @return non-empty-string
     */
    public function getX5cValue(): string
    {
        /** @var non-empty-string $value The DER of a certificate is never empty. */
        $value = base64_encode($this->der);

        return $value;
    }


    public function getOpenSslCertificate(): OpenSSLCertificate
    {
        return $this->openSslCertificate;
    }


    public function equals(Certificate $other): bool
    {
        return hash_equals($this->der, $other->der);
    }


    /**
     * The subject distinguished name in the string form of RFC 4514 (as pki-framework writes it, with attribute
     * types in lower case), for display and logs. Not for comparisons: a value of a string type the renderer does
     * not escape can spell the same text as a name of a different structure. hasIdentity() compares names as
     * names.
     *
     * @throws \SimpleSAML\OpenID\Exceptions\X509Exception
     */
    public function getSubjectDn(): string
    {
        try {
            return $this->pkiCertificate->tbsCertificate()->subject()->toString();
        } catch (Throwable $throwable) {
            throw new X509Exception('Unable to read the subject name.', (int)$throwable->getCode(), $throwable);
        }
    }


    /**
     * The issuer distinguished name, written as getSubjectDn() writes the subject, and for the same uses.
     *
     * @throws \SimpleSAML\OpenID\Exceptions\X509Exception
     */
    public function getIssuerDn(): string
    {
        try {
            return $this->pkiCertificate->tbsCertificate()->issuer()->toString();
        } catch (Throwable $throwable) {
            throw new X509Exception('Unable to read the issuer name.', (int)$throwable->getCode(), $throwable);
        }
    }


    /**
     * The start of the validity period, as a Unix timestamp.
     *
     * @throws \SimpleSAML\OpenID\Exceptions\X509Exception
     */
    public function getNotBefore(): int
    {
        return $this->getValidityTimestamp('validFrom_time_t');
    }


    /**
     * The end of the validity period, as a Unix timestamp. The certificate is valid up to and including it (RFC
     * 5280 section 4.1.2.5).
     *
     * @throws \SimpleSAML\OpenID\Exceptions\X509Exception
     */
    public function getNotAfter(): int
    {
        return $this->getValidityTimestamp('validTo_time_t');
    }


    /**
     * Whether the given moment lies within the validity period, both ends included.
     *
     * @throws \SimpleSAML\OpenID\Exceptions\X509Exception
     */
    public function isValidAt(int $timestamp): bool
    {
        return $this->getNotBefore() <= $timestamp && $timestamp <= $this->getNotAfter();
    }


    /**
     * Whether the basic constraints extension marks the subject as a CA (RFC 5280 section 4.2.1.9). Whether it may
     * sign certificates, and how long a path it may head, is for the path validation to judge.
     *
     * @throws \SimpleSAML\OpenID\Exceptions\X509Exception
     */
    public function isCertificateAuthority(): bool
    {
        try {
            $extensions = $this->pkiCertificate->tbsCertificate()->extensions();

            return $extensions->hasBasicConstraints() && $extensions->basicConstraints()->isCA();
        } catch (Throwable $throwable) {
            throw new X509Exception(
                'Unable to read the basic constraints extension.',
                (int)$throwable->getCode(),
                $throwable,
            );
        }
    }


    /**
     * Whether the key may be used to verify signatures on things other than certificates and CRLs, such as a
     * JWS: true without a key usage extension, which leaves the key unrestricted, and otherwise only when the
     * extension asserts digitalSignature (RFC 5280 section 4.2.1.3).
     *
     * @throws \SimpleSAML\OpenID\Exceptions\X509Exception
     */
    public function allowsDigitalSignature(): bool
    {
        try {
            $extensions = $this->pkiCertificate->tbsCertificate()->extensions();

            return !$extensions->hasKeyUsage() || $extensions->keyUsage()->isDigitalSignature();
        } catch (Throwable $throwable) {
            throw new X509Exception(
                'Unable to read the key usage extension.',
                (int)$throwable->getCode(),
                $throwable,
            );
        }
    }


    /**
     * Whether the subject and the issuer are the same name, compared as RFC 5280 section 7.1 has names compared
     * (RFC 4518 string preparation): the certificate names itself as its issuer, whoever signed it.
     *
     * @throws \SimpleSAML\OpenID\Exceptions\X509Exception
     */
    public function isSelfIssued(): bool
    {
        try {
            return $this->pkiCertificate->isSelfIssued();
        } catch (Throwable $throwable) {
            throw new X509Exception(
                'Unable to compare the subject and the issuer name.',
                (int)$throwable->getCode(),
                $throwable,
            );
        }
    }


    /**
     * Whether the signature on this certificate verifies with the public key of the given one. OpenSSL makes the
     * check; a signature it can not check at all (an algorithm it does not know, a key of the wrong type) does not
     * verify.
     */
    public function isSignedBy(Certificate $issuer): bool
    {
        // A signature OpenSSL can not check may come with a warning as well; it is reported as not verifying.
        set_error_handler(static fn(): bool => true);

        try {
            $result = openssl_x509_verify($this->openSslCertificate, $issuer->openSslCertificate);
        } finally {
            restore_error_handler();
        }

        while (is_string(openssl_error_string())) {
            // A failed check leaves its reasons queued; they are not this method's to report.
        }

        return $result === 1;
    }


    /**
     * Whether the given certificate issued this one: this certificate names the other's subject as its issuer,
     * and its signature verifies with the other's key.
     *
     * @throws \SimpleSAML\OpenID\Exceptions\X509Exception
     */
    public function isIssuedBy(Certificate $issuer): bool
    {
        try {
            $issuerName = $this->pkiCertificate->tbsCertificate()->issuer();
            $issuerSubject = $issuer->pkiCertificate->tbsCertificate()->subject();
            $namesMatch = $issuerName->equals($issuerSubject);
        } catch (Throwable $throwable) {
            throw new X509Exception(
                'Unable to compare the issuer name with the subject of the other certificate.',
                (int)$throwable->getCode(),
                $throwable,
            );
        }

        return $namesMatch && $this->isSignedBy($issuer);
    }


    /**
     * Whether the certificate is self-issued and its signature verifies with its own key: a root, in a trust
     * store, and nothing a chain presented by someone else may include. HAIP 1.0 has the signing certificate not
     * be self-signed (sections 4.5.1, 6.1 and 6.1.1, for key attestations, Status List Tokens and SD-JWT VCs:
     * "The X.509 certificate signing the request MUST NOT be self-signed"), and the trust anchor's certificate
     * left out of the "x5c" header parameter (the same sections, and 4.4.1 for wallet attestations).
     *
     * @throws \SimpleSAML\OpenID\Exceptions\X509Exception
     */
    public function isSelfSigned(): bool
    {
        return $this->isSelfIssued() && $this->isSignedBy($this);
    }


    /**
     * The uniformResourceIdentifier entries of the subject alternative name extension, in the order the
     * certificate lists them; none without the extension.
     *
     * @return list<string>
     * @throws \SimpleSAML\OpenID\Exceptions\X509Exception
     */
    public function getSubjectAlternativeNameUris(): array
    {
        return array_map(
            static fn(GeneralName $name): string => $name instanceof UniformResourceIdentifier ?
                $name->uri() :
                throw new X509Exception('Unexpected subject alternative name type.'),
            $this->getSubjectAlternativeNames(GeneralName::TAG_URI),
        );
    }


    /**
     * The dNSName entries of the subject alternative name extension, in the order the certificate lists them;
     * none without the extension.
     *
     * @return list<string>
     * @throws \SimpleSAML\OpenID\Exceptions\X509Exception
     */
    public function getSubjectAlternativeNameDnsNames(): array
    {
        return array_map(
            static fn(GeneralName $name): string => $name instanceof DNSName ?
                $name->name() :
                throw new X509Exception('Unexpected subject alternative name type.'),
            $this->getSubjectAlternativeNames(GeneralName::TAG_DNS_NAME),
        );
    }


    /**
     * Whether the certificate names the given entity in the given way:
     * - a URI in the subject alternative name extension, compared exactly, character for character;
     * - a DNS name in the subject alternative name extension, compared without regard to the case of ASCII
     *   letters, as DNS names are (RFC 4343), and otherwise exactly;
     * - the subject distinguished name, given in the string form of RFC 4514 and compared exactly: the same
     *   relative distinguished names in the same order, each with the same attribute types, each value the same
     *   text, character for character, whichever string type holds it (see getNameTexts()). Stricter than the
     *   matching of RFC 5280 section 7.1, which ignores case among other things, so it can only refuse a name
     *   that section would accept, never the reverse. RFC 5280 section 4.1.2.6 has a subject name be unique
     *   for each subject entity a CA certifies, so a caller relying on the subject name has to know which CA
     *   issued the certificate as well.
     *
     * A certificate whose subject holds a value which is not text, such as a TeletexString, matches no name, and a
     * name given with a value which is not text, such as the hexstring of a TeletexString, is refused. (The
     * hexstring of a text string, such as "#0c03414243" for the UTF8String "ABC", is that text.)
     *
     * @throws \SimpleSAML\OpenID\Exceptions\X509Exception For a subject distinguished name which is not one, or
     * holds a value which is not text, or a certificate whose names can not be read.
     */
    public function hasIdentity(CertificateIdentityTypeEnum $type, string $value): bool
    {
        if ($value === '') {
            return false;
        }

        return match ($type) {
            CertificateIdentityTypeEnum::SubjectAlternativeNameUri => in_array(
                $value,
                $this->getSubjectAlternativeNameUris(),
                true,
            ),
            CertificateIdentityTypeEnum::SubjectAlternativeNameDnsName => in_array(
                strtolower($value),
                array_map(strtolower(...), $this->getSubjectAlternativeNameDnsNames()),
                true,
            ),
            CertificateIdentityTypeEnum::SubjectDistinguishedName => $this->hasSubjectDn($value),
        };
    }


    /**
     * The public key as a JWK, with only the members RFC 7638 section 3.2 calls required, and held to the checks
     * of Helpers\Jwk::enforcePublicKey().
     *
     * @return array<string,mixed>
     * @throws \SimpleSAML\OpenID\Exceptions\X509Exception
     */
    public function getPublicKeyJwk(): array
    {
        if (is_array($this->publicKeyJwk)) {
            return $this->publicKeyJwk;
        }

        try {
            /** @var array<string,mixed> $members A JWK's members, by their names. */
            $members = (new JWKFactory())->fromX509Resource($this->openSslCertificate)->all();
            $jwk = $this->helpers->jwk()->getRequiredMembers($members);

            return $this->publicKeyJwk = $this->helpers->jwk()->enforcePublicKey($jwk, 'certificate public key');
        } catch (Throwable $throwable) {
            throw new X509Exception(
                'Unable to use the certificate public key as a JWK.',
                (int)$throwable->getCode(),
                $throwable,
            );
        }
    }


    /**
     * Whether the certificate holds the given public key, compared by JWK SHA-256 Thumbprint (RFC 7638), so that
     * members other than the key material do not count.
     *
     * @param array<string,mixed> $publicJwk
     * @throws \SimpleSAML\OpenID\Exceptions\X509Exception
     */
    public function hasPublicKey(array $publicJwk): bool
    {
        try {
            $publicJwk = $this->helpers->jwk()->enforcePublicKey($publicJwk);

            return hash_equals(
                (new JWK($this->getPublicKeyJwk()))->thumbprint('sha256'),
                (new JWK($this->helpers->jwk()->getRequiredMembers($publicJwk)))->thumbprint('sha256'),
            );
        } catch (X509Exception $x509Exception) {
            throw $x509Exception;
        } catch (Throwable) {
            return false;
        }
    }


    /**
     * The SHA-256 digest of the DER encoded SubjectPublicKeyInfo (RFC 5280 section 4.1.2.7), base64url encoded
     * without padding: what pins a CA by its key rather than by a certificate, which the CA may renew. The same
     * digest as an HTTP Public Key Pinning "pin-sha256" (RFC 7469), which is base64 encoded instead.
     *
     * @return non-empty-string
     * @throws \SimpleSAML\OpenID\Exceptions\X509Exception
     */
    public function getPublicKeySha256(): string
    {
        try {
            $subjectPublicKeyInfo = $this->pkiCertificate->tbsCertificate()->subjectPublicKeyInfo()->toDER();
        } catch (Throwable $throwable) {
            throw new X509Exception(
                'Unable to read the subject public key info.',
                (int)$throwable->getCode(),
                $throwable,
            );
        }

        /** @var non-empty-string $digest A SHA-256 digest is 32 octets, 43 characters in base64url. */
        $digest = $this->helpers->base64Url()->encode(hash('sha256', $subjectPublicKeyInfo, true));

        return $digest;
    }


    /**
     * Whether this certificate and the given one hold the same public key, compared by their SubjectPublicKeyInfo.
     *
     * @throws \SimpleSAML\OpenID\Exceptions\X509Exception
     */
    public function hasSamePublicKeyAs(Certificate $other): bool
    {
        return hash_equals($this->getPublicKeySha256(), $other->getPublicKeySha256());
    }


    /**
     * @throws \SimpleSAML\OpenID\Exceptions\X509Exception
     */
    protected function getValidityTimestamp(string $key): int
    {
        $parsed = openssl_x509_parse($this->openSslCertificate);
        $timestamp = is_array($parsed) ? ($parsed[$key] ?? null) : null;

        if (!is_int($timestamp)) {
            throw new X509Exception('Unable to read the validity period.');
        }

        return $timestamp;
    }


    /**
     * @return list<\SpomkyLabs\Pki\X509\GeneralName\GeneralName>
     * @throws \SimpleSAML\OpenID\Exceptions\X509Exception
     */
    protected function getSubjectAlternativeNames(int $tag): array
    {
        try {
            $extensions = $this->pkiCertificate->tbsCertificate()->extensions();

            if (!$extensions->hasSubjectAlternativeName()) {
                return [];
            }

            return array_values($extensions->subjectAlternativeName()->names()->allOf($tag));
        } catch (Throwable $throwable) {
            throw new X509Exception(
                'Unable to read the subject alternative name extension.',
                (int)$throwable->getCode(),
                $throwable,
            );
        }
    }


    /**
     * @throws \SimpleSAML\OpenID\Exceptions\X509Exception
     */
    protected function hasSubjectDn(string $distinguishedName): bool
    {
        try {
            $name = Name::fromString($distinguishedName);
        } catch (Throwable $throwable) {
            throw new X509Exception(
                'Not a distinguished name in the string form of RFC 4514.',
                (int)$throwable->getCode(),
                $throwable,
            );
        }

        $texts = $this->getNameTexts($name) ?? throw new X509Exception(
            'The distinguished name holds a value which is not text, such as the hexstring of a TeletexString.',
        );

        try {
            $subjectTexts = $this->getNameTexts($this->pkiCertificate->tbsCertificate()->subject());
        } catch (Throwable $throwable) {
            throw new X509Exception('Unable to read the subject name.', (int)$throwable->getCode(), $throwable);
        }

        return $subjectTexts === $texts;
    }


    /**
     * The name as the text it holds: its relative distinguished names in order, each one the set of its attributes
     * as pairs of the attribute type's OID and the value's text, sorted, since a relative distinguished name is an
     * unordered set. A value's text is read from its string type: PrintableString and IA5String (ASCII),
     * UTF8String, BMPString (UCS-2) and UniversalString (UCS-4). Null when any value is of another type or does
     * not decode, such as a TeletexString, whose character set RFC 4518 leaves a local matter: it is no text to
     * compare.
     *
     * The comparison is the library's own rather than pki-framework's Name::equals(), which applies a matching
     * rule per attribute type it knows, compares the octets of the values of types it does not know whatever their
     * string type (so that a BMPString of U+4142 equals the UTF8String "AB"), and writes a TeletexString as a "#"
     * and the hex digits of its encoding (which a UTF8String can hold as text).
     *
     * @return ?list<list<array{string, string}>>
     */
    protected function getNameTexts(Name $name): ?array
    {
        $relativeDistinguishedNames = [];

        foreach ($name->all() as $relativeDistinguishedName) {
            $attributes = [];

            foreach ($relativeDistinguishedName->all() as $attribute) {
                $element = $attribute->value()->toASN1();

                if (!$element instanceof BaseString) {
                    return null;
                }

                $text = $this->decodeText($element->tag(), $element->string());

                if (is_null($text)) {
                    return null;
                }

                $attributes[] = [$attribute->oid(), $text];
            }

            // Byte for byte: sort() compares numeric strings as numbers, so that "1" and "01" would tie and keep
            // the order they came in.
            usort(
                $attributes,
                static fn(array $first, array $second): int => strcmp($first[0], $second[0]) ?:
                    strcmp($first[1], $second[1]),
            );
            $relativeDistinguishedNames[] = $attributes;
        }

        return $relativeDistinguishedNames;
    }


    /**
     * The text, in UTF-8, the octets of a string of the given ASN.1 type hold; null for a type which holds no text
     * this method reads, or octets which are not valid in their type's encoding. The decoding has to give the same
     * octets back when encoded again, so that nothing is replaced on the way (mbstring writes a character it can
     * not convert, such as a lone surrogate in a BMPString, as "?", which would equal the text "?").
     */
    protected function decodeText(int $tag, string $octets): ?string
    {
        $encoding = match ($tag) {
            Element::TYPE_PRINTABLE_STRING, Element::TYPE_IA5_STRING => 'ASCII',
            Element::TYPE_UTF8_STRING => 'UTF-8',
            Element::TYPE_BMP_STRING => 'UCS-2BE',
            Element::TYPE_UNIVERSAL_STRING => 'UCS-4BE',
            default => null,
        };

        if (is_null($encoding) || !mb_check_encoding($octets, $encoding)) {
            return null;
        }

        $text = mb_convert_encoding($octets, 'UTF-8', $encoding);

        if (mb_convert_encoding($text, $encoding, 'UTF-8') !== $octets) {
            return null;
        }

        return $text;
    }
}
