<?php

declare(strict_types=1);

namespace SimpleSAML\Test\OpenID\Cose;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use SimpleSAML\OpenID\Cbor\ByteReader;
use SimpleSAML\OpenID\Cbor\Decoder;
use SimpleSAML\OpenID\Cbor\DecodingBudget;
use SimpleSAML\OpenID\Cbor\DecodingLimits;
use SimpleSAML\OpenID\Cbor\MajorTypeEnum;
use SimpleSAML\OpenID\Cbor\Values\ArrayValue;
use SimpleSAML\OpenID\Cbor\Values\IntegerValue;
use SimpleSAML\OpenID\Cbor\Values\MapEntry;
use SimpleSAML\OpenID\Cbor\Values\MapValue;
use SimpleSAML\OpenID\Cose\ProtectedHeader;
use SimpleSAML\OpenID\Exceptions\CoseException;

#[CoversClass(ProtectedHeader::class)]
#[UsesClass(ArrayValue::class)]
#[UsesClass(ByteReader::class)]
#[UsesClass(Decoder::class)]
#[UsesClass(DecodingBudget::class)]
#[UsesClass(DecodingLimits::class)]
#[UsesClass(IntegerValue::class)]
#[UsesClass(MajorTypeEnum::class)]
#[UsesClass(MapEntry::class)]
#[UsesClass(MapValue::class)]
final class ProtectedHeaderTest extends TestCase
{
    private function read(string $hex): ProtectedHeader
    {
        $decoder = new Decoder();

        return ProtectedHeader::fromBytes((string)hex2bin($hex), $decoder, $decoder->newBudget());
    }


    public function testEncodesItsParameters(): void
    {
        $parameters = new MapValue(new MapEntry(4, new IntegerValue(0)), new MapEntry(1, new IntegerValue(-7)));
        $header = ProtectedHeader::fromParameters($parameters);

        $this->assertSame($parameters, $header->getParameters());
        $this->assertSame('a201260400', bin2hex($header->getBytes()));
        $this->assertSame('', ProtectedHeader::fromParameters(new MapValue())->getBytes());
    }


    /**
     * The second has the label 1 in two octets, which is not how it would be encoded here.
     */
    #[TestWith(['a10126'])]
    #[TestWith(['a1180126'])]
    public function testKeepsTheOctetsItIsReadFrom(string $hex): void
    {
        $header = $this->read($hex);

        $this->assertSame($hex, bin2hex($header->getBytes()));
        $this->assertCount(1, $header->getParameters());
        $this->assertEquals(new IntegerValue(-7), $header->getParameters()->get(1));
    }


    #[TestWith([''])]
    #[TestWith(['a0'])]
    public function testReadsAHeaderWithoutParametersInBothForms(string $hex): void
    {
        $header = $this->read($hex);

        $this->assertSame($hex, bin2hex($header->getBytes()));
        $this->assertCount(0, $header->getParameters());
    }


    #[TestWith(['80', 'not a map'])]
    #[TestWith(['a1', 'not the CBOR it has to be'])]
    #[TestWith(['a000', 'not the CBOR it has to be'])]
    public function testRefusesWhatIsNoHeader(string $hex, string $expectedMessage): void
    {
        $this->expectException(CoseException::class);
        $this->expectExceptionMessage($expectedMessage);

        $this->read($hex);
    }
}
