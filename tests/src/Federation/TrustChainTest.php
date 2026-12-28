<?php

declare(strict_types=1);

namespace SimpleSAML\Test\OpenID\Federation;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use SimpleSAML\OpenID\Codebooks\EntityTypesEnum;
use SimpleSAML\OpenID\Codebooks\MetadataPolicyOperatorsEnum;
use SimpleSAML\OpenID\Decorators\DateIntervalDecorator;
use SimpleSAML\OpenID\Exceptions\EntityStatementException;
use SimpleSAML\OpenID\Exceptions\JwsException;
use SimpleSAML\OpenID\Exceptions\MetadataPolicyException;
use SimpleSAML\OpenID\Exceptions\TrustChainException;
use SimpleSAML\OpenID\Federation\Claims\ConstraintsClaimValue;
use SimpleSAML\OpenID\Federation\Claims\NamingConstraintsClaimValue;
use SimpleSAML\OpenID\Federation\EntityStatement;
use SimpleSAML\OpenID\Federation\MetadataPolicyApplicator;
use SimpleSAML\OpenID\Federation\MetadataPolicyResolver;
use SimpleSAML\OpenID\Federation\TrustChain;
use SimpleSAML\OpenID\Helpers;
use SimpleSAML\OpenID\Utils\ValueFormatter;
use SimpleSAML\OpenID\ValueAbstracts\JwksClaim;

#[CoversClass(TrustChain::class)]
#[UsesClass(ConstraintsClaimValue::class)]
#[UsesClass(NamingConstraintsClaimValue::class)]
#[UsesClass(MetadataPolicyOperatorsEnum::class)]
#[UsesClass(MetadataPolicyResolver::class)]
#[UsesClass(ValueFormatter::class)]
final class TrustChainTest extends TestCase
{
    /**
     * @var \PHPUnit\Framework\MockObject\Stub&\SimpleSAML\OpenID\Decorators\DateIntervalDecorator
     */
    protected \PHPUnit\Framework\MockObject\Stub $timestampValidationLeewayDecoratorMock;

    /**
     * @var \PHPUnit\Framework\MockObject\Stub&\SimpleSAML\OpenID\Helpers
     */
    protected \PHPUnit\Framework\MockObject\Stub $helpersMock;

    protected MockObject $metadataPolicyResolverMock;

    protected MockObject $metadataPolicyApplicatorMock;

    protected MockObject $leafMock;

    protected MockObject $subordinateMock;

    protected MockObject $trustAnchorMock;

    protected int $expirationTime;


    protected function setUp(): void
    {
        $this->timestampValidationLeewayDecoratorMock = $this->createStub(DateIntervalDecorator::class);
        $this->metadataPolicyResolverMock = $this->createMock(MetadataPolicyResolver::class);
        $this->metadataPolicyApplicatorMock = $this->createMock(MetadataPolicyApplicator::class);
        $this->helpersMock = $this->createStub(Helpers::class);

        $this->expirationTime = time() + 60;
        $this->leafMock = $this->createMock(EntityStatement::class);
        $this->leafMock->method('isConfiguration')->willReturn(true);
        $this->leafMock->method('getExpirationTime')->willReturn($this->expirationTime);

        $this->subordinateMock = $this->createMock(EntityStatement::class);
        $this->subordinateMock->method('isConfiguration')->willReturn(false);
        $this->subordinateMock->method('getExpirationTime')->willReturn($this->expirationTime);

        $this->trustAnchorMock = $this->createMock(EntityStatement::class);
        $this->trustAnchorMock->method('isConfiguration')->willReturn(true);
        $this->trustAnchorMock->method('getExpirationTime')->willReturn($this->expirationTime);
    }


    /**
     * For a test in which it makes no difference which Entities the statements are about.
     */
    protected function nameEntities(): void
    {
        foreach (['l' => $this->leafMock, 't' => $this->trustAnchorMock] as $entityId => $configurationMock) {
            $configurationMock->method('getIssuer')->willReturn($entityId);
            $configurationMock->method('getSubject')->willReturn($entityId);
        }

        $this->subordinateMock->method('getIssuer')->willReturn('t');
        $this->subordinateMock->method('getSubject')->willReturn('l');
    }


    protected function sut(
        ?DateIntervalDecorator $timestampValidationLeewayDecorator = null,
        ?MetadataPolicyResolver $metadataPolicyResolver = null,
        ?MetadataPolicyApplicator $metadataPolicyApplicator = null,
        ?Helpers $helpers = null,
    ): TrustChain {
        $timestampValidationLeewayDecorator ??= $this->timestampValidationLeewayDecoratorMock;
        $metadataPolicyResolver ??= $this->metadataPolicyResolverMock;
        $metadataPolicyApplicator ??= $this->metadataPolicyApplicatorMock;
        $helpers ??= $this->helpersMock;

        return new TrustChain(
            $timestampValidationLeewayDecorator,
            $metadataPolicyResolver,
            $metadataPolicyApplicator,
            $helpers,
        );
    }


    /**
     * A key set of two keys, as during a key rollover, so that passing on only part of a set is told apart.
     *
     * @return array{keys: list<array<string, string>>}
     */
    protected function twoKeyJwks(string $kidPrefix): array
    {
        return ['keys' => [
            ['kty' => 'EC', 'kid' => $kidPrefix . '-current', 'crv' => 'P-256'],
            ['kty' => 'EC', 'kid' => $kidPrefix . '-next', 'crv' => 'P-256'],
        ]];
    }


    public function testCanCreateInstance(): void
    {
        $this->assertInstanceOf(TrustChain::class, $this->sut());
    }


    public function testCanCheckIfEmpty(): void
    {
        $this->assertTrue($this->sut()->isEmpty());
        $this->assertEmpty($this->sut()->getEntities());
    }


    public function testCanCreateBasicTrustChain(): void
    {
        $this->nameEntities();

        $sut = $this->sut();
        $sut->addLeaf($this->leafMock);
        $sut->addSubordinate($this->subordinateMock);
        $sut->addTrustAnchor($this->trustAnchorMock);

        $this->assertFalse($sut->isEmpty());
        $this->assertCount(3, $sut->getEntities());
        $this->assertSame(3, $sut->getResolvedLength());
        $this->assertNotEmpty($sut->jsonSerialize());
        $this->assertSame($this->expirationTime, $sut->getResolvedExpirationTime());
        $this->assertSame($this->leafMock, $sut->getResolvedLeaf());
        $this->assertSame($this->subordinateMock, $sut->getResolvedImmediateSuperior());
        $this->assertSame($this->trustAnchorMock, $sut->getResolvedTrustAnchor());
        $this->assertNull($sut->getResolvedMetadata(EntityTypesEnum::OpenIdRelyingParty));
    }


    public function testCanCreateTrustChainForTrustAnchorOnly(): void
    {
        $sut = $this->sut();
        $sut->addForTrustAnchorOnly($this->trustAnchorMock);

        $this->assertFalse($sut->isEmpty());
        $this->assertCount(1, $sut->getEntities());
        $this->assertSame(1, $sut->getResolvedLength());
        $this->assertNotEmpty($sut->jsonSerialize());
        $this->assertSame($this->expirationTime, $sut->getResolvedExpirationTime());
        $this->assertSame($this->trustAnchorMock, $sut->getResolvedLeaf());
        $this->assertSame($this->trustAnchorMock, $sut->getResolvedTrustAnchor());
        $this->assertNotInstanceOf(EntityStatement::class, $sut->getResolvedImmediateSuperior());
        $this->assertNull($sut->getResolvedMetadata(EntityTypesEnum::OpenIdRelyingParty));
    }


    public function testThrowsForNonConfigurationStatementForLeaf(): void
    {
        $this->expectException(EntityStatementException::class);
        $this->expectExceptionMessage('Configuration');

        $this->sut()->addLeaf($this->subordinateMock);
    }


    public function testThrowsForConfigurationStatementForSubordinate(): void
    {
        $this->expectException(EntityStatementException::class);
        $this->expectExceptionMessage('Subordinate');

        $sut = $this->sut();
        $sut->addLeaf($this->leafMock);
        $sut->addSubordinate($this->leafMock);
    }


    public function testThrowsForInvalidSubordinateSubject(): void
    {
        $this->expectException(EntityStatementException::class);
        $this->expectExceptionMessage('Subordinate');

        $this->subordinateMock->method('getSubject')->willReturn('something-different');

        $sut = $this->sut();
        $sut->addLeaf($this->leafMock);
        $sut->addSubordinate($this->subordinateMock);
    }


    public function testVerifiesStatementBelowTrustAnchorWithTrustAnchorKeys(): void
    {
        $trustAnchorId = 'https://trust-anchor.example.org';
        $trustAnchorJwks = $this->twoKeyJwks('trust-anchor');
        $subordinateJwks = $this->twoKeyJwks('leaf');

        $trustAnchorJwksClaim = $this->createStub(JwksClaim::class);
        $trustAnchorJwksClaim->method('getValue')->willReturn($trustAnchorJwks);
        $subordinateJwksClaim = $this->createStub(JwksClaim::class);
        $subordinateJwksClaim->method('getValue')->willReturn($subordinateJwks);

        $this->subordinateMock->method('getIssuer')->willReturn($trustAnchorId);
        $this->subordinateMock->method('getJwks')->willReturn($subordinateJwksClaim);
        $this->trustAnchorMock->method('getIssuer')->willReturn($trustAnchorId);
        $this->trustAnchorMock->method('getSubject')->willReturn($trustAnchorId);
        $this->trustAnchorMock->method('getJwks')->willReturn($trustAnchorJwksClaim);

        // The statement below the Trust Anchor is verified with the Trust Anchor's keys, not with the keys it
        // carries itself, which are those of its subject.
        $this->subordinateMock->expects($this->once())->method('verifyWithKeyNamedInHeader')->with($trustAnchorJwks);

        $sut = $this->sut();
        $sut->addLeaf($this->leafMock);
        $sut->addSubordinate($this->subordinateMock);
        $sut->addTrustAnchor($this->trustAnchorMock);

        $this->assertSame($this->trustAnchorMock, $sut->getResolvedTrustAnchor());
    }


    public function testVerifiesStatementDirectlyBelowTrustAnchorInLongerChain(): void
    {
        $intermediateId = 'https://intermediate.example.org';
        $trustAnchorId = 'https://trust-anchor.example.org';
        $leafOwnJwks = $this->twoKeyJwks('leaf-own');
        $leafJwks = $this->twoKeyJwks('leaf');
        $intermediateJwks = $this->twoKeyJwks('intermediate');
        $trustAnchorJwks = $this->twoKeyJwks('trust-anchor');

        $leafOwnJwksClaim = $this->createStub(JwksClaim::class);
        $leafOwnJwksClaim->method('getValue')->willReturn($leafOwnJwks);
        $this->leafMock->method('getJwks')->willReturn($leafOwnJwksClaim);

        // The intermediate's statement about the leaf, carrying the leaf's keys.
        $leafJwksClaim = $this->createStub(JwksClaim::class);
        $leafJwksClaim->method('getValue')->willReturn($leafJwks);
        $this->subordinateMock->method('getIssuer')->willReturn($intermediateId);
        $this->subordinateMock->method('getJwks')->willReturn($leafJwksClaim);

        // The Trust Anchor's statement about the intermediate, carrying the intermediate's keys.
        $intermediateJwksClaim = $this->createStub(JwksClaim::class);
        $intermediateJwksClaim->method('getValue')->willReturn($intermediateJwks);
        $trustAnchorStatementMock = $this->createMock(EntityStatement::class);
        $trustAnchorStatementMock->method('isConfiguration')->willReturn(false);
        $trustAnchorStatementMock->method('getExpirationTime')->willReturn($this->expirationTime);
        $trustAnchorStatementMock->method('getSubject')->willReturn($intermediateId);
        $trustAnchorStatementMock->method('getIssuer')->willReturn($trustAnchorId);
        $trustAnchorStatementMock->method('getJwks')->willReturn($intermediateJwksClaim);

        $trustAnchorJwksClaim = $this->createStub(JwksClaim::class);
        $trustAnchorJwksClaim->method('getValue')->willReturn($trustAnchorJwks);
        $this->trustAnchorMock->method('getIssuer')->willReturn($trustAnchorId);
        $this->trustAnchorMock->method('getSubject')->willReturn($trustAnchorId);
        $this->trustAnchorMock->method('getJwks')->willReturn($trustAnchorJwksClaim);

        // Each statement is verified with the keys stated by the one above it: the Trust Anchor's keys verify the
        // statement directly below the Trust Anchor, not the immediate superior's statement about the leaf.
        $this->subordinateMock->expects($this->once())->method('verifyWithKeySet')->with($intermediateJwks);
        $trustAnchorStatementMock->expects($this->once())->method('verifyWithKeyNamedInHeader')->with($trustAnchorJwks);

        // The leaf is verified twice: with its own keys, then with the keys its immediate superior states for it.
        $leafKeySets = [];
        $this->leafMock->expects($this->exactly(2))->method('verifyWithKeySet')
            ->willReturnCallback(static function (?array $jwks = null) use (&$leafKeySets): void {
                $leafKeySets[] = $jwks;
            });

        $sut = $this->sut();
        $sut->addLeaf($this->leafMock);
        $sut->addSubordinate($this->subordinateMock);
        $sut->addSubordinate($trustAnchorStatementMock);
        $sut->addTrustAnchor($this->trustAnchorMock);

        $this->assertCount(2, $leafKeySets);
        $this->assertContains($leafKeySets[0], [null, $leafOwnJwks]);
        $this->assertSame($leafJwks, $leafKeySets[1]);
        $this->assertSame(4, $sut->getResolvedLength());
        $this->assertSame($this->trustAnchorMock, $sut->getResolvedTrustAnchor());
    }


    public function testThrowsForTrustAnchorConfigurationNotVerifiedWithItsOwnKeys(): void
    {
        $this->nameEntities();

        $trustAnchorJwks = $this->twoKeyJwks('trust-anchor');
        $trustAnchorJwksClaim = $this->createStub(JwksClaim::class);
        $trustAnchorJwksClaim->method('getValue')->willReturn($trustAnchorJwks);
        $this->trustAnchorMock->method('getJwks')->willReturn($trustAnchorJwksClaim);

        // Verified with its own keys, whether they are left to the default (null) or passed explicitly.
        $this->trustAnchorMock->expects($this->once())->method('verifyWithKeySet')
            ->with($this->logicalOr($this->isNull(), $this->identicalTo($trustAnchorJwks)))
            ->willThrowException(new JwsException('Could not verify JWS signature.'));
        $this->subordinateMock->expects($this->never())->method('verifyWithKeySet');

        $sut = $this->sut();
        $sut->addLeaf($this->leafMock);
        $sut->addSubordinate($this->subordinateMock);

        try {
            $sut->addTrustAnchor($this->trustAnchorMock);
            $this->fail('A Trust Anchor configuration which does not verify with its own keys was accepted.');
        } catch (JwsException $jwsException) {
            $this->assertSame('Could not verify JWS signature.', $jwsException->getMessage());
        }

        $this->assertSame([$this->leafMock, $this->subordinateMock], $sut->getEntities());
        $this->expectException(TrustChainException::class);
        $this->expectExceptionMessage('resolved');
        $sut->getResolvedTrustAnchor();
    }


    public function testThrowsForTrustAnchorNotIssuerOfStatementBelowIt(): void
    {
        $this->subordinateMock->method('getIssuer')->willReturn('https://other.example.org');
        $this->trustAnchorMock->method('getIssuer')->willReturn('https://trust-anchor.example.org');
        $this->trustAnchorMock->method('getSubject')->willReturn('https://trust-anchor.example.org');
        $this->subordinateMock->expects($this->never())->method('verifyWithKeySet');

        $sut = $this->sut();
        $sut->addLeaf($this->leafMock);
        $sut->addSubordinate($this->subordinateMock);

        try {
            $sut->addTrustAnchor($this->trustAnchorMock);
            $this->fail('A Trust Anchor which did not issue the statement below it was accepted.');
        } catch (EntityStatementException $entityStatementException) {
            $this->assertStringContainsString('Trust Anchor', $entityStatementException->getMessage());
        }

        $this->assertSame([$this->leafMock, $this->subordinateMock], $sut->getEntities());
        $this->expectException(TrustChainException::class);
        $this->expectExceptionMessage('resolved');
        $sut->getResolvedTrustAnchor();
    }


    public function testThrowsForStatementBelowTrustAnchorNotSignedByTrustAnchor(): void
    {
        $trustAnchorId = 'https://trust-anchor.example.org';
        $this->subordinateMock->method('getIssuer')->willReturn($trustAnchorId);
        $this->trustAnchorMock->method('getIssuer')->willReturn($trustAnchorId);
        $this->trustAnchorMock->method('getSubject')->willReturn($trustAnchorId);
        $this->subordinateMock->expects($this->once())->method('verifyWithKeyNamedInHeader')
            ->willThrowException(new JwsException('Could not verify JWS signature.'));

        $sut = $this->sut();
        $sut->addLeaf($this->leafMock);
        $sut->addSubordinate($this->subordinateMock);

        try {
            $sut->addTrustAnchor($this->trustAnchorMock);
            $this->fail('A statement below the Trust Anchor which does not verify with its keys was accepted.');
        } catch (JwsException $jwsException) {
            $this->assertSame('Could not verify JWS signature.', $jwsException->getMessage());
        }

        $this->assertSame([$this->leafMock, $this->subordinateMock], $sut->getEntities());
        $this->expectException(TrustChainException::class);
        $this->expectExceptionMessage('resolved');
        $sut->getResolvedTrustAnchor();
    }


    public function testCanValidateExpirationTimeOnEmptyTrustChain(): void
    {
        $this->sut()->validateExpirationTime();
        $this->addToAssertionCount(1);
    }


    public function testThrowsForInvalidExpirationTime(): void
    {
        $leafMock = $this->createMock(EntityStatement::class);
        $leafMock->method('isConfiguration')->willReturn(true);
        $leafMock->method('getExpirationTime')->willReturn(time());

        $this->expectException(TrustChainException::class);
        $this->expectExceptionMessage('expiration');

        $sut = $this->sut();
        $sut->addLeaf($leafMock);
    }


    public function testThrowsForNonResolvedState(): void
    {
        $this->expectException(TrustChainException::class);
        $this->expectExceptionMessage('resolved');

        $this->sut()->getResolvedLength();
    }


    public function testThrowsForResolvedState(): void
    {
        $this->nameEntities();

        $sut = $this->sut();
        $sut->addLeaf($this->leafMock);
        $sut->addSubordinate($this->subordinateMock);
        $sut->addTrustAnchor($this->trustAnchorMock);

        $this->expectException(TrustChainException::class);
        $this->expectExceptionMessage('resolved');

        $sut->addTrustAnchor($this->trustAnchorMock);
    }


    public function testCanGetResolvedMetadata(): void
    {
        $this->nameEntities();

        $leafMetadata = [
            'openid_relying_party' => [
                'contacts' => [
                    'helpdesk@leaf.org',
                ],
            ],
        ];
        $this->leafMock->method('getMetadata')
            ->willReturn($leafMetadata);

        $subordinateMetadata = [
            'openid_relying_party' => [
                'some_claim' => 'something',
            ],
        ];
        $subordinateMetadataPolicy = [
            'openid_relying_party' => [
                'contacts' => [
                    'add' => ['helpdesk@subordinate.org'],
                ],
            ],
        ];
        $this->subordinateMock->expects($this->once())->method('getMetadata')
            ->willReturn($subordinateMetadata);
        $this->subordinateMock->expects($this->once())->method('getMetadataPolicy')
            ->willReturn($subordinateMetadataPolicy);

        $this->metadataPolicyResolverMock->expects($this->once())->method('ensureFormat')
            ->with($subordinateMetadataPolicy)
            ->willReturn($subordinateMetadataPolicy);

        $this->metadataPolicyResolverMock->expects($this->once())->method('for')
            ->with(
                EntityTypesEnum::OpenIdRelyingParty,
                [$subordinateMetadataPolicy],
                [],
            )->willReturn($subordinateMetadataPolicy);

        $this->metadataPolicyApplicatorMock->expects($this->once())->method('for')
            ->with(
                $subordinateMetadataPolicy,
                [
                    'contacts' => [
                        'helpdesk@leaf.org',
                    ],
                    'some_claim' => 'something',
                ],
            ); // I don't return value, as it is not important to check it here...

        $sut = $this->sut();
        $sut->addLeaf($this->leafMock);
        $sut->addSubordinate($this->subordinateMock);
        $sut->addTrustAnchor($this->trustAnchorMock);

        // I'm only interested if all the calls are made as intended.
        $this->assertIsArray($sut->getResolvedMetadata(EntityTypesEnum::OpenIdRelyingParty));
        // Validate that we only resolve metadata once.
        $this->assertIsArray($sut->getResolvedMetadata(EntityTypesEnum::OpenIdRelyingParty));
    }


    /**
     * Section 6.1.4: an error in the policies makes the chain invalid. So all of them are resolved, whichever type is
     * asked for, also for a type the leaf does not have, and for one with a number for its identifier. A type without a
     * policy is resolved when it is asked for: the leaf can have as many of them as it likes.
     */
    public function testResolvesThePoliciesOfAllEntityTypes(): void
    {
        $this->nameEntities();
        $policy = [
            'openid_provider' => ['scope' => ['essential' => true]],
            '5' => ['name' => ['essential' => true]],
            'other' => ['name' => ['essential' => true]],
        ];
        $this->leafMock->method('getMetadata')->willReturn([
            'openid_relying_party' => [],
            '5' => ['name' => 'five'],
            'oauth_client' => ['client_name' => 'Client'],
            'made_up' => [],
        ]);
        $this->subordinateMock->method('getMetadataPolicy')->willReturn($policy);
        $this->metadataPolicyResolverMock->method('ensureFormat')->willReturnArgument(0);
        $resolvedTypes = [];
        $this->metadataPolicyResolverMock->method('for')->willReturnCallback(
            static function (EntityTypesEnum|string $entityType) use (&$resolvedTypes): array {
                $resolvedTypes[] = $entityType;

                return [];
            },
        );

        $sut = $this->sut();
        $sut->addLeaf($this->leafMock);
        $sut->addSubordinate($this->subordinateMock);
        $sut->addTrustAnchor($this->trustAnchorMock);

        $this->assertSame([], $sut->getResolvedMetadata(EntityTypesEnum::OpenIdRelyingParty));
        $expectedTypes = [EntityTypesEnum::OpenIdRelyingParty, EntityTypesEnum::OpenIdProvider, '5', 'other'];
        $this->assertSame($expectedTypes, $resolvedTypes);

        // Nothing twice.
        $this->assertNull($sut->getResolvedMetadata(EntityTypesEnum::OpenIdProvider));
        $this->assertSame($expectedTypes, $resolvedTypes);

        for ($i = 0; $i < 2; ++$i) {
            $this->assertSame(
                ['client_name' => 'Client'],
                $sut->getResolvedMetadata(EntityTypesEnum::OAuthClient),
            );
            $this->assertSame([...$expectedTypes, EntityTypesEnum::OAuthClient], $resolvedTypes);
        }
    }


    /**
     * Asking for another type, or once more, does not get around the error.
     */
    public function testThrowsForEveryEntityTypeEachTimeIfOnePolicyHasAnError(): void
    {
        $this->nameEntities();
        $this->leafMock->method('getMetadata')->willReturn(['openid_relying_party' => [], 'oauth_client' => []]);
        $this->subordinateMock->method('getMetadataPolicy')->willReturn(['openid_provider' => ['scope' => []]]);
        $this->metadataPolicyResolverMock->method('ensureFormat')->willReturnArgument(0);
        $this->metadataPolicyResolverMock->method('for')->willReturnCallback(
            static fn(EntityTypesEnum|string $entityType): array => $entityType === EntityTypesEnum::OpenIdProvider ?
                throw new MetadataPolicyException('Policy error.') :
                [],
        );
        $sut = $this->sut();
        $sut->addLeaf($this->leafMock);
        $sut->addSubordinate($this->subordinateMock);
        $sut->addTrustAnchor($this->trustAnchorMock);

        $errors = 0;

        foreach (
            [
                EntityTypesEnum::OpenIdRelyingParty,
                EntityTypesEnum::OpenIdRelyingParty,
                EntityTypesEnum::OAuthClient,
                EntityTypesEnum::OpenIdProvider,
            ] as $entityType
        ) {
            try {
                $sut->getResolvedMetadata($entityType);
            } catch (MetadataPolicyException) {
                ++$errors;
            }
        }

        $this->assertSame(4, $errors);
    }


    public function testCanGetResolvedMetadataIfNoPoliciesAreDefined(): void
    {
        $this->nameEntities();

        $leafMetadata = [
            'openid_relying_party' => [
                'contacts' => [
                    'helpdesk@leaf.org',
                ],
            ],
        ];
        $this->leafMock->method('getMetadata')
            ->willReturn($leafMetadata);


        $this->subordinateMock->expects($this->once())->method('getMetadata')
            ->willReturn(null);
        $this->subordinateMock->expects($this->once())->method('getMetadataPolicy')
            ->willReturn(null);

        $this->metadataPolicyApplicatorMock->expects($this->never())->method('for');

        $sut = $this->sut();
        $sut->addLeaf($this->leafMock);
        $sut->addSubordinate($this->subordinateMock);
        $sut->addTrustAnchor($this->trustAnchorMock);

        $this->assertIsArray($sut->getResolvedMetadata(EntityTypesEnum::OpenIdRelyingParty));
        // Validate that we only resolve metadata once.
        $this->assertIsArray($sut->getResolvedMetadata(EntityTypesEnum::OpenIdRelyingParty));
    }


    /**
     * OpenID Federation 1.0 section 3.1.3: a critical operator which is not understood makes the statement, and with it
     * the Trust Chain, invalid. It is not left in the chain for a caller which goes on after the exception.
     */
    public function testRefusesAStatementWithACriticalOperatorItDoesNotKnow(): void
    {
        $this->nameEntities();
        $this->subordinateMock->method('getCriticalMetadataPolicyOperators')->willReturn(['regexp']);

        $sut = $this->sut(metadataPolicyResolver: new MetadataPolicyResolver(new Helpers()));
        $sut->addLeaf($this->leafMock);

        try {
            $sut->addSubordinate($this->subordinateMock);
            $this->fail('A critical operator which is not known was taken.');
        } catch (MetadataPolicyException $metadataPolicyException) {
            $this->assertStringContainsString('["regexp"]', $metadataPolicyException->getMessage());
        }

        $this->assertSame([$this->leafMock], $sut->getEntities());
    }


    public function testPassesOnTheCriticalOperatorsAResolverKnows(): void
    {
        $this->nameEntities();
        $this->leafMock->method('getMetadata')->willReturn(['openid_relying_party' => []]);
        $this->subordinateMock->method('getCriticalMetadataPolicyOperators')->willReturn(['regexp']);
        $this->metadataPolicyResolverMock->expects($this->once())->method('ensureSupportedCriticalOperators')
            ->with(['regexp']);
        $this->metadataPolicyResolverMock->expects($this->once())->method('for')
            ->with(EntityTypesEnum::OpenIdRelyingParty, [], ['regexp'])
            ->willReturn([]);

        $sut = $this->sut();
        $sut->addLeaf($this->leafMock);
        $sut->addSubordinate($this->subordinateMock);
        $sut->addTrustAnchor($this->trustAnchorMock);

        $this->assertSame([], $sut->getResolvedMetadata(EntityTypesEnum::OpenIdRelyingParty));
    }


    public function testThrowsOnAttemptToAddMultipleLeafs(): void
    {
        $this->expectException(TrustChainException::class);
        $this->expectExceptionMessage('empty');

        $sut = $this->sut();
        $sut->addLeaf($this->leafMock);
        $sut->addLeaf($this->leafMock);
    }


    public function testThrowsOnAttemtpToAddSubodrinateWithoutLeaf(): void
    {
        $this->expectException(TrustChainException::class);
        $this->expectExceptionMessage('non-empty');

        $sut = $this->sut();
        $sut->addSubordinate($this->subordinateMock);
    }


    public function testThrowsOnAttemptToAddTrustAnchorWithoutSubordinate(): void
    {
        $this->expectException(TrustChainException::class);
        $this->expectExceptionMessage('at least');

        $sut = $this->sut();
        $sut->addLeaf($this->leafMock);
        $sut->addTrustAnchor($this->trustAnchorMock);
    }


    /**
     * @return \Iterator<string,array{string}>
     */
    public static function entityAlreadyInTheChainProvider(): \Iterator
    {
        yield 'the subject of the chain' => ['l'];
        yield 'an Intermediate' => ['i'];
    }


    #[DataProvider('entityAlreadyInTheChainProvider')]
    public function testThrowsForAStatementOfAnEntityAlreadyInTheChain(string $issuer): void
    {
        $sut = $this->sut();
        $sut->addLeaf($this->statementOf('l', 'l'));
        $sut->addSubordinate($this->statementOf('i', 'l'));
        $sut->addSubordinate($this->statementOf('j', 'i'));

        $this->expectException(TrustChainException::class);
        $this->expectExceptionMessage(sprintf('loop: it comes back to "%s"', $issuer));

        $sut->addSubordinate($this->statementOf($issuer, 'j'));
    }


    protected function statementOf(string $issuer, string $subject): EntityStatement
    {
        $statement = $this->createStub(EntityStatement::class);
        $statement->method('isConfiguration')->willReturn($issuer === $subject);
        $statement->method('getIssuer')->willReturn($issuer);
        $statement->method('getSubject')->willReturn($subject);
        $statement->method('getExpirationTime')->willReturn($this->expirationTime);

        return $statement;
    }


    public function testThrowsForMoreIntermediatesThanAllowed(): void
    {
        $this->subordinateMock->method('getIssuer')->willReturn('https://i1.example.com/');
        $trustAnchorStatementMock = $this->createMock(EntityStatement::class);
        $trustAnchorStatementMock->method('getExpirationTime')->willReturn($this->expirationTime);
        $trustAnchorStatementMock->method('getSubject')->willReturn('https://i1.example.com/');
        $trustAnchorStatementMock->method('getIssuer')->willReturn('https://ta.example.com/');
        $trustAnchorStatementMock->method('getConstraints')->willReturn(new ConstraintsClaimValue(0));

        $sut = $this->sut();
        $sut->addLeaf($this->leafMock);
        $sut->addSubordinate($this->subordinateMock);

        $this->expectException(TrustChainException::class);
        $this->expectExceptionMessage(
            '1 Intermediate Entities below "https://ta.example.com/", which allows at most 0',
        );

        $sut->addSubordinate($trustAnchorStatementMock);
    }


    public function testThrowsForEntityIdentifierOutsideTheNamingConstraints(): void
    {
        $this->leafMock->method('getIssuer')->willReturn('https://leaf.example.org/');
        $this->leafMock->method('getSubject')->willReturn('https://leaf.example.org/');
        $this->subordinateMock->method('getSubject')->willReturn('https://leaf.example.org/');
        $this->subordinateMock->method('getIssuer')->willReturn('https://ta.example.com/');
        $this->subordinateMock->method('getConstraints')->willReturn(
            new ConstraintsClaimValue(namingConstraints: new NamingConstraintsClaimValue(['.example.com'])),
        );

        $sut = $this->sut();
        $sut->addLeaf($this->leafMock);

        $this->expectException(TrustChainException::class);
        $this->expectExceptionMessage('"https://leaf.example.org/" is not allowed by the naming constraints');

        $sut->addSubordinate($this->subordinateMock);
    }


    public function testResolvesNoMetadataForAnEntityTypeWhichIsNotAllowed(): void
    {
        $this->nameEntities();

        $this->leafMock->method('getMetadata')->willReturn([
            'openid_relying_party' => ['client_name' => 'Leaf'],
            'openid_provider' => ['issuer' => 'https://leaf.example.org/'],
        ]);
        $this->subordinateMock->method('getConstraints')->willReturn(
            new ConstraintsClaimValue(allowedEntityTypes: ['openid_relying_party']),
        );

        $sut = $this->sut();
        $sut->addLeaf($this->leafMock);
        $sut->addSubordinate($this->subordinateMock);
        $sut->addTrustAnchor($this->trustAnchorMock);

        $this->assertSame(
            ['client_name' => 'Leaf'],
            $sut->getResolvedMetadata(EntityTypesEnum::OpenIdRelyingParty),
        );
        $this->assertNull($sut->getResolvedMetadata(EntityTypesEnum::OpenIdProvider));
    }
}
