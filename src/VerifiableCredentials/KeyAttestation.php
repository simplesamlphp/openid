<?php

declare(strict_types=1);

namespace SimpleSAML\OpenID\VerifiableCredentials;

use Jose\Component\Core\JWK;
use SimpleSAML\OpenID\Codebooks\ClaimsEnum;
use SimpleSAML\OpenID\Codebooks\JwtTypesEnum;
use SimpleSAML\OpenID\Decorators\DateIntervalDecorator;
use SimpleSAML\OpenID\Exceptions\KeyAttestationException;
use SimpleSAML\OpenID\Factories\ClaimFactory;
use SimpleSAML\OpenID\Helpers;
use SimpleSAML\OpenID\Jwks\Factories\JwksDecoratorFactory;
use SimpleSAML\OpenID\Jws\JwsDecorator;
use SimpleSAML\OpenID\Jws\JwsVerifierDecorator;
use SimpleSAML\OpenID\Jws\ParsedJws;
use SimpleSAML\OpenID\Serializers\JwsSerializerManagerDecorator;
use SimpleSAML\OpenID\Utils\ValueFormatter;
use Throwable;

/**
 * A key attestation in JWT format, OpenID for Verifiable Credential Issuance 1.0 Appendix D.1: the Wallet
 * Provider's or the key storage component's statement about keys and how they are kept. It travels in the
 * "key_attestation" header of a jwt proof (Appendix F.1), or as the attestation proof itself (Appendix F.3).
 *
 * Construction checks what Appendix D.1 requires of the JWT itself: "typ" is "key-attestation+jwt"; "alg" is not
 * "none" and is an algorithm this library knows, all of which are asymmetric ("It MUST NOT be none or an identifier
 * for a symmetric algorithm (MAC)"); "iat" is an integer NumericDate no further in the future than the leeway;
 * and "attested_keys" a non-empty array of public keys. "exp", when present, is an integer which may not have
 * passed even with the leeway; "nbf" may not lie ahead. "key_storage" and "user_authentication" are non-empty
 * arrays of strings, "certification" a URI, "nonce" a string and "status" a JSON object, when present. A "crit"
 * or a "b64" header parameter is refused, whatever its value; an "x5c" one, when present, is a non-empty array of
 * strings.
 *
 * What depends on the request, or on whom the issuer trusts, stays with the caller:
 * - the signature, by a key the issuer trusts for key attestations: with X.509 trust, which HAIP 1.0 section
 *   4.5.1 requires, X509\CertificatePathValidator::validate() on the "x5c" chain and
 *   verifyWithX509CertificatePath() with the path it returns;
 * - "exp", which Appendix D.1 makes required "if the attestation is used with the JWT proof type":
 *   getExpirationTime();
 * - the nonce: getNonce() against a c_nonce the issuer provided (Appendix F.1 has "If the Credential Issuer
 *   provided a c_nonce, the nonce claim in the key attestation MUST be set to a server-provided c_nonce");
 * - for a jwt proof, "the Credential Issuer MUST validate that the JWT used as a proof is signed by a key
 *   contained in the attestation in the JOSE Header": hasAttestedKey() with the key that verified the proof;
 * - whether "key_storage" and "user_authentication" meet the issuer's requirements.
 *
 * A failed check surfaces as a KeyAttestationException from the getter concerned (as a JwsException for the clock
 * checks on the timestamps), or as an InvalidValueException for a value of the wrong shape; validate() runs them
 * all in one pass, so the constructor reports every failure at once in one JwsException.
 *
 * @see \SimpleSAML\Test\OpenID\VerifiableCredentials\KeyAttestationTest
 */
class KeyAttestation extends ParsedJws
{
    /**
     * @var ?non-empty-list<array<string,mixed>>
     */
    protected ?array $attestedKeys = null;


    /**
     * @param bool $isStatusObject Whether the "status" claim, if there is one, is known to be a JSON object in the
     * token, as Factories\KeyAttestationFactory::fromCompactToken() makes sure. Without that, getStatus() goes by the
     * decoded claim, in which an object with the members "0", "1" and so on is the same as an array, and refuses it.
     */
    public function __construct(
        JwsDecorator $jwsDecorator,
        JwsVerifierDecorator $jwsVerifierDecorator,
        JwksDecoratorFactory $jwksDecoratorFactory,
        JwsSerializerManagerDecorator $jwsSerializerManagerDecorator,
        DateIntervalDecorator $timestampValidationLeeway,
        Helpers $helpers,
        ClaimFactory $claimFactory,
        protected readonly bool $isStatusObject = false,
    ) {
        parent::__construct(
            $jwsDecorator,
            $jwsVerifierDecorator,
            $jwksDecoratorFactory,
            $jwsSerializerManagerDecorator,
            $timestampValidationLeeway,
            $helpers,
            $claimFactory,
        );
    }


    /**
     * @return non-empty-string
     * @throws \SimpleSAML\OpenID\Exceptions\JwsException
     * @throws \SimpleSAML\OpenID\Exceptions\InvalidValueException
     */
    public function getType(): string
    {
        // Appendix D.1: "typ: REQUIRED. MUST be key-attestation+jwt". Compared as a media type, which RFC 7515
        // section 4.1.9 has case-insensitive with "application/" implied when there is no '/'.
        $claimKey = ClaimsEnum::Typ->value;

        $typ = $this->getHeaderClaim($claimKey) ?? throw new KeyAttestationException('No Type header claim found.');
        $typ = $this->helpers->type()->enforceNonEmptyString($typ, $claimKey);

        if (!$this->helpers->mediaType()->areJwtTypesEqual($typ, JwtTypesEnum::KeyAttestationJwt->value)) {
            throw new KeyAttestationException(
                sprintf(
                    'Invalid Type header claim (%s), expected %s.',
                    ValueFormatter::format($typ),
                    JwtTypesEnum::KeyAttestationJwt->value,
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
        // Appendix D.1: "alg: REQUIRED. [...] It MUST NOT be none or an identifier for a symmetric algorithm
        // (MAC)." The inherited getter refuses "none" and any algorithm this library does not know, and the
        // others it knows are all asymmetric.
        return parent::getAlgorithm() ?? throw new KeyAttestationException('No Algorithm header claim found.');
    }


    /**
     * The Issued At claim. Appendix D.1: "iat: REQUIRED (number). Integer for the time at which the key
     * attestation was issued using the syntax defined in [RFC7519]." So a NumericDate without a fraction, unlike
     * the NumericDates of other token types.
     *
     * @throws \SimpleSAML\OpenID\Exceptions\JwsException
     * @throws \SimpleSAML\OpenID\Exceptions\InvalidValueException
     */
    public function getIssuedAtNumericDate(): int
    {
        $iat = parent::getIssuedAtNumericDate() ?? throw new KeyAttestationException('No Issued At claim found.');

        if (!is_int($iat)) {
            throw new KeyAttestationException(sprintf(
                'Issued At claim (%s) is not an integer.',
                ValueFormatter::format($iat),
            ));
        }

        return $iat;
    }


    /**
     * The Expiration Time claim, when present. Appendix D.1: "exp: OPTIONAL (number). Integer for the time at
     * which the key attestation and the key(s) it is attesting expire, using the syntax defined in [RFC7519]."
     * So a NumericDate without a fraction, as getIssuedAtNumericDate() has it.
     *
     * @throws \SimpleSAML\OpenID\Exceptions\JwsException
     * @throws \SimpleSAML\OpenID\Exceptions\InvalidValueException
     */
    public function getExpirationTimeNumericDate(): ?int
    {
        $exp = parent::getExpirationTimeNumericDate();

        if (!is_null($exp) && !is_int($exp)) {
            throw new KeyAttestationException(sprintf(
                'Expiration Time claim (%s) is not an integer.',
                ValueFormatter::format($exp),
            ));
        }

        return $exp;
    }


    /**
     * The Issued At claim in whole seconds; getIssuedAtNumericDate() has it as carried.
     *
     * @throws \SimpleSAML\OpenID\Exceptions\JwsException
     * @throws \SimpleSAML\OpenID\Exceptions\InvalidValueException
     */
    public function getIssuedAt(): int
    {
        return $this->getIssuedAtNumericDate();
    }


    /**
     * Appendix D.1: "attested_keys : REQUIRED. A non-empty array of attested keys from the same key storage
     * component using the syntax of JWK as defined in [RFC7517]." Each one held to the members of a public key of
     * an asymmetric type, see Helpers\Jwk::enforcePublicKey(): a credential is bound to it, and a private key in
     * an attestation is a key that is no longer kept. The keys are checked once, on construction.
     *
     * @return non-empty-list<array<string,mixed>>
     * @throws \SimpleSAML\OpenID\Exceptions\JwsException
     * @throws \SimpleSAML\OpenID\Exceptions\InvalidValueException
     */
    public function getAttestedKeys(): array
    {
        if (is_array($this->attestedKeys)) {
            return $this->attestedKeys;
        }

        $claimKey = ClaimsEnum::AttestedKeys->value;

        $attestedKeys = $this->getPayloadClaim($claimKey) ?? throw new KeyAttestationException(
            'No Attested Keys claim found.',
        );

        if (!is_array($attestedKeys) || $attestedKeys === [] || !array_is_list($attestedKeys)) {
            throw new KeyAttestationException('Attested Keys claim is not a non-empty JSON array.');
        }

        return $this->attestedKeys = array_map(
            fn(mixed $attestedKey): array => $this->helpers->jwk()->enforcePublicKey($attestedKey, $claimKey),
            $attestedKeys,
        );
    }


    /**
     * Appendix D.1: "key_storage : OPTIONAL. A non-empty array of case sensitive strings that assert the attack
     * potential resistance of the key storage component and its keys attested in the attested_keys parameter."
     *
     * @return ?non-empty-list<non-empty-string>
     * @throws \SimpleSAML\OpenID\Exceptions\JwsException
     * @throws \SimpleSAML\OpenID\Exceptions\InvalidValueException
     */
    public function getKeyStorage(): ?array
    {
        $claimKey = ClaimsEnum::KeyStorage->value;

        $keyStorage = $this->getPayloadClaim($claimKey);

        return is_null($keyStorage) ?
        null :
        $this->helpers->type()->enforceNonEmptyListOfNonEmptyStrings($keyStorage, $claimKey);
    }


    /**
     * Appendix D.1: "user_authentication : OPTIONAL. A non-empty array of case sensitive strings that assert the
     * attack potential resistance of the user authentication methods allowed to access the private keys from the
     * attested_keys parameter."
     *
     * @return ?non-empty-list<non-empty-string>
     * @throws \SimpleSAML\OpenID\Exceptions\JwsException
     * @throws \SimpleSAML\OpenID\Exceptions\InvalidValueException
     */
    public function getUserAuthentication(): ?array
    {
        $claimKey = ClaimsEnum::UserAuthentication->value;

        $userAuthentication = $this->getPayloadClaim($claimKey);

        return is_null($userAuthentication) ?
        null :
        $this->helpers->type()->enforceNonEmptyListOfNonEmptyStrings($userAuthentication, $claimKey);
    }


    /**
     * Appendix D.1: "certification : OPTIONAL. A String that contains a URL that links to the certification of
     * the key storage component."
     *
     * @return ?non-empty-string
     * @throws \SimpleSAML\OpenID\Exceptions\JwsException
     * @throws \SimpleSAML\OpenID\Exceptions\InvalidValueException
     */
    public function getCertification(): ?string
    {
        $claimKey = ClaimsEnum::Certification->value;

        $certification = $this->getPayloadClaim($claimKey);

        return is_null($certification) ? null : $this->helpers->type()->enforceUri($certification, $claimKey);
    }


    /**
     * Appendix D.1: "nonce: OPTIONAL. String that represents a nonce provided by the Issuer to prove that a key
     * attestation was freshly generated."
     *
     * @return ?non-empty-string
     * @throws \SimpleSAML\OpenID\Exceptions\JwsException
     * @throws \SimpleSAML\OpenID\Exceptions\InvalidValueException
     */
    public function getNonce(): ?string
    {
        $claimKey = ClaimsEnum::Nonce->value;

        $nonce = $this->getPayloadClaim($claimKey);

        return is_null($nonce) ? null : $this->helpers->type()->enforceNonEmptyString($nonce, $claimKey);
    }


    /**
     * Appendix D.1: "status: OPTIONAL. JSON Object representing the supported revocation check mechanisms, such
     * as the one defined in [I-D.ietf-oauth-status-list]". Returned as carried; what it references is not
     * resolved here. PHP turns a member name such as "0" into an integer key.
     *
     * @return ?array<array-key,mixed>
     * @throws \SimpleSAML\OpenID\Exceptions\JwsException
     */
    public function getStatus(): ?array
    {
        $status = $this->getPayloadClaim(ClaimsEnum::Status->value);

        if (is_null($status)) {
            return null;
        }

        // An empty JSON object decodes into an empty array, which is a list as well.
        if (!is_array($status) || (!$this->isStatusObject && $status !== [] && array_is_list($status))) {
            throw new KeyAttestationException('Status claim is not a JSON object.');
        }

        return $status;
    }


    /**
     * Whether the given public key is one of the attested keys, compared by JWK SHA-256 Thumbprint (RFC 7638), so
     * that members other than the key material do not count. For the check Appendix D.1 has for a jwt proof,
     * with the key that verified the proof's signature.
     *
     * @param array<string,mixed> $publicJwk
     * @throws \SimpleSAML\OpenID\Exceptions\JwsException
     * @throws \SimpleSAML\OpenID\Exceptions\InvalidValueException
     */
    public function hasAttestedKey(array $publicJwk): bool
    {
        try {
            $thumbprint = (new JWK($this->helpers->jwk()->getRequiredMembers(
                $this->helpers->jwk()->enforcePublicKey($publicJwk),
            )))->thumbprint('sha256');
        } catch (Throwable) {
            return false;
        }

        foreach ($this->getAttestedKeys() as $attestedKey) {
            $attestedThumbprint = (new JWK($this->helpers->jwk()->getRequiredMembers($attestedKey)))
                ->thumbprint('sha256');

            if (hash_equals($attestedThumbprint, $thumbprint)) {
                return true;
            }
        }

        return false;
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
                ClaimsEnum::Iss->value,
                ClaimsEnum::Exp->value,
                ClaimsEnum::Nbf->value,
                ClaimsEnum::KeyStorage->value,
                ClaimsEnum::UserAuthentication->value,
                ClaimsEnum::Certification->value,
                ClaimsEnum::Nonce->value,
                ClaimsEnum::Status->value,
            ],
        );

        $this->validateByCallbacks(
            $this->getType(...),
            $this->getAlgorithm(...),
            $this->getIssuedAtNumericDate(...),
            $this->getAttestedKeys(...),
            // The base class checks these two again after this method, but only once everything here has
            // passed; listed here so that their failures are reported along with the others.
            $this->getExpirationTime(...),
            $this->getNotBefore(...),
            $this->getIssuer(...),
            $this->getKeyStorage(...),
            $this->getUserAuthentication(...),
            $this->getCertification(...),
            $this->getNonce(...),
            $this->getStatus(...),
            $this->getX509CertificateChain(...),
            function (): void {
                $this->enforceNoNullOptionalClaims([], [ClaimsEnum::X5c->value]);
            },
            ...$nullChecks,
        );
    }
}
