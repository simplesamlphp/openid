<?php

declare(strict_types=1);

namespace SimpleSAML\OpenID\Jwk\Factories;

use Jose\Component\Core\JWK;
use Jose\Component\KeyManagement\JWKFactory;
use SimpleSAML\OpenID\Exceptions\OpenIdException;
use SimpleSAML\OpenID\Jwk\JwkDecorator;
use SimpleSAML\OpenID\Utils\ValueFormatter;
use Throwable;

/**
 * @see \SimpleSAML\Test\OpenID\Jwk\Factories\JwkDecoratorFactoryTest
 */
class JwkDecoratorFactory
{
    /**
     * @param mixed[] $data
     */
    public function fromData(array $data): JwkDecorator
    {
        return new JwkDecorator(
            new JWK($data),
        );
    }


    /**
     * @param non-empty-string $path
     * @param array<non-empty-string,mixed> $additionalData
     * @throws \SimpleSAML\OpenID\Exceptions\OpenIdException
     */
    public function fromPkcs1Or8KeyFile(
        #[\SensitiveParameter]
        string $path,
        #[\SensitiveParameter]
        ?string $password = null,
        array $additionalData = [],
    ): JwkDecorator {
        return $this->fromKey($this->read($path), $password, $additionalData);
    }


    /**
     * @param non-empty-string $key
     * @param array<non-empty-string,mixed> $additionalData
     * @throws \SimpleSAML\OpenID\Exceptions\OpenIdException
     */
    public function fromPkcs1Or8Key(
        #[\SensitiveParameter]
        string $key,
        #[\SensitiveParameter]
        ?string $password = null,
        array $additionalData = [],
    ): JwkDecorator {
        return $this->fromKey($key, $password, $additionalData);
    }


    /**
     * @param non-empty-string $path
     * @param array<non-empty-string,mixed> $additionalData
     * @throws \SimpleSAML\OpenID\Exceptions\OpenIdException
     */
    public function fromPkcs12CertificateFile(
        #[\SensitiveParameter]
        string $path,
        #[\SensitiveParameter]
        string $password = '',
        array $additionalData = [],
    ): JwkDecorator {
        $contents = $this->read($path);

        return new JwkDecorator(
            $this->load(static function () use ($contents, $password, $additionalData): JWK {
                openssl_pkcs12_read($contents, $certificates, $password);
                $key = is_array($certificates) ? ($certificates['pkey'] ?? null) : null;

                return is_string($key) ?
                (new JWKFactory())->fromKey($key, '', $additionalData) :
                throw new OpenIdException('Unable to load the certificates.');
            }),
            $additionalData,
        );
    }


    /**
     * @param non-empty-string $path
     * @param array<non-empty-string,mixed> $additionalData
     */
    public function fromX509CertificateFile(
        string $path,
        array $additionalData = [],
    ): JwkDecorator {
        return new JwkDecorator(
            (new JWKFactory())->fromCertificateFile($path, $additionalData),
            $additionalData,
        );
    }


    /**
     * @param non-empty-string $certificate
     * @param array<non-empty-string,mixed> $additionalData
     */
    public function fromX509Certificate(
        string $certificate,
        array $additionalData = [],
    ): JwkDecorator {
        return new JwkDecorator(
            (new JWKFactory())->fromCertificate($certificate, $additionalData),
            $additionalData,
        );
    }


    /**
     * @param array<non-empty-string,mixed> $additionalData
     * @throws \SimpleSAML\OpenID\Exceptions\OpenIdException
     */
    private function fromKey(
        #[\SensitiveParameter]
        string $key,
        #[\SensitiveParameter]
        ?string $password,
        array $additionalData,
    ): JwkDecorator {
        return new JwkDecorator(
            $this->load(static fn(): JWK => (new JWKFactory())->fromKey($key, $password ?? '', $additionalData)),
            $additionalData,
        );
    }


    /**
     * What PHP, or a stream wrapper, reports on the way is for the application to see, so it is not silenced.
     *
     * @return non-empty-string
     * @throws \SimpleSAML\OpenID\Exceptions\OpenIdException
     */
    private function read(#[\SensitiveParameter] string $path): string
    {
        // Neither can be a path, and file_get_contents() has an error of its own for them.
        $contents = $path === '' || str_contains($path, "\0") ? false : file_get_contents($path);

        if (!is_string($contents) || $contents === '') {
            throw new OpenIdException(sprintf(
                'Could not load the key: There is nothing to read in %s.',
                // A URL can have a password in it, or the key itself ("data:"). One letter is a drive of Windows.
                preg_replace('/^([a-z0-9+.\-]{2,}:).*/is', '$1...', $path),
            ));
        }

        return $contents;
    }


    /**
     * Give it an empty password rather than none: without one, OpenSSL asks for it on the terminal of a command line
     * run, and waits.
     *
     * A failure is thrown without the exception it came from: where PHP is set to keep the arguments of stack frames,
     * that one holds the key and its password, as does what loads it. A PHP warning on the way there is not reported
     * for the same reason: what reports it can print the stack. So only convert a key in there: what reads a file can
     * run code of others, whose errors are not to be hidden.
     *
     * @param \Closure(): \Jose\Component\Core\JWK $load
     * @throws \SimpleSAML\OpenID\Exceptions\OpenIdException
     */
    private function load(#[\SensitiveParameter] \Closure $load): JWK
    {
        set_error_handler(static fn(): bool => true);

        try {
            return $load();
        } catch (Throwable $throwable) {
            $reason = ValueFormatter::formatMessage($throwable);
        } finally {
            restore_error_handler();
        }

        throw new OpenIdException('Could not load the key: ' . $reason);
    }
}
