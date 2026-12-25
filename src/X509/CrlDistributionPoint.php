<?php

declare(strict_types=1);

namespace SimpleSAML\OpenID\X509;

/**
 * One entry of the CRL distribution points extension (RFC 5280 section 4.2.1.13).
 */
class CrlDistributionPoint
{
    /**
     * @param list<string> $uris The URIs of its full name.
     * @param bool $hasOtherNames Whether it has another name, beside a URI or instead of one: one of another type, or
     * one relative to the name of the CRL's issuer.
     * @param bool $hasReasons Whether it has a list of reasons for a revocation, to which its CRL is limited then. The
     * list may be empty.
     * @param bool $hasCrlIssuer Whether it names an issuer of the CRL.
     */
    public function __construct(
        public readonly array $uris,
        public readonly bool $hasOtherNames,
        public readonly bool $hasReasons,
        public readonly bool $hasCrlIssuer,
    ) {
    }
}
