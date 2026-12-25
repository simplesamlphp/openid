<?php

declare(strict_types=1);

namespace SimpleSAML\OpenID\VerifiableCredentials;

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
