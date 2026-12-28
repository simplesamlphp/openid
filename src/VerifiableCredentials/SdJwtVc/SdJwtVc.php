<?php

declare(strict_types=1);

namespace SimpleSAML\OpenID\VerifiableCredentials\SdJwtVc;

use SimpleSAML\OpenID\Codebooks\ClaimsEnum;
use SimpleSAML\OpenID\Codebooks\HashAlgorithmsEnum;
use SimpleSAML\OpenID\Codebooks\JwtTypesEnum;
use SimpleSAML\OpenID\Exceptions\SdJwtVcException;
use SimpleSAML\OpenID\SdJwt\DisclosureBag;
use SimpleSAML\OpenID\SdJwt\SdJwt;
use SimpleSAML\OpenID\Serializers\JwsSerializerEnum;

/**
 * @see \SimpleSAML\Test\OpenID\VerifiableCredentials\SdJwtVc\SdJwtVcTest
 */
class SdJwtVc extends SdJwt
{
    /**
     * Claims at the top level of the payload which can't be selectively disclosed. A claim with one of these names
     * further down, such as the status in an address, is another claim.
     *
     * As per https://datatracker.ietf.org/doc/html/draft-ietf-oauth-sd-jwt-vc-13#section-3.2.2.2
     * @var string[]
     */
    public const NON_SELECTIVELY_DISCLOSABLE_CLAIMS = [
        ClaimsEnum::Iss->value,
        ClaimsEnum::Nbf->value,
        ClaimsEnum::Exp->value,
        ClaimsEnum::Cnf->value,
        ClaimsEnum::Vct->value,
        ClaimsEnum::VctIntegrity->value,
        ClaimsEnum::Status->value,
    ];


    public function getType(): string
    {
        $typ = parent::getType() ?? throw new SdJwtVcException('No Type header claim found.');

        if (!in_array($typ, [JwtTypesEnum::DcSdJwt->value, JwtTypesEnum::VcSdJwt->value], true)) {
            throw new SdJwtVcException('Invalid Type header claim.');
        }

        return $typ;
    }


    /**
     * @throws \SimpleSAML\OpenID\Exceptions\JwsException
     * @throws \SimpleSAML\OpenID\Exceptions\InvalidValueException
     * @throws \SimpleSAML\OpenID\Exceptions\SdJwtVcException
     */
    public function getVerifiableCredentialType(): string
    {
        $claimKey = ClaimsEnum::Vct->value;

        ($vct = $this->getPayloadClaim($claimKey)) ?? throw new SdJwtVcException(
            'No Verifiable Credential Type claim found.',
        );

        return $this->helpers->type()->enforceNonEmptyString($vct, $claimKey);
    }


    /**
     * The claims are checked again, since a disclosure may have been added to the bag after the credential was made.
     *
     * @throws \SimpleSAML\OpenID\Exceptions\OpenIdException
     */
    public function getToken(
        JwsSerializerEnum $jwsSerializerEnum = JwsSerializerEnum::Compact,
        ?int $signatureIndex = null,
        ?DisclosureBag $disclosureBag = null,
    ): string {
        $this->ensureNonSelectivelyDisclosableClaims();

        return parent::getToken($jwsSerializerEnum, $signatureIndex, $disclosureBag);
    }


    /**
     * A disclosure is of a top level claim if the token has its digest at the top level. Its path isn't asked: it is
     * not a part of the disclosure, so that of a received one may not be known.
     *
     * @throws \SimpleSAML\OpenID\Exceptions\OpenIdException
     */
    protected function ensureNonSelectivelyDisclosableClaims(): void
    {
        $nonDisclosableClaims = [];

        $topLevelDigests = $this->getPayloadClaim(ClaimsEnum::_Sd->value);
        $topLevelDigests = is_array($topLevelDigests) ? $topLevelDigests : [];

        foreach ($this->disclosureBag?->all() ?? [] as $disclosure) {
            $name = $disclosure->getName();

            if (!in_array($name, self::NON_SELECTIVELY_DISCLOSABLE_CLAIMS, true)) {
                continue;
            }

            // The default is that of RFC 9901, section 4.1.1.
            $digest = $disclosure->getDigest(
                $this->getSelectiveDisclosureAlgorithm() ?? HashAlgorithmsEnum::SHA_256,
            );

            if (in_array($digest, $topLevelDigests, true)) {
                $nonDisclosableClaims[] = $name;
            }
        }

        // Nor can a part of such a claim be: neither a member of an object in it, nor an element of an array.
        foreach (self::NON_SELECTIVELY_DISCLOSABLE_CLAIMS as $claimName) {
            $claimValue = $this->getPayloadClaim($claimName);

            if (
                is_array($claimValue) &&
                ($this->helpers->arr()->containsKey($claimValue, ClaimsEnum::_Sd->value) ||
                $this->helpers->arr()->containsKey($claimValue, ClaimsEnum::DotDotDot->value))
            ) {
                $nonDisclosableClaims[] = $claimName;
            }
        }

        if ($nonDisclosableClaims !== []) {
            throw new SdJwtVcException(
                sprintf(
                    'The following claims are not selectively disclosable: %s',
                    implode(', ', $nonDisclosableClaims),
                ),
            );
        }
    }


    /**
     * @throws \SimpleSAML\OpenID\Exceptions\JwsException
     * @throws \SimpleSAML\OpenID\Exceptions\SdJwtVcException
     */
    protected function ensureNoSdClaimWhenNoDisclosures(): void
    {
        if (
            $this->disclosureBag instanceof DisclosureBag &&
            ($this->disclosureBag->all() !== [])
        ) {
            return;
        }

        if (
            $this->helpers->arr()->containsKey(
                $this->getPayload(),
                ClaimsEnum::_Sd->value,
            )
        ) {
            throw new SdJwtVcException(
                'The _Sd claim is not allowed when no disclosures are specified.',
            );
        }
    }


    protected function validate(): void
    {
        $this->validateByCallbacks(
            $this->getType(...),
            $this->getVerifiableCredentialType(...),
            $this->ensureNonSelectivelyDisclosableClaims(...),
            $this->ensureNoSdClaimWhenNoDisclosures(...),
        );
    }
}
