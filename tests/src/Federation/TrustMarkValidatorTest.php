<?php

declare(strict_types=1);

namespace SimpleSAML\Test\OpenID\Federation;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\SimpleCache\CacheInterface;
use SimpleSAML\OpenID\Codebooks\TrustMarkStatusEndpointUsagePolicyEnum;
use SimpleSAML\OpenID\Codebooks\TrustMarkStatusEnum;
use SimpleSAML\OpenID\Decorators\CacheDecorator;
use SimpleSAML\OpenID\Decorators\DateIntervalDecorator;
use SimpleSAML\OpenID\Exceptions\FetchException;
use SimpleSAML\OpenID\Exceptions\JwsException;
use SimpleSAML\OpenID\Exceptions\TrustChainException;
use SimpleSAML\OpenID\Exceptions\TrustMarkException;
use SimpleSAML\OpenID\Exceptions\TrustMarkStatusException;
use SimpleSAML\OpenID\Federation\Claims\TrustMarkIssuersClaimBag;
use SimpleSAML\OpenID\Federation\Claims\TrustMarkIssuersClaimValue;
use SimpleSAML\OpenID\Federation\Claims\TrustMarkOwnersClaimBag;
use SimpleSAML\OpenID\Federation\Claims\TrustMarkOwnersClaimValue;
use SimpleSAML\OpenID\Federation\Claims\TrustMarksClaimBag;
use SimpleSAML\OpenID\Federation\Claims\TrustMarksClaimValue;
use SimpleSAML\OpenID\Federation\EntityStatement;
use SimpleSAML\OpenID\Federation\Factories\TrustMarkDelegationFactory;
use SimpleSAML\OpenID\Federation\Factories\TrustMarkFactory;
use SimpleSAML\OpenID\Federation\TrustChain;
use SimpleSAML\OpenID\Federation\TrustChainBag;
use SimpleSAML\OpenID\Federation\TrustChainResolver;
use SimpleSAML\OpenID\Federation\TrustMark;
use SimpleSAML\OpenID\Federation\TrustMarkDelegation;
use SimpleSAML\OpenID\Federation\TrustMarkStatusResponse;
use SimpleSAML\OpenID\Federation\TrustMarkStatusResponseFetcher;
use SimpleSAML\OpenID\Federation\TrustMarkValidator;
use SimpleSAML\OpenID\Utils\ValueFormatter;

#[CoversClass(TrustMarkValidator::class)]
#[UsesClass(CacheDecorator::class)]
#[UsesClass(TrustMarkStatusEnum::class)]
#[UsesClass(ValueFormatter::class)]
final class TrustMarkValidatorTest extends TestCase
{
    protected MockObject $trustChainResolverMock;

    protected MockObject $trustMarkFactoryMock;

    protected MockObject $trustMarkDelegationFactoryMock;

    protected MockObject $trustMarkStatusResponseFetcherMock;

    protected MockObject $maxCacheDurationDecoratorMock;

    protected MockObject $cacheDecoratorMock;

    protected MockObject $loggerMock;

    protected MockObject $leafEntityConfigurationMock;

    protected MockObject $trustAnchorConfigurationMock;

    protected MockObject $trustMarksClaimBagMock;

    protected MockObject $trustMarksClaimValueMock;

    protected MockObject $trustMarkMock;

    protected MockObject $trustMarkOwnersClaimBagMock;

    protected MockObject $trustMarkOwnersClaimValueMock;

    protected MockObject $trustMarkDelegationMock;

    protected MockObject $trustMarkIssuersClaimBagMock;

    protected MockObject $trustMarkIssuersClaimValueMock;

    protected MockObject $trustMarkStatusResponseMock;

    protected MockObject $trustMarkIssuerConfigurationMock;

    protected string $trustMarkStatusResponseIssuer = 'trustMarkIssuerId';


    protected function setUp(): void
    {
        $this->trustChainResolverMock = $this->createMock(TrustChainResolver::class);
        $this->trustMarkFactoryMock = $this->createMock(TrustMarkFactory::class);
        $this->trustMarkDelegationFactoryMock = $this->createMock(TrustMarkDelegationFactory::class);
        $this->trustMarkStatusResponseFetcherMock = $this->createMock(TrustMarkStatusResponseFetcher::class);
        $this->maxCacheDurationDecoratorMock = $this->createMock(DateIntervalDecorator::class);
        $this->cacheDecoratorMock = $this->createMock(CacheDecorator::class);
        $this->loggerMock = $this->createMock(LoggerInterface::class);

        $this->leafEntityConfigurationMock = $this->createMock(EntityStatement::class);
        $this->leafEntityConfigurationMock->method('getIssuer')->willReturn('leafEntityId');

        $this->trustAnchorConfigurationMock = $this->createMock(EntityStatement::class);
        $this->trustAnchorConfigurationMock->method('getIssuer')->willReturn('trustAnchorId');
        $this->trustAnchorConfigurationMock->method('getSubject')->willReturn('trustAnchorId');
        $this->trustAnchorConfigurationMock->method('getToken')->willReturn('trustAnchorToken');

        $this->trustMarksClaimBagMock = $this->createMock(TrustMarksClaimBag::class);
        $this->trustMarksClaimValueMock = $this->createMock(TrustMarksClaimValue::class);
        $this->trustMarkMock = $this->createMock(TrustMark::class);
        $this->trustMarkMock->method('getToken')->willReturn('trustMarkToken');

        $this->trustMarkOwnersClaimBagMock = $this->createMock(TrustMarkOwnersClaimBag::class);
        $this->trustMarkOwnersClaimValueMock = $this->createMock(TrustMarkOwnersClaimValue::class);

        $this->trustMarkDelegationMock = $this->createMock(TrustMarkDelegation::class);

        $this->trustMarkIssuersClaimBagMock = $this->createMock(TrustMarkIssuersClaimBag::class);
        $this->trustMarkIssuersClaimValueMock = $this->createMock(TrustMarkIssuersClaimValue::class);

        $this->trustMarkStatusResponseMock = $this->createMock(TrustMarkStatusResponse::class);
        $this->trustMarkStatusResponseMock->method('getTrustMark')->willReturn('trustMarkToken');
        $this->trustMarkStatusResponseMock->method('getIssuer')
            ->willReturnCallback(fn(): string => $this->trustMarkStatusResponseIssuer);

        $this->trustMarkIssuerConfigurationMock = $this->createMock(EntityStatement::class);
        $this->trustMarkIssuerConfigurationMock->method('getIssuer')->willReturn('trustMarkIssuerId');
        $this->trustMarkIssuerConfigurationMock->method('getSubject')->willReturn('trustMarkIssuerId');
    }


    protected function sut(
        ?TrustChainResolver $trustChainResolver = null,
        ?TrustMarkFactory $trustMarkFactory = null,
        ?TrustMarkDelegationFactory $trustMarkDelegationFactory = null,
        ?TrustMarkStatusResponseFetcher $trustMarkStatusResponseFetcher = null,
        ?DateIntervalDecorator $maxCacheDurationDecorator = null,
        ?CacheDecorator $cacheDecorator = null,
        ?LoggerInterface $logger = null,
    ): TrustMarkValidator {
        $trustChainResolver ??= $this->trustChainResolverMock;
        $trustMarkFactory ??= $this->trustMarkFactoryMock;
        $trustMarkDelegationFactory ??= $this->trustMarkDelegationFactoryMock;
        $trustMarkStatusResponseFetcher ??= $this->trustMarkStatusResponseFetcherMock;
        $maxCacheDurationDecorator ??= $this->maxCacheDurationDecoratorMock;
        $cacheDecorator ??= $this->cacheDecoratorMock;
        $logger ??= $this->loggerMock;

        return new TrustMarkValidator(
            $trustChainResolver,
            $trustMarkFactory,
            $trustMarkDelegationFactory,
            $trustMarkStatusResponseFetcher,
            $maxCacheDurationDecorator,
            $cacheDecorator,
            $logger,
        );
    }


    public function testCanCreateInstance(): void
    {
        $this->assertInstanceOf(TrustMarkValidator::class, $this->sut());
    }


    public function testCanGetIsValidationCachedFor(): void
    {
        $this->trustMarkMock->method('getTrustMarkType')->willReturn('trustMarkType');
        $this->cacheDecoratorMock->expects($this->once())->method('get')
            ->with(
                null,
                'openid.federation.trust-mark-validation',
                'trustMarkToken',
                'leafEntityId',
                'trustAnchorToken',
                'NotUsed',
            )
            ->willReturn('trustMarkType');

        $this->assertTrue(
            $this->sut()->isValidationCachedFor(
                $this->trustMarkMock,
                $this->leafEntityConfigurationMock,
                $this->trustAnchorConfigurationMock,
            ),
        );
    }


    public function testIsValidationCachedForReturnsFalseIfNotCached(): void
    {
        $this->cacheDecoratorMock->expects($this->once())->method('get')
            ->with(
                null,
                'openid.federation.trust-mark-validation',
                'trustMarkToken',
                'leafEntityId',
                'trustAnchorToken',
                'NotUsed',
            )
            ->willReturn(null);

        $this->assertFalse(
            $this->sut()->isValidationCachedFor(
                $this->trustMarkMock,
                $this->leafEntityConfigurationMock,
                $this->trustAnchorConfigurationMock,
            ),
        );
    }


    public function testDoesNotUseAValidationCachedByAReleaseWhichDidNotCheckTheTrustMarkIssuer(): void
    {
        $cache = $this->createMock(CacheInterface::class);
        $this->trustMarkMock->method('getTrustMarkType')->willReturn('trustMarkType');
        $prefix = 'openid.federation.trust-mark-validation';
        $entries = [
            CacheDecorator::keyFor('trustMarkType', 'leafEntityId', 'trustAnchorId') => 'trustMarkType',
            // Later ones did not keep which Trust Mark it was, nor how it was validated.
            CacheDecorator::keyFor($prefix, 'trustMarkType', 'leafEntityId', 'trustAnchorId') => 'trustMarkType',
        ];
        $cache->expects($this->once())->method('get')->willReturnCallback(
            fn(string $key, mixed $default): mixed => $entries[$key] ?? $default,
        );

        $this->assertFalse(
            $this->sut(cacheDecorator: new CacheDecorator($cache))->isValidationCachedFor(
                $this->trustMarkMock,
                $this->leafEntityConfigurationMock,
                $this->trustAnchorConfigurationMock,
            ),
        );
    }


    public function testIsValidationCachedForReturnsFalseIfNoCacheInstance(): void
    {
        $sut = new TrustMarkValidator(
            $this->trustChainResolverMock,
            $this->trustMarkFactoryMock,
            $this->trustMarkDelegationFactoryMock,
            $this->trustMarkStatusResponseFetcherMock,
            $this->maxCacheDurationDecoratorMock,
        );

        $this->assertFalse(
            $sut->isValidationCachedFor(
                $this->trustMarkMock,
                $this->leafEntityConfigurationMock,
                $this->trustAnchorConfigurationMock,
            ),
        );
    }


    public function testFromCacheOrDoForTrustMarkTypeChecksCache(): void
    {
        $this->cacheDecoratorMock->expects($this->once())->method('get')
            ->with(
                null,
                'openid.federation.trust-mark-validation',
                'trustMarkToken',
                'leafEntityId',
                'trustAnchorToken',
                'NotUsed',
            )->willReturn('trustMarkType');

        $this->leafEntityConfigurationMock->method('getTrustMarks')->willReturn($this->trustMarksClaimBagMock);
        $this->trustMarksClaimBagMock->method('getAllFor')->with('trustMarkType')
            ->willReturn([$this->trustMarksClaimValueMock]);
        $this->trustMarksClaimValueMock->method('getTrustMarkType')->willReturn('trustMarkType');
        $this->trustMarkFactoryMock->method('fromToken')->willReturn($this->trustMarkMock);
        $this->trustMarkMock->method('getTrustMarkType')->willReturn('trustMarkType');
        $this->trustMarkMock->expects($this->never())->method('verifyWithKeySet');

        $this->sut()->fromCacheOrDoForTrustMarkType(
            'trustMarkType',
            $this->leafEntityConfigurationMock,
            $this->trustAnchorConfigurationMock,
        );
    }


    public function testFromCacheOrDoForTrustMarkTypeRuns(): void
    {
        $this->cacheDecoratorMock->expects($this->once())->method('get');
        $this->leafEntityConfigurationMock->expects($this->exactly(2))->method('getTrustMarks')
            ->willReturn($this->trustMarksClaimBagMock);
        $this->trustMarksClaimBagMock->expects($this->exactly(2))->method('getAllFor')
            ->with('trustMarkType')
            ->willReturn([$this->trustMarksClaimValueMock]);
        $this->trustMarksClaimValueMock->method('getTrustMarkType')->willReturn('trustMarkType');
        $this->trustMarkFactoryMock->expects($this->exactly(2))->method('fromToken')
            ->willReturn($this->trustMarkMock);
        $this->trustMarkMock->method('getTrustMarkType')->willReturn('trustMarkType');
        $this->trustMarkMock->method('getSubject')->willReturn('leafEntityId');
        $this->trustChainResolverMock->expects($this->once())->method('for');
        $this->trustMarkMock->expects($this->once())->method('verifyWithKeySet');
        $this->cacheDecoratorMock->expects($this->once())->method('set')
            ->with(
                'trustMarkType',
                $this->anything(),
                'openid.federation.trust-mark-validation',
                'trustMarkToken',
                'leafEntityId',
                'trustAnchorToken',
                'NotUsed',
            );

        $this->sut()->fromCacheOrDoForTrustMarkType(
            'trustMarkType',
            $this->leafEntityConfigurationMock,
            $this->trustAnchorConfigurationMock,
        );
    }


    public function testDoForTrustMarkTypeThrowsIfNoTrustMarks(): void
    {
        $this->cacheDecoratorMock->expects($this->never())->method('get');
        $this->leafEntityConfigurationMock->expects($this->once())->method('getTrustMarks')
            ->willReturn(null);

        $this->expectException(TrustMarkException::class);
        $this->expectExceptionMessage('available');

        $this->sut()->doForTrustMarkType(
            'trustMarkType',
            $this->leafEntityConfigurationMock,
            $this->trustAnchorConfigurationMock,
        );
    }


    /**
     * An identifier is whatever the party which signed the token wrote there. A log must not show it as another entry.
     */
    public function testWritesAnIdentifierInOneLine(): void
    {
        $trustMarkType = "type\nTrust Mark validated" . str_repeat('.', 1000);
        $leafEntityConfiguration = $this->createStub(EntityStatement::class);
        $leafEntityConfiguration->method('getIssuer')->willReturn("https://leaf.example.org/\r\n");
        $leafEntityConfiguration->method('getTrustMarks')->willReturn($this->trustMarksClaimBagMock);
        $this->trustMarksClaimBagMock->method('getAllFor')->willReturn([]);
        $messages = [];
        $keepMessage = static function (string $message) use (&$messages): void {
            $messages[] = $message;
        };
        $this->loggerMock->method('debug')->willReturnCallback($keepMessage);
        $this->loggerMock->method('error')->willReturnCallback($keepMessage);

        try {
            $this->sut()->doForTrustMarkType(
                $trustMarkType,
                $leafEntityConfiguration,
                $this->trustAnchorConfigurationMock,
            );
            $this->fail('There is no such Trust Mark.');
        } catch (TrustMarkException $trustMarkException) {
            $messages[] = $trustMarkException->getMessage();
        }

        $this->assertCount(4, $messages);

        foreach ($messages as $message) {
            $this->assertMatchesRegularExpression('/^[\x20-\x7E]{1,1200}$/D', $message);
            $this->assertStringContainsString('"https://leaf.example.org/\r\n"', $message);
        }
    }


    public function testDoForTrustMarkTypeThrowsIfNoTrustMarkWithGivenId(): void
    {
        $this->cacheDecoratorMock->expects($this->never())->method('get');
        $this->leafEntityConfigurationMock->expects($this->once())->method('getTrustMarks')
            ->willReturn($this->trustMarksClaimBagMock);
        $this->trustMarksClaimBagMock->expects($this->once())->method('getAllFor')
            ->with('trustMarkType')
            ->willReturn([]);


        $this->expectException(TrustMarkException::class);
        $this->expectExceptionMessage('no claims');

        $this->sut()->doForTrustMarkType(
            'trustMarkType',
            $this->leafEntityConfigurationMock,
            $this->trustAnchorConfigurationMock,
        );
    }


    public function testDoForTrustMarkTypeThrowsForInvalidClaimValue(): void
    {
        $this->cacheDecoratorMock->expects($this->never())->method('get');
        $this->leafEntityConfigurationMock->expects($this->once())->method('getTrustMarks')
            ->willReturn($this->trustMarksClaimBagMock);
        $this->trustMarksClaimBagMock->expects($this->once())->method('getAllFor')
            ->with('trustMarkType')
            ->willReturn([$this->trustMarksClaimValueMock]);
        $this->trustMarksClaimValueMock->method('getTrustMarkType')->willReturn('invalid');


        $this->expectException(TrustMarkException::class);
        $this->expectExceptionMessage('Could not validate');

        $this->sut()->doForTrustMarkType(
            'trustMarkType',
            $this->leafEntityConfigurationMock,
            $this->trustAnchorConfigurationMock,
        );
    }


    public function testFromCacheOrDoForTrustMarksClaimValueChecksCache(): void
    {
        $this->cacheDecoratorMock->expects($this->once())->method('get')
            ->with(
                null,
                'openid.federation.trust-mark-validation',
                'trustMarkToken',
                'leafEntityId',
                'trustAnchorToken',
                'NotUsed',
            )->willReturn('trustMarkType');
        $this->trustMarksClaimValueMock->method('getTrustMarkType')->willReturn('trustMarkType');
        $this->trustMarkFactoryMock->method('fromToken')->willReturn($this->trustMarkMock);
        $this->trustMarkMock->method('getTrustMarkType')->willReturn('trustMarkType');
        $this->trustMarkMock->expects($this->never())->method('verifyWithKeySet');

        $this->sut()->fromCacheOrDoForTrustMarksClaimValue(
            $this->trustMarksClaimValueMock,
            $this->leafEntityConfigurationMock,
            $this->trustAnchorConfigurationMock,
        );
    }


    /**
     * Without a cache there is nothing to look for, so each token is parsed once only.
     */
    public function testParsesATrustMarkOnceWithoutACache(): void
    {
        $this->leafEntityConfigurationMock->method('getTrustMarks')->willReturn($this->trustMarksClaimBagMock);
        $this->trustMarksClaimBagMock->method('getAllFor')->willReturn([$this->trustMarksClaimValueMock]);
        $this->trustMarksClaimValueMock->method('getTrustMarkType')->willReturn('trustMarkType');
        $this->trustMarkMock->method('getTrustMarkType')->willReturn('trustMarkType');
        $this->trustMarkMock->method('getSubject')->willReturn('leafEntityId');
        $this->trustMarkFactoryMock->expects($this->exactly(2))->method('fromToken')->willReturn($this->trustMarkMock);
        $sut = new TrustMarkValidator(
            $this->trustChainResolverMock,
            $this->trustMarkFactoryMock,
            $this->trustMarkDelegationFactoryMock,
            $this->trustMarkStatusResponseFetcherMock,
            $this->maxCacheDurationDecoratorMock,
        );
        $arguments = [$this->leafEntityConfigurationMock, $this->trustAnchorConfigurationMock];

        $sut->fromCacheOrDoForTrustMarkType('trustMarkType', ...$arguments);
        $sut->fromCacheOrDoForTrustMarksClaimValue($this->trustMarksClaimValueMock, ...$arguments);
    }


    public function testLeavesItToTheValidationToRefuseAClaimValue(): void
    {
        $this->cacheDecoratorMock->expects($this->never())->method('get');
        $this->trustMarkFactoryMock->method('fromToken')->willThrowException(new TrustMarkException('error'));
        $sut = $this->getMockBuilder(TrustMarkValidator::class)
            ->setConstructorArgs([
                $this->trustChainResolverMock,
                $this->trustMarkFactoryMock,
                $this->trustMarkDelegationFactoryMock,
                $this->trustMarkStatusResponseFetcherMock,
                $this->maxCacheDurationDecoratorMock,
                $this->cacheDecoratorMock,
            ])
            ->onlyMethods(['doForTrustMarksClaimValue'])
            ->getMock();
        $sut->expects($this->once())->method('doForTrustMarksClaimValue')->with($this->trustMarksClaimValueMock);

        $sut->fromCacheOrDoForTrustMarksClaimValue(
            $this->trustMarksClaimValueMock,
            $this->leafEntityConfigurationMock,
            $this->trustAnchorConfigurationMock,
        );
    }


    public function testFromCacheOrDoForTrustMarksClaimValueRuns(): void
    {
        $this->cacheDecoratorMock->expects($this->once())->method('get');
        $this->trustMarksClaimValueMock->method('getTrustMarkType')->willReturn('trustMarkType');
        $this->trustMarkFactoryMock->expects($this->exactly(2))->method('fromToken')
            ->willReturn($this->trustMarkMock);
        $this->trustMarkMock->method('getTrustMarkType')->willReturn('trustMarkType');
        $this->trustMarkMock->method('getSubject')->willReturn('leafEntityId');
        $this->trustChainResolverMock->expects($this->once())->method('for');
        $this->trustMarkMock->expects($this->once())->method('verifyWithKeySet');
        $this->cacheDecoratorMock->expects($this->once())->method('set')
            ->with(
                'trustMarkType',
                $this->anything(),
                'openid.federation.trust-mark-validation',
                'trustMarkToken',
                'leafEntityId',
                'trustAnchorToken',
                'NotUsed',
            );

        $this->sut()->fromCacheOrDoForTrustMarksClaimValue(
            $this->trustMarksClaimValueMock,
            $this->leafEntityConfigurationMock,
            $this->trustAnchorConfigurationMock,
        );
    }


    public function testValidateTrustMarksClaimValueThrowsForDifferentPayloadValues(): void
    {
        $this->trustMarksClaimValueMock->method('getTrustMarkType')->willReturn('trustMarkType');
        $this->trustMarksClaimValueMock->method('getOtherClaims')
            ->willReturn(['key' => 'value']);
        $this->trustMarkFactoryMock->expects($this->once())->method('fromToken')
            ->willReturn($this->trustMarkMock);
        $this->trustMarkMock->method('getTrustMarkType')->willReturn('trustMarkType');
        $this->trustMarkMock->method('getPayload')
            ->willReturn(['key' => 'differentValue']);

        $this->expectException(TrustMarkException::class);
        $this->expectExceptionMessage('different');

        $this->sut()->validateTrustMarksClaimValue(
            $this->trustMarksClaimValueMock,
        );
    }


    public function testFromCacheOrDoForTrustMarkChecksCache(): void
    {
        $this->cacheDecoratorMock->expects($this->once())->method('get')
            ->with(
                null,
                'openid.federation.trust-mark-validation',
                'trustMarkToken',
                'leafEntityId',
                'trustAnchorToken',
                'NotUsed',
            )->willReturn('trustMarkType');

        $this->trustMarkMock->method('getTrustMarkType')->willReturn('trustMarkType');
        $this->trustMarkMock->expects($this->never())->method('getSubject');

        $this->sut()->fromCacheOrDoForTrustMark(
            $this->trustMarkMock,
            $this->leafEntityConfigurationMock,
            $this->trustAnchorConfigurationMock,
        );
    }


    public function testFromCacheOrDoForTrustMarkRuns(): void
    {
        $this->cacheDecoratorMock->expects($this->once())->method('get');
        $this->trustMarkMock->method('getTrustMarkType')->willReturn('trustMarkType');
        $this->trustMarkMock->method('getSubject')->willReturn('leafEntityId');
        $this->trustChainResolverMock->expects($this->once())->method('for');
        $this->trustMarkMock->expects($this->once())->method('verifyWithKeySet');
        $this->cacheDecoratorMock->expects($this->once())->method('set')
            ->with(
                'trustMarkType',
                $this->anything(),
                'openid.federation.trust-mark-validation',
                'trustMarkToken',
                'leafEntityId',
                'trustAnchorToken',
                'NotUsed',
            );

        $this->sut()->fromCacheOrDoForTrustMark(
            $this->trustMarkMock,
            $this->leafEntityConfigurationMock,
            $this->trustAnchorConfigurationMock,
        );
    }


    /**
     * @return \Iterator<string, array{string}>
     */
    public static function firstToExpireProvider(): \Iterator
    {
        yield 'the leaf' => ['leaf'];
        yield 'the Trust Anchor' => ['trustAnchor'];
        yield 'the Trust Mark' => ['trustMark'];
        yield 'the delegation' => ['delegation'];
        yield 'the Trust Chain of the Trust Mark Issuer' => ['issuerChain'];
        yield 'the status response' => ['statusResponse'];
    }


    #[DataProvider('firstToExpireProvider')]
    public function testAValidationIsCachedUntilTheFirstThingItRestsOnExpires(string $first): void
    {
        $now = time();
        $expirationTimeOf = static fn(string $name): int => $now + ($name === $first ? 60 : 120);

        $this->leafEntityConfigurationMock->method('getExpirationTime')->willReturn($expirationTimeOf('leaf'));
        $this->trustAnchorConfigurationMock->method('getExpirationTime')->willReturn($expirationTimeOf('trustAnchor'));
        $this->trustMarkMock->method('getTrustMarkType')->willReturn('trustMarkType');
        $this->trustMarkMock->method('getSubject')->willReturn('leafEntityId');
        $this->trustMarkMock->method('getIssuer')->willReturn('trustMarkIssuerId');
        $this->trustMarkMock->method('getExpirationTime')->willReturn($expirationTimeOf('trustMark'));
        $this->trustMarkMock->method('getDelegation')->willReturn('delegationToken');

        $this->trustAnchorConfigurationMock->method('getTrustMarkOwners')
            ->willReturn($this->trustMarkOwnersClaimBagMock);
        $this->trustMarkOwnersClaimBagMock->method('get')->willReturn($this->trustMarkOwnersClaimValueMock);
        $this->trustMarkOwnersClaimValueMock->method('getSubject')->willReturn('trustMarkOwnerId');
        $this->trustMarkDelegationFactoryMock->method('fromToken')->willReturn($this->trustMarkDelegationMock);
        $this->trustMarkDelegationMock->method('getIssuer')->willReturn('trustMarkOwnerId');
        $this->trustMarkDelegationMock->method('getSubject')->willReturn('trustMarkIssuerId');
        $this->trustMarkDelegationMock->method('getTrustMarkType')->willReturn('trustMarkType');
        $this->trustMarkDelegationMock->method('getExpirationTime')->willReturn($expirationTimeOf('delegation'));

        $trustChain = $this->createStub(TrustChain::class);
        $trustChain->method('getResolvedLeaf')->willReturn($this->trustMarkIssuerConfigurationMock);
        $trustChain->method('getResolvedExpirationTime')->willReturn($expirationTimeOf('issuerChain'));
        $trustChainBag = $this->createStub(TrustChainBag::class);
        $trustChainBag->method('getShortest')->willReturn($trustChain);
        $this->trustChainResolverMock->method('for')->willReturn($trustChainBag);

        $this->trustMarkStatusResponseMock->method('getStatus')->willReturn('active');
        $this->trustMarkStatusResponseMock->method('getExpirationTime')
            ->willReturn($expirationTimeOf('statusResponse'));
        $this->trustMarkStatusResponseFetcherMock->method('fromFederationTrustMarkStatusEndpoint')
            ->willReturn($this->trustMarkStatusResponseMock);

        $this->maxCacheDurationDecoratorMock->expects($this->once())
            ->method('lowestInSecondsComparedToExpirationTime')
            ->with($now + 60)
            ->willReturn(60);
        $this->cacheDecoratorMock->expects($this->once())->method('set')->with(
            'trustMarkType',
            60,
            'openid.federation.trust-mark-validation',
            'trustMarkToken',
            'leafEntityId',
            'trustAnchorToken',
            'Required',
        )->willReturn(true);
        $this->loggerMock->expects($this->never())->method('error');

        $this->sut()->doForTrustMark(
            $this->trustMarkMock,
            $this->leafEntityConfigurationMock,
            $this->trustAnchorConfigurationMock,
            TrustMarkStatusEndpointUsagePolicyEnum::Required,
        );
    }


    /**
     * @return \Iterator<string, array{array<string,mixed>, bool}>
     */
    public static function cachedValidationProvider(): \Iterator
    {
        yield 'asked for in the same way' => [[], true];
        yield 'with the statuses in another order' => [['statuses' => ['b', 'a', 'b']], true];
        yield 'of another Trust Mark of the type' => [['token' => 'other'], false];
        yield 'for another Entity' => [['leaf' => 'other'], false];
        yield 'with another configuration of the Trust Anchor' => [['trustAnchor' => 'other'], false];
        yield 'with another policy' => [['policy' => TrustMarkStatusEndpointUsagePolicyEnum::NotUsed], false];
        yield 'with fewer statuses' => [['statuses' => ['a']], false];
    }


    /**
     * @param array<string,mixed> $question
     */
    #[DataProvider('cachedValidationProvider')]
    public function testACachedValidationAnswersOnlyTheQuestionItWasMadeFor(array $question, bool $isCached): void
    {
        $entries = [];
        $cache = $this->createStub(CacheInterface::class);
        $cache->method('get')->willReturnCallback(
            static function (string $key, mixed $default) use (&$entries): mixed {
                return $entries[$key] ?? $default;
            },
        );
        $cache->method('set')->willReturnCallback(
            static function (string $key, mixed $value) use (&$entries): bool {
                $entries[$key] = $value;
                return true;
            },
        );

        $this->trustMarkMock->method('getTrustMarkType')->willReturn('trustMarkType');
        $this->trustMarkMock->method('getSubject')->willReturn('leafEntityId');
        $this->trustMarkMock->method('getIssuer')->willReturn('trustAnchorId');
        $this->trustMarkStatusResponseIssuer = 'trustAnchorId';
        $this->trustMarkStatusResponseMock->method('getStatus')->willReturn('a');
        $this->trustMarkStatusResponseFetcherMock->method('fromFederationTrustMarkStatusEndpoint')
            ->willReturn($this->trustMarkStatusResponseMock);

        $sut = $this->sut(cacheDecorator: new CacheDecorator($cache));
        $sut->doForTrustMark(
            $this->trustMarkMock,
            $this->leafEntityConfigurationMock,
            $this->trustAnchorConfigurationMock,
            TrustMarkStatusEndpointUsagePolicyEnum::Required,
            ['a', 'b'],
        );
        $this->assertCount(1, $entries);

        $trustMark = $this->createStub(TrustMark::class);
        $trustMark->method('getToken')->willReturn($question['token'] ?? 'trustMarkToken');
        $trustMark->method('getTrustMarkType')->willReturn('trustMarkType');

        $leaf = $this->createStub(EntityStatement::class);
        $leaf->method('getIssuer')->willReturn($question['leaf'] ?? 'leafEntityId');
        // The same Entity in any case: a new configuration of it can say that others issue the Trust Mark now.
        $trustAnchor = $this->createStub(EntityStatement::class);
        $trustAnchor->method('getIssuer')->willReturn('trustAnchorId');
        $trustAnchor->method('getToken')->willReturn($question['trustAnchor'] ?? 'trustAnchorToken');

        $this->assertSame($isCached, $sut->isValidationCachedFor(
            $trustMark,
            $leaf,
            $trustAnchor,
            $question['policy'] ?? TrustMarkStatusEndpointUsagePolicyEnum::Required,
            $question['statuses'] ?? ['a', 'b'],
        ));
    }


    public function testNothingIsAskedOfTheStatusEndpointForATrustMarkWhichDoesNotVerify(): void
    {
        $this->trustMarkMock->method('getSubject')->willReturn('leafEntityId');
        $this->trustMarkMock->method('verifyWithKeySet')->willThrowException(new \Exception('error'));
        $this->trustMarkStatusResponseFetcherMock->expects($this->never())
            ->method('fromFederationTrustMarkStatusEndpoint');

        $this->expectException(TrustMarkException::class);
        $this->expectExceptionMessage('signature');

        $this->sut()->doForTrustMark(
            $this->trustMarkMock,
            $this->leafEntityConfigurationMock,
            $this->trustAnchorConfigurationMock,
            TrustMarkStatusEndpointUsagePolicyEnum::Required,
        );
    }


    /**
     * The entry can be from a validation with a newer configuration of the same Entity.
     */
    public function testACachedValidationIsNotForAnExpiredConfigurationOfTheLeaf(): void
    {
        $this->trustMarkMock->method('getTrustMarkType')->willReturn('trustMarkType');
        $this->cacheDecoratorMock->method('get')->willReturn('trustMarkType');
        $leaf = $this->createStub(EntityStatement::class);
        $leaf->method('getExpirationTime')->willThrowException(new JwsException('Expired.'));

        $this->assertTrue($this->sut()->isValidationCachedFor(
            $this->trustMarkMock,
            $this->leafEntityConfigurationMock,
            $this->trustAnchorConfigurationMock,
        ));
        $this->expectException(JwsException::class);
        $this->expectExceptionMessage('Expired.');

        $this->sut()->isValidationCachedFor($this->trustMarkMock, $leaf, $this->trustAnchorConfigurationMock);
    }


    /**
     * It can expire while the Trust Mark Status endpoint is asked.
     */
    public function testRefusesATrustMarkOnceTheTrustChainOfItsIssuerHasExpired(): void
    {
        $this->trustMarkMock->method('getTrustMarkType')->willReturn('trustMarkType');
        $this->trustMarkMock->method('getSubject')->willReturn('leafEntityId');
        $this->trustMarkMock->method('getIssuer')->willReturn('trustMarkIssuerId');
        $trustChain = $this->createStub(TrustChain::class);
        $trustChain->method('getResolvedLeaf')->willReturn($this->trustMarkIssuerConfigurationMock);
        $trustChain->method('validateExpirationTime')->willThrowException(new TrustChainException('Expired.'));
        $trustChainBag = $this->createStub(TrustChainBag::class);
        $trustChainBag->method('getShortest')->willReturn($trustChain);
        $this->trustChainResolverMock->method('for')->willReturn($trustChainBag);
        $this->cacheDecoratorMock->expects($this->never())->method('set');

        $this->expectException(TrustChainException::class);
        $this->expectExceptionMessage('Expired.');

        $this->sut()->doForTrustMark(
            $this->trustMarkMock,
            $this->leafEntityConfigurationMock,
            $this->trustAnchorConfigurationMock,
        );
    }


    public function testDoForTrustMarkLogsThatTheCacheDidNotTakeTheValidation(): void
    {
        $this->trustMarkMock->method('getTrustMarkType')->willReturn('trustMarkType');
        $this->trustMarkMock->method('getSubject')->willReturn('leafEntityId');
        $this->cacheDecoratorMock->expects($this->once())->method('set')->willReturn(false);
        $this->loggerMock->expects($this->once())->method('error')->with($this->stringContains('did not take it'));

        $this->sut()->doForTrustMark(
            $this->trustMarkMock,
            $this->leafEntityConfigurationMock,
            $this->trustAnchorConfigurationMock,
        );
    }


    public function testDoForTrustMarksLogsCacheError(): void
    {
        $this->cacheDecoratorMock->expects($this->never())->method('get');
        $this->trustMarkMock->method('getTrustMarkType')->willReturn('trustMarkType');
        $this->trustMarkMock->method('getSubject')->willReturn('leafEntityId');
        $this->trustChainResolverMock->expects($this->once())->method('for');
        $this->trustMarkMock->expects($this->once())->method('verifyWithKeySet');
        $this->cacheDecoratorMock->expects($this->once())->method('set')
            ->willThrowException(new \Exception('error'));
        $this->loggerMock->expects($this->atLeastOnce())->method('error')
            ->with($this->stringContains('Error caching'));

        $this->sut()->doForTrustMark(
            $this->trustMarkMock,
            $this->leafEntityConfigurationMock,
            $this->trustAnchorConfigurationMock,
        );
    }


    public function testDoForTrustMarkCanHandleTrustAnchorAsTrustMarkIssuer(): void
    {
        $this->cacheDecoratorMock->expects($this->never())->method('get');
        $this->trustMarkMock->method('getTrustMarkType')->willReturn('trustMarkType');
        $this->trustMarkMock->method('getSubject')->willReturn('leafEntityId');
        $this->trustMarkMock->method('getIssuer')->willReturn('trustAnchorId');
        $this->trustAnchorConfigurationMock->expects($this->once())->method('getJwks');
        $this->trustChainResolverMock->expects($this->never())->method('for');
        $this->trustMarkMock->expects($this->once())->method('verifyWithKeySet');
        $this->cacheDecoratorMock->expects($this->once())->method('set');

        $this->sut()->doForTrustMark(
            $this->trustMarkMock,
            $this->leafEntityConfigurationMock,
            $this->trustAnchorConfigurationMock,
        );
    }


    public function testDoForTrustMarkCanUseTrustMarkStatusEndpoint(): void
    {
        $this->cacheDecoratorMock->expects($this->never())->method('get');
        $this->trustMarkMock->method('getTrustMarkType')->willReturn('trustMarkType');
        $this->trustMarkMock->method('getSubject')->willReturn('leafEntityId');
        $this->trustMarkMock->method('getIssuer')->willReturn('trustAnchorId');
        $this->trustMarkStatusResponseIssuer = 'trustAnchorId';

        $this->trustMarkStatusResponseMock->expects($this->atLeastOnce())
            ->method('getStatus')
            ->willReturn('active');

        $this->trustMarkStatusResponseFetcherMock->expects($this->once())
            ->method('fromFederationTrustMarkStatusEndpoint')
            ->willReturn($this->trustMarkStatusResponseMock);

        $this->cacheDecoratorMock->expects($this->once())->method('set');

        $this->sut()->doForTrustMark(
            $this->trustMarkMock,
            $this->leafEntityConfigurationMock,
            $this->trustAnchorConfigurationMock,
            TrustMarkStatusEndpointUsagePolicyEnum::Required,
        );
    }


    public function testValidateSubjectClaimThrowsForInvalidSubject(): void
    {
        $this->trustMarkMock->method('getSubject')->willReturn('invalidSubject');

        $this->expectException(TrustMarkException::class);
        $this->expectExceptionMessage('subject');

        $this->sut()->validateSubjectClaim(
            $this->trustMarkMock,
            $this->leafEntityConfigurationMock,
        );
    }


    public function testValidateTrustChainForTrustMarkIssuerThrowsForInvalidChain(): void
    {
        $this->trustMarkMock->method('getIssuer')
            ->willReturn('trustMarkIssuerId');
        $this->trustChainResolverMock->expects($this->once())->method('for')
            ->with('trustMarkIssuerId', ['trustAnchorId'])
            ->willThrowException(new \Exception('error'));

        $this->expectException(TrustMarkException::class);
        $this->expectExceptionMessage('Trust Chain for Issuer');

        $this->sut()->validateTrustChainForTrustMarkIssuer(
            $this->trustMarkMock,
            $this->trustAnchorConfigurationMock,
        );
    }


    public function testValidateTrustMarkSignatureThrowsForInvalidSignature(): void
    {
        $this->trustMarkMock->expects($this->once())
            ->method('verifyWithKeySet')
            ->willThrowException(new \Exception('error'));

        $this->expectException(TrustMarkException::class);
        $this->expectExceptionMessage('signature');

        $trustMarkIssuerEntityConfiguration = $this->createStub(EntityStatement::class);

        $this->sut()->validateTrustMarkSignature(
            $this->trustMarkMock,
            $trustMarkIssuerEntityConfiguration,
        );
    }


    public function testCanValidateTrustMarkDelegation(): void
    {
        $this->trustAnchorConfigurationMock->expects($this->once())
            ->method('getTrustMarkOwners')
            ->willReturn($this->trustMarkOwnersClaimBagMock);
        $this->trustMarkOwnersClaimBagMock->expects($this->once())
            ->method('get')
            ->with('trustMarkType')
            ->willReturn($this->trustMarkOwnersClaimValueMock);

        $this->trustMarkMock->method('getTrustMarkType')->willReturn('trustMarkType');
        $this->trustMarkMock->method('getDelegation')->willReturn('delegationToken');

        $this->trustMarkDelegationFactoryMock->expects($this->once())
            ->method('fromToken')
            ->with('delegationToken')
            ->willReturn($this->trustMarkDelegationMock);

        $this->trustMarkDelegationMock->expects($this->once())->method('verifyWithKeySet');

        $this->trustMarkDelegationMock->method('getIssuer')->willReturn('trustMarkOwnerId');
        $this->trustMarkOwnersClaimValueMock->method('getSubject')->willReturn('trustMarkOwnerId');

        $this->trustMarkMock->method('getIssuer')->willReturn('trustMarkIssuerId');
        $this->trustMarkDelegationMock->method('getSubject')->willReturn('trustMarkIssuerId');

        $this->trustMarkDelegationMock->method('getTrustMarkType')->willReturn('trustMarkType');

        $this->sut()->validateTrustMarkDelegation(
            $this->trustMarkMock,
            $this->trustAnchorConfigurationMock,
        );
    }


    public function testValidateTrustMarkDelegationSkipsIfTrustMarkOwnerNotDefinedOnTrustAnchor(): void
    {
        $this->trustAnchorConfigurationMock->expects($this->once())
            ->method('getTrustMarkOwners')
            ->willReturn($this->trustMarkOwnersClaimBagMock);
        $this->trustMarkMock->method('getTrustMarkType')->willReturn('trustMarkType');
        $this->trustMarkOwnersClaimBagMock->expects($this->once())
            ->method('get')
            ->with('trustMarkType')
            ->willReturn(null);

        $debugMessageContainedSkipped = false;
        $this->loggerMock->expects($this->atLeastOnce())->method('debug')
            ->willReturnCallback(function (string $message) use (&$debugMessageContainedSkipped): void {
                $debugMessageContainedSkipped = $debugMessageContainedSkipped ||
                str_contains($message, 'Skipping');
            });
        $this->trustMarkMock->expects($this->never())->method('getDelegation');

        $this->sut()->validateTrustMarkDelegation(
            $this->trustMarkMock,
            $this->trustAnchorConfigurationMock,
        );

        $this->assertTrue($debugMessageContainedSkipped);
    }


    public function testValidateTrustMarkDelegationThrowsForMissingDelegationClaim(): void
    {
        $this->trustAnchorConfigurationMock->expects($this->once())
            ->method('getTrustMarkOwners')
            ->willReturn($this->trustMarkOwnersClaimBagMock);
        $this->trustMarkOwnersClaimBagMock->expects($this->once())
            ->method('get')
            ->with('trustMarkType')
            ->willReturn($this->trustMarkOwnersClaimValueMock);

        $this->trustMarkMock->method('getTrustMarkType')->willReturn('trustMarkType');
        $this->trustMarkMock->method('getDelegation')->willReturn(null);

        $this->expectException(TrustMarkException::class);
        $this->expectExceptionMessage('Delegation claim');

        $this->sut()->validateTrustMarkDelegation(
            $this->trustMarkMock,
            $this->trustAnchorConfigurationMock,
        );
    }


    public function testValidateTrustMarkDelegationThrowsForInvalidSignature(): void
    {
        $this->trustAnchorConfigurationMock->expects($this->once())
            ->method('getTrustMarkOwners')
            ->willReturn($this->trustMarkOwnersClaimBagMock);
        $this->trustMarkOwnersClaimBagMock->expects($this->once())
            ->method('get')
            ->with('trustMarkType')
            ->willReturn($this->trustMarkOwnersClaimValueMock);

        $this->trustMarkMock->method('getTrustMarkType')->willReturn('trustMarkType');
        $this->trustMarkMock->method('getDelegation')->willReturn('delegationToken');

        $this->trustMarkDelegationFactoryMock->expects($this->once())
            ->method('fromToken')
            ->with('delegationToken')
            ->willReturn($this->trustMarkDelegationMock);

        $this->trustMarkDelegationMock->expects($this->once())->method('verifyWithKeySet')
            ->willThrowException(new \Exception('error'));

        $this->expectException(TrustMarkException::class);
        $this->expectExceptionMessage('signature');

        $this->sut()->validateTrustMarkDelegation(
            $this->trustMarkMock,
            $this->trustAnchorConfigurationMock,
        );
    }


    public function testValidateTrustMarkDelegationThrowsForInvalidDelegationIssuer(): void
    {
        $this->trustAnchorConfigurationMock->expects($this->once())
            ->method('getTrustMarkOwners')
            ->willReturn($this->trustMarkOwnersClaimBagMock);
        $this->trustMarkOwnersClaimBagMock->expects($this->once())
            ->method('get')
            ->with('trustMarkType')
            ->willReturn($this->trustMarkOwnersClaimValueMock);

        $this->trustMarkMock->method('getTrustMarkType')->willReturn('trustMarkType');
        $this->trustMarkMock->method('getDelegation')->willReturn('delegationToken');

        $this->trustMarkDelegationFactoryMock->expects($this->once())
            ->method('fromToken')
            ->with('delegationToken')
            ->willReturn($this->trustMarkDelegationMock);

        $this->trustMarkDelegationMock->expects($this->once())->method('verifyWithKeySet');

        $this->trustMarkDelegationMock->method('getIssuer')->willReturn('invalidOwnerId');
        $this->trustMarkOwnersClaimValueMock->method('getSubject')->willReturn('trustMarkOwnerId');

        $this->expectException(TrustMarkException::class);
        $this->expectExceptionMessage('Trust Mark Delegation Issuer');

        $this->sut()->validateTrustMarkDelegation(
            $this->trustMarkMock,
            $this->trustAnchorConfigurationMock,
        );
    }


    public function testValidateTrustMarkDelegationThrowsForInvalidTrustMarkIssuer(): void
    {
        $this->trustAnchorConfigurationMock->expects($this->once())
            ->method('getTrustMarkOwners')
            ->willReturn($this->trustMarkOwnersClaimBagMock);
        $this->trustMarkOwnersClaimBagMock->expects($this->once())
            ->method('get')
            ->with('trustMarkType')
            ->willReturn($this->trustMarkOwnersClaimValueMock);

        $this->trustMarkMock->method('getTrustMarkType')->willReturn('trustMarkType');
        $this->trustMarkMock->method('getDelegation')->willReturn('delegationToken');

        $this->trustMarkDelegationFactoryMock->expects($this->once())
            ->method('fromToken')
            ->with('delegationToken')
            ->willReturn($this->trustMarkDelegationMock);

        $this->trustMarkDelegationMock->expects($this->once())->method('verifyWithKeySet');

        $this->trustMarkDelegationMock->method('getIssuer')->willReturn('trustMarkOwnerId');
        $this->trustMarkOwnersClaimValueMock->method('getSubject')->willReturn('trustMarkOwnerId');

        $this->trustMarkMock->method('getIssuer')->willReturn('invalidTrustMarkIssuerId');
        $this->trustMarkDelegationMock->method('getSubject')->willReturn('trustMarkIssuerId');

        $this->expectException(TrustMarkException::class);
        $this->expectExceptionMessage('Trust Mark Issuer');

        $this->sut()->validateTrustMarkDelegation(
            $this->trustMarkMock,
            $this->trustAnchorConfigurationMock,
        );
    }


    public function testValidateTrustMarkDelegationThrowsForInvalidTrustMarkType(): void
    {
        $this->trustAnchorConfigurationMock->expects($this->once())
            ->method('getTrustMarkOwners')
            ->willReturn($this->trustMarkOwnersClaimBagMock);
        $this->trustMarkOwnersClaimBagMock->expects($this->once())
            ->method('get')
            ->with('trustMarkType')
            ->willReturn($this->trustMarkOwnersClaimValueMock);

        $this->trustMarkMock->method('getTrustMarkType')->willReturn('trustMarkType');
        $this->trustMarkMock->method('getDelegation')->willReturn('delegationToken');

        $this->trustMarkDelegationFactoryMock->expects($this->once())
            ->method('fromToken')
            ->with('delegationToken')
            ->willReturn($this->trustMarkDelegationMock);

        $this->trustMarkDelegationMock->expects($this->once())->method('verifyWithKeySet');

        $this->trustMarkDelegationMock->method('getIssuer')->willReturn('trustMarkOwnerId');
        $this->trustMarkOwnersClaimValueMock->method('getSubject')->willReturn('trustMarkOwnerId');

        $this->trustMarkMock->method('getIssuer')->willReturn('trustMarkIssuerId');
        $this->trustMarkDelegationMock->method('getSubject')->willReturn('trustMarkIssuerId');

        $this->trustMarkDelegationMock->method('getTrustMarkType')->willReturn('otherTrustMarkType');

        $this->expectException(TrustMarkException::class);
        $this->expectExceptionMessage('Trust Mark Type');

        $this->sut()->validateTrustMarkDelegation(
            $this->trustMarkMock,
            $this->trustAnchorConfigurationMock,
        );
    }


    public function testDoForTrustMarkValidatesTrustMarkIssuers(): void
    {
        $this->trustMarkMock->method('getTrustMarkType')->willReturn('trustMarkType');
        $this->trustMarkMock->method('getSubject')->willReturn('leafEntityId');
        $this->trustAnchorConfigurationMock->expects($this->once())->method('getTrustMarkIssuers');

        $this->sut()->doForTrustMark(
            $this->trustMarkMock,
            $this->leafEntityConfigurationMock,
            $this->trustAnchorConfigurationMock,
        );
    }


    public function testValidateTrustMarkIssuersPassesIfNoTrustMarkIssuersDefined(): void
    {
        $this->trustMarkMock->method('getTrustMarkType')->willReturn('trustMarkType');
        $this->trustMarkMock->method('getSubject')->willReturn('leafEntityId');
        $this->trustMarkIssuersClaimBagMock->expects($this->once())->method('get')
            ->with('trustMarkType')
            ->willReturn(null);
        $this->trustAnchorConfigurationMock->expects($this->once())->method('getTrustMarkIssuers')
            ->willReturn($this->trustMarkIssuersClaimBagMock);

        $this->trustMarkMock->expects($this->atLeastOnce())->method('getTrustMarkType');

        $this->sut()->validateTrustMarkIssuers(
            $this->trustMarkMock,
            $this->trustAnchorConfigurationMock,
        );
    }


    public function testValidateTrustMarkIssuersPassesForEmptyTrustMarkIssuers(): void
    {
        $this->trustMarkMock->method('getTrustMarkType')->willReturn('trustMarkType');
        $this->trustMarkMock->method('getSubject')->willReturn('leafEntityId');
        $this->trustMarkIssuersClaimValueMock->method('getTrustMarkIssuers')->willReturn([]);
        $this->trustMarkIssuersClaimBagMock->expects($this->once())->method('get')
            ->with('trustMarkType')
            ->willReturn($this->trustMarkIssuersClaimValueMock);
        $this->trustAnchorConfigurationMock->expects($this->once())->method('getTrustMarkIssuers')
            ->willReturn($this->trustMarkIssuersClaimBagMock);

        $this->trustMarkMock->expects($this->atLeastOnce())->method('getTrustMarkType');

        $this->sut()->validateTrustMarkIssuers(
            $this->trustMarkMock,
            $this->trustAnchorConfigurationMock,
        );
    }


    public function testValidateTrustMarkIssuersThrowsForIssuerNotAdvertisedByTrustAnchor(): void
    {
        $this->trustMarkMock->method('getTrustMarkType')->willReturn('trustMarkType');
        $this->trustMarkMock->method('getSubject')->willReturn('leafEntityId');
        $this->trustMarkIssuersClaimValueMock->method('getTrustMarkIssuers')
            ->willReturn(['https://example.com/trust-mark-issuer']);
        $this->trustMarkIssuersClaimBagMock->expects($this->once())->method('get')
            ->with('trustMarkType')
            ->willReturn($this->trustMarkIssuersClaimValueMock);
        $this->trustAnchorConfigurationMock->expects($this->once())->method('getTrustMarkIssuers')
            ->willReturn($this->trustMarkIssuersClaimBagMock);

        $this->expectException(TrustMarkException::class);
        $this->expectExceptionMessage('not issued by any');

        $this->sut()->validateTrustMarkIssuers(
            $this->trustMarkMock,
            $this->trustAnchorConfigurationMock,
        );
    }


    public function testValidateTrustMarkIssuersPassesForIssuerAdvertisedByTrustAnchor(): void
    {
        $this->trustMarkMock->method('getTrustMarkType')->willReturn('trustMarkType');
        $this->trustMarkMock->method('getSubject')->willReturn('leafEntityId');
        $this->trustMarkMock->method('getIssuer')->willReturn('trustMarkIssuerId');

        $this->trustMarkIssuersClaimValueMock->method('getTrustMarkIssuers')
            ->willReturn(['trustMarkIssuerId']);
        $this->trustMarkIssuersClaimBagMock->expects($this->once())->method('get')
            ->with('trustMarkType')
            ->willReturn($this->trustMarkIssuersClaimValueMock);
        $this->trustAnchorConfigurationMock->expects($this->once())->method('getTrustMarkIssuers')
            ->willReturn($this->trustMarkIssuersClaimBagMock);

        $this->sut()->validateTrustMarkIssuers(
            $this->trustMarkMock,
            $this->trustAnchorConfigurationMock,
        );
    }


    public function testShouldUseTrustMarkStatusForNonExpiringTrustMarks(): void
    {
        $trustMarkIssuerEntityConfiguration = $this->createStub(EntityStatement::class);

        $nonExpiringTrustMark = $this->createMock(TrustMark::class);
        $nonExpiringTrustMark->method('getExpirationTime')->willReturn(null);
        $this->assertTrue(
            $this->sut()->shouldUseTrustMarkStatusEndpoint(
                $nonExpiringTrustMark,
                $trustMarkIssuerEntityConfiguration,
                TrustMarkStatusEndpointUsagePolicyEnum::RequiredForNonExpiringTrustMarksOnly,
            ),
        );


        $expiringTrustMark = $this->createMock(TrustMark::class);
        $expiringTrustMark->method('getExpirationTime')->willReturn(time() + 100);
        $this->assertFalse(
            $this->sut()->shouldUseTrustMarkStatusEndpoint(
                $expiringTrustMark,
                $trustMarkIssuerEntityConfiguration,
                TrustMarkStatusEndpointUsagePolicyEnum::RequiredForNonExpiringTrustMarksOnly,
            ),
        );
    }


    public function testShouldUseTrustMarkStatusWhenEndpointIsAvailable(): void
    {
        $trustMarkIssuerEntityConfigurationWithEndpoint = $this->createMock(EntityStatement::class);
        $trustMarkIssuerEntityConfigurationWithEndpoint->method('getFederationTrustMarkStatusEndpoint')
            ->willReturn('https://example.com/trust-mark-status');

        $this->assertTrue(
            $this->sut()->shouldUseTrustMarkStatusEndpoint(
                $this->trustMarkMock,
                $trustMarkIssuerEntityConfigurationWithEndpoint,
                TrustMarkStatusEndpointUsagePolicyEnum::RequiredIfEndpointProvided,
            ),
        );

        $trustMarkIssuerEntityConfigurationWithoutEndpoint = $this->createMock(EntityStatement::class);
        $trustMarkIssuerEntityConfigurationWithoutEndpoint->method('getFederationTrustMarkStatusEndpoint')
            ->willReturn(null);

        $this->assertFalse(
            $this->sut()->shouldUseTrustMarkStatusEndpoint(
                $this->trustMarkMock,
                $trustMarkIssuerEntityConfigurationWithoutEndpoint,
                TrustMarkStatusEndpointUsagePolicyEnum::RequiredIfEndpointProvided,
            ),
        );
    }


    public function testShouldUseTrustMarkStatusForNonExpiringWhenEndpointIsAvailable(): void
    {
        $trustMarkIssuerEntityConfigurationWithEndpoint = $this->createMock(EntityStatement::class);
        $trustMarkIssuerEntityConfigurationWithEndpoint->method('getFederationTrustMarkStatusEndpoint')
            ->willReturn('https://example.com/trust-mark-status');

        $nonExpiringTrustMark = $this->createMock(TrustMark::class);
        $nonExpiringTrustMark->method('getExpirationTime')->willReturn(null);

        $this->assertTrue(
            $this->sut()->shouldUseTrustMarkStatusEndpoint(
                $nonExpiringTrustMark,
                $trustMarkIssuerEntityConfigurationWithEndpoint,
                TrustMarkStatusEndpointUsagePolicyEnum::RequiredIfEndpointProvidedForNonExpiringTrustMarksOnly,
            ),
        );

        $trustMarkIssuerEntityConfigurationWithoutEndpoint = $this->createMock(EntityStatement::class);
        $trustMarkIssuerEntityConfigurationWithoutEndpoint->method('getFederationTrustMarkStatusEndpoint')
            ->willReturn(null);

        $this->assertFalse(
            $this->sut()->shouldUseTrustMarkStatusEndpoint(
                $this->trustMarkMock,
                $trustMarkIssuerEntityConfigurationWithoutEndpoint,
                TrustMarkStatusEndpointUsagePolicyEnum::RequiredIfEndpointProvidedForNonExpiringTrustMarksOnly,
            ),
        );
    }


    /**
     * @return \Iterator<string, array{string, string}>
     */
    public static function statementOtherThanTheConfigurationOfTheTrustMarkIssuerProvider(): \Iterator
    {
        yield 'the configuration of another Entity' => ['anotherId', 'anotherId'];
        yield 'a statement of its own about another Entity' => ['trustMarkIssuerId', 'anotherId'];
        yield 'a statement of another Entity about it' => ['anotherId', 'trustMarkIssuerId'];
    }


    #[DataProvider('statementOtherThanTheConfigurationOfTheTrustMarkIssuerProvider')]
    public function testAsksNobodyButTheTrustMarkIssuerForTheStatus(string $issuer, string $subject): void
    {
        $this->trustMarkMock->method('getIssuer')->willReturn('trustMarkIssuerId');
        $entityStatement = $this->createStub(EntityStatement::class);
        $entityStatement->method('getIssuer')->willReturn($issuer);
        $entityStatement->method('getSubject')->willReturn($subject);
        $this->trustMarkStatusResponseFetcherMock->expects($this->never())
            ->method('fromFederationTrustMarkStatusEndpoint');

        $this->expectException(TrustMarkException::class);
        $this->expectExceptionMessage('issued by "trustMarkIssuerId"');

        $this->sut()->validateUsingTrustMarkStatusEndpoint($this->trustMarkMock, $entityStatement);
    }


    public function testValidateUsingTrustMarkStatusEndpointThrowsOnFetchError(): void
    {
        $this->trustMarkMock->method('getIssuer')->willReturn('trustMarkIssuerId');
        $this->trustMarkStatusResponseFetcherMock->method('fromFederationTrustMarkStatusEndpoint')
            ->willThrowException(new FetchException('error'));

        $this->expectException(TrustMarkException::class);
        $this->expectExceptionMessage('Error fetching Trust Mark Status');

        $this->sut()->validateUsingTrustMarkStatusEndpoint(
            $this->trustMarkMock,
            $this->trustMarkIssuerConfigurationMock,
        );
    }


    public function testValidateUsingTrustMarkStatusEndpointThrowsOnInvalidTrustMarkStatus(): void
    {
        $this->trustMarkMock->method('getIssuer')->willReturn('trustMarkIssuerId');
        $this->trustMarkStatusResponseFetcherMock->method('fromFederationTrustMarkStatusEndpoint')
            ->willReturn($this->trustMarkStatusResponseMock);
        $this->trustMarkStatusResponseMock->method('getStatus')
            ->willReturn('invalid'); // From the spec

        $this->expectException(TrustMarkStatusException::class);
        $this->expectExceptionMessage('not valid');

        $this->sut()->validateUsingTrustMarkStatusEndpoint(
            $this->trustMarkMock,
            $this->trustMarkIssuerConfigurationMock,
        );
    }


    public function testValidateUsingTrustMarkStatusThrowsOnCustomStatus(): void
    {
        $this->trustMarkMock->method('getIssuer')->willReturn('trustMarkIssuerId');
        $this->trustMarkStatusResponseFetcherMock->method('fromFederationTrustMarkStatusEndpoint')
            ->willReturn($this->trustMarkStatusResponseMock);
        $this->trustMarkStatusResponseMock->method('getStatus')
            ->willReturn('custom-status'); // Not from the spec

        $this->expectException(TrustMarkStatusException::class);
        $this->expectExceptionMessage('not valid');

        $this->sut()->validateUsingTrustMarkStatusEndpoint(
            $this->trustMarkMock,
            $this->trustMarkIssuerConfigurationMock,
        );
    }


    public function testValidateUsingTrustMarkStatusPassesOnCustomValidTrustMarkStatus(): void
    {
        $this->trustMarkMock->method('getIssuer')->willReturn('trustMarkIssuerId');
        $this->trustMarkStatusResponseFetcherMock->method('fromFederationTrustMarkStatusEndpoint')
            ->willReturn($this->trustMarkStatusResponseMock);
        $this->trustMarkStatusResponseMock->expects($this->atLeastOnce())
            ->method('getStatus')
            ->willReturn('custom-status'); // Not from the spec

        $this->sut()->validateUsingTrustMarkStatusEndpoint(
            $this->trustMarkMock,
            $this->trustMarkIssuerConfigurationMock,
            ['custom-status'],
        );
    }


    public function testValidateUsingTrustMarkStatusThrowsOnInvalidCustomStatus(): void
    {
        $this->trustMarkMock->method('getIssuer')->willReturn('trustMarkIssuerId');
        $this->trustMarkStatusResponseFetcherMock->method('fromFederationTrustMarkStatusEndpoint')
            ->willReturn($this->trustMarkStatusResponseMock);
        $this->trustMarkStatusResponseMock->method('getStatus')
            ->willReturn('invalid-custom-status'); // Not from the spec

        $this->expectException(TrustMarkStatusException::class);
        $this->expectExceptionMessage('not valid');

        $this->sut()->validateUsingTrustMarkStatusEndpoint(
            $this->trustMarkMock,
            $this->trustMarkIssuerConfigurationMock,
            ['custom-status'],
        );
    }
}
