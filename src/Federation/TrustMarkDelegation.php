<?php

declare(strict_types=1);

namespace SimpleSAML\OpenID\Federation;

use SimpleSAML\OpenID\Codebooks\ClaimsEnum;
use SimpleSAML\OpenID\Codebooks\JwtTypesEnum;
use SimpleSAML\OpenID\Exceptions\TrustMarkDelegationException;
use SimpleSAML\OpenID\Jws\ParsedJws;

/**
 * @see \SimpleSAML\Test\OpenID\Federation\TrustMarkDelegationTest
 */
class TrustMarkDelegation extends ParsedJws
{
    /**
     * @return non-empty-string
     * @throws \SimpleSAML\OpenID\Exceptions\JwsException
     * @throws \SimpleSAML\OpenID\Exceptions\TrustMarkDelegationException
     */
    public function getIssuer(): string
    {
        return parent::getIssuer() ?? throw new TrustMarkDelegationException('No Issuer claim found.');
    }


    /**
     * @return non-empty-string
     * @throws \SimpleSAML\OpenID\Exceptions\JwsException
     * @throws \SimpleSAML\OpenID\Exceptions\TrustMarkDelegationException
     * @throws \SimpleSAML\OpenID\Exceptions\InvalidValueException
     */
    public function getSubject(): string
    {
        return parent::getSubject() ?? throw new TrustMarkDelegationException('No Subject claim found.');
    }


    /**
     * @return non-empty-string
     * @throws \SimpleSAML\OpenID\Exceptions\JwsException
     * @throws \SimpleSAML\OpenID\Exceptions\InvalidValueException
     */
    public function getTrustMarkType(): string
    {
        $claimKey = ClaimsEnum::TrustMarkType->value;

        $trustMarkType = $this->getPayloadClaim($claimKey) ?? throw new TrustMarkDelegationException(
            'No Trust Mark Type claim found.',
        );

        return $this->helpers->type()->ensureNonEmptyString($trustMarkType);
    }


    /**
     * @throws \SimpleSAML\OpenID\Exceptions\JwsException
     * @throws \SimpleSAML\OpenID\Exceptions\TrustMarkDelegationException
     */
    public function getIssuedAt(): int
    {
        return parent::getIssuedAt() ?? throw new TrustMarkDelegationException('No Issued At claim found.');
    }


    /**
     * @return ?non-empty-string
     * @throws \SimpleSAML\OpenID\Exceptions\JwsException
     * @throws \SimpleSAML\OpenID\Exceptions\InvalidValueException
     */
    public function getReference(): ?string
    {
        $ref = $this->getPayloadClaim(ClaimsEnum::Ref->value);

        return is_null($ref) ?
        null :
        $this->helpers->type()->ensureNonEmptyString($ref, ClaimsEnum::Ref->value);
    }


    /**
     * @return non-empty-string
     * @throws \SimpleSAML\OpenID\Exceptions\JwsException
     * @throws \SimpleSAML\OpenID\Exceptions\TrustMarkDelegationException
     */
    public function getKeyId(): string
    {
        return parent::getKeyId() ?? throw new TrustMarkDelegationException('No KeyId header claim found.');
    }


    /**
     * @throws \SimpleSAML\OpenID\Exceptions\TrustMarkDelegationException
     * @throws \SimpleSAML\OpenID\Exceptions\JwsException
     * @return non-empty-string
     */
    public function getType(): string
    {
        $typ = parent::getType() ?? throw new TrustMarkDelegationException('No Type header claim found.');

        if ($typ !== JwtTypesEnum::TrustMarkDelegationJwt->value) {
            throw new TrustMarkDelegationException('Invalid Type header claim.');
        }

        return $typ;
    }


    /**
     * OpenID Federation 1.0 section 7.2.2: the signature "MUST validate using one of the Trust Mark Owner's keys
     * identified by the value of the header parameter kid".
     *
     * @throws \SimpleSAML\OpenID\Exceptions\JwsException
     * @phpstan-ignore missingType.iterableValue (JWKS array is validated later)
     */
    public function verifyWithKeySet(array $jwks, int $signatureIndex = 0): void
    {
        $this->verifyWithKeyNamedInHeader($jwks, $signatureIndex);
    }


    /**
     * @throws \SimpleSAML\OpenID\Exceptions\JwsException
     * @throws \SimpleSAML\OpenID\Exceptions\TrustMarkDelegationException
     */
    protected function validate(): void
    {
        $this->validateByCallbacks(
            $this->getIssuer(...),
            $this->getSubject(...),
            $this->getTrustMarkType(...),
            $this->getIssuedAt(...),
            $this->getExpirationTime(...),
            $this->getReference(...),
            $this->getKeyId(...),
            $this->getType(...),
        );
    }
}
