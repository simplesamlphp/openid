<?php

declare(strict_types=1);

namespace SimpleSAML\Test\OpenID\X509;

use Jose\Component\KeyManagement\JWKFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use SimpleSAML\OpenID\Exceptions\X509Exception;
use SimpleSAML\OpenID\Helpers;
use SimpleSAML\OpenID\X509\Asn1Text;
use SimpleSAML\OpenID\X509\Certificate;
use SimpleSAML\OpenID\X509\CertificateIdentityTypeEnum;
use SimpleSAML\OpenID\X509\Factories\CertificateFactory;
use SpomkyLabs\Pki\ASN1\Element;
use SpomkyLabs\Pki\CryptoTypes\Asymmetric\PrivateKeyInfo;
use SpomkyLabs\Pki\X509\Certificate\Certificate as PkiCertificate;
use SpomkyLabs\Pki\X509\Certificate\Extension\BasicConstraintsExtension;
use SpomkyLabs\Pki\X509\Certificate\Extension\KeyUsageExtension;

#[CoversClass(Certificate::class)]
#[UsesClass(Asn1Text::class)]
#[UsesClass(CertificateFactory::class)]
#[UsesClass(CertificateIdentityTypeEnum::class)]
#[UsesClass(Helpers::class)]
#[UsesClass(Helpers\Base64Url::class)]
#[UsesClass(Helpers\Jwk::class)]
final class CertificateTest extends TestCase
{
    protected CertificateFactory $certificateFactory;

    protected PrivateKeyInfo $issuerKey;

    protected PrivateKeyInfo $subjectKey;

    protected Certificate $issuer;

    protected Certificate $subject;


    protected function setUp(): void
    {
        $this->certificateFactory = new CertificateFactory(new Helpers());

        $this->issuerKey = CertificateBuilder::ecKey();
        $this->subjectKey = CertificateBuilder::ecKey();

        $this->issuer = $this->certificate(
            'CN=Issuer,O=Example',
            $this->issuerKey,
            'CN=Issuer,O=Example',
            $this->issuerKey,
            CertificateBuilder::caExtensions(),
        );
        $this->subject = $this->certificate(
            'CN=Wallet Provider,O=Example,C=HR',
            $this->subjectKey,
            'CN=Issuer,O=Example',
            $this->issuerKey,
            CertificateBuilder::leafExtensions(
                ['https://wallet.example.org', 'https://wallet.example.org/provider'],
                ['wallet.example.org', 'Provider.Example.ORG'],
            ),
            '2025-01-01 00:00:00',
            '2035-01-01 00:00:00',
        );
    }


    /**
     * @param list<\SpomkyLabs\Pki\X509\Certificate\Extension\Extension> $extensions
     */
    protected function certificate(
        string $subject,
        PrivateKeyInfo $subjectKey,
        string $issuer,
        PrivateKeyInfo $issuerKey,
        array $extensions = [],
        string $notBefore = '-1 hour',
        string $notAfter = '+1 day',
    ): Certificate {
        return $this->certificateFactory->fromDer(
            CertificateBuilder::certificate(
                $subject,
                $subjectKey,
                $issuer,
                $issuerKey,
                $extensions,
                $notBefore,
                $notAfter,
            ),
        );
    }


    /**
     * @return array<string,mixed>
     */
    protected function publicJwk(PrivateKeyInfo $key): array
    {
        return (new Helpers())->jwk()->getRequiredMembers(
            (new JWKFactory())->fromKey($key->toPEM()->string())->toPublic()->all(),
        );
    }


    public function testHasTheEncodingsItWasReadFrom(): void
    {
        $der = $this->subject->getDer();

        $this->assertSame(base64_encode($der), $this->subject->getX5cValue());
        $this->assertStringStartsWith("-----BEGIN CERTIFICATE-----\n", $this->subject->getPem());
        $this->assertStringEndsWith("\n-----END CERTIFICATE-----\n", $this->subject->getPem());
        $this->assertSame($der, $this->certificateFactory->fromPem($this->subject->getPem())->getDer());

        $openSslExport = '';
        $this->assertTrue(openssl_x509_export($this->subject->getOpenSslCertificate(), $openSslExport));
        $this->assertSame($this->subject->getPem(), $openSslExport);
    }


    public function testEqualsComparesTheEncodings(): void
    {
        $this->assertTrue($this->subject->equals($this->certificateFactory->fromDer($this->subject->getDer())));
        $this->assertFalse($this->subject->equals($this->issuer));
    }


    public function testCanGetTheNames(): void
    {
        $this->assertSame('cn=Wallet Provider,o=Example,c=HR', $this->subject->getSubjectDn());
        $this->assertSame('cn=Issuer,o=Example', $this->subject->getIssuerDn());
    }


    public function testCanGetTheValidityPeriod(): void
    {
        $notBefore = strtotime('2025-01-01T00:00:00Z');
        $notAfter = strtotime('2035-01-01T00:00:00Z');

        $this->assertSame($notBefore, $this->subject->getNotBefore());
        $this->assertSame($notAfter, $this->subject->getNotAfter());

        $this->assertFalse($this->subject->isValidAt($notBefore - 1));
        $this->assertTrue($this->subject->isValidAt($notBefore));
        $this->assertTrue($this->subject->isValidAt($notAfter));
        $this->assertFalse($this->subject->isValidAt($notAfter + 1));
    }


    public function testTellsACertificateAuthority(): void
    {
        $withoutBasicConstraints = $this->certificate(
            'CN=Plain',
            $this->subjectKey,
            'CN=Issuer,O=Example',
            $this->issuerKey,
        );

        $this->assertTrue($this->issuer->isCertificateAuthority());
        $this->assertFalse($this->subject->isCertificateAuthority());
        $this->assertFalse($withoutBasicConstraints->isCertificateAuthority());
    }


    public function testTellsWhetherTheKeyMaySignAnythingButCertificates(): void
    {
        $withoutKeyUsage = $this->certificate(
            'CN=Plain',
            $this->subjectKey,
            'CN=Issuer,O=Example',
            $this->issuerKey,
            [BasicConstraintsExtension::create(true, false)],
        );
        $keyAgreementOnly = $this->certificate(
            'CN=Key Agreement',
            $this->subjectKey,
            'CN=Issuer,O=Example',
            $this->issuerKey,
            CertificateBuilder::leafExtensions([], [], KeyUsageExtension::KEY_AGREEMENT),
        );
        $both = $this->certificate(
            'CN=Both',
            $this->subjectKey,
            'CN=Issuer,O=Example',
            $this->issuerKey,
            CertificateBuilder::leafExtensions(
                [],
                [],
                KeyUsageExtension::KEY_AGREEMENT | KeyUsageExtension::DIGITAL_SIGNATURE,
            ),
        );

        $this->assertTrue($this->subject->allowsDigitalSignature());
        $this->assertTrue($withoutKeyUsage->allowsDigitalSignature());
        $this->assertTrue($both->allowsDigitalSignature());
        $this->assertFalse($keyAgreementOnly->allowsDigitalSignature());
        $this->assertFalse($this->issuer->allowsDigitalSignature());
    }


    public function testTellsSelfIssuedFromSelfSigned(): void
    {
        $selfIssuedOnly = $this->certificate(
            'CN=Same Name',
            $this->subjectKey,
            'CN=Same Name',
            $this->issuerKey,
        );

        $this->assertTrue($this->issuer->isSelfIssued());
        $this->assertTrue($this->issuer->isSelfSigned());

        $this->assertTrue($selfIssuedOnly->isSelfIssued());
        $this->assertFalse($selfIssuedOnly->isSelfSigned());

        $this->assertFalse($this->subject->isSelfIssued());
        $this->assertFalse($this->subject->isSelfSigned());
    }


    public function testComparesNamesAsNamesForSelfIssued(): void
    {
        $differentCase = $this->certificate(
            'CN=Same Name',
            $this->subjectKey,
            'cn=same NAME',
            $this->subjectKey,
        );

        $this->assertTrue($differentCase->isSelfIssued());
        $this->assertTrue($differentCase->isSelfSigned());
    }


    public function testTellsWhichCertificateSignedIt(): void
    {
        $this->assertTrue($this->subject->isSignedBy($this->issuer));
        $this->assertFalse($this->subject->isSignedBy($this->subject));
        $this->assertTrue($this->issuer->isSignedBy($this->issuer));
    }


    public function testASignatureOfAnotherKeyTypeDoesNotVerify(): void
    {
        $rsaKey = CertificateBuilder::rsaKey();
        $rsaIssuer = $this->certificate('CN=Issuer,O=Example', $rsaKey, 'CN=Issuer,O=Example', $rsaKey);

        $this->assertFalse($this->subject->isSignedBy($rsaIssuer));
        $this->assertFalse($this->subject->isIssuedBy($rsaIssuer));
    }


    public function testTellsWhichCertificateIssuedIt(): void
    {
        $sameKeyOtherName = $this->certificate(
            'CN=Other Name',
            $this->issuerKey,
            'CN=Other Name',
            $this->issuerKey,
            CertificateBuilder::caExtensions(),
        );
        $sameNameOtherKey = $this->certificate(
            'CN=Issuer,O=Example',
            CertificateBuilder::ecKey(),
            'CN=Issuer,O=Example',
            $this->issuerKey,
            CertificateBuilder::caExtensions(),
        );

        $this->assertTrue($this->subject->isIssuedBy($this->issuer));
        // The signature verifies, but the name is not the one the certificate names as its issuer.
        $this->assertTrue($this->subject->isSignedBy($sameKeyOtherName));
        $this->assertFalse($this->subject->isIssuedBy($sameKeyOtherName));
        // The name matches, but the key did not sign it.
        $this->assertFalse($this->subject->isIssuedBy($sameNameOtherKey));
    }


    public function testCanGetTheSubjectAlternativeNames(): void
    {
        $this->assertSame(
            ['https://wallet.example.org', 'https://wallet.example.org/provider'],
            $this->subject->getSubjectAlternativeNameUris(),
        );
        $this->assertSame(
            ['wallet.example.org', 'Provider.Example.ORG'],
            $this->subject->getSubjectAlternativeNameDnsNames(),
        );
        $this->assertSame([], $this->issuer->getSubjectAlternativeNameUris());
        $this->assertSame([], $this->issuer->getSubjectAlternativeNameDnsNames());
    }


    public function testDoesNotMixTheSubjectAlternativeNameTypes(): void
    {
        $uriOnly = $this->certificate(
            'CN=URI Only',
            $this->subjectKey,
            'CN=Issuer,O=Example',
            $this->issuerKey,
            CertificateBuilder::leafExtensions(['https://wallet.example.org']),
        );

        $this->assertSame([], $uriOnly->getSubjectAlternativeNameDnsNames());
        $this->assertFalse(
            $uriOnly->hasIdentity(
                CertificateIdentityTypeEnum::SubjectAlternativeNameDnsName,
                'https://wallet.example.org',
            ),
        );
    }


    /**
     * @return \Iterator<string, array{\SimpleSAML\OpenID\X509\CertificateIdentityTypeEnum, string, bool}>
     */
    public static function identityProvider(): \Iterator
    {
        yield 'URI' => [CertificateIdentityTypeEnum::SubjectAlternativeNameUri, 'https://wallet.example.org', true];
        yield 'second URI' => [
            CertificateIdentityTypeEnum::SubjectAlternativeNameUri,
            'https://wallet.example.org/provider',
            true,
        ];
        yield 'URI in another case' => [
            CertificateIdentityTypeEnum::SubjectAlternativeNameUri,
            'https://WALLET.example.org',
            false,
        ];
        yield 'URI with a trailing slash' => [
            CertificateIdentityTypeEnum::SubjectAlternativeNameUri,
            'https://wallet.example.org/',
            false,
        ];
        yield 'URI prefix' => [CertificateIdentityTypeEnum::SubjectAlternativeNameUri, 'https://wallet', false];
        yield 'URI empty' => [CertificateIdentityTypeEnum::SubjectAlternativeNameUri, '', false];
        yield 'DNS name' => [CertificateIdentityTypeEnum::SubjectAlternativeNameDnsName, 'wallet.example.org', true];
        yield 'DNS name in another case' => [
            CertificateIdentityTypeEnum::SubjectAlternativeNameDnsName,
            'WALLET.Example.org',
            true,
        ];
        yield 'DNS name listed in mixed case' => [
            CertificateIdentityTypeEnum::SubjectAlternativeNameDnsName,
            'provider.example.org',
            true,
        ];
        yield 'DNS name of a URI' => [
            CertificateIdentityTypeEnum::SubjectAlternativeNameDnsName,
            'https://wallet.example.org',
            false,
        ];
        yield 'DNS name other' => [CertificateIdentityTypeEnum::SubjectAlternativeNameDnsName, 'example.org', false];
        yield 'DNS name empty' => [CertificateIdentityTypeEnum::SubjectAlternativeNameDnsName, '', false];
        yield 'DN' => [
            CertificateIdentityTypeEnum::SubjectDistinguishedName,
            'CN=Wallet Provider,O=Example,C=HR',
            true,
        ];
        yield 'DN with the attribute types in lower case' => [
            CertificateIdentityTypeEnum::SubjectDistinguishedName,
            'cn=Wallet Provider,o=Example,c=HR',
            true,
        ];
        yield 'DN with a value in another case' => [
            CertificateIdentityTypeEnum::SubjectDistinguishedName,
            'CN=wallet provider,O=Example,C=HR',
            false,
        ];
        yield 'DN in another order' => [
            CertificateIdentityTypeEnum::SubjectDistinguishedName,
            'C=HR,O=Example,CN=Wallet Provider',
            false,
        ];
        yield 'DN missing an attribute' => [
            CertificateIdentityTypeEnum::SubjectDistinguishedName,
            'CN=Wallet Provider,O=Example',
            false,
        ];
        yield 'DN with an extra attribute' => [
            CertificateIdentityTypeEnum::SubjectDistinguishedName,
            'CN=Wallet Provider,OU=Unit,O=Example,C=HR',
            false,
        ];
        yield 'DN of the issuer' => [
            CertificateIdentityTypeEnum::SubjectDistinguishedName,
            'CN=Issuer,O=Example',
            false,
        ];
        yield 'DN empty' => [CertificateIdentityTypeEnum::SubjectDistinguishedName, '', false];
    }


    #[DataProvider('identityProvider')]
    public function testHasIdentity(CertificateIdentityTypeEnum $type, string $value, bool $expected): void
    {
        $this->assertSame($expected, $this->subject->hasIdentity($type, $value));
    }


    public function testComparesASubjectDnOnlyWhenItsValuesAreText(): void
    {
        // A TeletexString CN of "ABC", which the comparison would write as "#1403414243", and a UTF8String CN
        // which holds that text itself.
        $teletex = $this->certificate('CN=#1403414243', $this->subjectKey, 'CN=Issuer,O=Example', $this->issuerKey);
        $literal = $this->certificate('CN=\#1403414243', $this->subjectKey, 'CN=Issuer,O=Example', $this->issuerKey);

        $this->assertFalse(
            $teletex->hasIdentity(CertificateIdentityTypeEnum::SubjectDistinguishedName, 'CN=\#1403414243'),
        );
        $this->assertTrue(
            $literal->hasIdentity(CertificateIdentityTypeEnum::SubjectDistinguishedName, 'CN=\#1403414243'),
        );
    }


    /**
     * @return \Iterator<string, array{string, string, bool}>
     */
    public static function stringTypeProvider(): \Iterator
    {
        // The certificate's subject, written with hexstrings for the string types, and the name it is held to.
        yield 'a BMPString holding the text' => ['CN=#1e0400410042', 'CN=AB', true];
        yield 'a UniversalString holding the text' => ['CN=#1c080000004100000042', 'CN=AB', true];
        yield 'a PrintableString holding the text' => ['CN=#13024142', 'CN=AB', true];
        yield 'a BMPString whose octets spell the text' => ['CN=#1e024142', 'CN=AB', false];
        yield 'an unknown attribute type, its BMPString octets spelling the text' => [
            '2.5.4.9=#1e024142',
            '2.5.4.9=AB',
            false,
        ];
        yield 'an unknown attribute type holding the text' => ['2.5.4.9=AB', '2.5.4.9=AB', true];
        yield 'a TeletexString' => ['CN=#1403414243', 'CN=ABC', false];
        // A relative distinguished name is a set: the order its attributes are given in does not count.
        yield 'a multi-valued RDN given in another order' => ['CN=AB+O=Example', 'O=Example+CN=AB', true];
        yield 'a multi-valued RDN against two RDNs' => ['CN=AB+O=Example', 'CN=AB,O=Example', false];
        // Values which PHP would compare as numbers, and so as equal.
        yield 'a multi-valued RDN of numeric values' => ['CN=1+CN=01', 'CN=1+CN=01', true];
        yield 'a multi-valued RDN of numeric values in another order' => ['CN=1+CN=01', 'CN=01+CN=1', true];
        yield 'the hexstring of a UTF8String' => ['CN=ABC', 'CN=#0c03414243', true];
    }


    #[DataProvider('stringTypeProvider')]
    public function testComparesTheTextOfEachValueWhateverItsStringType(
        string $subject,
        string $name,
        bool $expected,
    ): void {
        $certificate = $this->certificate($subject, $this->subjectKey, 'CN=Issuer,O=Example', $this->issuerKey);

        $this->assertSame(
            $expected,
            $certificate->hasIdentity(CertificateIdentityTypeEnum::SubjectDistinguishedName, $name),
        );
    }


    /**
     * @return \Iterator<string, array{int, string, ?string}>
     */
    public static function decodeTextProvider(): \Iterator
    {
        yield 'ASCII as a PrintableString' => [Element::TYPE_PRINTABLE_STRING, 'AB', 'AB'];
        yield 'a non-ASCII octet in a PrintableString' => [Element::TYPE_PRINTABLE_STRING, "A\xC3\x9F", null];
        yield 'UTF-8' => [Element::TYPE_UTF8_STRING, "\xC3\x9F", "\xC3\x9F"];
        yield 'invalid UTF-8' => [Element::TYPE_UTF8_STRING, "\xC3", null];
        yield 'UCS-2' => [Element::TYPE_BMP_STRING, "\x00\xDF", "\xC3\x9F"];
        yield 'an odd number of octets in a BMPString' => [Element::TYPE_BMP_STRING, "\x00\xDF\x00", null];
        // mbstring would write the surrogate as "?".
        yield 'a lone surrogate in a BMPString' => [Element::TYPE_BMP_STRING, "\xD8\x00", null];
        yield 'UCS-4' => [Element::TYPE_UNIVERSAL_STRING, "\x00\x00\x00\xDF", "\xC3\x9F"];
        yield 'a TeletexString' => [Element::TYPE_T61_STRING, 'AB', null];
        yield 'an OCTET STRING' => [Element::TYPE_OCTET_STRING, 'AB', null];
    }


    #[DataProvider('decodeTextProvider')]
    public function testDecodesTheTextOfAStringStrictly(int $tag, string $octets, ?string $expected): void
    {
        $certificate = new class (
            $this->subject->getDer(),
            $this->subject->getOpenSslCertificate(),
            PkiCertificate::fromDER($this->subject->getDer()),
            new Helpers(),
        ) extends Certificate {
            public function decodeTextOf(int $tag, string $octets): ?string
            {
                return $this->decodeText($tag, $octets);
            }
        };

        $this->assertSame($expected, $certificate->decodeTextOf($tag, $octets));
    }


    public function testRefusesASubjectDnGivenAsAHexstring(): void
    {
        $literal = $this->certificate('CN=\#1403414243', $this->subjectKey, 'CN=Issuer,O=Example', $this->issuerKey);

        $this->expectException(X509Exception::class);
        $this->expectExceptionMessage(
            'The distinguished name holds a value which is not text, such as the hexstring of a TeletexString.',
        );

        $literal->hasIdentity(CertificateIdentityTypeEnum::SubjectDistinguishedName, 'CN=#1403414243');
    }


    public function testRefusesASubjectDnWhichIsNotOne(): void
    {
        $this->expectException(X509Exception::class);
        $this->expectExceptionMessage('Not a distinguished name in the string form of RFC 4514.');

        $this->subject->hasIdentity(CertificateIdentityTypeEnum::SubjectDistinguishedName, 'not a name');
    }


    public function testCanGetTheEcPublicKeyAsAJwk(): void
    {
        $jwk = $this->subject->getPublicKeyJwk();

        $this->assertSame($this->publicJwk($this->subjectKey), $jwk);
        $this->assertSame(['kty', 'crv', 'x', 'y'], array_keys($jwk));
        // The second call returns the kept value.
        $this->assertSame($jwk, $this->subject->getPublicKeyJwk());
    }


    public function testCanGetTheRsaPublicKeyAsAJwk(): void
    {
        $rsaKey = CertificateBuilder::rsaKey();
        $rsaCertificate = $this->certificate('CN=RSA', $rsaKey, 'CN=Issuer,O=Example', $this->issuerKey);

        $jwk = $rsaCertificate->getPublicKeyJwk();

        $this->assertSame($this->publicJwk($rsaKey), $jwk);
        $this->assertSame(['kty', 'n', 'e'], array_keys($jwk));
    }


    public function testRefusesAPublicKeyTheLibraryDoesNotTake(): void
    {
        // A key on a curve Helpers\Jwk::enforcePublicKey() does not know.
        $otherCurveKey = CertificateBuilder::ecKey('secp256k1');
        $otherCurve = $this->certificate('CN=Other Curve', $otherCurveKey, 'CN=Issuer,O=Example', $this->issuerKey);

        $this->expectException(X509Exception::class);
        $this->expectExceptionMessage('Unable to use the certificate public key as a JWK.');

        $otherCurve->getPublicKeyJwk();
    }


    public function testTellsWhetherItHoldsAPublicKey(): void
    {
        $publicJwk = $this->publicJwk($this->subjectKey);

        $this->assertTrue($this->subject->hasPublicKey($publicJwk));
        $this->assertTrue($this->subject->hasPublicKey([...$publicJwk, 'kid' => 'key-1', 'use' => 'sig']));
        $this->assertFalse($this->subject->hasPublicKey($this->publicJwk($this->issuerKey)));
        $this->assertFalse($this->subject->hasPublicKey(CertificateBuilder::privateJwk($this->subjectKey)));
        $this->assertFalse($this->subject->hasPublicKey([]));
    }


    public function testCanGetThePublicKeyDigest(): void
    {
        $details = openssl_pkey_get_details(openssl_pkey_get_public($this->subject->getOpenSslCertificate()));
        $this->assertIsArray($details);
        $this->assertIsString($details['key']);
        $subjectPublicKeyInfo = base64_decode(
            (string)preg_replace('/-----[^-]+-----|\s/', '', $details['key']),
            true,
        );
        $this->assertIsString($subjectPublicKeyInfo);

        $this->assertSame(
            rtrim(strtr(base64_encode(hash('sha256', $subjectPublicKeyInfo, true)), '+/', '-_'), '='),
            $this->subject->getPublicKeySha256(),
        );
    }


    public function testTellsWhetherTwoCertificatesHoldTheSameKey(): void
    {
        $sameKey = $this->certificate('CN=Same Key', $this->subjectKey, 'CN=Same Key', $this->subjectKey);

        $this->assertTrue($this->subject->hasSamePublicKeyAs($sameKey));
        $this->assertFalse($this->subject->hasSamePublicKeyAs($this->issuer));
    }
}
