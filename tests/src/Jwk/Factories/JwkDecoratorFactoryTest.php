<?php

declare(strict_types=1);

namespace SimpleSAML\Test\OpenID\Jwk\Factories;

use InvalidArgumentException;
use Jose\Component\Core\JWK;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use SimpleSAML\OpenID\Exceptions\OpenIdException;
use SimpleSAML\OpenID\Jwk\Factories\JwkDecoratorFactory;
use SimpleSAML\OpenID\Jwk\JwkDecorator;
use SimpleSAML\OpenID\Utils\ValueFormatter;
use Throwable;

#[CoversClass(JwkDecoratorFactory::class)]
#[UsesClass(JwkDecorator::class)]
#[UsesClass(ValueFormatter::class)]
final class JwkDecoratorFactoryTest extends TestCase
{
    protected const PASSWORD = 'traditional-password';

    /** A P-256 key made for this test, encrypted in the traditional format of OpenSSL. */
    protected const TRADITIONAL_ENCRYPTED_KEY = <<<'PEM'
        -----BEGIN EC PRIVATE KEY-----
        Proc-Type: 4,ENCRYPTED
        DEK-Info: AES-128-CBC,71DAB5C7DE48730014C006F86C2FB0D7

        RUvGbxbooaAkUoASU1yn/sMrpJ6v8v6xwu8HKgRbTMyypHm7LtercDxbdQ4BL0Fy
        G5GB4rPwCg5f/Y5jP/2wNjLoEnzu4t9HVIcDrtes3GV0hkN/kUoL3KljY8lvfhOo
        wXAIBVKkgsLwkktE81hmqKUsuio59nMdig0oNTiIsXg=
        -----END EC PRIVATE KEY-----
        PEM;


    protected function sut(): JwkDecoratorFactory
    {
        return new JwkDecoratorFactory();
    }


    public function testFromDataReturnsJwkDecorator(): void
    {
        $decorator = $this->sut()->fromData(['kty' => 'oct', 'k' => 'abc']);

        $this->assertInstanceOf(JwkDecorator::class, $decorator);
        $this->assertInstanceOf(JWK::class, $decorator->jwk());
    }


    public function testFromDataPassesValuesToUnderlyingJwk(): void
    {
        $data = ['kty' => 'oct', 'k' => 'xyz', 'alg' => 'HS256'];
        $decorator = $this->sut()->fromData($data);

        $this->assertSame($data, $decorator->jwk()->all());
    }


    public function testFromDataThrowsWhenKtyIsMissing(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->sut()->fromData(['alg' => 'HS256']);
    }


    public function testFromPkcs1Or8KeyFileThrowsOnMissingFile(): void
    {
        $this->expectException(OpenIdException::class);
        $this->expectExceptionMessage('no_such_key.pem');
        @$this->sut()->fromPkcs1Or8KeyFile(__DIR__ . DIRECTORY_SEPARATOR . 'no_such_key.pem');
    }


    #[DataProvider('impossiblePathProvider')]
    public function testRefusesWhatCanNotBeAPath(string $path): void
    {
        foreach (['fromPkcs1Or8KeyFile', 'fromPkcs12CertificateFile'] as $method) {
            try {
                $this->sut()->{$method}($path, 'secret');
                $this->fail('A key was loaded.');
            } catch (OpenIdException $openIdException) {
                $this->assertStringContainsString('There is nothing to read', $openIdException->getMessage());
            }
        }
    }


    /**
     * @return \Iterator<string,array{string}>
     */
    public static function impossiblePathProvider(): \Iterator
    {
        yield 'empty' => [''];
        yield 'with a null byte' => ["key.pem\0"];
    }


    #[DataProvider('unreadablePathProvider')]
    public function testKeepsWhatIsInAUrlOutOfTheMessage(string $path, string $shown): void
    {
        try {
            @$this->sut()->fromPkcs1Or8KeyFile($path);
            $this->fail('A key was loaded.');
        } catch (OpenIdException $openIdException) {
            $this->assertSame(
                'Could not load the key: There is nothing to read in ' . $shown . '.',
                $openIdException->getMessage(),
            );
        }
    }


    /**
     * @return \Iterator<string, array{string, string}>
     */
    public static function unreadablePathProvider(): \Iterator
    {
        yield 'a URL' => ['no-such-wrapper://user:secret@vault.example.org/key?token=secret', 'no-such-wrapper:...'];
        yield 'a URL with a line feed' => ["no-such-wrapper://vault.example.org/\nsecret", 'no-such-wrapper:...'];
        yield 'a URL of a wrapper PHP takes any name for' => ['1.no-such+wrapper://secret', '1.no-such+wrapper:...'];
        yield 'data without its value' => ['data:;secret', 'data:...'];
        yield 'a path' => ['/no/such/key.pem', '/no/such/key.pem'];
        yield 'a path on a drive' => ['C:\\no\\such\\key.pem', 'C:\\no\\such\\key.pem'];
    }


    public function testReadsAKeyFileWhereAKeyIsNotTakenOtherwise(): void
    {
        $sut = new class extends JwkDecoratorFactory {
            public function fromPkcs1Or8Key(
                #[\SensitiveParameter]
                string $key,
                #[\SensitiveParameter]
                ?string $password = null,
                array $additionalData = [],
            ): JwkDecorator {
                throw new \LogicException('Keys are in files only.');
            }
        };

        // It gets as far as the contents of the file.
        $this->expectException(OpenIdException::class);
        $this->expectExceptionMessage('Could not load the key: "Unable to');
        $sut->fromPkcs1Or8KeyFile(__FILE__);
    }


    public function testFromPkcs12CertificateFileThrowsOnMissingFile(): void
    {
        $this->expectException(OpenIdException::class);
        $this->expectExceptionMessage('no_such_cert.p12');
        @$this->sut()->fromPkcs12CertificateFile(__DIR__ . DIRECTORY_SEPARATOR . 'no_such_cert.p12', 'secret');
    }


    public function testRefusesAnEmptyKeyFile(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'key');
        $this->assertIsString($path);
        $this->assertNotSame('', $path);

        try {
            $this->expectException(OpenIdException::class);
            $this->expectExceptionMessage('There is nothing to read in ' . $path);

            $this->sut()->fromPkcs1Or8KeyFile($path);
        } finally {
            unlink($path);
        }
    }


    public function testFromX509CertificateFileThrowsOnMissingFile(): void
    {
        $this->expectException(InvalidArgumentException::class);
        @$this->sut()->fromX509CertificateFile(__DIR__ . DIRECTORY_SEPARATOR . 'no_such_cert.crt');
    }


    public function testFromPkcs1Or8KeyThrowsOnInvalidKeyString(): void
    {
        $this->expectException(OpenIdException::class);
        $this->sut()->fromPkcs1Or8Key('not a valid key');
    }


    public function testFromX509CertificateThrowsOnInvalidCertificateString(): void
    {
        // Depending on the environment (OpenSSL availability), the vendor may throw RuntimeException or
        // InvalidArgumentException
        $this->expectException(Throwable::class);
        $this->sut()->fromX509Certificate('not a valid certificate');
    }


    public function testFromPkcs1Or8KeyDecryptsAKey(): void
    {
        [$key, $encryptedKey] = $this->createKey();

        $expected = $this->sut()->fromPkcs1Or8Key($key)->jwk()->all();

        $this->assertArrayHasKey('d', $expected);
        $this->assertSame($expected, $this->sut()->fromPkcs1Or8Key($encryptedKey, self::PASSWORD)->jwk()->all());
    }


    public function testFromPkcs1Or8KeyDecryptsAKeyInTheTraditionalFormat(): void
    {
        $jwk = $this->sut()->fromPkcs1Or8Key(self::TRADITIONAL_ENCRYPTED_KEY, self::PASSWORD)->jwk();

        $this->assertSame('EC', $jwk->get('kty'));
        $this->assertTrue($jwk->has('d'));
    }


    #[DataProvider('unusablePasswordProvider')]
    public function testRefusesAKeyItCanNotDecrypt(?string $password): void
    {
        [, $encryptedKey] = $this->createKey();

        $this->expectException(OpenIdException::class);
        $this->expectExceptionMessage('Could not load the key');

        $this->sut()->fromPkcs1Or8Key($encryptedKey, $password);
    }


    /**
     * With no password at all, web-token would say that one is required, and OpenSSL would ask for it on the terminal
     * if the key were in PKCS#8.
     */
    #[DataProvider('unusablePasswordProvider')]
    public function testRefusesAKeyInTheTraditionalFormatItCanNotDecrypt(?string $password): void
    {
        $this->expectException(OpenIdException::class);
        $this->expectExceptionMessage('Could not load the key: "Unable to decrypt the key');

        $this->sut()->fromPkcs1Or8Key(self::TRADITIONAL_ENCRYPTED_KEY, $password);
    }


    #[DataProvider('unusablePasswordProvider')]
    public function testRefusesAKeyFileItCanNotDecrypt(?string $password): void
    {
        $path = tempnam(sys_get_temp_dir(), 'key');
        $this->assertIsString($path);
        $this->assertNotSame('', $path);

        try {
            file_put_contents($path, self::TRADITIONAL_ENCRYPTED_KEY);

            $this->expectException(OpenIdException::class);
            $this->expectExceptionMessage('Could not load the key: "Unable to decrypt the key');

            $this->sut()->fromPkcs1Or8KeyFile($path, $password);
        } finally {
            unlink($path);
        }
    }


    /**
     * The initialization vector is too short here, which OpenSSL warns about.
     */
    public function testReportsNoWarningOnTheWayToAFailure(): void
    {
        $warnings = [];
        set_error_handler(static function (int $level, string $message) use (&$warnings): bool {
            $warnings[] = $message;
            return true;
        });

        try {
            $this->sut()->fromPkcs1Or8Key(
                str_replace('71DAB5C7DE48730014C006F86C2FB0D7', '71DAB5C7DE487300', self::TRADITIONAL_ENCRYPTED_KEY),
                'another-password',
            );
            $this->fail('The key was loaded.');
        } catch (OpenIdException) {
            trigger_error('Reported again.', E_USER_WARNING);
        } finally {
            restore_error_handler();
        }

        $this->assertSame(['Reported again.'], $warnings);
    }


    public function testLeavesTheErrorsOfReadingAFileToTheApplication(): void
    {
        $wrapper = new class {
            /** @var ?resource */
            public $context;


            // phpcs:ignore PSR1.Methods.CamelCapsMethodName.NotCamelCaps
            public function stream_open(): bool
            {
                trigger_error('The vault is sealed.', E_USER_WARNING);
                return false;
            }
        };

        stream_wrapper_register('vault', $wrapper::class);
        // PHPUnit lowers it for the time of a test. The handler leaves out what is silenced with "@", as most do.
        $errorReporting = error_reporting(E_ALL);
        set_error_handler(static function (int $level, string $message): bool {
            if ((error_reporting() & $level) === 0) {
                return false;
            }

            throw new \ErrorException($message, 0, $level);
        });

        try {
            $this->expectException(\ErrorException::class);
            $this->expectExceptionMessage('The vault is sealed.');

            $this->sut()->fromPkcs1Or8KeyFile('vault://key', 'password');
        } finally {
            restore_error_handler();
            error_reporting($errorReporting);
            stream_wrapper_unregister('vault');
        }
    }


    /**
     * @return \Iterator<string,array{?string}>
     */
    public static function unusablePasswordProvider(): \Iterator
    {
        yield 'wrong' => ['another-password'];
        yield 'none' => [null];
    }


    /**
     * @param \Closure(\SimpleSAML\OpenID\Jwk\Factories\JwkDecoratorFactory): \SimpleSAML\OpenID\Jwk\JwkDecorator $load
     */
    #[DataProvider('failingLoadProvider')]
    public function testKeepsTheKeyAndItsPasswordOutOfTheTrace(string $method, \Closure $load): void
    {
        $ignoreArguments = ini_set('zend.exception_ignore_args', '0');
        $previousException = null;
        $frames = [];

        try {
            $load($this->sut());
            $this->fail('The key was loaded.');
        } catch (OpenIdException $openIdException) {
            $previousException = $openIdException->getPrevious();
            $frames = array_filter(
                $openIdException->getTrace(),
                static fn(array $frame): bool => ($frame['class'] ?? '') === JwkDecoratorFactory::class,
            );
        } finally {
            ini_set('zend.exception_ignore_args', (string)$ignoreArguments);
        }

        $this->assertNotInstanceOf(Throwable::class, $previousException);
        $this->assertContains($method, array_column($frames, 'function'));
        $this->assertStringNotContainsString('secret', print_r(array_column($frames, 'args'), true));
    }


    /**
     * @return \Iterator<string,array{string,\Closure}>
     */
    public static function failingLoadProvider(): \Iterator
    {
        yield 'key' => [
            'fromPkcs1Or8Key',
            static fn(JwkDecoratorFactory $factory): JwkDecorator => $factory->fromPkcs1Or8Key(
                'secret-key',
                'secret-password',
            ),
        ];
        yield 'key file' => [
            'fromPkcs1Or8KeyFile',
            static fn(JwkDecoratorFactory $factory): JwkDecorator => $factory->fromPkcs1Or8KeyFile(
                __FILE__,
                'secret-password',
            ),
        ];
        // A URL can have a password in it, or the key itself.
        yield 'key file with nothing in it' => [
            'read',
            static fn(JwkDecoratorFactory $factory): JwkDecorator => $factory->fromPkcs1Or8KeyFile(
                'data:text/plain;name=secret,',
            ),
        ];
        yield 'key file at a URL' => [
            'fromPkcs1Or8KeyFile',
            static fn(JwkDecoratorFactory $factory): JwkDecorator => $factory->fromPkcs1Or8KeyFile(
                'data:text/plain,secret-key',
            ),
        ];
        yield 'PKCS#12 file at a URL' => [
            'fromPkcs12CertificateFile',
            static fn(JwkDecoratorFactory $factory): JwkDecorator => $factory->fromPkcs12CertificateFile(
                'data:text/plain,secret-key',
            ),
        ];
        yield 'PKCS#12 file' => [
            'fromPkcs12CertificateFile',
            static fn(JwkDecoratorFactory $factory): JwkDecorator => $factory->fromPkcs12CertificateFile(
                __FILE__,
                'secret-password',
            ),
        ];
    }


    /**
     * @return array{non-empty-string,non-empty-string} A new P-256 key in PKCS#8, as it is and encrypted.
     */
    protected function createKey(): array
    {
        $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
        $this->assertInstanceOf(\OpenSSLAsymmetricKey::class, $key);
        openssl_pkey_export($key, $pem);
        openssl_pkey_export($key, $encryptedPem, self::PASSWORD);
        $this->assertIsString($pem);
        $this->assertIsString($encryptedPem);
        $this->assertStringContainsString('BEGIN ENCRYPTED PRIVATE KEY', $encryptedPem);
        $this->assertNotSame('', $pem);

        return [$pem, $encryptedPem];
    }
}
