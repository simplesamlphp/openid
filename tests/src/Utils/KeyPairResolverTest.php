<?php

declare(strict_types=1);

namespace SimpleSAML\Test\OpenID\Utils;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use SimpleSAML\OpenID\Algorithms\SignatureAlgorithmEnum;
use SimpleSAML\OpenID\Exceptions\OpenIdException;
use SimpleSAML\OpenID\Helpers;
use SimpleSAML\OpenID\Helpers\Type;
use SimpleSAML\OpenID\Utils\KeyPairResolver;
use SimpleSAML\OpenID\Utils\ValueFormatter;
use SimpleSAML\OpenID\ValueAbstracts\SignatureKeyPair;
use SimpleSAML\OpenID\ValueAbstracts\SignatureKeyPairBag;

#[CoversClass(KeyPairResolver::class)]
#[UsesClass(Type::class)]
#[UsesClass(ValueFormatter::class)]
final class KeyPairResolverTest extends TestCase
{
    private MockObject $helpersMock;

    /**
     * @var \PHPUnit\Framework\MockObject\Stub&\Psr\Log\LoggerInterface
     */
    private \PHPUnit\Framework\MockObject\Stub $loggerMock;

    private MockObject $signatureKeyPairBagMock;

    private MockObject $defaultKeyPairMock;


    protected function setUp(): void
    {
        $this->helpersMock = $this->createMock(\SimpleSAML\OpenID\Helpers::class);
        $typeHelper = new Type();
        $this->helpersMock->method('type')->willReturn($typeHelper);
        $this->loggerMock = $this->createStub(LoggerInterface::class);

        $this->signatureKeyPairBagMock = $this->createMock(SignatureKeyPairBag::class);

        $this->defaultKeyPairMock = $this->createMock(SignatureKeyPair::class);
        $this->defaultKeyPairMock->method('getSignatureAlgorithm')
            ->willReturn(SignatureAlgorithmEnum::RS256);

        $this->signatureKeyPairBagMock->method('getFirstOrFail')
            ->willReturn($this->defaultKeyPairMock);
    }


    protected function sut(
        ?Helpers $helpers = null,
        ?LoggerInterface $logger = null,
    ): KeyPairResolver {
        $helpers ??= $this->helpersMock;
        $logger ??= $this->loggerMock;

        return new KeyPairResolver($helpers, $logger);
    }


    public function testResolveWithReceiverDesignatedAlgorithm(): void
    {
        $receiverMetadata = [
            'receiver_alg' => 'RS256',
        ];

        $keyPairMock = $this->createMock(SignatureKeyPair::class);
        $keyPairMock->method('getSignatureAlgorithm')
            ->willReturn(SignatureAlgorithmEnum::RS256);
        $this->signatureKeyPairBagMock->expects($this->once())
            ->method('getFirstByAlgorithmOrFail')
            ->with(SignatureAlgorithmEnum::RS256)
            ->willReturn($keyPairMock);

        $result = $this->sut()->resolveSignatureKeyPairByAlgorithm(
            $this->signatureKeyPairBagMock,
            $receiverMetadata,
            [],
            'receiver_alg',
        );

        $this->assertSame($keyPairMock, $result);
    }


    public function testResolveWithSenderDesignatedAlgorithm(): void
    {
        $senderMetadata = [
            'sender_alg' => 'ES256',
        ];

        $keyPairMock = $this->createMock(SignatureKeyPair::class);
        $keyPairMock->method('getSignatureAlgorithm')
            ->willReturn(SignatureAlgorithmEnum::ES256);

        $this->signatureKeyPairBagMock->expects($this->once())
            ->method('getFirstByAlgorithmOrFail')
            ->with(SignatureAlgorithmEnum::ES256)
            ->willReturn($keyPairMock);

        $result = $this->sut()->resolveSignatureKeyPairByAlgorithm(
            $this->signatureKeyPairBagMock,
            [],
            $senderMetadata,
            null,
            null,
            'sender_alg',
        );

        $this->assertSame($keyPairMock, $result);
    }


    public function testRefusesADesignatedAlgorithmWhichIsNotKnown(): void
    {
        $this->signatureKeyPairBagMock->expects($this->never())->method('getFirstByAlgorithmOrFail');

        $this->expectException(OpenIdException::class);
        $this->expectExceptionMessage('Unknown designated signature algorithm: "HS256".');

        $this->sut()->resolveSignatureKeyPairByAlgorithm(
            $this->signatureKeyPairBagMock,
            ['alg' => 'HS256'],
            [],
            'alg',
        );
    }


    /**
     * The metadata is what the other entity published, so a log must not show it as another entry.
     */
    public function testWritesTheAlgorithmsOfOthersInOneLine(): void
    {
        $algorithm = "RS256\nAnother entry" . str_repeat('.', 1000);
        $messages = [];
        $logger = $this->createStub(LoggerInterface::class);
        $logger->method('debug')->willReturnCallback(
            static function (string $message) use (&$messages): void {
                $messages[] = $message;
            },
        );
        $this->signatureKeyPairBagMock->method('getAllAlgorithmNamesUnique')->willReturn(['RS256']);
        $sut = $this->sut(logger: $logger);

        foreach ([['alg' => $algorithm], ['supported' => [$algorithm]]] as $metadata) {
            foreach ([[$metadata, []], [[], $metadata]] as [$receiverMetadata, $senderMetadata]) {
                try {
                    $sut->resolveSignatureKeyPairByAlgorithm(
                        $this->signatureKeyPairBagMock,
                        $receiverMetadata,
                        $senderMetadata,
                        'alg',
                        'supported',
                        'alg',
                        'supported',
                    );
                } catch (OpenIdException) {
                    // An unknown algorithm is refused if it is the designated one.
                }
            }
        }

        $this->assertCount(4, preg_grep('/Another entry/', $messages) ?: []);

        foreach ($messages as $message) {
            $this->assertMatchesRegularExpression('/^[\x20-\x7E]{1,600}$/D', $message);
        }
    }


    public function testResolveConflictDesignatedAlgorithmsThrows(): void
    {
        $receiverMetadata = ['alg' => 'RS256'];
        $senderMetadata = ['alg' => 'ES256'];

        $this->expectException(OpenIdException::class);
        $this->expectExceptionMessage('Conflict in designated signature algorithms');

        $this->sut()->resolveSignatureKeyPairByAlgorithm(
            $this->signatureKeyPairBagMock,
            $receiverMetadata,
            $senderMetadata,
            'alg',
            null,
            'alg',
        );
    }


    public function testResolveCommonlySupportedAlgorithms(): void
    {
        $receiverMetadata = ['supported' => ['RS256', 'ES256']];
        $senderMetadata = ['supported' => ['ES256', 'PS256']];

        $this->signatureKeyPairBagMock->method('getAllAlgorithmNamesUnique')
            ->willReturn(['RS256', 'ES256', 'PS256']);

        $keyPairMock = $this->createMock(SignatureKeyPair::class);
        $keyPairMock->method('getSignatureAlgorithm')
            ->willReturn(SignatureAlgorithmEnum::ES256);
        $this->signatureKeyPairBagMock->expects($this->once())
            ->method('getFirstByAlgorithmOrFail')
            ->with(SignatureAlgorithmEnum::ES256)
            ->willReturn($keyPairMock);

        $result = $this->sut()->resolveSignatureKeyPairByAlgorithm(
            $this->signatureKeyPairBagMock,
            $receiverMetadata,
            $senderMetadata,
            null,
            'supported',
            null,
            'supported',
        );

        $this->assertSame($keyPairMock, $result);
    }


    public function testResolveFallbackToDefaultWhenNoMatch(): void
    {
        $receiverMetadata = ['supported' => ['RS256']];
        $senderMetadata = ['supported' => ['ES256']];

        $this->signatureKeyPairBagMock->method('getAllAlgorithmNamesUnique')
            ->willReturn(['PS256']);


        $result = $this->sut()->resolveSignatureKeyPairByAlgorithm(
            $this->signatureKeyPairBagMock,
            $receiverMetadata,
            $senderMetadata,
            null,
            'supported',
            null,
            'supported',
        );

        $this->assertSame($this->defaultKeyPairMock, $result);
    }
}
