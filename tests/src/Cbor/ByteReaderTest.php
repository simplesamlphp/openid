<?php

declare(strict_types=1);

namespace SimpleSAML\Test\OpenID\Cbor;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use SimpleSAML\OpenID\Cbor\ByteReader;
use SimpleSAML\OpenID\Exceptions\CborException;

#[CoversClass(ByteReader::class)]
final class ByteReaderTest extends TestCase
{
    public function testReadsFromTheStartToTheEnd(): void
    {
        $reader = new ByteReader('abcde');

        $this->assertSame('ab', $reader->read(2));
        $this->assertSame('', $reader->read(0));
        $this->assertSame(2, $reader->getOffset());
        $this->assertSame(3, $reader->getRemaining());
        $this->assertSame('cde', $reader->read(3));
        $this->assertSame('bcde', $reader->getReadSince(1));
        $this->assertSame(0, $reader->getRemaining());
    }


    #[TestWith([3])]
    #[TestWith([PHP_INT_MAX])]
    #[TestWith([-1])]
    public function testRefusesALengthTheDataDoesNotHave(int $length): void
    {
        $reader = new ByteReader('abc');
        $reader->read(1);

        $this->expectException(CborException::class);

        $reader->read($length);
    }
}
