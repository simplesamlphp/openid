<?php

declare(strict_types=1);

namespace SimpleSAML\Test\OpenID\Cose;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SimpleSAML\OpenID\Cose\EcdsaSignature;
use SimpleSAML\OpenID\Exceptions\CoseException;
use SpomkyLabs\Pki\ASN1\Type\Constructed\Sequence;
use SpomkyLabs\Pki\ASN1\Type\Primitive\Integer;

#[CoversClass(EcdsaSignature::class)]
final class EcdsaSignatureTest extends TestCase
{
    /**
     * @return iterable<string,array{string, string, int}>
     */
    public static function signatureProvider(): iterable
    {
        yield 'one octet each' => ['01', '02', 32];
        yield 'zero' => ['00', '00', 32];
        yield 'a first bit set' => ['80', 'ff', 32];
        yield 'integers of 15 octets' => [str_repeat('11', 15), str_repeat('99', 15), 32];
        yield 'integers of 16 octets' => [str_repeat('11', 16), str_repeat('99', 16), 32];
        yield 'the full length, first bits set' => [str_repeat('ff', 32), str_repeat('ff', 32), 32];
        yield 'a sequence of 127 octets' => [str_repeat('11', 66), str_repeat('11', 57), 66];
        yield 'a sequence of 128 octets' => [str_repeat('11', 66), str_repeat('11', 58), 66];
        yield 'a sequence of 129 octets' => [str_repeat('11', 66), str_repeat('11', 59), 66];
        yield 'the full length on P-521' => ['01' . str_repeat('ff', 65), '01' . str_repeat('ff', 65), 66];
    }


    /**
     * Held to the DER pki-framework writes.
     */
    #[DataProvider('signatureProvider')]
    public function testIsConvertedToDer(string $r, string $s, int $octets): void
    {
        $signature = hex2bin(str_pad($r, 2 * $octets, '0', STR_PAD_LEFT) . str_pad($s, 2 * $octets, '0', STR_PAD_LEFT));
        $expected = Sequence::create(
            Integer::create(gmp_strval(gmp_init($r, 16))),
            Integer::create(gmp_strval(gmp_init($s, 16))),
        )->toDER();

        $this->assertSame(bin2hex($expected), bin2hex((new EcdsaSignature((string)$signature, $octets))->toDer()));
    }


    public function testRefusesAnotherLength(): void
    {
        $this->expectException(CoseException::class);
        $this->expectExceptionMessage('64 octets');

        new EcdsaSignature(str_repeat("\1", 63), 32);
    }
}
