<?php

declare(strict_types=1);

namespace SimpleSAML\OpenID\Cose;

use SimpleSAML\OpenID\Cbor\Values\ArrayValue;
use SimpleSAML\OpenID\Cbor\Values\ByteString;
use SimpleSAML\OpenID\Cbor\Values\IntegerValue;
use SimpleSAML\OpenID\Cbor\Values\MapEntry;
use SimpleSAML\OpenID\Cbor\Values\MapValue;
use SimpleSAML\OpenID\Cbor\Values\TextString;
use SimpleSAML\OpenID\Exceptions\CoseException;
use SimpleSAML\OpenID\Helpers;

/**
 * A public key as COSE has it (RFC 9052 section 7, RFC 9053 section 7): on P-256, P-384 or P-521, where the point is
 * known to lie on the curve, or on Ed25519, where nothing but its length is known. Build one with
 * Factories\CoseKeyFactory.
 *
 * @see \SimpleSAML\Test\OpenID\Cose\CoseKeyTest
 */
class CoseKey
{
    public const LABEL_KEY_TYPE = 1;

    public const LABEL_ALGORITHM = 3;

    public const LABEL_KEY_OPERATIONS = 4;

    public const LABEL_CURVE = -1;

    public const LABEL_X = -2;

    public const LABEL_Y = -3;

    public const LABEL_PRIVATE_KEY = -4;

    /**
     * RFC 9053 section 7, table 17.
     */
    public const KEY_TYPE_OKP = 1;

    public const KEY_TYPE_EC2 = 2;

    /**
     * The key operation "verify", RFC 9052 section 7.1, table 5.
     */
    public const KEY_OPERATION_VERIFY = 2;


    /**
     * @param string $x The x coordinate, or the public key itself for Ed25519, as octets.
     * @param ?string $y The y coordinate as octets; null for Ed25519.
     * @param int|string|null $algorithm The one algorithm the key is restricted to, if it is.
     * @param ?list<int|string> $keyOperations The operations the key is restricted to, if it is.
     * @throws \SimpleSAML\OpenID\Exceptions\CoseException
     */
    public function __construct(
        protected readonly CurveEnum $curve,
        protected readonly string $x,
        protected readonly ?string $y,
        protected readonly int|string|null $algorithm = null,
        protected readonly ?array $keyOperations = null,
    ) {
        if (strlen($x) !== $curve->getOctets()) {
            throw new CoseException(sprintf('The key is not of the length a %s key has.', $curve->value));
        }

        if ($curve->hasTwoCoordinates() !== is_string($y)) {
            throw new CoseException(
                sprintf('The key does not have the number of coordinates a %s key has.', $curve->value),
            );
        }

        if (is_string($y) && !$curve->hasPoint($x, $y)) {
            throw new CoseException(sprintf('The key is not a point of the curve %s.', $curve->value));
        }

        // RFC 9052 section 7 has at least one in the list.
        if ($keyOperations === []) {
            throw new CoseException('The key is restricted to no operation at all.');
        }

        foreach ([$algorithm, ...$keyOperations ?? []] as $restriction) {
            if (is_string($restriction) && !mb_check_encoding($restriction, 'UTF-8')) {
                throw new CoseException('What the key is restricted to is not valid UTF-8.');
            }
        }
    }


    public function getCurve(): CurveEnum
    {
        return $this->curve;
    }


    public function getX(): string
    {
        return $this->x;
    }


    public function getY(): ?string
    {
        return $this->y;
    }


    /**
     * Whether the two are the same key, whatever each is restricted to.
     */
    public function hasSameKeyMaterialAs(CoseKey $other): bool
    {
        return $this->curve === $other->curve && $this->x === $other->x && $this->y === $other->y;
    }


    /**
     * Enforces that a signature made with the algorithm may be verified with the key. RFC 9053 sections 2.1 and 2.2
     * have the key type, the curve, and the "alg" and "key_ops" of the key checked. The "alg" has to be the identifier
     * the message has: a key for the fully-specified one of the same algorithm (RFC 9864) is a key for another one.
     *
     * @throws \SimpleSAML\OpenID\Exceptions\CoseException
     */
    public function enforceVerifies(CoseAlgorithmEnum $algorithm): void
    {
        if ($algorithm->getCurve() !== $this->curve) {
            throw new CoseException(
                sprintf('A %s key is not one %s is verified with.', $this->curve->value, $algorithm->name),
            );
        }

        if (!is_null($this->algorithm) && $this->algorithm !== $algorithm->value) {
            throw new CoseException(sprintf('The key is restricted to another algorithm than %s.', $algorithm->name));
        }

        if (!is_null($this->keyOperations) && !in_array(self::KEY_OPERATION_VERIFY, $this->keyOperations, true)) {
            throw new CoseException('The key is restricted to operations other than verifying signatures.');
        }
    }


    /**
     * The key as a COSE_Key map: the key type, the parameters of the public key, and the algorithm and the operations
     * it is restricted to, if it is.
     */
    public function toCborValue(): MapValue
    {
        $entries = [
            new MapEntry(
                self::LABEL_KEY_TYPE,
                new IntegerValue($this->curve->hasTwoCoordinates() ? self::KEY_TYPE_EC2 : self::KEY_TYPE_OKP),
            ),
            new MapEntry(self::LABEL_CURVE, new IntegerValue($this->curve->getCoseIdentifier())),
            new MapEntry(self::LABEL_X, new ByteString($this->x)),
        ];

        if (is_string($this->y)) {
            $entries[] = new MapEntry(self::LABEL_Y, new ByteString($this->y));
        }

        if (!is_null($this->algorithm)) {
            $entries[] = new MapEntry(self::LABEL_ALGORITHM, $this->toIntegerOrText($this->algorithm));
        }

        if (!is_null($this->keyOperations)) {
            $entries[] = new MapEntry(
                self::LABEL_KEY_OPERATIONS,
                new ArrayValue(...array_map($this->toIntegerOrText(...), $this->keyOperations)),
            );
        }

        return new MapValue(...$entries);
    }


    /**
     * The key as a JWK, with the members RFC 7638 section 3.2 (and RFC 8037 section 2 for Ed25519) calls required
     * and nothing else: what the key is restricted to is not in it.
     *
     * @return array<string,string>
     */
    public function toJwk(Helpers $helpers): array
    {
        $jwk = [
            'kty' => $this->curve->hasTwoCoordinates() ? 'EC' : 'OKP',
            'crv' => $this->curve->value,
            'x' => $helpers->base64Url()->encode($this->x),
        ];

        if (is_string($this->y)) {
            $jwk['y'] = $helpers->base64Url()->encode($this->y);
        }

        return $jwk;
    }


    protected function toIntegerOrText(int|string $value): IntegerValue|TextString
    {
        return is_int($value) ? new IntegerValue($value) : new TextString($value);
    }
}
