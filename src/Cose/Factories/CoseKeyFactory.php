<?php

declare(strict_types=1);

namespace SimpleSAML\OpenID\Cose\Factories;

use SimpleSAML\OpenID\Cbor\Values\ArrayValue;
use SimpleSAML\OpenID\Cbor\Values\ByteString;
use SimpleSAML\OpenID\Cbor\Values\CborValueInterface;
use SimpleSAML\OpenID\Cbor\Values\IntegerValue;
use SimpleSAML\OpenID\Cbor\Values\MapValue;
use SimpleSAML\OpenID\Cbor\Values\TextString;
use SimpleSAML\OpenID\Cose\CoseKey;
use SimpleSAML\OpenID\Cose\CurveEnum;
use SimpleSAML\OpenID\Exceptions\CoseException;
use SimpleSAML\OpenID\Exceptions\InvalidValueException;
use SimpleSAML\OpenID\Helpers;
use SpomkyLabs\Pki\CryptoTypes\Asymmetric\EC\ECPrivateKey;
use Throwable;

/**
 * Public COSE keys, from a COSE_Key and from a JWK. Every key refused is a CoseException, so that a caller can tell a
 * key somebody sent from a failure of its own.
 *
 * @see \SimpleSAML\Test\OpenID\Cose\Factories\CoseKeyFactoryTest
 */
class CoseKeyFactory
{
    protected const JWK_OPERATION_SIGN = 'sign';

    protected const JWK_OPERATION_VERIFY = 'verify';


    public function __construct(
        protected readonly Helpers $helpers,
    ) {
    }


    /**
     * The key of a COSE_Key map. Refused: a private key, a key type or a curve CurveEnum does not have, a y
     * coordinate given by its sign alone (RFC 9053 section 7.1.1), and parameters of the wrong type. A parameter this
     * library does not know is ignored, and the key's "alg" and "key_ops" are kept for CoseKey::enforceVerifies(). Not
     * for a key someone else proves to hold: fromHolderJwk() says why.
     *
     * @throws \SimpleSAML\OpenID\Exceptions\CoseException
     */
    public function fromCborValue(CborValueInterface $value): CoseKey
    {
        if (!$value instanceof MapValue) {
            throw new CoseException('A COSE_Key is not a CBOR map.');
        }

        if ($value->has(CoseKey::LABEL_PRIVATE_KEY)) {
            throw new CoseException('A COSE_Key holds a private key where a public one is expected.');
        }

        $curveIdentifier = $this->getInteger($value, CoseKey::LABEL_CURVE);
        $curve = is_int($curveIdentifier) ? CurveEnum::fromCoseIdentifier($curveIdentifier) : null;

        if (is_null($curve)) {
            throw new CoseException('A COSE_Key is not on a curve this library knows.');
        }

        $keyType = $curve->hasTwoCoordinates() ? CoseKey::KEY_TYPE_EC2 : CoseKey::KEY_TYPE_OKP;

        if ($this->getInteger($value, CoseKey::LABEL_KEY_TYPE) !== $keyType) {
            throw new CoseException(sprintf('A COSE_Key is not of the key type %s has.', $curve->value));
        }

        $x = $value->get(CoseKey::LABEL_X);
        $y = $value->get(CoseKey::LABEL_Y);

        if (!$x instanceof ByteString) {
            throw new CoseException('A COSE_Key has no x coordinate, or it is not a byte string.');
        }

        if (!is_null($y) && !$y instanceof ByteString) {
            throw new CoseException('A COSE_Key with a y coordinate which is not a byte string is not supported.');
        }

        return new CoseKey(
            $curve,
            $x->getValue(),
            $y?->getValue(),
            $this->getAlgorithm($value),
            $this->getKeyOperations($value),
        );
    }


    /**
     * The key of a public JWK signatures are verified with. The JWK is held to Helpers\Jwk::enforcePublicKey(), and
     * refused if its own members say it is for something else, rather than taken without them:
     * - "use" is absent or "sig";
     * - "key_ops" is absent or a list which has "verify" and nothing twice (RFC 7517 section 4.3), and beside "use"
     *   nothing but "sign" and "verify", since the section has the two agree;
     * - "alg" is absent or names the algorithm of the key's curve, by the name of the identifier messages have here:
     *   "EdDSA" and not "Ed25519", which RFC 9864 has as another one.
     * Its other members are not looked at beyond their type: a certificate in "x5c", say, proves nothing here, and is
     * not in the key.
     *
     * @throws \SimpleSAML\OpenID\Exceptions\CoseException
     */
    public function fromPublicJwk(#[\SensitiveParameter] mixed $jwk): CoseKey
    {
        $jwk = $this->enforcePublicJwk($jwk);
        $curve = $this->getJwkCurve($jwk);
        $this->enforceJwkIsFor($jwk, $curve, self::JWK_OPERATION_VERIFY);

        return $this->fromJwkCoordinates($jwk, $curve);
    }


    /**
     * The key of a public JWK someone else proves to hold, such as the holder of a credential: as fromPublicJwk(),
     * and only on a curve with two coordinates. An Ed25519 key from outside can not be judged here: PHP gives no
     * dependable way to tell a point of the prime-order group from others, with which a signature proves nothing.
     *
     * @throws \SimpleSAML\OpenID\Exceptions\CoseException
     */
    public function fromHolderJwk(#[\SensitiveParameter] mixed $jwk): CoseKey
    {
        $key = $this->fromPublicJwk($jwk);

        if (!$key->getCurve()->hasTwoCoordinates()) {
            throw new CoseException(sprintf('A %s key is not accepted from a holder.', $key->getCurve()->value));
        }

        return $key;
    }


    /**
     * The public key of a private JWK signatures are made with, computed from its "d". Signing itself would take the
     * "x" and "y" the JWK has as they are, and give signatures nobody can verify when they belong to another key, so
     * a JWK whose public members are not those of its private one is refused. So is one whose members say it is for
     * something else than signing, by the rules of fromPublicJwk(), or whose "d" is not in the one representation RFC
     * 7518 section 6.2.2.1 defines, of the curve's full length. The "key_ops" are about the private key, so the public
     * one, which verifies what that one signs, does not have them.
     *
     * @param array<array-key,mixed> $jwk
     * @throws \SimpleSAML\OpenID\Exceptions\CoseException
     */
    public function fromPrivateJwk(#[\SensitiveParameter] array $jwk): CoseKey
    {
        $privateKey = $jwk['d'] ?? null;
        unset($jwk['d']);
        $jwk = $this->enforcePublicJwk($jwk);
        $curve = $this->getJwkCurve($jwk);
        $this->enforceJwkIsFor($jwk, $curve, self::JWK_OPERATION_SIGN);

        $privateKeyOctets = is_string($privateKey) ? $this->decodeBase64Url($privateKey) : null;

        if (is_null($privateKeyOctets) || !$curve->hasPrivateKey($privateKeyOctets)) {
            throw new CoseException(sprintf('The JWK does not hold a private %s key.', $curve->value));
        }

        $key = $this->fromJwkCoordinates($jwk, $curve);

        if (!$this->derivePublicKey($curve, $privateKeyOctets)->hasSameKeyMaterialAs($key)) {
            throw new CoseException('The public key of the JWK is not the one of its private key.');
        }

        return $key;
    }


    /**
     * @throws \SimpleSAML\OpenID\Exceptions\CoseException
     */
    protected function getAlgorithm(MapValue $value): int|string|null
    {
        $algorithm = $value->get(CoseKey::LABEL_ALGORITHM);

        if (is_null($algorithm)) {
            return null;
        }

        if (!$algorithm instanceof IntegerValue && !$algorithm instanceof TextString) {
            throw new CoseException('The algorithm of a COSE_Key is neither an integer nor a text string.');
        }

        return $algorithm->getValue();
    }


    /**
     * @return ?non-empty-list<int|string>
     * @throws \SimpleSAML\OpenID\Exceptions\CoseException
     */
    protected function getKeyOperations(MapValue $value): ?array
    {
        $keyOperations = $value->get(CoseKey::LABEL_KEY_OPERATIONS);

        if (is_null($keyOperations)) {
            return null;
        }

        $values = [];

        foreach ($keyOperations instanceof ArrayValue ? $keyOperations->getValues() : [] as $keyOperation) {
            if (!$keyOperation instanceof IntegerValue && !$keyOperation instanceof TextString) {
                throw new CoseException('A key operation of a COSE_Key is neither an integer nor a text string.');
            }

            $values[] = $keyOperation->getValue();
        }

        if ($values === []) {
            throw new CoseException('The key operations of a COSE_Key are not a non-empty array.');
        }

        return $values;
    }


    protected function getInteger(MapValue $value, int $label): ?int
    {
        $integer = $value->get($label);

        return $integer instanceof IntegerValue ? $integer->getValue() : null;
    }


    /**
     * @return array<string,mixed>
     * @throws \SimpleSAML\OpenID\Exceptions\CoseException
     */
    protected function enforcePublicJwk(#[\SensitiveParameter] mixed $jwk): array
    {
        try {
            return $this->helpers->jwk()->enforcePublicKey($jwk);
        } catch (InvalidValueException $invalidValueException) {
            throw new CoseException(
                $invalidValueException->getMessage(),
                (int)$invalidValueException->getCode(),
                $invalidValueException,
            );
        }
    }


    /**
     * @param array<string,mixed> $jwk
     * @throws \SimpleSAML\OpenID\Exceptions\CoseException
     */
    protected function getJwkCurve(array $jwk): CurveEnum
    {
        $curve = $jwk['crv'] ?? null;

        return (is_string($curve) ? CurveEnum::tryFrom($curve) : null) ??
        throw new CoseException('The JWK is not of a key type and a curve COSE messages are signed with here.');
    }


    /**
     * @param array<string,mixed> $jwk One Helpers\Jwk::enforcePublicKey() accepted, so its members have their types.
     * @throws \SimpleSAML\OpenID\Exceptions\CoseException
     */
    protected function enforceJwkIsFor(array $jwk, CurveEnum $curve, string $operation): void
    {
        $use = $jwk['use'] ?? null;

        if (!is_null($use) && $use !== 'sig') {
            throw new CoseException('The "use" of the JWK is not "sig".');
        }

        $keyOperations = $jwk['key_ops'] ?? null;

        if (is_array($keyOperations)) {
            if (!in_array($operation, $keyOperations, true)) {
                throw new CoseException(sprintf('The "key_ops" of the JWK do not have "%s".', $operation));
            }

            if (count($keyOperations) !== count(array_unique(array_filter($keyOperations, is_string(...))))) {
                throw new CoseException('The "key_ops" of the JWK have an operation twice.');
            }

            if (
                !is_null($use) &&
                array_filter(
                    $keyOperations,
                    static fn(mixed $keyOperation): bool =>
                    !in_array($keyOperation, [self::JWK_OPERATION_SIGN, self::JWK_OPERATION_VERIFY], true),
                ) !== []
            ) {
                throw new CoseException('The "key_ops" of the JWK do not agree with its "use".');
            }
        }

        $algorithm = $jwk['alg'] ?? null;

        if (!is_null($algorithm) && $algorithm !== $curve->getAlgorithm()->getSignatureAlgorithm()->value) {
            throw new CoseException(sprintf('The "alg" of the JWK is not the one of a %s key.', $curve->value));
        }
    }


    /**
     * @param array<string,mixed> $jwk
     * @throws \SimpleSAML\OpenID\Exceptions\CoseException
     */
    protected function fromJwkCoordinates(array $jwk, CurveEnum $curve): CoseKey
    {
        $x = $jwk['x'] ?? null;
        $y = $jwk['y'] ?? null;

        return new CoseKey(
            $curve,
            (is_string($x) ? $this->decodeBase64Url($x) : null) ?? '',
            is_string($y) ? $this->decodeBase64Url($y) : null,
        );
    }


    /**
     * The octets of a base64url string which is the one spelling of them; null for any other.
     */
    protected function decodeBase64Url(#[\SensitiveParameter] string $value): ?string
    {
        try {
            $octets = $this->helpers->base64Url()->decode($value);
        } catch (Throwable) {
            return null;
        }

        return $this->helpers->base64Url()->encode($octets) === $value ? $octets : null;
    }


    /**
     * @param string $privateKey One CurveEnum::hasPrivateKey() accepted.
     * @throws \SimpleSAML\OpenID\Exceptions\CoseException
     */
    protected function derivePublicKey(CurveEnum $curve, #[\SensitiveParameter] string $privateKey): CoseKey
    {
        if (!$curve->getAlgorithm()->isSupported()) {
            throw new CoseException('Ed25519 keys need the PHP extension "sodium".');
        }

        try {
            if (!$curve->hasTwoCoordinates()) {
                /** @var non-empty-string $privateKey */
                return new CoseKey(
                    $curve,
                    sodium_crypto_sign_publickey(sodium_crypto_sign_seed_keypair($privateKey)),
                    null,
                );
            }

            // Without a public key in it, for OpenSSL to compute one (RFC 5915 section 3 has it optional).
            $pem = ECPrivateKey::create($privateKey, $curve->getObjectIdentifier())->toPEM()->string();
            $openSslKey = openssl_pkey_get_private($pem);
            $details = $openSslKey === false ? false : openssl_pkey_get_details($openSslKey);
            $point = is_array($details) ? ($details['ec'] ?? null) : null;

            if (!is_array($point) || !is_string($point['x'] ?? null) || !is_string($point['y'] ?? null)) {
                throw new CoseException('OpenSSL is unable to read the private key.');
            }

            // PHP gives the coordinates without their leading zero octets.
            return new CoseKey(
                $curve,
                str_pad($point['x'], $curve->getOctets(), "\0", STR_PAD_LEFT),
                str_pad($point['y'], $curve->getOctets(), "\0", STR_PAD_LEFT),
            );
        } catch (CoseException $coseException) {
            throw $coseException;
        } catch (Throwable $throwable) {
            throw new CoseException(
                'Unable to compute the public key of a private key.',
                (int)$throwable->getCode(),
                $throwable,
            );
        } finally {
            while (is_string(openssl_error_string())) {
                // Whatever OpenSSL left queued is not the next caller's to find.
            }
        }
    }
}
