<?php

declare(strict_types=1);

namespace SimpleSAML\OpenID\OAuth2;

use SimpleSAML\OpenID\Algorithms\SignatureAlgorithmEnum;
use SimpleSAML\OpenID\Codebooks\ClaimsEnum;
use SimpleSAML\OpenID\Codebooks\JwtTypesEnum;
use SimpleSAML\OpenID\Exceptions\ClientAttestationException;
use SimpleSAML\OpenID\Jws\ParsedJws;
use SimpleSAML\OpenID\Utils\ValueFormatter;
use Throwable;

/**
 * A Client Attestation PoP JWT from OAuth 2.0 Attestation-Based Client Authentication
 * (draft-ietf-oauth-attestation-based-client-auth-07), the proof of possession of the Client Instance Key which
 * goes with a Client Attestation.
 *
 * https://datatracker.ietf.org/doc/html/draft-ietf-oauth-attestation-based-client-auth-07
 *
 * Construction makes the checks of section 9 which need nothing but the PoP itself. The header parameter and
 * claims section 5.2 requires are present, with the JSON types they take (check 3): "typ" is
 * "oauth-client-attestation-pop+jwt", "iss" and "jti" are strings, "aud" a string or an array of strings with at
 * least one, "iat" a NumericDate no further in the future than the leeway. "alg" is not "none" and is an
 * algorithm this library knows, all of which are asymmetric (check 4, as far as it is not local policy). "nbf"
 * and "challenge" are taken when present; so is "exp", which section 5.2 no longer lists but RFC 7519 lets any
 * JWT carry, and which may not have passed even with the leeway (rule 5: "The Authorization Server MUST reject a
 * JWT that is not valid in all other respects per "JSON Web Token (JWT)" [RFC7519]"). A "crit" or a "b64" header
 * parameter is refused, whatever its value.
 *
 * What depends on the request, or on the server, stays with the caller:
 * - check 1, one header field holding one JWT: before parsing;
 * - the rest of check 4: getAlgorithm() against the caller's list;
 * - check 7, the signature with the Client Instance Key, and rule 4, "iss" equal to the attestation's "sub":
 *   verifyWithClientAttestation();
 * - check 8, the challenge, if the server provided one: getChallenge();
 * - check 9, "The creation time of the Client Attestation PoP JWT [...] is within an acceptable window":
 *   getIssuedAtNumericDate() against the window the server allows; construction refuses only a PoP from too far
 *   in the future;
 * - check 10, "The audience claim in the Client Attestation PoP JWT is the issuer identifier URL of the
 *   authorization server": hasAudience();
 * - check 12 and section 10.6, the replay check on getJwtId();
 * - check 13, a "client_id" in the request equal to "iss" (and to the attestation's "sub").
 *
 * A failed check surfaces as a ClientAttestationException from the getter concerned (as a JwsException for the
 * clock checks on the timestamps), or as an InvalidValueException for a value of the wrong shape; validate() runs
 * them all in one pass, so the constructor reports every failure at once in one JwsException.
 *
 * @see \SimpleSAML\Test\OpenID\OAuth2\ClientAttestationPopTest
 */
class ClientAttestationPop extends ParsedJws
{
    /**
     * @return non-empty-string
     * @throws \SimpleSAML\OpenID\Exceptions\JwsException
     * @throws \SimpleSAML\OpenID\Exceptions\InvalidValueException
     */
    public function getType(): string
    {
        // Section 5.2: "typ: REQUIRED. The JWT type MUST be oauth-client-attestation-pop+jwt." Compared as a media
        // type, as ClientAttestation::getType() compares its own.
        $claimKey = ClaimsEnum::Typ->value;

        $typ = $this->getHeaderClaim($claimKey) ?? throw new ClientAttestationException(
            'No Type header claim found.',
        );
        $typ = $this->helpers->type()->enforceNonEmptyString($typ, $claimKey);

        if (!$this->helpers->mediaType()->areJwtTypesEqual($typ, JwtTypesEnum::OAuthClientAttestationPopJwt->value)) {
            throw new ClientAttestationException(
                sprintf(
                    'Invalid Type header claim (%s), expected %s.',
                    ValueFormatter::format($typ),
                    JwtTypesEnum::OAuthClientAttestationPopJwt->value,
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
        // Section 5.2: "The JWT MUST be digitally signed using an asymmetric cryptographic algorithm." The
        // inherited getter refuses "none" and any algorithm this library does not know, and the others it knows
        // are all asymmetric.
        return parent::getAlgorithm() ?? throw new ClientAttestationException('No Algorithm header claim found.');
    }


    /**
     * The client. Section 5.2: "iss: REQUIRED. The iss (issuer) claim MUST specify client_id value of the OAuth
     * Client."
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
     * Section 5.2: "aud: REQUIRED. The aud (audience) claim MUST specify a value that identifies the
     * authorization server as an intended audience." RFC 7519 section 4.1.3: "In the general case, the "aud"
     * value is an array of case-sensitive strings, each containing a StringOrURI value. In the special case when
     * the JWT has one audience, the "aud" value MAY be a single case-sensitive string containing a StringOrURI
     * value." So a non-empty string, or a non-empty array of them; a number or a boolean is refused rather than
     * cast into a string the PoP never carried.
     *
     * @return non-empty-list<non-empty-string>
     * @throws \SimpleSAML\OpenID\Exceptions\JwsException
     * @throws \SimpleSAML\OpenID\Exceptions\InvalidValueException
     */
    public function getAudience(): array
    {
        $claimKey = ClaimsEnum::Aud->value;

        $audience = $this->getPayloadClaim($claimKey) ?? throw new ClientAttestationException(
            'No Audience claim found.',
        );

        if (is_string($audience)) {
            return [$this->helpers->type()->enforceNonEmptyString($audience, $claimKey)];
        }

        $this->enforcePayloadClaimIsNoObject($claimKey);

        return $this->helpers->type()->enforceNonEmptyListOfNonEmptyStrings($audience, $claimKey);
    }


    /**
     * Section 5.2: "The [RFC8414] issuer identifier URL of the authorization server MUST be used as a value for
     * an "aud" element to identify the authorization server as the intended audience of the JWT." Compared
     * exactly.
     *
     * @throws \SimpleSAML\OpenID\Exceptions\JwsException
     * @throws \SimpleSAML\OpenID\Exceptions\InvalidValueException
     */
    public function hasAudience(string $issuer): bool
    {
        return $issuer !== '' && in_array($issuer, $this->getAudience(), true);
    }


    /**
     * Section 5.2: "jti: REQUIRED. The jti (JWT identifier) claim MUST specify a unique identifier for the Client
     * Attestation PoP." Whether it was seen before is the caller's check (section 12.1), and so is the size it is
     * willing to store.
     *
     * @return non-empty-string
     * @throws \SimpleSAML\OpenID\Exceptions\JwsException
     * @throws \SimpleSAML\OpenID\Exceptions\InvalidValueException
     */
    public function getJwtId(): string
    {
        return parent::getJwtId() ?? throw new ClientAttestationException('No JWT ID claim found.');
    }


    /**
     * The Issued At claim as the PoP carries it, a fraction of a second included, which is what an acceptance
     * window is to be compared with. Section 5.2: "iat: REQUIRED."
     *
     * @throws \SimpleSAML\OpenID\Exceptions\JwsException
     * @throws \SimpleSAML\OpenID\Exceptions\InvalidValueException
     */
    public function getIssuedAtNumericDate(): int|float
    {
        return parent::getIssuedAtNumericDate() ?? throw new ClientAttestationException('No Issued At claim found.');
    }


    /**
     * The Issued At claim in whole seconds; getIssuedAtNumericDate() has it as carried.
     *
     * @throws \SimpleSAML\OpenID\Exceptions\JwsException
     * @throws \SimpleSAML\OpenID\Exceptions\InvalidValueException
     */
    public function getIssuedAt(): int
    {
        return (int)$this->getIssuedAtNumericDate();
    }


    /**
     * Section 5.2: "challenge: OPTIONAL. The challenge (challenge) claim MUST specify a String value that is
     * provided by the authorization server for the client to include in the Client Attestation PoP JWT."
     *
     * @return ?non-empty-string
     * @throws \SimpleSAML\OpenID\Exceptions\JwsException
     * @throws \SimpleSAML\OpenID\Exceptions\InvalidValueException
     */
    public function getChallenge(): ?string
    {
        $claimKey = ClaimsEnum::Challenge->value;

        $challenge = $this->getPayloadClaim($claimKey);

        return is_null($challenge) ? null : $this->helpers->type()->enforceNonEmptyString($challenge, $claimKey);
    }


    /**
     * Section 9, check 7: "The signature of the Client Attestation PoP JWT verifies with the public key contained
     * in the cnf claim of the Client Attestation JWT." And section 5.2, rule 4: "The value of the iss claim,
     * representing the client_id MUST match the value of the sub claim in the corresponding Client Attestation
     * JWT." The key has to be one the PoP's algorithm can be used with
     * (Helpers\Jwk::enforceKeyFitsSignatureAlgorithm()).
     *
     * The attestation's own signature is not checked here: that is the caller's, with its trusted attesters
     * (check 5), and has to happen before the PoP proves anything.
     *
     * @throws \SimpleSAML\OpenID\Exceptions\ClientAttestationException
     */
    public function verifyWithClientAttestation(ClientAttestation $clientAttestation): void
    {
        try {
            if ($this->getIssuer() !== $clientAttestation->getSubject()) {
                throw new ClientAttestationException(
                    'The Issuer claim of the PoP is not the Subject claim of the Client Attestation.',
                );
            }

            $clientInstanceKey = $clientAttestation->getConfirmationJsonWebKey();

            $this->helpers->jwk()->enforceKeyFitsSignatureAlgorithm(
                $clientInstanceKey,
                SignatureAlgorithmEnum::from($this->getAlgorithm()),
                ClaimsEnum::Cnf->value,
            );

            $this->verifyWithKey($clientInstanceKey);
        } catch (ClientAttestationException $clientAttestationException) {
            throw $clientAttestationException;
        } catch (Throwable $throwable) {
            throw new ClientAttestationException(
                'Could not verify the Client Attestation PoP with the Client Instance Key: ' .
                ValueFormatter::formatMessage($throwable),
                (int)$throwable->getCode(),
                $throwable,
            );
        }
    }


    /**
     * @throws \SimpleSAML\OpenID\Exceptions\JwsException
     */
    protected function validate(): void
    {
        // One callback per optional claim, since the check stops at the first null it finds.
        $nullChecks = array_map(
            fn(string $claimKey): \Closure => function () use ($claimKey): void {
                $this->enforceNoNullOptionalClaims([$claimKey]);
            },
            [
                ClaimsEnum::Exp->value,
                ClaimsEnum::Nbf->value,
                ClaimsEnum::Challenge->value,
            ],
        );

        $this->validateByCallbacks(
            $this->getType(...),
            $this->getAlgorithm(...),
            $this->getIssuer(...),
            $this->getAudience(...),
            $this->getJwtId(...),
            $this->getIssuedAtNumericDate(...),
            // The base class checks these two again after this method, but only once everything here has
            // passed; listed here so that their failures are reported along with the others.
            $this->getExpirationTime(...),
            $this->getNotBefore(...),
            $this->getChallenge(...),
            ...$nullChecks,
        );
    }
}
