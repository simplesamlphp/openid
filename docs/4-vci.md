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

## Issuing mdoc credentials

An mdoc is a credential in the format of ISO/IEC 18013-5, `mso_mdoc` in
OpenID4VCI 1.0 Appendix A.2. What a wallet gets is `IssuerSigned`: the data
elements by namespace, and the issuer's signature over their digests, the document
type, the key of the wallet and the validity.

```php
use SimpleSAML\OpenID\Cbor\Values\BooleanValue;
use SimpleSAML\OpenID\Cbor\Values\FullDate;
use SimpleSAML\OpenID\Cbor\Values\MapEntry;
use SimpleSAML\OpenID\Cbor\Values\MapValue;
use SimpleSAML\OpenID\Cbor\Values\TextString;
use SimpleSAML\OpenID\VerifiableCredentials\Mdoc\ValidityInfo;

/** @var \SimpleSAML\OpenID\VerifiableCredentials $verifiableCredentialTools */

// The certificate of the signing key, and any between it and the trust anchor,
// which is left out.
$x5chain = $verifiableCredentialTools->certificateFactory()->chainFromPem(
    file_get_contents('/path/to/certificates.pem'),
);

// The key the wallet proved to hold, as a JWK.
$deviceKey = $verifiableCredentialTools->cose()->coseKeyFactory()
    ->fromHolderJwk($holderJwk);

// The data elements by namespace, each value in its CBOR type.
$dataElements = new MapValue(
    new MapEntry('org.iso.18013.5.1', new MapValue(
        new MapEntry('family_name', new TextString('Doe')),
        new MapEntry('birth_date', new FullDate('1985-03-15')),
        new MapEntry('age_over_18', new BooleanValue(true)),
    )),
);

$now = new DateTimeImmutable();

$issuerSigned = $verifiableCredentialTools->issuerSignedFactory()->fromData(
    $signingKey, // \SimpleSAML\OpenID\Jwk\JwkDecorator, a private key
    $x5chain,
    'org.iso.18013.5.1.mDL',
    $dataElements,
    $deviceKey,
    ValidityInfo::fromDateTimes(
        signed: $now,
        validFrom: $now,
        validUntil: $now->modify('+30 days'),
    ),
);

// The value for "credential" in the Credential Response.
$credential = $issuerSigned->toBase64Url();
```

The signature algorithm follows from the curve of the key, see
[Algorithms](11-cbor-cose.md#algorithms). The digests are SHA-256 unless
`digestAlgorithm` says otherwise; not every reader takes SHA-384.

The factory throws an `MdocException` if:

- the first certificate is not that of the signing key, or a certificate of the
  chain is self-signed;
- `signed` or `validUntil` lies outside the validity period of the first
  certificate;
- the device key is an Ed25519 one, for the reason `fromHolderJwk()` refuses it;
- the document type, a namespace or an element identifier is empty, or a namespace
  has no data elements.

It does not know document types. Whether one has the data elements it needs, in the
types they are defined with, and whether the certificate is one for the document
type, is the issuer's to check. Names of your own are best started with a domain
name in reverse, such as `org.example.membership.1`, so that they are nobody
else's.

Not supported: a reference to a status list in the mdoc, and authorizations of the
device key.

### Reading an mdoc

`issuerSignedParser()` reads the same structure, `fromBase64Url()` in the form
above and `fromCbor()` in octets. It is written for data from anyone, within the
`DecodingLimits` given to `VerifiableCredentials`.

```php
$issuerSigned = $verifiableCredentialTools->issuerSignedParser()
    ->fromBase64Url($credential);

$issuerSigned->getDocType();
$issuerSigned->getDataElements(); // A MapValue, as the factory takes it.
$issuerSigned->getMobileSecurityObject()->getValidityInfo()->getValidUntil();
```

What it says is not verified. `issuerSignedIntegrityVerifier()` checks that the mdoc
is whole: that it is signed with the key of the certificate it brings, that the
signature covers each data element, that the certificate is valid as long as the
mdoc is, and that the mdoc is valid at the given time. It throws an
`MdocException` otherwise.

```php
$verifiableCredentialTools->issuerSignedIntegrityVerifier()->verify(
    $issuerSigned,
    new DateTimeImmutable(),
);
```

This is for an issuer to check what it gives out. **It is not enough to accept an
mdoc from someone**, since anyone can make one that passes: the certificate is the
mdoc's own, and is not held to any trust anchor. Neither does it check revocation,
nor that whoever presents the mdoc has the device key.

## Claims path pointers

`$verifiableCredentialTools->claimsPathPointerResolver()` finds what a claims path
pointer (OpenID4VCI 1.0 Appendix C) selects in a credential. `forJsonBased()`
gives the selected values, and `locationsForJsonBased()` where they are.

`forMdoc()` and `locationsForMdoc()` do the same for the data elements of an mdoc.
Their paths start with the namespace and the element identifier:

```php
use SimpleSAML\OpenID\Exceptions\ClaimsPathPointerException;

$resolver = $verifiableCredentialTools->claimsPathPointerResolver();

try {
    [$familyName] = $resolver->forMdoc(
        $issuerSigned->getDataElements(),
        ['org.iso.18013.5.1', 'family_name'],
    );
} catch (ClaimsPathPointerException) {
    // The path selects nothing.
}
```

`enforcePathForMdoc()` checks a path without an mdoc: it throws a
`ClaimsPathPointerException` for one which is not of the form a path into an mdoc has.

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
