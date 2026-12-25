<?php

declare(strict_types=1);

namespace SimpleSAML\OpenID\Cose;

use SimpleSAML\OpenID\Cbor\Decoder;
use SimpleSAML\OpenID\Cbor\DecodingBudget;
use SimpleSAML\OpenID\Cbor\Values\MapValue;
use SimpleSAML\OpenID\Exceptions\CborException;
use SimpleSAML\OpenID\Exceptions\CoseException;

/**
 * The protected header of a COSE message: its parameters, and the octets the signature covers them in. One is always
 * made from the other, so what is read from the parameters is what was signed.
 *
 * @see \SimpleSAML\Test\OpenID\Cose\ProtectedHeaderTest
 */
class ProtectedHeader
{
    protected function __construct(
        protected readonly MapValue $parameters,
        protected readonly string $bytes,
    ) {
    }


    /**
     * The header of a message to sign, in the deterministic encoding, but for an EmbeddedCbor which was decoded: it
     * keeps the octets it came in. Without parameters it is an empty byte string (RFC 9052 section 3).
     */
    public static function fromParameters(MapValue $parameters): self
    {
        return new self($parameters, count($parameters) === 0 ? '' : $parameters->toCbor());
    }


    /**
     * The header of a received message. RFC 9052 section 3: an empty byte string and an encoded empty map are both a
     * header without parameters.
     *
     * @param \SimpleSAML\OpenID\Cbor\DecodingBudget $budget The one the message was decoded with.
     * @throws \SimpleSAML\OpenID\Exceptions\CoseException
     */
    public static function fromBytes(string $bytes, Decoder $cborDecoder, DecodingBudget $budget): self
    {
        if ($bytes === '') {
            return new self(new MapValue(), $bytes);
        }

        try {
            $parameters = $cborDecoder->decode($bytes, $budget);
        } catch (CborException $cborException) {
            throw new CoseException(
                'The protected header of a COSE_Sign1 is not the CBOR it has to be: ' . $cborException->getMessage(),
                (int)$cborException->getCode(),
                $cborException,
            );
        }

        if (!$parameters instanceof MapValue) {
            throw new CoseException('The protected header of a COSE_Sign1 is not a map.');
        }

        return new self($parameters, $bytes);
    }


    public function getParameters(): MapValue
    {
        return $this->parameters;
    }


    /**
     * The octets as they were received or are sent, without the byte string around them.
     */
    public function getBytes(): string
    {
        return $this->bytes;
    }
}
