<?php

declare(strict_types=1);

namespace SimpleSAML\OpenID\VerifiableCredentials;

use SimpleSAML\OpenID\Algorithms\SignatureAlgorithmEnum;
use SimpleSAML\OpenID\Codebooks\ClaimsEnum;
use SimpleSAML\OpenID\Codebooks\JwtTypesEnum;
use SimpleSAML\OpenID\Exceptions\OpenId4VciProofException;
use SimpleSAML\OpenID\Jws\ParsedJws;

/**
 * @see \SimpleSAML\Test\OpenID\VerifiableCredentials\OpenId4VciProofTest
 */
class OpenId4VciProof extends ParsedJws
{
    /**
     * @return non-empty-string
     * @throws \SimpleSAML\OpenID\Exceptions\JwsException
     * @throws \SimpleSAML\OpenID\Exceptions\OpenId4VciProofException
     * @throws \SimpleSAML\OpenID\Exceptions\TrustMarkDelegationException
     * @throws \SimpleSAML\OpenID\Exceptions\InvalidValueException
     */
    public function getAlgorithm(): string
    {
        return parent::getAlgorithm() ?? throw new OpenId4VciProofException('No Algorithm header claim found.');
    }


    /**
     * @return non-empty-string
     * @throws \SimpleSAML\OpenID\Exceptions\JwsException
     * @throws \SimpleSAML\OpenID\Exceptions\OpenId4VciProofException
     * @throws \SimpleSAML\OpenID\Exceptions\TrustMarkDelegationException
     * @throws \SimpleSAML\OpenID\Exceptions\InvalidValueException
     */
    public function getType(): string
    {
        $typ = parent::getType() ?? throw new OpenId4VciProofException('No Type header claim found.');

        if ($typ !== JwtTypesEnum::OpenId4VciProofJwt->value) {
            throw new OpenId4VciProofException('Invalid Type header claim.');
        }

        return $typ;
    }


    /**
     * The public key the proof is signed with, where the "jwk" header parameter carries it.
     *
     * @return ?array<string,mixed>
     * @throws \SimpleSAML\OpenID\Exceptions\JwsException
     * @throws \SimpleSAML\OpenID\Exceptions\InvalidValueException
     * @throws \SimpleSAML\OpenID\Exceptions\OpenId4VciProofException
     * @throws \SimpleSAML\OpenID\Exceptions\TrustMarkDelegationException
     */
    public function getJsonWebKey(): ?array
    {
        // Appendix F.1: "jwk: OPTIONAL. JOSE Header containing the key material the new Credential is to be
        // bound to." Appendix F.4 has the issuer ensure that "the signature on the key proof verifies with the
        // public key contained in the header parameter" and that "the header parameter does not contain a
        // private key". Held to the same checks as the "jwk" of a DPoP proof (DpopProof::getJsonWebKey()): the
        // members of a public key of an asymmetric type, see Helpers\Jwk::enforcePublicKey(), of a type and
        // size the algorithm can be used with, see Helpers\Jwk::enforceKeyFitsSignatureAlgorithm().
        $claimKey = ClaimsEnum::Jwk->value;

        $jwk = $this->getHeaderClaim($claimKey);

        if (is_null($jwk)) {
            return null;
        }

        $jwk = $this->helpers->jwk()->enforcePublicKey($jwk, $claimKey);

        $this->helpers->jwk()->enforceKeyFitsSignatureAlgorithm(
            $jwk,
            SignatureAlgorithmEnum::from($this->getAlgorithm()),
            $claimKey,
        );

        return $jwk;
    }


    /**
     * @return string[]
     * @throws \SimpleSAML\OpenID\Exceptions\InvalidValueException
     * @throws \SimpleSAML\OpenID\Exceptions\JwsException
     * @throws \SimpleSAML\OpenID\Exceptions\OpenId4VciProofException
     */
    public function getAudience(): array
    {
        return parent::getAudience() ?? throw new OpenId4VciProofException('No Audience claim found.');
    }


    public function getIssuedAt(): int
    {
        return parent::getIssuedAt() ?? throw new OpenId4VciProofException('No IssuedAt claim found.');
    }


    /**
     * @throws \SimpleSAML\OpenID\Exceptions\JwsException
     * @throws \SimpleSAML\OpenID\Exceptions\InvalidValueException
     */
    public function getNonce(): ?string
    {
        $claimKey = ClaimsEnum::Nonce->value;

        $nonce = $this->getPayloadClaim($claimKey);

        return is_null($nonce) ? null : $this->helpers->type()->enforceNonEmptyString($nonce, $claimKey);
    }

    // TODO
    // key_attestation: OPTIONAL
    // trust_chain: OPTIONAL

    /**
     * @throws \SimpleSAML\OpenID\Exceptions\JwsException
     * @throws \SimpleSAML\OpenID\Exceptions\TrustMarkDelegationException
     */
    protected function validate(): void
    {
        $this->validateByCallbacks(
            $this->getAlgorithm(...),
            $this->getType(...),
            $this->getKeyId(...),
            $this->getJsonWebKey(...),
            $this->getX509CertificateChain(...),
            $this->getIssuer(...),
            $this->getAudience(...),
            $this->getIssuedAt(...),
            $this->getExpirationTime(...),
            $this->getNonce(...),
        );
    }
}
