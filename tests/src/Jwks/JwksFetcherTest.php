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
use SimpleSAML\OpenID\Exceptions\JwsException;
use SimpleSAML\OpenID\Factories\ClaimFactory;
use SimpleSAML\OpenID\Helpers;
use SimpleSAML\OpenID\Jwks\Factories\JwksDecoratorFactory;
use SimpleSAML\OpenID\Jwks\Factories\SignedJwksFactory;
use SimpleSAML\OpenID\Jwks\JwksDecorator;
use SimpleSAML\OpenID\Jwks\JwksFetcher;
use SimpleSAML\OpenID\Jwks\SignedJwks;
use SimpleSAML\OpenID\Utils\ValueFormatter;
use SimpleSAML\OpenID\ValueAbstracts\JwksClaim;

#[CoversClass(JwksFetcher::class)]
#[UsesClass(CacheDecorator::class)]
#[UsesClass(ValueFormatter::class)]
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

        $this->jwksDecoratorFactoryMock->expects($this->once())->method('fromKeySetData')
            ->with($this->jwksArraySample);

        $this->cacheDecoratorMock->expects($this->once())->method('set')
            ->with('token', $this->anything(), 'openid.signed-jwks', 'uri');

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

        $this->jwksDecoratorFactoryMock->expects($this->once())->method('fromKeySetData')
            ->with($this->jwksArraySample);

        $this->maxCacheDurationDecoratorMock->expects($this->once())
            ->method('lowestInSecondsComparedToExpirationTime')
            ->with($expirationTime)
            ->willReturn(60);

        $this->cacheDecoratorMock->expects($this->once())->method('set')
            ->with('token', 60, 'openid.signed-jwks', 'uri');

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

        $this->jwksDecoratorFactoryMock->expects($this->once())->method('fromKeySetData')
            ->with($this->jwksArraySample);

        $this->cacheDecoratorMock->expects($this->once())->method('set')
            ->with('token', $this->anything(), 'openid.signed-jwks', 'uri')
            ->willThrowException(new \Exception('Error'));

        $this->loggerMock->expects($this->atLeastOnce())->method('error')
            ->with($this->stringContains('cache'));

        $this->sut()->fromSignedJwksUri('uri', ['keys' => []]);
    }


    public function testCanGetFromCacheOrSignedJwksUri(): void
    {
        $this->cacheDecoratorMock->expects($this->once())->method('get')
            ->with(null, 'openid.signed-jwks', 'uri')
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

        $this->jwksDecoratorFactoryMock->expects($this->once())->method('fromKeySetData')
            ->with($this->jwksArraySample);

        $this->cacheDecoratorMock->expects($this->once())->method('set')
            ->with('token', $this->anything(), 'openid.signed-jwks', 'uri');

        $this->sut()->fromCacheOrSignedJwksUri('uri', ['keys' => []]);
    }


    /**
     * What is in the cache was verified before, with the keys and the algorithms of that time. Now others may count.
     */
    public function testVerifiesASignedJwksFromTheCacheEachTime(): void
    {
        $federationJwks = ['keys' => [['kty' => 'RSA', 'kid' => 'a']]];
        $this->cacheDecoratorMock->expects($this->once())->method('get')
            ->with(null, 'openid.signed-jwks', 'uri')
            ->willReturn('token');
        $this->signedJwksFactoryMock->expects($this->once())->method('fromToken')->with('token')
            ->willReturn($this->signedJwksMock);
        $this->signedJwksMock->expects($this->once())->method('verifyWithKeySet')->with($federationJwks);
        $this->signedJwksMock->method('jsonSerialize')->willReturn($this->jwksArraySample);
        $jwksDecorator = $this->createStub(JwksDecorator::class);
        $this->jwksDecoratorFactoryMock->expects($this->once())->method('fromKeySetData')
            ->with($this->jwksArraySample)
            ->willReturn($jwksDecorator);
        $this->httpClientDecoratorMock->expects($this->never())->method('request');

        $this->assertSame($jwksDecorator, $this->sut()->fromCacheOrSignedJwksUri('uri', $federationJwks));
    }


    public function testFetchesASignedJwksIfTheOneInTheCacheDoesNotVerify(): void
    {
        $this->cacheDecoratorMock->method('get')->willReturn('cached');
        $cachedSignedJwksMock = $this->createMock(SignedJwks::class);
        $cachedSignedJwksMock->expects($this->once())->method('verifyWithKeySet')
            ->willThrowException(new JwsException('Could not verify JWS signature.'));
        $this->signedJwksFactoryMock->expects($this->exactly(2))->method('fromToken')
            ->willReturnMap([['cached', $cachedSignedJwksMock], ['token', $this->signedJwksMock]]);
        $this->signedJwksMock->expects($this->once())->method('verifyWithKeySet');
        $this->signedJwksMock->method('jsonSerialize')->willReturn($this->jwksArraySample);
        $this->httpClientDecoratorMock->expects($this->once())->method('request')->willReturn($this->responseMock);
        $this->httpClientDecoratorMock->method('readResponseBodyAsString')->willReturn('token');
        $this->cacheDecoratorMock->expects($this->once())->method('set')
            ->with('token', $this->anything(), 'openid.signed-jwks', 'uri');
        $this->loggerMock->expects($this->once())->method('warning')
            ->with($this->stringContains('Not using the Signed JWKS from cache'));

        $this->assertInstanceOf(
            JwksDecorator::class,
            $this->sut()->fromCacheOrSignedJwksUri('uri', ['keys' => []]),
        );
    }


    #[DataProvider('unusableSignedJwksInTheCacheProvider')]
    public function testFetchesASignedJwksIfThereIsNoUsableOneInTheCache(mixed $cached): void
    {
        if ($cached instanceof \Throwable) {
            $this->cacheDecoratorMock->method('get')->willThrowException($cached);
        } else {
            $this->cacheDecoratorMock->method('get')->willReturn($cached);
        }

        $signedJwks = $this->createStub(SignedJwks::class);
        $signedJwks->method('jsonSerialize')->willReturn($this->jwksArraySample);
        $this->signedJwksFactoryMock->method('fromToken')->willReturnCallback(
            static fn(string $token): SignedJwks => $token === 'token' ?
            $signedJwks :
            throw new JwsException('Unable to parse token.'),
        );
        $this->httpClientDecoratorMock->expects($this->once())->method('request')->willReturn($this->responseMock);
        $this->httpClientDecoratorMock->method('readResponseBodyAsString')->willReturn('token');
        $this->jwksDecoratorFactoryMock->expects($this->once())->method('fromKeySetData')
            ->with($this->jwksArraySample);

        $this->assertInstanceOf(
            JwksDecorator::class,
            $this->sut()->fromCacheOrSignedJwksUri('uri', ['keys' => []]),
        );
    }


    /**
     * @return \Iterator<string,array{mixed}>
     */
    public static function unusableSignedJwksInTheCacheProvider(): \Iterator
    {
        yield 'nothing' => [null];
        yield 'a number' => [123];
        yield 'a key set as an array' => [['keys' => [['kty' => 'RSA']]]];
        yield 'a key set nobody signed' => ['{"keys":[{"kty":"RSA"}]}'];
        yield 'a cache which does not answer' => [new \RuntimeException('The cache is down.')];
    }


    public function testTakesNoSignedJwksWhichDoesNotVerifyFromAnywhere(): void
    {
        $this->cacheDecoratorMock->method('get')->willReturn('cached');
        $this->signedJwksFactoryMock->method('fromToken')->willReturn($this->signedJwksMock);
        $this->signedJwksMock->expects($this->exactly(2))->method('verifyWithKeySet')
            ->willThrowException(new JwsException('Could not verify JWS signature.'));
        $this->httpClientDecoratorMock->method('request')->willReturn($this->responseMock);
        $this->httpClientDecoratorMock->method('readResponseBodyAsString')->willReturn('token');
        $this->jwksDecoratorFactoryMock->expects($this->never())->method('fromKeySetData');
        $this->cacheDecoratorMock->expects($this->never())->method('set');

        $this->expectException(JwsException::class);

        $this->sut()->fromCacheOrSignedJwksUri('uri', ['keys' => []]);
    }


    /**
     * One which nobody signed can be from the same URI.
     */
    public function testKeepsASignedJwksApartFromOneWhichIsNot(): void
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
        $this->jsonHelperMock->method('decode')->willReturn($this->jwksArraySample);
        $this->claimFactoryMock->method('buildJwks')->willReturn($this->jwksClaimMock);
        $this->jwksClaimMock->method('getValue')->willReturn($this->jwksArraySample);
        $this->jwksDecoratorFactoryMock->method('fromKeySetData')->willReturn($this->createStub(JwksDecorator::class));
        $this->httpClientDecoratorMock->method('request')->willReturn($this->responseMock);
        $this->httpClientDecoratorMock->method('readResponseBodyAsString')->willReturn('jwks-json', 'the-token');
        $this->signedJwksMock->method('jsonSerialize')->willReturn($this->jwksArraySample);

        // What is fetched is as long as the party it is fetched from wants it to be.
        $refuseDocuments = function (string $message, array $context): void {
            $this->assertStringNotContainsString('the-token', $message . json_encode($context));
            $this->assertStringNotContainsString('jwks-json', $message . json_encode($context));
            $this->assertArrayNotHasKey('jwks', $context);
        };
        $this->loggerMock->method('debug')->willReturnCallback($refuseDocuments);
        $this->loggerMock->expects($this->atLeastOnce())->method('info')->willReturnCallback($refuseDocuments);

        $this->signedJwksFactoryMock->expects($this->once())->method('fromToken')->with('the-token')
            ->willReturn($this->signedJwksMock);

        $sut = $this->sut(cacheDecorator: new CacheDecorator($cache));
        $sut->fromCacheOrJwksUri('uri');
        $sut->fromCacheOrSignedJwksUri('uri', ['keys' => []]);

        $this->assertSame(['jwks-json', 'the-token'], array_values($entries));
    }


    public function testFindsNoSignedJwksAsOneWhichIsNot(): void
    {
        $this->cacheDecoratorMock->expects($this->once())->method('get')->with(null, 'openid.jwks', 'uri')
            ->willReturn(null);
        $this->signedJwksFactoryMock->expects($this->never())->method('fromToken');

        $this->assertNotInstanceOf(JwksDecorator::class, $this->sut()->fromCache('uri'));
    }


    /**
     * While an entity changes its keys, some still have its old ones, and what was signed with these is still good.
     */
    public function testKeepsWhatWasSignedForOtherKeysInTheCache(): void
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
        $this->jsonHelperMock->method('encode')
            ->willReturnCallback(static fn(mixed $value): string => (string)json_encode($value));
        $this->httpClientDecoratorMock->expects($this->exactly(2))->method('request')
            ->willReturn($this->responseMock);
        $this->httpClientDecoratorMock->method('readResponseBodyAsString')->willReturn('old-token', 'new-token');
        $signedJwks = $this->createStub(SignedJwks::class);
        $signedJwks->method('jsonSerialize')->willReturn($this->jwksArraySample);
        $parsed = [];
        $this->signedJwksFactoryMock->method('fromToken')->willReturnCallback(
            static function (string $token) use (&$parsed, $signedJwks): SignedJwks {
                $parsed[] = $token;
                return $signedJwks;
            },
        );
        $oldKeys = ['keys' => [['kty' => 'RSA', 'kid' => 'old']]];
        $newKeys = ['keys' => [['kid' => 'new', 'n' => 'a'], ['kid' => 'another', 'n' => 'b']]];

        $sut = $this->sut(cacheDecorator: new CacheDecorator($cache));
        $sut->fromCacheOrSignedJwksUri('uri', $oldKeys);
        $sut->fromCacheOrSignedJwksUri('uri', $newKeys);
        $sut->fromCacheOrSignedJwksUri('uri', $oldKeys);
        $sut->fromCacheOrSignedJwksUri('uri', $newKeys);

        $this->assertSame(['old-token', 'new-token', 'old-token', 'new-token'], $parsed);

        // The same keys, written in another way.
        $sut->fromCacheOrSignedJwksUri('uri', ['keys' => array_reverse($newKeys['keys'])]);
        $sut->fromCacheOrSignedJwksUri('uri', ['keys' => array_map(array_reverse(...), $newKeys['keys'])]);
        $sut->fromCacheOrSignedJwksUri('uri', [...$newKeys, 'other' => INF]);

        $this->assertSame(['new-token', 'new-token', 'new-token'], array_slice($parsed, 4));
    }


    public function testDoesNotCacheASignedJwksWhichCanNotBeUsed(): void
    {
        $this->httpClientDecoratorMock->method('request')->willReturn($this->responseMock);
        $this->httpClientDecoratorMock->method('readResponseBodyAsString')->willReturn('token');
        $this->signedJwksFactoryMock->method('fromToken')->willReturn($this->signedJwksMock);
        $this->signedJwksMock->method('jsonSerialize')->willReturn(['keys' => [['kid' => 'no-kty']]]);
        $this->jwksDecoratorFactoryMock->method('fromKeySetData')
            ->willThrowException(new \InvalidArgumentException('The parameter "kty" is mandatory.'));
        $this->cacheDecoratorMock->expects($this->never())->method('set');

        $this->expectException(\InvalidArgumentException::class);

        $this->sut()->fromSignedJwksUri('uri', ['keys' => []]);
    }


    public function testReportsNothingAboutACacheThereIsNot(): void
    {
        $this->httpClientDecoratorMock->method('request')->willReturn($this->responseMock);
        $this->httpClientDecoratorMock->method('readResponseBodyAsString')->willReturn('token');
        $this->signedJwksFactoryMock->method('fromToken')->willReturn($this->signedJwksMock);
        $this->signedJwksMock->method('jsonSerialize')->willReturn($this->jwksArraySample);
        $refuseCache = function (string $message): void {
            $this->assertStringNotContainsStringIgnoringCase('cache', $message);
        };
        $this->loggerMock->expects($this->atLeastOnce())->method('debug')->willReturnCallback($refuseCache);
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

        $this->assertInstanceOf(
            JwksDecorator::class,
            $sut->fromCacheOrSignedJwksUri('uri', ['keys' => []]),
        );
    }
}
