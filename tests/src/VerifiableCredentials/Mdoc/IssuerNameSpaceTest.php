<?php

declare(strict_types=1);

namespace SimpleSAML\Test\OpenID\VerifiableCredentials\Mdoc;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use SimpleSAML\OpenID\Cbor\MajorTypeEnum;
use SimpleSAML\OpenID\Cbor\Values\ByteString;
use SimpleSAML\OpenID\Cbor\Values\EmbeddedCbor;
use SimpleSAML\OpenID\Cbor\Values\IntegerValue;
use SimpleSAML\OpenID\Cbor\Values\MapEntry;
use SimpleSAML\OpenID\Cbor\Values\MapValue;
use SimpleSAML\OpenID\Cbor\Values\NullValue;
use SimpleSAML\OpenID\Cbor\Values\TextString;
use SimpleSAML\OpenID\Exceptions\MdocException;
use SimpleSAML\OpenID\VerifiableCredentials\Mdoc\IssuerNameSpace;
use SimpleSAML\OpenID\VerifiableCredentials\Mdoc\IssuerSignedItem;

#[CoversClass(IssuerNameSpace::class)]
#[UsesClass(MajorTypeEnum::class)]
#[UsesClass(ByteString::class)]
#[UsesClass(EmbeddedCbor::class)]
#[UsesClass(IntegerValue::class)]
#[UsesClass(MapEntry::class)]
#[UsesClass(MapValue::class)]
#[UsesClass(NullValue::class)]
#[UsesClass(TextString::class)]
#[UsesClass(IssuerSignedItem::class)]
final class IssuerNameSpaceTest extends TestCase
{
    private function item(int $digestId, string $elementIdentifier): IssuerSignedItem
    {
        return IssuerSignedItem::fromData($digestId, MdocBuilder::RANDOM, $elementIdentifier, new NullValue());
    }


    public function testHoldsItsItems(): void
    {
        // "1" and "01" are two identifiers, and so are "1e0" and "1", which PHP finds equal when it compares loosely.
        $items = [$this->item(1, '1'), $this->item(0, '01'), $this->item(3, '1e0')];
        $nameSpace = new IssuerNameSpace('org.example', ...$items);

        $this->assertSame('org.example', $nameSpace->getName());
        $this->assertSame($items, $nameSpace->getItems());
    }


    #[TestWith([''])]
    #[TestWith(["\xff"])]
    public function testRefusesANameWhichIsNone(string $name): void
    {
        $this->expectException(MdocException::class);
        $this->expectExceptionMessage('name of an mdoc namespace');

        new IssuerNameSpace($name, $this->item(1, 'a'));
    }


    public function testRefusesNoItems(): void
    {
        $this->expectException(MdocException::class);
        $this->expectExceptionMessage('no data elements');

        new IssuerNameSpace('org.example');
    }


    public function testRefusesADataElementTwice(): void
    {
        $this->expectException(MdocException::class);
        $this->expectExceptionMessage('a data element more than once');

        new IssuerNameSpace('org.example', $this->item(1, '1'), $this->item(2, 'b'), $this->item(3, '1'));
    }


    public function testRefusesADigestIdTwice(): void
    {
        $this->expectException(MdocException::class);
        $this->expectExceptionMessage('one digest ID');

        new IssuerNameSpace('org.example', $this->item(1, 'a'), $this->item(2, 'b'), $this->item(1, 'c'));
    }
}
