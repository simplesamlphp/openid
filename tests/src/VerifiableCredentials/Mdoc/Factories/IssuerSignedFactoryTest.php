<?php

declare(strict_types=1);

namespace SimpleSAML\Test\OpenID\VerifiableCredentials\Mdoc\Factories;

use DateTimeImmutable;
use Jose\Component\Core\JWK;
use LogicException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use SimpleSAML\OpenID\Algorithms\SignatureAlgorithmBag;
use SimpleSAML\OpenID\Algorithms\SignatureAlgorithmEnum;
use SimpleSAML\OpenID\Cbor\ByteReader;
use SimpleSAML\OpenID\Cbor\Decoder;
use SimpleSAML\OpenID\Cbor\DecodingBudget;
use SimpleSAML\OpenID\Cbor\DecodingLimits;
use SimpleSAML\OpenID\Cbor\MajorTypeEnum;
use SimpleSAML\OpenID\Cbor\Values\ArrayValue;
use SimpleSAML\OpenID\Cbor\Values\BooleanValue;
use SimpleSAML\OpenID\Cbor\Values\ByteString;
use SimpleSAML\OpenID\Cbor\Values\DateTimeValue;
use SimpleSAML\OpenID\Cbor\Values\EmbeddedCbor;
use SimpleSAML\OpenID\Cbor\Values\FullDate;
use SimpleSAML\OpenID\Cbor\Values\IntegerValue;
use SimpleSAML\OpenID\Cbor\Values\MapEntry;
use SimpleSAML\OpenID\Cbor\Values\MapValue;
use SimpleSAML\OpenID\Cbor\Values\TextString;
use SimpleSAML\OpenID\Cose;
use SimpleSAML\OpenID\Cose\CoseAlgorithmEnum;
use SimpleSAML\OpenID\Cose\CoseKey;
use SimpleSAML\OpenID\Cose\CoseSign1;
use SimpleSAML\OpenID\Cose\CoseSign1Verifier;
use SimpleSAML\OpenID\Cose\CurveEnum;
use SimpleSAML\OpenID\Cose\EcdsaSignature;
use SimpleSAML\OpenID\Cose\Factories\CoseKeyFactory;
use SimpleSAML\OpenID\Cose\Factories\CoseSign1Factory;
use SimpleSAML\OpenID\Cose\ProtectedHeader;
use SimpleSAML\OpenID\Decorators\DateIntervalDecorator;
use SimpleSAML\OpenID\Exceptions\MdocException;
use SimpleSAML\OpenID\Factories\DateIntervalDecoratorFactory;
use SimpleSAML\OpenID\Helpers;
use SimpleSAML\OpenID\Jwk\JwkDecorator;
use SimpleSAML\OpenID\Serializers\JwsSerializerBag;
use SimpleSAML\OpenID\SupportedAlgorithms;
use SimpleSAML\OpenID\SupportedSerializers;
use SimpleSAML\OpenID\VerifiableCredentials;
use SimpleSAML\OpenID\VerifiableCredentials\Mdoc\DigestAlgorithmEnum;
use SimpleSAML\OpenID\VerifiableCredentials\Mdoc\Factories\IssuerSignedFactory;
use SimpleSAML\OpenID\VerifiableCredentials\Mdoc\IssuerNameSpace;
use SimpleSAML\OpenID\VerifiableCredentials\Mdoc\IssuerSigned;
use SimpleSAML\OpenID\VerifiableCredentials\Mdoc\IssuerSignedIntegrityVerifier;
use SimpleSAML\OpenID\VerifiableCredentials\Mdoc\IssuerSignedItem;
use SimpleSAML\OpenID\VerifiableCredentials\Mdoc\IssuerSignedParser;
use SimpleSAML\OpenID\VerifiableCredentials\Mdoc\MobileSecurityObject;
use SimpleSAML\OpenID\VerifiableCredentials\Mdoc\ValidityInfo;
use SimpleSAML\OpenID\VerifiableCredentials\Mdoc\ValueDigests;
use SimpleSAML\OpenID\X509\Certificate;
use SimpleSAML\OpenID\X509\CertificateChain;
use SimpleSAML\OpenID\X509\Factories\CertificateFactory;
use SimpleSAML\Test\OpenID\Cose\CoseVectors;
use SimpleSAML\Test\OpenID\VerifiableCredentials\Mdoc\MdocBuilder;
use SimpleSAML\Test\OpenID\X509\CertificateBuilder;

#[CoversClass(IssuerSignedFactory::class)]
#[UsesClass(SignatureAlgorithmBag::class)]
#[UsesClass(SignatureAlgorithmEnum::class)]
#[UsesClass(ByteReader::class)]
#[UsesClass(Decoder::class)]
#[UsesClass(DecodingBudget::class)]
#[UsesClass(DecodingLimits::class)]
#[UsesClass(MajorTypeEnum::class)]
#[UsesClass(ArrayValue::class)]
#[UsesClass(BooleanValue::class)]
#[UsesClass(ByteString::class)]
#[UsesClass(DateTimeValue::class)]
#[UsesClass(EmbeddedCbor::class)]
#[UsesClass(FullDate::class)]
#[UsesClass(IntegerValue::class)]
#[UsesClass(MapEntry::class)]
#[UsesClass(MapValue::class)]
#[UsesClass(TextString::class)]
#[UsesClass(Cose::class)]
#[UsesClass(CoseAlgorithmEnum::class)]
#[UsesClass(CoseKey::class)]
#[UsesClass(CoseSign1::class)]
#[UsesClass(CoseSign1Verifier::class)]
#[UsesClass(CurveEnum::class)]
#[UsesClass(EcdsaSignature::class)]
#[UsesClass(CoseKeyFactory::class)]
#[UsesClass(CoseSign1Factory::class)]
#[UsesClass(ProtectedHeader::class)]
#[UsesClass(DateIntervalDecorator::class)]
#[UsesClass(DateIntervalDecoratorFactory::class)]
#[UsesClass(Helpers::class)]
#[UsesClass(Helpers\Base64Url::class)]
#[UsesClass(Helpers\Jwk::class)]
#[UsesClass(JwkDecorator::class)]
#[UsesClass(JwsSerializerBag::class)]
#[UsesClass(SupportedAlgorithms::class)]
#[UsesClass(SupportedSerializers::class)]
#[UsesClass(VerifiableCredentials::class)]
#[UsesClass(DigestAlgorithmEnum::class)]
#[UsesClass(IssuerNameSpace::class)]
#[UsesClass(IssuerSigned::class)]
#[UsesClass(IssuerSignedIntegrityVerifier::class)]
#[UsesClass(IssuerSignedItem::class)]
#[UsesClass(IssuerSignedParser::class)]
#[UsesClass(MobileSecurityObject::class)]
#[UsesClass(ValidityInfo::class)]
#[UsesClass(ValueDigests::class)]
#[UsesClass(Certificate::class)]
#[UsesClass(CertificateChain::class)]
#[UsesClass(CertificateFactory::class)]
final class IssuerSignedFactoryTest extends TestCase
{
    private function expectRefusal(string $message): void
    {
        $this->expectException(MdocException::class);
        $this->expectExceptionMessage($message);
    }


    #[TestWith(['prime256v1', -7])]
    #[TestWith(['secp384r1', -35])]
    #[TestWith(['secp521r1', -36])]
    public function testSignsForTheCurveOfTheKey(string $curve, int $algorithm): void
    {
        $builder = new MdocBuilder(CertificateBuilder::ecKey($curve));
        $issuerSigned = $builder->issue();
        $issuerAuth = $issuerSigned->getIssuerAuth();

        $builder->tools->issuerSignedIntegrityVerifier()->verify($issuerSigned, new DateTimeImmutable());

        // Only the algorithm is protected, and only the certificate is not. The message has no tag.
        $this->assertCount(1, $issuerAuth->getProtectedHeader());
        $this->assertSame($algorithm, $issuerAuth->getAlgorithm()->value);
        $this->assertCount(1, $issuerAuth->getUnprotectedHeader());
        $this->assertSame([$builder->x5chain->getLeaf()->getDer()], $issuerAuth->getX5chain());
        $this->assertInstanceOf(ArrayValue::class, $issuerAuth->toCborValue());
    }


    public function testSignsWhatItWasGiven(): void
    {
        $builder = new MdocBuilder(CertificateBuilder::ecKey());
        $validityInfo = MdocBuilder::validityInfo();
        $issuerSigned = $builder->issue(validityInfo: $validityInfo, digestAlgorithm: DigestAlgorithmEnum::Sha384);
        $payload = (new Decoder())->decode($issuerSigned->getIssuerAuth()->getPayload());

        $this->assertInstanceOf(EmbeddedCbor::class, $payload);
        $mobileSecurityObject = $payload->getValue();
        $this->assertInstanceOf(MapValue::class, $mobileSecurityObject);
        $this->assertCount(6, $mobileSecurityObject);
        $this->assertEquals(new TextString('1.0'), $mobileSecurityObject->get('version'));
        $this->assertEquals(new TextString('SHA-384'), $mobileSecurityObject->get('digestAlgorithm'));
        $this->assertEquals(new TextString(MdocBuilder::DOC_TYPE), $mobileSecurityObject->get('docType'));
        $this->assertSame(
            $validityInfo->toCborValue()->toCbor(),
            $mobileSecurityObject->get('validityInfo')?->toCbor(),
        );

        $digests = [];

        foreach ($issuerSigned->getIssuerNameSpaces()[0]->getItems() as $item) {
            $this->assertSame(32, strlen($item->getRandom()));
            $digests[] = new MapEntry(
                $item->getDigestId(),
                new ByteString(hash('sha384', $item->toCborValue()->toCbor(), true)),
            );
        }

        $this->assertCount(2, $digests);
        $this->assertSame(
            (new MapValue(new MapEntry(MdocBuilder::NAME_SPACE, new MapValue(...$digests))))->toCbor(),
            $mobileSecurityObject->get('valueDigests')?->toCbor(),
        );
        $this->assertSame(MdocBuilder::dataElements()->toCbor(), $issuerSigned->getDataElements()->toCbor());
    }


    public function testPutsOnlyThePublicKeyOfTheDeviceInTheMdoc(): void
    {
        $builder = new MdocBuilder(CertificateBuilder::ecKey());
        $deviceKey = $builder->deviceKey();
        $restricted = new CoseKey($deviceKey->getCurve(), $deviceKey->getX(), $deviceKey->getY(), -7, [2]);

        $issued = $builder->issue(deviceKey: $restricted);

        $value = $issued->getMobileSecurityObject()->getDeviceKey()->toCborValue();
        $this->assertSame($deviceKey->toCborValue()->toCbor(), $value->toCbor());
        $this->assertCount(4, $value);
    }


    public function testDoesNotRepeatRandomValuesOrDigestIds(): void
    {
        $builder = new MdocBuilder(CertificateBuilder::ecKey());
        $elements = new MapValue(...array_map(
            static fn(int $number): MapEntry => new MapEntry('element' . $number, new TextString('same')),
            range(0, 19),
        ));
        $dataElements = new MapValue(new MapEntry('a', $elements), new MapEntry('b', $elements));
        $randoms = [];
        $digestIds = [];

        foreach ([$builder->issue($dataElements), $builder->issue($dataElements)] as $issuerSigned) {
            foreach ($issuerSigned->getIssuerNameSpaces() as $issuerNameSpace) {
                foreach ($issuerNameSpace->getItems() as $item) {
                    $randoms[bin2hex($item->getRandom())] = true;
                    $digestIds[] = $item->getDigestId();
                }
            }
        }

        $this->assertCount(80, $randoms);
        // The IDs are drawn from the whole range: 80 of them below a sixteenth of it is less likely than 1 in 2^300.
        $this->assertGreaterThan(IssuerSignedItem::MAX_DIGEST_ID >> 4, max($digestIds));
        $this->assertNotSame(array_slice($digestIds, 0, 40), array_slice($digestIds, 40));
    }


    public function testDrawsAnotherDigestIdForOneWhichIsTaken(): void
    {
        $builder = new MdocBuilder(CertificateBuilder::ecKey());
        $cose = $builder->tools->cose();
        $tools = [$cose->coseSign1Factory(), $cose->coseKeyFactory(), new Helpers()];
        $factory = new class (...$tools) extends IssuerSignedFactory {
            /** @var list<int> */
            public array $digestIds = [5, 5, 5, 6, 5, 6];


            protected function drawDigestId(): int
            {
                return array_shift($this->digestIds) ?? throw new LogicException('No digest ID is left.');
            }
        };

        $issuerSigned = $factory->fromData(
            $builder->signingKey,
            $builder->x5chain,
            MdocBuilder::DOC_TYPE,
            new MapValue(
                new MapEntry('a', MdocBuilder::map(one: new TextString('1'), two: new TextString('2'))),
                // Another namespace has IDs of its own.
                new MapEntry('b', MdocBuilder::map(one: new TextString('1'), two: new TextString('2'))),
            ),
            $builder->deviceKey(),
            MdocBuilder::validityInfo(),
        );

        [$a, $b] = $issuerSigned->getIssuerNameSpaces();
        $this->assertSame([5, 6], array_map(static fn(IssuerSignedItem $i): int => $i->getDigestId(), $a->getItems()));
        $this->assertSame([5, 6], array_map(static fn(IssuerSignedItem $i): int => $i->getDigestId(), $b->getItems()));
        $this->assertSame([], $factory->digestIds);
    }


    /**
     * @return iterable<string,array{\SimpleSAML\OpenID\Cbor\Values\MapValue, string}>
     */
    public static function provideDataElementsWhichAreNone(): iterable
    {
        yield 'nothing' => [new MapValue(), 'no data elements for the mdoc'];
        yield 'an empty namespace' => [MdocBuilder::map(a: new MapValue()), 'no data elements'];
        yield 'an empty namespace after another' => [
            MdocBuilder::map(a: MdocBuilder::map(b: new TextString('c')), d: new MapValue()),
            'no data elements',
        ];
        yield 'a namespace which is no map' => [
            MdocBuilder::map(a: new ArrayValue(new TextString('b'))),
            'not a name with a map',
        ];
        yield 'a namespace with a number for a name' => [
            new MapValue(new MapEntry(1, MdocBuilder::map(a: new TextString('b')))),
            'not a name with a map',
        ];
        yield 'a namespace with an empty name' => [
            new MapValue(new MapEntry('', MdocBuilder::map(a: new TextString('b')))),
            'name of an mdoc namespace is empty',
        ];
        yield 'an identifier which is a number' => [
            MdocBuilder::map(a: new MapValue(new MapEntry(1, new TextString('b')))),
            'identifier of a data element for the mdoc is not text',
        ];
        yield 'an empty identifier' => [
            MdocBuilder::map(a: new MapValue(new MapEntry('', new TextString('b')))),
            'identifier of an mdoc data element is empty',
        ];
    }


    #[DataProvider('provideDataElementsWhichAreNone')]
    public function testRefusesDataElementsWhichAreNone(MapValue $dataElements, string $message): void
    {
        $this->expectRefusal($message);
        (new MdocBuilder(CertificateBuilder::ecKey()))->issue($dataElements);
    }


    public function testRefusesACertificateOfAnotherKey(): void
    {
        $other = new MdocBuilder(CertificateBuilder::ecKey());

        $this->expectRefusal('not one of the signing key');
        (new MdocBuilder(CertificateBuilder::ecKey()))->issue(x5chain: $other->x5chain);
    }


    public function testPutsAnIntermediateCertificateInTheMdoc(): void
    {
        $builder = new MdocBuilder(CertificateBuilder::ecKey());
        $chain = $builder->tools->certificateFactory()->chainFromDer([
            $builder->x5chain->getLeaf()->getDer(),
            CertificateBuilder::certificate('CN=IACA', CertificateBuilder::ecKey(), 'CN=Root', $builder->signerKey),
        ]);

        $issuerSigned = $builder->issue(x5chain: $chain);

        $this->assertCount(2, (array)$issuerSigned->getIssuerAuth()->getX5chain());
        $builder->tools->issuerSignedIntegrityVerifier()->verify($issuerSigned, new DateTimeImmutable());
    }


    public function testRefusesASelfSignedCertificate(): void
    {
        $builder = new MdocBuilder(CertificateBuilder::ecKey());
        $signerKey = $builder->signerKey;
        $rootKey = CertificateBuilder::ecKey();
        $selfSigned = CertificateBuilder::certificate('CN=Signer', $signerKey, 'CN=Signer', $signerKey);
        $root = CertificateBuilder::certificate('CN=IACA', $rootKey, 'CN=IACA', $rootKey);
        $factory = $builder->tools->certificateFactory();

        foreach ([[$selfSigned], [$builder->x5chain->getLeaf()->getDer(), $root]] as $certificates) {
            try {
                $builder->issue(x5chain: $factory->chainFromDer($certificates));
                $this->fail('A self-signed certificate was taken.');
            } catch (MdocException $mdocException) {
                $this->assertStringContainsString('self-signed certificate', $mdocException->getMessage());
            }
        }
    }


    public function testRefusesAnEd25519DeviceKey(): void
    {
        $deviceKey = new CoseKey(
            CurveEnum::Ed25519,
            (new Helpers())->base64Url()->decode(CoseVectors::ED25519_KEY['x']),
            null,
        );

        $this->expectRefusal('A Ed25519 key is not accepted as a device key');
        (new MdocBuilder(CertificateBuilder::ecKey()))->issue(deviceKey: $deviceKey);
    }


    public function testRefusesAValidityBeyondThatOfTheCertificate(): void
    {
        $now = new DateTimeImmutable();

        $this->expectRefusal('valid for longer than its certificate');
        (new MdocBuilder(CertificateBuilder::ecKey()))->issue(
            validityInfo: ValidityInfo::fromDateTimes($now, $now, $now->modify('+2 days')),
        );
    }


    #[TestWith(['', 'document type of the mdoc is empty'])]
    #[TestWith(["\xff", 'document type of the mdoc is not UTF-8'])]
    public function testRefusesADocumentTypeWhichIsNone(string $docType, string $message): void
    {
        $this->expectRefusal($message);
        (new MdocBuilder(CertificateBuilder::ecKey()))->issue(docType: $docType);
    }


    public function testRefusesASigningKeyWithoutItsPrivateMember(): void
    {
        $builder = new MdocBuilder(CertificateBuilder::ecKey());

        $this->expectRefusal('Unable to sign an mdoc');
        $builder->tools->issuerSignedFactory()->fromData(
            new JwkDecorator(new JWK(array_diff_key($builder->signingKey->jwk()->all(), ['d' => true]))),
            $builder->x5chain,
            MdocBuilder::DOC_TYPE,
            MdocBuilder::dataElements(),
            $builder->deviceKey(),
            MdocBuilder::validityInfo(),
        );
    }
}
