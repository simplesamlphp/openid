<?php

declare(strict_types=1);

namespace SimpleSAML\Test\OpenID\Cose;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use SimpleSAML\OpenID\Cbor\ByteReader;
use SimpleSAML\OpenID\Cbor\Decoder;
use SimpleSAML\OpenID\Cbor\DecodingBudget;
use SimpleSAML\OpenID\Cbor\DecodingLimits;
use SimpleSAML\OpenID\Cbor\MajorTypeEnum;
use SimpleSAML\OpenID\Cbor\TagEnum;
use SimpleSAML\OpenID\Cbor\Values\ArrayValue;
use SimpleSAML\OpenID\Cbor\Values\BooleanValue;
use SimpleSAML\OpenID\Cbor\Values\ByteString;
use SimpleSAML\OpenID\Cbor\Values\CborValueInterface;
use SimpleSAML\OpenID\Cbor\Values\IntegerValue;
use SimpleSAML\OpenID\Cbor\Values\MapEntry;
use SimpleSAML\OpenID\Cbor\Values\MapValue;
use SimpleSAML\OpenID\Cbor\Values\TaggedValue;
use SimpleSAML\OpenID\Cbor\Values\TextString;
use SimpleSAML\OpenID\Cose\CoseAlgorithmEnum;
use SimpleSAML\OpenID\Cose\CoseSign1;
use SimpleSAML\OpenID\Cose\HeaderParameterEnum;
use SimpleSAML\OpenID\Cose\ProtectedHeader;
use SimpleSAML\OpenID\Exceptions\CoseException;

#[CoversClass(CoseSign1::class)]
#[UsesClass(ArrayValue::class)]
#[UsesClass(BooleanValue::class)]
#[UsesClass(ByteReader::class)]
#[UsesClass(ByteString::class)]
#[UsesClass(CoseAlgorithmEnum::class)]
#[UsesClass(Decoder::class)]
#[UsesClass(DecodingBudget::class)]
#[UsesClass(DecodingLimits::class)]
#[UsesClass(HeaderParameterEnum::class)]
#[UsesClass(IntegerValue::class)]
#[UsesClass(MajorTypeEnum::class)]
#[UsesClass(MapEntry::class)]
#[UsesClass(MapValue::class)]
#[UsesClass(ProtectedHeader::class)]
#[UsesClass(TagEnum::class)]
#[UsesClass(TaggedValue::class)]
#[UsesClass(TextString::class)]
final class CoseSign1Test extends TestCase
{
    /**
     * @param array<array-key,\SimpleSAML\OpenID\Cbor\Values\CborValueInterface> $protected
     * @param array<array-key,\SimpleSAML\OpenID\Cbor\Values\CborValueInterface> $unprotected
     */
    private function message(array $protected = [], array $unprotected = [], bool $isTagged = false): CoseSign1
    {
        $header = static function (array $parameters): MapValue {
            $entries = [];

            /** @var \SimpleSAML\OpenID\Cbor\Values\CborValueInterface $value */
            foreach ($parameters as $label => $value) {
                $entries[] = new MapEntry($label, $value);
            }

            return new MapValue(...$entries);
        };

        return new CoseSign1(
            ProtectedHeader::fromParameters($header($protected)),
            $header($unprotected),
            'payload',
            'signature',
            $isTagged,
        );
    }


    private function receivedHeader(string $bytes): ProtectedHeader
    {
        return ProtectedHeader::fromBytes($bytes, new Decoder(), (new Decoder())->newBudget());
    }


    public function testGivesItsParts(): void
    {
        $message = $this->message([1 => new IntegerValue(-7)], [4 => new ByteString('11')]);

        $this->assertSame('a10126', bin2hex($message->getProtectedHeader()->toCbor()));
        $this->assertSame('a104423131', bin2hex($message->getUnprotectedHeader()->toCbor()));
        $this->assertSame('payload', $message->getPayload());
        $this->assertSame('signature', $message->getSignature());
        $this->assertFalse($message->isTagged());
        $this->assertSame(CoseAlgorithmEnum::ES256, $message->getAlgorithm());
        $this->assertSame('11', $message->getKeyId());
        $this->assertSame([], $message->getCriticalLabels());
        $this->assertNull($message->getX5chain());
        $this->assertNull($message->getX5t());
        $this->assertNull($message->getHeaderParameter('1'));
    }


    public function testIsWrittenWithAndWithoutTheTag(): void
    {
        $untagged = '8443a10126a0477061796c6f6164497369676e6174757265';

        $this->assertSame(
            $untagged,
            bin2hex($this->message([1 => new IntegerValue(-7)])->toCborValue()->toCbor()),
        );
        $this->assertSame(
            'd2' . $untagged,
            bin2hex($this->message([1 => new IntegerValue(-7)], [], true)->toCborValue()->toCbor()),
        );
    }


    public function testRefusesAParameterInBothHeaders(): void
    {
        $this->expectException(CoseException::class);
        $this->expectExceptionMessage('both protected and unprotected');

        $this->message([1 => new IntegerValue(-7)], [1 => new IntegerValue(-7)]);
    }


    /**
     * RFC 9052 section 4.4: an empty protected header goes in as an empty byte string, also where it was sent as an
     * empty map.
     */
    public function testWritesTheSignatureInput(): void
    {
        $prefix = '846a5369676e617475726531';
        $payload = '477061796c6f6164';

        $this->assertSame(
            $prefix . '43a10126' . '40' . $payload,
            bin2hex($this->message([1 => new IntegerValue(-7)])->getSignatureInput()),
        );
        $this->assertSame(
            $prefix . '43a10126' . '43616164' . $payload,
            bin2hex($this->message([1 => new IntegerValue(-7)])->getSignatureInput('aad')),
        );

        foreach (['', "\xa0"] as $empty) {
            $message = new CoseSign1($this->receivedHeader($empty), new MapValue(), 'payload', 'signature');
            $this->assertSame($prefix . '40' . '40' . $payload, bin2hex($message->getSignatureInput()));
        }
    }


    /**
     * The octets are the ones received, whichever of its encodings the header came in.
     */
    public function testWritesTheProtectedHeaderAsItCame(): void
    {
        $header = $this->receivedHeader("\xa1\x18\x01\x26");
        $message = new CoseSign1($header, new MapValue(), 'payload', 'signature');

        $this->assertStringContainsString('44a1180126', bin2hex($message->getSignatureInput()));
        $this->assertStringContainsString('44a1180126', bin2hex($message->toCborValue()->toCbor()));
    }


    /**
     * @return iterable<string,array{
     *     array<array-key,\SimpleSAML\OpenID\Cbor\Values\CborValueInterface>,
     *     array<array-key,\SimpleSAML\OpenID\Cbor\Values\CborValueInterface>,
     * }>
     */
    public static function refusedAlgorithmProvider(): iterable
    {
        yield 'none' => [[], []];
        yield 'an unprotected one' => [[], [1 => new IntegerValue(-7)]];
        yield 'an unknown one' => [[1 => new IntegerValue(-999)], []];
        yield 'the fully-specified one' => [[1 => new IntegerValue(-9)], []];
        yield 'one by its name' => [[1 => new TextString('ES256')], []];
        yield 'one of the wrong type' => [[1 => new BooleanValue(true)], []];
    }


    /**
     * @param array<array-key,\SimpleSAML\OpenID\Cbor\Values\CborValueInterface> $protected
     * @param array<array-key,\SimpleSAML\OpenID\Cbor\Values\CborValueInterface> $unprotected
     */
    #[DataProvider('refusedAlgorithmProvider')]
    public function testRefusesAnAlgorithm(array $protected, array $unprotected): void
    {
        $message = $this->message($protected, $unprotected);

        $this->expectException(CoseException::class);
        $this->expectExceptionMessage('algorithm');

        $message->getAlgorithm();
    }


    public function testGivesTheCriticalLabels(): void
    {
        $message = $this->message([
            1 => new IntegerValue(-7),
            2 => new ArrayValue(new IntegerValue(1), new TextString('some')),
            'some' => new BooleanValue(true),
        ]);

        $this->assertSame([1, 'some'], $message->getCriticalLabels());
    }


    /**
     * @return iterable<string,array{
     *     array<array-key,\SimpleSAML\OpenID\Cbor\Values\CborValueInterface>,
     *     array<array-key,\SimpleSAML\OpenID\Cbor\Values\CborValueInterface>,
     * }>
     */
    public static function refusedCriticalProvider(): iterable
    {
        $list = new ArrayValue(new IntegerValue(1));
        $algorithm = new IntegerValue(-7);

        yield 'an unprotected one' => [[1 => $algorithm], [2 => $list]];
        yield 'an empty one' => [[2 => new ArrayValue()], []];
        yield 'a single label' => [[1 => $algorithm, 2 => new IntegerValue(1)], []];
        yield 'a label of the wrong type' => [[2 => new ArrayValue(new ByteString('1'))], []];
        yield 'a parameter nobody sent' => [[2 => $list], []];
        yield 'an unprotected parameter' => [[2 => $list], [1 => $algorithm]];
        yield 'an integer label as text' => [[1 => $algorithm, 2 => new ArrayValue(new TextString('1'))], []];
    }


    /**
     * @param array<array-key,\SimpleSAML\OpenID\Cbor\Values\CborValueInterface> $protected
     * @param array<array-key,\SimpleSAML\OpenID\Cbor\Values\CborValueInterface> $unprotected
     */
    #[DataProvider('refusedCriticalProvider')]
    public function testRefusesCriticalLabels(array $protected, array $unprotected): void
    {
        $message = $this->message($protected, $unprotected);

        $this->expectException(CoseException::class);
        $this->expectExceptionMessage('"crit"');

        $message->getCriticalLabels();
    }


    /**
     * A lone certificate comes as itself, and from some senders in an array.
     */
    public function testGivesTheCertificatesOfTheChain(): void
    {
        $one = new ByteString('leaf');
        $two = new ArrayValue($one, new ByteString('issuer'));

        $this->assertSame(['leaf'], $this->message([], [33 => $one])->getX5chain());
        $this->assertSame(['leaf'], $this->message([33 => new ArrayValue($one)])->getX5chain());
        $this->assertSame(['leaf', 'issuer'], $this->message([], [33 => $two])->getX5chain());
        $this->assertCount(10, $this->message([33 => new ArrayValue(...array_fill(0, 10, $one))])->getX5chain() ?? []);
    }


    /**
     * @return iterable<string,array{int, \SimpleSAML\OpenID\Cbor\Values\CborValueInterface, string}>
     */
    public static function refusedParameterProvider(): iterable
    {
        $hash = new ByteString('hash');
        $algorithm = new IntegerValue(-16);

        yield 'an empty chain' => [33, new ArrayValue(), '"x5chain"'];
        yield 'a chain of 11' => [33, new ArrayValue(...array_fill(0, 11, $hash)), '"x5chain"'];
        yield 'a chain in text' => [33, new TextString('leaf'), '"x5chain"'];
        yield 'a chain with text in it' => [33, new ArrayValue($hash, new TextString('leaf')), '"x5chain"'];
        yield 'a hash alone' => [34, $hash, '"x5t"'];
        yield 'a hash without its algorithm' => [34, new ArrayValue($hash), '"x5t"'];
        yield 'a hash and more' => [34, new ArrayValue($algorithm, $hash, $hash), '"x5t"'];
        yield 'a hash in text' => [34, new ArrayValue($algorithm, new TextString('hash')), '"x5t"'];
        yield 'a hash algorithm of the wrong type' => [34, new ArrayValue($hash, $hash), '"x5t"'];
        yield 'a key identifier in text' => [4, new TextString('11'), '"kid"'];
    }


    #[DataProvider('refusedParameterProvider')]
    public function testRefusesAParameterOfTheWrongShape(int $label, CborValueInterface $value, string $name): void
    {
        $message = $this->message([$label => $value]);

        $this->expectException(CoseException::class);
        $this->expectExceptionMessage($name);

        match ($label) {
            33 => $message->getX5chain(),
            34 => $message->getX5t(),
            default => $message->getKeyId(),
        };
    }


    public function testGivesTheCertificateHash(): void
    {
        $x5t = new ArrayValue(new IntegerValue(-16), new ByteString('hash'));

        $this->assertSame([-16, 'hash'], $this->message([34 => $x5t])->getX5t());
        $this->assertSame([-16, 'hash'], $this->message([], [34 => $x5t])->getX5t());
    }
}
