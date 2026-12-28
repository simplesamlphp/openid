<?php

declare(strict_types=1);

namespace SimpleSAML\OpenID\VerifiableCredentials\VcDataModel\Claims;

use SimpleSAML\OpenID\Codebooks\AtContextsEnum;
use SimpleSAML\OpenID\Codebooks\ClaimsEnum;
use SimpleSAML\OpenID\Exceptions\VcDataModelException;
use SimpleSAML\OpenID\Utils\ValueFormatter;
use SimpleSAML\OpenID\ValueAbstracts\ClaimInterface;

/**
 * @see \SimpleSAML\Test\OpenID\VerifiableCredentials\VcDataModel\Claims\VcAtContextClaimValueTest
 */
class VcAtContextClaimValue implements ClaimInterface
{
    /**
     * @param mixed[] $otherContexts
     * @throws \SimpleSAML\OpenID\Exceptions\VcDataModelException
     */
    public function __construct(
        protected readonly string $baseContext,
        protected readonly array $otherContexts,
        AtContextsEnum $expectedBaseContext = AtContextsEnum::W3Org2018CredentialsV1,
    ) {
        if ($this->baseContext !== $expectedBaseContext->value) {
            throw new VcDataModelException(sprintf(
                'Invalid VC @context claim. Base context should be %s, %s given.',
                $expectedBaseContext->value,
                ValueFormatter::format($this->baseContext),
            ));
        }
    }


    /**
     * @return mixed[]
     */
    public function jsonSerialize(): array
    {
        return $this->getValue();
    }


    public function getBaseContext(): string
    {
        return $this->baseContext;
    }


    /**
     * @return mixed[]
     */
    public function getOtherContexts(): array
    {
        return $this->otherContexts;
    }


    public function getName(): string
    {
        return ClaimsEnum::AtContext->value;
    }


    /**
     * @return mixed[]
     */
    public function getValue(): array
    {
        return [
            $this->baseContext,
            ...$this->otherContexts,
        ];
    }
}
