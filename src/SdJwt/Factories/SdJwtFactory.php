<?php

declare(strict_types=1);

namespace SimpleSAML\OpenID\SdJwt\Factories;

use SimpleSAML\OpenID\Algorithms\SignatureAlgorithmEnum;
use SimpleSAML\OpenID\Codebooks\ClaimsEnum;
use SimpleSAML\OpenID\Codebooks\HashAlgorithmsEnum;
use SimpleSAML\OpenID\Codebooks\JwtTypesEnum;
use SimpleSAML\OpenID\Codebooks\SdJwtDisclosureType;
use SimpleSAML\OpenID\Decorators\DateIntervalDecorator;
use SimpleSAML\OpenID\Exceptions\SdJwtException;
use SimpleSAML\OpenID\Factories\ClaimFactory;
use SimpleSAML\OpenID\Helpers;
use SimpleSAML\OpenID\Jwk\JwkDecorator;
use SimpleSAML\OpenID\Jwks\Factories\JwksDecoratorFactory;
use SimpleSAML\OpenID\Jws\Factories\ParsedJwsFactory;
use SimpleSAML\OpenID\Jws\JwsDecoratorBuilder;
use SimpleSAML\OpenID\Jws\JwsVerifierDecorator;
use SimpleSAML\OpenID\SdJwt\Disclosure;
use SimpleSAML\OpenID\SdJwt\DisclosureBag;
use SimpleSAML\OpenID\SdJwt\KbJwt;
use SimpleSAML\OpenID\SdJwt\SdJwt;
use SimpleSAML\OpenID\Serializers\JwsSerializerManagerDecorator;
use stdClass;

/**
 * @see \SimpleSAML\Test\OpenID\SdJwt\Factories\SdJwtFactoryTest
 */
class SdJwtFactory extends ParsedJwsFactory
{
    public function __construct(
        JwsDecoratorBuilder $jwsDecoratorBuilder,
        JwsVerifierDecorator $jwsVerifierDecorator,
        JwksDecoratorFactory $jwksDecoratorFactory,
        JwsSerializerManagerDecorator $jwsSerializerManagerDecorator,
        DateIntervalDecorator $timestampValidationLeeway,
        Helpers $helpers,
        ClaimFactory $claimFactory,
        protected readonly DisclosureFactory $disclosureFactory,
    ) {
        parent::__construct(
            $jwsDecoratorBuilder,
            $jwsVerifierDecorator,
            $jwksDecoratorFactory,
            $jwsSerializerManagerDecorator,
            $timestampValidationLeeway,
            $helpers,
            $claimFactory,
        );
    }


    /**
     * @param array<non-empty-string,mixed> $payload
     * @param array<non-empty-string,mixed> $header
     * @throws \SimpleSAML\OpenID\Exceptions\JwsException
     * @throws \SimpleSAML\OpenID\Exceptions\OpenIdException
     */
    public function fromData(
        JwkDecorator $signingKey,
        SignatureAlgorithmEnum $signatureAlgorithm,
        array $payload,
        array $header,
        ?DisclosureBag $disclosureBag = null,
        ?KbJwt $kbJwt = null,
        JwtTypesEnum $jwtTypesEnum = JwtTypesEnum::ExampleSdJwt,
        HashAlgorithmsEnum $hashAlgorithmsEnum = HashAlgorithmsEnum::SHA_256,
    ): SdJwt {
        $header[ClaimsEnum::Typ->value] = $jwtTypesEnum->value;

        if ($disclosureBag instanceof DisclosureBag) {
            $payload = $this->updatePayloadWithDisclosures($payload, $disclosureBag, $hashAlgorithmsEnum);
        }

        /** @var array<non-empty-string,mixed> $payload */

        return new SdJwt(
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
            $disclosureBag,
            $kbJwt,
        );
    }


    /**
     * @param array<non-empty-string,mixed> $payload
     * @return array<non-empty-string,mixed>
     * @throws \SimpleSAML\OpenID\Exceptions\SdJwtException
     * @throws \SimpleSAML\OpenID\Exceptions\OpenIdException
     */
    public function updatePayloadWithDisclosures(
        array $payload,
        DisclosureBag $disclosureBag,
        HashAlgorithmsEnum $hashAlgorithmsEnum,
        int $minDecoys = 1,
        int $maxDecoys = 5,
    ): array {
        $disclosures = $disclosureBag->all();

        if ($disclosures === []) {
            return $payload;
        }

        $hashAlgorithmName = $hashAlgorithmsEnum->ianaName();

        // The digests the payload may have already are of the algorithm it names.
        if (
            array_key_exists(ClaimsEnum::_SdAlg->value, $payload) &&
            $payload[ClaimsEnum::_SdAlg->value] !== $hashAlgorithmName
        ) {
            throw new SdJwtException('The payload names another hash algorithm for its digests, in "_sd_alg".');
        }

        // Before any digest is written, since those of array elements, and decoys, are elements too.
        foreach ($disclosures as $disclosure) {
            $path = $disclosure->getPath();

            // The payload itself is an object, which has no elements.
            if ($disclosure->getType() === SdJwtDisclosureType::ArrayElement && $path === []) {
                // A received one may have none (Disclosure).
                throw new SdJwtException('The disclosure of an array element needs the path of its array.');
            }

            if (is_int($path[0] ?? null)) {
                throw new SdJwtException('The path of a disclosure starts with an array element, not with a claim.');
            }

            // The algorithm is a string, and a nested one is not allowed (RFC 9901, section 4.1.1).
            if (array_intersect($path, Disclosure::FORBIDDEN_NAMES) !== []) {
                throw new SdJwtException(
                    'The path of a disclosure leads into "_sd", "_sd_alg" or "...", which only SD-JWT itself writes.',
                );
            }

            $this->ensureElementsOnPath(
                $payload,
                $disclosure->getType() === SdJwtDisclosureType::ObjectProperty ?
                [...$path, ClaimsEnum::_Sd->value] :
                $path,
            );
        }

        $this->ensurePathsAgree($disclosures);
        $this->ensureClaimsAreNotThere($payload, $disclosures);

        $payload[ClaimsEnum::_SdAlg->value] = $hashAlgorithmName;

        $disclosurePaths = [];

        $usedDecoys = 0;

        foreach ($disclosures as $disclosure) {
            $disclosurePath = $disclosure->getPath();

            $disclosureType = $disclosure->getType();

            if ($disclosureType === SdJwtDisclosureType::ObjectProperty) {
                $disclosurePath = [...$disclosure->getPath(), ClaimsEnum::_Sd->value];
            }

            if (!in_array($disclosurePath, $disclosurePaths, true)) {
                $disclosurePaths[] = $disclosurePath;
                $payload = $this->withArraysOnPath($payload, $disclosurePath);
            }

            // With the algorithm the token names, whichever the disclosure was built with.
            $digest = $disclosure->getDigestRepresentation($hashAlgorithmsEnum);
            $digests = $this->helpers->arr()->getNestedValue($payload, ...$disclosurePath);

            // That of an element is in an object, which the payload may have as one.
            $digests = array_map(
                static fn(mixed $present): mixed => $present instanceof stdClass ? get_object_vars($present) : $present,
                is_array($digests) ? $digests : [],
            );

            // A verifier refuses a token which has a digest twice (RFC 9901, section 7.1).
            if (in_array($digest, $digests, true)) {
                throw new SdJwtException('The payload has the digest of a disclosure already.');
            }

            $this->helpers->arr()->addNestedValue($payload, $digest, ...$disclosurePath);

            // Ensure minimum and maximum number of decoys, otherwise add them
            // randomly.
            if (
                ($usedDecoys < $minDecoys && $usedDecoys <= $maxDecoys) ||
                random_int(0, 1) !== 0
            ) {
                $disclosurePathReference =& $this->helpers->arr()->getNestedValueReference(
                    $payload,
                    ...$disclosurePath,
                );

                if (is_array($disclosurePathReference)) {
                    $disclosureDecoy = $this->disclosureFactory->buildDecoy(
                        $disclosureType,
                        $disclosurePath,
                        $hashAlgorithmsEnum,
                        $disclosureBag->salts(),
                    );

                    // Make sure that we never add duplicates.
                    if (!in_array($disclosureDecoy->getDigestRepresentation(), $disclosurePathReference, true)) {
                        $disclosurePathReference[] = $disclosureDecoy->getDigestRepresentation();
                    }

                    if ($disclosureType === SdJwtDisclosureType::ObjectProperty) {
                        shuffle($disclosurePathReference);
                    }
                }
            }
        }

        foreach ($disclosurePaths as $disclosurePath) {
            $payload = $this->withObjectsOnPath($payload, $disclosurePath);
        }

        /** @var array<non-empty-string, mixed> $payload */

        return $payload;
    }


    /**
     * An integer in a path is the index of an array element, which the payload has to have: one can't be made there
     * without those before it. One which is a digest stands for another disclosure, which would have to hold this one.
     * A string is the name of a member, so what it is looked for in has to be an object, as the payload is. The path
     * leads to the array which the digest is written into, and which is made if there is nothing yet. A null is not
     * nothing: the payload states it, and a digest can't be written into it.
     *
     * @param list<non-empty-string|int> $path Of what the digest is written into.
     * @throws \SimpleSAML\OpenID\Exceptions\SdJwtException
     */
    protected function ensureElementsOnPath(mixed $value, array $path): void
    {
        foreach ($path as $index => $component) {
            if (
                is_int($component) &&
                (!is_array($value) || !array_is_list($value) || !array_key_exists($component, $value) ||
                $this->isDigestOfElement($value[$component]))
            ) {
                throw new SdJwtException(sprintf(
                    'The path of a disclosure has the array element %d, which the payload does not have.',
                    $component,
                ));
            }

            if ($index > 0 && is_string($component) && $value !== null && !$this->canBeObject($value)) {
                throw new SdJwtException(sprintf(
                    'The path of a disclosure leads over "%s", which is not an object in the payload.',
                    implode('.', array_slice($path, 0, $index)),
                ));
            }

            $members = $value instanceof stdClass ? get_object_vars($value) : $value;
            $isPresent = is_array($members) && array_key_exists($component, $members);
            $value = $isPresent ? $members[$component] : null;

            if ($isPresent && $value === null) {
                throw new SdJwtException(sprintf(
                    'The path of a disclosure leads to a null in the payload, at "%s".',
                    implode('.', array_slice($path, 0, $index + 1)),
                ));
            }
        }

        if ($value !== null && (!is_array($value) || !array_is_list($value))) {
            throw new SdJwtException(sprintf(
                'The path to the digest of a disclosure, "%s", does not lead to an array.',
                implode('.', $path),
            ));
        }
    }


    /**
     * What the payload does not have yet is made as the paths say, so they have to say the same: that something is an
     * array, for its elements or an integer after it, or that it is an object.
     *
     * @param \SimpleSAML\OpenID\SdJwt\Disclosure[] $disclosures
     * @throws \SimpleSAML\OpenID\Exceptions\SdJwtException
     */
    protected function ensurePathsAgree(array $disclosures): void
    {
        $areArrays = [];

        foreach ($disclosures as $disclosure) {
            $path = $disclosure->getPath();
            // What each part of the path is followed by. The last one gets the digest.
            $components = [
                ...$path,
                $disclosure->getType() === SdJwtDisclosureType::ArrayElement ? 0 : ClaimsEnum::_Sd->value,
            ];

            foreach ($components as $length => $component) {
                $container = array_slice($path, 0, $length);
                // Tells the integer 0 from the string "0", and takes a string of any bytes.
                $key = serialize($container);
                $areArrays[$key] ??= is_int($component);

                if ($areArrays[$key] !== is_int($component)) {
                    throw new SdJwtException(sprintf(
                        'The paths of the disclosures have "%s" both as an array and as an object.',
                        implode('.', $container),
                    ));
                }
            }
        }
    }


    /**
     * A verifier refuses a token which has a claim next to the digest of a disclosure of it (RFC 9901, section 7.1). So
     * the payload can't have the claim, and nor can the path of another disclosure, which would put it there for the
     * digest of that one. A token with two disclosures of one claim could be verified with one of them only.
     *
     * @param array<array-key,mixed> $payload
     * @param \SimpleSAML\OpenID\SdJwt\Disclosure[] $disclosures
     * @throws \SimpleSAML\OpenID\Exceptions\SdJwtException
     */
    protected function ensureClaimsAreNotThere(array $payload, array $disclosures): void
    {
        $places = [];

        foreach ($disclosures as $disclosure) {
            $path = $disclosure->getPath();

            foreach (array_keys($path) as $index) {
                $places[serialize(array_slice($path, 0, $index + 1))] = true;
            }
        }

        foreach ($disclosures as $disclosure) {
            $name = $disclosure->getName();

            if ($name === null) {
                continue;
            }

            $place = [...$disclosure->getPath(), $name];
            $key = serialize($place);

            if (array_key_exists($key, $places) || $this->isInPayload($payload, $place)) {
                throw new SdJwtException(sprintf(
                    'The claim "%s" of a disclosure is there already, by the payload or by another disclosure.',
                    implode('.', $place),
                ));
            }

            $places[$key] = true;
        }
    }


    /**
     * @param non-empty-list<string|int> $place
     */
    protected function isInPayload(mixed $value, array $place): bool
    {
        foreach ($place as $component) {
            $members = $value instanceof stdClass ? get_object_vars($value) : $value;

            if (!is_array($members) || !array_key_exists($component, $members)) {
                return false;
            }

            $value = $members[$component];
        }

        return true;
    }


    /**
     * A PHP list can be an object whose members are named like indexes, but not if it has the digest of an element.
     */
    protected function canBeObject(mixed $value): bool
    {
        if (!is_array($value)) {
            return $value instanceof stdClass;
        }

        return !array_is_list($value) || array_filter($value, $this->isDigestOfElement(...)) === [];
    }


    protected function isDigestOfElement(mixed $element): bool
    {
        $members = $element instanceof stdClass ? get_object_vars($element) : $element;

        return is_array($members) && array_keys($members) === [ClaimsEnum::DotDotDot->value];
    }


    /**
     * The objects on the path as arrays, which a digest can be written into. Each array is a copy without references,
     * so that nothing else the caller has, in the payload or outside it, is written into.
     *
     * @param array<non-empty-string|int> $path
     * @return ($value is array ? mixed[] : mixed)
     */
    protected function withArraysOnPath(mixed $value, array $path): mixed
    {
        $members = $value instanceof stdClass ? get_object_vars($value) : $value;

        if (!is_array($members)) {
            return $value;
        }

        $copy = [];

        foreach ($members as $name => $member) {
            $copy[$name] = $member;
        }

        $component = array_shift($path);

        if ($component !== null && array_key_exists($component, $copy)) {
            $copy[$component] = $this->withArraysOnPath($copy[$component], $path);
        }

        return $copy;
    }


    /**
     * PHP encodes an array whose keys are 0, 1 and so on as a JSON array, also when they are names of members ("0"),
     * which a string in the path says they are. Such an array on the path becomes an object. Any other is left alone:
     * it encodes as an object, and PHP leaves a name which starts with a NUL out of an object it encodes, but not out
     * of an array.
     *
     * @param array<non-empty-string|int> $path
     */
    protected function withObjectsOnPath(mixed $value, array $path): mixed
    {
        $component = array_shift($path);

        // Made by this method, for another path.
        if ($component !== null && $value instanceof stdClass) {
            $value->{$component} = $this->withObjectsOnPath($value->{$component}, $path);

            return $value;
        }

        if ($component === null || !is_array($value)) {
            return $value;
        }

        $value[$component] = $this->withObjectsOnPath($value[$component], $path);

        return is_string($component) && array_is_list($value) ? (object)$value : $value;
    }
}
