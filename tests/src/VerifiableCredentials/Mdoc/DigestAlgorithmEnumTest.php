<?php

declare(strict_types=1);

namespace SimpleSAML\Test\OpenID\VerifiableCredentials\Mdoc;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use SimpleSAML\OpenID\VerifiableCredentials\Mdoc\DigestAlgorithmEnum;

#[CoversClass(DigestAlgorithmEnum::class)]
final class DigestAlgorithmEnumTest extends TestCase
{
    /**
     * The digest of "abc" starts as FIPS 180-2 appendices B.1, C.1 and D.1 have it.
     */
    #[TestWith(['SHA-256', 32, 'ba7816bf8f01cfea'])]
    #[TestWith(['SHA-384', 48, 'cb00753f45a35e8b'])]
    #[TestWith(['SHA-512', 64, 'ddaf35a193617aba'])]
    public function testDigestsUnderItsName(string $name, int $octets, string $start): void
    {
        $digestAlgorithm = DigestAlgorithmEnum::from($name);
        $digest = $digestAlgorithm->digest('abc');

        $this->assertSame($octets, $digestAlgorithm->getOctets());
        $this->assertSame($octets, strlen($digest));
        $this->assertStringStartsWith($start, bin2hex($digest));
    }
}
