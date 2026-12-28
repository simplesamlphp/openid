<?php

declare(strict_types=1);

namespace SimpleSAML\Test\OpenID\Jws;

use DateInterval;
use FilesystemIterator;
use Jose\Component\Signature\JWS;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionClass;
use ReflectionMethod;
use SimpleSAML\OpenID\Decorators\DateIntervalDecorator;
use SimpleSAML\OpenID\Exceptions\JwsException;
use SimpleSAML\OpenID\Factories\ClaimFactory;
use SimpleSAML\OpenID\Helpers;
use SimpleSAML\OpenID\Jwks\Factories\JwksDecoratorFactory;
use SimpleSAML\OpenID\Jws\JwsDecorator;
use SimpleSAML\OpenID\Jws\JwsVerifierDecorator;
use SimpleSAML\OpenID\Jws\ParsedJws;
use SimpleSAML\OpenID\Serializers\JwsSerializerManagerDecorator;

/**
 * What no token type may take in a header, for every token type in src, so also for the next one to be added.
 */
#[CoversNothing]
final class TokenHeaderTest extends TestCase
{
    /**
     * @return \Iterator<string, array{class-string<\SimpleSAML\OpenID\Jws\ParsedJws>}>
     */
    public static function tokenClassProvider(): \Iterator
    {
        $src = dirname(__DIR__, 3) . '/src';
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($src, FilesystemIterator::SKIP_DOTS));

        /** @var \SplFileInfo $file */
        foreach ($files as $file) {
            $class = 'SimpleSAML\\OpenID' . strtr(substr($file->getPathname(), strlen($src), -4), '/', '\\');

            if (is_a($class, ParsedJws::class, true) && !(new ReflectionClass($class))->isAbstract()) {
                yield $class => [$class];
            }
        }
    }


    public function testFindsTheTokenClasses(): void
    {
        $this->assertGreaterThan(20, iterator_count(self::tokenClassProvider()));
    }


    /**
     * @param class-string<\SimpleSAML\OpenID\Jws\ParsedJws> $class
     */
    #[DataProvider('tokenClassProvider')]
    public function testRefusesACriticalHeaderParameter(string $class): void
    {
        foreach ([['exp'], [], null, 'exp'] as $crit) {
            $this->assertIsRefused($class, ['crit' => $crit, 'exp' => 1], 'marks header parameters as critical');
        }
    }


    /**
     * @param class-string<\SimpleSAML\OpenID\Jws\ParsedJws> $class
     */
    #[DataProvider('tokenClassProvider')]
    public function testRefusesTheUnencodedPayloadOption(string $class): void
    {
        foreach ([false, true, null] as $b64) {
            $this->assertIsRefused($class, ['b64' => $b64], 'carries the b64 header parameter');
        }
    }


    /**
     * Its header is read from the first one, which is not what the key of another one has signed.
     *
     * @param class-string<\SimpleSAML\OpenID\Jws\ParsedJws> $class
     */
    #[DataProvider('tokenClassProvider')]
    public function testOnlyTheFirstSignatureVerifiesATokenOfAParticularType(string $class): void
    {
        $header = ['alg' => 'RS256', 'kid' => 'key'];
        $jws = $this->jws($header)->addSignature('second', $header, 'header');
        // What the header and the payload need is up to the type, and not what this is about.
        $sut = (new ReflectionClass($class))->newInstanceWithoutConstructor();
        $constructor = new ReflectionMethod(ParsedJws::class, '__construct');

        try {
            $constructor->invokeArgs($sut, $this->arguments($jws));
        } catch (JwsException) {
            // By now it has all it was given.
        }

        if ($class !== ParsedJws::class) {
            $this->expectException(JwsException::class);
            $this->expectExceptionMessage('Only the first signature can verify this token');
        } else {
            $this->expectNotToPerformAssertions();
        }

        $sut->verifyWithKeySet(['keys' => [['kty' => 'RSA', 'kid' => 'key']]], 1);
    }


    public function testChecksTheHeaderOfTheSignatureWhichIsVerified(): void
    {
        $sut = $this->build(
            ParsedJws::class,
            $this->jws(['alg' => 'RS256', 'crit' => ['x'], 'x' => 1])->addSignature('second', ['alg' => 'RS256'], 'h'),
        );

        // It can be read.
        $this->assertSame(['x'], $sut->getHeaderClaim('crit'));
        $sut->verifyWithKeySet(['keys' => []], 1);

        $this->expectException(JwsException::class);
        $this->expectExceptionMessage('marks header parameters as critical');
        $sut->verifyWithKeySet(['keys' => []]);
    }


    /**
     * A token of a particular type is refused when it is built, and any other one when it is verified.
     *
     * @param class-string<\SimpleSAML\OpenID\Jws\ParsedJws> $class
     * @param array<string,mixed> $parameters
     */
    protected function assertIsRefused(string $class, array $parameters, string $message): void
    {
        $headers = [
            'protected' => $this->jws(['alg' => 'RS256', ...$parameters]),
            'unprotected' => $this->jws(['alg' => 'RS256'], $parameters),
        ];

        foreach ($headers as $name => $jws) {
            $isBuilt = false;

            try {
                $sut = $this->build($class, $jws);
                $isBuilt = true;
                $sut->verifyWithKeySet(['keys' => []]);
                $this->fail(sprintf('It was taken in the %s header.', $name));
            } catch (JwsException $jwsException) {
                $this->assertStringContainsString($message, $jwsException->getMessage());
                $this->assertSame($class === ParsedJws::class, $isBuilt);
            }
        }
    }


    /**
     * @param array<string,mixed> $header
     * @param array<string,mixed> $unprotectedHeader
     */
    protected function jws(array $header, array $unprotectedHeader = []): JWS
    {
        return (new JWS('{}'))->addSignature('signature', $header, 'header', $unprotectedHeader);
    }


    /**
     * @template T of \SimpleSAML\OpenID\Jws\ParsedJws
     * @param class-string<T> $class
     * @return T
     */
    protected function build(string $class, JWS $jws): ParsedJws
    {
        return new $class(...$this->arguments($jws));
    }


    /**
     * What the constructor of every token class takes. Whatever is verified, the signature is good.
     *
     * @return array{
     *     \SimpleSAML\OpenID\Jws\JwsDecorator,
     *     \SimpleSAML\OpenID\Jws\JwsVerifierDecorator,
     *     \SimpleSAML\OpenID\Jwks\Factories\JwksDecoratorFactory,
     *     \SimpleSAML\OpenID\Serializers\JwsSerializerManagerDecorator,
     *     \SimpleSAML\OpenID\Decorators\DateIntervalDecorator,
     *     \SimpleSAML\OpenID\Helpers,
     *     \SimpleSAML\OpenID\Factories\ClaimFactory
     * }
     */
    protected function arguments(JWS $jws): array
    {
        $jwsVerifierDecorator = $this->createStub(JwsVerifierDecorator::class);
        $jwsVerifierDecorator->method('verifyWithKeySet')->willReturn(true);

        return [
            new JwsDecorator($jws),
            $jwsVerifierDecorator,
            $this->createStub(JwksDecoratorFactory::class),
            $this->createStub(JwsSerializerManagerDecorator::class),
            new DateIntervalDecorator(new DateInterval('PT0S')),
            new Helpers(),
            $this->createStub(ClaimFactory::class),
        ];
    }
}
