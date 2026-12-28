<?php

declare(strict_types=1);

namespace SimpleSAML\Test\OpenID\Federation;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use SimpleSAML\OpenID\Codebooks\EntityTypesEnum;
use SimpleSAML\OpenID\Exceptions\MetadataPolicyException;
use SimpleSAML\OpenID\Exceptions\TrustChainException;
use SimpleSAML\OpenID\Federation\EntityStatement;
use SimpleSAML\OpenID\Federation\TrustChain;
use SimpleSAML\OpenID\Federation\TrustChainBag;

#[CoversClass(TrustChainBag::class)]
final class TrustChainBagTest extends TestCase
{
    /**
     * @var \PHPUnit\Framework\MockObject\Stub&\SimpleSAML\OpenID\Federation\TrustChain
     */
    protected \PHPUnit\Framework\MockObject\Stub $trustChainMock;


    protected function setUp(): void
    {
        $this->trustChainMock = $this->createStub(TrustChain::class);
    }


    protected function sut(
        ?TrustChain $trustChain = null,
    ): TrustChainBag {
        $trustChain ??= $this->trustChainMock;

        return new TrustChainBag($trustChain);
    }


    public function testCanCreateInstance(): void
    {
        $this->assertInstanceOf(TrustChainBag::class, $this->sut());
    }


    public function testCanAdd(): void
    {
        $sut = $this->sut();
        $this->assertCount(1, $sut->getAll());
        $sut->add($this->trustChainMock);
        $this->assertCount(2, $sut->getAll());
    }


    public function testCanGetShortest(): void
    {
        $shortest = $this->createMock(TrustChain::class);
        $shortest->method('getResolvedLength')->willReturn(2);
        $mid = $this->createMock(TrustChain::class);
        $mid->method('getResolvedLength')->willReturn(3);
        $longest = $this->createMock(TrustChain::class);
        $longest->method('getResolvedLength')->willReturn(4);

        $sut = $this->sut($longest);

        $this->assertCount(1, $sut->getAll());
        $this->assertSame(4, $sut->getShortest()->getResolvedLength());

        $sut->add($mid);
        $this->assertCount(2, $sut->getAll());
        $this->assertSame(3, $sut->getShortest()->getResolvedLength());

        $sut->add($shortest);
        $this->assertCount(3, $sut->getAll());
        $this->assertSame(2, $sut->getShortest()->getResolvedLength());
    }


    public function testCanBeLimitedToTheChainsWithMetadataOfAnEntityType(): void
    {
        $metadata = ['client_name' => 'RP'];
        $leftOut = $this->createMock(TrustChain::class);
        $leftOut->method('getResolvedLength')->willReturn(3);
        $leftOut->method('getResolvedMetadata')->willReturn(null);
        $invalid = $this->createMock(TrustChain::class);
        $invalid->method('getResolvedLength')->willReturn(4);
        $invalid->method('getResolvedMetadata')->willThrowException(new MetadataPolicyException('Error.'));
        $resolved = new \ArrayObject();
        $longer = $this->createMock(TrustChain::class);
        $longer->method('getResolvedLength')->willReturn(6);
        $longer->method('getResolvedMetadata')->willReturnCallback(
            static function () use ($resolved): array {
                $resolved->append('longer');

                return [];
            },
        );
        $usable = $this->createMock(TrustChain::class);
        $usable->method('getResolvedLength')->willReturn(5);
        $usable->method('getResolvedMetadata')->willReturnCallback(
            static fn(EntityTypesEnum $entityType): ?array =>
                $entityType === EntityTypesEnum::OpenIdRelyingParty ? $metadata : null,
        );
        $expired = $this->createMock(TrustChain::class);
        $expired->method('getResolvedLength')->willReturn(2);
        $expired->method('getResolvedMetadata')->willReturn($metadata);
        // It expires while the policies of the others are applied.
        $expired->method('validateExpirationTime')->willReturnCallback(
            static function () use ($resolved): void {
                if (count($resolved) > 0) {
                    throw new TrustChainException('Expired.');
                }
            },
        );
        $sut = new TrustChainBag($expired, $leftOut, $invalid, $longer, $usable);

        $this->assertSame(
            [$usable, $longer],
            $sut->forEntityType(EntityTypesEnum::OpenIdRelyingParty)?->getAll(),
        );
        $this->assertSame([$longer], $sut->forEntityType(EntityTypesEnum::OpenIdProvider)?->getAll());
        $this->assertSame([$expired, $leftOut, $invalid, $usable, $longer], $sut->getAll());
        $this->assertNotInstanceOf(
            TrustChainBag::class,
            (new TrustChainBag($leftOut, $invalid))->forEntityType(EntityTypesEnum::OpenIdRelyingParty),
        );
    }


    public function testCanGetShortestByTrustAnchorPriority(): void
    {
        $trustAnchor1 = $this->createMock(EntityStatement::class);
        $trustAnchor1->method('getIssuer')->willReturn('ta1');
        $chain1 = $this->createMock(TrustChain::class);
        $chain1->method('getResolvedTrustAnchor')->willReturn($trustAnchor1);
        $chain1->method('getResolvedLength')->willReturn(2);

        $trustAnchor2 = $this->createMock(EntityStatement::class);
        $trustAnchor2->method('getIssuer')->willReturn('ta2');
        $chain2 = $this->createMock(TrustChain::class);
        $chain2->method('getResolvedTrustAnchor')->willReturn($trustAnchor2);
        $chain2->method('getResolvedLength')->willReturn(3);

        $sut = $this->sut($chain2);
        $sut->add($chain1);

        $this->assertSame($chain1, $sut->getShortestByTrustAnchorPriority('ta1'));
        $this->assertSame('ta1', $sut->getShortestByTrustAnchorPriority('ta1', 'ta2')
                ->getResolvedTrustAnchor()->getIssuer());

        $this->assertSame($chain2, $sut->getShortestByTrustAnchorPriority('ta2'));
        $this->assertSame('ta2', $sut->getShortestByTrustAnchorPriority('ta2', 'ta1')
                ->getResolvedTrustAnchor()->getIssuer());

        // Can get chain even if some trust anchors are unknown.
        $this->assertSame($chain2, $sut->getShortestByTrustAnchorPriority('unknown', 'ta2'));
        $this->assertSame('ta2', $sut->getShortestByTrustAnchorPriority('unknown', 'ta2', 'ta1')
                ->getResolvedTrustAnchor()->getIssuer());

        // Returns null if Trust Anchor is unknown.
        $this->assertNotInstanceOf(TrustChain::class, $sut->getShortestByTrustAnchorPriority('unknown'));
    }


    public function testCanGetCount(): void
    {
        $this->assertSame(1, $this->sut()->getCount());
    }
}
