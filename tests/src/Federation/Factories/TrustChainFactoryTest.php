<?php

declare(strict_types=1);

namespace SimpleSAML\Test\OpenID\Federation\Factories;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use SimpleSAML\OpenID\Decorators\DateIntervalDecorator;
use SimpleSAML\OpenID\Exceptions\TrustChainException;
use SimpleSAML\OpenID\Federation\EntityStatement;
use SimpleSAML\OpenID\Federation\Factories\EntityStatementFactory;
use SimpleSAML\OpenID\Federation\Factories\TrustChainFactory;
use SimpleSAML\OpenID\Federation\MetadataPolicyApplicator;
use SimpleSAML\OpenID\Federation\MetadataPolicyResolver;
use SimpleSAML\OpenID\Federation\TrustChain;
use SimpleSAML\OpenID\Helpers;

#[CoversClass(TrustChainFactory::class)]
#[UsesClass(TrustChain::class)]
final class TrustChainFactoryTest extends TestCase
{
    protected MockObject $entityStatementFactoryMock;

    /**
     * @var \PHPUnit\Framework\MockObject\Stub&\SimpleSAML\OpenID\Decorators\DateIntervalDecorator
     */
    protected \PHPUnit\Framework\MockObject\Stub $timestampValidationLeewayMock;

    /**
     * @var \PHPUnit\Framework\MockObject\Stub&\SimpleSAML\OpenID\Federation\MetadataPolicyResolver
     */
    protected \PHPUnit\Framework\MockObject\Stub $metadataPolicyResolverMock;

    /**
     * @var \PHPUnit\Framework\MockObject\Stub&\SimpleSAML\OpenID\Federation\MetadataPolicyApplicator
     */
    protected \PHPUnit\Framework\MockObject\Stub $metadataPolicyApplicatorMock;

    /**
     * @var \PHPUnit\Framework\MockObject\Stub&\SimpleSAML\OpenID\Helpers
     */
    protected \PHPUnit\Framework\MockObject\Stub $helpersMock;


    protected function setUp(): void
    {
        $this->entityStatementFactoryMock = $this->createMock(EntityStatementFactory::class);
        $this->timestampValidationLeewayMock = $this->createStub(DateIntervalDecorator::class);
        $this->metadataPolicyResolverMock = $this->createStub(MetadataPolicyResolver::class);
        $this->metadataPolicyApplicatorMock = $this->createStub(MetadataPolicyApplicator::class);
        $this->helpersMock = $this->createStub(Helpers::class);
    }


    protected function sut(
        ?EntityStatementFactory $entityStatementFactory = null,
        ?DateIntervalDecorator $timestampValidationLeewayMock = null,
        ?MetadataPolicyResolver $metadataPolicyResolver = null,
        ?MetadataPolicyApplicator $metadataPolicyApplicator = null,
        ?Helpers $helpers = null,
    ): TrustChainFactory {
        $entityStatementFactory ??= $this->entityStatementFactoryMock;
        $timestampValidationLeewayMock ??= $this->timestampValidationLeewayMock;
        $metadataPolicyResolver ??= $this->metadataPolicyResolverMock;
        $metadataPolicyApplicator ??= $this->metadataPolicyApplicatorMock;
        $helpers ??= $this->helpersMock;

        return new TrustChainFactory(
            $entityStatementFactory,
            $timestampValidationLeewayMock,
            $metadataPolicyResolver,
            $metadataPolicyApplicator,
            $helpers,
        );
    }


    public function testCanCreateInstance(): void
    {
        $this->assertInstanceOf(TrustChainFactory::class, $this->sut());
    }


    public function testCanBuildEmptyTrustChain(): void
    {
        $this->assertInstanceOf(TrustChain::class, $this->sut()->empty());
    }


    public function testCanBuildFromStatements(): void
    {
        $expirationTime = time() + 60;

        $leaf = $this->createMock(EntityStatement::class);
        $leaf->method('isConfiguration')->willReturn(true);
        $leaf->method('getExpirationTime')->willReturn($expirationTime);

        $subordinate = $this->createMock(EntityStatement::class);
        $subordinate->method('isConfiguration')->willReturn(false);
        $subordinate->method('getExpirationTime')->willReturn($expirationTime);

        $trustAnchor = $this->createMock(EntityStatement::class);
        $trustAnchor->method('isConfiguration')->willReturn(true);
        $trustAnchor->method('getExpirationTime')->willReturn($expirationTime);

        $trustChain = $this->sut()->fromStatements($leaf, $subordinate, $trustAnchor);
        $this->assertInstanceOf(TrustChain::class, $trustChain);
        $this->assertFalse($trustChain->isEmpty());
    }


    public function testBuildFromStatementsThrowsForLessThanThreeEntityStatements(): void
    {
        $expirationTime = time() + 60;

        $leaf = $this->createMock(EntityStatement::class);
        $leaf->method('isConfiguration')->willReturn(true);
        $leaf->method('getExpirationTime')->willReturn($expirationTime);

        $subordinate = $this->createMock(EntityStatement::class);
        $subordinate->method('isConfiguration')->willReturn(false);
        $subordinate->method('getExpirationTime')->willReturn($expirationTime);

        $this->expectException(TrustChainException::class);
        $this->expectExceptionMessage('at least');

        $this->sut()->fromStatements($leaf, $subordinate);
    }


    public function testCanBuildFromTokens(): void
    {
        $expirationTime = time() + 60;

        $leaf = $this->createMock(EntityStatement::class);
        $leaf->method('isConfiguration')->willReturn(true);
        $leaf->method('getExpirationTime')->willReturn($expirationTime);

        $subordinate = $this->createMock(EntityStatement::class);
        $subordinate->method('isConfiguration')->willReturn(false);
        $subordinate->method('getExpirationTime')->willReturn($expirationTime);

        $trustAnchor = $this->createMock(EntityStatement::class);
        $trustAnchor->method('isConfiguration')->willReturn(true);
        $trustAnchor->method('getExpirationTime')->willReturn($expirationTime);

        $this->entityStatementFactoryMock->expects($this->exactly(3))
            ->method('fromToken')
            ->willReturnOnConsecutiveCalls($leaf, $subordinate, $trustAnchor);

        $this->assertInstanceOf(
            TrustChain::class,
            $this->sut()->fromTokens('token', 'token2', 'tokent3'),
        );
    }


    /**
     * @return array{\SimpleSAML\OpenID\Federation\EntityStatement&\PHPUnit\Framework\MockObject\MockObject,
     *     \SimpleSAML\OpenID\Federation\EntityStatement&\PHPUnit\Framework\MockObject\MockObject,
     *     \SimpleSAML\OpenID\Federation\EntityStatement&\PHPUnit\Framework\MockObject\MockObject}
     */
    protected function chainEndingIn(string $trustAnchorId): array
    {
        $statements = [];

        foreach ([['l', 'l'], [$trustAnchorId, 'l'], [$trustAnchorId, $trustAnchorId]] as [$issuer, $subject]) {
            $statement = $this->createMock(EntityStatement::class);
            $statement->method('getIssuer')->willReturn($issuer);
            $statement->method('getSubject')->willReturn($subject);
            $statement->method('isConfiguration')->willReturn($issuer === $subject);
            $statement->method('getExpirationTime')->willReturn(time() + 60);
            $statements[] = $statement;
        }

        return $statements;
    }


    public function testVerifiesTheTrustAnchorWithTheGivenKeys(): void
    {
        $trustAnchorJwks = ['keys' => [['kid' => 'known']]];
        $statements = $this->chainEndingIn('t');
        $verifiedWith = [];
        foreach ($statements as $index => $statement) {
            $statement->method('verifyWithKeySet')->willReturnCallback(
                function (?array $jwks = null) use (&$verifiedWith, $index): void {
                    $verifiedWith[$index][] = $jwks;
                },
            );
        }

        $this->entityStatementFactoryMock->expects($this->exactly(3))
            ->method('fromToken')
            ->willReturnOnConsecutiveCalls(...$statements);

        $trustChain = $this->sut()->fromTokensForTrustAnchor('t', $trustAnchorJwks, 'token', 'token2', 'token3');

        $this->assertSame($statements[2], $trustChain->getResolvedTrustAnchor());
        // Its configuration with its own keys, as any configuration in a chain, and with the known ones.
        $this->assertSame([null, $trustAnchorJwks], $verifiedWith[2]);
        // The statement it made with the keys in its configuration, none in this test, and with the known ones.
        $this->assertSame([[], $trustAnchorJwks], $verifiedWith[1]);
        $this->assertNotContains($trustAnchorJwks, $verifiedWith[0]);
    }


    public function testCanBuildTheChainOfTheTrustAnchorItself(): void
    {
        $trustAnchorJwks = ['keys' => [['kid' => 'known']]];
        $trustAnchor = $this->chainEndingIn('t')[2];
        $trustAnchor->expects($this->exactly(2))->method('verifyWithKeySet');
        $this->entityStatementFactoryMock->expects($this->once())->method('fromToken')->with('token')
            ->willReturn($trustAnchor);

        // As from a JSON object, whose keys are not to be taken for parameter names.
        $trustChain = $this->sut()->fromTokensForTrustAnchor('t', $trustAnchorJwks, ...['key' => 'token']);

        $this->assertSame($trustAnchor, $trustChain->getResolvedLeaf());
        $this->assertSame(1, $trustChain->getResolvedLength());
    }


    public function testRefusesAChainWhichComesBackToAnEntity(): void
    {
        [$leaf, $aboutLeaf, $trustAnchor] = $this->chainEndingIn('t');
        // The Trust Anchor about the leaf, the leaf about the Trust Anchor, and the Trust Anchor about the leaf again.
        $aboutTrustAnchor = $this->createMock(EntityStatement::class);
        $aboutTrustAnchor->method('getIssuer')->willReturn('l');
        $aboutTrustAnchor->method('getSubject')->willReturn('t');
        $aboutTrustAnchor->method('isConfiguration')->willReturn(false);
        $aboutTrustAnchor->method('getExpirationTime')->willReturn(time() + 60);

        $this->expectException(TrustChainException::class);
        $this->expectExceptionMessage('loop');

        $this->sut()->fromStatementsForTrustAnchor(
            't',
            ['keys' => []],
            $leaf,
            $aboutLeaf,
            $aboutTrustAnchor,
            $aboutLeaf,
            $trustAnchor,
        );
    }


    public function testRefusesAChainOfAnotherTrustAnchor(): void
    {
        $this->expectException(TrustChainException::class);
        $this->expectExceptionMessage('ends in other, not in t');

        $this->sut()->fromStatementsForTrustAnchor('t', ['keys' => []], ...$this->chainEndingIn('other'));
    }


    public function testCanBuildForTrustAnchor(): void
    {
        $expirationTime = time() + 60;

        $trustAnchor = $this->createMock(EntityStatement::class);
        $trustAnchor->method('isConfiguration')->willReturn(true);
        $trustAnchor->method('getExpirationTime')->willReturn($expirationTime);

        $this->assertInstanceOf(
            TrustChain::class,
            $this->sut()->forTrustAnchor($trustAnchor),
        );
    }
}
