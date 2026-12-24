<?php

declare(strict_types=1);

namespace SimpleSAML\OpenID\Cbor;

/**
 * The CBOR tags this library reads and writes, by the number each is registered under.
 */
enum TagEnum: int
{
    /**
     * A date and time as text (RFC 8949 section 3.4.1).
     */
    case DateTime = 0;

    /**
     * A COSE_Sign1 (RFC 9052 section 4.2).
     */
    case CoseSign1 = 18;

    /**
     * A data item encoded in a byte string (RFC 8949 section 3.4.5.1).
     */
    case EmbeddedCbor = 24;

    /**
     * A date without a time as text (RFC 8943 section 2.1).
     */
    case FullDate = 1004;
}
