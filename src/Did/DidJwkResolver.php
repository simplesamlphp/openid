<?php

declare(strict_types=1);

namespace SimpleSAML\OpenID\Did;

use SimpleSAML\OpenID\Codebooks\ClaimsEnum;
use SimpleSAML\OpenID\Codebooks\PublicKeyUseEnum;
use SimpleSAML\OpenID\Exceptions\DidException;
use SimpleSAML\OpenID\Helpers;
use SimpleSAML\OpenID\Utils\ValueFormatter;

/**
 * Utility class for resolving DID JWK values to JWK format.
 * @see \SimpleSAML\Test\OpenID\Did\DidJwkResolverTest
 */
class DidJwkResolver
{
    /** What every did:jwk value starts with. */
    public const PREFIX = 'did:jwk:';

    /**
     * Longest encoded JWK this will decode.
     *
     * Nothing legitimate comes close: the largest public JWK any supported key type produces is an
     * RSA-4096 one, which is a few hundred base64url characters. The bound exists because the value
     * arrives in a proof key identifier chosen by whoever is being authenticated, and without it a
     * base64url decode and a JSON decode are both run over a string as long as the request allowed.
     * The did:key path is bounded the same way, by MultibaseKeyDecoder::MAX_BASE58_LENGTH.
     */
    public const MAX_ENCODED_JWK_LENGTH = 4096;


    public function __construct(
        protected readonly Helpers $helpers,
        protected readonly PublicJwkValidator $publicJwkValidator = new PublicJwkValidator(),
    ) {
    }


    /**
     * Extract JWK from a did:jwk value.
     *
     * @param string $didJwk The did:jwk value (e.g., did:jwk:eyJrdHkiOiJPS1AiLCJjcnYiOiJFZDI1NTE5IiwidXNlIjoic2lnIiwieCI6IjExLU9fSjZfSzhfbXUyXzVfSzhfbXUyXzVfSzhfbXUyXzUifQ)
     * @return mixed[] The JWK representation of the key
     * @throws \SimpleSAML\OpenID\Exceptions\DidException If the did:jwk format is invalid or
         unsupported, or the encoded value is longer than any supported key needs
     */
    public function extractJwkFromDidJwk(string $didJwk): array
    {
        // Validate the did:jwk format
        if (!str_starts_with($didJwk, self::PREFIX)) {
            throw new DidException('Invalid did:jwk format. Must start with "did:jwk:"');
        }

        // Extract the base64url-encoded JWK
        $encodedJwk = substr($didJwk, strlen(self::PREFIX));

        // Refused before anything decodes it, since both decodes below allocate in proportion to the
        // length of a value that whoever is being authenticated chose.
        if (strlen($encodedJwk) > self::MAX_ENCODED_JWK_LENGTH) {
            throw new DidException(
                sprintf(
                    'Encoded did:jwk value is longer than the %d characters any supported key needs.',
                    self::MAX_ENCODED_JWK_LENGTH,
                ),
            );
        }

        try {
            // Decode the base64url encoded string
            $jsonJwk = $this->helpers->base64Url()->decode($encodedJwk);

            // Parse the JSON JWK
            $jwk = $this->helpers->json()->decode($jsonJwk);

            if (!is_array($jwk)) {
                throw new DidException('Decoded did:jwk is not a valid JSON object.');
            }

            return $jwk;
        } catch (\Exception $exception) {
            throw new DidException(
                'Error processing did:jwk: ' . ValueFormatter::formatMessage($exception),
                0,
                $exception,
            );
        }
    }


    /**
     * Generate a did:jwk value from a JWK array.
     *
     * The JWK must be a public key, as PublicJwkValidator has it, whose "use", if it has one, is "sig" or
     * "enc". A private key, or one of a type a DID document can not carry, is refused rather than reduced to
     * its public members, since a caller handing one over has mistaken which key it holds.
     *
     * @param mixed[] $jwk The JWK representation of the public key
     * @return string The did:jwk value (e.g., did:jwk:eyJrdHkiOiJPS1AiLCJjcnYiOiJFZDI1NTE5IiwieCI6IjExcVlBWUt4Q3JmVlNfN1R5V1FIT2c3aGN2UGFwaU1scndJYWFQY0hVUm8ifQ)
     * @throws \JsonException If the JWK cannot be encoded to JSON
     * @throws \SimpleSAML\OpenID\Exceptions\DidException If the JWK is not a public key a did:jwk document
         can be built for, or it encodes to more than a did:jwk value may carry
     */
    public function generateDidJwkFromJwk(array $jwk): string
    {
        $jsonJwk = $this->helpers->json()->encode($jwk);
        $encodedJwk = $this->helpers->base64Url()->encode($jsonJwk);

        // The same bound extraction applies, checked as extraction checks it: before anything is decoded. The
        // identifier must resolve, and what pushes a public key past the bound is members a verification
        // method has no use for, a certificate chain most of all.
        if (strlen($encodedJwk) > self::MAX_ENCODED_JWK_LENGTH) {
            throw new DidException(
                sprintf(
                    'The JWK encodes to more than the %d characters a did:jwk value may carry. Remove ' .
                    'members a verification method does not need, such as private key members or a ' .
                    'certificate chain.',
                    self::MAX_ENCODED_JWK_LENGTH,
                ),
            );
        }

        // A did:jwk value is an identifier, handed to anyone the holder deals with, so whatever goes into
        // it is disclosed. The key is checked as resolution will read it back, not as the array given,
        // whose values JSON encoding may turn into others (a backed enum into its value, for one).
        $this->enforceResolvableKey($jsonJwk);

        return self::PREFIX . $encodedJwk;
    }


    /**
     * Enforces what DidDocumentFactory::forDidJwk() holds the key of a did:jwk value to, so that this class
     * never emits an identifier naming a key it would then refuse: JSON extractJwkFromDidJwk() can read back,
     * public key members only, see PublicJwkValidator, and a "use" the document's verification relationships
     * can be derived from, see DidDocumentFactory::relationshipsFor().
     *
     * @throws \SimpleSAML\OpenID\Exceptions\DidException
     */
    protected function enforceResolvableKey(string $jsonJwk): void
    {
        try {
            $jwk = $this->helpers->json()->decode($jsonJwk);
        } catch (\JsonException $jsonException) {
            throw new DidException(
                'The JWK can not be read back from JSON as resolution reads it: ' .
                ValueFormatter::formatMessage($jsonException),
                0,
                $jsonException,
            );
        }

        if (!is_array($jwk)) {
            throw new DidException('The JWK is not a JSON object.');
        }

        $this->publicJwkValidator->validate($jwk);

        // Exactly the test relationshipsFor() applies, rather than leaning on the validator to have refused a
        // "use" which is not a string: the validator is the caller's to choose.
        $use = $jwk[ClaimsEnum::Use->value] ?? null;

        if (
            $use !== null &&
            $use !== PublicKeyUseEnum::Signature->value &&
            $use !== PublicKeyUseEnum::Encryption->value
        ) {
            throw new DidException(
                'A did:jwk value cannot be generated for a key whose "use" is neither sig nor enc, since no ' .
                'DID document could be built for it.',
            );
        }
    }
}
