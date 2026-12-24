<?php

declare(strict_types=1);

namespace SimpleSAML\OpenID\Cose;

use SimpleSAML\OpenID\Exceptions\CoseException;

/**
 * An ECDSA signature as COSE and JOSE carry it, the integers r and s in the curve's full length one after the other
 * (RFC 9053 section 2.1), converted to the DER structure OpenSSL verifies (RFC 3279 section 2.2.3).
 *
 * The library's own conversion rather than the one of web-token's ES256, ES384 and ES512: that one writes the length
 * of a sequence of exactly 128 octets, which a P-521 signature can have, in the short form that ends at 127.
 *
 * @see \SimpleSAML\Test\OpenID\Cose\EcdsaSignatureTest
 */
class EcdsaSignature
{
    /**
     * @param int $integerOctets The length of each of the two integers.
     * @throws \SimpleSAML\OpenID\Exceptions\CoseException
     */
    public function __construct(
        protected readonly string $signature,
        protected readonly int $integerOctets,
    ) {
        if (strlen($signature) !== 2 * $integerOctets) {
            throw new CoseException(sprintf('An ECDSA signature does not have %d octets.', 2 * $integerOctets));
        }
    }


    public function toDer(): string
    {
        $integers = $this->encodeInteger(substr($this->signature, 0, $this->integerOctets)) .
        $this->encodeInteger(substr($this->signature, $this->integerOctets));

        return "\x30" . $this->encodeLength(strlen($integers)) . $integers;
    }


    /**
     * An unsigned integer in the fewest octets that keep its first bit, the sign, unset (X.690 section 8.3).
     */
    protected function encodeInteger(string $octets): string
    {
        $octets = ltrim($octets, "\0");

        if ($octets === '' || ord($octets[0]) > 0x7f) {
            $octets = "\0" . $octets;
        }

        return "\x02" . $this->encodeLength(strlen($octets)) . $octets;
    }


    /**
     * In one octet up to 127, and in a second one after 0x81 from there up to 255 (X.690 section 8.1.3), which no
     * signature here comes near.
     */
    protected function encodeLength(int $length): string
    {
        return $length > 0x7f ? pack('CC', 0x81, $length) : pack('C', $length);
    }
}
