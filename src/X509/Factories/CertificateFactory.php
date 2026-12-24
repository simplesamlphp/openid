<?php

declare(strict_types=1);

namespace SimpleSAML\OpenID\X509\Factories;

use SimpleSAML\OpenID\Exceptions\X509Exception;
use SimpleSAML\OpenID\Helpers;
use SimpleSAML\OpenID\X509\Certificate;
use SimpleSAML\OpenID\X509\CertificateChain;
use SpomkyLabs\Pki\X509\Certificate\Certificate as PkiCertificate;
use Throwable;

/**
 * Reads certificates from DER, from PEM, and from the "x5c" JOSE header parameter.
 *
 * A certificate is read by both OpenSSL and pki-framework, and taken only if each of them encodes what it read
 * back into exactly the octets it was given: a certificate in a lax encoding, or with octets after its end,
 * could otherwise read as one certificate to the code that checks its signature and as another to the code that
 * reads its names. Every part this library reads from it is read once here, so that a certificate whose
 * extensions can not be read is refused when it is loaded, not when a name is first asked for.
 *
 * @see \SimpleSAML\Test\OpenID\X509\Factories\CertificateFactoryTest
 */
class CertificateFactory
{
    /**
     * The largest certificate taken, in octets of DER. Not a limit a specification sets: a bound on the work a
     * certificate sent by anyone can cause. Common certificates take one to two kilobytes.
     */
    public const MAX_CERTIFICATE_OCTETS = 16384;

    /**
     * The most certificates a chain may hold. Not a limit a specification sets either: a wallet attestation, a key
     * attestation or a credential is signed by a leaf under one or two intermediates.
     */
    public const MAX_CHAIN_LENGTH = 10;


    public function __construct(
        protected readonly Helpers $helpers,
    ) {
    }


    /**
     * @throws \SimpleSAML\OpenID\Exceptions\X509Exception
     */
    public function fromDer(string $der): Certificate
    {
        if ($der === '') {
            throw new X509Exception('No certificate data.');
        }

        if (strlen($der) > self::MAX_CERTIFICATE_OCTETS) {
            throw new X509Exception(
                sprintf('Certificate is larger than %d octets.', self::MAX_CERTIFICATE_OCTETS),
            );
        }

        $openSslCertificate = $this->readWithOpenSsl($der);

        try {
            $pkiCertificate = PkiCertificate::fromDER($der);
            // Since pki-framework 1.6.4, toDER() gives a decoded certificate back in the octets it was received in,
            // so the encoding is built from what it read instead: a certificate in an encoding pki-framework would
            // not write itself, such as a default value encoded explicitly, then differs from the octets given.
            $pkiEncoding = PkiCertificate::create(
                $pkiCertificate->tbsCertificate(),
                $pkiCertificate->signatureAlgorithm(),
                $pkiCertificate->signatureValue(),
            )->toDER();
        } catch (Throwable $throwable) {
            throw new X509Exception('Unable to parse the certificate.', (int)$throwable->getCode(), $throwable);
        }

        if (!hash_equals($der, $pkiEncoding)) {
            throw new X509Exception('pki-framework does not read the certificate back into the same DER encoding.');
        }

        $certificate = new Certificate($der, $openSslCertificate, $pkiCertificate, $this->helpers);

        // Read every part the library uses, so a part which can not be read refuses the certificate here.
        $certificate->getSubjectDn();
        $certificate->getIssuerDn();
        $certificate->getNotBefore();
        $certificate->getNotAfter();
        $certificate->isCertificateAuthority();
        $certificate->allowsDigitalSignature();
        $certificate->getSubjectAlternativeNameUris();
        $certificate->getSubjectAlternativeNameDnsNames();
        $certificate->getPublicKeySha256();

        return $certificate;
    }


    /**
     * A certificate from a PEM document holding exactly one CERTIFICATE block (RFC 7468 section 5). Text around
     * the block is ignored, as tools write a subject or an issuer line before a certificate; a block of any other
     * label, such as a private key, refuses the document.
     *
     * @throws \SimpleSAML\OpenID\Exceptions\X509Exception
     */
    public function fromPem(string $pem): Certificate
    {
        $ders = $this->decodePemCertificates($pem);

        if (count($ders) !== 1) {
            throw new X509Exception(sprintf('Expected one certificate in the PEM data, found %d.', count($ders)));
        }

        return $this->fromDer($ders[0]);
    }


    /**
     * The certificates of a PEM document in the order they come in, for a chain: the leaf first, each one after
     * it the certificate that issued the one before, the trust anchor left out. Read as fromPem() reads one.
     *
     * @throws \SimpleSAML\OpenID\Exceptions\X509Exception
     */
    public function chainFromPem(string $pem): CertificateChain
    {
        $ders = $this->decodePemCertificates($pem);

        if (count($ders) > self::MAX_CHAIN_LENGTH) {
            throw new X509Exception(
                sprintf('A certificate chain holds at most %d certificates.', self::MAX_CHAIN_LENGTH),
            );
        }

        return new CertificateChain(...array_map($this->fromDer(...), $ders));
    }


    /**
     * The certificates of a PEM document as a set, such as trust anchors, read as fromPem() reads one. No bound on
     * their number, since a document of trust anchors is configuration, not input.
     *
     * @return non-empty-list<\SimpleSAML\OpenID\X509\Certificate>
     * @throws \SimpleSAML\OpenID\Exceptions\X509Exception
     */
    public function bundleFromPem(string $pem): array
    {
        $ders = $this->decodePemCertificates($pem);

        return array_map($this->fromDer(...), $ders);
    }


    /**
     * The chain of certificates given in DER, the leaf first, such as those of an "x5chain" COSE header parameter
     * (Cose\CoseSign1::getX5chain()).
     *
     * @param list<string> $ders
     * @throws \SimpleSAML\OpenID\Exceptions\X509Exception
     */
    public function chainFromDer(array $ders): CertificateChain
    {
        if ($ders === [] || count($ders) > self::MAX_CHAIN_LENGTH) {
            throw new X509Exception(
                sprintf('A certificate chain holds 1 to %d certificates.', self::MAX_CHAIN_LENGTH),
            );
        }

        return new CertificateChain(...array_map($this->fromDer(...), $ders));
    }


    /**
     * The chain an "x5c" JOSE header parameter holds. RFC 7515 section 4.1.6: "The certificate or certificate
     * chain is represented as a JSON array of certificate value strings. Each string in the array is a
     * base64-encoded (Section 4 of [RFC4648] -- not base64url-encoded) DER [ITU.X690.2008] PKIX certificate
     * value." Each string has to be the one base64 spelling of its octets, with padding and no whitespace.
     *
     * @throws \SimpleSAML\OpenID\Exceptions\X509Exception
     */
    public function chainFromX5c(mixed $x5c): CertificateChain
    {
        if (!is_array($x5c) || $x5c === [] || !array_is_list($x5c)) {
            throw new X509Exception('The x5c value is not a non-empty JSON array.');
        }

        if (count($x5c) > self::MAX_CHAIN_LENGTH) {
            throw new X509Exception(
                sprintf('A certificate chain holds at most %d certificates.', self::MAX_CHAIN_LENGTH),
            );
        }

        $certificates = [];

        foreach ($x5c as $index => $value) {
            if (!is_string($value)) {
                throw new X509Exception(sprintf('The x5c value at index %d is not a string.', $index));
            }

            try {
                $certificates[] = $this->fromDer($this->decodeCanonicalBase64($value));
            } catch (X509Exception $x509Exception) {
                throw new X509Exception(
                    sprintf(
                        'The x5c value at index %d is not a usable certificate: %s',
                        $index,
                        $x509Exception->getMessage(),
                    ),
                    (int)$x509Exception->getCode(),
                    $x509Exception,
                );
            }
        }

        return new CertificateChain(...$certificates);
    }


    /**
     * @throws \SimpleSAML\OpenID\Exceptions\X509Exception
     */
    protected function readWithOpenSsl(string $der): \OpenSSLCertificate
    {
        $this->takeOpenSslErrors();

        $pem = "-----BEGIN CERTIFICATE-----\n" . chunk_split(base64_encode($der), 64, "\n") .
        "-----END CERTIFICATE-----\n";

        // PHP reports a certificate it can not read as a warning as well; the exception below reports it.
        set_error_handler(static fn(): bool => true);

        try {
            $openSslCertificate = openssl_x509_read($pem);
            $exported = '';
            $isExported = $openSslCertificate !== false && openssl_x509_export($openSslCertificate, $exported);
        } finally {
            restore_error_handler();
        }

        $errors = $this->takeOpenSslErrors();

        if ($openSslCertificate === false || !$isExported || !is_string($exported)) {
            throw new X509Exception(
                'OpenSSL is unable to read the certificate' . ($errors === [] ? '.' : ': ' . $errors[0]),
            );
        }

        if (!hash_equals($der, $this->decodePemCertificates($exported)[0])) {
            throw new X509Exception('OpenSSL does not read the certificate back into the same DER encoding.');
        }

        return $openSslCertificate;
    }


    /**
     * Empties OpenSSL's error queue, and returns what it held, oldest first.
     *
     * @return list<string>
     */
    protected function takeOpenSslErrors(): array
    {
        $errors = [];

        while (is_string($error = openssl_error_string())) {
            $errors[] = $error;
        }

        return $errors;
    }


    /**
     * The DER of each CERTIFICATE block of a PEM document, in order.
     *
     * @return non-empty-list<string>
     * @throws \SimpleSAML\OpenID\Exceptions\X509Exception
     */
    protected function decodePemCertificates(string $pem): array
    {
        $blockCount = preg_match_all(
            '/-----BEGIN ([^-\r\n]*)-----(.*?)-----END ([^-\r\n]*)-----/s',
            $pem,
            $matches,
            PREG_SET_ORDER,
        );

        if ($blockCount === false || $blockCount === 0) {
            throw new X509Exception('No PEM certificate found.');
        }

        if (substr_count($pem, '-----BEGIN ') !== $blockCount || substr_count($pem, '-----END ') !== $blockCount) {
            throw new X509Exception('PEM data holds a block which is not complete.');
        }

        $ders = [];

        foreach ($matches as $match) {
            if ($match[1] !== 'CERTIFICATE' || $match[3] !== 'CERTIFICATE') {
                throw new X509Exception('PEM data holds a block which is not a certificate.');
            }

            $base64 = preg_replace('/\s+/', '', $match[2]);
            $ders[] = $this->decodeCanonicalBase64(is_string($base64) ? $base64 : '');
        }

        return $ders;
    }


    /**
     * @throws \SimpleSAML\OpenID\Exceptions\X509Exception
     */
    protected function decodeCanonicalBase64(string $value): string
    {
        // Four characters for every three octets, so a longer string can only hold a certificate over the bound.
        if (strlen($value) > 4 * (int)ceil(self::MAX_CERTIFICATE_OCTETS / 3)) {
            throw new X509Exception(
                sprintf('Certificate is larger than %d octets.', self::MAX_CERTIFICATE_OCTETS),
            );
        }

        $decoded = base64_decode($value, true);

        if ($decoded === false || $decoded === '' || base64_encode($decoded) !== $value) {
            throw new X509Exception('Certificate data is not in canonical base64.');
        }

        return $decoded;
    }
}
