<?php

declare(strict_types=1);

namespace SimpleSAML\Test\OpenID\Jws;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use SimpleSAML\OpenID\Algorithms\SignatureAlgorithmBag;
use SimpleSAML\OpenID\Algorithms\SignatureAlgorithmEnum;
use SimpleSAML\OpenID\Jwk;
use SimpleSAML\OpenID\Jws;
use SimpleSAML\OpenID\SupportedAlgorithms;
use SimpleSAML\OpenID\X509;
use SimpleSAML\Test\OpenID\X509\CertificateBuilder;

/**
 * web-token marks what its next major version removes with silenced deprecations, which PHPUnit does not report. An
 * application which logs or refuses deprecations sees one for each call, so none may come from what the library does
 * for every token.
 */
#[CoversNothing]
final class UpstreamDeprecationsTest extends TestCase
{
    /** @var list<string> */
    protected array $deprecations = [];


    protected function setUp(): void
    {
        $this->deprecations = [];

        set_error_handler(function (int $severity, string $message): bool {
            $this->deprecations[] = $message;

            return true;
        }, E_USER_DEPRECATED);
    }


    protected function tearDown(): void
    {
        restore_error_handler();
    }


    public function testNoneWhenATokenIsSignedParsedAndVerified(): void
    {
        $jws = new Jws(new SupportedAlgorithms(new SignatureAlgorithmBag(
            SignatureAlgorithmEnum::RS256,
            SignatureAlgorithmEnum::none,
        )));
        openssl_pkey_export(openssl_pkey_new(['private_key_bits' => 2048]), $pem);
        $key = (new Jwk())->jwkDecoratorFactory()->fromPkcs1Or8Key($pem);

        $token = $jws->parsedJwsFactory()->fromData($key, SignatureAlgorithmEnum::RS256, ['iss' => 'issuer'], [])
            ->getToken();
        $parsedJws = $jws->parsedJwsFactory()->fromToken($token);
        $parsedJws->verifyWithKey($key->jwk()->toPublic()->all());

        $this->assertSame('issuer', $parsedJws->getIssuer());
        $this->assertSame([], $this->deprecations);
    }


    public function testNoneWhenAKeyIsReadFromACertificate(): void
    {
        $key = CertificateBuilder::ecKey();
        $pem = CertificateBuilder::pem(CertificateBuilder::certificate('cn=Subject', $key, 'cn=Subject', $key));

        (new Jwk())->jwkDecoratorFactory()->fromX509Certificate($pem);
        $jwk = (new X509())->certificateFactory()->fromPem($pem)->getPublicKeyJwk();

        $this->assertSame('EC', $jwk['kty']);
        $this->assertSame([], $this->deprecations);
    }
}
