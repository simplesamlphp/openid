<?php

declare(strict_types=1);

namespace SimpleSAML\Test\OpenID\RequestObject;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SimpleSAML\OpenID\Algorithms\SignatureAlgorithmEnum;
use SimpleSAML\OpenID\Core;
use SimpleSAML\OpenID\Exceptions\JwsException;
use SimpleSAML\OpenID\Federation;
use SimpleSAML\OpenID\Jar;
use SimpleSAML\OpenID\Jwk;
use SimpleSAML\OpenID\Jws\Factories\ParsedJwsFactory;

/**
 * No Request Object holds, or points to, another one: neither OpenID Connect Core, nor JAR, nor OpenID Federation.
 */
#[CoversNothing]
final class NestedRequestObjectTest extends TestCase
{
    private const CLIENT = 'https://rp.example.org/';


    private static ?string $key = null;


    /**
     * @param array<non-empty-string,mixed> $claims
     */
    private static function build(ParsedJwsFactory $factory, array $claims): void
    {
        if (is_null(self::$key)) {
            openssl_pkey_export(openssl_pkey_new(['private_key_bits' => 2048]), $pem);
            self::$key = $pem;
        }

        $factory->fromData(
            (new Jwk())->jwkDecoratorFactory()->fromPkcs1Or8Key(self::$key),
            SignatureAlgorithmEnum::RS256,
            [
                'client_id' => self::CLIENT,
                'iss' => self::CLIENT,
                'aud' => 'https://op.example.org/',
                'jti' => 'id',
                'iat' => time(),
                'exp' => time() + 60,
                ...$claims,
            ],
            ['kid' => 'key'],
        );
    }


    /**
     * @return \Iterator<string, array{\SimpleSAML\OpenID\Jws\Factories\ParsedJwsFactory, non-empty-string}>
     */
    public static function factoryProvider(): \Iterator
    {
        foreach (['request', 'request_uri'] as $parameter) {
            yield 'OpenID Connect Core, ' . $parameter => [(new Core())->requestObjectFactory(), $parameter];
            yield 'JAR, ' . $parameter => [(new Jar())->requestObjectFactory(), $parameter];
            yield 'OpenID Federation, ' . $parameter => [(new Federation())->requestObjectFactory(), $parameter];
        }
    }


    /**
     * @param non-empty-string $parameter
     */
    #[DataProvider('factoryProvider')]
    public function testRefusesARequestObjectInARequestObject(ParsedJwsFactory $factory, string $parameter): void
    {
        // It is the parameter which makes the difference.
        self::build($factory, []);

        $this->expectException(JwsException::class);
        $this->expectExceptionMessage(sprintf('Request Object must not contain %s.', $parameter));

        self::build($factory, [$parameter => 'value']);
    }
}
