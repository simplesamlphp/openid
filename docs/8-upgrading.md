# Upgrading

The library is under development and breaking changes are expected along the
way. This page records the ones that change what already-working code does,
version by version, so a deployment can tell what will behave differently before
it moves.

Purely additive API — a new class, a new optional argument with a default that
preserves the old behaviour — is not listed here.

## Unreleased

### Private keys with a password

A key pair whose private key is encrypted (`KeyPairConfigInterface`, for example
`KeyPairFilenameConfig` with a `$privateKeyPassword`) can now be used: the key was
loaded without its password, and refused.

A key which `Jwk\Factories\JwkDecoratorFactory` can't load from
`fromPkcs1Or8Key()`, `fromPkcs1Or8KeyFile()` or `fromPkcs12CertificateFile()` now
throws the library's `OpenIdException`, where an exception of `web-token` came
through. It has no previous exception, since the stack frames of that one can hold
the key and its password. PHP warnings of the OpenSSL functions which convert a key no
longer reach your error handler: the exception is what tells of the failure. The one for a
file which can't be read still does, and the exception names the file. If your handler, or
a stream wrapper, throws an exception of its own while the file is read, you get that one.
An empty file is refused in the same way.

A debugger which prints every exception, one that is caught included, shows the arguments
of `web-token`'s stack frames, and with them the key and its password. Xdebug does with
`xdebug.show_exception_trace`: leave it off where real keys are loaded.

An encrypted key for which no password is given is tried with an empty one, on the
command line too. OpenSSL used to ask for the password on the terminal there: if you
relied on that, ask for it in your application, and pass it on.

`ValueAbstracts\Factories\SignatureKeyPairFactory` now calls `fromPkcs1Or8Key()` of the
`JwkDecoratorFactory` with the password of the configuration, `null` if there is none. If
you override that method, mark the key and the password with `#[\SensitiveParameter]` there
too: PHP doesn't take the attribute over from the parent, and without it a stack trace can
show them.

### Values in exception messages

A refused value in the message of an exception, or in the log, is written much as JSON
has it, on one line, in ASCII, and cut after 500 characters or 32 levels of arrays. An
object is named by its class, and a number JSON doesn't have as `INF`, `-INF` or `NAN`.
It used to be the output of `var_export()`, with line breaks, and grew far beyond the
size of a deeply nested value. If you compare messages, for example in tests, strings in
them are now in double quotes.

The same goes for identifiers and names another party has chosen, where they are part of a
message: an Entity Identifier, a Trust Mark type, the type of a token, an algorithm in the
metadata of a client, the URI, host or scheme of a request which failed or was refused, or
the reason phrase and content type of a response. They were shown as they are, so one with
a line break looked like another log entry. Several of them are a list as in JSON, such as
`["add","one_of"]`.

The same goes for the message of an exception of another package, or of PHP, which the
library repeats in its own: it can have such a value in it, such as the `alg` of a token
which is not supported.

The context array of a log entry (PSR-3) has these values as they are: a logger which writes
it has to encode it, as with JSON.

### Cache keys

`CacheDecorator::keyFor()` joined the elements of a key with a hyphen, so two lists of
elements could have the same key. It now takes the length of each element into account.
`JwksFetcher` now keeps a signed JWKS (`signed_jwks_uri`) apart from a JWKS which was
fetched from the same URI without a signature. So `fromCache()` finds a JWKS nobody signed,
and no longer one that `fromSignedJwksUri()` fetched. For the latter use
`fromCacheOrSignedJwksUri()`. It verifies the signed JWKS in the cache each time, with the
keys you give it, and fetches it again if it isn't there or doesn't verify.

Nothing an earlier release left in the cache is found any more, and is fetched or resolved
again. If your application keeps something of its own through `CacheDecorator`, this is so
for its entries too: what must not be forgotten, such as identifiers which may be used
once only, is forgotten once, at the upgrade.

While processes with this release and with an earlier one share a cache, neither finds
what the other keeps there: an identifier one of them has seen is new to the other. Where
that matters, don't let both serve requests at the same time.

### Headers of all tokens are checked

Every token class (what extends `Jws\ParsedJws`) now refuses, when it is built, a token
whose header

- marks any parameter as critical (`crit`), since the library implements no JWS
  extension, and RFC 7515 section 4.1.11 has such a token be invalid;
- has the parameter `b64` (RFC 7797), which a JWT may not use.

Until now only some of the classes did. A `Jws\ParsedJws` itself, a token of no particular
type, can still be read with either of them, but it no longer verifies.

`verifyWithKeySet()` of a token class takes the first signature only: any other
`$signatureIndex` ends in a `JwsException`. The type, the algorithm and the rest of the
header are read from the first one. Only a token in a JSON serialization can have more.

If you extend `ParsedJws`:

- The property `$header` is now `$headers`, which has the protected headers by the index
  of their signature. `getHeader()` no longer returns the header it was first asked for
  whatever the index.
- `enforceNoCriticalHeaderParameters()` and `enforceNoUnencodedPayloadOption()` are called
  for you. They take the index of a signature.

### Metadata policies

Metadata policies are resolved and applied as OpenID Federation 1.0 has it, where they
were not:

- An `essential` of `true` in the policy of a superior stays, whatever its subordinates
  have (section 6.1.3.1.7). A subordinate with `false` made the trust chain fail.
- An operator the library doesn't know, and which no statement marks as critical, is
  ignored (section 6.1.3.2). Next to another operator it made the trust chain fail.
- A critical operator the library doesn't know (`metadata_policy_crit`) makes the trust
  chain fail when it is built, whether a policy uses the operator or not (section 3.1.3).
  It used to fail when metadata was resolved, and only for an entity type whose policy
  uses the operator. `TrustChainResolver` leaves such a chain out and uses another one.
- `metadata_policy_crit` is refused in an entity configuration, if it is not a list of
  strings with at least one of them, and if it lists an operator which OpenID Federation
  defines (section 3.2).
- A `scope` which comes from the operator `add` or `default` is a string of scopes
  separated by spaces, not an array. A policy with a scope which is empty, has a space in
  it or is no string ends in a `MetadataPolicyException`; the last was left out silently.
- The value of the operators `add`, `one_of`, `subset_of` and `superset_of` has to be a list,
  and so has the metadata parameter `add`, `subset_of` and `superset_of` are applied to. A
  JSON object was taken for the list of its values.
- A parameter which a superior removes with a `value` of `null` stays removed, also if a
  subordinate has `add` with an empty list for it.
- Values are compared as JSON has them: `"1"` is not `1`, which `one_of` took for the same,
  while `1` and `1.0` are, and so are two objects with their members in another order.

`MetadataPolicyResolver::for()` throws for each critical operator it is given. If you
extend the class to support an operator of your own, override
`ensureSupportedCriticalOperators()` too: a trust chain asks it before `for()`. An operator
of yours which is critical has to be out of a policy you pass on to the `for()` of the
library, which throws for one it can't apply.

### Trust chains with a loop are refused

`TrustChainFactory::fromStatements()` and `fromTokens()` accepted a trust chain
which comes back to an entity already in it. OpenID Federation 1.0 allows no loops
(sections 10.1 and 17.1), so they now throw a `TrustChainException`, as the methods for
a given Trust Anchor already did. `TrustChainResolver` never built such a chain.

### All trust chains between an entity and a Trust Anchor are cached

`TrustChainResolver` cached one of the trust chains between an entity and a Trust
Anchor, and for as long as the entry was there it was the only one in the
`TrustChainBag`. If the constraints of that chain left out the entity type an application
needs, the entity had no metadata, even though another chain allowed the type. Now all
the chains the resolver found are cached. To pick one by what an entity is to be used as,
call the new `TrustChainBag::forEntityType()` first:

```php
$trustChain = $trustChainBag->forEntityType(EntityTypesEnum::OpenIdRelyingParty)?->getShortest();
```

What changes along with it:

- `TrustChainResolver::cacheTrustChain()` is gone. The resolver caches the chains
  itself, and nothing else has to.
- A trust chain used from the cache is not written there again. Each use started the
  maximum cache duration anew, so a chain in constant use stayed until it expired,
  however short that duration was.
- If the chains can't be written to the cache, a warning is logged, and they are
  returned. This used to throw a `TrustChainException`.
- The chain of a Trust Anchor itself is not cached any more, since it is only the
  Trust Anchor's entity configuration, which has a cache entry of its own.
- Trust chains which an earlier release left in the cache are not used.
- An entry of the cache is for the Trust Anchors you named together, since a path ends at
  the first of them on it, and for the limits of the resolver. Chains to one of
  them which are in the cache make no difference to the ones found to the others any more.
- Of several chains with the same length, `TrustChainBag::getShortest()` returns the one
  to the Trust Anchor you named first, and of those the one which was found first,
  following the order of the `authority_hints`, whether the chains come from the cache or
  not. It used to depend on that: the one found last when they were resolved, and the one
  found first after that.
- A chain which expires while others are being resolved is left out of the bag.
- If one of the paths can't be fetched at that moment, the chains over the others are cached
  without it. It is looked for again once their entry has expired, as before.
- A trust chain is expired from the second its expiration time names, leeway included, as
  a statement is. It was not before the next one.

### An error in a metadata policy counts for the whole trust chain

`TrustChain::getResolvedMetadata()` throws if there is an error in the metadata policies
of the chain, or in applying them, whichever entity type it is about, since OpenID
Federation 1.0 section 6.1.4 has such a chain be invalid. It used to look at the policies
of the entity type it was asked for only.

For that, `MetadataPolicyResolver::for()` and `ConstraintsClaimValue::allowsEntityType()`
take the identifier of an entity type too (`EntityTypesEnum|string`), since not every type
has a case. If you override one of them, or name the argument `entityTypeEnum` when you
call `for()`, change that: it is `$entityType` now. If you extend `TrustChain`, two of its
protected methods have other parameters: `isEntityTypeAllowed()` takes the identifier as a
string, and `resolveMetadataFor()` takes it, the metadata of the leaf and the metadata its
immediate superior states.

### Entity Statements, Trust Marks and signed JWK Sets

What OpenID Federation 1.0 requires is held to more closely:

- A Trust Mark, a Trust Mark delegation, a Trust Mark status response and a signed JWK Set
  are verified with the key their `kid` header parameter names (sections 5.2.1, 7.2.2,
  7.3 and 8.4.2). It was enough that any key of the set verified the signature. So
  `verifyWithKeySet()` throws a `JwsException` if the set doesn't have exactly one key
  with that `kid`. If you give the federation keys to `JwksFetcher`, each key needs its
  `kid`.
- `verifyWithKey()` takes the key you give it, whatever its `kid`, so it doesn't call
  `verifyWithKeySet()` any more. If you override the latter with checks of your own: those
  of the key belong in the new `verifyWithAnyKeyOf()`, which every verification calls, with
  a set which has this key only where `kid` names it. Those of the whole set belong in both
  `verifyWithKeySet()` and the new `verifyWithKeyNamedInHeader()`, which get all of it.
- The key is also named by `kid` for an Entity Configuration, and for the statement a
  Trust Anchor makes in a trust chain, which has to name a key in the Trust Anchor's
  Entity Configuration (section 3.2). Any other statement in a chain, or a key set you
  give to `EntityStatement::verifyWithKeySet()`, can have the key under another `kid`.
- Where `kid` names the key, the `keys` of the set have to be a list, as in JSON. If you
  filter them, use `array_values()`.
- An Entity Statement with the claim `crit` is refused (sections 3.1.1 and 13.4). It
  names claims the recipient has to understand, and there are none the library does.
- An Entity Statement whose `trust_marks` has an element which is not a JSON object is
  refused. The Trust Marks up to that element used to be left out without a word.
- The Trust Marks of an Entity Statement are in the order of the claim. The order was
  reversed, so `TrustMarksClaimBag::getFirstFor()` returned the last one.
- The claim `trust_mark_owners` is refused in a Subordinate Statement.
- `TrustMarkOwnersClaimValue::getOtherClaims()` leaves out `sub` and `jwks`, which have
  methods of their own, and `trust_mark_type`, which is the name the owner is listed under.

`TrustMarkFactory::fromData()` works: it threw for every Trust Mark.
`TrustMarkStatusResponseFactory::fromData()` returns a `TrustMarkStatusResponse` and sets
the `typ` header parameter. It used to return a plain `ParsedJws` without one. If you
override it, change the return type: PHP refuses to load a class which still has
`ParsedJws` there.

### Trust Mark validation

- The response of a Trust Mark Status endpoint is verified (OpenID Federation 1.0 section
  8.4.2): it has to be signed by the Trust Mark Issuer, have it as `iss`, and carry the
  Trust Mark which was asked about in `trust_mark`. Only its status was looked at.
- `TrustMarkValidator` caches the validation of one Trust Mark, for the configuration of
  the Trust Anchor, the policy and the additional statuses it was asked for with. It
  used to be kept by the type of the Trust Mark, so it was taken for any other Trust
  Mark of that type, and one done without the status endpoint was taken where the
  endpoint is required.
- A cached validation runs out with the first thing it rests on, the delegation, the
  entity configuration of the Trust Anchor, the trust chain of the Trust Mark Issuer and
  the response of the status endpoint included.
- The status endpoint is asked after the signature and the delegation of the Trust Mark
  are verified, not before.

`TrustMarkValidator::isValidationCachedFor()` takes the `TrustMark` in place of its type,
the entity configurations of the leaf and the Trust Anchor in place of their identifiers,
and has the policy and the additional statuses as new optional arguments:

```php
// Before
$trustMarkValidator->isValidationCachedFor($trustMarkType, $leafEntityId, $trustAnchorId);

// After
$trustMarkValidator->isValidationCachedFor(
    $trustMark,
    $leafEntityConfiguration,
    $trustAnchorEntityConfiguration,
);
```

`validateTrustMarkDelegation()` returns the `TrustMarkDelegation`, or `null` if none is
needed, and `validateUsingTrustMarkStatusEndpoint()` returns the
`TrustMarkStatusResponse`. If you override one of them, change its return type. The latter
throws a `TrustMarkException` if the entity configuration it is given is not the one of
the entity which issued the Trust Mark.

### Federation discovery

- `FederationDiscovery::discover()` stores what it discovers with `$filters` apart. The
  entities used to be stored by Trust Anchor only, so until they expired, a call without
  filters got the entities of an earlier one with them, and the other way around. So
  `EntityCollectionStoreInterface::clear()` with a Trust Anchor doesn't clear what was
  discovered with filters. The new method `FederationDiscovery::clear()` does, if you give
  it the same filters in the same order. As before, the statements a collection was made of
  stay in the cache. To have them fetched too, call `discover()` with `$forceRefresh`.
- With `$forceRefresh`, the entity configurations are fetched anew too, not only the
  subordinate listings.
- An entity whose configuration can't be fetched is in the collection with its `sub`,
  where its payload used to be empty. So
  `EntityCollection::toCollectionEndpointResponseArray()` has its `entity_id`.
- `EntityCollection::paginate()` throws an `EntityDiscoveryException` for a cursor it doesn't
  know, such as the one of an entity which is no longer there. It returned the first page,
  so a client which follows `next` could go round in circles. An endpoint of your own answers
  with the error `page_not_found`. An empty cursor is none.
- `EntityCollection::filter()` takes one `entity_type` or `trust_mark_type` as a string too.
  With a string, `trust_mark_type` let every entity through which has any Trust Mark.
- `FederationDiscovery::discoverEntityIds()` returns strings only.
- `CacheEntityCollectionStore::getLastUpdated()` returns the time of the last update. It
  returned `null` for every time the store had written.
- `EntityStatementFetcher::fromCacheOrWellKnownEndpoint()` and
  `fromCacheOrFetchEndpoint()` throw an `EntityStatementException` if the statement is
  not about the entity which was asked for, or not issued by the one expected. The
  resolver of trust chains did check that, but discovery listed the entity with the
  metadata of another. Such a statement isn't cached either, and one which is in the
  cache is fetched anew. The new method `fromWellKnownEndpoint()` does the same without
  the cache, and `discover()` calls it with `$forceRefresh`: if you override
  `fromCacheOrWellKnownEndpoint()`, override it too. The other two methods call
  `fromCache()` and `fromNetwork()` now: if you override `fromCacheOrNetwork()`, override
  these instead.
- `InMemoryEntityCollectionStore` keeps no more than 100 collections, and no more than
  10,000 entities in all of them together, unless the newest collection alone has more. The
  protected property `$lastUpdatedStore` has the time of its expiration next to each time.
- `ParsedJws::getToken()` returns the serialization you ask for each time. Once a token was
  serialized, it returned that one for any other too. The protected property `$token` is
  gone: `$tokens` has the token by the name of its serialization.

If you implement `EntityCollectionStoreInterface` yourself:

- The first argument of its methods can be a Trust Anchor followed by a fragment which
  stands for the filters, such as `https://ta.example.org#5e88...`. Use it as an opaque key.
- Remove the collections an earlier release stored when you upgrade. They can have an
  entity with the metadata of another. The ones in the cache are not used.

### Request Objects in Request Objects

A `Core\RequestObject` or `Federation\RequestObject` with the claim `request` or
`request_uri` is refused, as a `Jar\RequestObject` was already (OpenID Connect Core 1.0
section 6.1, RFC 9101 section 4). So `RequestObjectParser` doesn't return such a token as
any of them. The three classes extend the new `RequestObject\AbstractRequestObject`.

### Fetched documents in the log

`JwsFetcher`, with the fetchers which extend it, and `JwksFetcher` no longer write the
documents they fetch to the log. How long one is, is up to the party it comes from. To see
what `JwsFetcher` fetches while you debug, turn on `$logArtifacts` of `ArtifactFetcher`,
which cuts it, and shows what goes to the cache or comes from it, also if there is no
cache. What isn't meant to be cached, such as the response of a Trust Mark Status endpoint,
is not in the log. The elements of a cache key after the URI are there only with
`$logArtifacts` too, and a JWKS without keys is not in the message of the exception.

### Additional cache key elements

`fromNetwork()` of `EntityStatementFetcher`, `TrustMarkFetcher` and
`TrustMarkStatusResponseFetcher` cache a token under the `$additionalCacheKeyElements`
they are given. They ignored them. To read such a token, give the same elements to
`fromCache()` or `fromCacheOrNetwork()`, which take them now in `JwsFetcher` and every
class which extends it. If you override one of the two, add the parameter
`string ...$additionalCacheKeyElements` to it.

`fromCacheOrNetwork()` fetches what is not in the cache with a plain `GET`. If your request
is another one, such as a `POST`, or has options of its own, call `fromCache()`, and then
`fromNetwork()` with that request. `TrustMarkStatusResponseFetcher::fromNetwork()` caches
the response only if you set `$shouldCache`.

`fromCacheOrNetwork()` tells `fromNetwork()` whether to cache what it fetches. If you
override `fromNetwork()` with another default for `$shouldCache`, override the new method
`isCachedByDefault()` to return it.

### Query parameters of an endpoint's URL

`Helpers\Url::withParams()` and `withMultiValueParams()` leave the query a URL already has
as it is. They renamed a parameter such as `a.b` to `a_b`, kept only the last of several
with one name, and `withMultiValueParams()` ended in a `TypeError` for `a[b][c]=1`. The
fetchers call endpoints of other entities with them.

`withParams()` replaces each parameter of the URL by its name, and an array has one for each
of its values, such as `filter[0]`. So a shorter array doesn't remove a `filter[1]` the URL
has. To remove one, give it as `null`. Parameters are separated by `&` only, whatever
`arg_separator.input` of PHP is set to.

The protected method `prepareUri()` is gone, since the URL is not taken apart any more. If
you override it, override `withParams()` and `withMultiValueParams()` instead.

### Types of claims

These claims are no longer cast to the type they should have. A token with another type is
refused, when it is built or when the claim is read:

- `aud` of every token: a string, or an array of strings;
- `nonce`, `acr`, `azp`, `at_hash` and `c_hash` of an ID Token: strings; `amr`: an array of
  strings; `auth_time`, of a JWT access token as well: a number within the range of a
  NumericDate;
- `amr`, `groups`, `roles` and `entitlements` of a JWT access token: arrays, also where a
  JSON object has the names of a list, such as `{"0":"admin"}`;
- `sid` of a Logout Token: a string; the back-channel logout event in `events`: a JSON
  object;
- `client_id` of a `Jar\RequestObject`, `nonce` of an `OpenId4VciProof`, `vct` of an
  `SdJwtVc` and `_sd_alg` of an `SdJwt`: strings;
- `validFrom` and `validUntil` of a `VcSdJwt`, and `issuanceDate` and `expirationDate`,
  which it takes where these are missing: strings.

Nothing changes for a claim which can be missing and is `null`. In most tokens it counts as
missing. Some refuse it, such as a JWT access token, so leave the claim out.

An array and an object are told apart by the JSON of the token. `LogoutTokenFactory`
writes a PHP array for the back-channel logout event as a JSON object. If you build
a Logout Token in another way, use `new \stdClass()`, since an empty array is `[]` in JSON.

`IdToken::getSubJwk()` returns any public key, also one with members which are not strings,
such as `key_ops`. Members which aren't defined for a key of its type are left out. A key
with private members is refused, and so is anything else `Helpers\Jwk::enforcePublicKey()`
refuses.

### Dates of credentials

`Helpers\DateTime::fromXsDateTime()` takes an XML Schema `dateTime` only, and throws an
`InvalidValueException` for anything else. It took whatever PHP takes for a date, such as
`tomorrow` or `+1 year`, and February 30 for March 1. A date without a time zone is in UTC,
not in the time zone of the server. The year has four digits, from `0001` to `9999`, although
XML Schema has others.

A `JwtVcJson` without the claim `exp` is refused once the `expirationDate` in its `vc` claim
has passed, and one without `nbf` as long as its `issuanceDate` lies ahead. Both with the
timestamp validation leeway, as `exp` and `nbf` themselves. `getVcIssuanceDate()` and
`getVcExpirationDate()` check this each time, so the protected properties `$vcIssuanceDate`
and `$vcExpirationDate` are gone.

### Smaller changes

- `KeyPairResolver::resolveSignatureKeyPairByAlgorithm()` throws an `OpenIdException` for a
  designated algorithm the library doesn't know. It was a `ValueError`, which is no
  `Exception`.
- `TxCode` has the input mode `numeric` for a code of digits only. A code such as `12.5` has
  the input mode `text`.
- A credential offer whose `tx_code` has an `input_mode` other than the strings `numeric`
  and `text` is refused, also one which PHP takes for the same, such as `true`. With
  `null` it counts as none.

## 0.16.0

### Disclosures a verifier would refuse

`SdJwt\Factories\SdJwtFactory` and the factories based on it wrote a payload which
a verifier has to refuse, or which has an object where an array was. They now
throw an `SdJwtException` if:

- the claim of a disclosure is there already: in the payload, on the path of
  another disclosure, or in another disclosure of the same claim;
- a path has the name of a member where the payload has an array with the digest of
  an element;
- a path has `_sd_alg` in it;
- the `_sd` a digest is to be written into is not an array;
- the payload has the digest of a disclosure where it is to be written;
- the payload has an `_sd_alg` other than the hash algorithm given, which replaced
  it.

A path which leads over any other value, such as a string, throws an
`SdJwtException` as well. It threw an `OpenIdException` with the payload in its
message.

## 0.15.0

### Which claims of an SD-JWT VC can't be selectively disclosed

`VerifiableCredentials\SdJwtVc\SdJwtVc` refused a disclosure named `iss`, `nbf`,
`exp`, `cnf`, `vct` or `status` wherever its claim was. SD-JWT VC protects these
claims at the top level of the payload only, so:

- a nested claim with such a name, for example `status` in an `address`, can now
  be disclosed;
- `vct#integrity` is refused as well;
- a token with the digest of a disclosure inside one of these claims, for example
  an `_sd` in `cnf`, is refused, with or without a disclosure for it.

A disclosure is one of the top level if its digest is in the `_sd` there. The
path it was built with does not matter. `SdJwtVc::getToken()` checks this again,
and throws an `SdJwtVcException` if such a disclosure was added to the token's bag
after the token was made.

### The digests and the bytes of the disclosures of an SD-JWT

- `SdJwt\Factories\SdJwtFactory` and the factories based on it compute every
  digest with the algorithm they write as `_sd_alg`. They used the algorithm each
  disclosure was built with, so with two different ones a verifier could not
  match the disclosure.
- `SdJwt\SdJwt::getToken()` sends the token's own disclosures. A disclosure bag
  given to it selects them by salt, as before, but the ones in that bag were sent
  in their place.

### An object whose members are named like indexes

A string in the `path` of a disclosure is the name of a member. If all members of
an object on the path were named `0`, `1` and so on, the token had an array there.
It now has an object, which is a `stdClass` in what
`SdJwt\Factories\SdJwtFactory::updatePayloadWithDisclosures()` returns.

For the element of an array, use an integer. The payload has to have that element,
if need be an empty one to put the digests into, or the factories throw an
`SdJwtException`. They made up a missing element, and an object in place of the
array if it was not the next one. They also throw if:

- the path of the disclosure of an array element leads to a value which is not an
  array;
- a path leads to or over a `null` in the payload, which they replaced;
- the paths of two disclosures have the same value once as an array and once as an
  object;
- a path starts with an integer, or has `_sd` or `...` in it.

### For subclasses

- `VerifiableCredentials\ClaimsPathPointerResolver::forJsonBased()` takes a
  `stdClass` as well as an array. A subclass which overrides it with a parameter
  of type `array` fails to load.
- `SdJwt\Disclosure::getDigest()` and `getDigestRepresentation()` take an optional
  `HashAlgorithmsEnum`. A subclass which overrides one without it fails to load.
- `SdJwt\Disclosure` has a protected array `$digests`, one digest for each
  algorithm, in place of `$digest`.

## 0.13.0

### A did:jwk value is generated from a public key only

`Did\DidJwkResolver::generateDidJwkFromJwk()` encoded whatever JWK it was
given, private members included, into an identifier which is handed to anyone
the holder deals with. It now checks the key as resolution will read it back
from the value, and throws `DidException` for one it refuses. A key is refused
if it has:

- a member other than those of a public key, the metadata RFC 7517 defines and
  Web Crypto's `ext`, so a private key, but also a public key exported with
  extra members;
- a key type other than EC, OKP and RSA, or a curve its type does not have;
- a member its key type requires missing or empty, key material that is not
  base64url, or coordinates of the wrong length for their curve;
- an `alg` `Did\PublicJwkValidator` lists as needing a symmetric key or no
  key at all (the HMAC, key-wrapping and PBES2 algorithms, `dir` and `none`),
  or an algorithm it knows which the key can not be used with (an `alg` it
  does not know is left alone, as it is at resolution);
- a metadata member of the wrong type, or an empty one;
- a `use` other than `sig` or `enc`.

The first five are `Did\PublicJwkValidator`'s checks. The key is refused rather
than reduced to its public members. These are the checks
`Did\Factories\DidDocumentFactory::forDidJwk()` already applied when resolving
a did:jwk value, so only values which would not have resolved are affected.
The constructor takes the validator as a new optional second argument, and
`Did::didJwkResolver()` passes its own.

### The `jwk` of an OpenID4VCI key proof is held to a public key its algorithm can use

`VerifiableCredentials\OpenId4VciProof::getJsonWebKey()` returned the `jwk`
header parameter as any JSON object or array. It now applies the checks
`OAuth2\DpopProof::getJsonWebKey()` applies to the same parameter,
`Helpers\Jwk::enforcePublicKey()` and `enforceKeyFitsSignatureAlgorithm()`. The
key must carry only the members of a public EC, RSA or OKP key, the metadata
RFC 7517 defines and Web Crypto's `ext`, so no private key (OpenID4VCI 1.0
appendix F.4) and no other member, with its key material in its one canonical
encoding. It must also be a key the proof's `alg` can be used with: an EC key on
the curve of the ECDSA algorithm, an Ed25519 or Ed448 key for EdDSA, or an RSA
key of 2048 to 8192 bits whose modulus and exponent pass the other checks of
`Helpers\Jwk::enforcePublicKey()`. A proof whose `jwk` is a JSON object or array
failing these checks used to construct, and is now refused, with the failure in
the construction's `JwsException`; one whose `jwk` is a string, number or
boolean was refused before as well. A `jwk` header which is present has to be a
JSON object, as in a parsed token; one which is `null` is still taken as absent,
as before. A proof built with `OpenId4VciProofFactory::fromData()` whose header
carries a key object, such as web-token's `JWK`, used to have it turned into an
array, and is now refused. Give the array instead, for example
`$jwk->toPublic()->all()`.

### A resolved Trust Chain has to be about the entity asked for

`Federation\TrustChainResolver` did not compare the statements it fetched with the
entity it fetched them for. With the help of a dishonest Intermediate, an entity
could answer in the name of another one, and the resulting trust chain, with its
own keys and metadata, was returned and cached as the one of that other entity.

The resolver now leaves out a path with an entity configuration which is not issued
by, and about, the entity it was requested from, and a chain with a subordinate
statement which has another subject or issuer than requested. Entity identifiers are
compared exactly, as the specification requires (OpenID Federation 1.0, sections 3.2
and 16): `https://entity.example.org` and `https://entity.example.org/` are different
entities, although their configurations are at the same URL. Ask for an entity by the
identifier it uses itself.

Trust chains and Trust Mark validations which an earlier release left in the cache are
not used: both are done anew. What your application stored itself from a resolved trust
chain, such as the keys or metadata of a client, has to be replaced: resolve the entity
again before you rely on it. The stored data does not show whether it is affected, since
a chain from the cache could have the identifier of the right entity and the keys of
another one.

### Trust Chain constraints are enforced

The `constraints` claim of a subordinate statement (OpenID Federation 1.0,
section 6.2) was not read, so a trust chain resolved although an entity in it
broke a constraint set by one of its superiors. `Federation\TrustChain` now
enforces the three constraints the specification defines:

- a chain with more Intermediates than a `max_path_length` allows is refused, and
  so is one with an entity whose identifier is outside the `naming_constraints`,
  both with a `TrustChainException`. The trust chain resolver leaves out such a
  chain, and fails if it finds no other. A naming constraint compares the host of
  an identifier, so an identifier whose host is not a fully qualified domain name,
  such as an IP address or `localhost`, does not satisfy any;
- for an entity type which an `allowed_entity_types` leaves out,
  `getResolvedMetadata()` returns null, as for one the leaf does not have.

A subordinate statement whose `constraints` are not syntactically correct is
refused with a `JwsException`, and so is an entity configuration which has the
claim. That includes a `max_path_length` which is not an integer, a name which is
a URL, an IP address, a wildcard or a host without a domain instead of a fully
qualified domain name with or without a leading period, and an
`allowed_entity_types` listing `federation_entity`, which the specification does
not allow there. Parameters the specification does not define are ignored.

### The metadata of a public JWK has to be of the type it is defined with

`Helpers\Jwk::enforcePublicKey()` looked only at the names of a key's metadata
members. It now refuses a key with one of the wrong type, `null` included:
`use`, `alg`, `kid`, `x5u`, `x5t` and `x5t#S256` have to be strings, `key_ops`
and `x5c` arrays of strings. An empty string or array is still accepted. This
reaches every key that method checks: the `jwk` of a DPoP proof and of an
OpenID4VCI key proof, the key a client attestation confirms, and the keys a key
attestation attests to. `X509\Certificate::hasPublicKey()` and
`VerifiableCredentials\KeyAttestation::hasAttestedKey()` return false for such a
key.

All of these, the keys of a DID document and the key
`OAuth2\Factories\DpopProofFactory` signs with can now carry `ext`, which the
Web Cryptography API writes into every key it exports, as a boolean. Such a key
used to be refused.

### web-token/jwt-library 4.3.1 is the minimum

`web-token/jwt-library` moved from `^3.4.10 || ^4.1.7` to `^4.3.1`. Every
release of the 3.x, 4.0 and 4.1 lines is affected by security advisories fixed
only in later 4.2 and 4.3 releases, so Composer leaves them out when it resolves
dependencies with its advisory blocking on, and 3.4 has reached its end of life.
A deployment on 3.x or an earlier 4.x has to move to 4.3.1 or later, which still
runs on PHP 8.2.

Some of what this library accepts changes with it. How much of it is new depends
on the release a deployment comes from; web-token's release notes have the rest.

- A token whose protected header is an unusually large JSON document is refused
  when parsed. web-token counts the objects, arrays and commas in it (in the
  JSON serializations, together with those of the enclosing object) and stops
  at 4096. Signing such a token is not refused.
- An RSA key with a modulus over 16384 bits or a public exponent over 64 bits
  can not sign or verify, although `Helpers\Jwk::enforcePublicKey()` takes an
  exponent of up to 256 bits.
- Keys of a key set which share a `kid` are all kept, and tried one after the
  other until one verifies the signature. The last one used to replace the
  others.
- In the JSON serializations, a token with `"payload": ""` is verified as one
  with an empty payload. It used to be taken for a token with a detached
  payload, which is one without the `payload` member. A parsed token with an
  empty or a detached payload can also be written back differently than before.
- web-token's own exceptions, where they reach a caller or are the previous
  exception of one of this library's, are often a subclass of the
  `InvalidArgumentException` they used to be.

Two things change for an application which passes web-token objects of its own to
this library. `Jws\JwsVerifierDecorator` calls `JWSVerifier::verify()` instead of
the deprecated `verifyWithKeySet()`, so **checks which a subclass adds to
`verifyWithKeySet()` no longer run**, and have to move to `verify()`.
`Jws\JwsDecoratorBuilder` uses its `JWSBuilder` as it is given, without clearing
it first, so pass one to which no signature has been added yet.

The `none` algorithm comes from a package of its own since 4.3,
`web-token/jwt-unsecured`, which is now a dependency as well.
`Algorithms\SignatureAlgorithmEnum::none->instance()` returns that package's
`Jose\Unsecured\Signature\None`. Code which compares it with
`Jose\Component\Signature\Algorithm\None`, now a deprecated subclass, has to
name the new class. Its `verify()` throws for a key whose `kty` is not `none`,
where it used to look at the signature only.

## 0.12.1

### A trust store which can not be set up ends path validation

`X509\CertificatePathValidator::validate()` throws `X509TrustStoreException`,
a new subclass of `X509Exception`, when the trust store of a validation can not
be set up: a temporary directory or file which can not be created or written,
or a warning while OpenSSL loads the files. Code which catches `X509Exception`
still catches it, and can now tell it apart from a refused chain. What changes
is a chain issued by more than one trust anchor (a renewed root beside the one
it renews): such a failure used to be collected with the attempt at each
trust anchor, the next one being tried, and is now thrown at the first, since
the next attempt sets up its trust store in the same place.

## 0.12.0

### The `openssl` extension is required

The X.509 tools (`\SimpleSAML\OpenID\X509`) validate certificate chains with
PHP's `openssl` extension, which `composer.json` now requires (`ext-openssl`).
It also requires `spomky-labs/pki-framework` directly; every supported version
of `web-token/jwt-library` already requires it. Comparing certificate names
needs Unicode normalization, which `symfony/polyfill-intl-normalizer`, now
required as well, provides where the `intl` extension is not installed.

### A signature the verifier can not check is a `JwsException`

`ParsedJws::verifyWithKeySet()` and `verifyWithKey()`, and so every token type
built on `ParsedJws`, let the JOSE library's own exception through when the
verifier could not check the signature at all, such as one made with an
algorithm the verifier was not built with (`InvalidArgumentException: The
algorithm "ES384" is not supported.`). They now throw `JwsException`, as they
document, with the JOSE library's exception as the previous one: such a
signature does not verify. Code which caught `JwsException` only, expecting
everything else to be a fault of its own, now sees these as failed
verifications. A key set which can not be read still throws as before.

### An `x5c` header parameter is held to a non-empty array of strings

`ParsedJws::getX509CertificateChain()` is new, and `OpenId4VciProof`, which
had a getter of that name of its own, now inherits it. The inherited getter
takes a non-empty JSON array of non-empty strings only, as RFC 7515 section
4.1.6 has `x5c` be an array of certificates. A proof whose `x5c` is an empty
array, or a JSON object of strings, used to construct and is now refused, with
the failure in the construction's `JwsException`.

## 0.11.0

### Timestamps are held to the NumericDate type

`ParsedJws::getExpirationTime()`, `getNotBefore()` and `getIssuedAt()` used to
cast a numeric string into an integer: `"exp": "1700000000"` was read as
`1700000000`. RFC 7519 sections 4.1.4 to 4.1.6 have each of these claims be "a
number containing a NumericDate value", and section 2 defines a NumericDate as a
JSON numeric value. A numeric string is now refused with
`InvalidValueException`, and so is a number beyond 2^53 either way, the bound
`Helpers\Type::enforceNumericDate()` sets; construction reports either in its
`JwsException`. `JwtAccessToken` and `StatusListToken` already did this. It now
holds for every token type built on `ParsedJws`: entity statements, trust marks,
ID Tokens, Logout Tokens, client assertions, request objects, credentials and
proofs.

The fraction of a second a NumericDate may carry is now kept when the claim is
compared with the clock, and so is the clock's own: the comparison is with
`microtime(true)` rather than `time()`. `nbf` and `iat` used to be truncated
first, so a value of `now + leeway + 0.5` passed; it is refused now. `exp`
already kept its fraction, but `time()` rounds the present down, so a token
whose `exp` was 10.5 still passed at 10.7; it is expired now. For timestamps in
whole seconds, which is what most issuers write, the verdicts are the same as
before.

The getters still return whole seconds, truncated. The new
`getExpirationTimeNumericDate()`, `getNotBeforeNumericDate()` and
`getIssuedAtNumericDate()` return the claim as carried, and the clock is the
new protected `currentTime(): float`. A subclass which already declares a method
of one of these names now overrides it, and has to match its signature.

## 0.10.0

### String claims and header parameters are no longer cast into strings

`ParsedJws::getIssuer()`, `getSubject()`, `getJwtId()`, `getIdentifier()`,
`getKeyId()`, `getType()` and `getAlgorithm()` used to cast a scalar into a
string: `"iss": 42` came back as `"42"`, `"kid": true` as `"1"`. They now take
a JSON string only, and throw `InvalidValueException` for anything else, as
`JwtAccessToken` already did. RFC 7519 section 2 defines a StringOrURI (what
`iss` and `sub` are) as "A JSON string value", section 4.1.7 has `jti` be a
string, and RFC 7515 has `alg` (section 4.1.1), `kid` (4.1.4) and `typ` (4.1.9)
be strings. The same goes for `Core\RequestObject::getAlgorithm()`.

This affects every token type built on `ParsedJws`: entity statements, trust
marks, ID Tokens, Logout Tokens, client assertions, request objects,
credentials and proofs. A token that carried one of these as a number or a
boolean was malformed all along; it is refused now instead of being read as a
string it never contained.

### An unknown `alg` is a `JwsException`

`ParsedJws::getAlgorithm()` threw `EntityStatementException` for an algorithm
this library does not know, whatever kind of token it was reading. It now throws
`JwsException`, the parent class, as it already did for `none`. Code which
catches `JwsException` or `OpenIdException` is unaffected. Code which catches
`EntityStatementException` to handle this case has to catch `JwsException`
instead, for entity statements too, whose `getAlgorithm()` makes the same check.
An entity statement without an `alg` still throws `EntityStatementException`.

### Telling a value that is not a JWS from a JWS that fails a check

This part is additive, and is listed so a caller knows it can rely on it.
`JwsDecoratorBuilder::fromToken()` throws the new `JwsParseException` when the
value can not be parsed as a JWS at all, and so does every `fromToken()` factory
method built on it but one: `StatusListTokenFactory::fromToken()` refuses
anything but a JWS Compact Serialization itself, before parsing, with
`StatusListTokenException` as before. `JwsParseException` extends
`JwsException`, so existing `catch` blocks still catch it. A token that parses
and then fails a check on construction (its lifetime, a claim) throws a plain
`JwsException`, as before. A caller that has to route a value by whether it is
a JWS, such as with `ParsedJwsFactory::fromToken()`, can now do so with a single
parse.

## 0.9.0

### A token is expired the second its `exp` is reached

`ParsedJws::getExpirationTime()` used to accept a token during the very second
named by `exp` plus the timestamp validation leeway, and reject it from the next
second on. RFC 7519 section 4.1.4 (and RFC 9068 section 4 for access tokens)
has the current time strictly *before* the expiration time, so that second now
counts as expired too. This affects every token type the library parses; a
deployment will only notice it if it presents tokens within one second of their
deadline.

### A Status List Token may not carry the `b64` header parameter

`StatusListToken` now refuses a token whose protected header carries RFC 7797's
`b64`, as `JwtAccessToken` does: RFC 7797 section 7 keeps the unencoded payload
option out of JWTs, and the JWS verifier would otherwise honour it. A token that
carried `b64` together with `crit` was already refused.

## 0.8.0

### The did:web identifier transform is static

DID document generation is new and additive, and documented in
[Decentralized Identifier (DID) Tools](7-did.md#publishing-a-document). One part
of it is not additive.

`DidWebResolver::buildDocumentUrl()` keeps its signature and its behaviour, but
the transform behind it moved into a new public static `documentUrlFor()`, and
the six protected helpers it uses — `buildAuthority()`, `requireHost()`,
`isIpLikeHost()`, `requirePort()`, `requireLiteralPathSegment()` and
`assertNotPercentEncoded()` — became `protected static`.

**A subclass that overrides any of those will now fail to load**, since PHP
forbids overriding a static method with a non-static one. Nothing else changes:
every refusal is the same refusal, with the same message.

The reason is that constructing a `DidWebResolver` constructs the HTTP client a
did:web fetch runs under, and two callers want the identifier rules while
fetching nothing: a deployment checking that the DID it was configured with
transforms to the URL it actually serves, and document publication, which must
not publish a document under an identifier this library could not resolve.

Adding `static` to such an override restores loading but not its effect — the
transform reaches these through `self::`, so it uses this class's
implementations. That is deliberate. There is one implementation of the rules
deciding where a did:web document may be fetched from, and a second one reachable
by subclassing would be a way around them rather than an extension point.

## 0.7.0

### Decentralized Identifier resolution

New, and documented in [Decentralized Identifier (DID) Tools](7-did.md). The
`\SimpleSAML\OpenID\Did` class gained a constructor, a resolver registry over
`did:jwk`, `did:key` and `did:web`, and `resolveVerificationMethod()`. Every
constructor argument is optional, so `new Did()` keeps working, and the two
methods that existed before — `didKeyResolver()` and `didJwkResolver()` — are
unchanged.

did:web resolution fetches a URL that whoever is being authenticated chose, so it
runs under its own destination policy rather than the one described in
[Outbound destination policy](6-outbound-destination-policy.md). If a deployment
allows non-public hosts or ranges for federation, **those exemptions do not
apply to DID resolution and must not be copied into it.**

### The minimum web-token/jwt-library version has been raised

`web-token/jwt-library` moved from `^3.4 || ^4.0.2` to `^3.4.10 || ^4.1.7`.

The versions the old constraint allowed carry four security advisories, fixed
in 3.4.10, 4.0.7 and 4.1.7:

- `JWSVerifier` takes the algorithm from the unprotected header, which allows
  algorithm confusion. This library verifies a JWS on nearly every path it has,
  so this is the one that matters most here.
- RSA1_5 decryption lacks implicit rejection, exposing a Bleichenbacher padding
  oracle.
- The Chacha20Poly1305 key encryption algorithm discards the Poly1305 tag, so it
  authenticates nothing.
- PBES2 key unwrapping accepts an unbounded `p2c` iteration count, which is a
  CPU-amplification denial of service.

The 4.0 line is dropped rather than pinned at 4.0.7, because `^4.0.7` would also
match 4.1.0 to 4.1.6, which are affected. A deployment on 4.0.x has to move to
4.1.7 or later.

### Fetched artifacts no longer appear in debug logs

`ArtifactFetcher` used to write the whole fetched artifact into a debug log
entry. It no longer does, and this affects every caller of it: entity statement
and JWKS fetching in `Federation`, Status List Token fetching in
`TokenStatusList`, and request object fetching in `RequestObject`. The log entry
itself remains — only the artifact body is gone from its context.

A body fetched from a destination somebody else named is attacker-influenced
content of unbounded length going into a log file, which is a volume and
log-forging problem rather than a secrecy one; these documents are public. The
fetcher gained `logArtifacts` and `maxLoggedArtifactLength` constructor
arguments, defaulting to *not* logging and to 2048 characters when asked to. No
facade passes them, so there is currently no way to turn this back on through
`Federation`, `TokenStatusList` or `RequestObject` — a caller that genuinely
needs the output has to construct its own `ArtifactFetcher`.

If a deployment depended on that debug output for troubleshooting, expect it to
be missing.

### Failed HTTP requests no longer quote the response body

When a fetch got a 4xx or 5xx response, the `HttpException` message read
`Error sending HTTP request to <uri>. Error was: <Guzzle message>`, and the
Guzzle message ends with a summary of up to 120 characters of the response
body. Most of what this library fetches is at a destination somebody else
named, so that put remote-chosen text into the message, and from there into
whatever the caller logged. Guzzle 8 escapes control characters in that
summary; Guzzle 7, which this library still supports, does not.

Such a failure is now described from the status line instead, in the same words
the decorator already used when `http_errors` was off:
`Unexpected HTTP response for URI <uri>. Status code: <code>, reason: <reason>.`

The reason phrase in that replacement is reduced to printable ASCII and cut to
100 characters, since RFC 9110 permits a tab and any byte from 0x80 to 0xFF in
one. Guzzle escapes it inside its own messages; this does the same, on both
supported major versions.

Only `ClientException` and `ServerException` are treated this way, since Guzzle's
`http_errors` middleware is the only thing that adds a body summary and those are
the only two classes it raises. Every other failure keeps the message it came
with, and that includes ones carrying a response: the redirect limit, a
redirect refused for using a protocol other than `https`, a transfer that failed
after the headers arrived, a refused connection, a timeout, a name that does
not resolve.

This affects every fetch made through `HttpClientDecorator`: entity statements,
JWKS documents and subordinate listings in `Federation`, Status List Tokens in
`TokenStatusList`, request objects in `RequestObject`, and DID documents. Anything
matching on the old message text needs updating; the response body was never a
reliable thing to match on in any case.

### Unpinnable outbound requests now say why

Where a validated address could not be pinned to the connection, the refusal
under required pinning said only that it could not be pinned, and the warning
under preferred pinning asserted a single cause - that the request was not made
through the cURL handler - which was one of several and often the wrong one.

Both now name the actual reason: no cURL handler, no cURL extension, a proxy
making the connection, a cURL option overriding the routing, or a streaming
request. `AddressPinner::unsupportedReason()` is the single answer both that and
`isSupported()` are derived from.

Only the message text changed; which requests are refused is unchanged. Anything
matching on the old wording needs updating.

### A trailing newline is no longer accepted in a URI

The patterns in `Codebooks\UriPattern` ended in `$`. PCRE lets `$` match
immediately before a trailing newline, so a value ending in one passed
validation and kept the newline. Both patterns now end in `$D`, which refuses it.

A value that used to be accepted and carried its newline onward now throws
`InvalidValueException` at validation instead. This reaches:

- `iss` on an ID Token and on a Logout Token,
- the `uri` of a Status Reference and the `aggregation_uri` of a Status List,
  both of which are fetched,
- the `id` of an issued credential, in `JwtVcJson`, `VcSdJwt` and the Verifiable
  Credential data model claim factories,
- the `sub` claim of a Status List Token.

Nothing legitimate produces such a value, so in practice this surfaces a
producer that was already emitting a malformed URI.

### did:key multicodec identifiers corrected

The table mapping multicodec identifiers to key types was wrong, and both copies
of it — the canonical one and the frozen dispatch inside
`DidKeyJwkResolver::extractJwkFromDidKey()` — have been corrected against the
multiformats registry:

| Identifier | Was read as | Is now |
| --- | --- | --- |
| `0x1200` | P-256 | P-256 (unchanged) |
| `0x1201` | P-256 | P-384 |
| `0x1202` | P-384 | P-521 |
| `0x1203` | P-521 | Ed448 in the registry, unsupported here |
| `0x1204` | unsupported | X448 in the registry, unsupported here |
| `0x1102` | P-256 | unassigned, refused |

Ed448 and X448 are refused rather than misrouted, but by the same catch-all
branch that refuses any identifier the decoder does not know, not by a case
named for them.

The old table therefore rejected valid P-384 and P-521 keys, and would have
decoded an Ed448 key as P-521. No wrong key was ever produced from mismatched
material, because the point length checks refused it, so this was an
interoperability defect rather than a vulnerability.

What that does **not** mean is that every value the old table accepted is still
accepted. A value whose identifier and material happened to agree with the
wrong mapping decoded successfully before and is refused now — `0x1201` or
`0x1102` carrying a P-256 point, `0x1202` carrying a P-384 point, `0x1203`
carrying a P-521 point. Such a value was mislabelled to begin with, but a
deployment that produced one will see it stop resolving.

The correction also does not make every NIST-curve `did:key` resolvable. Only
the **uncompressed** point encoding is decoded, and the `did:key` method
specifies the compressed one for these curves; `createP256Jwk()` refuses a
compressed point explicitly and the P-384 and P-521 equivalents accept nothing
but the uncompressed form. So P-384 and P-521 values now resolve **where they
carry an uncompressed point**, which is the encoding this library has always
handled, rather than in general.

### A did:key JSON JWK without `use` is judged by its curve

A `did:key` value can carry a raw JSON JWK rather than raw key material,
under multicodec `0xeb51`. Where such a JWK omitted `use`, the member used to be
set to `sig` unconditionally. It is now inferred from the curve: X25519 and X448
get `enc`, everything else `sig`.

The old behaviour published a key agreement key under a signing use, which is
a claim the key does not support. `DidKeyJwkResolver::createJwkFromRawJson()`
delegates to the shared decoder, so this reaches the existing
`extractJwkFromDidKey()` path as well as the new resolvers.

### did:key and did:jwk values are now length-bounded

Decoding is the expensive part of resolving a self-describing DID, and both
paths took a value of any length:

- `MultibaseKeyDecoder::base58BtcDecode()` refuses more than 2048 characters
  (`MAX_BASE58_LENGTH`). Base58 decoding is superlinear in its input, so a value
  the size of a whole document cost seconds of CPU on something that could never
  have been a key. `DidKeyJwkResolver::base58BtcDecode()` delegates here, so the
  bound applies to the existing `did:key` path as well.
- `DidJwkResolver::extractJwkFromDidJwk()` refuses an encoded value longer than
  4096 characters (`MAX_ENCODED_JWK_LENGTH`), before the base64url decode and the
  JSON decode run.

`DidJwkResolver::generateDidJwkFromJwk()` enforces the same 4096-character bound
and so **can now throw** `Exceptions\DidException`, where it previously threw
only `\JsonException`. A JWK carrying a certificate chain in `x5c` is what
realistically crosses it; without the check the method could emit an identifier
that the same class would then refuse to resolve.

An RSA-4096 public JWK encodes to roughly 1100 characters and every curve key is
far shorter, so neither bound refuses a legitimate key.
