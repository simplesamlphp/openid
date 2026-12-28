<?php

declare(strict_types=1);

namespace SimpleSAML\Test\OpenID\Federation;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Log\LoggerInterface;
use SimpleSAML\OpenID\Codebooks\ContentTypesEnum;
use SimpleSAML\OpenID\Codebooks\HttpMethodsEnum;
use SimpleSAML\OpenID\Codebooks\WellKnownEnum;
use SimpleSAML\OpenID\Decorators\DateIntervalDecorator;
use SimpleSAML\OpenID\Exceptions\EntityStatementException;
use SimpleSAML\OpenID\Federation\EntityStatement;
use SimpleSAML\OpenID\Federation\EntityStatementFetcher;
use SimpleSAML\OpenID\Federation\Factories\EntityStatementFactory;
use SimpleSAML\OpenID\Helpers;
use SimpleSAML\OpenID\Jws\AbstractJwsFetcher;
use SimpleSAML\OpenID\Jws\JwsFetcher;
use SimpleSAML\OpenID\Utils\ArtifactFetcher;
use SimpleSAML\OpenID\Utils\ValueFormatter;

#[CoversClass(EntityStatementFetcher::class)]
#[UsesClass(AbstractJwsFetcher::class)]
#[UsesClass(JwsFetcher::class)]
#[UsesClass(WellKnownEnum::class)]
#[UsesClass(ValueFormatter::class)]
final class EntityStatementFetcherTest extends TestCase
{
    protected MockObject $entityStatementFactoryMock;

    protected MockObject $artifactFetcherMock;

    /**
     * @var \PHPUnit\Framework\MockObject\Stub&\SimpleSAML\OpenID\Decorators\DateIntervalDecorator
     */
    protected \PHPUnit\Framework\MockObject\Stub $maxCacheDurationMock;

    /**
     * @var \PHPUnit\Framework\MockObject\Stub&\SimpleSAML\OpenID\Helpers
     */
    protected \PHPUnit\Framework\MockObject\Stub $helpersMock;

    /**
     * @var \PHPUnit\Framework\MockObject\Stub&\Psr\Log\LoggerInterface
     */
    protected \PHPUnit\Framework\MockObject\Stub $loggerMock;

    protected MockObject $responseMock;

    protected MockObject $entityStatementMock;


    protected function setUp(): void
    {
        $this->entityStatementFactoryMock = $this->createMock(EntityStatementFactory::class);
        $this->artifactFetcherMock = $this->createMock(ArtifactFetcher::class);
        $this->maxCacheDurationMock = $this->createStub(DateIntervalDecorator::class);
        $this->helpersMock = $this->createStub(Helpers::class);
        $this->loggerMock = $this->createStub(LoggerInterface::class);

        $this->responseMock = $this->createMock(ResponseInterface::class);
        $this->artifactFetcherMock->method('fromNetwork')->willReturn($this->responseMock);

        $this->entityStatementMock = $this->createMock(EntityStatement::class);
    }


    protected function sut(
        ?EntityStatementFactory $entityStatementFactory = null,
        ?ArtifactFetcher $artifactFetcher = null,
        ?DateIntervalDecorator $maxCacheDuration = null,
        ?Helpers $helpers = null,
        ?LoggerInterface $logger = null,
    ): EntityStatementFetcher {
        $entityStatementFactory ??= $this->entityStatementFactoryMock;
        $artifactFetcher ??= $this->artifactFetcherMock;
        $maxCacheDuration ??= $this->maxCacheDurationMock;
        $helpers ??= $this->helpersMock;
        $logger ??= $this->loggerMock;

        return new EntityStatementFetcher(
            $entityStatementFactory,
            $artifactFetcher,
            $maxCacheDuration,
            $helpers,
            $logger,
        );
    }


    protected function statement(string $subject, string $issuer): EntityStatement
    {
        $statement = $this->createStub(EntityStatement::class);
        $statement->method('getSubject')->willReturn($subject);
        $statement->method('getIssuer')->willReturn($issuer);

        return $statement;
    }


    public function testCanCreateInstance(): void
    {
        $this->assertInstanceOf(EntityStatementFetcher::class, $this->sut());
    }


    public function testHasRightExpectedContentTypeHttpHeader(): void
    {
        $this->assertSame(
            ContentTypesEnum::ApplicationEntityStatementJwt->value,
            $this->sut()->getExpectedContentTypeHttpHeader(),
        );
    }


    public function testCanFetchFromCacheOrWellKnownEndpoint(): void
    {
        $this->artifactFetcherMock->expects($this->once())->method('fromCacheAsString')
            ->willReturn(null);

        $this->responseMock->method('getStatusCode')->willReturn(200);
        $this->responseMock->method('getHeaderLine')
            ->willReturn(ContentTypesEnum::ApplicationEntityStatementJwt->value);

        $this->artifactFetcherMock->expects($this->once())->method('fromNetwork')
            ->willReturn($this->responseMock);

        $this->entityStatementFactoryMock->method('fromToken')->willReturn($this->statement('entityId', 'entityId'));

        $this->assertInstanceOf(
            EntityStatement::class,
            $this->sut()->fromCacheOrWellKnownEndpoint('entityId'),
        );
    }


    public function testCanFetchFromWellKnownEndpointWithoutTheCache(): void
    {
        $this->artifactFetcherMock->expects($this->never())->method('fromCacheAsString');

        $this->responseMock->method('getStatusCode')->willReturn(200);
        $this->responseMock->method('getHeaderLine')
            ->willReturn(ContentTypesEnum::ApplicationEntityStatementJwt->value);
        $this->artifactFetcherMock->expects($this->once())->method('fromNetwork')
            ->with('entityId/.well-known/openid-federation')
            ->willReturn($this->responseMock);
        $this->artifactFetcherMock->expects($this->once())->method('cacheIt');

        $statement = $this->statement('entityId', 'entityId');
        $this->entityStatementFactoryMock->method('fromToken')->willReturn($statement);

        $this->assertSame($statement, $this->sut()->fromWellKnownEndpoint('entityId'));
    }


    /**
     * @return \Iterator<string, array{string, string}>
     */
    public static function otherStatementProvider(): \Iterator
    {
        yield 'about another Entity' => ['other', 'issuerId'];
        yield 'issued by another Entity' => ['entityId', 'other'];
    }


    private function answerWithTokens(): void
    {
        $this->responseMock->method('getStatusCode')->willReturn(200);
        $this->responseMock->method('getHeaderLine')
            ->willReturn(ContentTypesEnum::ApplicationEntityStatementJwt->value);
        $this->artifactFetcherMock->method('readResponseBodyAsString')->willReturn('fetched');
    }


    /**
     * Nor does it take the place of a good one in the cache.
     */
    #[DataProvider('otherStatementProvider')]
    public function testRefusesAStatementOtherThanTheOneAskedFor(string $subject, string $issuer): void
    {
        $this->answerWithTokens();
        $this->entityStatementMock->method('getFederationFetchEndpoint')->willReturn('fetch-uri');
        $this->entityStatementMock->method('getIssuer')->willReturn('issuerId');
        $this->entityStatementFactoryMock->method('fromToken')->willReturn($this->statement($subject, $issuer));
        $this->artifactFetcherMock->expects($this->never())->method('cacheIt');

        $this->expectException(EntityStatementException::class);
        $this->expectExceptionMessage('Expected a statement about "entityId" issued by "issuerId"');

        $this->sut()->fromCacheOrFetchEndpoint('entityId', $this->entityStatementMock);
    }


    #[DataProvider('refreshProvider')]
    public function testRefusesTheConfigurationOfAnotherEntity(bool $refresh): void
    {
        $this->answerWithTokens();
        $this->entityStatementFactoryMock->method('fromToken')->willReturn($this->statement("other\n", 'other'));
        $this->artifactFetcherMock->expects($this->never())->method('cacheIt');

        $this->expectException(EntityStatementException::class);
        $this->expectExceptionMessage(
            'Expected a statement about "entityId" issued by "entityId", got one about "other\n" issued by "other"',
        );

        $refresh ? $this->sut()->fromWellKnownEndpoint('entityId') :
        $this->sut()->fromCacheOrWellKnownEndpoint('entityId');
    }


    /**
     * @return \Iterator<string, array{bool}>
     */
    public static function refreshProvider(): \Iterator
    {
        yield 'with the cache' => [false];
        yield 'without the cache' => [true];
    }


    /**
     * An earlier release cached whatever it got.
     */
    public function testFetchesAStatementIfAnotherOneIsInTheCache(): void
    {
        $this->answerWithTokens();
        $this->artifactFetcherMock->method('fromCacheAsString')->willReturn('cached');
        $good = $this->statement('entityId', 'entityId');
        $this->entityStatementFactoryMock->method('fromToken')->willReturnCallback(
            fn(string $token): EntityStatement => $token === 'fetched' ? $good : $this->statement('other', 'other'),
        );
        $this->artifactFetcherMock->expects($this->once())->method('cacheIt');

        $this->assertSame($good, $this->sut()->fromCacheOrWellKnownEndpoint('entityId'));
    }


    public function testCanFetchFromCacheOrFetchEndpoint(): void
    {
        $this->entityStatementMock->expects($this->once())
            ->method('getFederationFetchEndpoint')
            ->willReturn('fetch-uri');
        $this->entityStatementMock->method('getIssuer')->willReturn('issuerId');

        $this->artifactFetcherMock->expects($this->once())->method('fromCacheAsString')
            ->willReturn('token');

        $this->entityStatementFactoryMock->expects($this->once())->method('fromToken')
            ->with('token')
            ->willReturn($this->statement('entityId', 'issuerId'));

        $this->sut()->fromCacheOrFetchEndpoint('entityId', $this->entityStatementMock);
    }


    public function testFetchFromCacheOrFetchEndpointThrowsIfNoFetchEndpoint(): void
    {
        $this->entityStatementMock->expects($this->once())
            ->method('getFederationFetchEndpoint')
            ->willReturn(null);

        $this->expectException(EntityStatementException::class);
        $this->expectExceptionMessage('endpoint');

        $this->sut()->fromCacheOrFetchEndpoint('entityId', $this->entityStatementMock);
    }


    public function testCanFetchFromCache(): void
    {
        $this->artifactFetcherMock->expects($this->once())->method('fromCacheAsString')
            ->with('uri')
            ->willReturn('token');

        $this->entityStatementFactoryMock->expects($this->once())->method('fromToken')
            ->with('token');

        $this->assertInstanceOf(EntityStatement::class, $this->sut()->fromCache('uri'));
    }


    public function testReadsFromTheCacheWithTheAdditionalKeyElements(): void
    {
        $this->artifactFetcherMock->expects($this->exactly(2))->method('fromCacheAsString')
            ->with('uri', 'first', 'second')
            ->willReturn('token');
        $this->artifactFetcherMock->expects($this->never())->method('fromNetwork');

        $sut = $this->sut();
        $this->assertInstanceOf(EntityStatement::class, $sut->fromCache('uri', 'first', 'second'));
        $this->assertInstanceOf(EntityStatement::class, $sut->fromCacheOrNetwork('uri', null, 'first', 'second'));
    }


    public function testCachesWhatItFetchesUnderTheAdditionalKeyElements(): void
    {
        $this->responseMock->method('getStatusCode')->willReturn(200);
        $this->responseMock->method('getHeaderLine')
            ->willReturn(ContentTypesEnum::ApplicationEntityStatementJwt->value);
        $this->artifactFetcherMock->method('readResponseBodyAsString')->willReturn('token');
        $this->artifactFetcherMock->expects($this->exactly(2))->method('cacheIt')
            ->with('token', $this->anything(), 'uri', 'first', 'second');

        $this->sut()->fromNetwork('uri', HttpMethodsEnum::GET, [], true, 'first', 'second');
        $this->sut()->fromCacheOrNetwork('uri', null, 'first', 'second');
    }
}
