<?php

declare(strict_types=1);

namespace SimpleSAML\OpenID\Cose\Factories;

use Jose\Component\Core\JWK;
use Jose\Component\Signature\Algorithm\Ed25519;
use SimpleSAML\OpenID\Cbor\Decoder;
use SimpleSAML\OpenID\Cbor\DecodingBudget;
use SimpleSAML\OpenID\Cbor\TagEnum;
use SimpleSAML\OpenID\Cbor\Values\ArrayValue;
use SimpleSAML\OpenID\Cbor\Values\ByteString;
use SimpleSAML\OpenID\Cbor\Values\CborValueInterface;
use SimpleSAML\OpenID\Cbor\Values\IntegerValue;
use SimpleSAML\OpenID\Cbor\Values\MapEntry;
use SimpleSAML\OpenID\Cbor\Values\MapValue;
use SimpleSAML\OpenID\Cbor\Values\TaggedValue;
use SimpleSAML\OpenID\Cose\CoseAlgorithmEnum;
use SimpleSAML\OpenID\Cose\CoseKey;
use SimpleSAML\OpenID\Cose\CoseSign1;
use SimpleSAML\OpenID\Cose\CoseSign1Verifier;
use SimpleSAML\OpenID\Cose\HeaderParameterEnum;
use SimpleSAML\OpenID\Cose\ProtectedHeader;
use SimpleSAML\OpenID\Exceptions\CborException;
use SimpleSAML\OpenID\Exceptions\CoseException;
use SimpleSAML\OpenID\Helpers;
use SimpleSAML\OpenID\Jwk\JwkDecorator;
use SimpleSAML\OpenID\X509\Certificate;
use SimpleSAML\OpenID\X509\CertificateChain;
use SimpleSAML\OpenID\X509\Factories\CertificateFactory;
use Throwable;

/**
 * Reads COSE_Sign1 messages, and signs new ones.
 *
 * @see \SimpleSAML\Test\OpenID\Cose\Factories\CoseSign1FactoryTest
 */
class CoseSign1Factory
{
    public function __construct(
        protected readonly Decoder $cborDecoder,
        protected readonly CoseKeyFactory $coseKeyFactory,
        protected readonly Helpers $helpers,
    ) {
    }


    /**
     * Reads a message, tagged or not. Its signature is not checked here, see CoseSign1Verifier.
     *
     * @throws \SimpleSAML\OpenID\Exceptions\CoseException
     */
    public function fromCbor(string $bytes): CoseSign1
    {
        $budget = $this->cborDecoder->newBudget();

        try {
            $value = $this->cborDecoder->decode($bytes, $budget);
        } catch (CborException $cborException) {
            throw new CoseException(
                'A COSE_Sign1 is not the CBOR it has to be: ' . $cborException->getMessage(),
                (int)$cborException->getCode(),
                $cborException,
            );
        }

        return $this->fromCborValue($value, $budget);
    }


    /**
     * Reads a message which is a part of decoded data, tagged or not.
     *
     * @param \SimpleSAML\OpenID\Cbor\DecodingBudget $budget The one the data was decoded with, which the protected
     * header is taken from as well.
     * @throws \SimpleSAML\OpenID\Exceptions\CoseException
     */
    public function fromCborValue(CborValueInterface $value, DecodingBudget $budget): CoseSign1
    {
        $isTagged = $value instanceof TaggedValue && $value->getTag() === TagEnum::CoseSign1;
        $message = $isTagged ? $value->getContent() : $value;

        if (!$message instanceof ArrayValue || count($message) !== 4) {
            throw new CoseException('A COSE_Sign1 is not an array of four values.');
        }

        [$protectedHeader, $unprotectedHeader, $payload, $signature] = $message->getValues();

        if (!$protectedHeader instanceof ByteString) {
            throw new CoseException('The protected header of a COSE_Sign1 is not a byte string.');
        }

        if (!$unprotectedHeader instanceof MapValue) {
            throw new CoseException('The unprotected header of a COSE_Sign1 is not a map.');
        }

        if (!$payload instanceof ByteString) {
            throw new CoseException('A COSE_Sign1 has no payload in it, or it is not a byte string.');
        }

        if (!$signature instanceof ByteString) {
            throw new CoseException('The signature of a COSE_Sign1 is not a byte string.');
        }

        return new CoseSign1(
            ProtectedHeader::fromBytes($protectedHeader->getValue(), $this->cborDecoder, $budget),
            $unprotectedHeader,
            $payload->getValue(),
            $signature->getValue(),
            $isTagged,
        );
    }


    /**
     * Signs the payload with the algorithm of the key's curve (CurveEnum::getAlgorithm()), which is in the protected
     * header, with the hash of the certificate if there is one.
     *
     * @param \SimpleSAML\OpenID\Jwk\JwkDecorator $signingKey The private key, held to
     * CoseKeyFactory::fromPrivateJwk().
     * @param ?\SimpleSAML\OpenID\X509\CertificateChain $x5chain The certificates for the unprotected "x5chain" header
     * parameter. Whether the first one is that of the signing key is not checked here.
     * @param bool $hasX5t Whether the SHA-256 hash of the first certificate, if there is one, goes into the protected
     * header, as "x5t". Without it the signature does not cover which certificate it is, and another one of the same
     * key can take its place. RFC 9360 section 2 has the certificate protected, so this is only to be turned off for a
     * message whose own specification has no "x5t", or which has the certificate in $externalAad.
     * @param ?string $keyId The octets for the unprotected "kid" header parameter.
     * @param string $externalAad Data the signature covers that is not put in the message.
     * @throws \SimpleSAML\OpenID\Exceptions\CoseException
     */
    public function sign(
        string $payload,
        #[\SensitiveParameter]
        JwkDecorator $signingKey,
        ?CertificateChain $x5chain = null,
        bool $hasX5t = true,
        ?string $keyId = null,
        string $externalAad = '',
        bool $isTagged = false,
    ): CoseSign1 {
        /** @var array<string,mixed> $privateJwk */
        $privateJwk = $signingKey->jwk()->all();
        $publicKey = $this->coseKeyFactory->fromPrivateJwk($privateJwk);
        $algorithm = $publicKey->getCurve()->getAlgorithm();

        $protected = [new MapEntry(HeaderParameterEnum::Algorithm->value, new IntegerValue($algorithm->value))];
        $unprotected = [];

        if (is_string($keyId)) {
            $unprotected[] = new MapEntry(HeaderParameterEnum::KeyId->value, new ByteString($keyId));
        }

        if ($x5chain instanceof CertificateChain) {
            $unprotected[] = new MapEntry(HeaderParameterEnum::X5chain->value, $this->getX5chainValue($x5chain));

            if ($hasX5t) {
                $protected[] = new MapEntry(HeaderParameterEnum::X5t->value, new ArrayValue(
                    new IntegerValue(CoseSign1Verifier::HASH_ALGORITHM_SHA256),
                    new ByteString(hash('sha256', $x5chain->getLeaf()->getDer(), true)),
                ));
            }
        }

        $protectedHeader = ProtectedHeader::fromParameters(new MapValue(...$protected));

        return new CoseSign1(
            $protectedHeader,
            new MapValue(...$unprotected),
            $payload,
            $this->createSignature(
                CoseSign1::encodeSignatureInput($protectedHeader->getBytes(), $payload, $externalAad),
                $publicKey,
                $algorithm,
                $privateJwk['d'] ?? null,
            ),
            $isTagged,
        );
    }


    /**
     * RFC 9360 section 2: one certificate is a byte string, more of them an array of byte strings.
     *
     * @throws \SimpleSAML\OpenID\Exceptions\CoseException For more certificates than CoseSign1::getX5chain() reads.
     */
    protected function getX5chainValue(CertificateChain $x5chain): CborValueInterface
    {
        if (count($x5chain->getCertificates()) > CertificateFactory::MAX_CHAIN_LENGTH) {
            throw new CoseException(
                sprintf(
                    'A certificate chain of more than %d certificates is not put in a COSE_Sign1.',
                    CertificateFactory::MAX_CHAIN_LENGTH,
                ),
            );
        }

        $certificates = array_map(
            static fn(Certificate $certificate): ByteString => new ByteString($certificate->getDer()),
            $x5chain->getCertificates(),
        );

        return count($certificates) === 1 ? $certificates[0] : new ArrayValue(...$certificates);
    }


    /**
     * Through web-token, which gives an ECDSA signature in the form COSE has it in, the same as JOSE's. It gets a JWK
     * of the key material alone, which fromPrivateJwk() found to belong together.
     *
     * @throws \SimpleSAML\OpenID\Exceptions\CoseException
     */
    protected function createSignature(
        string $signatureInput,
        CoseKey $publicKey,
        CoseAlgorithmEnum $algorithm,
        #[\SensitiveParameter]
        mixed $privateKey,
    ): string {
        $jwk = new JWK([...$publicKey->toJwk($this->helpers), 'd' => $privateKey]);

        try {
            $signer = $algorithm === CoseAlgorithmEnum::EdDSA ?
            new Ed25519() :
            $algorithm->getSignatureAlgorithm()->instance();
            $signature = $signer->sign($jwk, $signatureInput);
        } catch (Throwable $throwable) {
            throw new CoseException('Unable to sign a COSE_Sign1.', (int)$throwable->getCode(), $throwable);
        }

        if (strlen($signature) !== $algorithm->getSignatureOctets()) {
            throw new CoseException('Unable to sign a COSE_Sign1: the signature is not of its length.');
        }

        return $signature;
    }
}
