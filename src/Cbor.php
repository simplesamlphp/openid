<?php

declare(strict_types=1);

namespace SimpleSAML\OpenID;

use SimpleSAML\OpenID\Cbor\Decoder;
use SimpleSAML\OpenID\Cbor\DecodingLimits;

/**
 * Entry point for the CBOR tools (RFC 8949), for the part of CBOR that COSE and ISO mdoc credentials use: integers,
 * byte and text strings, arrays, maps with integer and text keys, false, true and null, and the tags 0 (date and
 * time), 18 (COSE_Sign1), 24 (embedded CBOR) and 1004 (date).
 *
 * A value is built from the classes of the Cbor\Values namespace, and encoded by its own toCbor(). A value is read
 * with decoder(), within the given limits.
 *
 * @see \SimpleSAML\Test\OpenID\CborTest
 */
class Cbor
{
    protected ?Decoder $decoder = null;


    public function __construct(
        protected readonly DecodingLimits $decodingLimits = new DecodingLimits(),
    ) {
    }


    public function decoder(): Decoder
    {
        return $this->decoder ??= new Decoder($this->decodingLimits);
    }
}
