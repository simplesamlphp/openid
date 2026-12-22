<?php

declare(strict_types=1);

namespace SimpleSAML\Test\OpenID\Serializers;

use Jose\Component\Signature\Serializer\JWSSerializer;
use Jose\Component\Signature\Serializer\JWSSerializerManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use SimpleSAML\OpenID\Jws\JwsDecorator;
use SimpleSAML\OpenID\Serializers\JwsSerializerManagerDecorator;

#[CoversClass(JwsSerializerManagerDecorator::class)]
#[UsesClass(JwsDecorator::class)]
final class JwsSerializerManagerDecoratorTest extends TestCase
{
    protected MockObject $jwsSerializerMock;

    protected JWSSerializerManager $jwsSerializerManager;


    protected function setUp(): void
    {
        $this->jwsSerializerMock = $this->createMock(JWSSerializer::class);
        $this->jwsSerializerMock->method('name')->willReturn('mockSerializer');

        // Can not mock, since it is final.
        $this->jwsSerializerManager = new JWSSerializerManager([
            $this->jwsSerializerMock,
        ]);
    }


    protected function sut(
        ?JWSSerializerManager $jwsSerializerManager = null,
    ): JwsSerializerManagerDecorator {
        $jwsSerializerManager ??= $this->jwsSerializerManager;

        return new JwsSerializerManagerDecorator(
            $jwsSerializerManager,
        );
    }


    public function testCanCreateInstance(): void
    {
        $this->assertInstanceOf(JwsSerializerManagerDecorator::class, $this->sut());
    }


    public function testCanSerialize(): void
    {
        $this->jwsSerializerMock->expects($this->once())->method('serialize')->willReturn('token');

        $this->assertSame(
            'token',
            $this->sut()->serialize('mockSerializer', $this->createStub(\SimpleSAML\OpenID\Jws\JwsDecorator::class)),
        );
    }


    public function testCanUnserialize(): void
    {
        $this->jwsSerializerMock->expects($this->once())->method('unserialize');

        $this->assertInstanceOf(
            JwsDecorator::class,
            $this->sut()->unserialize('token'),
        );
    }


    public function testUnserializeTellsWhichSerializerReadTheToken(): void
    {
        $this->jwsSerializerMock->expects($this->once())->method('unserialize');

        $name = null;
        $this->sut()->unserialize('token', $name);

        $this->assertSame('mockSerializer', $name);
    }
}
