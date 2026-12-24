<?php

declare(strict_types=1);

namespace SimpleSAML\OpenID\Cbor\Values;

interface CborValueInterface
{
    /**
     * The value in the core deterministic encoding of RFC 8949 section 4.2.1: every argument in its shortest form,
     * lengths definite, and the keys of every map in the bytewise order of their encodings. An embedded data item
     * which was decoded is the one exception, see EmbeddedCbor.
     */
    public function toCbor(): string;
}
