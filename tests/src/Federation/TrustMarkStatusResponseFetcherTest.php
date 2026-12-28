<?php

declare(strict_types=1);

namespace SimpleSAML\Test\OpenID\Federation;

use PHPUnit\Framework\Attributes\CoversClass;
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
use SimpleSAML\OpenID\Federation\Factories\TrustMarkStatusResponseFactory;
use SimpleSAML\OpenID\Federation\TrustMarkStatusResponse;
use SimpleSAML\OpenID\Federation\TrustMarkStatusResponseFetcher;
use SimpleSAML\OpenID\Helpers;
use SimpleSAML\OpenID\Jws\AbstractJwsFetcher;
use SimpleSAML\OpenID\Jws\JwsFetcher;
use SimpleSAML\OpenID\Utils\ArtifactFetcher;

#[CoversClass(TrustMarkStatusResponseFetcher::class)]
#[UsesClass(AbstractJwsFetcher::class)]
#[UsesClass(JwsFetcher::class)]
#[UsesClass(WellKnownEnum::class)]
final class TrustMarkStatusResponseFetcherTest extends TestCase
{
    protected MockObject $trustMarkStatusResponseFactoryMock;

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
        $this->trustMarkStatusResponseFactoryMock = $this->createMock(TrustMarkStatusResponseFactory::class);
        $this->artifactFetcherMock = $this->createMock(ArtifactFetcher::class);
        $this->maxCacheDurationMock = $this->createStub(DateIntervalDecorator::class);
        $this->helpersMock = $this->createStub(Helpers::class);
        $this->loggerMock = $this->createStub(LoggerInterface::class);

        $this->responseMock = $this->createMock(ResponseInterface::class);
        $this->artifactFetcherMock->method('fromNetwork')->willReturn($this->responseMock);

        $this->entityStatementMock = $this->createMock(EntityStatement::class);
    }


    protected function sut(
        ?TrustMarkStatusResponseFactory $trustMarkStatusResponseFactory = null,
        ?ArtifactFetcher $artifactFetcher = null,
        ?DateIntervalDecorator $maxCacheDuration = null,
        ?Helpers $helpers = null,
        ?LoggerInterface $logger = null,
    ): TrustMarkStatusResponseFetcher {
        $trustMarkStatusResponseFactory ??= $this->trustMarkStatusResponseFactoryMock;
        $artifactFetcher ??= $this->artifactFetcherMock;
        $maxCacheDuration ??= $this->maxCacheDurationMock;
        $helpers ??= $this->helpersMock;
        $logger ??= $this->loggerMock;

        return new TrustMarkStatusResponseFetcher(
            $trustMarkStatusResponseFactory,
            $artifactFetcher,
            $maxCacheDuration,
            $helpers,
            $logger,
        );
    }


    public function testCanCreateInstance(): void
    {
        $this->assertInstanceOf(TrustMarkStatusResponseFetcher::class, $this->sut());
    }


    public function testHasRightExpectedContentTypeHttpHeader(): void
    {
        $this->assertSame(
            ContentTypesEnum::ApplicationTrustMarkStatusResponseJwt->value,
            $this->sut()->getExpectedContentTypeHttpHeader(),
        );
    }


    public function testCanFetchFromTrustMarkStatusEndpoint(): void
    {
        $this->entityStatementMock->expects($this->once())
            ->method('getFederationTrustMarkStatusEndpoint')
            ->willReturn('trust-mark-status-uri');

        $this->artifactFetcherMock->expects($this->never())->method('fromCacheAsString');
        $this->artifactFetcherMock->expects($this->once())->method('fromNetwork');

        $this->responseMock->method('getStatusCode')->willReturn(200);
        $this->responseMock->method('getHeaderLine')
            ->willReturn('application/trust-mark-status-response+jwt');

        $this->trustMarkStatusResponseFactoryMock->expects($this->once())->method('fromToken');

        $this->sut()->fromFederationTrustMarkStatusEndpoint(
            $this->createStub(\SimpleSAML\OpenID\Federation\TrustMark::class),
            $this->entityStatementMock,
        );
    }


    public function testFetchFromTrustMarkStatusEndpointThrowsIfNoFetchEndpoint(): void
    {
        $this->entityStatementMock->expects($this->once())
            ->method('getFederationTrustMarkStatusEndpoint')
            ->willReturn(null);

        $this->expectException(EntityStatementException::class);
        $this->expectExceptionMessage('endpoint');

        $this->sut()->fromFederationTrustMarkStatusEndpoint(
            $this->createStub(\SimpleSAML\OpenID\Federation\TrustMark::class),
            $this->entityStatementMock,
        );
    }


    public function testDoesNotCacheWhatItFetchesUnlessItIsAskedTo(): void
    {
        $this->artifactFetcherMock->expects($this->never())->method('cacheIt');
        $this->responseMock->method('getStatusCode')->willReturn(200);
        $this->responseMock->method('getHeaderLine')
            ->willReturn(ContentTypesEnum::ApplicationTrustMarkStatusResponseJwt->value);
        $trustMarkStatusResponse = $this->createStub(TrustMarkStatusResponse::class);
        $this->trustMarkStatusResponseFactoryMock->method('fromToken')->willReturn($trustMarkStatusResponse);

        $this->assertSame($trustMarkStatusResponse, $this->sut()->fromCacheOrNetwork('uri', null, 'element'));
    }


    public function testCachesWhatItFetchesUnderTheAdditionalKeyElements(): void
    {
        $this->responseMock->method('getStatusCode')->willReturn(200);
        $this->responseMock->method('getHeaderLine')
            ->willReturn(ContentTypesEnum::ApplicationTrustMarkStatusResponseJwt->value);
        $this->artifactFetcherMock->method('readResponseBodyAsString')->willReturn('token');
        $this->artifactFetcherMock->expects($this->once())->method('cacheIt')
            ->with('token', $this->anything(), 'uri', 'first', 'second');

        $this->sut()->fromNetwork('uri', HttpMethodsEnum::GET, [], true, 'first', 'second');
    }
}
