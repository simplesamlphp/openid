<?php

declare(strict_types=1);

namespace SimpleSAML\Test\OpenID\X509;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use SimpleSAML\OpenID\Exceptions\X509Exception;
use SimpleSAML\OpenID\Exceptions\X509TrustStoreException;
use SimpleSAML\OpenID\Helpers;
use SimpleSAML\OpenID\X509\Certificate;
use SimpleSAML\OpenID\X509\CertificateChain;
use SimpleSAML\OpenID\X509\CertificatePathValidator;
use SimpleSAML\OpenID\X509\Factories\CertificateFactory;
use SpomkyLabs\Pki\CryptoTypes\Asymmetric\PrivateKeyInfo;
use SpomkyLabs\Pki\X509\Certificate\Extension\KeyUsageExtension;

#[CoversClass(CertificatePathValidator::class)]
#[UsesClass(Certificate::class)]
#[UsesClass(CertificateChain::class)]
#[UsesClass(CertificateFactory::class)]
#[UsesClass(Helpers::class)]
#[UsesClass(Helpers\Base64Url::class)]
final class CertificatePathValidatorTest extends TestCase
{
    protected CertificateFactory $certificateFactory;

    protected string $temporaryDirectory;

    protected PrivateKeyInfo $rootKey;

    protected PrivateKeyInfo $intermediateKey;

    protected PrivateKeyInfo $leafKey;

    protected Certificate $root;

    protected Certificate $intermediate;

    protected Certificate $leaf;


    protected function setUp(): void
    {
        $this->certificateFactory = new CertificateFactory(new Helpers());

        $this->temporaryDirectory = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'openid-x509-test-' .
        bin2hex(random_bytes(8));
        mkdir($this->temporaryDirectory, 0700);

        $this->rootKey = CertificateBuilder::ecKey();
        $this->intermediateKey = CertificateBuilder::ecKey();
        $this->leafKey = CertificateBuilder::ecKey();

        $this->root = $this->certificate(
            'CN=Test Root,O=Example',
            $this->rootKey,
            'CN=Test Root,O=Example',
            $this->rootKey,
            CertificateBuilder::caExtensions(),
        );
        $this->intermediate = $this->certificate(
            'CN=Test Intermediate,O=Example',
            $this->intermediateKey,
            'CN=Test Root,O=Example',
            $this->rootKey,
            CertificateBuilder::caExtensions(0),
        );
        $this->leaf = $this->certificate(
            'CN=Test Leaf,O=Example',
            $this->leafKey,
            'CN=Test Intermediate,O=Example',
            $this->intermediateKey,
            CertificateBuilder::leafExtensions(['https://wallet.example.org']),
        );
    }


    protected function tearDown(): void
    {
        foreach (glob($this->temporaryDirectory . DIRECTORY_SEPARATOR . '*') ?: [] as $path) {
            is_dir($path) ? rmdir($path) : unlink($path);
        }

        rmdir($this->temporaryDirectory);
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
        bool $compressedSubjectKey = false,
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
                $compressedSubjectKey,
            ),
        );
    }


    protected function selfSignedRoot(string $name, PrivateKeyInfo $key): Certificate
    {
        return $this->certificate($name, $key, $name, $key, CertificateBuilder::caExtensions());
    }


    protected function sut(): CertificatePathValidator
    {
        return new CertificatePathValidator($this->temporaryDirectory);
    }


    /**
     * @param array<\SimpleSAML\OpenID\X509\Certificate> $trustAnchors
     */
    protected function validationFailure(CertificateChain $chain, array $trustAnchors): string
    {
        try {
            $this->sut()->validate($chain, $trustAnchors);
        } catch (X509Exception $x509Exception) {
            return $x509Exception->getMessage();
        }

        $this->fail('The chain was accepted.');
    }


    /**
     * @return list<string>
     */
    protected function temporaryDirectoryEntries(): array
    {
        return array_values(array_diff(scandir($this->temporaryDirectory) ?: [], ['.', '..']));
    }


    public function testCanCreateInstance(): void
    {
        $this->assertInstanceOf(CertificatePathValidator::class, $this->sut());
    }


    public function testValidatesALeafUnderAnIntermediateAndReturnsThePathToTheTrustAnchor(): void
    {
        $path = $this->sut()->validate(new CertificateChain($this->leaf, $this->intermediate), [$this->root]);

        $this->assertCount(3, $path);
        $this->assertTrue($path->getLeaf()->equals($this->leaf));
        $this->assertTrue($path->getLeafIssuer()?->equals($this->intermediate));
        $this->assertTrue($path->getLast()->equals($this->root));
    }


    public function testValidatesALeafIssuedByTheTrustAnchorDirectly(): void
    {
        $leaf = $this->certificate(
            'CN=Direct Leaf',
            $this->leafKey,
            'CN=Test Root,O=Example',
            $this->rootKey,
            CertificateBuilder::leafExtensions(),
        );

        $path = $this->sut()->validate(new CertificateChain($leaf), [$this->root]);

        $this->assertCount(2, $path);
        $this->assertTrue($path->getLeafIssuer()?->equals($this->root));
    }


    public function testPicksTheTrustAnchorWhichIssuedTheChain(): void
    {
        $otherRoot = $this->selfSignedRoot('CN=Other Root', CertificateBuilder::ecKey());

        $path = $this->sut()->validate(
            new CertificateChain($this->leaf, $this->intermediate),
            [$otherRoot, $this->root],
        );

        $this->assertTrue($path->getLast()->equals($this->root));
    }


    public function testValidatesAnRsaChain(): void
    {
        $rootKey = CertificateBuilder::rsaKey();
        $leafKey = CertificateBuilder::rsaKey();
        $root = $this->selfSignedRoot('CN=RSA Root', $rootKey);
        $leaf = $this->certificate(
            'CN=RSA Leaf',
            $leafKey,
            'CN=RSA Root',
            $rootKey,
            CertificateBuilder::leafExtensions(),
        );

        $this->assertCount(2, $this->sut()->validate(new CertificateChain($leaf), [$root]));
    }


    public function testAcceptsALeafWithoutKeyUsage(): void
    {
        $leaf = $this->certificate(
            'CN=No Key Usage',
            $this->leafKey,
            'CN=Test Intermediate,O=Example',
            $this->intermediateKey,
            CertificateBuilder::leafExtensions([], [], null),
        );

        $this->assertCount(3, $this->sut()->validate(new CertificateChain($leaf, $this->intermediate), [$this->root]));
    }


    public function testRemovesItsTemporaryFilesAfterAValidation(): void
    {
        $this->sut()->validate(new CertificateChain($this->leaf, $this->intermediate), [$this->root]);

        $this->assertSame([], $this->temporaryDirectoryEntries());
    }


    public function testRemovesItsTemporaryFilesAfterARefusal(): void
    {
        $expiredLeaf = $this->certificate(
            'CN=Expired Leaf',
            $this->leafKey,
            'CN=Test Intermediate,O=Example',
            $this->intermediateKey,
            CertificateBuilder::leafExtensions(),
            '-2 days',
            '-1 day',
        );

        $this->validationFailure(new CertificateChain($expiredLeaf, $this->intermediate), [$this->root]);

        $this->assertSame([], $this->temporaryDirectoryEntries());
    }


    public function testRefusesNoTrustAnchors(): void
    {
        $this->assertSame(
            'No trust anchors.',
            $this->validationFailure(new CertificateChain($this->leaf, $this->intermediate), []),
        );
    }


    public function testRefusesATrustAnchorWhichIsNotSelfSigned(): void
    {
        $this->expectException(X509Exception::class);
        $this->expectExceptionMessage('is not a self-signed certificate');

        $this->sut()->enforceTrustAnchors([$this->intermediate]);
    }


    public function testRefusesATrustAnchorWhichIsSelfIssuedButSignedByAnotherKey(): void
    {
        $selfIssued = $this->certificate(
            'CN=Self Issued',
            $this->intermediateKey,
            'CN=Self Issued',
            $this->rootKey,
            CertificateBuilder::caExtensions(),
        );

        $this->expectException(X509Exception::class);
        $this->expectExceptionMessage('is not a self-signed certificate');

        $this->sut()->enforceTrustAnchors([$selfIssued]);
    }


    public function testRefusesATrustAnchorWhichIsNotACertificateAuthority(): void
    {
        $key = CertificateBuilder::ecKey();
        $selfSignedLeaf = $this->certificate(
            'CN=Self Signed Leaf',
            $key,
            'CN=Self Signed Leaf',
            $key,
            CertificateBuilder::leafExtensions(),
        );

        $this->expectException(X509Exception::class);
        $this->expectExceptionMessage('is not a CA certificate');

        $this->sut()->enforceTrustAnchors([$this->root, $selfSignedLeaf]);
    }


    public function testAcceptsSelfSignedCertificateAuthoritiesAsTrustAnchors(): void
    {
        $otherRoot = $this->selfSignedRoot('CN=Other', CertificateBuilder::ecKey());

        $this->sut()->enforceTrustAnchors([$this->root, $otherRoot]);

        $this->addToAssertionCount(1);
    }


    public function testRefusesTheTrustAnchorInTheChain(): void
    {
        $this->assertStringContainsString(
            'Certificate 2 of the chain (cn=Test Root,o=Example) is self-issued or self-signed.',
            $this->validationFailure(
                new CertificateChain($this->leaf, $this->intermediate, $this->root),
                [$this->root],
            ),
        );
    }


    public function testRefusesASelfSignedLeaf(): void
    {
        $key = CertificateBuilder::ecKey();
        $selfSigned = $this->certificate(
            'CN=Self Signed Leaf',
            $key,
            'CN=Self Signed Leaf',
            $key,
            CertificateBuilder::leafExtensions(),
        );

        $this->assertStringContainsString(
            'Certificate 0 of the chain (cn=Self Signed Leaf) is self-issued or self-signed.',
            $this->validationFailure(new CertificateChain($selfSigned), [$this->root]),
        );
    }


    public function testRefusesASelfIssuedLeafSignedByItsIssuer(): void
    {
        // Names itself as its issuer, but is signed by the intermediate's key.
        $selfIssued = $this->certificate(
            'CN=Test Intermediate,O=Example',
            $this->leafKey,
            'CN=Test Intermediate,O=Example',
            $this->intermediateKey,
            CertificateBuilder::leafExtensions(),
        );

        $this->assertStringContainsString(
            'Certificate 0 of the chain (cn=Test Intermediate,o=Example) is self-issued or self-signed.',
            $this->validationFailure(new CertificateChain($selfIssued, $this->intermediate), [$this->root]),
        );
    }


    public function testRefusesALeafSignedWithItsOwnKeyUnderAnotherName(): void
    {
        $key = CertificateBuilder::ecKey();
        $ownKeySigned = $this->certificate(
            'CN=Own Key',
            $key,
            'CN=Test Intermediate,O=Example',
            $key,
            CertificateBuilder::leafExtensions(),
        );

        $this->assertStringContainsString(
            'Certificate 0 of the chain (cn=Own Key) is self-issued or self-signed.',
            $this->validationFailure(new CertificateChain($ownKeySigned, $this->intermediate), [$this->root]),
        );
    }


    public function testRefusesACertificateHoldingTheKeyOfATrustAnchor(): void
    {
        // A certificate for the root's key under another name, issued by the intermediate: the trust anchor's key
        // in the chain, though not the trust anchor's certificate.
        $rootKeyCertificate = $this->certificate(
            'CN=Root Key Again',
            $this->rootKey,
            'CN=Test Intermediate,O=Example',
            $this->intermediateKey,
            CertificateBuilder::caExtensions(),
        );

        $this->assertStringContainsString(
            'Certificate 0 of the chain (cn=Root Key Again) is a trust anchor, or holds the key of one.',
            $this->validationFailure(new CertificateChain($rootKeyCertificate, $this->intermediate), [$this->root]),
        );
    }


    /**
     * @return \Iterator<string, array{bool}>
     */
    public static function keyEncodingProvider(): \Iterator
    {
        yield 'the same key encoded the same' => [false];
        yield 'the same key, one point compressed' => [true];
    }


    #[DataProvider('keyEncodingProvider')]
    public function testRefusesAChainOpenSslCouldShorten(bool $compressed): void
    {
        // leaf <- A1 <- B <- A2 <- root, A1 and A2 sharing a name and a key, A1 expired: each certificate is issued
        // by the next, yet OpenSSL could validate leaf <- A2 <- root and leave A1 and B out of its path.
        $aKey = CertificateBuilder::ecKey();
        $bKey = CertificateBuilder::ecKey();
        $a2 = $this->certificate(
            'CN=A',
            $aKey,
            'CN=Test Root,O=Example',
            $this->rootKey,
            CertificateBuilder::caExtensions(),
            compressedSubjectKey: $compressed,
        );
        $b = $this->certificate('CN=B', $bKey, 'CN=A', $aKey, CertificateBuilder::caExtensions());
        $a1 = $this->certificate(
            'CN=A',
            $aKey,
            'CN=B',
            $bKey,
            CertificateBuilder::caExtensions(),
            '-2 days',
            '-1 day',
        );
        $leaf = $this->certificate('CN=Leaf', $this->leafKey, 'CN=A', $aKey, CertificateBuilder::leafExtensions());

        $this->assertSame($compressed, !$a1->hasSamePublicKeyAs($a2));
        $this->assertSame(
            'Certificate 0 of the chain is signed with the key of certificate 3 as well as with that of its issuer.',
            $this->validationFailure(new CertificateChain($leaf, $a1, $b, $a2), [$this->root]),
        );
    }


    #[DataProvider('keyEncodingProvider')]
    public function testRefusesAChainOpenSslCouldShortenToATrustAnchor(bool $compressed): void
    {
        // leaf <- intermediate <- root, and another trust anchor holding the intermediate's key: OpenSSL could
        // validate leaf <- other trust anchor. The intermediate is not that trust anchor's certificate, and with a
        // compressed point does not even hold its key in the same encoding.
        $otherRoot = $this->certificate(
            'CN=Test Intermediate,O=Example',
            $this->intermediateKey,
            'CN=Test Intermediate,O=Example',
            $this->intermediateKey,
            CertificateBuilder::caExtensions(),
            compressedSubjectKey: $compressed,
        );

        $expected = $compressed ?
        'Certificate 0 of the chain is signed with the key of a trust anchor (cn=Test Intermediate,o=Example)' :
        'Certificate 1 of the chain (cn=Test Intermediate,o=Example) is a trust anchor, or holds the key of one.';

        $this->assertStringStartsWith(
            $expected,
            $this->validationFailure(
                new CertificateChain($this->leaf, $this->intermediate),
                [$this->root, $otherRoot],
            ),
        );
    }


    public function testRefusesALeafWhoseKeyUsageExcludesDigitalSignatures(): void
    {
        $leaf = $this->certificate(
            'CN=Key Agreement Only',
            $this->leafKey,
            'CN=Test Intermediate,O=Example',
            $this->intermediateKey,
            CertificateBuilder::leafExtensions([], [], KeyUsageExtension::KEY_AGREEMENT),
        );

        $this->assertSame(
            'The leaf certificate does not allow its key to be used for digital signatures.',
            $this->validationFailure(new CertificateChain($leaf, $this->intermediate), [$this->root]),
        );
    }


    public function testRefusesAChainOutOfOrder(): void
    {
        $otherIntermediateKey = CertificateBuilder::ecKey();
        $otherIntermediate = $this->certificate(
            'CN=Other Intermediate',
            $otherIntermediateKey,
            'CN=Test Root,O=Example',
            $this->rootKey,
            CertificateBuilder::caExtensions(),
        );

        $this->assertStringContainsString(
            'Certificate 0 of the chain (cn=Test Leaf,o=Example) is not issued by certificate 1 ' .
            '(cn=Other Intermediate).',
            $this->validationFailure(new CertificateChain($this->leaf, $otherIntermediate), [$this->root]),
        );
    }


    public function testRefusesAnIntermediateOfTheRightNameButAnotherKey(): void
    {
        $impostor = $this->certificate(
            'CN=Test Intermediate,O=Example',
            CertificateBuilder::ecKey(),
            'CN=Test Root,O=Example',
            $this->rootKey,
            CertificateBuilder::caExtensions(),
        );

        $this->assertStringContainsString(
            'is not issued by certificate 1',
            $this->validationFailure(new CertificateChain($this->leaf, $impostor), [$this->root]),
        );
    }


    public function testRefusesAChainWithoutItsIntermediate(): void
    {
        $this->assertStringContainsString(
            'The last certificate of the chain (cn=Test Leaf,o=Example) is not issued by any of the trust anchors.',
            $this->validationFailure(new CertificateChain($this->leaf), [$this->root]),
        );
    }


    public function testRefusesAChainUnderAnotherTrustAnchor(): void
    {
        $otherRoot = $this->selfSignedRoot('CN=Other Root', CertificateBuilder::ecKey());

        $this->assertStringContainsString(
            'is not issued by any of the trust anchors.',
            $this->validationFailure(new CertificateChain($this->leaf, $this->intermediate), [$otherRoot]),
        );
    }


    public function testRefusesATrustAnchorOfTheRightNameButAnotherKey(): void
    {
        $impostorRoot = $this->selfSignedRoot('CN=Test Root,O=Example', CertificateBuilder::ecKey());

        $this->assertStringContainsString(
            'is not issued by any of the trust anchors.',
            $this->validationFailure(new CertificateChain($this->leaf, $this->intermediate), [$impostorRoot]),
        );
    }


    public function testRefusesAnExpiredLeaf(): void
    {
        $expiredLeaf = $this->certificate(
            'CN=Expired Leaf',
            $this->leafKey,
            'CN=Test Intermediate,O=Example',
            $this->intermediateKey,
            CertificateBuilder::leafExtensions(),
            '-2 days',
            '-1 day',
        );

        $failure = $this->validationFailure(new CertificateChain($expiredLeaf, $this->intermediate), [$this->root]);

        $this->assertStringStartsWith('The certificate chain failed path validation', $failure);
        $this->assertStringEndsWith('; outside the validity period: 0 (cn=Expired Leaf).', $failure);
    }


    public function testRefusesALeafNotYetValid(): void
    {
        $futureLeaf = $this->certificate(
            'CN=Future Leaf',
            $this->leafKey,
            'CN=Test Intermediate,O=Example',
            $this->intermediateKey,
            CertificateBuilder::leafExtensions(),
            '+1 day',
            '+2 days',
        );

        $this->assertStringEndsWith(
            '; outside the validity period: 0 (cn=Future Leaf).',
            $this->validationFailure(new CertificateChain($futureLeaf, $this->intermediate), [$this->root]),
        );
    }


    public function testRefusesAnExpiredIntermediate(): void
    {
        $expiredIntermediate = $this->certificate(
            'CN=Test Intermediate,O=Example',
            $this->intermediateKey,
            'CN=Test Root,O=Example',
            $this->rootKey,
            CertificateBuilder::caExtensions(),
            '-2 days',
            '-1 day',
        );

        $this->assertStringEndsWith(
            '; outside the validity period: 1 (cn=Test Intermediate,o=Example).',
            $this->validationFailure(new CertificateChain($this->leaf, $expiredIntermediate), [$this->root]),
        );
    }


    public function testRefusesAnExpiredTrustAnchor(): void
    {
        $expiredRoot = $this->certificate(
            'CN=Test Root,O=Example',
            $this->rootKey,
            'CN=Test Root,O=Example',
            $this->rootKey,
            CertificateBuilder::caExtensions(),
            '-2 days',
            '-1 day',
        );

        $this->assertStringEndsWith(
            '; outside the validity period: 2 (cn=Test Root,o=Example).',
            $this->validationFailure(new CertificateChain($this->leaf, $this->intermediate), [$expiredRoot]),
        );
    }


    public function testRefusesAnIntermediateWhichIsNotACertificateAuthority(): void
    {
        $notCa = $this->certificate(
            'CN=Test Intermediate,O=Example',
            $this->intermediateKey,
            'CN=Test Root,O=Example',
            $this->rootKey,
            CertificateBuilder::leafExtensions(),
        );

        $this->assertSame(
            'The certificate chain failed path validation.',
            $this->validationFailure(new CertificateChain($this->leaf, $notCa), [$this->root]),
        );
    }


    public function testRefusesAnIntermediateWhoseKeyUsageExcludesCertificateSigning(): void
    {
        $noCertSign = $this->certificate(
            'CN=Test Intermediate,O=Example',
            $this->intermediateKey,
            'CN=Test Root,O=Example',
            $this->rootKey,
            CertificateBuilder::caExtensions(null, KeyUsageExtension::DIGITAL_SIGNATURE),
        );

        $this->assertSame(
            'The certificate chain failed path validation.',
            $this->validationFailure(new CertificateChain($this->leaf, $noCertSign), [$this->root]),
        );
    }


    public function testRefusesAPathLongerThanAnIntermediateAllows(): void
    {
        // The intermediate of setUp() has a path length of zero, so no CA may follow it.
        $subordinateKey = CertificateBuilder::ecKey();
        $subordinate = $this->certificate(
            'CN=Subordinate',
            $subordinateKey,
            'CN=Test Intermediate,O=Example',
            $this->intermediateKey,
            CertificateBuilder::caExtensions(),
        );
        $leaf = $this->certificate(
            'CN=Deep Leaf',
            $this->leafKey,
            'CN=Subordinate',
            $subordinateKey,
            CertificateBuilder::leafExtensions(),
        );

        $this->assertSame(
            'The certificate chain failed path validation.',
            $this->validationFailure(new CertificateChain($leaf, $subordinate, $this->intermediate), [$this->root]),
        );
    }


    public function testAcceptsAPathAsLongAsTheIntermediatesAllow(): void
    {
        $topKey = CertificateBuilder::ecKey();
        $top = $this->certificate(
            'CN=Top',
            $topKey,
            'CN=Test Root,O=Example',
            $this->rootKey,
            CertificateBuilder::caExtensions(1),
        );
        $leaf = $this->certificate(
            'CN=Deep Leaf',
            $this->leafKey,
            'CN=Test Intermediate,O=Example',
            $this->intermediateKey,
            CertificateBuilder::leafExtensions(),
        );
        $intermediate = $this->certificate(
            'CN=Test Intermediate,O=Example',
            $this->intermediateKey,
            'CN=Top',
            $topKey,
            CertificateBuilder::caExtensions(0),
        );

        $this->assertCount(4, $this->sut()->validate(new CertificateChain($leaf, $intermediate, $top), [$this->root]));
    }


    public function testRefusesAnUnknownCriticalExtension(): void
    {
        $leaf = $this->certificate(
            'CN=Critical Leaf',
            $this->leafKey,
            'CN=Test Intermediate,O=Example',
            $this->intermediateKey,
            [...CertificateBuilder::leafExtensions(), CertificateBuilder::unknownCriticalExtension()],
        );

        $this->assertSame(
            'The certificate chain failed path validation.',
            $this->validationFailure(new CertificateChain($leaf, $this->intermediate), [$this->root]),
        );
    }


    /**
     * A trust store which can not be set up is the environment's failure, not a verdict on the chain.
     */
    public function testRefusesWhenTheTemporaryDirectoryIsMissing(): void
    {
        $validator = new CertificatePathValidator($this->temporaryDirectory . DIRECTORY_SEPARATOR . 'missing');

        $this->expectException(X509TrustStoreException::class);
        $this->expectExceptionMessage('Unable to create a temporary directory in');

        $validator->validate(new CertificateChain($this->leaf, $this->intermediate), [$this->root]);
    }


    public function testRefusesWhenATemporaryFileCanNotBeCreated(): void
    {
        $validator = new class ($this->temporaryDirectory) extends CertificatePathValidator {
            protected function createTemporaryFile(string $directory, string $contents): string
            {
                return parent::createTemporaryFile($directory . DIRECTORY_SEPARATOR . 'missing', $contents);
            }
        };

        try {
            $validator->validate(new CertificateChain($this->leaf, $this->intermediate), [$this->root]);
            $this->fail('A chain was validated without a trust store.');
        } catch (X509TrustStoreException $x509TrustStoreException) {
            $this->assertStringStartsWith(
                'Unable to create a temporary file in',
                $x509TrustStoreException->getMessage(),
            );
        }

        $this->assertSame([], $this->temporaryDirectoryEntries());
    }


    /**
     * Thrown as it happened, at the first trust anchor tried, rather than collected with the verdicts of each
     * trust anchor which issued the chain into one refusal of the chain.
     */
    public function testDoesNotTakeAFailureToSetUpTheTrustStoreForAVerdictOnTheChain(): void
    {
        $renewedRoot = $this->certificate(
            'CN=Test Root,O=Example',
            $this->rootKey,
            'CN=Test Root,O=Example',
            $this->rootKey,
            CertificateBuilder::caExtensions(),
            '-2 hours',
            '+2 years',
        );
        $missingDirectory = $this->temporaryDirectory . DIRECTORY_SEPARATOR . 'missing';
        $validator = new class ($missingDirectory) extends CertificatePathValidator {
            public int $attempts = 0;


            protected function createPrivateDirectory(string $directory): string
            {
                ++$this->attempts;

                return parent::createPrivateDirectory($directory);
            }
        };

        try {
            $validator->validate(new CertificateChain($this->leaf, $this->intermediate), [$this->root, $renewedRoot]);
            $this->fail('A chain was validated without a trust store.');
        } catch (X509TrustStoreException $x509TrustStoreException) {
            $this->assertStringStartsWith(
                'Unable to create a temporary directory in',
                $x509TrustStoreException->getMessage(),
            );
        }

        $this->assertSame(1, $validator->attempts);
    }


    /**
     * A chain OpenSSL refuses, here for an expired leaf, is refused as an X509Exception which is not a trust store
     * failure.
     */
    public function testAChainOpenSslRefusesIsNotATrustStoreFailure(): void
    {
        $expiredLeaf = $this->certificate(
            'CN=Expired Leaf',
            $this->leafKey,
            'CN=Test Intermediate,O=Example',
            $this->intermediateKey,
            CertificateBuilder::leafExtensions(),
            '-2 days',
            '-1 day',
        );

        try {
            $this->sut()->validate(new CertificateChain($expiredLeaf, $this->intermediate), [$this->root]);
            $this->fail('A chain with an expired leaf was validated.');
        } catch (X509Exception $x509Exception) {
            $this->assertStringStartsWith('The certificate chain failed path validation', $x509Exception->getMessage());
            $this->assertNotInstanceOf(X509TrustStoreException::class, $x509Exception);
        }
    }


    public function testWritesTheTrustStoreWhereOnlyItsUserCanReachIt(): void
    {
        // With a umask which takes no permission away, a file in the shared temporary directory would be
        // writable by anyone, who could replace the trust anchors before OpenSSL reads them.
        $validator = new class ($this->temporaryDirectory) extends CertificatePathValidator {
            /** @var list<array{string, int, int}> */
            public array $created = [];


            protected function createTemporaryFile(string $directory, string $contents): string
            {
                $path = parent::createTemporaryFile($directory, $contents);
                clearstatcache();
                $this->created[] = [$directory, fileperms($directory) & 0777, fileperms($path) & 0777];

                return $path;
            }
        };

        $previousUmask = umask(0);

        try {
            $validator->validate(new CertificateChain($this->leaf, $this->intermediate), [$this->root]);
        } finally {
            umask($previousUmask);
        }

        // The trust anchor and the intermediates.
        $this->assertCount(2, $validator->created);

        foreach ($validator->created as [$directory, $directoryPermissions, $filePermissions]) {
            $this->assertSame($this->temporaryDirectory, dirname($directory));

            // Windows has no such permissions: whatever mode is asked for, PHP reports 0777 for a directory there.
            if (PHP_OS_FAMILY === 'Windows') {
                continue;
            }

            $this->assertSame(0700, $directoryPermissions);
            $this->assertSame(0600, $filePermissions);
        }

        $this->assertSame([], $this->temporaryDirectoryEntries());
    }


    public function testReturnsTheTrustAnchorThePathWasValidatedWith(): void
    {
        // A root renewed with the same name and key, listed after the expired one it renews. Both issued the
        // intermediate as far as names and signatures go; only the renewal validates.
        $expiredRoot = $this->certificate(
            'CN=Test Root,O=Example',
            $this->rootKey,
            'CN=Test Root,O=Example',
            $this->rootKey,
            CertificateBuilder::caExtensions(),
            '-2 days',
            '-1 day',
        );

        $path = $this->sut()->validate(
            new CertificateChain($this->leaf, $this->intermediate),
            [$expiredRoot, $this->root],
        );

        $this->assertTrue($path->getLast()->equals($this->root));
        $this->assertGreaterThan(time(), $path->getEarliestNotAfter());
    }


    public function testReportsEachIssuingTrustAnchorWhenNoneValidates(): void
    {
        $expiredRoot = $this->certificate(
            'CN=Test Root,O=Example',
            $this->rootKey,
            'CN=Test Root,O=Example',
            $this->rootKey,
            CertificateBuilder::caExtensions(),
            '-3 days',
            '-2 days',
        );
        $otherExpiredRoot = $this->certificate(
            'CN=Test Root,O=Example',
            $this->rootKey,
            'CN=Test Root,O=Example',
            $this->rootKey,
            CertificateBuilder::caExtensions(),
            '-2 days',
            '-1 day',
        );

        $failure = $this->validationFailure(
            new CertificateChain($this->leaf, $this->intermediate),
            [$expiredRoot, $otherExpiredRoot],
        );

        $this->assertStringStartsWith(
            'The certificate chain failed path validation with each of the 2 trust anchors which issued its last ' .
            'certificate: The certificate chain failed path validation',
            $failure,
        );
        $this->assertSame(2, substr_count($failure, 'outside the validity period: 2 (cn=Test Root,o=Example)'));
    }


    public function testRefusesWhenOpenSslCanNotLoadTheTrustAnchors(): void
    {
        // A trust anchor file OpenSSL can not load is reported as a warning, and OpenSSL's default CA file is
        // loaded in its place.
        $validator = new class ($this->temporaryDirectory) extends CertificatePathValidator {
            private int $calls = 0;


            protected function createTemporaryFile(string $directory, string $contents): string
            {
                $contents = $this->calls++ === 0 ? "not a certificate\n" : $contents;

                return parent::createTemporaryFile($directory, $contents);
            }
        };

        $this->expectException(X509TrustStoreException::class);
        $this->expectExceptionMessage('Unable to set up the trust store for path validation: ');

        $validator->validate(new CertificateChain($this->leaf, $this->intermediate), [$this->root]);
    }


    public function testRefusesWhenOpenSslCanNotLoadTheIntermediates(): void
    {
        $validator = new class ($this->temporaryDirectory) extends CertificatePathValidator {
            private int $calls = 0;


            protected function createTemporaryFile(string $directory, string $contents): string
            {
                $contents = $this->calls++ === 1 ? "not a certificate\n" : $contents;

                return parent::createTemporaryFile($directory, $contents);
            }
        };

        try {
            $validator->validate(new CertificateChain($this->leaf, $this->intermediate), [$this->root]);
            $this->fail('A chain was validated with intermediates OpenSSL could not load.');
        } catch (X509TrustStoreException $x509TrustStoreException) {
            $this->assertStringStartsWith(
                'Unable to set up the trust store for path validation: ',
                $x509TrustStoreException->getMessage(),
            );
        }

        $this->assertSame([], $this->temporaryDirectoryEntries());
    }


    public function testTheTrustAnchorsAreTheOnlyCertificatesTrusted(): void
    {
        // OpenSSL's default CA file and directory are named by SSL_CERT_FILE and SSL_CERT_DIR. Put the chain's
        // real root in both, and validate the chain against an unrelated trust anchor: it must be refused.
        $defaultFile = $this->temporaryDirectory . DIRECTORY_SEPARATOR . 'default-ca.pem';
        $defaultDirectory = $this->temporaryDirectory . DIRECTORY_SEPARATOR . 'default-ca';
        mkdir($defaultDirectory, 0700);
        file_put_contents($defaultFile, $this->root->getPem());
        $hash = (string)(openssl_x509_parse($this->root->getOpenSslCertificate())['hash'] ?? '');
        $hashedRoot = $defaultDirectory . DIRECTORY_SEPARATOR . $hash . '.0';
        file_put_contents($hashedRoot, $this->root->getPem());

        $intermediateFile = $this->temporaryDirectory . DIRECTORY_SEPARATOR . 'intermediate.pem';
        file_put_contents($intermediateFile, $this->intermediate->getPem());
        $otherRoot = $this->selfSignedRoot('CN=Other Root', CertificateBuilder::ecKey());
        $otherRootFile = $this->temporaryDirectory . DIRECTORY_SEPARATOR . 'other-root.pem';
        file_put_contents($otherRootFile, $otherRoot->getPem());

        $previousFile = getenv('SSL_CERT_FILE');
        $previousDirectory = getenv('SSL_CERT_DIR');

        try {
            putenv('SSL_CERT_FILE=' . $defaultFile);
            putenv('SSL_CERT_DIR=' . $defaultDirectory);

            // The controls: OpenSSL does trust the chain through each default, so the refusal below is the
            // validator's doing. With no trust store at all, the default file and directory are used; with a
            // file and no directory, the default directory still is.
            $this->assertTrue(
                openssl_x509_checkpurpose(
                    $this->leaf->getOpenSslCertificate(),
                    X509_PURPOSE_ANY,
                    [],
                    $intermediateFile,
                ),
            );
            $this->assertTrue(
                openssl_x509_checkpurpose(
                    $this->leaf->getOpenSslCertificate(),
                    X509_PURPOSE_ANY,
                    [$otherRootFile],
                    $intermediateFile,
                ),
            );

            // Through the validator's own OpenSSL step, past the checks it makes in PHP first.
            $validator = new class ($this->temporaryDirectory) extends CertificatePathValidator {
                /**
                 * @param non-empty-list<\SimpleSAML\OpenID\X509\Certificate> $certificates
                 */
                public function validateWithOpenSslOnly(array $certificates, Certificate $trustAnchor): void
                {
                    $this->validateWithOpenSsl($certificates, $trustAnchor);
                }
            };

            try {
                $validator->validateWithOpenSslOnly([$this->leaf, $this->intermediate], $otherRoot);
                $this->fail('A chain trusted only through the default trust store was accepted.');
            } catch (X509Exception $x509Exception) {
                $this->assertStringStartsWith(
                    'The certificate chain failed path validation',
                    $x509Exception->getMessage(),
                );
            }

            // And through the whole validation, the chain is refused before OpenSSL is asked.
            $this->assertStringContainsString(
                'is not issued by any of the trust anchors.',
                $this->validationFailure(new CertificateChain($this->leaf, $this->intermediate), [$otherRoot]),
            );
        } finally {
            putenv($previousFile === false ? 'SSL_CERT_FILE' : 'SSL_CERT_FILE=' . $previousFile);
            putenv($previousDirectory === false ? 'SSL_CERT_DIR' : 'SSL_CERT_DIR=' . $previousDirectory);
            unlink($hashedRoot);
            rmdir($defaultDirectory);
        }
    }
}
