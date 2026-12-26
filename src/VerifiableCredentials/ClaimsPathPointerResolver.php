<?php

declare(strict_types=1);

namespace SimpleSAML\OpenID\VerifiableCredentials;

use SimpleSAML\OpenID\Cbor\Values\ArrayValue;
use SimpleSAML\OpenID\Cbor\Values\CborValueInterface;
use SimpleSAML\OpenID\Cbor\Values\MapValue;
use SimpleSAML\OpenID\Exceptions\ClaimsPathPointerException;
use SimpleSAML\OpenID\Helpers;
use stdClass;

/**
 * @see https://openid.net/specs/openid-4-verifiable-credential-issuance-1_0.html#claims_path_pointer
 * @see \SimpleSAML\Test\OpenID\VerifiableCredentials\ClaimsPathPointerResolverTest
 */
class ClaimsPathPointerResolver
{
    public function __construct(
        protected readonly Helpers $helpers,
    ) {
    }


    /**
     * The values a claims path pointer selects in a credential in a JSON based format.
     *
     * An object is a \stdClass, or a PHP array which isn't a list. So an object which has no members, or has only the
     * members "0", "1" and so on, is told from an array only as a \stdClass.
     *
     * @see https://openid.net/specs/openid-4-verifiable-credential-issuance-1_0.html#name-processing
     *
     * @param mixed[]|\stdClass $data
     * @param non-empty-array<mixed> $path
     * @return mixed[]
     * @throws \SimpleSAML\OpenID\Exceptions\ClaimsPathPointerException
     */
    public function forJsonBased(array|stdClass $data, array $path): array
    {
        return array_column($this->selectInJsonBased($data, $path), 'value');
    }


    /**
     * The same, but where the selected values are, which tells equal ones apart. A location is the way from the root of
     * the credential, with a string for a member of an object, also if it looks like a number, and an integer for an
     * element of an array.
     *
     * @param mixed[]|\stdClass $data As in forJsonBased().
     * @param non-empty-array<mixed> $path
     * @return non-empty-list<list<string|int>>
     * @throws \SimpleSAML\OpenID\Exceptions\ClaimsPathPointerException
     */
    public function locationsForJsonBased(array|stdClass $data, array $path): array
    {
        return array_map(
            static fn(array $selected): array => $selected['location'],
            $this->selectInJsonBased($data, $path),
        );
    }


    /**
     * @param mixed[]|\stdClass $data
     * @param non-empty-array<mixed> $path
     * @return non-empty-list<array{location: list<string|int>, value: mixed}>
     * @throws \SimpleSAML\OpenID\Exceptions\ClaimsPathPointerException
     */
    protected function selectInJsonBased(array|stdClass $data, array $path): array
    {
        // Start with the root element as the only “selected” element
        $selected = [['location' => [], 'value' => $data]];

        foreach ($path as $pathComponent) {
            $nextSelected = [];

            // Process each currently selected element
            foreach ($selected as ['location' => $location, 'value' => $value]) {
                if (is_string($pathComponent)) {
                    // String -> object key
                    $members = $this->membersOf($value) ??
                    throw new ClaimsPathPointerException('Expected object for string path component.');

                    if (array_key_exists($pathComponent, $members)) {
                        $nextSelected[] = [
                            'location' => [...$location, $pathComponent],
                            'value' => $members[$pathComponent],
                        ];
                    }

                    // else: drop this element
                } elseif (is_null($pathComponent)) {
                    // Null -> all elements of an array
                    $elements = $this->elementsOf($value) ??
                    throw new ClaimsPathPointerException('Expected array for null path component.');

                    foreach ($elements as $index => $element) {
                        $nextSelected[] = ['location' => [...$location, $index], 'value' => $element];
                    }
                } elseif (is_int($pathComponent) && $pathComponent >= 0) {
                    // Integer → array index
                    $elements = $this->elementsOf($value) ??
                    throw new ClaimsPathPointerException('Expected array for integer path component.');

                    if (array_key_exists($pathComponent, $elements)) {
                        $nextSelected[] = [
                            'location' => [...$location, $pathComponent],
                            'value' => $elements[$pathComponent],
                        ];
                    }

                    // else: drop this element
                } else {
                    throw new ClaimsPathPointerException(
                        'Path component must be string, null, or non-negative integer.',
                    );
                }
            }

            // If nothing remains, error out
            if ($nextSelected === []) {
                throw new ClaimsPathPointerException('No elements selected at path component');
            }

            $selected = $nextSelected;
        }

        // The final result is the set of selected JSON elements.
        return $selected;
    }


    /**
     * The values a claims path pointer selects in a credential in the ISO mdoc format.
     *
     * @see https://openid.net/specs/openid-4-verifiable-credential-issuance-1_0.html#name-semantics-for-iso-mdoc-base
     *
     * @param \SimpleSAML\OpenID\Cbor\Values\MapValue $dataElements The data elements of the credential: a map from
     * the namespaces to maps from element identifiers to values, as Mdoc\IssuerSigned::getDataElements() gives them.
     * @param mixed[] $path
     * @return non-empty-list<\SimpleSAML\OpenID\Cbor\Values\CborValueInterface>
     * @throws \SimpleSAML\OpenID\Exceptions\ClaimsPathPointerException
     */
    public function forMdoc(MapValue $dataElements, array $path): array
    {
        return array_map(
            static fn(array $selected): CborValueInterface => $selected['value'],
            $this->selectInMdoc($dataElements, $path),
        );
    }


    /**
     * The same, but where the selected values are. A location is the namespace, the element identifier, and the way
     * from its value: a string or an integer for a key of a map, and an integer for an element of an array. What is
     * there tells the two integers apart.
     *
     * @param \SimpleSAML\OpenID\Cbor\Values\MapValue $dataElements As in forMdoc().
     * @param mixed[] $path
     * @return non-empty-list<non-empty-list<string|int>>
     * @throws \SimpleSAML\OpenID\Exceptions\ClaimsPathPointerException
     */
    public function locationsForMdoc(MapValue $dataElements, array $path): array
    {
        return array_map(
            static fn(array $selected): array => $selected['location'],
            $this->selectInMdoc($dataElements, $path),
        );
    }


    /**
     * Enforces that a path is one that could select something in some credential in the ISO mdoc format: a namespace
     * and an element identifier, neither of them empty, and after them only strings, integers and nulls. A negative
     * integer can be the key of a map, unlike in a JSON based credential. Each string has to be UTF-8.
     *
     * @param mixed[] $path
     * @return list<string|int|null> The path.
     * @throws \SimpleSAML\OpenID\Exceptions\ClaimsPathPointerException
     */
    public function enforcePathForMdoc(array $path): array
    {
        $nameSpace = $path[0] ?? null;
        $elementIdentifier = $path[1] ?? null;

        if (
            !array_is_list($path) ||
            !is_string($nameSpace) || $nameSpace === '' ||
            !is_string($elementIdentifier) || $elementIdentifier === ''
        ) {
            throw new ClaimsPathPointerException(
                'A path into an mdoc has to start with a namespace and a data element identifier.',
            );
        }

        $components = [];

        foreach ($path as $pathComponent) {
            if (!is_string($pathComponent) && !is_int($pathComponent) && !is_null($pathComponent)) {
                throw new ClaimsPathPointerException('Path component must be string, integer, or null.');
            }

            if (is_string($pathComponent) && !mb_check_encoding($pathComponent, 'UTF-8')) {
                throw new ClaimsPathPointerException('A string path component is not UTF-8.');
            }

            $components[] = $pathComponent;
        }

        return $components;
    }


    /**
     * @param mixed[] $path
     * @return non-empty-list<array{
     *   location: non-empty-list<string|int>,
     *   value: \SimpleSAML\OpenID\Cbor\Values\CborValueInterface
     * }>
     * @throws \SimpleSAML\OpenID\Exceptions\ClaimsPathPointerException
     */
    protected function selectInMdoc(MapValue $dataElements, array $path): array
    {
        $path = $this->enforcePathForMdoc($path);
        $nameSpace = (string)array_shift($path);
        $elementIdentifier = (string)array_shift($path);
        $elements = $dataElements->get($nameSpace);
        $element = $elements instanceof MapValue ? $elements->get($elementIdentifier) : null;

        if (is_null($element)) {
            throw new ClaimsPathPointerException('The mdoc does not have the data element.');
        }

        $selected = [['location' => [$nameSpace, $elementIdentifier], 'value' => $element]];

        foreach ($path as $pathComponent) {
            $types = array_map(static fn(array $current): string => $current['value']::class, $selected);
            $nextSelected = [];

            // An integer is an index in an array and a key in a map, and nothing for some of each. Anything else fits
            // only one of the two anyway.
            if (count(array_unique($types)) > 1) {
                throw new ClaimsPathPointerException('The path component does not fit all of what is selected.');
            }

            foreach ($selected as ['location' => $location, 'value' => $value]) {
                $nextValues = match (true) {
                    $value instanceof ArrayValue && is_null($pathComponent) => $value->getValues(),
                    $value instanceof ArrayValue && is_int($pathComponent) && $pathComponent >= 0 =>
                    [$value->get($pathComponent)],
                    $value instanceof MapValue && !is_null($pathComponent) => [$value->get($pathComponent)],
                    default => throw new ClaimsPathPointerException(
                        'The path component does not fit what is selected.',
                    ),
                };

                // What does not have the index or the key is dropped.
                foreach (array_filter($nextValues) as $index => $nextValue) {
                    $nextSelected[] = ['location' => [...$location, $pathComponent ?? $index], 'value' => $nextValue];
                }
            }

            if ($nextSelected === []) {
                throw new ClaimsPathPointerException('No elements selected at path component');
            }

            $selected = $nextSelected;
        }

        return $selected;
    }


    /**
     * @return ?mixed[] Null if the value isn't an object.
     */
    protected function membersOf(mixed $value): ?array
    {
        if ($value instanceof stdClass) {
            return get_object_vars($value);
        }

        return is_array($value) && $this->helpers->arr()->isAssociative($value) ? $value : null;
    }


    /**
     * @return ?mixed[] Null if the value isn't an array.
     */
    protected function elementsOf(mixed $value): ?array
    {
        return is_array($value) && !$this->helpers->arr()->isAssociative($value) ? $value : null;
    }
}
