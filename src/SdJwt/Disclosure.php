<?php

declare(strict_types=1);

namespace SimpleSAML\OpenID\SdJwt;

use JsonException;
use JsonSerializable;
use SimpleSAML\OpenID\Codebooks\ClaimsEnum;
use SimpleSAML\OpenID\Codebooks\HashAlgorithmsEnum;
use SimpleSAML\OpenID\Codebooks\SdJwtDisclosureType;
use SimpleSAML\OpenID\Exceptions\SdJwtException;
use SimpleSAML\OpenID\Helpers;
use stdClass;
use Throwable;

/**
 * @see \SimpleSAML\Test\OpenID\SdJwt\DisclosureTest
 */
class Disclosure implements JsonSerializable
{
    /**
     * @var non-empty-array<string|int>
     */
    public const FORBIDDEN_NAMES = [
        ClaimsEnum::_SdAlg->value,
        ClaimsEnum::_Sd->value,
        ClaimsEnum::DotDotDot->value,
    ];


    /**
     * @var non-empty-string|null
     */
    protected ?string $encoded = null;

    /**
     * Digests by the name of the hash algorithm.
     *
     * @var array<string,non-empty-string>
     */
    protected array $digests = [];


    /**
     * @param array<non-empty-string|int> $path Where the disclosed claim or array element is: a string for a member of
     * an object, also if it looks like a number, and an integer for an element of an array.
     * @param ?string $encoded The disclosure as it was received, if it was. JSON can be written in more than one way,
     * so encoding the salt, name and value again may give other bytes, which the digest in the signed token doesn't
     * match.
     * @see \SimpleSAML\OpenID\SdJwt\Factories\DisclosureFactory::fromEncoded()
     * @throws \SimpleSAML\OpenID\Exceptions\SdJwtException
     */
    public function __construct(
        protected readonly Helpers $helpers,
        protected readonly string $salt,
        protected readonly mixed $value,
        protected readonly ?string $name = null,
        protected readonly array $path = [],
        protected readonly HashAlgorithmsEnum $selectiveDisclosureAlgorithm = HashAlgorithmsEnum::SHA_256,
        ?string $encoded = null,
    ) {
        if ($this->name !== null && in_array($this->name, self::FORBIDDEN_NAMES, true)) {
            throw new SdJwtException('Disclosure name cannot be one of the forbidden names.');
        }

        // Where a received one belongs, its digest says.
        if ($this->name === null && $this->path === [] && $encoded === null) {
            throw new SdJwtException('Disclosure name and path cannot be both empty.');
        }

        if ($encoded !== null) {
            $this->encoded = $this->ensureEncodesThis($encoded);
        }
    }


    /**
     * Decode a disclosure into its salt, name (not for an array element) and value.
     *
     * @return list<mixed>
     * @throws \SimpleSAML\OpenID\Exceptions\SdJwtException
     */
    public static function decode(Helpers $helpers, string $encoded): array
    {
        // Checked here, since PHP's decoder skips white space.
        if (preg_match('/^[A-Za-z0-9_-]+$/D', $encoded) !== 1) {
            throw new SdJwtException('Disclosure is not base64url encoded.');
        }

        try {
            $json = $helpers->base64Url()->decode($encoded);
            $decoded = $helpers->json()->decode($json);
        } catch (Throwable $throwable) {
            throw new SdJwtException('Unable to decode disclosure.', (int)$throwable->getCode(), $throwable);
        }

        // An object with the names "0", "1" and "2" decodes to the same PHP array as a JSON array.
        if (!is_array($decoded) || !str_starts_with(ltrim($json, " \t\n\r"), '[')) {
            throw new SdJwtException('Disclosure is not a JSON array.');
        }

        return array_values($decoded);
    }


    /**
     * What is checked, the salt, name and value, has to be what is sent: either as decode() gives it, where an object
     * is a PHP array, or as JSON, where an object is one and the order of its members means nothing.
     *
     * @return non-empty-string
     * @throws \SimpleSAML\OpenID\Exceptions\SdJwtException
     */
    protected function ensureEncodesThis(string $encoded): string
    {
        $decoded = self::decode($this->helpers, $encoded);
        $isOfThis = $decoded === $this->jsonSerialize();
        $json = $this->helpers->json();

        try {
            // What was received is encoded once more as well, since PHP writes a number its own way: 1.0 as 1.
            // Compared both ways: arrays don't tell an object from an array, and objects don't have a name which starts
            // with a NUL as it is (Helpers\Json::decodeToObjects()), so two such names could be taken for one.
            $isOfThis = $isOfThis || ($this->isSameJson(
                $json->decodeToObjects($json->encode(
                    $json->decodeToObjects($this->helpers->base64Url()->decode($encoded)),
                )),
                $json->decodeToObjects($json->encode($this->jsonSerialize())),
            ) && $this->isSameJson(
                $json->decode($json->encode($decoded)),
                $json->decode($json->encode($this->jsonSerialize())),
            ));
        } catch (JsonException) {
            // This one can't be encoded.
        }

        if ($encoded === '' || !$isOfThis) {
            throw new SdJwtException('The encoded disclosure has another salt, name or value.');
        }

        return $encoded;
    }


    /**
     * @param mixed $one Decoded with objects as \stdClass or as arrays, as the other is.
     */
    protected function isSameJson(mixed $one, mixed $other): bool
    {
        if ($one instanceof stdClass && $other instanceof stdClass) {
            $one = get_object_vars($one);
            $other = get_object_vars($other);
        } elseif (!is_array($one) || !is_array($other)) {
            return $one === $other;
        }

        if (count($one) !== count($other)) {
            return false;
        }

        foreach ($one as $name => $value) {
            if (!array_key_exists($name, $other) || !$this->isSameJson($value, $other[$name])) {
                return false;
            }
        }

        return true;
    }


    public function getSalt(): string
    {
        return $this->salt;
    }


    public function getValue(): mixed
    {
        return $this->value;
    }


    public function getName(): ?string
    {
        return $this->name;
    }


    /**
     * @return list<non-empty-string|int>
     */
    public function getPath(): array
    {
        return array_values($this->path);
    }


    /**
     * @return array<mixed>
     */
    public function jsonSerialize(): array
    {
        if ($this->name === null) {
            return [$this->salt, $this->value];
        }

        return [$this->salt, $this->name, $this->value];
    }


    public function getType(): SdJwtDisclosureType
    {
        if ($this->name === null) {
            return SdJwtDisclosureType::ArrayElement;
        }

        return SdJwtDisclosureType::ObjectProperty;
    }


    /**
     * The disclosure as it is sent, and as its digest is computed over it: as received, if it was.
     *
     * @return non-empty-string
     */
    public function getEncoded(): string
    {
        return $this->encoded ??= $this->helpers->type()->ensureNonEmptyString(
            $this->helpers->base64Url()->encode(
                $this->helpers->json()->encode(
                    $this->jsonSerialize(),
                ),
            ),
        );
    }


    /**
     * @param ?\SimpleSAML\OpenID\Codebooks\HashAlgorithmsEnum $hashAlgorithm The algorithm of the token the digest is
     * for (its _sd_alg claim), which is one for all its disclosures. Without it, the one this disclosure was built
     * with.
     * @return non-empty-string
     * @throws \SimpleSAML\OpenID\Exceptions\OpenIdException
     */
    public function getDigest(?HashAlgorithmsEnum $hashAlgorithm = null): string
    {
        $hashAlgorithm ??= $this->selectiveDisclosureAlgorithm;

        return $this->digests[$hashAlgorithm->value] ??= $this->helpers->type()->ensureNonEmptyString(
            $this->helpers->base64Url()->encode(
                $this->helpers->hash()->for(
                    $hashAlgorithm->phpName(),
                    $this->getEncoded(),
                    true,
                ),
            ),
        );
    }


    /**
     * @param ?\SimpleSAML\OpenID\Codebooks\HashAlgorithmsEnum $hashAlgorithm As in getDigest().
     * @return non-empty-string|array{"...": non-empty-string}
     * @throws \SimpleSAML\OpenID\Exceptions\OpenIdException
     */
    public function getDigestRepresentation(?HashAlgorithmsEnum $hashAlgorithm = null): string|array
    {
        if ($this->getType() === SdJwtDisclosureType::ArrayElement) {
            return [
                ClaimsEnum::DotDotDot->value => $this->getDigest($hashAlgorithm),
            ];
        }

        return $this->getDigest($hashAlgorithm);
    }
}
