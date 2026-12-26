<?php

declare(strict_types=1);

namespace SimpleSAML\OpenID\VerifiableCredentials\Mdoc;

/**
 * The digest algorithms of a mobile security object, by the name its "digestAlgorithm" has for each.
 *
 * @see \SimpleSAML\Test\OpenID\VerifiableCredentials\Mdoc\DigestAlgorithmEnumTest
 */
enum DigestAlgorithmEnum: string
{
    case Sha256 = 'SHA-256';

    case Sha384 = 'SHA-384';

    case Sha512 = 'SHA-512';


    /**
     * The digest as octets.
     */
    public function digest(string $data): string
    {
        return hash(
            match ($this) {
                self::Sha256 => 'sha256',
                self::Sha384 => 'sha384',
                self::Sha512 => 'sha512',
            },
            $data,
            true,
        );
    }


    /**
     * The length of a digest.
     */
    public function getOctets(): int
    {
        return match ($this) {
            self::Sha256 => 32,
            self::Sha384 => 48,
            self::Sha512 => 64,
        };
    }
}
