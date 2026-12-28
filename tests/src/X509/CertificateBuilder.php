<?php

declare(strict_types=1);

namespace SimpleSAML\Test\OpenID\X509;

use Jose\Component\KeyManagement\JWKFactory;
use RuntimeException;
use SpomkyLabs\Pki\ASN1\Type\Constructed\Sequence;
use SpomkyLabs\Pki\ASN1\Type\Primitive\BitString;
use SpomkyLabs\Pki\ASN1\Type\Primitive\Boolean;
use SpomkyLabs\Pki\ASN1\Type\Primitive\UTF8String;
use SpomkyLabs\Pki\ASN1\Type\Tagged\ExplicitlyTaggedType;
use SpomkyLabs\Pki\ASN1\Type\UnspecifiedType;
use SpomkyLabs\Pki\CryptoEncoding\PEM;
use SpomkyLabs\Pki\CryptoTypes\AlgorithmIdentifier\Signature\ECDSAWithSHA256AlgorithmIdentifier;
use SpomkyLabs\Pki\CryptoTypes\AlgorithmIdentifier\Signature\SHA256WithRSAEncryptionAlgorithmIdentifier;
use SpomkyLabs\Pki\CryptoTypes\Asymmetric\EC\ECPublicKey;
use SpomkyLabs\Pki\CryptoTypes\Asymmetric\OneAsymmetricKey;
use SpomkyLabs\Pki\CryptoTypes\Asymmetric\PrivateKeyInfo;
use SpomkyLabs\Pki\X501\ASN1\Name;
use SpomkyLabs\Pki\X509\Certificate\Extension\BasicConstraintsExtension;
use SpomkyLabs\Pki\X509\Certificate\Extension\KeyUsageExtension;
use SpomkyLabs\Pki\X509\Certificate\Extension\SubjectAlternativeNameExtension;
use SpomkyLabs\Pki\X509\Certificate\Extension\UnknownExtension;
use SpomkyLabs\Pki\X509\Certificate\TBSCertificate;
use SpomkyLabs\Pki\X509\Certificate\Validity;
use SpomkyLabs\Pki\X509\GeneralName\DNSName;
use SpomkyLabs\Pki\X509\GeneralName\GeneralNames;
use SpomkyLabs\Pki\X509\GeneralName\UniformResourceIdentifier;

/**
 * Keys and certificates for the X.509 tests, made when the tests run, so that no fixture expires. Certificates
 * are built and signed with pki-framework, which, unlike PHP's openssl_csr_sign(), sets any validity period and
 * any extension, critical or not.
 */
final class CertificateBuilder
{
    public const RSA_ENCRYPTION_OID = '1.2.840.113549.1.1.1';


    public static function ecKey(string $curve = 'prime256v1'): PrivateKeyInfo
    {
        return self::generateKey(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => $curve]);
    }


    public static function rsaKey(int $bits = 2048): PrivateKeyInfo
    {
        return self::generateKey(['private_key_type' => OPENSSL_KEYTYPE_RSA, 'private_key_bits' => $bits]);
    }


    /**
     * The private key as a JWK, for signing a JWS with it.
     *
     * @return array<string,mixed>
     */
    public static function privateJwk(PrivateKeyInfo $key): array
    {
        return (new JWKFactory())->fromKey($key->toPEM()->string())->all();
    }


    /**
     * A certificate in DER, signed with the issuer's key: ECDSA with SHA-256 for an EC key, RSASSA-PKCS1-v1_5
     * with SHA-256 for an RSA one. An EC subject key is written as an uncompressed point, or as a compressed one
     * when asked: the same key, encoded otherwise.
     *
     * @param list<\SpomkyLabs\Pki\X509\Certificate\Extension\Extension> $extensions
     */
    public static function certificate(
        string $subject,
        PrivateKeyInfo $subjectKey,
        string $issuer,
        PrivateKeyInfo $issuerKey,
        array $extensions = [],
        string $notBefore = '-1 hour',
        string $notAfter = '+1 day',
        bool $compressedSubjectKey = false,
    ): string {
        $subjectPublicKeyInfo = $subjectKey->publicKeyInfo();

        if ($compressedSubjectKey) {
            $ecPublicKey = $subjectPublicKeyInfo->publicKey();

            if (!$ecPublicKey instanceof ECPublicKey) {
                throw new RuntimeException('Only an EC key can be compressed.');
            }

            [$x, $y] = $ecPublicKey->curvePointOctets();
            $prefix = (ord($y[strlen($y) - 1]) & 1) === 1 ? "\x03" : "\x02";
            $subjectPublicKeyInfo = ECPublicKey::create($prefix . $x, $ecPublicKey->namedCurve())->publicKeyInfo();
        }

        $tbsCertificate = TBSCertificate::create(
            Name::fromString($subject),
            $subjectPublicKeyInfo,
            Name::fromString($issuer),
            Validity::fromStrings($notBefore, $notAfter),
        );

        if ($extensions !== []) {
            $tbsCertificate = $tbsCertificate->withAdditionalExtensions(...$extensions);
        }

        $signatureAlgorithm = $issuerKey->algorithmIdentifier()->oid() === self::RSA_ENCRYPTION_OID ?
        SHA256WithRSAEncryptionAlgorithmIdentifier::create() :
        ECDSAWithSHA256AlgorithmIdentifier::create();

        return $tbsCertificate->sign($signatureAlgorithm, $issuerKey)->toDER();
    }


    /**
     * Basic constraints marking a CA, both critical, and a key usage for signing certificates and CRLs.
     *
     * @return list<\SpomkyLabs\Pki\X509\Certificate\Extension\Extension>
     */
    public static function caExtensions(
        ?int $pathLength = null,
        int $keyUsage = KeyUsageExtension::KEY_CERT_SIGN | KeyUsageExtension::CRL_SIGN,
    ): array {
        return [
            BasicConstraintsExtension::create(true, true, $pathLength),
            KeyUsageExtension::create(true, $keyUsage),
        ];
    }


    /**
     * Basic constraints marking an end entity, a key usage (none when null), and the given subject alternative
     * names.
     *
     * @param list<string> $uris
     * @param list<string> $dnsNames
     * @return list<\SpomkyLabs\Pki\X509\Certificate\Extension\Extension>
     */
    public static function leafExtensions(
        array $uris = [],
        array $dnsNames = [],
        ?int $keyUsage = KeyUsageExtension::DIGITAL_SIGNATURE,
    ): array {
        $extensions = [BasicConstraintsExtension::create(true, false)];

        if (!is_null($keyUsage)) {
            $extensions[] = KeyUsageExtension::create(true, $keyUsage);
        }

        $names = [
            ...array_map(UniformResourceIdentifier::create(...), $uris),
            ...array_map(DNSName::create(...), $dnsNames),
        ];

        if ($names !== []) {
            $extensions[] = SubjectAlternativeNameExtension::create(false, GeneralNames::create(...$names));
        }

        return $extensions;
    }


    /**
     * A critical extension of an OID nobody processes.
     */
    public static function unknownCriticalExtension(): UnknownExtension
    {
        return UnknownExtension::create('1.3.6.1.4.1.55555.1', true, UTF8String::create('unknown'));
    }


    /**
     * A self-signed certificate whose one extension carries its "critical" flag as an explicit FALSE. DER leaves a
     * component equal to its default value out, and FALSE is the flag's default, so this is BER, not DER: OpenSSL
     * reads it and writes the same octets back, while pki-framework writes the flag out on re-encoding.
     */
    public static function certificateWithExplicitNonCriticalFlag(PrivateKeyInfo $key): string
    {
        $der = self::certificate(
            'CN=Explicit Flag',
            $key,
            'CN=Explicit Flag',
            $key,
            [UnknownExtension::create('1.3.6.1.4.1.55555.2', false, UTF8String::create('noncritical'))],
        );

        $certificate = UnspecifiedType::fromDER($der)->asSequence();
        $tbsCertificate = $certificate->at(0)->asSequence();

        foreach ($tbsCertificate->elements() as $index => $element) {
            // The extensions, explicitly tagged [3] (RFC 5280 section 4.1).
            if ($element->isTagged() && $element->tag() === 3) {
                $extensions = $element->asTagged()->asExplicit()->asSequence();
                $extension = $extensions->at(0)->asSequence()->withInserted(1, Boolean::create(false));
                $tbsCertificate = $tbsCertificate->withReplaced(
                    $index,
                    ExplicitlyTaggedType::create(3, $extensions->withReplaced(0, $extension)),
                );
            }
        }

        $tbsDer = $tbsCertificate->toDER();

        if (!openssl_sign($tbsDer, $signature, $key->toPEM()->string(), OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('Unable to sign the certificate.');
        }

        return Sequence::create(
            $tbsCertificate,
            $certificate->at(1)->asElement(),
            BitString::create((string)$signature),
        )->toDER();
    }


    public static function pem(string $der): string
    {
        return "-----BEGIN CERTIFICATE-----\n" . chunk_split(base64_encode($der), 64, "\n") .
        "-----END CERTIFICATE-----\n";
    }


    /**
     * @param array<string,mixed> $options
     */
    private static function generateKey(array $options): PrivateKeyInfo
    {
        $key = openssl_pkey_new($options);

        if ($key === false || !openssl_pkey_export($key, $pem)) {
            throw new RuntimeException('Unable to generate a key.');
        }

        $oneAsymmetricKey = OneAsymmetricKey::fromPEM(PEM::fromString((string)$pem));

        return PrivateKeyInfo::create($oneAsymmetricKey->algorithmIdentifier(), $oneAsymmetricKey->privateKeyData());
    }
}
