<?php

declare(strict_types=1);

namespace SimpleSAML\OpenID\SdJwt\Factories;

use SimpleSAML\OpenID\Codebooks\HashAlgorithmsEnum;
use SimpleSAML\OpenID\Codebooks\SdJwtDisclosureType;
use SimpleSAML\OpenID\Exceptions\SdJwtException;
use SimpleSAML\OpenID\Helpers;
use SimpleSAML\OpenID\SdJwt\Disclosure;

/**
 * @see \SimpleSAML\Test\OpenID\SdJwt\Factories\DisclosureFactoryTest
 */
class DisclosureFactory
{
    public function __construct(
        protected readonly Helpers $helpers,
    ) {
    }


    /**
     * @param array<non-empty-string|int> $path As in \SimpleSAML\OpenID\SdJwt\Disclosure.
     * @param string[] $saltBlacklist
     * @throws \SimpleSAML\OpenID\Exceptions\OpenIdException
     */
    public function build(
        mixed $value,
        ?string $name = null,
        ?string $salt = null,
        array $path = [],
        HashAlgorithmsEnum $selectiveDisclosureAlgorithm = HashAlgorithmsEnum::SHA_256,
        array $saltBlacklist = [],
    ): Disclosure {

        $salt ??= $this->helpers->random()->string(
            blacklist: $saltBlacklist,
        );

        return new Disclosure(
            $this->helpers,
            $salt,
            $value,
            $name,
            $path,
            $selectiveDisclosureAlgorithm,
        );
    }


    /**
     * Build a disclosure from the form it has in a token, between the tildes. It keeps that form, so its digest and the
     * token it is put in are the same as those it came from.
     *
     * @param array<non-empty-string|int> $path Where it belongs, if known. The token says it with the digest.
     * @throws \SimpleSAML\OpenID\Exceptions\SdJwtException If it isn't a disclosure of an object property or of an
     * array element (RFC 9901, sections 4.2.1 and 4.2.2).
     */
    public function fromEncoded(
        string $encoded,
        array $path = [],
        HashAlgorithmsEnum $selectiveDisclosureAlgorithm = HashAlgorithmsEnum::SHA_256,
    ): Disclosure {
        $elements = Disclosure::decode($this->helpers, $encoded);

        $isObjectProperty = count($elements) === 3;
        $salt = $elements[0] ?? null;
        $name = $isObjectProperty ? $elements[1] : null;

        if (
            (!$isObjectProperty && count($elements) !== 2) ||
            !is_string($salt) ||
            ($isObjectProperty && !is_string($name))
        ) {
            throw new SdJwtException('Disclosure is not a salt, an optional claim name and a value.');
        }

        return new Disclosure(
            $this->helpers,
            $salt,
            $elements[count($elements) - 1],
            $name,
            $path,
            $selectiveDisclosureAlgorithm,
            $encoded,
        );
    }


    /**
     * @param array<non-empty-string|int> $path
     * @param string[] $saltBlacklist
     * @throws \SimpleSAML\OpenID\Exceptions\OpenIdException
     */
    public function buildDecoy(
        SdJwtDisclosureType $sdJwtDisclosureType,
        array $path,
        HashAlgorithmsEnum $selectiveDisclosureAlgorithm = HashAlgorithmsEnum::SHA_256,
        array $saltBlacklist = [],
    ): Disclosure {
        $salt = $this->helpers->random()->string(blacklist: $saltBlacklist);
        $value = $this->helpers->random()->string();
        $name = $this->helpers->random()->string();

        if ($sdJwtDisclosureType === SdJwtDisclosureType::ArrayElement) {
            $name = null;
            if ($path === []) {
                $path = [
                    $this->helpers->random()->string(),
                ];
            }
        }

        return $this->build(
            $value,
            $name,
            $salt,
            $path,
            $selectiveDisclosureAlgorithm,
        );
    }
}
