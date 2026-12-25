<?php

declare(strict_types=1);

namespace SimpleSAML\OpenID\Cose;

use Jose\Component\Core\JWK;
use Jose\Component\Signature\Algorithm\Ed25519;
use SimpleSAML\OpenID\Exceptions\CoseException;
use SimpleSAML\OpenID\Helpers;
use SpomkyLabs\Pki\CryptoTypes\Asymmetric\EC\ECPublicKey;
use Throwable;

/**
 * Verifies the signature of a COSE_Sign1 with a given key. Whose key it is, and whether it may be trusted, is for the
 * caller to establish: a certificate in the message proves nothing by itself.
 *
 * @see \SimpleSAML\Test\OpenID\Cose\CoseSign1VerifierTest
 */
class CoseSign1Verifier
{
    /**
     * SHA-256 in the IANA "COSE Algorithms" registry (RFC 9054 section 3.2).
     */
    public const HASH_ALGORITHM_SHA256 = -16;

    /**
     * The header parameters this class processes, which "crit" may list without the caller declaring them. Not
     * "x5chain": its first certificate is held to "x5t" when there is one, and the certificates are otherwise the
     * caller's to read and to validate.
     */
    protected const PROCESSED_LABELS = [
        HeaderParameterEnum::Algorithm->value,
        HeaderParameterEnum::X5t->value,
    ];


    public function __construct(
        protected readonly Helpers $helpers,
    ) {
    }


    /**
     * Returns when the signature verifies, and throws in every other case. Before the signature is checked:
     * - the algorithm has to be in the protected header, and one the key may be used with;
     * - "crit" may list only header parameters which are processed, here or by the caller;
     * - a countersignature (label 7) may only be there if the caller processes it: RFC 9052 section 3.1 has new
     *   implementations understand it, since senders may leave it out of "crit";
     * - "x5t" has to be in the protected header, and the hash of the first certificate of "x5chain".
     *
     * RFC 9360 section 2 lets "x5t" be unprotected too, where the certificate is authenticated another way. That is
     * not supported: an unprotected "x5t" is refused rather than ignored.
     *
     * A message with an "x5chain" that is not protected and no "x5t" is taken, although the signature then does not
     * cover which certificate it is, only the key: whoever passed the message on may have put another certificate of
     * the same key there. A caller to whom that makes a difference has to ask for an "x5t", or a protected "x5chain",
     * unless its protocol has the certificate in the external data.
     *
     * @param string $externalAad Data the signature covers that is not in the message (RFC 9052 section 4.3).
     * @param list<int|string> $processedLabels The labels of the further header parameters which "crit" lists, or which
     * are countersignatures, that the caller processes itself, such as that of "x5chain" when the key comes from the
     * certificates in it.
     * @throws \SimpleSAML\OpenID\Exceptions\CoseException
     */
    public function verify(
        CoseSign1 $coseSign1,
        CoseKey $key,
        string $externalAad = '',
        array $processedLabels = [],
    ): void {
        $algorithm = $coseSign1->getAlgorithm();
        $key->enforceVerifies($algorithm);

        foreach ($coseSign1->getCriticalLabels() as $label) {
            if (!in_array($label, [...self::PROCESSED_LABELS, ...$processedLabels], true)) {
                throw new CoseException('A critical header parameter of a COSE_Sign1 is not supported.');
            }
        }

        if (
            !is_null($coseSign1->getHeaderParameter(HeaderParameterEnum::Countersignature->value)) &&
            !in_array(HeaderParameterEnum::Countersignature->value, $processedLabels, true)
        ) {
            throw new CoseException('The countersignature of a COSE_Sign1 is not supported.');
        }

        // Both throw when the parameter is there and is not what RFC 9052 section 3.1 and RFC 9360 section 2 have it
        // be, so that a message which verifies can be read.
        $coseSign1->getKeyId();
        $coseSign1->getX5chain();
        $this->enforceCertificateHash($coseSign1);

        $signatureInput = $coseSign1->getSignatureInput($externalAad);
        $isVerified = $algorithm === CoseAlgorithmEnum::EdDSA ?
        $this->isEdDsaVerified($key, $signatureInput, $coseSign1->getSignature()) :
        $this->isEcdsaVerified($key, $algorithm, $signatureInput, $coseSign1->getSignature());

        if (!$isVerified) {
            throw new CoseException('The signature of a COSE_Sign1 does not verify.');
        }
    }


    /**
     * @throws \SimpleSAML\OpenID\Exceptions\CoseException
     */
    protected function enforceCertificateHash(CoseSign1 $coseSign1): void
    {
        $x5t = $coseSign1->getX5t();

        if (is_null($x5t)) {
            return;
        }

        if (!$coseSign1->getProtectedHeader()->has(HeaderParameterEnum::X5t->value)) {
            throw new CoseException('The "x5t" header parameter of a COSE_Sign1 is not protected.');
        }

        [$algorithm, $hash] = $x5t;

        if ($algorithm !== self::HASH_ALGORITHM_SHA256) {
            throw new CoseException('The hash algorithm of the "x5t" header parameter is not SHA-256.');
        }

        $leaf = $coseSign1->getX5chain()[0] ??
        throw new CoseException('A COSE_Sign1 has an "x5t" header parameter and no "x5chain".');

        if (!hash_equals(hash('sha256', $leaf, true), $hash)) {
            throw new CoseException('The "x5t" header parameter is not the hash of the first certificate.');
        }
    }


    /**
     * @throws \SimpleSAML\OpenID\Exceptions\CoseException
     */
    protected function isEdDsaVerified(CoseKey $key, string $signatureInput, string $signature): bool
    {
        if (!CoseAlgorithmEnum::EdDSA->isSupported()) {
            throw new CoseException('EdDSA needs the PHP extension "sodium".');
        }

        try {
            return (new Ed25519())->verify(new JWK($key->toJwk($this->helpers)), $signatureInput, $signature);
        } catch (Throwable $throwable) {
            throw new CoseException(
                'Unable to verify an EdDSA signature.',
                (int)$throwable->getCode(),
                $throwable,
            );
        }
    }


    /**
     * @throws \SimpleSAML\OpenID\Exceptions\CoseException
     */
    protected function isEcdsaVerified(
        CoseKey $key,
        CoseAlgorithmEnum $algorithm,
        string $signatureInput,
        string $signature,
    ): bool {
        $curve = $key->getCurve();

        if (strlen($signature) !== $algorithm->getSignatureOctets()) {
            return false;
        }

        try {
            $publicKey = ECPublicKey::create(
                "\x04" . $key->getX() . $key->getY(),
                $curve->getObjectIdentifier(),
            )->publicKeyInfo()->toPEM()->string();
        } catch (Throwable $throwable) {
            throw new CoseException('Unable to use a COSE key.', (int)$throwable->getCode(), $throwable);
        }

        return $this->verifyWithOpenSsl(
            $signatureInput,
            (new EcdsaSignature($signature, $curve->getOctets()))->toDer(),
            $publicKey,
            match ($algorithm) {
                CoseAlgorithmEnum::ES384 => OPENSSL_ALGO_SHA384,
                CoseAlgorithmEnum::ES512 => OPENSSL_ALGO_SHA512,
                default => OPENSSL_ALGO_SHA256,
            },
        );
    }


    protected function verifyWithOpenSsl(
        string $data,
        string $signature,
        string $publicKeyPem,
        int $digest,
    ): bool {
        // A key or a signature OpenSSL can not use may come with a warning too; it is reported as not verifying.
        set_error_handler(static fn(): bool => true);

        try {
            // 1 only: it is -1 after an error, which is true as well.
            return openssl_verify($data, $signature, $publicKeyPem, $digest) === 1;
        } finally {
            restore_error_handler();

            while (is_string(openssl_error_string())) {
                // Whatever OpenSSL left queued is not the next caller's to find.
            }
        }
    }
}
