<?php

declare(strict_types=1);

namespace SimpleSAML\Test\OpenID\VerifiableCredentials\Mdoc;

use DateTimeImmutable;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use SimpleSAML\OpenID\Cbor\MajorTypeEnum;
use SimpleSAML\OpenID\Cbor\Values\CborValueInterface;
use SimpleSAML\OpenID\Cbor\Values\DateTimeValue;
use SimpleSAML\OpenID\Cbor\Values\FullDate;
use SimpleSAML\OpenID\Cbor\Values\MapEntry;
use SimpleSAML\OpenID\Cbor\Values\MapValue;
use SimpleSAML\OpenID\Cbor\Values\TextString;
use SimpleSAML\OpenID\Exceptions\MdocException;
use SimpleSAML\OpenID\Helpers;
use SimpleSAML\OpenID\VerifiableCredentials\Mdoc\ValidityInfo;
use SimpleSAML\OpenID\X509\Certificate;
use SimpleSAML\OpenID\X509\Factories\CertificateFactory;
use SimpleSAML\Test\OpenID\X509\CertificateBuilder;

#[CoversClass(ValidityInfo::class)]
#[UsesClass(MajorTypeEnum::class)]
#[UsesClass(DateTimeValue::class)]
#[UsesClass(FullDate::class)]
#[UsesClass(MapEntry::class)]
#[UsesClass(MapValue::class)]
#[UsesClass(TextString::class)]
#[UsesClass(Helpers::class)]
#[UsesClass(Helpers\Base64Url::class)]
#[UsesClass(Certificate::class)]
#[UsesClass(CertificateFactory::class)]
final class ValidityInfoTest extends TestCase
{
    private const SIGNED = '2026-12-26T10:00:00Z';

    private const VALID_FROM = '2026-12-26T11:00:00Z';

    private const VALID_UNTIL = '2026-12-27T10:00:00Z';


    /**
     * @return array<string,\SimpleSAML\OpenID\Cbor\Values\CborValueInterface>
     */
    private static function members(): array
    {
        return [
            'signed' => new DateTimeValue(self::SIGNED),
            'validFrom' => new DateTimeValue(self::VALID_FROM),
            'validUntil' => new DateTimeValue(self::VALID_UNTIL),
        ];
    }


    public function testWritesTheTimesInUtcAndWholeSeconds(): void
    {
        $validityInfo = ValidityInfo::fromDateTimes(
            new DateTimeImmutable('2026-12-26T11:00:00.9+01:00'),
            new DateTimeImmutable('2026-12-26T12:00:00.1+01:00'),
            new DateTimeImmutable('2026-12-27T10:00:00.5Z'),
        );

        $this->assertSame(MdocBuilder::map(...self::members())->toCbor(), $validityInfo->toCborValue()->toCbor());
        $this->assertNull($validityInfo->getExpectedUpdate());
        $this->assertFalse($validityInfo->toCborValue()->has('expectedUpdate'));
    }


    public function testReadsTheTimes(): void
    {
        $value = MdocBuilder::map(...self::members(), expectedUpdate: new DateTimeValue('2026-12-26T20:00:00Z'));
        $validityInfo = ValidityInfo::fromCborValue($value);

        $this->assertEquals(new DateTimeImmutable(self::SIGNED), $validityInfo->getSigned());
        $this->assertEquals(new DateTimeImmutable(self::VALID_FROM), $validityInfo->getValidFrom());
        $this->assertEquals(new DateTimeImmutable(self::VALID_UNTIL), $validityInfo->getValidUntil());
        $this->assertEquals(new DateTimeImmutable('2026-12-26T20:00:00Z'), $validityInfo->getExpectedUpdate());
        $this->assertSame($value->toCbor(), $validityInfo->toCborValue()->toCbor());
    }


    public function testCanBeValidFromWhenItWasSigned(): void
    {
        $signed = new DateTimeImmutable(self::SIGNED);

        // The fractions are cut off before the two are compared.
        $validityInfo = ValidityInfo::fromDateTimes(
            $signed->modify('+500000 microseconds'),
            $signed,
            $signed->modify('+1 second'),
        );

        $this->assertEquals($signed, $validityInfo->getSigned());
        $this->assertEquals($signed, $validityInfo->getValidFrom());
    }


    /**
     * @return iterable<string,array{?\SimpleSAML\OpenID\Cbor\Values\CborValueInterface, string}>
     */
    public static function provideWhatIsNoValidity(): iterable
    {
        $members = self::members();

        yield 'nothing' => [null, 'is missing'];
        yield 'text' => [new TextString(self::SIGNED), 'is not a map'];
        yield 'an empty map' => [new MapValue(), 'lacks a time'];

        foreach (array_keys($members) as $name) {
            yield 'without ' . $name => [
                MdocBuilder::map(...array_diff_key($members, [$name => true])),
                'lacks a time',
            ];
            yield $name . ' in text without a tag' => [
                MdocBuilder::map(...[...$members, $name => new TextString(self::VALID_FROM)]),
                'something else in its place',
            ];
            yield $name . ' with a fraction' => [
                MdocBuilder::map(...[...$members, $name => new DateTimeValue('2026-12-26T11:00:00.0Z')]),
                'not in UTC and whole seconds',
            ];
            yield $name . ' with an offset' => [
                MdocBuilder::map(...[...$members, $name => new DateTimeValue('2026-12-26T11:00:00+00:00')]),
                'not in UTC and whole seconds',
            ];
        }

        yield 'expectedUpdate in text without a tag' => [
            MdocBuilder::map(...$members, expectedUpdate: new TextString(self::VALID_FROM)),
            'something else in its place',
        ];
        yield 'expectedUpdate with an offset' => [
            MdocBuilder::map(...$members, expectedUpdate: new DateTimeValue('2026-12-26T11:00:00+00:00')),
            'not in UTC and whole seconds',
        ];
    }


    #[DataProvider('provideWhatIsNoValidity')]
    public function testRefusesWhatIsNoValidity(?CborValueInterface $value, string $message): void
    {
        $this->expectException(MdocException::class);
        $this->expectExceptionMessage($message);

        ValidityInfo::fromCborValue($value);
    }


    #[TestWith(['2026-12-26T10:00:01Z', '2026-12-26T10:00:00Z', '2026-12-27T10:00:00Z', 'before it was signed'])]
    #[TestWith(['2026-12-26T10:00:00Z', '2026-12-26T10:00:01Z', '2026-12-26T10:00:01Z', 'does not end after'])]
    #[TestWith(['2026-12-26T10:00:00Z', '2026-12-26T10:00:01Z', '2026-12-26T10:00:00Z', 'does not end after'])]
    public function testRefusesTimesInTheWrongOrder(
        string $signed,
        string $validFrom,
        string $validUntil,
        string $message,
    ): void {
        $this->expectException(MdocException::class);
        $this->expectExceptionMessage($message);

        new ValidityInfo(new DateTimeValue($signed), new DateTimeValue($validFrom), new DateTimeValue($validUntil));
    }


    public function testRefusesAYearThereIsNoTextFor(): void
    {
        $this->expectException(MdocException::class);
        $this->expectExceptionMessage('Unable to use a time');

        ValidityInfo::fromDateTimes(
            new DateTimeImmutable(self::SIGNED),
            new DateTimeImmutable(self::VALID_FROM),
            (new DateTimeImmutable(self::VALID_UNTIL))->setDate(10000, 1, 1),
        );
    }


    #[TestWith(['2026-12-26T10:59:59Z', false])]
    #[TestWith(['2026-12-26T11:00:00Z', true])]
    #[TestWith(['2026-12-27T11:00:00+01:00', true])]
    #[TestWith(['2026-12-27T10:00:01Z', false])]
    public function testIsValidBetweenItsEnds(string $dateTime, bool $isValid): void
    {
        $validityInfo = ValidityInfo::fromCborValue(MdocBuilder::map(...self::members()));

        $this->assertSame($isValid, $validityInfo->isValidAt(new DateTimeImmutable($dateTime)));
    }


    #[TestWith([self::SIGNED, self::VALID_UNTIL, null])]
    #[TestWith(['2026-12-26T10:00:01Z', self::VALID_UNTIL, 'signed outside the validity period'])]
    #[TestWith(['2026-12-01T00:00:00Z', '2026-12-26T09:59:59Z', 'signed outside the validity period'])]
    #[TestWith([self::SIGNED, '2026-12-27T09:59:59Z', 'valid for longer than its certificate'])]
    public function testIsHeldToTheValidityOfTheCertificate(
        string $notBefore,
        string $notAfter,
        ?string $message,
    ): void {
        $key = CertificateBuilder::ecKey();
        $certificate = (new CertificateFactory(new Helpers()))->fromDer(CertificateBuilder::certificate(
            'CN=Signer',
            $key,
            'CN=IACA',
            $key,
            notBefore: $notBefore,
            notAfter: $notAfter,
        ));

        if (is_string($message)) {
            $this->expectException(MdocException::class);
            $this->expectExceptionMessage($message);
        } else {
            $this->expectNotToPerformAssertions();
        }

        ValidityInfo::fromCborValue(MdocBuilder::map(...self::members()))->enforceWithin($certificate);
    }
}
