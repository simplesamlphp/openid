<?php

declare(strict_types=1);

namespace SimpleSAML\OpenID\Cose;

use SimpleSAML\OpenID\Cbor\TagEnum;
use SimpleSAML\OpenID\Cbor\Values\ArrayValue;
use SimpleSAML\OpenID\Cbor\Values\ByteString;
use SimpleSAML\OpenID\Cbor\Values\CborValueInterface;
use SimpleSAML\OpenID\Cbor\Values\IntegerValue;
use SimpleSAML\OpenID\Cbor\Values\MapValue;
use SimpleSAML\OpenID\Cbor\Values\TaggedValue;
use SimpleSAML\OpenID\Cbor\Values\TextString;
use SimpleSAML\OpenID\Exceptions\CoseException;
use SimpleSAML\OpenID\X509\Factories\CertificateFactory;

/**
 * A COSE_Sign1 (RFC 9052 section 4.2) with its payload in it. Build one with Factories\CoseSign1Factory.
 *
 * What is read from it is only a claim until CoseSign1Verifier::verify() accepts it, and the unprotected header is
 * not covered by the signature even then.
 *
 * @see \SimpleSAML\Test\OpenID\Cose\CoseSign1Test
 */
class CoseSign1
{
    /**
     * @throws \SimpleSAML\OpenID\Exceptions\CoseException When a header parameter is in both buckets, which RFC 9052
     * section 3 has applications check for.
     */
    public function __construct(
        protected readonly ProtectedHeader $protectedHeader,
        protected readonly MapValue $unprotectedHeader,
        protected readonly string $payload,
        protected readonly string $signature,
        protected readonly bool $isTagged = false,
    ) {
        foreach ($protectedHeader->getParameters()->getEntries() as $entry) {
            if ($unprotectedHeader->has($entry->getKey())) {
                throw new CoseException('A COSE header parameter is both protected and unprotected.');
            }
        }
    }


    public function getProtectedHeader(): MapValue
    {
        return $this->protectedHeader->getParameters();
    }


    public function getUnprotectedHeader(): MapValue
    {
        return $this->unprotectedHeader;
    }


    public function getPayload(): string
    {
        return $this->payload;
    }


    public function getSignature(): string
    {
        return $this->signature;
    }


    /**
     * Whether the tag 18 is around it.
     */
    public function isTagged(): bool
    {
        return $this->isTagged;
    }


    /**
     * A header parameter of either bucket; null when neither has it.
     */
    public function getHeaderParameter(int|string $label): ?CborValueInterface
    {
        return $this->getProtectedHeader()->get($label) ?? $this->unprotectedHeader->get($label);
    }


    /**
     * The algorithm the protected header names.
     *
     * @throws \SimpleSAML\OpenID\Exceptions\CoseException When it names none, which includes naming one in the
     * unprotected header only (RFC 9052 section 3.1 has it authenticated), or one CoseAlgorithmEnum does not have.
     */
    public function getAlgorithm(): CoseAlgorithmEnum
    {
        $algorithm = $this->getProtectedHeader()->get(HeaderParameterEnum::Algorithm->value);

        if (is_null($algorithm)) {
            throw new CoseException('The protected header of a COSE_Sign1 names no algorithm.');
        }

        return ($algorithm instanceof IntegerValue ? CoseAlgorithmEnum::tryFrom($algorithm->getValue()) : null) ??
        throw new CoseException('The algorithm of a COSE_Sign1 is not supported.');
    }


    /**
     * The labels the "crit" header parameter lists; none without it.
     *
     * @return list<int|string>
     * @throws \SimpleSAML\OpenID\Exceptions\CoseException When it is in the unprotected header, or is not a non-empty
     * array of labels, each of a parameter in the protected header (RFC 9052 section 3.1).
     */
    public function getCriticalLabels(): array
    {
        if ($this->unprotectedHeader->has(HeaderParameterEnum::Critical->value)) {
            throw new CoseException('The "crit" header parameter of a COSE_Sign1 is not protected.');
        }

        $critical = $this->getProtectedHeader()->get(HeaderParameterEnum::Critical->value);

        if (is_null($critical)) {
            return [];
        }

        $labels = [];

        foreach ($critical instanceof ArrayValue ? $critical->getValues() : [] as $label) {
            if (!$label instanceof IntegerValue && !$label instanceof TextString) {
                throw new CoseException('The "crit" header parameter of a COSE_Sign1 lists something but a label.');
            }

            if (!$this->getProtectedHeader()->has($label->getValue())) {
                throw new CoseException(
                    'The "crit" header parameter of a COSE_Sign1 lists a parameter the protected header does not have.',
                );
            }

            $labels[] = $label->getValue();
        }

        if ($labels === []) {
            throw new CoseException('The "crit" header parameter of a COSE_Sign1 is not a non-empty array.');
        }

        return $labels;
    }


    /**
     * The key identifier, a hint and nothing more (RFC 9052 section 3.1); null without one.
     *
     * @throws \SimpleSAML\OpenID\Exceptions\CoseException
     */
    public function getKeyId(): ?string
    {
        $keyId = $this->getHeaderParameter(HeaderParameterEnum::KeyId->value);

        if (!is_null($keyId) && !$keyId instanceof ByteString) {
            throw new CoseException('The "kid" header parameter of a COSE_Sign1 is not a byte string.');
        }

        return $keyId?->getValue();
    }


    /**
     * The certificates of the "x5chain" header parameter in DER, the leaf first, as they came: nothing about them is
     * checked. X509\Factories\CertificateFactory::chainFromDer() reads them. An array of one is taken too, although
     * RFC 9360 section 2 has a lone certificate outside an array, because implementations write it. Null without the
     * parameter.
     *
     * @return ?non-empty-list<string>
     * @throws \SimpleSAML\OpenID\Exceptions\CoseException
     */
    public function getX5chain(): ?array
    {
        $x5chain = $this->getHeaderParameter(HeaderParameterEnum::X5chain->value);

        if (is_null($x5chain)) {
            return null;
        }

        $certificates = [];

        foreach ($x5chain instanceof ArrayValue ? $x5chain->getValues() : [$x5chain] as $certificate) {
            if (!$certificate instanceof ByteString) {
                throw new CoseException(
                    'The "x5chain" header parameter of a COSE_Sign1 holds something but byte strings.',
                );
            }

            $certificates[] = $certificate->getValue();
        }

        if ($certificates === [] || count($certificates) > CertificateFactory::MAX_CHAIN_LENGTH) {
            throw new CoseException(
                sprintf(
                    'The "x5chain" header parameter of a COSE_Sign1 does not hold 1 to %d certificates.',
                    CertificateFactory::MAX_CHAIN_LENGTH,
                ),
            );
        }

        return $certificates;
    }


    /**
     * What the signature is computed over: the encoded Sig_structure of RFC 9052 section 4.4. A protected header
     * without parameters goes into it as an empty byte string, in whichever of its two forms it was received.
     */
    public function getSignatureInput(string $externalAad = ''): string
    {
        return self::encodeSignatureInput(
            count($this->getProtectedHeader()) === 0 ? '' : $this->protectedHeader->getBytes(),
            $this->payload,
            $externalAad,
        );
    }


    public static function encodeSignatureInput(
        string $protectedHeaderBytes,
        string $payload,
        string $externalAad,
    ): string {
        return (new ArrayValue(
            new TextString('Signature1'),
            new ByteString($protectedHeaderBytes),
            new ByteString($externalAad),
            new ByteString($payload),
        ))->toCbor();
    }


    /**
     * The certificate hash of the "x5t" header parameter, the algorithm and the value; null without the parameter.
     *
     * @return ?array{int|string, string}
     * @throws \SimpleSAML\OpenID\Exceptions\CoseException
     */
    public function getX5t(): ?array
    {
        $x5t = $this->getHeaderParameter(HeaderParameterEnum::X5t->value);

        if (is_null($x5t)) {
            return null;
        }

        $values = $x5t instanceof ArrayValue ? $x5t->getValues() : [];
        $algorithm = $values[0] ?? null;
        $hash = $values[1] ?? null;

        if (
            count($values) !== 2 ||
            (!$algorithm instanceof IntegerValue && !$algorithm instanceof TextString) ||
            !$hash instanceof ByteString
        ) {
            throw new CoseException(
                'The "x5t" header parameter of a COSE_Sign1 is not a hash algorithm and a hash value.',
            );
        }

        return [$algorithm->getValue(), $hash->getValue()];
    }


    public function toCborValue(): CborValueInterface
    {
        $message = new ArrayValue(
            new ByteString($this->protectedHeader->getBytes()),
            $this->unprotectedHeader,
            new ByteString($this->payload),
            new ByteString($this->signature),
        );

        return $this->isTagged ? new TaggedValue(TagEnum::CoseSign1, $message) : $message;
    }
}
