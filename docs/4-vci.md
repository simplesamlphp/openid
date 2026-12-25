# OpenID for Verifiable Credential Issuance (OpenID4VCI) Tools

To use it, create an instance of the `\SimpleSAML\OpenID\VerifiableCredentials`
class.

```php

use SimpleSAML\OpenID\Algorithms\SignatureAlgorithmBag;
use SimpleSAML\OpenID\Algorithms\SignatureAlgorithmEnum;
use SimpleSAML\OpenID\Jwk;
use SimpleSAML\OpenID\Serializers\JwsSerializerBag;
use SimpleSAML\OpenID\Serializers\JwsSerializerEnum;
use SimpleSAML\OpenID\SupportedAlgorithms;
use SimpleSAML\OpenID\VerifiableCredentials;

// Prepare supported JWS serializers.
$jwsSerializerBag = new JwsSerializerBag(
    JwsSerializerEnum::Compact,
);

// Prepare supported signature algorithms.
$supportedAlgorithms = new SupportedAlgorithms(
    new SignatureAlgorithmBag(
        SignatureAlgorithmEnum::RS256,
        SignatureAlgorithmEnum::RS384,
        SignatureAlgorithmEnum::RS512,
        SignatureAlgorithmEnum::ES256,
        SignatureAlgorithmEnum::ES384,
        SignatureAlgorithmEnum::ES512,
        SignatureAlgorithmEnum::PS256,
        SignatureAlgorithmEnum::PS384,
        SignatureAlgorithmEnum::PS512,
    ),
);

// Choose the leeway time used when validate timestamps like `exp`, `iat`, etc.
$timestampValidationLeeway = new DateInterval('PT1M');

$verifiableCredentialTools = new VerifiableCredentials(
    $jwsSerializerBag,
    $supportedAlgorithms,
    $timestampValidationLeeway,
);

// You can also use the JWK Tools to create a JWK decorator from a private key
// file.
$jwkTools = new Jwk();
```

You can now use the `$verifiableCredentialTools` instance to create and verify
verifiable credentials.

## Creating SD-JWT VCs

The following example shows how to create a SD-JWT VC.

```php

use SimpleSAML\OpenID\Codebooks\ClaimsEnum;
use SimpleSAML\OpenID\Algorithms\SignatureAlgorithmEnum;

/** @var \SimpleSAML\OpenID\VerifiableCredentials $verifiableCredentialTools */
/** @var \SimpleSAML\OpenID\Jwk $jwkTools */

// Use any logic necessary to prepare data to be disclosed.
$disclosedData = [
    'name' => 'John',
    // ...
];

// Prepare a disclosure bag.
$disclosureBag = $verifiableCredentialTools->disclosureBagFactory()->build();

// Add disclosures to the bag.
foreach ($disclosedData as $key => $value) {
    $disclosure = $verifiableCredentialTools->disclosureFactory()->build(
        value: $value,
        name: $key,
        path: [], // Or set a path as ['path', 'to', 'value']
        saltBlacklist: $disclosureBag->salts(), // To prevent salt collisions.
    );

    $disclosureBag->add($disclosure);
}

$issuedAt = new DateTimeImmutable('now', new DateTimeZone('UTC'));

// Use any logic necessary to prepare basic JWT payload data.
$jwtPayload = [
    ClaimsEnum::Iss->value => 'https://example.com/issuer',
    ClaimsEnum::Iat->value => $issuedAt->getTimestamp(),
    ClaimsEnum::Nbf->value => $issuedAt->getTimestamp(),
    ClaimsEnum::Sub->value => 'subject-id',
    ClaimsEnum::Jti->value => 'vc-id',
    ClaimsEnum::Vct->value => 'https://credentials.example.com/identity_credential',
    // ...
];

// Use any logic necessary to prepare JWT header data.
$jwtHeader = [
    ClaimsEnum::Kid->value 'abc123',
    //...
];

// Prepare a signing key decorator. Check other methods on `jwkDecoratorFactory`
// for alternative ways to create a key decorator. 
$signingKey = $jwkTools->jwkDecoratorFactory()->fromPkcs1Or8KeyFile(
    '/path/to/private/key.pem',
);

// Set the signature algorithm to use.
$signatureAlgorithm = SignatureAlgorithmEnum::ES256;

$verifiableCredential = $verifiableCredentialTools->sdJwtVcFactory()->fromData(
    $signingKey,
    $signatureAlgorithm,
    $jwtPayload,
    $jwtHeader,
    $disclosureBag,
);

// Get the credential token string (JWS). Default serialization is
// JwsSerializerEnum::Compact.
$token = $verifiableCredential->getToken();
```

## Key attestations

A key attestation (OpenID4VCI 1.0 Appendix D.1, `key-attestation+jwt`) is a
statement by a Wallet Provider or a key storage component about keys and how
they are kept. It travels in the `key_attestation` header of a `jwt` proof
(Appendix F.1), or as the `attestation` proof itself (Appendix F.3).
`$verifiableCredentialTools->keyAttestationFactory()` builds and parses one.

Construction checks the JWT itself: `typ`, an algorithm this library knows and
not `none`, an `iat` no further ahead than the leeway, and `attested_keys`, a
non-empty array of public keys (held to the checks DPoP keys are); when
present, an `exp` which has not passed, `key_storage` and
`user_authentication` as non-empty arrays of strings, `certification` as a
URI, `nonce` as a string and `status` as an object.

`fromCompactToken()` is the method for a token from a wallet:

- It refuses a token longer than `maxTokenLength` (256 KiB unless given)
  before it decodes any of it, since decoding takes many times the memory of
  the token, and time with the square of its length for one made for that.
- It takes the compact serialization only.
- It refuses a header or a payload which nests deeper than 16 levels.
- It refuses more attested keys than `maxAttestedKeys` before it checks any of
  them.
- It holds the token to the JSON types of Appendix D.1: `attested_keys`,
  `key_storage`, `user_authentication` and the `x5c` header have to be arrays
  and `status` an object.

`fromToken()` has none of these limits, only those of PHP and of the JOSE library
on what they decode. It takes any serialization the tools are set up with (the
compact one by default) and goes by the decoded claims, where an object with the
members `"0"`, `"1"` and so on is the same as an array.

The rest is the issuer's. The parsing, the reading and the validation of the
certificates, and the signature check throw; the other checks return a value,
which the issuer has to act on. `getExpirationTime()` throws too, when the
attestation, and the leeway after it, has expired since it was parsed:

```php
$keyAttestation = $verifiableCredentialTools->keyAttestationFactory()
    ->fromCompactToken($keyAttestationToken, maxAttestedKeys: 10);

// The signature, by a signer the issuer trusts for key attestations. HAIP 1.0
// section 4.5.1 has the key in the x5c header.
$path = $x509Tools->certificatePathValidator()->validate(
    $x509Tools->certificateFactory()->chainFromX5c(
        $keyAttestation->getX509CertificateChain(),
    ),
    $keyAttestationTrustAnchors,
);
$keyAttestation->verifyWithX509CertificatePath($path);

// Appendix D.1: "exp" is required with the jwt proof type.
if ($isJwtProof && is_null($keyAttestation->getExpirationTime())) {
    // Refuse with invalid_proof.
}

// Appendices F.1 and F.3: the nonce is a c_nonce this issuer provided. A
// missing one is invalid_proof, a wrong or stale one invalid_nonce.
$nonce = $keyAttestation->getNonce();

// Appendix D.1, with the jwt proof type: the proof is signed by one of the
// attested keys.
if ($isJwtProof && !$keyAttestation->hasAttestedKey($proofKey)) {
    // Refuse with invalid_proof.
}

// And whether getKeyStorage() and getUserAuthentication() meet the issuer's
// requirements.
```
