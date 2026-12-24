<?php

declare(strict_types=1);

namespace SimpleSAML\Test\OpenID\X509\Factories;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use SimpleSAML\OpenID\Exceptions\X509Exception;
use SimpleSAML\OpenID\Helpers;
use SimpleSAML\OpenID\X509\Certificate;
use SimpleSAML\OpenID\X509\CertificateChain;
use SimpleSAML\OpenID\X509\Factories\CertificateFactory;
use SimpleSAML\Test\OpenID\X509\CertificateBuilder;

#[CoversClass(CertificateFactory::class)]
#[UsesClass(Certificate::class)]
#[UsesClass(CertificateChain::class)]
#[UsesClass(Helpers::class)]
#[UsesClass(Helpers\Base64Url::class)]
final class CertificateFactoryTest extends TestCase
{
    protected string $leafDer;

    protected string $intermediateDer;


    protected function setUp(): void
    {
        $intermediateKey = CertificateBuilder::ecKey();

        $this->intermediateDer = CertificateBuilder::certificate(
            'CN=Intermediate',
            $intermediateKey,
            'CN=Root',
            CertificateBuilder::ecKey(),
            CertificateBuilder::caExtensions(),
        );
        $this->leafDer = CertificateBuilder::certificate(
            'CN=Leaf',
            CertificateBuilder::ecKey(),
            'CN=Intermediate',
            $intermediateKey,
            CertificateBuilder::leafExtensions(['https://wallet.example.org'], ['wallet.example.org']),
        );
    }


    protected function sut(): CertificateFactory
    {
        return new CertificateFactory(new Helpers());
    }


    protected function failure(callable $call): string
    {
        try {
            $call();
        } catch (X509Exception $x509Exception) {
            return $x509Exception->getMessage();
        }

        $this->fail('The data was accepted.');
    }


    public function testCanReadACertificateFromDer(): void
    {
        $certificate = $this->sut()->fromDer($this->leafDer);

        $this->assertSame($this->leafDer, $certificate->getDer());
        $this->assertSame('cn=Leaf', $certificate->getSubjectDn());
    }


    public function testRefusesNoData(): void
    {
        $this->assertSame(
            'No certificate data.',
            $this->failure(fn(): Certificate => $this->sut()->fromDer('')),
        );
    }


    public function testRefusesALargerCertificateThanTheBound(): void
    {
        $this->assertSame(
            'Certificate is larger than 16384 octets.',
            $this->failure(
                fn(): Certificate => $this->sut()->fromDer(
                    str_repeat('a', CertificateFactory::MAX_CERTIFICATE_OCTETS + 1),
                ),
            ),
        );
    }


    public function testRefusesDataWhichIsNoCertificate(): void
    {
        $this->assertStringStartsWith(
            'OpenSSL is unable to read the certificate',
            $this->failure(fn(): Certificate => $this->sut()->fromDer('not a certificate')),
        );
    }


    public function testRefusesOctetsAfterTheCertificate(): void
    {
        $this->assertSame(
            'OpenSSL does not read the certificate back into the same DER encoding.',
            $this->failure(fn(): Certificate => $this->sut()->fromDer($this->leafDer . "\x00")),
        );
    }


    public function testRefusesAnEncodingPkiFrameworkReadsDifferently(): void
    {
        $der = CertificateBuilder::certificateWithExplicitNonCriticalFlag(CertificateBuilder::ecKey());

        // The control: OpenSSL takes the certificate, and writes the same octets back.
        $openSslCertificate = openssl_x509_read(CertificateBuilder::pem($der));
        $this->assertNotFalse($openSslCertificate);
        $this->assertTrue(openssl_x509_export($openSslCertificate, $exported));
        $this->assertSame(CertificateBuilder::pem($der), $exported);

        $this->assertSame(
            'pki-framework does not read the certificate back into the same DER encoding.',
            $this->failure(fn(): Certificate => $this->sut()->fromDer($der)),
        );
    }


    public function testRefusesATruncatedCertificate(): void
    {
        $this->assertStringStartsWith(
            'OpenSSL is unable to read the certificate',
            $this->failure(fn(): Certificate => $this->sut()->fromDer(substr($this->leafDer, 0, -1))),
        );
    }


    public function testCanReadACertificateFromPemWithTextAround(): void
    {
        $pem = "subject=CN = Leaf\nissuer=CN = Intermediate\n" . CertificateBuilder::pem($this->leafDer) .
        "\ntrailing\n";

        $this->assertSame($this->leafDer, $this->sut()->fromPem($pem)->getDer());
    }


    public function testReadsPemWithWindowsLineEndings(): void
    {
        $pem = str_replace("\n", "\r\n", CertificateBuilder::pem($this->leafDer));

        $this->assertSame($this->leafDer, $this->sut()->fromPem($pem)->getDer());
    }


    /**
     * @return \Iterator<string, array{string, string}>
     */
    public static function invalidPemProvider(): \Iterator
    {
        $body = "MIIB\n";
        yield 'no block' => ['just text', 'No PEM certificate found.'];
        yield 'a begin line only' => ["-----BEGIN CERTIFICATE-----\n" . $body, 'No PEM certificate found.'];
        yield 'a private key' => [
            "-----BEGIN PRIVATE KEY-----\n" . $body . "-----END PRIVATE KEY-----\n",
            'PEM data holds a block which is not a certificate.',
        ];
        yield 'mismatched labels' => [
            "-----BEGIN CERTIFICATE-----\n" . $body . "-----END PUBLIC KEY-----\n",
            'PEM data holds a block which is not a certificate.',
        ];
        yield 'not base64' => [
            "-----BEGIN CERTIFICATE-----\nMII*\n-----END CERTIFICATE-----\n",
            'Certificate data is not in canonical base64.',
        ];
        yield 'empty block' => [
            "-----BEGIN CERTIFICATE-----\n-----END CERTIFICATE-----\n",
            'Certificate data is not in canonical base64.',
        ];
    }


    #[DataProvider('invalidPemProvider')]
    public function testRefusesInvalidPem(string $pem, string $expectedMessage): void
    {
        $this->assertSame($expectedMessage, $this->failure(fn(): Certificate => $this->sut()->fromPem($pem)));
    }


    public function testRefusesAnIncompleteBlockAfterAComplete(): void
    {
        $pem = CertificateBuilder::pem($this->leafDer) . "-----BEGIN CERTIFICATE-----\nMIIB\n";

        $this->assertSame(
            'PEM data holds a block which is not complete.',
            $this->failure(fn(): Certificate => $this->sut()->fromPem($pem)),
        );
    }


    public function testRefusesAPrivateKeyBesideTheCertificate(): void
    {
        $pem = CertificateBuilder::pem($this->leafDer) .
        CertificateBuilder::ecKey()->toPEM()->string() . "\n";

        $this->assertSame(
            'PEM data holds a block which is not a certificate.',
            $this->failure(fn(): CertificateChain => $this->sut()->chainFromPem($pem)),
        );
    }


    public function testRefusesMoreThanOneCertificateWhereOneIsExpected(): void
    {
        $pem = CertificateBuilder::pem($this->leafDer) . CertificateBuilder::pem($this->intermediateDer);

        $this->assertSame(
            'Expected one certificate in the PEM data, found 2.',
            $this->failure(fn(): Certificate => $this->sut()->fromPem($pem)),
        );
    }


    public function testCanReadAChainFromPemInItsOrder(): void
    {
        $pem = CertificateBuilder::pem($this->leafDer) . CertificateBuilder::pem($this->intermediateDer);

        $chain = $this->sut()->chainFromPem($pem);

        $this->assertCount(2, $chain);
        $this->assertSame($this->leafDer, $chain->getLeaf()->getDer());
        $this->assertSame($this->intermediateDer, $chain->getLast()->getDer());
    }


    public function testRefusesALongerChainThanTheBoundFromPem(): void
    {
        $pem = str_repeat(CertificateBuilder::pem($this->leafDer), CertificateFactory::MAX_CHAIN_LENGTH + 1);

        $this->assertSame(
            'A certificate chain holds at most 10 certificates.',
            $this->failure(fn(): CertificateChain => $this->sut()->chainFromPem($pem)),
        );
    }


    public function testCanReadABundleWithoutABound(): void
    {
        $pem = str_repeat(CertificateBuilder::pem($this->intermediateDer), CertificateFactory::MAX_CHAIN_LENGTH + 1);

        $bundle = $this->sut()->bundleFromPem($pem);

        $this->assertCount(CertificateFactory::MAX_CHAIN_LENGTH + 1, $bundle);
        $this->assertSame($this->intermediateDer, $bundle[0]->getDer());
    }


    public function testCanReadAChainFromX5c(): void
    {
        $chain = $this->sut()->chainFromX5c([base64_encode($this->leafDer), base64_encode($this->intermediateDer)]);

        $this->assertSame([base64_encode($this->leafDer), base64_encode($this->intermediateDer)], $chain->getX5c());
    }


    /**
     * @return \Iterator<string, array{mixed, string}>
     */
    public static function invalidX5cShapeProvider(): \Iterator
    {
        yield 'a string' => ['MIIB', 'The x5c value is not a non-empty JSON array.'];
        yield 'null' => [null, 'The x5c value is not a non-empty JSON array.'];
        yield 'an empty array' => [[], 'The x5c value is not a non-empty JSON array.'];
        yield 'an object' => [['leaf' => 'MIIB'], 'The x5c value is not a non-empty JSON array.'];
        yield 'a number' => [[1], 'The x5c value at index 0 is not a string.'];
    }


    #[DataProvider('invalidX5cShapeProvider')]
    public function testRefusesAnX5cOfTheWrongShape(mixed $x5c, string $expectedMessage): void
    {
        $this->assertSame($expectedMessage, $this->failure(fn(): CertificateChain => $this->sut()->chainFromX5c($x5c)));
    }


    public function testRefusesALongerChainThanTheBoundFromX5c(): void
    {
        $x5c = array_fill(0, CertificateFactory::MAX_CHAIN_LENGTH + 1, base64_encode($this->leafDer));

        $this->assertSame(
            'A certificate chain holds at most 10 certificates.',
            $this->failure(fn(): CertificateChain => $this->sut()->chainFromX5c($x5c)),
        );
    }


    /**
     * @return \Iterator<string, array{callable(string): string}>
     */
    public static function nonCanonicalBase64Provider(): \Iterator
    {
        yield 'base64url' => [static fn(string $der): string => strtr(base64_encode($der), '+/', '-_') . '-_'];
        yield 'no padding' => [
            static function (string $der): string {
                // Lengthened until its encoding has padding to leave out.
                $data = $der;

                while (strlen($data) % 3 === 0) {
                    $data .= "\x00";
                }

                return rtrim(base64_encode($data), '=');
            },
        ];
        yield 'a line break' => [static fn(string $der): string => chunk_split(base64_encode($der), 64, "\n")];
        yield 'a space' => [static fn(string $der): string => ' ' . base64_encode($der)];
        yield 'stray bits in the last character' => [
            static function (string $der): string {
                // Two octets after the last full group encode to three characters and a pad, the third of
                // which carries two bits no octet holds; set one.
                $data = $der;

                while (strlen($data) % 3 !== 2) {
                    $data .= "\x00";
                }

                $encoded = base64_encode($data);
                $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789+/';

                return substr($encoded, 0, -2) . $alphabet[(int)strpos($alphabet, $encoded[-2]) + 1] . '=';
            },
        ];
    }


    /**
     * @param callable(string):string $encode
     */
    #[DataProvider('nonCanonicalBase64Provider')]
    public function testRefusesAnX5cValueNotInCanonicalBase64(callable $encode): void
    {
        $this->assertSame(
            'The x5c value at index 1 is not a usable certificate: Certificate data is not in canonical base64.',
            $this->failure(
                fn(): CertificateChain => $this->sut()->chainFromX5c(
                    [base64_encode($this->leafDer), $encode($this->leafDer)],
                ),
            ),
        );
    }


    public function testRefusesAnOversizedX5cValueBeforeDecodingIt(): void
    {
        $value = str_repeat('A', 4 * (int)ceil(CertificateFactory::MAX_CERTIFICATE_OCTETS / 3) + 4);

        $this->assertSame(
            'The x5c value at index 0 is not a usable certificate: Certificate is larger than 16384 octets.',
            $this->failure(fn(): CertificateChain => $this->sut()->chainFromX5c([$value])),
        );
    }


    public function testRefusesAnX5cValueWhichIsNoCertificate(): void
    {
        $this->assertStringStartsWith(
            'The x5c value at index 0 is not a usable certificate: OpenSSL is unable to read the certificate',
            $this->failure(fn(): CertificateChain => $this->sut()->chainFromX5c([base64_encode('not a certificate')])),
        );
    }


    public function testBuildsAChainFromDer(): void
    {
        $chain = $this->sut()->chainFromDer([$this->leafDer, $this->intermediateDer]);

        $this->assertSame(
            [$this->leafDer, $this->intermediateDer],
            array_map(static fn(Certificate $certificate): string => $certificate->getDer(), $chain->getCertificates()),
        );
    }


    public function testRefusesAChainFromDerOfNoneOrTooManyOrWhatIsNoCertificate(): void
    {
        $tooMany = array_fill(0, CertificateFactory::MAX_CHAIN_LENGTH + 1, $this->leafDer);
        $expected = 'A certificate chain holds 1 to 10 certificates.';

        $this->assertSame($expected, $this->failure(fn(): CertificateChain => $this->sut()->chainFromDer([])));
        $this->assertSame($expected, $this->failure(fn(): CertificateChain => $this->sut()->chainFromDer($tooMany)));
        $this->assertNotSame(
            $expected,
            $this->failure(fn(): CertificateChain => $this->sut()->chainFromDer([$this->leafDer, 'none'])),
        );
    }
}
