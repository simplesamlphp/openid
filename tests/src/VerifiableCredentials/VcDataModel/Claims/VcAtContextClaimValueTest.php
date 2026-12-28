<?php

declare(strict_types=1);

namespace SimpleSAML\Test\OpenID\VerifiableCredentials\VcDataModel\Claims;

use PHPUnit\Framework\TestCase;
use SimpleSAML\OpenID\Codebooks\AtContextsEnum;
use SimpleSAML\OpenID\Exceptions\VcDataModelException;
use SimpleSAML\OpenID\Utils\ValueFormatter;
use SimpleSAML\OpenID\VerifiableCredentials\VcDataModel\Claims\VcAtContextClaimValue;

#[\PHPUnit\Framework\Attributes\CoversClass(VcAtContextClaimValue::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(ValueFormatter::class)]
final class VcAtContextClaimValueTest extends TestCase
{
    protected string $baseContext = AtContextsEnum::W3Org2018CredentialsV1->value;

    protected AtContextsEnum $expectedBaseContext = AtContextsEnum::W3Org2018CredentialsV1;

    protected array $otherContexts = [];


    protected function sut(
        ?string $baseContext = null,
        ?array $otherContexts = null,
        ?AtContextsEnum $expectedBaseContext = null,
    ): VcAtContextClaimValue {
        $baseContext ??= $this->baseContext;
        $otherContexts ??= $this->otherContexts;
        $expectedBaseContext ??= $this->expectedBaseContext;

        return new VcAtContextClaimValue($baseContext, $otherContexts, $expectedBaseContext);
    }


    public function testCanCreateInstance(): void
    {
        $this->assertInstanceOf(VcAtContextClaimValue::class, $this->sut());
    }


    public function testThrowsOnInvalidBaseContext(): void
    {
        $this->expectException(VcDataModelException::class);
        $this->expectExceptionMessage('context');

        $this->sut('invalid');
    }


    public function testWritesTheBaseContextInOneLine(): void
    {
        $this->expectException(VcDataModelException::class);
        $this->expectExceptionMessageMatches('/^[\x20-\x7E]+ "invalid\\\\nentry" given\.$/D');

        $this->sut("invalid\nentry");
    }


    public function testCanGetProperties(): void
    {
        $sut = $this->sut();
        $this->assertContains($this->baseContext, $sut->jsonSerialize());
        $this->assertSame($this->baseContext, $sut->getBaseContext());
        $this->assertSame($this->otherContexts, $sut->getOtherContexts());
        $this->assertSame('@context', $sut->getName());
        $this->assertContains($this->baseContext, $sut->getValue());
    }
}
