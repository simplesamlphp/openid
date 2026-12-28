<?php

declare(strict_types=1);

namespace SimpleSAML\Test\OpenID\Jwks;

use JsonException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\StreamInterface;
use Psr\Log\LoggerInterface;
use Psr\SimpleCache\CacheInterface;
use SimpleSAML\OpenID\Codebooks\HttpMethodsEnum;
use SimpleSAML\OpenID\Decorators\CacheDecorator;
use SimpleSAML\OpenID\Decorators\DateIntervalDecorator;
use SimpleSAML\OpenID\Decorators\HttpClientDecorator;
use SimpleSAML\OpenID\Exceptions\HttpException;
use SimpleSAML\OpenID\Factories\ClaimFactory;
use SimpleSAML\OpenID\Helpers;
use SimpleSAML\OpenID\Jwks\Factories\JwksDecoratorFactory;
use SimpleSAML\OpenID\Jwks\Factories\SignedJwksFactory;
use SimpleSAML\OpenID\Jwks\JwksDecorator;
use SimpleSAML\OpenID\Jwks\JwksFetcher;
use SimpleSAML\OpenID\Jwks\SignedJwks;
use SimpleSAML\OpenID\ValueAbstracts\JwksClaim;

#[CoversClass(JwksFetcher::class)]
#[UsesClass(CacheDecorator::class)]
final class JwksFetcherTest extends TestCase
{
    protected MockObject $httpClientDecoratorMock;

    protected MockObject $jwksDecoratorFactoryMock;

    protected MockObject $signedJwksFactoryMock;

    protected MockObject $maxCacheDurationDecoratorMock;

    protected MockObject $helpersMock;

    protected MockObject $claimFactoryMock;

    protected MockObject $cacheDecoratorMock;

    protected MockObject $loggerMock;

    protected MockObject $jsonHelperMock;

    protected MockObject $responseMock;

    protected MockObject $signedJwksMock;

    protected MockObject $jwksClaimMock;

    protected array $jwksArraySample = [
        'keys' => [
            [
                'alg' => 'RS256',
                'use' => 'sig',
                'kty' => 'RSA',
                // phpcs:ignore
                'n' => 'pJgG9F_lwc2cFEC1l6q0fjJYxKPbtVGqJpDggDpDR8MgfbH0jUZP_RvhJGpl_09Bp-PfibLiwxchHZlrCx-fHQyGMaBRivUfq_p12ECEXMaFUcasCP6cyNrDfa5Uchumau4WeC21nYI1NMawiMiWFcHpLCQ7Ul8NMaCM_dkeruhm_xG0ZCqfwu30jOyCsnZdE0izJwPTfBRLpLyivu8eHpwjoIzmwqo8H-ZsbqR0vdRu20-MNS78ppTxwK3QmJhU6VO2r730F6WH9xJd_XUDuVeM4_6Z6WVDXw3kQF-jlpfcssPP303nbqVmfFZSUgS8buToErpMqevMIKREShsjMQ',
                'e' => 'AQAB',
                'kid' => 'F4VFObNusj3PHmrHxpqh4GNiuFHlfh-2s6xMJ95fLYA',
            ],
        ],
    ];


    protected function setUp(): void
    {
        $this->httpClientDecoratorMock = $this->createMock(HttpClientDecorator::class);
        $this->jwksDecoratorFactoryMock = $this->createMock(JwksDecoratorFactory::class);
        $this->signedJwksFactoryMock = $this->createMock(SignedJwksFactory::class);
        $this->maxCacheDurationDecoratorMock = $this->createMock(DateIntervalDecorator::class);
        $this->helpersMock = $this->createMock(Helpers::class);
        $this->claimFactoryMock = $this->createMock(ClaimFactory::class);
        $this->cacheDecoratorMock = $this->createMock(CacheDecorator::class);
        $this->loggerMock = $this->createMock(LoggerInterface::class);

        $this->jsonHelperMock = $this->createMock(Helpers\Json::class);
        $this->helpersMock->method('json')->willReturn($this->jsonHelperMock);
        $this->helpersMock->method('type')->willReturn($this->createStub(Helpers\Type::class));

        $this->responseMock = $this->createMock(ResponseInterface::class);
        $this->responseMock->method('getBody')->willReturn($this->createStub(StreamInterface::class));

        $this->signedJwksMock = $this->createMock(SignedJwks::class);

        $this->jwksClaimMock = $this->createMock(JwksClaim::class);
    }


    protected function sut(
        ?HttpClientDecorator $httpClientDecorator = null,
        ?JwksDecoratorFactory $jwksDecoratorFactory = null,
        ?SignedJwksFactory $signedJwksFactory = null,
        ?DateIntervalDecorator $maxCacheDurationDecorator = null,
        ?Helpers $helpers = null,
        ?ClaimFactory $claimFactory = null,
        ?CacheDecorator $cacheDecorator = null,
        ?LoggerInterface $logger = null,
    ): JwksFetcher {
        $httpClientDecorator ??= $this->httpClientDecoratorMock;
        $jwksDecoratorFactory ??= $this->jwksDecoratorFactoryMock;
        $signedJwksFactory ??= $this->signedJwksFactoryMock;
        $maxCacheDurationDecorator ??= $this->maxCacheDurationDecoratorMock;
        $helpers ??= $this->helpersMock;
        $claimFactory ??= $this->claimFactoryMock;
        $cacheDecorator ??= $this->cacheDecoratorMock;
        $logger ??= $this->loggerMock;

        return new JwksFetcher(
            $httpClientDecorator,
            $jwksDecoratorFactory,
            $signedJwksFactory,
            $maxCacheDurationDecorator,
            $helpers,
            $claimFactory,
            $cacheDecorator,
            $logger,
        );
    }


    public function testCanCreateInstance(): void
    {
        $this->assertInstanceOf(JwksFetcher::class, $this->sut());
    }


    public function testCanGetFromCache(): void
    {
        $this->cacheDecoratorMock->expects($this->once())->method('get')
            ->with(null, 'openid.jwks', 'uri')
            ->willReturn('jwks-json');

        $this->jsonHelperMock->expects($this->once())->method('decode')
            ->with('jwks-json')
            ->willReturn($this->jwksArraySample);

        $this->claimFactoryMock->expects($this->once())
            ->method('buildJwks')
            ->willReturn($this->jwksClaimMock);

        $this->jwksClaimMock->expects($this->once())
            ->method('getValue')
            ->willReturn($this->jwksArraySample);

        $this->jwksDecoratorFactoryMock->expects($this->once())->method('fromKeySetData')
            ->with($this->jwksArraySample);

        $this->assertInstanceOf(JwksDecorator::class, $this->sut()->fromCache('uri'));
    }


    public function testLogsErrorInCaseOfCacheError(): void
    {
        $this->cacheDecoratorMock->expects($this->once())->method('get')
            ->with(null, 'openid.jwks', 'uri')
            ->willThrowException(new \Exception('Error'));

        $this->loggerMock->expects($this->once())->method('error')
        ->with($this->stringContains('cache'));

        $this->assertNotInstanceOf(\SimpleSAML\OpenID\Jwks\JwksDecorator::class, $this->sut()->fromCache('uri'));
    }


    public function testReturnsNullInCaseOfNonStringValueInCache(): void
    {
        $this->cacheDecoratorMock->expects($this->once())->method('get')
            ->with(null, 'openid.jwks', 'uri')
            ->willReturn(123);

        $this->assertNotInstanceOf(\SimpleSAML\OpenID\Jwks\JwksDecorator::class, $this->sut()->fromCache('uri'));
    }


    public function testLogsErrorInCaseOfCacheValueDecodeError(): void
    {
        $this->cacheDecoratorMock->expects($this->once())->method('get')
            ->with(null, 'openid.jwks', 'uri')
            ->willReturn('jwks-json');

        $this->jsonHelperMock->expects($this->once())->method('decode')
            ->with('jwks-json')
            ->willThrowException(new JsonException('Error'));

        $this->loggerMock->expects($this->atLeastOnce())->method('error')
            ->with($this->stringContains('decode'));

        $this->assertNotInstanceOf(\SimpleSAML\OpenID\Jwks\JwksDecorator::class, $this->sut()->fromCache('uri'));
    }


    public function testCanGetFromJwksUri(): void
    {
        $this->httpClientDecoratorMock->expects($this->once())->method('request')
            ->with(HttpMethodsEnum::GET, 'uri')
            ->willReturn($this->responseMock);

        $this->httpClientDecoratorMock->expects($this->once())->method('readResponseBodyAsString')
            ->willReturn('jwks-json');

        $this->jsonHelperMock->expects($this->once())->method('decode')
            ->with('jwks-json')
            ->willReturn($this->jwksArraySample);

        $this->claimFactoryMock->expects($this->once())
            ->method('buildJwks')
            ->willReturn($this->jwksClaimMock);

        $this->jwksClaimMock->expects($this->once())
            ->method('getValue')
            ->willReturn($this->jwksArraySample);

        $this->jwksDecoratorFactoryMock->expects($this->once())->method('fromKeySetData')
            ->with($this->jwksArraySample);

        $this->cacheDecoratorMock->expects($this->once())->method('set')
            ->with('jwks-json', $this->anything(), 'openid.jwks', 'uri');

        $this->sut()->fromJwksUri('uri');
    }


    public function testJwksUriReturnsNullOnHttpError(): void
    {
        $this->httpClientDecoratorMock->expects($this->once())->method('request')
            ->with(HttpMethodsEnum::GET, 'uri')
            ->willThrowException(new HttpException('Error'));

        $this->loggerMock->expects($this->atLeastOnce())->method('error')
            ->with($this->stringContains('URI'));

        $this->assertNotInstanceOf(\SimpleSAML\OpenID\Jwks\JwksDecorator::class, $this->sut()->fromJwksUri('uri'));
    }


    public function testJwksUriReturnsNullOnJsonDecodeError(): void
    {
        $this->httpClientDecoratorMock->expects($this->once())->method('request')
            ->with(HttpMethodsEnum::GET, 'uri')
            ->willReturn($this->responseMock);

        $this->httpClientDecoratorMock->expects($this->once())->method('readResponseBodyAsString')
            ->willReturn('jwks-json');

        $this->jsonHelperMock->expects($this->once())->method('decode')
            ->with('jwks-json')
            ->willThrowException(new JsonException('Error'));

        $this->loggerMock->expects($this->atLeastOnce())->method('error')
            ->with($this->stringContains('decode'));

        $this->assertNotInstanceOf(\SimpleSAML\OpenID\Jwks\JwksDecorator::class, $this->sut()->fromJwksUri('uri'));
    }


    public function testJwksUriLogsErrorInCaseOfCacheSetError(): void
    {
        $this->httpClientDecoratorMock->expects($this->once())->method('request')
            ->with(HttpMethodsEnum::GET, 'uri')
            ->willReturn($this->responseMock);

        $this->httpClientDecoratorMock->expects($this->once())->method('readResponseBodyAsString')
            ->willReturn('jwks-json');

        $this->jsonHelperMock->expects($this->once())->method('decode')
            ->with('jwks-json')
            ->willReturn($this->jwksArraySample);

        $this->claimFactoryMock->expects($this->once())
            ->method('buildJwks')
            ->willReturn($this->jwksClaimMock);

        $this->jwksClaimMock->expects($this->once())
            ->method('getValue')
            ->willReturn($this->jwksArraySample);

        $this->jwksDecoratorFactoryMock->expects($this->once())->method('fromKeySetData')
            ->with($this->jwksArraySample);

        $this->cacheDecoratorMock->expects($this->once())->method('set')
            ->with('jwks-json', $this->anything(), 'openid.jwks', 'uri')
            ->willThrowException(new \Exception('Error'));

        $this->loggerMock->expects($this->atLeastOnce())->method('error')
            ->with($this->stringContains('cache'));

        $this->sut()->fromJwksUri('uri');
    }


    public function testCanGetFromCacheOrJwksUri(): void
    {
        $this->cacheDecoratorMock->expects($this->once())->method('get')
            ->with(null, 'openid.jwks', 'uri')
            ->willReturn(null);

        $this->responseMock->method('getStatusCode')->willReturn(404);

        $this->httpClientDecoratorMock->expects($this->once())->method('request')
            ->with(HttpMethodsEnum::GET, 'uri')
            ->willReturn($this->responseMock);

        $this->httpClientDecoratorMock->expects($this->once())->method('readResponseBodyAsString')
            ->willReturn('jwks-json');

        $this->jsonHelperMock->expects($this->once())->method('decode')
            ->with('jwks-json')
            ->willReturn($this->jwksArraySample);

        $this->claimFactoryMock->expects($this->once())
            ->method('buildJwks')
            ->willReturn($this->jwksClaimMock);

        $this->jwksClaimMock->expects($this->once())
            ->method('getValue')
            ->willReturn($this->jwksArraySample);

        $this->jwksDecoratorFactoryMock->expects($this->once())->method('fromKeySetData')
            ->with($this->jwksArraySample);

        $this->assertInstanceOf(JwksDecorator::class, $this->sut()->fromCacheOrJwksUri('uri'));
    }


    public function testCanGetFromSignedJwksUri(): void
    {
        $this->httpClientDecoratorMock->expects($this->once())->method('request')
            ->with(HttpMethodsEnum::GET, 'uri')
            ->willReturn($this->responseMock);

        $this->httpClientDecoratorMock->expects($this->once())->method('readResponseBodyAsString')
            ->willReturn('token');

        $this->signedJwksMock->expects($this->once())->method('verifyWithKeySet');
        $this->signedJwksMock->method('jsonSerialize')->willReturn($this->jwksArraySample);

        $this->signedJwksFactoryMock->expects($this->once())->method('fromToken')
            ->with('token')
            ->willReturn($this->signedJwksMock);

        $this->jsonHelperMock->expects($this->once())->method('encode')
            ->with($this->jwksArraySample)
            ->willReturn('jwks-json');

        $this->jwksDecoratorFactoryMock->expects($this->once())->method('fromKeySetData')
            ->with($this->jwksArraySample);

        $this->cacheDecoratorMock->expects($this->once())->method('set')
            ->with('jwks-json', $this->anything(), 'openid.signed-jwks', 'uri', $this->isString());

        $this->sut()->fromSignedJwksUri('uri', ['keys' => []]);
    }


    public function testSignedJwksUriTakesExpClaimIntoAccountForCaching(): void
    {
        $this->httpClientDecoratorMock->expects($this->once())->method('request')
            ->with(HttpMethodsEnum::GET, 'uri')
            ->willReturn($this->responseMock);

        $this->httpClientDecoratorMock->expects($this->once())->method('readResponseBodyAsString')
            ->willReturn('token');

        $expirationTime = time() + 60;
        $this->signedJwksMock->expects($this->once())->method('verifyWithKeySet');
        $this->signedJwksMock->method('jsonSerialize')->willReturn($this->jwksArraySample);
        $this->signedJwksMock->expects($this->once())->method('getExpirationTime')
            ->willReturn($expirationTime);

        $this->signedJwksFactoryMock->expects($this->once())->method('fromToken')
            ->with('token')
            ->willReturn($this->signedJwksMock);

        $this->jsonHelperMock->expects($this->once())->method('encode')
            ->with($this->jwksArraySample)
            ->willReturn('jwks-json');

        $this->jwksDecoratorFactoryMock->expects($this->once())->method('fromKeySetData')
            ->with($this->jwksArraySample);

        $this->maxCacheDurationDecoratorMock->expects($this->once())
            ->method('lowestInSecondsComparedToExpirationTime')
            ->with($expirationTime)
            ->willReturn(60);

        $this->cacheDecoratorMock->expects($this->once())->method('set')
            ->with('jwks-json', 60, 'openid.signed-jwks', 'uri', $this->isString());

        $this->sut()->fromSignedJwksUri('uri', ['keys' => []]);
    }


    public function testSignedJwksUriReturnsNullOnHttpError(): void
    {
        $this->httpClientDecoratorMock->expects($this->once())->method('request')
            ->with(HttpMethodsEnum::GET, 'uri')
            ->willThrowException(new HttpException('Error'));

        $this->loggerMock->expects($this->atLeastOnce())->method('error')
            ->with($this->stringContains('URI'));

        $this->sut()->fromSignedJwksUri('uri', ['keys' => []]);
    }


    public function testSignedJwksUriLogsErrorOnCacheSetError(): void
    {
        $this->httpClientDecoratorMock->expects($this->once())->method('request')
            ->with(HttpMethodsEnum::GET, 'uri')
            ->willReturn($this->responseMock);

        $this->httpClientDecoratorMock->expects($this->once())->method('readResponseBodyAsString')
            ->willReturn('token');

        $this->signedJwksMock->method('jsonSerialize')->willReturn($this->jwksArraySample);

        $this->signedJwksFactoryMock->expects($this->once())->method('fromToken')
            ->with('token')
            ->willReturn($this->signedJwksMock);

        $this->jsonHelperMock->expects($this->once())->method('encode')
            ->with($this->jwksArraySample)
            ->willReturn('jwks-json');

        $this->jwksDecoratorFactoryMock->expects($this->once())->method('fromKeySetData')
            ->with($this->jwksArraySample);

        $this->cacheDecoratorMock->expects($this->once())->method('set')
            ->with('jwks-json', $this->anything(), 'openid.signed-jwks', 'uri', $this->isString())
            ->willThrowException(new \Exception('Error'));

        $this->loggerMock->expects($this->atLeastOnce())->method('error')
            ->with($this->stringContains('cache'));

        $this->sut()->fromSignedJwksUri('uri', ['keys' => []]);
    }


    public function testCanGetFromCacheOrSignedJwksUri(): void
    {
        $this->cacheDecoratorMock->expects($this->once())->method('get')
            ->with(null, 'openid.signed-jwks', 'uri', hash('sha256', '[{"kty":["RSA"],"kid":["a"]}]'))
            ->willReturn(null);

        $this->httpClientDecoratorMock->expects($this->once())->method('request')
            ->with(HttpMethodsEnum::GET, 'uri')
            ->willReturn($this->responseMock);

        $this->httpClientDecoratorMock->expects($this->once())->method('readResponseBodyAsString')
            ->willReturn('token');

        $this->signedJwksMock->method('jsonSerialize')->willReturn($this->jwksArraySample);

        $this->signedJwksFactoryMock->expects($this->once())->method('fromToken')
            ->with('token')
            ->willReturn($this->signedJwksMock);

        $this->jsonHelperMock->expects($this->once())->method('encode')
            ->with($this->jwksArraySample)
            ->willReturn('jwks-json');

        $this->jwksDecoratorFactoryMock->expects($this->once())->method('fromKeySetData')
            ->with($this->jwksArraySample);

        $this->cacheDecoratorMock->expects($this->once())->method('set')
            ->with('jwks-json', $this->anything(), 'openid.signed-jwks', 'uri', $this->isString());

        $this->sut()->fromCacheOrSignedJwksUri('uri', ['keys' => [['kty' => 'RSA', 'kid' => 'a']], 'other' => 1]);
    }


    /**
     * What was cached for a URI was verified with certain keys, or not at all, and is not to be taken for more.
     */
    public function testUsesACachedSignedJwksWithTheKeysItWasVerifiedWithOnly(): void
    {
        $entries = [];
        $cache = $this->createStub(CacheInterface::class);
        $cache->method('get')->willReturnCallback(
            static function (string $key) use (&$entries): mixed {
                return $entries[$key] ?? null;
            },
        );
        $cache->method('set')->willReturnCallback(
            static function (string $key, mixed $value) use (&$entries): bool {
                $entries[$key] = $value;
                return true;
            },
        );
        $this->jsonHelperMock->method('encode')->willReturn('jwks-json');
        $this->jsonHelperMock->method('decode')->willReturn($this->jwksArraySample);
        $this->claimFactoryMock->method('buildJwks')->willReturn($this->jwksClaimMock);
        $this->jwksClaimMock->method('getValue')->willReturn($this->jwksArraySample);
        $this->jwksDecoratorFactoryMock->method('fromKeySetData')->willReturn($this->createStub(JwksDecorator::class));
        $this->httpClientDecoratorMock->method('request')->willReturn($this->responseMock);
        $this->httpClientDecoratorMock->method('readResponseBodyAsString')->willReturn('body');
        $this->signedJwksMock->method('jsonSerialize')->willReturn($this->jwksArraySample);

        // Once for each key set, and not for the JWKS nobody signed.
        $this->signedJwksFactoryMock->expects($this->exactly(2))->method('fromToken')
            ->willReturn($this->signedJwksMock);
        $this->signedJwksMock->expects($this->exactly(2))->method('verifyWithKeySet');

        $sut = $this->sut(cacheDecorator: new CacheDecorator($cache));
        $sut->fromCacheOrJwksUri('uri');
        $sut->fromCacheOrSignedJwksUri('uri', ['keys' => [['kty' => 'RSA', 'n' => 'first', 'e' => 'AQAB']]]);
        // The same key set, with the members in another order.
        $sut->fromCacheOrSignedJwksUri('uri', ['keys' => [['n' => 'first', 'e' => 'AQAB', 'kty' => 'RSA']]]);
        // And with a member which is not used to verify a signature.
        $sut->fromCacheOrSignedJwksUri('uri', [
            'keys' => [['kty' => 'RSA', 'n' => 'first', 'e' => 'AQAB', 'extension' => ['a' => INF]]],
        ]);
        $sut->fromCacheOrSignedJwksUri('uri', ['keys' => [['kty' => 'RSA', 'n' => 'second', 'e' => 'AQAB']]]);

        $this->assertCount(3, $entries);
    }


    /**
     * @return \Iterator<string, array{array<string,mixed>}>
     */
    public static function federationJwksWithoutACacheKeyProvider(): \Iterator
    {
        yield 'a member of a key which is null' => [['keys' => [['kty' => 'RSA', 'use' => null]]]];
        yield 'a key of another type' => [['keys' => [['kty' => 'AKP', 'alg' => 'ML-DSA-44', 'pub' => 'key']]]];
        yield 'a key without a type' => [['keys' => [['kid' => 'a']]]];
        yield 'a member of a key which is not a string' => [['keys' => [['kty' => 'RSA', 'kid' => 1]]]];
        yield 'a member of a key which is an object' => [['keys' => [['kty' => 'RSA', 'use' => ['a' => 'sig']]]]];
        yield 'a list for a string' => [['keys' => [['kty' => 'RSA', 'use' => ['sig']]]]];
        yield 'an object for a list' => [['keys' => [['kty' => 'RSA', 'key_ops' => ['a' => 'verify']]]]];
        yield 'a string for a list' => [['keys' => [['kty' => 'RSA', 'key_ops' => 'verify']]]];
        yield 'a member of a key which is not of strings only' => [['keys' => [['kty' => 'RSA', 'key_ops' => [1]]]]];
        yield 'a member of a key which is not UTF-8' => [['keys' => [['kty' => 'RSA', 'kid' => "\xff"]]]];
        yield 'keys with an index left out, as array_filter() leaves them' => [['keys' => [1 => ['kty' => 'RSA']]]];
        yield 'a key which is not an object' => [['keys' => ['RSA']]];
        yield 'keys which are not in an array' => [['keys' => new \ArrayObject([['kty' => 'RSA']])]];
        yield 'no keys' => [[]];
    }


    public function testTheCacheKeyIsTheSameForTheSameKeySetWrittenAnotherWay(): void
    {
        $cacheKeys = [];
        $this->cacheDecoratorMock->method('get')->willReturnCallback(
            static function (mixed $default, string ...$keyElements) use (&$cacheKeys): null {
                $cacheKeys[] = $keyElements;

                return null;
            },
        );
        $this->httpClientDecoratorMock->method('request')->willThrowException(new HttpException('error'));

        $operation = 'verify';
        $sut = $this->sut();
        $sut->fromCacheOrSignedJwksUri('uri', ['keys' => [
            ['kty' => 'RSA', 'key_ops' => ['sign', 'verify']],
            ['kty' => 'EC', 'key_ops' => ['verify']],
        ]]);
        // A PHP reference, and the operations in another order.
        $sut->fromCacheOrSignedJwksUri('uri', ['keys' => [
            ['kty' => 'RSA', 'key_ops' => [&$operation, 'sign']],
            ['kty' => 'EC', 'key_ops' => [&$operation]],
        ]]);

        $this->assertCount(2, $cacheKeys);
        $this->assertSame($cacheKeys[0], $cacheKeys[1]);
    }


    public function testReportsNothingAboutACacheThereIsNot(): void
    {
        $this->httpClientDecoratorMock->method('request')->willReturn($this->responseMock);
        $this->httpClientDecoratorMock->method('readResponseBodyAsString')->willReturn('token');
        $this->signedJwksMock->method('jsonSerialize')->willReturn($this->jwksArraySample);
        $this->signedJwksFactoryMock->method('fromToken')->willReturn($this->signedJwksMock);
        $this->loggerMock->expects($this->never())->method('error');
        $sut = new JwksFetcher(
            $this->httpClientDecoratorMock,
            $this->jwksDecoratorFactoryMock,
            $this->signedJwksFactoryMock,
            $this->maxCacheDurationDecoratorMock,
            $this->helpersMock,
            $this->claimFactoryMock,
            null,
            $this->loggerMock,
        );

        // Not a list, so there is no cache key for it.
        $this->assertInstanceOf(
            JwksDecorator::class,
            $sut->fromCacheOrSignedJwksUri('uri', ['keys' => [1 => ['kty' => 'RSA']]]),
        );
    }


    /**
     * @param array<string,mixed> $federationJwks
     */
    #[DataProvider('federationJwksWithoutACacheKeyProvider')]
    public function testFetchesASignedJwksIfThereIsNoCacheKeyForIt(array $federationJwks): void
    {
        $this->cacheDecoratorMock->expects($this->never())->method('get');
        $this->cacheDecoratorMock->expects($this->never())->method('set');
        $this->httpClientDecoratorMock->expects($this->once())->method('request')->willReturn($this->responseMock);
        $this->httpClientDecoratorMock->method('readResponseBodyAsString')->willReturn('token');
        $this->jsonHelperMock->method('encode')->willReturn('jwks-json');
        $this->signedJwksMock->method('jsonSerialize')->willReturn($this->jwksArraySample);
        $this->signedJwksMock->expects($this->once())->method('verifyWithKeySet');
        $this->signedJwksFactoryMock->method('fromToken')->willReturn($this->signedJwksMock);
        $jwksDecorator = $this->createStub(JwksDecorator::class);
        $this->jwksDecoratorFactoryMock->method('fromKeySetData')->willReturn($jwksDecorator);

        $this->assertSame($jwksDecorator, $this->sut()->fromCacheOrSignedJwksUri('uri', $federationJwks));
    }
}
