<?php

declare(strict_types=1);

namespace SimpleSAML\Test\OpenID\Cbor;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use SimpleSAML\OpenID\Cbor\MajorTypeEnum;
use SimpleSAML\OpenID\Exceptions\CborException;

#[CoversClass(MajorTypeEnum::class)]
final class MajorTypeEnumTest extends TestCase
{
    /**
     * @return iterable<string,array{int, string}>
     */
    public static function argumentProvider(): iterable
    {
        yield 'the largest in the initial byte' => [23, '17'];
        yield 'the smallest in one octet' => [24, '1818'];
        yield 'the largest in one octet' => [255, '18ff'];
        yield 'the smallest in two octets' => [256, '190100'];
        yield 'the largest in two octets' => [65535, '19ffff'];
        yield 'the smallest in four octets' => [65536, '1a00010000'];
        yield 'the largest in four octets' => [4294967295, '1affffffff'];
        yield 'the smallest in eight octets' => [4294967296, '1b0000000100000000'];
        yield 'the largest PHP has an int for' => [PHP_INT_MAX, '1b7fffffffffffffff'];
    }


    #[DataProvider('argumentProvider')]
    public function testEncodesTheArgumentInItsShortestForm(int $argument, string $expected): void
    {
        $this->assertSame($expected, bin2hex(MajorTypeEnum::UnsignedInteger->encodeHead($argument)));
    }


    public function testPutsTheMajorTypeInTheHighOrderBits(): void
    {
        $this->assertSame(
            ['01', '21', '41', '61', '81', 'a1', 'c1', 'e1'],
            array_map(
                static fn(MajorTypeEnum $majorType): string => bin2hex($majorType->encodeHead(1)),
                MajorTypeEnum::cases(),
            ),
        );
    }


    public function testRefusesANegativeArgument(): void
    {
        $this->expectException(CborException::class);

        MajorTypeEnum::Array->encodeHead(-1);
    }


    /**
     * In two octets, 24 to 31 would not be well-formed (RFC 8949 section 3.3), and longer ones are floating-point
     * numbers. 32 to 255 would be, and are not supported.
     */
    #[TestWith([24])]
    #[TestWith([32])]
    #[TestWith([256])]
    public function testRefusesASimpleValueOutsideTheInitialOctet(int $argument): void
    {
        $this->assertSame('f7', bin2hex(MajorTypeEnum::SimpleOrFloat->encodeHead(23)));

        $this->expectException(CborException::class);
        $this->expectExceptionMessage('simple values');

        MajorTypeEnum::SimpleOrFloat->encodeHead($argument);
    }
}
