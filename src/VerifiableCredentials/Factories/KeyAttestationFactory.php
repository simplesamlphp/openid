<?php

declare(strict_types=1);

namespace SimpleSAML\OpenID\VerifiableCredentials\Factories;

use JsonException;
use SimpleSAML\OpenID\Algorithms\SignatureAlgorithmEnum;
use SimpleSAML\OpenID\Codebooks\ClaimsEnum;
use SimpleSAML\OpenID\Codebooks\JwtTypesEnum;
use SimpleSAML\OpenID\Exceptions\JwsParseException;
use SimpleSAML\OpenID\Exceptions\KeyAttestationException;
use SimpleSAML\OpenID\Jwk\JwkDecorator;
use SimpleSAML\OpenID\Jws\Factories\ParsedJwsFactory;
use SimpleSAML\OpenID\Jws\JwsDecorator;
use SimpleSAML\OpenID\VerifiableCredentials\KeyAttestation;
use stdClass;
use Throwable;

/**
 * @see \SimpleSAML\Test\OpenID\VerifiableCredentials\Factories\KeyAttestationFactoryTest
 */
class KeyAttestationFactory extends ParsedJwsFactory
{
    /**
     * The longest token fromCompactToken() reads unless told otherwise, in bytes: 256 KiB, room for some hundred
     * attested RSA keys and a certificate chain. It bounds the time too: the names of the members of a JSON object can
     * be chosen so that PHP takes time with the square of their number, at this length about a third of a second.
     */
    public const DEFAULT_MAX_TOKEN_LENGTH = 262144;

    /**
     * How many arrays and objects may be inside each other in the header and the payload of a token for
     * fromCompactToken(), each of the two itself included; json_decode() counts what is in the innermost one as a
     * level more. An attestation with the claims of Appendix D.1 has four.
     */
    public const MAX_NESTING_DEPTH = 16;


    /**
     * @throws \SimpleSAML\OpenID\Exceptions\JwsParseException When the token is not a JWS in any supported
     * serialization.
     * @throws \SimpleSAML\OpenID\Exceptions\JwsException When it is one, and fails a check on construction.
     */
    public function fromToken(string $token): KeyAttestation
    {
        return new KeyAttestation(
            $this->jwsDecoratorBuilder->fromToken($token),
            $this->jwsVerifierDecorator,
            $this->jwksDecoratorFactory,
            $this->jwsSerializerManagerDecorator,
            $this->timestampValidationLeeway,
            $this->helpers,
            $this->claimFactory,
        );
    }


    /**
     * Parses a key attestation from someone not trusted yet, such as a wallet: as fromToken(), and
     * - with a limit on the length of the token, held before anything is decoded: decoding takes many times the memory
     *   of the token;
     * - in the compact serialization only, the one a JWT has (RFC 7519 section 3);
     * - with a limit on the number of attested keys, held before any of them is checked, which for an RSA key takes
     *   a while;
     * - with a limit on how deep the header and the payload nest: the message of a refusal has the value it is about,
     *   indented level by level, which for a deep one takes hundreds of times the length of the token;
     * - with the JSON types of the token itself. fromToken() goes by the decoded claims, where PHP has one type for
     *   arrays and objects. Here "attested_keys", "key_storage", "user_authentication" and the "x5c" header parameter
     *   have to be arrays, and "status" an object, whatever the names of its members. The members of an attested key
     *   are still checked as decoded.
     *
     * @param int $maxAttestedKeys With a limit below one no attestation is accepted, since each has a key.
     * @param int $maxTokenLength In bytes, of the token as given.
     * @throws \SimpleSAML\OpenID\Exceptions\JwsParseException When the token is too long, or not a JWS in the compact
     * serialization.
     * @throws \SimpleSAML\OpenID\Exceptions\JwsException When it is one, and fails a check.
     */
    public function fromCompactToken(
        string $token,
        int $maxAttestedKeys,
        int $maxTokenLength = self::DEFAULT_MAX_TOKEN_LENGTH,
    ): KeyAttestation {
        if (strlen($token) > $maxTokenLength) {
            throw new JwsParseException(
                sprintf('The token is too long: %d bytes, with a limit of %d.', strlen($token), $maxTokenLength),
            );
        }

        // Nothing in another serialization matches, so of the serializers only the compact one can read the token.
        if (preg_match('/^[A-Za-z0-9_-]++\.[A-Za-z0-9_-]++\.[A-Za-z0-9_-]*+\z/', $token) !== 1) {
            throw new JwsParseException('The token is not a JWS in the compact serialization.');
        }

        // Read once: what is checked here is what the attestation gives and what its signature is verified over.
        $jwsDecorator = $this->jwsDecoratorBuilder->fromToken($token);

        $this->enforceHeaderTypes($jwsDecorator);
        $this->enforcePayloadTypes($jwsDecorator, $maxAttestedKeys);

        return new KeyAttestation(
            $jwsDecorator,
            $this->jwsVerifierDecorator,
            $this->jwksDecoratorFactory,
            $this->jwsSerializerManagerDecorator,
            $this->timestampValidationLeeway,
            $this->helpers,
            $this->claimFactory,
            true,
        );
    }


    /**
     * @throws \SimpleSAML\OpenID\Exceptions\JwsException
     */
    protected function enforceHeaderTypes(JwsDecorator $jwsDecorator): void
    {
        try {
            $header = $this->helpers->json()->decodeToObjects(
                $this->helpers->base64Url()->decode(
                    (string)$jwsDecorator->jws()->getSignature(0)->getEncodedProtectedHeader(),
                ),
                self::MAX_NESTING_DEPTH + 1,
            );
        } catch (Throwable $throwable) {
            throw new JwsParseException(
                'Unable to decode the protected header.',
                (int)$throwable->getCode(),
                $throwable,
            );
        }

        if (!$header instanceof stdClass) {
            throw new JwsParseException('The protected header is not a JSON object.');
        }

        // Before the payload is read: with "b64" it could be one which is not encoded.
        if (property_exists($header, ClaimsEnum::B64->value)) {
            throw new KeyAttestationException(
                sprintf('Token carries the %s header parameter, which a JWT may not use.', ClaimsEnum::B64->value),
            );
        }

        $this->enforceArray($header, ClaimsEnum::X5c);
    }


    /**
     * @throws \SimpleSAML\OpenID\Exceptions\JwsException
     */
    protected function enforcePayloadTypes(JwsDecorator $jwsDecorator, int $maxAttestedKeys): void
    {
        try {
            $payload = $this->helpers->json()->decodeToObjects(
                (string)$jwsDecorator->jws()->getPayload(),
                self::MAX_NESTING_DEPTH + 1,
            );
        } catch (JsonException $jsonException) {
            throw new KeyAttestationException(
                'Unable to decode the payload.',
                $jsonException->getCode(),
                $jsonException,
            );
        }

        if (!$payload instanceof stdClass) {
            throw new KeyAttestationException('The payload is not a JSON object.');
        }

        $attestedKeyCount = $this->enforceArray($payload, ClaimsEnum::AttestedKeys);
        $this->enforceArray($payload, ClaimsEnum::KeyStorage);
        $this->enforceArray($payload, ClaimsEnum::UserAuthentication);

        $status = ClaimsEnum::Status->value;

        if (property_exists($payload, $status) && !$payload->{$status} instanceof stdClass) {
            throw new KeyAttestationException(sprintf('%s is not a JSON object.', $status));
        }

        if ($attestedKeyCount > $maxAttestedKeys) {
            throw new KeyAttestationException(
                sprintf('Too many attested keys: %d, with a limit of %d.', $attestedKeyCount, $maxAttestedKeys),
            );
        }
    }


    /**
     * The number of elements of the member, 0 for one which is absent: whether it has to be there, and may be empty,
     * is for KeyAttestation to say.
     *
     * @throws \SimpleSAML\OpenID\Exceptions\KeyAttestationException When it is there and not an array.
     */
    protected function enforceArray(stdClass $object, ClaimsEnum $member): int
    {
        if (!property_exists($object, $member->value)) {
            return 0;
        }

        $value = $object->{$member->value};

        if (!is_array($value)) {
            throw new KeyAttestationException(sprintf('%s is not a JSON array.', $member->value));
        }

        return count($value);
    }


    /**
     * Signs a key attestation, as a Wallet Provider or a key storage component does. The "typ" header parameter is
     * written by the factory, whatever the given header carries. The rest is the caller's: "iat" and
     * "attested_keys", and the optional claims, in the payload, and the signer's "x5c" in the header.
     *
     * @param array<non-empty-string,mixed> $payload
     * @param array<non-empty-string,mixed> $header
     * @throws \SimpleSAML\OpenID\Exceptions\JwsException
     */
    public function fromData(
        JwkDecorator $signingKey,
        SignatureAlgorithmEnum $signatureAlgorithm,
        array $payload,
        array $header = [],
    ): KeyAttestation {
        $header[ClaimsEnum::Typ->value] = JwtTypesEnum::KeyAttestationJwt->value;

        return new KeyAttestation(
            $this->jwsDecoratorBuilder->fromData(
                $signingKey,
                $signatureAlgorithm,
                $payload,
                $header,
            ),
            $this->jwsVerifierDecorator,
            $this->jwksDecoratorFactory,
            $this->jwsSerializerManagerDecorator,
            $this->timestampValidationLeeway,
            $this->helpers,
            $this->claimFactory,
        );
    }
}
