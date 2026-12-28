<?php

declare(strict_types=1);

namespace SimpleSAML\OpenID\Federation\Claims;

use JsonSerializable;
use SimpleSAML\OpenID\Codebooks\ClaimsEnum;
use SimpleSAML\OpenID\Exceptions\InvalidValueException;
use SimpleSAML\OpenID\Utils\ValueFormatter;
use stdClass;

/**
 * The "naming_constraints" of a Subordinate Statement: OpenID Federation 1.0 section 6.2.2, with the domain name
 * syntax of RFC 5280 section 4.2.1.10.
 *
 * @see \SimpleSAML\Test\OpenID\Federation\Claims\NamingConstraintsClaimValueTest
 */
class NamingConstraintsClaimValue implements JsonSerializable
{
    /**
     * The scheme, host and optional port of an Entity Identifier, up to its path. RFC 3986 section 3.2.3 lets the
     * port be empty after its colon. Anything else before the path, such as user information, a backslash, a
     * percent-encoded octet or an IPv6 address, does not match: whatever follows could then be read as another host
     * than the one a constraint was compared with.
     */
    protected const HOST_PATTERN = '~^https?://(?<host>[A-Za-z0-9.-]+)(?::[0-9]*)?(?:/|$)~Di';

    /**
     * A domain name in the "preferred name syntax" of RFC 1034 section 3.5 as RFC 1123 section 2.1 modified it, in
     * lower case and without the dot which may end it. The last label is not one an IPv4 address could end with, in
     * any of the notations URL parsers take for one (decimal, or hexadecimal after "0x").
     */
    protected const DOMAIN_NAME_PATTERN = '~^(?=.{1,253}$)(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)*' .
    '(?![0-9]+$|0x[0-9a-f]*$)[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?$~D';


    /**
     * @var ?list<non-empty-string>
     */
    protected readonly ?array $permitted;

    /**
     * @var list<non-empty-string>
     */
    protected readonly array $excluded;


    /**
     * @param ?list<string> $permitted Names to permit, or null if the constraint does not have the "permitted"
     * member. With an empty array no name is permitted.
     * @param list<string> $excluded
     * @throws \SimpleSAML\OpenID\Exceptions\InvalidValueException
     */
    public function __construct(?array $permitted = null, array $excluded = [])
    {
        $this->permitted = is_null($permitted) ? null : array_map($this->prepareConstraint(...), $permitted);
        $this->excluded = array_map($this->prepareConstraint(...), $excluded);
    }


    /**
     * @return ?list<non-empty-string>
     */
    public function getPermitted(): ?array
    {
        return $this->permitted;
    }


    /**
     * @return list<non-empty-string>
     */
    public function getExcluded(): array
    {
        return $this->excluded;
    }


    /**
     * Whether the host of the Entity Identifier is within the permitted names, if those are stated, and not within
     * the excluded ones: "Any name matching a restriction in the excluded list is invalid, regardless of the
     * information appearing in the permitted list."
     *
     * An Entity Identifier whose host is not a fully qualified domain name does not satisfy any naming constraint.
     * RFC 5280 section 4.2.1.10 has a certificate rejected if a constraint applies to a URI without one, for example
     * one with an IP address. Which host a single label means depends on who resolves it.
     */
    public function isSatisfiedBy(string $entityIdentifier): bool
    {
        if (preg_match(self::HOST_PATTERN, $entityIdentifier, $matches) !== 1) {
            return false;
        }

        $host = $this->prepareDomainName($matches['host']);

        if (is_null($host) || !str_contains($host, '.')) {
            return false;
        }

        if ($this->isWithinAny($host, $this->excluded)) {
            return false;
        }

        return is_null($this->permitted) || $this->isWithinAny($host, $this->permitted);
    }


    /**
     * An object, since one without any name would be written as a JSON array otherwise.
     */
    public function jsonSerialize(): stdClass
    {
        $data = [];

        if (!is_null($this->permitted)) {
            $data[ClaimsEnum::Permitted->value] = $this->permitted;
        }

        if ($this->excluded !== []) {
            $data[ClaimsEnum::Excluded->value] = $this->excluded;
        }

        return (object)$data;
    }


    /**
     * @param list<non-empty-string> $constraints
     */
    protected function isWithinAny(string $host, array $constraints): bool
    {
        foreach ($constraints as $constraint) {
            // "When the domain name constraint begins with a period, it MAY be expanded with one or more labels", and
            // is not satisfied by the name after the period itself. Without a period, "it specifies a host".
            if (str_starts_with($constraint, '.') ? str_ends_with($host, $constraint) : $host === $constraint) {
                return true;
            }
        }

        return false;
    }


    /**
     * @return non-empty-string
     * @throws \SimpleSAML\OpenID\Exceptions\InvalidValueException
     */
    protected function prepareConstraint(string $constraint): string
    {
        $isSubtree = str_starts_with($constraint, '.');
        $domainName = $this->prepareDomainName($isSubtree ? substr($constraint, 1) : $constraint);

        // A top-level domain has one label only, so ".org" is a constraint, while a host called "org" is not.
        if (is_null($domainName) || (!$isSubtree && !str_contains($domainName, '.'))) {
            throw new InvalidValueException(sprintf(
                'Naming constraint %s is not a fully qualified domain name, with or without a leading period.',
                ValueFormatter::format($constraint),
            ));
        }

        return $isSubtree ? '.' . $domainName : $domainName;
    }


    /**
     * The domain name in the one spelling names are compared in, or null if it is not a domain name. DNS compares
     * names without regard to case, and a dot at the end only makes a name absolute.
     *
     * @return ?non-empty-string
     */
    protected function prepareDomainName(string $domainName): ?string
    {
        $domainName = strtolower($domainName);
        $domainName = str_ends_with($domainName, '.') ? substr($domainName, 0, -1) : $domainName;

        if ($domainName === '' || preg_match(self::DOMAIN_NAME_PATTERN, $domainName) !== 1) {
            return null;
        }

        return $domainName;
    }
}
