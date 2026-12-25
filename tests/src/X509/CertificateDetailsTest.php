<?php

declare(strict_types=1);

namespace SimpleSAML\Test\OpenID\X509;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use SimpleSAML\OpenID\Exceptions\X509Exception;
use SimpleSAML\OpenID\Helpers;
use SimpleSAML\OpenID\X509\Asn1Text;
use SimpleSAML\OpenID\X509\Certificate;
use SimpleSAML\OpenID\X509\CertificateDetails;
use SimpleSAML\OpenID\X509\CrlDistributionPoint;
use SimpleSAML\OpenID\X509\Factories\CertificateFactory;
use SimpleSAML\OpenID\X509\KeyUsageEnum;
use SimpleSAML\OpenID\X509\NameAttribute;
use SpomkyLabs\Pki\ASN1\Type\Constructed\ConstructedString;
use SpomkyLabs\Pki\ASN1\Type\Constructed\Sequence;
use SpomkyLabs\Pki\ASN1\Type\Primitive\BitString;
use SpomkyLabs\Pki\ASN1\Type\Primitive\PrintableString;
use SpomkyLabs\Pki\ASN1\Type\Primitive\T61String;
use SpomkyLabs\Pki\ASN1\Type\Primitive\UTF8String;
use SpomkyLabs\Pki\CryptoTypes\AlgorithmIdentifier\Signature\ECDSAWithSHA256AlgorithmIdentifier;
use SpomkyLabs\Pki\CryptoTypes\AlgorithmIdentifier\Signature\ECDSAWithSHA384AlgorithmIdentifier;
use SpomkyLabs\Pki\CryptoTypes\Asymmetric\PrivateKeyInfo;
use SpomkyLabs\Pki\CryptoTypes\Asymmetric\PublicKeyInfo;
use SpomkyLabs\Pki\X501\ASN1\AttributeType;
use SpomkyLabs\Pki\X501\ASN1\AttributeTypeAndValue;
use SpomkyLabs\Pki\X501\ASN1\AttributeValue\CommonNameValue;
use SpomkyLabs\Pki\X501\ASN1\AttributeValue\UnknownAttributeValue;
use SpomkyLabs\Pki\X501\ASN1\Name;
use SpomkyLabs\Pki\X501\ASN1\RDN;
use SpomkyLabs\Pki\X509\Certificate\Certificate as PkiCertificate;
use SpomkyLabs\Pki\X509\Certificate\Extension\AuthorityKeyIdentifierExtension;
use SpomkyLabs\Pki\X509\Certificate\Extension\BasicConstraintsExtension;
use SpomkyLabs\Pki\X509\Certificate\Extension\CRLDistributionPointsExtension;
use SpomkyLabs\Pki\X509\Certificate\Extension\DistributionPoint\DistributionPoint;
use SpomkyLabs\Pki\X509\Certificate\Extension\DistributionPoint\FullName;
use SpomkyLabs\Pki\X509\Certificate\Extension\DistributionPoint\ReasonFlags;
use SpomkyLabs\Pki\X509\Certificate\Extension\DistributionPoint\RelativeName;
use SpomkyLabs\Pki\X509\Certificate\Extension\ExtendedKeyUsageExtension;
use SpomkyLabs\Pki\X509\Certificate\Extension\Extension;
use SpomkyLabs\Pki\X509\Certificate\Extension\IssuerAlternativeNameExtension;
use SpomkyLabs\Pki\X509\Certificate\Extension\KeyUsageExtension;
use SpomkyLabs\Pki\X509\Certificate\Extension\SubjectKeyIdentifierExtension;
use SpomkyLabs\Pki\X509\Certificate\TBSCertificate;
use SpomkyLabs\Pki\X509\Certificate\Validity;
use SpomkyLabs\Pki\X509\GeneralName\DirectoryName;
use SpomkyLabs\Pki\X509\GeneralName\GeneralNames;
use SpomkyLabs\Pki\X509\GeneralName\RFC822Name;
use SpomkyLabs\Pki\X509\GeneralName\UniformResourceIdentifier;

#[CoversClass(CertificateDetails::class)]
#[CoversClass(CrlDistributionPoint::class)]
#[CoversClass(NameAttribute::class)]
#[UsesClass(Asn1Text::class)]
#[UsesClass(Certificate::class)]
#[UsesClass(CertificateFactory::class)]
#[UsesClass(Helpers::class)]
#[UsesClass(Helpers\Base64Url::class)]
final class CertificateDetailsTest extends TestCase
{
    private const EXAMPLE_PURPOSE = '1.3.6.1.5.5.7.3.3';


    private PrivateKeyInfo $key;


    protected function setUp(): void
    {
        $this->key = CertificateBuilder::ecKey();
    }


    /**
     * The details of a certificate read by the library from its DER.
     */
    private function details(
        Extension ...$extensions,
    ): CertificateDetails {
        return $this->read(CertificateBuilder::certificate(
            'CN=Signer,ST=Zagreb,C=HR',
            $this->key,
            'CN=Issuer,C=HR',
            $this->key,
            array_values($extensions),
        ));
    }


    private function read(string $der): CertificateDetails
    {
        return (new CertificateFactory(new Helpers()))->fromDer($der)->getDetails();
    }


    private function tbsCertificate(PrivateKeyInfo $key, ?Name $subject = null): TBSCertificate
    {
        return TBSCertificate::create(
            $subject ?? Name::fromString('CN=Signer'),
            $key->publicKeyInfo(),
            Name::fromString('CN=Issuer'),
            Validity::fromStrings('-1 hour', '+1 day'),
        );
    }


    public function testGivesAnEmptyAnswerForEachExtensionNotThere(): void
    {
        $details = $this->details();

        $this->assertSame([], $details->getExtensions());
        $this->assertSame([], $details->getCriticalExtensionOids());
        $this->assertNull($details->getKeyUsages());
        $this->assertNull($details->getExtendedKeyUsageOids());
        $this->assertNull($details->getPathLengthConstraint());
        $this->assertNull($details->getSubjectKeyIdentifier());
        $this->assertNull($details->getAuthorityKeyIdentifier());
        $this->assertSame([], $details->getIssuerAlternativeNameUris());
        $this->assertSame([], $details->getIssuerAlternativeNameEmails());
        $this->assertFalse($details->hasOtherIssuerAlternativeNames());
        $this->assertSame([], $details->getCrlDistributionPoints());
    }


    public function testGivesTheVersion(): void
    {
        $this->assertSame(1, $this->details()->getVersion());
        $this->assertSame(3, $this->details(BasicConstraintsExtension::create(true, false))->getVersion());
    }


    /**
     * @return iterable<string,array{string, string}>
     */
    public static function serialNumberProvider(): iterable
    {
        yield 'one octet' => ['127', '7f'];
        yield 'a first bit set' => ['128', '0080'];
        yield 'zero' => ['0', '00'];
        yield 'a negative one' => ['-129', 'ff7f'];
        yield 'twenty octets' => [
            gmp_strval(gmp_init('7f' . str_repeat('00', 19), 16)),
            '7f' . str_repeat('00', 19),
        ];
        yield 'the most octets pki-framework takes' => [
            gmp_strval(gmp_init('11' . str_repeat('22', 63), 16)),
            '11' . str_repeat('22', 63),
        ];
    }


    #[DataProvider('serialNumberProvider')]
    public function testGivesTheOctetsOfTheSerialNumber(string $serialNumber, string $expected): void
    {
        $der = $this->tbsCertificate($this->key)
            ->withSerialNumber($serialNumber)
            ->sign(ECDSAWithSHA256AlgorithmIdentifier::create(), $this->key)
            ->toDER();

        $this->assertSame($expected, bin2hex($this->read($der)->getSerialNumberBytes()));
    }


    /**
     * The factory reads no certificate in which they differ, so this one is put together here.
     */
    public function testTellsTheTwoSignatureAlgorithmsApart(): void
    {
        $certificate = $this->tbsCertificate($this->key)
            ->sign(ECDSAWithSHA256AlgorithmIdentifier::create(), $this->key);
        $other = PkiCertificate::create(
            $certificate->tbsCertificate(),
            ECDSAWithSHA384AlgorithmIdentifier::create(),
            $certificate->signatureValue(),
        );
        $details = new CertificateDetails($other);

        $this->assertSame('1.2.840.10045.4.3.3', $details->getSignatureAlgorithmOid());
        $this->assertSame('1.2.840.10045.4.3.2', $details->getSignedSignatureAlgorithmOid());
    }


    public function testGivesTheOctetsOfThePublicKey(): void
    {
        $bytes = $this->details()->getSubjectPublicKeyBytes();

        $this->assertSame($this->key->publicKeyInfo()->publicKeyData()->string(), $bytes);
        $this->assertSame("\x04", $bytes[0]);
        $this->assertSame(65, strlen($bytes));

        $compressed = $this->read(CertificateBuilder::certificate(
            'CN=Signer',
            $this->key,
            'CN=Issuer',
            $this->key,
            compressedSubjectKey: true,
        ))->getSubjectPublicKeyBytes();
        $this->assertSame(33, strlen($compressed));
        // SEC 1 section 2.3.3: the first octet has the parity of y, which is in the last octet of the point.
        $this->assertSame(chr(2 + (ord($bytes[64]) & 1)) . substr($bytes, 1, 32), $compressed);
    }


    /**
     * A point whose last bit is zero can be given with that bit left out, as one of 519 bits. Its octets are those of
     * the whole point.
     */
    public function testRefusesAPublicKeyWhichIsNotAWholeNumberOfOctets(): void
    {
        $point = "\x04" . str_repeat("\x02", 64);
        $algorithm = $this->key->publicKeyInfo()->algorithmIdentifier();
        $subjectPublicKeyInfo = static fn(int $unusedBits): PublicKeyInfo => PublicKeyInfo::fromASN1(Sequence::create(
            $algorithm->toASN1(),
            BitString::create($point, $unusedBits),
        ));
        $details = fn(int $unusedBits): CertificateDetails => $this->read(TBSCertificate::create(
            Name::fromString('CN=Signer'),
            $subjectPublicKeyInfo($unusedBits),
            Name::fromString('CN=Issuer'),
            Validity::fromStrings('-1 hour', '+1 day'),
        )->withSerialNumber(1)->sign(ECDSAWithSHA256AlgorithmIdentifier::create(), $this->key)->toDER());

        $this->assertSame($point, $details(0)->getSubjectPublicKeyBytes());

        $this->expectException(X509Exception::class);
        $this->expectExceptionMessage('subject public key');

        $details(1)->getSubjectPublicKeyBytes();
    }


    public function testGivesTheNames(): void
    {
        $details = $this->details();

        $this->assertSame(
            bin2hex(Name::fromString('CN=Signer,ST=Zagreb,C=HR')->toASN1()->toDER()),
            bin2hex($details->getSubjectNameDer()),
        );
        $this->assertSame(
            bin2hex(Name::fromString('CN=Issuer,C=HR')->toASN1()->toDER()),
            bin2hex($details->getIssuerNameDer()),
        );
        $this->assertEquals(
            [
                new NameAttribute(NameAttribute::OID_COUNTRY, 'HR', 19),
                new NameAttribute(NameAttribute::OID_STATE_OR_PROVINCE, 'Zagreb', 12),
                new NameAttribute(NameAttribute::OID_COMMON_NAME, 'Signer', 12),
            ],
            $details->getSubjectAttributes(),
        );
        $this->assertEquals(
            [
                new NameAttribute(NameAttribute::OID_COUNTRY, 'HR', 19),
                new NameAttribute(NameAttribute::OID_COMMON_NAME, 'Issuer', 12),
            ],
            $details->getIssuerAttributes(),
        );
    }


    /**
     * The same text in two string types is two encodings, and a TeletexString is no text the library reads.
     */
    public function testTellsTheStringTypeOfAnAttribute(): void
    {
        $attributes = array_map(
            static fn(\SpomkyLabs\Pki\ASN1\Element $value): RDN => RDN::create(AttributeTypeAndValue::create(
                AttributeType::create(NameAttribute::OID_ORGANIZATION),
                UnknownAttributeValue::create(NameAttribute::OID_ORGANIZATION, $value),
            )),
            [UTF8String::create('Org'), PrintableString::create('Org'), T61String::create('Org')],
        );
        $der = $this->tbsCertificate($this->key, Name::create(...$attributes))
            ->sign(ECDSAWithSHA256AlgorithmIdentifier::create(), $this->key)
            ->toDER();
        $subjectAttributes = $this->read($der)->getSubjectAttributes();

        $this->assertEquals(
            [
                new NameAttribute(NameAttribute::OID_ORGANIZATION, 'Org', 12),
                new NameAttribute(NameAttribute::OID_ORGANIZATION, 'Org', 19),
                new NameAttribute(NameAttribute::OID_ORGANIZATION, null, 20),
            ],
            $subjectAttributes,
        );
        // Which assertEquals() takes for an empty string.
        $this->assertNull($subjectAttributes[2]->text);
    }


    /**
     * A string in parts, which BER has and DER does not, has the tag number of its type all the same. OpenSSL takes
     * one, and pki-framework leaves it as it is in an attribute whose type it does not know.
     */
    public function testGivesNoStringTypeOfAnAttributeWhichIsNoString(): void
    {
        $organizationIdentifier = '2.5.4.97';
        $name = Name::create(RDN::create(AttributeTypeAndValue::create(
            AttributeType::create($organizationIdentifier),
            UnknownAttributeValue::create(
                $organizationIdentifier,
                ConstructedString::create(UTF8String::create('Org')),
            ),
        )));
        $der = $this->tbsCertificate($this->key, $name)
            ->sign(ECDSAWithSHA256AlgorithmIdentifier::create(), $this->key)
            ->toDER();
        // The value as it is in the certificate: a constructed UTF8String with a primitive one in it.
        $this->assertStringContainsString("\x2c\x05\x0c\x03Org", $der);

        $subjectAttributes = $this->read($der)->getSubjectAttributes();

        $this->assertCount(1, $subjectAttributes);
        $this->assertSame($organizationIdentifier, $subjectAttributes[0]->oid);
        $this->assertNull($subjectAttributes[0]->text);
        $this->assertNull($subjectAttributes[0]->stringType);
    }


    public function testGivesEveryAttributeOfARelativeDistinguishedName(): void
    {
        $attribute = static fn(string $oid, string $text): AttributeTypeAndValue => AttributeTypeAndValue::create(
            AttributeType::create($oid),
            UnknownAttributeValue::create($oid, UTF8String::create($text)),
        );
        $name = Name::create(RDN::create(
            $attribute(NameAttribute::OID_COMMON_NAME, 'Signer'),
            $attribute(NameAttribute::OID_ORGANIZATION, 'Org'),
        ));
        $der = $this->tbsCertificate($this->key, $name)
            ->sign(ECDSAWithSHA256AlgorithmIdentifier::create(), $this->key)
            ->toDER();

        // DER sorts the members of a SET by their octets, of which the second is the length.
        $this->assertEquals(
            [
                new NameAttribute(NameAttribute::OID_ORGANIZATION, 'Org', 12),
                new NameAttribute(NameAttribute::OID_COMMON_NAME, 'Signer', 12),
            ],
            $this->read($der)->getSubjectAttributes(),
        );
    }


    public function testGivesTheExtensions(): void
    {
        $details = $this->details(
            KeyUsageExtension::create(true, KeyUsageExtension::DIGITAL_SIGNATURE),
            ExtendedKeyUsageExtension::create(true, self::EXAMPLE_PURPOSE, '1.2.3'),
            SubjectKeyIdentifierExtension::create(false, 'subject'),
        );

        $this->assertSame(
            ['2.5.29.15' => true, '2.5.29.37' => true, '2.5.29.14' => false],
            $details->getExtensions(),
        );
        $this->assertSame(['2.5.29.15', '2.5.29.37'], $details->getCriticalExtensionOids());
        $this->assertSame([KeyUsageEnum::DigitalSignature], $details->getKeyUsages());
        $this->assertSame([self::EXAMPLE_PURPOSE, '1.2.3'], $details->getExtendedKeyUsageOids());
        $this->assertSame('subject', $details->getSubjectKeyIdentifier());
    }


    /**
     * @return iterable<string,array{int, \SimpleSAML\OpenID\X509\KeyUsageEnum}>
     */
    public static function keyUsageProvider(): iterable
    {
        yield 'digitalSignature' => [KeyUsageExtension::DIGITAL_SIGNATURE, KeyUsageEnum::DigitalSignature];
        yield 'nonRepudiation' => [KeyUsageExtension::NON_REPUDIATION, KeyUsageEnum::NonRepudiation];
        yield 'keyEncipherment' => [KeyUsageExtension::KEY_ENCIPHERMENT, KeyUsageEnum::KeyEncipherment];
        yield 'dataEncipherment' => [KeyUsageExtension::DATA_ENCIPHERMENT, KeyUsageEnum::DataEncipherment];
        yield 'keyAgreement' => [KeyUsageExtension::KEY_AGREEMENT, KeyUsageEnum::KeyAgreement];
        yield 'keyCertSign' => [KeyUsageExtension::KEY_CERT_SIGN, KeyUsageEnum::KeyCertSign];
        yield 'cRLSign' => [KeyUsageExtension::CRL_SIGN, KeyUsageEnum::CrlSign];
        yield 'encipherOnly' => [KeyUsageExtension::ENCIPHER_ONLY, KeyUsageEnum::EncipherOnly];
        yield 'decipherOnly' => [KeyUsageExtension::DECIPHER_ONLY, KeyUsageEnum::DecipherOnly];
    }


    #[DataProvider('keyUsageProvider')]
    public function testNamesEachKeyUsage(int $bit, KeyUsageEnum $expected): void
    {
        $this->assertSame([$expected], $this->details(KeyUsageExtension::create(true, $bit))->getKeyUsages());
    }


    public function testGivesEveryKeyUsage(): void
    {
        $this->assertSame(
            [KeyUsageEnum::DigitalSignature, KeyUsageEnum::KeyAgreement, KeyUsageEnum::DecipherOnly],
            $this->details(KeyUsageExtension::create(
                true,
                KeyUsageExtension::DIGITAL_SIGNATURE | KeyUsageExtension::KEY_AGREEMENT |
                KeyUsageExtension::DECIPHER_ONLY,
            ))->getKeyUsages(),
        );
    }


    public function testGivesThePathLength(): void
    {
        foreach ([0, 3] as $pathLength) {
            $this->assertSame(
                $pathLength,
                $this->details(BasicConstraintsExtension::create(true, true, $pathLength))->getPathLengthConstraint(),
            );
        }

        $this->assertNull($this->details(BasicConstraintsExtension::create(true, true))->getPathLengthConstraint());
    }


    public function testGivesTheAuthorityKeyIdentifier(): void
    {
        $issuer = GeneralNames::create(DirectoryName::fromDNString('CN=Issuer'));

        $this->assertSame(
            'authority',
            $this->details(AuthorityKeyIdentifierExtension::create(false, 'authority'))->getAuthorityKeyIdentifier(),
        );
        $this->assertNull(
            $this->details(AuthorityKeyIdentifierExtension::create(false, null, $issuer, '1'))
                ->getAuthorityKeyIdentifier(),
        );
    }


    public function testGivesTheIssuerAlternativeNamesByTheirType(): void
    {
        $details = $this->details(IssuerAlternativeNameExtension::create(false, GeneralNames::create(
            UniformResourceIdentifier::create('https://issuer.example.org'),
            RFC822Name::create('ca@example.org'),
            DirectoryName::fromDNString('CN=Issuer'),
            UniformResourceIdentifier::create('https://other.example.org'),
        )));

        $this->assertSame(
            ['https://issuer.example.org', 'https://other.example.org'],
            $details->getIssuerAlternativeNameUris(),
        );
        $this->assertSame(['ca@example.org'], $details->getIssuerAlternativeNameEmails());
        $this->assertTrue($details->hasOtherIssuerAlternativeNames());

        $this->assertFalse($this->details(IssuerAlternativeNameExtension::create(false, GeneralNames::create(
            RFC822Name::create('ca@example.org'),
            UniformResourceIdentifier::create('https://issuer.example.org'),
        )))->hasOtherIssuerAlternativeNames());
    }


    public function testGivesTheCrlDistributionPoints(): void
    {
        $issuer = GeneralNames::create(DirectoryName::fromDNString('CN=Issuer'));
        $details = $this->details(CRLDistributionPointsExtension::create(
            false,
            DistributionPoint::create(FullName::fromURI('http://crl.example.org/1')),
            DistributionPoint::create(
                FullName::create(GeneralNames::create(
                    UniformResourceIdentifier::create('http://crl.example.org/2'),
                    DirectoryName::fromDNString('CN=CRL'),
                    UniformResourceIdentifier::create('ldap://crl.example.org/2'),
                )),
                ReasonFlags::create(ReasonFlags::KEY_COMPROMISE),
            ),
            DistributionPoint::create(null, null, $issuer),
            DistributionPoint::create(RelativeName::create(RDN::fromAttributeValues(CommonNameValue::create('CRL')))),
        ));

        $this->assertEquals(
            [
                new CrlDistributionPoint(['http://crl.example.org/1'], false, false, false),
                new CrlDistributionPoint(['http://crl.example.org/2', 'ldap://crl.example.org/2'], true, true, false),
                new CrlDistributionPoint([], false, false, true),
                new CrlDistributionPoint([], true, false, false),
            ],
            $details->getCrlDistributionPoints(),
        );
    }


    /**
     * A certificate put together in PHP can lack what one read from its DER always has.
     */
    public function testReportsAPartWhichCanNotBeRead(): void
    {
        $certificate = PkiCertificate::create(
            $this->tbsCertificate($this->key),
            ECDSAWithSHA256AlgorithmIdentifier::create(),
            $this->tbsCertificate($this->key)
                ->sign(ECDSAWithSHA256AlgorithmIdentifier::create(), $this->key)
                ->signatureValue(),
        );

        $this->expectException(X509Exception::class);
        $this->expectExceptionMessage('serial number');

        (new CertificateDetails($certificate))->getSerialNumberBytes();
    }
}
