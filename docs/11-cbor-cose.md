# CBOR and COSE Tools

Tools for the binary counterparts of JSON and JOSE: a strict encoder and
decoder of the Concise Binary Object Representation (CBOR,
[RFC 8949](https://www.rfc-editor.org/rfc/rfc8949)), and `COSE_Sign1` messages
and public `COSE_Key` structures of CBOR Object Signing and Encryption (COSE,
[RFC 9052](https://www.rfc-editor.org/rfc/rfc9052) and
[RFC 9053](https://www.rfc-editor.org/rfc/rfc9053)).

Both cover what signed credentials need, not the whole of their
specifications. CBOR they do not cover is refused with an exception. Of a COSE
structure, header parameters and key parameters the library does not know are
ignored, as the specification has it, unless the message marks them as critical.

## CBOR

To use it, create an instance of the `\SimpleSAML\OpenID\Cbor` class.

```php
use SimpleSAML\OpenID\Cbor;

$cborTools = new Cbor();
```

### Values

Each kind of data item has a class in `\SimpleSAML\OpenID\Cbor\Values`. PHP
arrays are not used, because they can not tell the integer key `1` from the
text key `"1"`, or an empty map from an empty array.

| Class | Data item |
| --- | --- |
| `IntegerValue` | an integer in the range of PHP's `int` |
| `ByteString`, `TextString` | octets, and UTF-8 text |
| `BooleanValue`, `NullValue` | `true`, `false` and `null` |
| `ArrayValue` | an array |
| `MapValue`, of `MapEntry` | a map with integer and text keys |
| `DateTimeValue` | a date and time, tag 0 |
| `FullDate` | a date, tag 1004 |
| `EmbeddedCbor` | a data item encoded in a byte string, tag 24 |
| `TaggedValue` | tag 18, a `COSE_Sign1` |

### Encoding

`toCbor()` of any value gives its deterministic encoding (RFC 8949 section
4.2.1), so equal values have equal octets.

```php
use SimpleSAML\OpenID\Cbor\Values\DateTimeValue;
use SimpleSAML\OpenID\Cbor\Values\MapEntry;
use SimpleSAML\OpenID\Cbor\Values\MapValue;
use SimpleSAML\OpenID\Cbor\Values\TextString;

$map = new MapValue(
    new MapEntry('version', new TextString('1.0')),
    new MapEntry('signed', DateTimeValue::fromDateTime(new \DateTimeImmutable())),
);

$bytes = $map->toCbor();
```

The one exception is an `EmbeddedCbor` which was decoded: it is written back in
the octets it was received in, because digests and signatures cover those.

### Decoding

```php
$value = $cborTools->decoder()->decode($bytes);
```

The decoder is written for data from anyone. It throws a `CborException` for:

- data which is not well-formed, or goes on after its one data item;
- a map with a key twice, and text which is not UTF-8;
- indefinite lengths, floating-point numbers, simple values other than
  `false`, `true` and `null`, map keys other than integers and text, and tags
  other than 0, 18, 24 and 1004;
- a leap second in a date and time, since PHP has no moment for one;
- data over one of its limits.

Integers and lengths in a longer form than they need, and map keys in any
order, are taken.

`DecodingLimits` sets the limits: the octets (4 MiB by default), how deep data
items nest (32 levels, and no more than 64), and how many data items (20,000)
and tags (2,000) there are. To hold several parts of one message to the limits
as a whole, pass the budget of `newBudget()` to each `decode()` call.

```php
use SimpleSAML\OpenID\Cbor;
use SimpleSAML\OpenID\Cbor\DecodingLimits;

$cborTools = new Cbor(new DecodingLimits(maxBytes: 65536));
```

## COSE

To use it, create an instance of the `\SimpleSAML\OpenID\Cose` class. It takes
`DecodingLimits` too. Every failure is a `CoseException`.

```php
use SimpleSAML\OpenID\Cose;

$coseTools = new Cose();
```

### Algorithms

| `CoseAlgorithmEnum` | Identifier | Curve |
| --- | --- | --- |
| `ES256` | -7 | P-256 |
| `ES384` | -35 | P-384 |
| `ES512` | -36 | P-521 |
| `EdDSA` | -8 | Ed25519 |

An algorithm is used with its own curve only. `EdDSA` needs PHP's `sodium`
extension; `CoseAlgorithmEnum::EdDSA->isSupported()` says whether it is there.
`getFullySpecifiedIdentifier()` gives the identifier
[RFC 9864](https://www.rfc-editor.org/rfc/rfc9864) has for the algorithm with
its curve, for metadata which lists both. Messages are signed under the
identifiers in the table, and only those are verified.

### Signing

The algorithm follows from the curve of the key.

```php
$coseSign1 = $coseTools->coseSign1Factory()->sign(
    $payload,      // octets
    $signingKey,   // \SimpleSAML\OpenID\Jwk\JwkDecorator, a private key
    $chain,        // ?\SimpleSAML\OpenID\X509\CertificateChain, for "x5chain"
);

$bytes = $coseSign1->toCborValue()->toCbor();
```

The chain goes into the unprotected header, and the hash of its first
certificate (`x5t`) into the protected one, so that the signature covers which
certificate it is, as RFC 9360 section 2 requires. Pass `hasX5t: false` only for
a message whose own specification has no `x5t`, or with the certificate in
`externalAad`.

Further arguments set a key identifier (`keyId`), sign external data along with
the message (`externalAad`), and put the CBOR tag 18 around it (`isTagged`).

Before it signs, the factory computes the public key from the private one, and
refuses a JWK whose own public members are those of another key. It does not
check whether the first certificate is that of the key.

### Verifying

```php
$coseSign1 = $coseTools->coseSign1Factory()->fromCbor($bytes);

$coseTools->coseSign1Verifier()->verify($coseSign1, $coseKey);

$payload = $coseSign1->getPayload();
```

`verify()` returns when the signature verifies and throws otherwise. It says
nothing about whose key it was. In particular, a certificate in the `x5chain`
header parameter proves nothing until its chain is validated, see
[X.509 Tools](10-x509.md#validating-a-chain).

The signature covers the certificate itself only when the message has an `x5t`,
when its `x5chain` is protected, or when the certificate is in the external data.
Otherwise it covers the key alone, and another certificate of the same key can
have been put in its place. If the names or the extensions of the certificate
matter to you, and you do not pass the certificate in `externalAad`, refuse a
message with neither of the other two:

```php
use SimpleSAML\OpenID\Cose\HeaderParameterEnum;

$isCertificateSigned = $coseSign1->getX5t() !== null
    || $coseSign1->getProtectedHeader()->has(HeaderParameterEnum::X5chain->value);
```

`verify()` does not compare the certificate with `$coseKey` either. To take the
message for one of the certificate's subject, verify it with the key of the
validated chain's first certificate:

```php
$coseKey = $coseTools->coseKeyFactory()->fromPublicJwk(
    $chain->getLeaf()->getPublicKeyJwk(),
);
```

A message whose `kid` or `x5chain` is of the wrong type is refused. The verifier is
stricter than RFC 9052 and
[RFC 9360](https://www.rfc-editor.org/rfc/rfc9360) in one respect: an `x5t`
header parameter has to be in the protected header, with a SHA-256 hash, next to
an `x5chain` whose first certificate it is the hash of. A critical header
parameter (`crit`) the library does not process refuses the message, unless its
label is among the `processedLabels` the caller says it processes itself. That
goes for `x5chain` too, whose certificates are the caller's to validate. A
countersignature (label 7) refuses the message in the same way, also when `crit`
does not list it, since RFC 9052 has new implementations understand it.

Not supported: messages with a detached payload, and every COSE structure other
than `COSE_Sign1` and `COSE_Key`.

### Keys

`CoseKeyFactory` makes a public `CoseKey` on one of the four curves:

- `fromPublicJwk()` from a JWK for verifying signatures. One whose `use`,
  `key_ops` or `alg` says it is for something else is refused.
- `fromHolderJwk()` from the JWK of someone who proves to hold it. It refuses
  Ed25519, since PHP has no dependable check that such a key is a sound one. There
  is no such method for a `COSE_Key`.
- `fromPrivateJwk()` from a private JWK for signing.
- `fromCborValue()` from a `COSE_Key`. Its own `alg` and `key_ops` are honoured
  when a signature is verified with it.

The `alg` has to be the very identifier the message has, so a `COSE_Key` for one
of the fully-specified algorithms of RFC 9864 verifies nothing here, and a JWK
for `Ed25519` instead of `EdDSA` is refused.

`toCborValue()` writes the `COSE_Key`, with the `alg` and the `key_ops` it was read
with. `toJwk()` writes the JWK with the members of the public key alone.
