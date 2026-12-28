<?php

declare(strict_types=1);

namespace SimpleSAML\OpenID\Jws;

use JsonException;
use SimpleSAML\OpenID\Algorithms\SignatureAlgorithmEnum;
use SimpleSAML\OpenID\Codebooks\ClaimsEnum;
use SimpleSAML\OpenID\Decorators\DateIntervalDecorator;
use SimpleSAML\OpenID\Exceptions\InvalidValueException;
use SimpleSAML\OpenID\Exceptions\JwsException;
use SimpleSAML\OpenID\Factories\ClaimFactory;
use SimpleSAML\OpenID\Helpers;
use SimpleSAML\OpenID\Jwks\Factories\JwksDecoratorFactory;
use SimpleSAML\OpenID\Serializers\JwsSerializerEnum;
use SimpleSAML\OpenID\Serializers\JwsSerializerManagerDecorator;
use SimpleSAML\OpenID\Utils\ValueFormatter;
use SimpleSAML\OpenID\X509\CertificateChain;
use stdClass;
use Throwable;

/**
 * The getters for claims and header parameters that are strings by definition (iss, sub, jti, id, kid, typ, alg)
 * take a JSON string only, and refuse a number or a boolean rather than cast it into a string the token never
 * carried.
 *
 * The timestamp getters (exp, nbf, iat) take an RFC 7519 NumericDate only, a JSON number, and refuse a numeric
 * string rather than cast it. They hold the claim against the clock with the fraction of a second it may carry,
 * and the clock's own fraction (currentTime()). The get*NumericDate() getters return the claim as carried, the
 * others in whole seconds, truncated.
 *
 * @see \SimpleSAML\Test\OpenID\Jws\ParsedJwsTest
 */
class ParsedJws
{
    /**
     * Protected headers, by the index of their signature.
     *
     * @var array<int,array<string,mixed>>
     */
    protected array $headers = [];

    /**
     * @var array<string,mixed>
     */
    protected ?array $payload = null;

    /**
     * One for each serialization and signature asked for.
     *
     * @var array<string,string>
     */
    protected array $tokens = [];


    public function __construct(
        protected readonly JwsDecorator $jwsDecorator,
        protected readonly JwsVerifierDecorator $jwsVerifierDecorator,
        protected readonly JwksDecoratorFactory $jwksDecoratorFactory,
        protected readonly JwsSerializerManagerDecorator $jwsSerializerManagerDecorator,
        protected readonly DateIntervalDecorator $timestampValidationLeeway,
        protected readonly Helpers $helpers,
        protected readonly ClaimFactory $claimFactory,
    ) {
        // One of no particular type may be there to be read only, and for somebody else to verify.
        if (static::class !== self::class) {
            $this->validateHeader();
        }

        $this->validate();
        $this->validateCommonTimestamps();
    }


    /**
     * What holds for the header of every signature this library verifies, and so of every token type, without any of
     * them having to ask for it. The algorithm is not asked for: a token with one the verifier does not know, or
     * without any, does not verify in any case.
     *
     * @throws \SimpleSAML\OpenID\Exceptions\JwsException
     */
    protected function validateHeader(int $signatureId = 0): void
    {
        $this->validateByCallbacks(
            fn() => $this->enforceNoCriticalHeaderParameters($signatureId),
            fn() => $this->enforceNoUnencodedPayloadOption($signatureId),
        );
    }


    protected function validate(): void
    {
    }


    protected function validateCommonTimestamps(): void
    {
        $this->validateByCallbacks(
            $this->getExpirationTime(...),
            $this->getNotBefore(...),
            $this->getIssuedAt(...),
        );
    }


    /**
     * Whether the Expiration Time (exp) claim should be validated against the current time. Subclasses which
     * represent tokens that are legitimately used after expiry (like the ID Token Hint) may override this to
     * accept expired tokens. Note that the Not Before (nbf) and Issued At (iat) checks are intentionally not
     * covered here: a previously issued token always has those in the past, so a future value remains invalid.
     */
    protected function shouldValidateExpirationTime(): bool
    {
        return true;
    }


    /**
     * The clock the timestamps are held against: the current time in seconds, with a fraction, since a NumericDate
     * may carry one. A whole-second clock such as time() rounds the present down, so within its second an "exp"
     * of 10.5 would still pass at 10.7, and an "iat" of 10.5 with no leeway would be refused at 10.7 as lying
     * ahead. For whole-second claims and a whole-second leeway the two clocks give the same verdicts. Tests
     * override it to pin the time.
     */
    protected function currentTime(): float
    {
        return microtime(true);
    }


    /**
     * @throws \SimpleSAML\OpenID\Exceptions\JwsException
     */
    protected function validateByCallbacks(callable ...$calls): void
    {
        $errors = [];

        foreach ($calls as $call) {
            try {
                call_user_func($call);
            } catch (Throwable $exception) {
                $errors[] = sprintf('%s: %s', $exception::class, ValueFormatter::formatMessage($exception));
            }
        }

        if ($errors !== []) {
            throw new JwsException('JWS not valid: ' . implode('; ', $errors));
        }
    }


    /**
     * Rejects a token whose header marks any parameter as critical.
     *
     * RFC 7515 section 4.1.11: "If any of the listed extension Header Parameters are not understood and supported
     * by the recipient, then the JWS is invalid." and "This Header Parameter MUST be understood and processed by
     * implementations." This library implements no JWS extension, so whatever "crit" lists is by construction
     * something the code here does not understand; verifying the signature and reading the claims out anyway
     * would be skipping semantics the producer said were mandatory.
     *
     * Presence is what is checked, not the value: the section forbids the empty list, and a "crit" present with
     * any other malformed value is a declaration that can not be honoured either. So does one in the unprotected
     * header, where the section does not allow it: "When used, this Header Parameter MUST be integrity protected".
     *
     * @throws \SimpleSAML\OpenID\Exceptions\JwsException
     */
    protected function enforceNoCriticalHeaderParameters(int $signatureId = 0): void
    {
        $claimKey = ClaimsEnum::Crit->value;
        $header = $this->getHeader($signatureId) + $this->getUnprotectedHeader($signatureId);

        if (!array_key_exists($claimKey, $header)) {
            return;
        }

        throw new JwsException(
            sprintf(
                'Token marks header parameters as critical, and none are supported: %s.',
                ValueFormatter::format($header[$claimKey]),
            ),
        );
    }


    /**
     * Rejects a token whose header carries the RFC 7797 "b64" parameter. Every token type here is a JWT.
     *
     * RFC 7797 section 7: "For interoperability reasons, JSON Web Tokens [JWT] MUST NOT use "b64" with a "false"
     * value." and section 6: "The "crit" Header Parameter MUST be included with "b64" in its set of values when
     * using the "b64" Header Parameter to cause implementations not implementing "b64" to reject the JWS (instead
     * of it being misinterpreted)." A "b64" that comes with "crit" falls to enforceNoCriticalHeaderParameters();
     * one that comes without it is a header the producer was not allowed to write, and the underlying verifier
     * would honour it all the same, accepting a raw, unencoded payload under a valid signature. So it is refused
     * whatever its value: section 7 also has a producer omit it when it would be "true". And whichever header it is
     * in, though section 3 allows it in the protected one only.
     *
     * @throws \SimpleSAML\OpenID\Exceptions\JwsException
     */
    protected function enforceNoUnencodedPayloadOption(int $signatureId = 0): void
    {
        $claimKey = ClaimsEnum::B64->value;
        $header = $this->getHeader($signatureId) + $this->getUnprotectedHeader($signatureId);

        if (!array_key_exists($claimKey, $header)) {
            return;
        }

        throw new JwsException(
            sprintf(
                'Token carries the %s header parameter, which a JWT may not use: %s.',
                $claimKey,
                ValueFormatter::format($header[$claimKey]),
            ),
        );
    }


    /**
     * Enforces that the given optional claims are optional by being absent, rather than by being present with a
     * null value. For a subclass to call from its validate() with the claims its token type treats as optional.
     *
     * The getters read a claim with `??` and return null for one that is missing, which makes an explicit null
     * indistinguishable from an omission and would let it pass for a claim that was never there. Checked once
     * here, so that after construction the getters only ever see an absent claim or a valid one.
     *
     * @param string[] $payloadClaimKeys
     * @param string[] $headerClaimKeys
     * @throws \SimpleSAML\OpenID\Exceptions\JwsException
     */
    protected function enforceNoNullOptionalClaims(array $payloadClaimKeys, array $headerClaimKeys = []): void
    {
        $payload = $this->getPayload();
        $header = $this->getHeader();

        foreach ($payloadClaimKeys as $claimKey) {
            if (array_key_exists($claimKey, $payload) && is_null($payload[$claimKey])) {
                throw new JwsException(
                    sprintf('Claim %s is present and null, which is not a value it may take.', $claimKey),
                );
            }
        }

        foreach ($headerClaimKeys as $claimKey) {
            if (array_key_exists($claimKey, $header) && is_null($header[$claimKey])) {
                throw new JwsException(
                    sprintf('Claim %s is present and null, which is not a value it may take.', $claimKey),
                );
            }
        }
    }


    /**
     * @return array<string,mixed>
     * @throws \SimpleSAML\OpenID\Exceptions\JwsException
     */
    public function getHeader(int $signatureId = 0): array
    {
        try {
            return $this->headers[$signatureId] ??= $this->jwsDecorator
                ->jws()
                ->getSignature($signatureId)
                ->getProtectedHeader();
        } catch (Throwable $throwable) {
            throw new JwsException('Unable to get protected header.', (int)$throwable->getCode(), $throwable);
        }
    }


    /**
     * The header no signature covers, which only a token in one of the JSON serializations can have.
     *
     * @return array<string,mixed>
     * @throws \SimpleSAML\OpenID\Exceptions\JwsException
     */
    protected function getUnprotectedHeader(int $signatureId = 0): array
    {
        try {
            return $this->jwsDecorator->jws()->getSignature($signatureId)->getHeader();
        } catch (Throwable $throwable) {
            throw new JwsException('Unable to get unprotected header.', (int)$throwable->getCode(), $throwable);
        }
    }


    /**
     * @param non-empty-string $key
     * @throws \SimpleSAML\OpenID\Exceptions\JwsException
     */
    public function getHeaderClaim(string $key): mixed
    {
        return $this->getHeader()[$key] ?? null;
    }


    /**
     * @throws \SimpleSAML\OpenID\Exceptions\JwsException
     */
    public function getPayloadClaim(string $key): mixed
    {
        return $this->getPayload()[$key] ?? null;
    }


    /**
     * Whether the payload carries the claim at all, as distinct from carrying it with a null value, which
     * getPayloadClaim() cannot tell from an absent one.
     *
     * @throws \SimpleSAML\OpenID\Exceptions\JwsException
     */
    public function hasPayloadClaim(string $key): bool
    {
        return array_key_exists($key, $this->getPayload());
    }


    /**
     * Whether the protected header carries the parameter at all, as distinct from carrying it with a null value.
     *
     * @throws \SimpleSAML\OpenID\Exceptions\JwsException
     */
    public function hasHeaderClaim(string $key): bool
    {
        return array_key_exists($key, $this->getHeader());
    }


    public function getNestedPayloadClaim(int|string ...$keys): mixed
    {
        return $this->helpers->arr()->getNestedValue(
            $this->getPayload(),
            ...$keys,
        );
    }


    public function getToken(
        JwsSerializerEnum $jwsSerializerEnum = JwsSerializerEnum::Compact,
        ?int $signatureIndex = null,
    ): string {
        $key = $jwsSerializerEnum->value . ' ' . $signatureIndex;

        return $this->tokens[$key] ??= $this->jwsSerializerManagerDecorator->serialize(
            $jwsSerializerEnum->value,
            $this->jwsDecorator,
            $signatureIndex,
        );
    }


    /**
     * @throws \SimpleSAML\OpenID\Exceptions\JwsException
     * @return array<string,mixed>
     */
    public function getPayload(): array
    {
        if (is_array($this->payload)) {
            return $this->payload;
        }

        $payloadString = $this->jwsDecorator->jws()->getPayload();
        if (in_array($payloadString, [null, '', '0'], true)) {
            return $this->payload = [];
        }

        try {
            /** @var ?array<string,mixed> $payload */
            $payload = $this->helpers->json()->decode($payloadString);
            return $this->payload = is_array($payload) ? $payload : [];
        } catch (JsonException $jsonException) {
            throw new JwsException('Unable to decode JWS payload.', $jsonException->getCode(), $jsonException);
        }
    }


    /**
     * Whether the claim is a JSON object. The payload as an array does not tell: an empty object is the same there as
     * an empty list, and one with the members "0", "1" and so on is the same as a list with elements.
     *
     * @param string ...$members The way from the claim to the value in question, if it is one inside of the claim.
     * @throws \SimpleSAML\OpenID\Exceptions\JwsException
     */
    protected function isPayloadClaimObject(string $key, string ...$members): bool
    {
        if (!is_array($this->getPayloadClaim($key))) {
            return false;
        }

        try {
            $value = $this->helpers->json()->decodeToObjects((string)$this->jwsDecorator->jws()->getPayload());
        } catch (JsonException $jsonException) {
            throw new JwsException('Unable to decode JWS payload.', $jsonException->getCode(), $jsonException);
        }

        foreach ([$key, ...$members] as $name) {
            $value = $value instanceof stdClass ? $value->{$name} ?? null : null;
        }

        return $value instanceof stdClass;
    }


    /**
     * For a claim which is an array, before its elements are looked at: there an object can look the same.
     *
     * @param string ...$members The way from the claim to the array, if it is one inside of the claim.
     * @throws \SimpleSAML\OpenID\Exceptions\InvalidValueException
     * @throws \SimpleSAML\OpenID\Exceptions\JwsException
     */
    protected function enforcePayloadClaimIsNoObject(string $key, string ...$members): void
    {
        if ($this->isPayloadClaimObject($key, ...$members)) {
            throw new InvalidValueException(
                sprintf('Claim %s is a JSON object, not an array.', implode('.', [$key, ...$members])),
            );
        }
    }


    /**
     * Verifies the signature with a key of the given key set. A signature the verifier can not check with these
     * keys at all, such as one made with an algorithm the verifier was not built with, which the JOSE library
     * throws for rather than answering false, is a signature which does not verify: a JwsException, with the
     * library's exception as the previous one. A key set which can not be read is the caller's, and throws as
     * the JOSE library has it.
     *
     * A token in a JSON serialization can have several signatures, each with a header of its own. What a token of a
     * particular type says in its header, its type included, is read from the first one, so only that one can verify
     * it. Of a ParsedJws itself any can, and getHeader() has the header of each.
     *
     * @throws \SimpleSAML\OpenID\Exceptions\JwsException
     * @phpstan-ignore missingType.iterableValue (JWKS array is validated later)
     */
    public function verifyWithKeySet(array $jwks, int $signatureIndex = 0): void
    {
        $this->verifyWithAnyKeyOf($jwks, $signatureIndex);
    }


    /**
     * For a token whose specification has the "kid" header parameter name the key: verifies the signature with that
     * key, and with no other of the set. However many keys there are in the set, only one is tried, and what is wrong
     * with another one makes no difference (RFC 7517 section 5: it should be ignored).
     *
     * @throws \SimpleSAML\OpenID\Exceptions\JwsException
     * @phpstan-ignore missingType.iterableValue (JWKS array is validated later)
     */
    public function verifyWithKeyNamedInHeader(array $jwks, int $signatureIndex = 0): void
    {
        $keyId = $this->getHeader($signatureIndex)[ClaimsEnum::Kid->value] ?? null;

        if (!is_string($keyId) || $keyId === '') {
            throw new JwsException('No Key ID header parameter, which has to name the key the token is signed with.');
        }

        $keys = $jwks[ClaimsEnum::Keys->value] ?? null;

        if (!is_array($keys) || !array_is_list($keys) || $keys !== array_filter($keys, is_array(...))) {
            throw new JwsException('Could not verify JWS signature: the JWKS has no list of keys.');
        }

        $namedKeys = array_filter(
            $keys,
            static fn(array $key): bool => ($key[ClaimsEnum::Kid->value] ?? null) === $keyId,
        );

        if (count($namedKeys) !== 1) {
            throw new JwsException(sprintf(
                'Could not verify JWS signature: %d keys with the Key ID %s in the JWKS, where one is expected.',
                count($namedKeys),
                ValueFormatter::format($keyId),
            ));
        }

        $this->verifyWithAnyKeyOf([ClaimsEnum::Keys->value => array_values($namedKeys)], $signatureIndex);
    }


    /**
     * @throws \SimpleSAML\OpenID\Exceptions\JwsException
     * @phpstan-ignore missingType.iterableValue (JWKS array is validated later)
     */
    protected function verifyWithAnyKeyOf(array $jwks, int $signatureIndex): void
    {
        if ($signatureIndex !== 0 && static::class !== self::class) {
            throw new JwsException('Only the first signature can verify this token, since its header is read there.');
        }

        $this->validateHeader($signatureIndex);

        $jwksDecorator = $this->jwksDecoratorFactory->fromKeySetData($jwks);

        try {
            $isVerified = $this->jwsVerifierDecorator->verifyWithKeySet(
                $this->jwsDecorator,
                $jwksDecorator,
                $signatureIndex,
            );
        } catch (Throwable $throwable) {
            throw new JwsException(
                'Could not verify JWS signature: ' . ValueFormatter::formatMessage($throwable),
                (int)$throwable->getCode(),
                $throwable,
            );
        }

        if (!$isVerified) {
            throw new JwsException('Could not verify JWS signature.');
        }
    }


    /**
     * Verifies the signature with the given key. The caller has chosen it, so it need not have the "kid" the token's
     * header names, whatever verifyWithKeySet() asks for.
     *
     * @param mixed[] $key
     * @throws \SimpleSAML\OpenID\Exceptions\JwsException
     */
    public function verifyWithKey(array $key): void
    {
        $this->verifyWithAnyKeyOf([ClaimsEnum::Keys->value => [$key]], 0);
    }


    /**
     * The "x5c" header parameter as the token carries it. RFC 7515 section 4.1.6: "The certificate or certificate
     * chain is represented as a JSON array of certificate value strings." What the strings hold is
     * X509\Factories\CertificateFactory::chainFromX5c()'s to read.
     *
     * @return ?non-empty-list<non-empty-string>
     * @throws \SimpleSAML\OpenID\Exceptions\JwsException
     * @throws \SimpleSAML\OpenID\Exceptions\InvalidValueException
     */
    public function getX509CertificateChain(): ?array
    {
        $claimKey = ClaimsEnum::X5c->value;

        $x5c = $this->getHeaderClaim($claimKey);

        return is_null($x5c) ? null : $this->helpers->type()->enforceNonEmptyListOfNonEmptyStrings($x5c, $claimKey);
    }


    /**
     * Verifies the signature with the key of the leaf certificate of a validated certificate path: the one
     * X509\CertificatePathValidator::validate() returns for the token's "x5c" and the caller's trust anchors.
     * The path has to start with the token's first "x5c" certificate, so that the key is the one the token
     * names, and the key has to be one the token's algorithm can be used with
     * (Helpers\Jwk::enforceKeyFitsSignatureAlgorithm()).
     *
     * @throws \SimpleSAML\OpenID\Exceptions\JwsException
     * @throws \SimpleSAML\OpenID\Exceptions\InvalidValueException
     */
    public function verifyWithX509CertificatePath(CertificateChain $validatedPath): void
    {
        $x5c = $this->getX509CertificateChain() ?? throw new JwsException(
            'No X.509 certificate chain header claim found.',
        );

        if (!hash_equals($validatedPath->getLeaf()->getX5cValue(), $x5c[0])) {
            throw new JwsException('The certificate path does not start with the first certificate of the token.');
        }

        $algorithm = $this->getAlgorithm() ?? throw new JwsException('No Algorithm header claim found.');

        try {
            $jwk = $validatedPath->getLeaf()->getPublicKeyJwk();
            $this->helpers->jwk()->enforceKeyFitsSignatureAlgorithm(
                $jwk,
                SignatureAlgorithmEnum::from($algorithm),
                ClaimsEnum::X5c->value,
            );
        } catch (Throwable $throwable) {
            throw new JwsException(
                'The key of the leaf certificate can not verify the token: ' .
                ValueFormatter::formatMessage($throwable),
                (int)$throwable->getCode(),
                $throwable,
            );
        }

        $this->verifyWithKey($jwk);
    }


    /**
     * RFC 7519 section 4.1.1: "The "iss" value is a case-sensitive string containing a StringOrURI value." Section
     * 2 defines a StringOrURI as "A JSON string value, with the additional requirement that while arbitrary string
     * values MAY be used, any value containing a ":" character MUST be a URI [RFC3986]."
     *
     * @return ?non-empty-string
     * @throws \SimpleSAML\OpenID\Exceptions\InvalidValueException
     * @throws \SimpleSAML\OpenID\Exceptions\JwsException
     */
    public function getIssuer(): ?string
    {
        $claimKey = ClaimsEnum::Iss->value;

        $iss = $this->getPayloadClaim($claimKey);

        return is_null($iss) ? null : $this->helpers->type()->enforceNonEmptyString($iss, $claimKey);
    }


    /**
     * RFC 7519 section 4.1.2: "The "sub" value is a case-sensitive string containing a StringOrURI value."
     *
     * @return ?non-empty-string
     * @throws \SimpleSAML\OpenID\Exceptions\InvalidValueException
     * @throws \SimpleSAML\OpenID\Exceptions\JwsException
     */
    public function getSubject(): ?string
    {
        $claimKey = ClaimsEnum::Sub->value;

        $sub = $this->getPayloadClaim($claimKey);

        return is_null($sub) ? null : $this->helpers->type()->enforceNonEmptyString($sub, $claimKey);
    }


    /**
     * @return ?string[]
     * @throws \SimpleSAML\OpenID\Exceptions\InvalidValueException
     * @throws \SimpleSAML\OpenID\Exceptions\JwsException
     */
    public function getAudience(): ?array
    {
        $aud = $this->getPayloadClaim(ClaimsEnum::Aud->value);

        if (is_null($aud)) {
            return null;
        }

        if (is_array($aud)) {
            $this->enforcePayloadClaimIsNoObject(ClaimsEnum::Aud->value);

            return array_map(
                fn(mixed $value): string => $this->helpers->type()->enforceString($value, ClaimsEnum::Aud->value),
                $this->helpers->type()->enforceList($aud, ClaimsEnum::Aud->value),
            );
        }

        if (is_string($aud)) {
            return [$aud];
        }

        throw new JwsException(sprintf('Invalid audience claim format: %s', ValueFormatter::format($aud)));
    }


    /**
     * RFC 7519 section 4.1.7: "The "jti" value is a case-sensitive string."
     *
     * @throws \SimpleSAML\OpenID\Exceptions\JwsException
     * @throws \SimpleSAML\OpenID\Exceptions\ClientAssertionException
     * @throws \SimpleSAML\OpenID\Exceptions\InvalidValueException
     * @return ?non-empty-string
     */
    public function getJwtId(): ?string
    {
        $claimKey = ClaimsEnum::Jti->value;

        $jti = $this->getPayloadClaim($claimKey);

        return is_null($jti) ? null : $this->helpers->type()->enforceNonEmptyString($jti, $claimKey);
    }


    /**
     * The Expiration Time claim as the token carries it, a fraction of a second included.
     *
     * RFC 7519 section 4.1.4: "Its value MUST be a number containing a NumericDate value.", which section 2 has
     * be a JSON numeric value for which "non-integer values can be represented".
     *
     * @throws \SimpleSAML\OpenID\Exceptions\JwsException
     * @throws \SimpleSAML\OpenID\Exceptions\InvalidValueException
     */
    public function getExpirationTimeNumericDate(): int|float|null
    {
        $claimKey = ClaimsEnum::Exp->value;

        $exp = $this->getPayloadClaim($claimKey);

        if (is_null($exp)) {
            return null;
        }

        $exp = $this->helpers->type()->enforceNumericDate($exp, $claimKey);

        // RFC 7519 section 4.1.4 has the current time strictly before the expiration time (RFC 9068 section 4
        // repeats it for access tokens: "The current time MUST be before the time represented by the "exp"
        // claim."), so the moment the deadline is reached, leeway included, the token is already expired.
        if (
            $this->shouldValidateExpirationTime() &&
            $exp + $this->timestampValidationLeeway->getInSeconds() <= $this->currentTime()
        ) {
            throw new JwsException(sprintf('Expiration Time claim (%s) is not after current time.', $exp));
        }

        return $exp;
    }


    /**
     * The Expiration Time claim in whole seconds, truncated; getExpirationTimeNumericDate() has it as carried.
     *
     * @throws \SimpleSAML\OpenID\Exceptions\JwsException
     * @throws \SimpleSAML\OpenID\Exceptions\InvalidValueException
     */
    public function getExpirationTime(): ?int
    {
        $exp = $this->getExpirationTimeNumericDate();

        return is_null($exp) ? null : (int)$exp;
    }


    /**
     * The Not Before claim as the token carries it, a fraction of a second included.
     *
     * RFC 7519 section 4.1.5: "Its value MUST be a number containing a NumericDate value."
     *
     * @throws \SimpleSAML\OpenID\Exceptions\JwsException
     * @throws \SimpleSAML\OpenID\Exceptions\InvalidValueException
     */
    public function getNotBeforeNumericDate(): int|float|null
    {
        $claimKey = ClaimsEnum::Nbf->value;

        $nbf = $this->getPayloadClaim($claimKey);

        if (is_null($nbf)) {
            return null;
        }

        $nbf = $this->helpers->type()->enforceNumericDate($nbf, $claimKey);

        // Section 4.1.5 has the current time "after or equal to" the not-before time, so the token is refused only
        // while that time, less the leeway, still lies ahead.
        if ($nbf - $this->timestampValidationLeeway->getInSeconds() > $this->currentTime()) {
            throw new JwsException(sprintf('Not Before claim (%s) is higher than current time.', $nbf));
        }

        return $nbf;
    }


    /**
     * The Not Before claim in whole seconds, truncated; getNotBeforeNumericDate() has it as carried.
     *
     * @throws \SimpleSAML\OpenID\Exceptions\JwsException
     * @throws \SimpleSAML\OpenID\Exceptions\InvalidValueException
     */
    public function getNotBefore(): ?int
    {
        $nbf = $this->getNotBeforeNumericDate();

        return is_null($nbf) ? null : (int)$nbf;
    }


    /**
     * The Issued At claim as the token carries it, a fraction of a second included.
     *
     * RFC 7519 section 4.1.6: "Its value MUST be a number containing a NumericDate value." A token issued further
     * ahead than the leeway allows is refused.
     *
     * @throws \SimpleSAML\OpenID\Exceptions\JwsException
     * @throws \SimpleSAML\OpenID\Exceptions\InvalidValueException
     */
    public function getIssuedAtNumericDate(): int|float|null
    {
        $claimKey = ClaimsEnum::Iat->value;

        $iat = $this->getPayloadClaim($claimKey);

        if (is_null($iat)) {
            return null;
        }

        $iat = $this->helpers->type()->enforceNumericDate($iat, $claimKey);

        if ($iat - $this->timestampValidationLeeway->getInSeconds() > $this->currentTime()) {
            throw new JwsException(sprintf('Issued At claim (%s) is greater than current time.', $iat));
        }

        return $iat;
    }


    /**
     * The Issued At claim in whole seconds, truncated; getIssuedAtNumericDate() has it as carried.
     *
     * @throws \SimpleSAML\OpenID\Exceptions\JwsException
     * @throws \SimpleSAML\OpenID\Exceptions\InvalidValueException
     */
    public function getIssuedAt(): ?int
    {
        $iat = $this->getIssuedAtNumericDate();

        return is_null($iat) ? null : (int)$iat;
    }


    /**
     * @return ?non-empty-string
     * @throws \SimpleSAML\OpenID\Exceptions\JwsException
     * @throws \SimpleSAML\OpenID\Exceptions\InvalidValueException
     */
    public function getIdentifier(): ?string
    {
        $claimKey = ClaimsEnum::Id->value;

        $id = $this->getPayloadClaim($claimKey);

        return is_null($id) ? null : $this->helpers->type()->enforceNonEmptyString($id, $claimKey);
    }


    /**
     * RFC 7515 section 4.1.4: "The structure of the "kid" value is unspecified. Its value MUST be a case-sensitive
     * string."
     *
     * @return ?non-empty-string
     * @throws \SimpleSAML\OpenID\Exceptions\JwsException
     * @throws \SimpleSAML\OpenID\Exceptions\InvalidValueException
     */
    public function getKeyId(): ?string
    {
        $claimKey = ClaimsEnum::Kid->value;

        $kid = $this->getHeaderClaim($claimKey);

        return is_null($kid) ? null : $this->helpers->type()->enforceNonEmptyString($kid, $claimKey);
    }


    /**
     * RFC 7515 section 4.1.9: a media type, which is a string.
     *
     * @return ?non-empty-string
     * @throws \SimpleSAML\OpenID\Exceptions\JwsException
     * @throws \SimpleSAML\OpenID\Exceptions\InvalidValueException
     */
    public function getType(): ?string
    {
        $claimKey = ClaimsEnum::Typ->value;

        $typ = $this->getHeaderClaim($claimKey);

        return is_null($typ) ? null : $this->helpers->type()->enforceNonEmptyString($typ, $claimKey);
    }


    /**
     * RFC 7515 section 4.1.1: "The "alg" value is a case-sensitive ASCII string containing a StringOrURI value."
     * One this library does not know, and "none", are refused.
     *
     * @return ?non-empty-string
     * @throws \SimpleSAML\OpenID\Exceptions\JwsException
     * @throws \SimpleSAML\OpenID\Exceptions\InvalidValueException
     */
    public function getAlgorithm(): ?string
    {
        $claimKey = ClaimsEnum::Alg->value;

        $alg = $this->getHeaderClaim($claimKey);

        if (is_null($alg)) {
            return null;
        }

        $alg = $this->helpers->type()->enforceNonEmptyString($alg, $claimKey);

        $algEnum = SignatureAlgorithmEnum::tryFrom($alg) ?? throw new JwsException(
            'Invalid Algorithm header claim.',
        );

        if ($algEnum->isNone()) {
            throw new JwsException('Invalid Algorithm header claim (none).');
        }

        return $alg;
    }
}
