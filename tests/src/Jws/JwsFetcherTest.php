<?php

declare(strict_types=1);

namespace SimpleSAML\Test\OpenID\Jws;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\StreamInterface;
use Psr\Log\LoggerInterface;
use SimpleSAML\OpenID\Codebooks\HttpMethodsEnum;
use SimpleSAML\OpenID\Decorators\DateIntervalDecorator;
use SimpleSAML\OpenID\Exceptions\FetchException;
use SimpleSAML\OpenID\Helpers;
use SimpleSAML\OpenID\Jws\AbstractJwsFetcher;
use SimpleSAML\OpenID\Jws\Factories\ParsedJwsFactory;
use SimpleSAML\OpenID\Jws\JwsFetcher;
use SimpleSAML\OpenID\Jws\ParsedJws;
use SimpleSAML\OpenID\Utils\ArtifactFetcher;
use SimpleSAML\OpenID\Utils\ValueFormatter;

#[CoversClass(JwsFetcher::class)]
#[CoversClass(AbstractJwsFetcher::class)]
#[UsesClass(ValueFormatter::class)]
final class JwsFetcherTest extends TestCase
{
    protected MockObject $parsedJwsFactoryMock;

    protected MockObject $artifactFetcherMock;

    protected MockObject $maxCacheDurationMock;

    /**
     * @var \PHPUnit\Framework\MockObject\Stub&\SimpleSAML\OpenID\Helpers
     */
    protected \PHPUnit\Framework\MockObject\Stub $helpersMock;

    protected MockObject $loggerMock;

    protected MockObject $responseMock;

    protected MockObject $parsedJwsMock;


    protected function setUp(): void
    {
        $this->parsedJwsFactoryMock = $this->createMock(ParsedJwsFactory::class);
        $this->artifactFetcherMock = $this->createMock(ArtifactFetcher::class);
        $this->maxCacheDurationMock = $this->createMock(DateIntervalDecorator::class);
        $this->helpersMock = $this->createStub(Helpers::class);
        $this->loggerMock = $this->createMock(LoggerInterface::class);

        $this->responseMock = $this->createMock(ResponseInterface::class);
        $this->responseMock->method('getBody')->willReturn($this->createStub(StreamInterface::class));
        $this->artifactFetcherMock->method('fromNetwork')->willReturn($this->responseMock);

        $this->parsedJwsMock = $this->createMock(ParsedJws::class);
    }


    protected function sut(
        ?ParsedJwsFactory $parsedJwsFactory = null,
        ?ArtifactFetcher $artifactFetcher = null,
        ?DateIntervalDecorator $maxCacheDuration = null,
        ?Helpers $helpers = null,
        ?LoggerInterface $logger = null,
    ): JwsFetcher {
        $parsedJwsFactory ??= $this->parsedJwsFactoryMock;
        $artifactFetcher ??= $this->artifactFetcherMock;
        $maxCacheDuration ??= $this->maxCacheDurationMock;
        $helpers ??= $this->helpersMock;
        $logger ??= $this->loggerMock;

        return new JwsFetcher(
            $parsedJwsFactory,
            $artifactFetcher,
            $maxCacheDuration,
            $helpers,
            $logger,
        );
    }


    public function testCanCreateInstance(): void
    {
        $this->assertInstanceOf(JwsFetcher::class, $this->sut());
    }


    public function testCanFetchFromCache(): void
    {
        $this->artifactFetcherMock->expects($this->once())->method('fromCacheAsString')
            ->with('uri')
            ->willReturn('token');

        $this->parsedJwsFactoryMock->expects($this->once())->method('fromToken')
            ->with('token');

        $this->assertInstanceOf(ParsedJws::class, $this->sut()->fromCache('uri'));
    }


    public function testReadsFromTheCacheWithTheAdditionalKeyElements(): void
    {
        $this->artifactFetcherMock->expects($this->exactly(2))->method('fromCacheAsString')
            ->with('uri', 'first', 'second')
            ->willReturn('token');
        $this->artifactFetcherMock->expects($this->never())->method('fromNetwork');

        $this->assertInstanceOf(ParsedJws::class, $this->sut()->fromCache('uri', 'first', 'second'));
        $this->assertInstanceOf(ParsedJws::class, $this->sut()->fromCacheOrNetwork('uri', null, 'first', 'second'));
    }


    public function testCachesWhatItDoesNotFindUnderTheAdditionalKeyElements(): void
    {
        $this->responseMock->method('getStatusCode')->willReturn(200);
        $this->artifactFetcherMock->method('fromNetwork')->willReturn($this->responseMock);
        $this->artifactFetcherMock->method('readResponseBodyAsString')->willReturn('token');
        $this->artifactFetcherMock->expects($this->once())->method('cacheIt')
            ->with('token', $this->anything(), 'uri', 'first');

        $this->sut()->fromCacheOrNetwork('uri', null, 'first');
    }


    public function testCanFetchFromCacheOrNetwork(): void
    {
        $this->artifactFetcherMock->expects($this->once())->method('fromCacheAsString')
            ->with('uri')
            ->willReturn(null);

        $this->responseMock->method('getStatusCode')->willReturn(200);

        $this->artifactFetcherMock->expects($this->once())->method('fromNetwork')
            ->with('uri')
            ->willReturn($this->responseMock);

        $this->assertInstanceOf(
            ParsedJws::class,
            $this->sut()->fromCacheOrNetwork('uri'),
        );
    }


    public function testFetchFromNetworkThrowsForInvalidResponseStatusCode(): void
    {
        $this->artifactFetcherMock->expects($this->once())->method('fromNetwork')
            ->with("https://example.org/a\nb");

        $this->responseMock->method('getStatusCode')->willReturn(500);

        $this->expectException(FetchException::class);
        $this->expectExceptionMessage('500');

        // The URI on one line, since another party can have chosen it.
        $this->loggerMock->expects($this->once())->method('error')
            ->with($this->logicalAnd(
                $this->stringContains('500'),
                $this->stringEndsWith('URI "https://example.org/a\nb"'),
            ));

        $this->sut()->fromNetwork("https://example.org/a\nb");
    }


    public function testChecksForExpectedContentTypeHttpHeader(): void
    {
        $sut = new class (
            $this->parsedJwsFactoryMock,
            $this->artifactFetcherMock,
            $this->maxCacheDurationMock,
            $this->helpersMock,
            $this->loggerMock,
        ) extends JwsFetcher {
            public function getExpectedContentTypeHttpHeader(): string
            {
                return 'application/jwt';
            }
        };

        $this->responseMock->method('getStatusCode')->willReturn(200);

        $this->expectException(FetchException::class);
        $this->expectExceptionMessage('application/jwt');

        $sut->fromNetwork('uri');
    }


    /**
     * @return \Iterator<string, array{string}>
     */
    public static function acceptableContentTypeProvider(): \Iterator
    {
        yield 'exact' => ['application/jwt'];
        // RFC 9110 defines type and subtype as case-insensitive.
        yield 'different case' => ['Application/JWT'];
        yield 'with a parameter' => ['application/jwt; charset=UTF-8'];
        yield 'with surrounding whitespace' => [' application/jwt '];
    }


    #[DataProvider('acceptableContentTypeProvider')]
    public function testAcceptsExpectedContentTypeHttpHeader(string $contentType): void
    {
        $this->responseMock->method('getStatusCode')->willReturn(200);
        $this->responseMock->method('getHeaderLine')->willReturn($contentType);
        $this->parsedJwsFactoryMock->method('fromToken')->willReturn($this->parsedJwsMock);

        $this->assertSame($this->parsedJwsMock, $this->sutExpectingJwtContentType()->fromNetwork('uri'));
    }


    /**
     * @return \Iterator<string, array{string}>
     */
    public static function unacceptableContentTypeProvider(): \Iterator
    {
        yield 'empty' => [''];
        yield 'unrelated' => ['application/json'];
        // Matching on a substring would let a lookalike through.
        yield 'lookalike suffix' => ['application/jwtfoo'];
        yield 'lookalike prefix' => ['xapplication/jwt'];
    }


    #[DataProvider('unacceptableContentTypeProvider')]
    public function testRejectsUnexpectedContentTypeHttpHeader(string $contentType): void
    {
        $this->responseMock->method('getStatusCode')->willReturn(200);
        $this->responseMock->method('getHeaderLine')->willReturn($contentType);

        $this->expectException(FetchException::class);
        $this->expectExceptionMessage('application/jwt. URI "https://example.org/a\nb"');

        $this->sutExpectingJwtContentType()->fromNetwork("https://example.org/a\nb");
    }


    protected function sutExpectingJwtContentType(): JwsFetcher
    {
        return new class (
            $this->parsedJwsFactoryMock,
            $this->artifactFetcherMock,
            $this->maxCacheDurationMock,
            $this->helpersMock,
            $this->loggerMock,
        ) extends JwsFetcher {
            public function getExpectedContentTypeHttpHeader(): string
            {
                return 'application/jwt';
            }
        };
    }


    /**
     * The party it is fetched from decides how long it is. ArtifactFetcher logs it if it is told to.
     */
    public function testDoesNotLogWhatItFetches(): void
    {
        $this->responseMock->method('getStatusCode')->willReturn(200);
        $this->artifactFetcherMock->method('readResponseBodyAsString')->willReturn('the-token');
        $this->artifactFetcherMock->expects($this->once())->method('cacheIt')
            ->with('the-token', $this->anything(), 'uri', 'element');
        $this->loggerMock->expects($this->atLeastOnce())->method('debug')->willReturnCallback(
            function (string $message, array $context): void {
                $this->assertStringNotContainsString('the-token', $message . json_encode($context));
            },
        );

        $this->sut()->fromNetwork('uri', HttpMethodsEnum::GET, [], true, 'element');
    }


    public function testWillUseJwsExpirationTimeWhenConsideringTtlForCaching(): void
    {
        $expirationTime = time() + 60;
        $this->responseMock->method('getStatusCode')->willReturn(200);

        $this->parsedJwsMock->expects($this->once())->method('getExpirationTime')
            ->willReturn($expirationTime);

        $this->parsedJwsFactoryMock->expects($this->once())->method('fromToken')
            ->willReturn($this->parsedJwsMock);

        $this->maxCacheDurationMock->expects($this->once())->method('lowestInSecondsComparedToExpirationTime')
            ->with($expirationTime)
        ->willReturn(60);

        $this->artifactFetcherMock->expects($this->once())->method('cacheIt')
            ->with($this->isType('string'), 60, 'uri');


        $this->sut()->fromNetwork('uri');
    }
}
