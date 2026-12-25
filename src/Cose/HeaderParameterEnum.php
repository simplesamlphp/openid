<?php

declare(strict_types=1);

namespace SimpleSAML\OpenID\Cose;

/**
 * The header parameters this library knows, by their labels: RFC 9052 section 3.1, which has the countersignature from
 * RFC 8152, and RFC 9360 section 2 for the last two.
 */
enum HeaderParameterEnum: int
{
    case Algorithm = 1;

    case Critical = 2;

    case KeyId = 4;

    case Countersignature = 7;

    case X5chain = 33;

    case X5t = 34;
}
