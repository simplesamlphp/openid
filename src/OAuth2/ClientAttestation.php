<?php

declare(strict_types=1);

namespace SimpleSAML\OpenID\OAuth2;

use Jose\Component\Core\JWK;
use SimpleSAML\OpenID\Codebooks\ClaimsEnum;
use SimpleSAML\OpenID\Codebooks\JwtTypesEnum;
use SimpleSAML\OpenID\Exceptions\ClientAttestationException;
use SimpleSAML\OpenID\Jws\ParsedJws;
use SimpleSAML\OpenID\Utils\ValueFormatter;
use Throwable;

/**
 * A Client Attestation JWT from OAuth 2.0 Attestation-Based Client Authentication
 * (draft-ietf-oauth-attestation-based-client-auth-07), which OpenID4VCI 1.0 Appendix E profiles as the Wallet
 * Attestation.
 *
 * https://datatracker.ietf.org/doc/html/draft-ietf-oauth-attestation-based-client-auth-07
 *
 * Construction makes the checks of section 9 which need nothing but the attestation itself. The header parameter
 * and claims section 5.1 requires are present, with the JSON types they take (check 2): "typ" is
 * "oauth-client-attestation+jwt", "iss" and "sub" are strings, "exp" is a NumericDate which has not passed even
 * with the leeway ("The authorization server MUST reject any JWT with an expiration time that has passed, subject
 * to allowable clock skew between systems"), and "cnf" holds a "jwk" which is a public key and nothing else (check
 * 6), in its canonical representation. "alg" is not "none" and is an algorithm this library knows, all of which are
 * asymmetric (check 4, as far as it is not local policy). "iat" and "nbf", when present, may not lie further in
 * the future than the leeway. A "crit" or a "b64" header parameter is refused, whatever its value; an "x5c" one,
 * when present, is a non-empty array of strings.
 *
 * What depends on the request, or on whom the server trusts, stays with the caller:
 * - check 1, one OAuth-Client-Attestation and one OAuth-Client-Attestation-PoP header field, each one JWT: before
 *   parsing;
 * - the rest of check 4, an algorithm "supported by the application, and [...] acceptable per local policy":
 *   getAlgorithm() against the caller's list;
 * - check 5, "The signature of the Client Attestation JWT verifies with the public key of a known and trusted
 *   Attester": which attesters the caller trusts, for which client, is its own to decide; with X.509 trust,
 *   X509\CertificatePathValidator::validate() on the "x5c" chain and verifyWithX509CertificatePath() with the
 *   path it returns;
 * - checks 7 and 13 and the PoP's own claims: ClientAttestationPop;
 * - check 11, "fresh enough for the policies of the authorization server": getIssuedAt() and getExpirationTime()
 *   against the policy, beyond the expiry checked here.
 *
 * A failed check surfaces as a ClientAttestationException from the getter concerned (as a JwsException for the
 * clock checks on the timestamps, which the base class makes for every token type), or as an
 * InvalidValueException for a value of the wrong shape; validate() runs them all in one pass, so the constructor
 * reports every failure at once in one JwsException.
 *
 * @see \SimpleSAML\Test\OpenID\OAuth2\ClientAttestationTest
 */
class ClientAttestation extends ParsedJws
{
    /**
     * @return non-empty-string
     * @throws \SimpleSAML\OpenID\Exceptions\JwsException
     * @throws \SimpleSAML\OpenID\Exceptions\InvalidValueException
     */
    public function getType(): string
    {
        // Section 5.1: "typ: REQUIRED. The JWT type MUST be oauth-client-attestation+jwt." Compared as a media
        // type, which RFC 7515 section 4.1.9 has case-insensitive with "application/" implied when there is no
        // '/'.
        $claimKey = ClaimsEnum::Typ->value;

        $typ = $this->getHeaderClaim($claimKey) ?? throw new ClientAttestationException(
            'No Type header claim found.',
        );
        $typ = $this->helpers->type()->enforceNonEmptyString($typ, $claimKey);

        if (!$this->helpers->mediaType()->areJwtTypesEqual($typ, JwtTypesEnum::OAuthClientAttestationJwt->value)) {
            throw new ClientAttestationException(
                sprintf(
                    'Invalid Type header claim (%s), expected %s.',
                    ValueFormatter::format($typ),
                    JwtTypesEnum::OAuthClientAttestationJwt->value,
                ),
            );
        }

        return $typ;
    }


    /**
     * @return non-empty-string
     * @throws \SimpleSAML\OpenID\Exceptions\JwsException
     * @throws \SimpleSAML\OpenID\Exceptions\InvalidValueException
     */
    public function getAlgorithm(): string
    {
        // Section 9, check 4: "The alg JOSE Header Parameter for both JWTs indicates a registered asymmetric
        // digital signature algorithm [IANA.JOSE.ALGS], is not none". The inherited getter refuses "none" and any
        // algorithm this library does not know, and the others it knows are all asymmetric.
        return parent::getAlgorithm() ?? throw new ClientAttestationException('No Algorithm header claim found.');
    }


    /**
     * The attester. Section 5.1: "iss: REQUIRED. The iss (issuer) claim MUST contains a unique identifier for the
     * entity that issued the JWT. In the absence of an application profile specifying otherwise, compliant
     * applications MUST compare issuer values using the Simple String Comparison method defined in Section 6.2.1
     * of [RFC3986]."
     *
     * @return non-empty-string
     * @throws \SimpleSAML\OpenID\Exceptions\JwsException
     * @throws \SimpleSAML\OpenID\Exceptions\InvalidValueException
     */
    public function getIssuer(): string
    {
        return parent::getIssuer() ?? throw new ClientAttestationException('No Issuer claim found.');
    }


    /**
     * The client. Section 5.1: "sub: REQUIRED. The sub (subject) claim MUST specify client_id value of the OAuth
     * Client."
     *
     * @return non-empty-string
     * @throws \SimpleSAML\OpenID\Exceptions\JwsException
     * @throws \SimpleSAML\OpenID\Exceptions\InvalidValueException
     */
    public function getSubject(): string
    {
        return parent::getSubject() ?? throw new ClientAttestationException('No Subject claim found.');
    }


    /**
     * The Expiration Time claim as the attestation carries it. Section 5.1: "exp: REQUIRED."
     *
     * @throws \SimpleSAML\OpenID\Exceptions\JwsException
     * @throws \SimpleSAML\OpenID\Exceptions\InvalidValueException
     */
    public function getExpirationTimeNumericDate(): int|float
    {
        return parent::getExpirationTimeNumericDate() ?? throw new ClientAttestationException(
            'No Expiration Time claim found.',
        );
    }


    /**
     * The Expiration Time claim in whole seconds; getExpirationTimeNumericDate() has it as carried.
     *
     * @throws \SimpleSAML\OpenID\Exceptions\JwsException
     * @throws \SimpleSAML\OpenID\Exceptions\InvalidValueException
     */
    public function getExpirationTime(): int
    {
        return (int)$this->getExpirationTimeNumericDate();
    }


    /**
     * The Client Instance Key. Section 5.1: "cnf: REQUIRED. The cnf (confirmation) claim MUST specify a key
     * conforming to [RFC7800] that is used by the Client Instance to generate the Client Attestation PoP JWT for
     * client authentication with an authorization server. The key MUST be expressed using the "jwk"
     * representation." Section 9, check 6: "The key contained in the cnf claim of the Client Attestation JWT is
     * not a private key." Held to the members of a public key of an asymmetric type, see
     * Helpers\Jwk::enforcePublicKey(); whether it fits the algorithm of a PoP is checked with the PoP, see
     * ClientAttestationPop::verifyWithClientAttestation(). Other members of "cnf" are not looked at.
     *
     * @return array<string,mixed>
     * @throws \SimpleSAML\OpenID\Exceptions\JwsException
     * @throws \SimpleSAML\OpenID\Exceptions\InvalidValueException
     */
    public function getConfirmationJsonWebKey(): array
    {
        $claimKey = ClaimsEnum::Cnf->value;

        $cnf = $this->getPayloadClaim($claimKey) ?? throw new ClientAttestationException(
            'No Confirmation claim found.',
        );

        if (!is_array($cnf) || $cnf === [] || array_is_list($cnf)) {
            throw new ClientAttestationException('Confirmation claim is not a JSON object.');
        }

        $jwk = $cnf[ClaimsEnum::Jwk->value] ?? throw new ClientAttestationException(
            'Confirmation claim has no JWK member.',
        );

        return $this->helpers->jwk()->enforcePublicKey($jwk, ClaimsEnum::Cnf->value);
    }


    /**
     * The JWK SHA-256 Thumbprint (RFC 7638) of the Client Instance Key, base64url encoded: what identifies the
     * client instance, for instance in a replay check on the PoPs it signs. getConfirmationJsonWebKey() lets
     * through only the members of a public key and those RFC 7517 defines for every key, in their canonical
     * representation, which RFC 7638 section 7 makes the condition for a thumbprint to identify a key uniquely.
     *
     * @return non-empty-string
     * @throws \SimpleSAML\OpenID\Exceptions\ClientAttestationException
     */
    public function getConfirmationJwkThumbprint(): string
    {
        try {
            /** @var non-empty-string $thumbprint */
            $thumbprint = (new JWK($this->getConfirmationJsonWebKey()))->thumbprint('sha256');
        } catch (Throwable $throwable) {
            throw new ClientAttestationException(
                'Unable to compute the thumbprint of the Client Instance Key.',
                (int)$throwable->getCode(),
                $throwable,
            );
        }

        return $thumbprint;
    }


    /**
     * @throws \SimpleSAML\OpenID\Exceptions\JwsException
     */
    protected function validate(): void
    {
        $this->validateByCallbacks(
            $this->getType(...),
            $this->getAlgorithm(...),
            $this->getIssuer(...),
            $this->getSubject(...),
            $this->getExpirationTimeNumericDate(...),
            $this->getConfirmationJsonWebKey(...),
            // The base class checks these two again after this method, but only once everything here has
            // passed; listed here so that their failures are reported along with the others.
            $this->getIssuedAt(...),
            $this->getNotBefore(...),
            $this->getX509CertificateChain(...),
            // One callback per optional claim, since the check stops at the first null it finds.
            function (): void {
                $this->enforceNoNullOptionalClaims([ClaimsEnum::Iat->value]);
            },
            function (): void {
                $this->enforceNoNullOptionalClaims([ClaimsEnum::Nbf->value]);
            },
            function (): void {
                $this->enforceNoNullOptionalClaims([], [ClaimsEnum::X5c->value]);
            },
        );
    }
}
