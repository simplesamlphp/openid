<?php

declare(strict_types=1);

namespace SimpleSAML\Test\OpenID\Jws;

use DateInterval;
use Jose\Component\Core\JWK;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use SimpleSAML\OpenID\Algorithms\AlgorithmManagerDecorator;
use SimpleSAML\OpenID\Algorithms\SignatureAlgorithmBag;
use SimpleSAML\OpenID\Algorithms\SignatureAlgorithmEnum;
use SimpleSAML\OpenID\Decorators\DateIntervalDecorator;
use SimpleSAML\OpenID\Exceptions\InvalidValueException;
use SimpleSAML\OpenID\Exceptions\JwsException;
use SimpleSAML\OpenID\Factories\AlgorithmManagerDecoratorFactory;
use SimpleSAML\OpenID\Factories\ClaimFactory;
use SimpleSAML\OpenID\Factories\JwsSerializerManagerDecoratorFactory;
use SimpleSAML\OpenID\Helpers;
use SimpleSAML\OpenID\Jwk\JwkDecorator;
use SimpleSAML\OpenID\Jwks\Factories\JwksDecoratorFactory;
use SimpleSAML\OpenID\Jwks\JwksDecorator;
use SimpleSAML\OpenID\Jws\Factories\JwsDecoratorBuilderFactory;
use SimpleSAML\OpenID\Jws\Factories\JwsVerifierDecoratorFactory;
use SimpleSAML\OpenID\Jws\Factories\ParsedJwsFactory;
use SimpleSAML\OpenID\Jws\JwsDecorator;
use SimpleSAML\OpenID\Jws\JwsDecoratorBuilder;
use SimpleSAML\OpenID\Jws\JwsVerifierDecorator;
use SimpleSAML\OpenID\Jws\ParsedJws;
use SimpleSAML\OpenID\Serializers\JwsSerializerBag;
use SimpleSAML\OpenID\Serializers\JwsSerializerEnum;
use SimpleSAML\OpenID\Serializers\JwsSerializerManagerDecorator;
use SimpleSAML\OpenID\SupportedAlgorithms;
use SimpleSAML\OpenID\SupportedSerializers;
use SimpleSAML\OpenID\Utils\ValueFormatter;
use SimpleSAML\OpenID\X509\Certificate;
use SimpleSAML\OpenID\X509\CertificateChain;
use SimpleSAML\OpenID\X509\CertificatePathValidator;
use SimpleSAML\OpenID\X509\Factories\CertificateFactory;
use SimpleSAML\Test\OpenID\X509\CertificateBuilder;
use SpomkyLabs\Pki\CryptoTypes\Asymmetric\PrivateKeyInfo;

/**
 * The "x5c" getter and the verification with a validated certificate path, with tokens signed for real.
 */
#[CoversClass(ParsedJws::class)]
#[UsesClass(ParsedJwsFactory::class)]
#[UsesClass(Certificate::class)]
#[UsesClass(CertificateChain::class)]
#[UsesClass(CertificateFactory::class)]
#[UsesClass(CertificatePathValidator::class)]
#[UsesClass(Helpers::class)]
#[UsesClass(Helpers\Base64Url::class)]
#[UsesClass(Helpers\Json::class)]
#[UsesClass(Helpers\Jwk::class)]
#[UsesClass(Helpers\Type::class)]
#[UsesClass(JwsDecorator::class)]
#[UsesClass(JwkDecorator::class)]
#[UsesClass(JwksDecorator::class)]
#[UsesClass(JwksDecoratorFactory::class)]
#[UsesClass(SignatureAlgorithmEnum::class)]
#[UsesClass(SignatureAlgorithmBag::class)]
#[UsesClass(AlgorithmManagerDecorator::class)]
#[UsesClass(AlgorithmManagerDecoratorFactory::class)]
#[UsesClass(DateIntervalDecorator::class)]
#[UsesClass(ClaimFactory::class)]
#[UsesClass(JwsSerializerManagerDecoratorFactory::class)]
#[UsesClass(JwsSerializerManagerDecorator::class)]
#[UsesClass(JwsSerializerBag::class)]
#[UsesClass(JwsSerializerEnum::class)]
#[UsesClass(JwsDecoratorBuilderFactory::class)]
#[UsesClass(JwsDecoratorBuilder::class)]
#[UsesClass(JwsVerifierDecoratorFactory::class)]
#[UsesClass(JwsVerifierDecorator::class)]
#[UsesClass(SupportedAlgorithms::class)]
#[UsesClass(SupportedSerializers::class)]
#[UsesClass(ValueFormatter::class)]
final class ParsedJwsX509CertificateChainTest extends TestCase
{
    protected Helpers $helpers;

    protected CertificateFactory $certificateFactory;

    protected PrivateKeyInfo $intermediateKey;

    protected PrivateKeyInfo $leafKey;

    protected Certificate $root;

    protected CertificateChain $chain;


    protected function setUp(): void
    {
        $this->helpers = new Helpers();
        $this->certificateFactory = new CertificateFactory($this->helpers);

        $rootKey = CertificateBuilder::ecKey();
        $this->intermediateKey = CertificateBuilder::ecKey();
        $this->leafKey = CertificateBuilder::ecKey();

        $this->root = $this->certificateFactory->fromDer(
            CertificateBuilder::certificate(
                'CN=Root',
                $rootKey,
                'CN=Root',
                $rootKey,
                CertificateBuilder::caExtensions(),
            ),
        );
        $this->chain = new CertificateChain(
            $this->leaf($this->leafKey),
            $this->certificateFactory->fromDer(
                CertificateBuilder::certificate(
                    'CN=Intermediate',
                    $this->intermediateKey,
                    'CN=Root',
                    $rootKey,
                    CertificateBuilder::caExtensions(),
                ),
            ),
        );
    }


    protected function leaf(PrivateKeyInfo $key): Certificate
    {
        return $this->certificateFactory->fromDer(
            CertificateBuilder::certificate(
                'CN=Signer',
                $key,
                'CN=Intermediate',
                $this->intermediateKey,
                CertificateBuilder::leafExtensions(),
            ),
        );
    }


    protected function factory(SignatureAlgorithmEnum ...$algorithms): ParsedJwsFactory
    {
        $algorithms = $algorithms === [] ? [SignatureAlgorithmEnum::ES256, SignatureAlgorithmEnum::RS256] : $algorithms;
        $algorithmManagerDecorator = (new AlgorithmManagerDecoratorFactory())->build(
            new SupportedAlgorithms(new SignatureAlgorithmBag(...$algorithms)),
        );
        $jwsSerializerManagerDecorator = (new JwsSerializerManagerDecoratorFactory())
            ->build(new SupportedSerializers());

        return new ParsedJwsFactory(
            (new JwsDecoratorBuilderFactory())->build(
                $jwsSerializerManagerDecorator,
                $algorithmManagerDecorator,
                $this->helpers,
            ),
            (new JwsVerifierDecoratorFactory())->build($algorithmManagerDecorator),
            new JwksDecoratorFactory(),
            $jwsSerializerManagerDecorator,
            new DateIntervalDecorator(new DateInterval('PT1M')),
            $this->helpers,
            new ClaimFactory($this->helpers),
        );
    }


    /**
     * A token signed with the given key, read back from its compact serialization.
     *
     * @param array<non-empty-string,mixed> $header
     */
    protected function token(
        PrivateKeyInfo $signingKey,
        array $header,
        SignatureAlgorithmEnum $algorithm = SignatureAlgorithmEnum::ES256,
    ): ParsedJws {
        $factory = $this->factory();

        return $factory->fromToken(
            $factory->fromData(
                new JwkDecorator(new JWK(CertificateBuilder::privateJwk($signingKey))),
                $algorithm,
                ['iss' => 'https://issuer.example.org', 'iat' => time()],
                $header,
            )->getToken(),
        );
    }


    protected function validatedPath(CertificateChain $chain): CertificateChain
    {
        return (new CertificatePathValidator())->validate($chain, [$this->root]);
    }


    public function testGetsNoChainWhenThereIsNone(): void
    {
        $this->assertNull($this->token($this->leafKey, [])->getX509CertificateChain());
    }


    public function testGetsTheChainAsCarried(): void
    {
        $this->assertSame(
            $this->chain->getX5c(),
            $this->token($this->leafKey, ['x5c' => $this->chain->getX5c()])->getX509CertificateChain(),
        );
    }


    /**
     * @return \Iterator<string, array{mixed}>
     */
    public static function invalidX5cProvider(): \Iterator
    {
        yield 'a string' => ['MIIB'];
        yield 'an empty array' => [[]];
        yield 'an object' => [['leaf' => 'MIIB']];
        yield 'an empty string' => [['']];
        yield 'a number' => [[1]];
    }


    #[DataProvider('invalidX5cProvider')]
    public function testRefusesAnX5cOfTheWrongShape(mixed $x5c): void
    {
        $token = $this->token($this->leafKey, ['x5c' => $x5c]);

        $this->expectException(InvalidValueException::class);

        $token->getX509CertificateChain();
    }


    public function testVerifiesWithTheValidatedPath(): void
    {
        $token = $this->token($this->leafKey, ['x5c' => $this->chain->getX5c()]);
        $chain = $this->certificateFactory->chainFromX5c($token->getX509CertificateChain());

        $token->verifyWithX509CertificatePath($this->validatedPath($chain));

        $this->addToAssertionCount(1);
    }


    public function testVerifiesAnRsaSignature(): void
    {
        $rsaKey = CertificateBuilder::rsaKey();
        $chain = new CertificateChain($this->leaf($rsaKey), $this->chain->getLast());
        $token = $this->token($rsaKey, ['x5c' => $chain->getX5c()], SignatureAlgorithmEnum::RS256);

        $token->verifyWithX509CertificatePath($this->validatedPath($chain));

        $this->addToAssertionCount(1);
    }


    public function testRefusesATokenWithoutAChain(): void
    {
        $token = $this->token($this->leafKey, []);

        $this->expectException(JwsException::class);
        $this->expectExceptionMessage('No X.509 certificate chain header claim found.');

        $token->verifyWithX509CertificatePath($this->validatedPath($this->chain));
    }


    public function testRefusesAPathForAnotherLeaf(): void
    {
        // The token names one certificate, and the caller verifies it with the path of another.
        $otherKey = CertificateBuilder::ecKey();
        $otherChain = new CertificateChain($this->leaf($otherKey), $this->chain->getLast());
        $token = $this->token($this->leafKey, ['x5c' => $this->chain->getX5c()]);

        $this->expectException(JwsException::class);
        $this->expectExceptionMessage('The certificate path does not start with the first certificate of the token.');

        $token->verifyWithX509CertificatePath($this->validatedPath($otherChain));
    }


    public function testRefusesATokenSignedWithAnotherKeyThanItsLeafHolds(): void
    {
        // The token carries the chain, but was signed by someone without the leaf's key.
        $token = $this->token(CertificateBuilder::ecKey(), ['x5c' => $this->chain->getX5c()]);

        $this->expectException(JwsException::class);
        $this->expectExceptionMessage('Could not verify JWS signature.');

        $token->verifyWithX509CertificatePath($this->validatedPath($this->chain));
    }


    public function testAnAlgorithmTheVerifierWasNotBuiltWithIsAFailedVerification(): void
    {
        // Signed with ES256, read by a factory whose verifier knows RS256 only.
        $token = $this->factory(SignatureAlgorithmEnum::RS256)->fromToken(
            $this->token($this->leafKey, ['x5c' => $this->chain->getX5c()])->getToken(),
        );

        $this->expectException(JwsException::class);
        $this->expectExceptionMessage('Could not verify JWS signature: ');

        $token->verifyWithX509CertificatePath($this->validatedPath($this->chain));
    }


    public function testRefusesALeafKeyTheAlgorithmCanNotUse(): void
    {
        // An RSA leaf named by a token which claims ES256.
        $rsaKey = CertificateBuilder::rsaKey();
        $chain = new CertificateChain($this->leaf($rsaKey), $this->chain->getLast());
        $token = $this->token($this->leafKey, ['x5c' => $chain->getX5c()]);

        $this->expectException(JwsException::class);
        $this->expectExceptionMessage('The key of the leaf certificate can not verify the token: ');

        $token->verifyWithX509CertificatePath($this->validatedPath($chain));
    }
}
