<?php

declare(strict_types=1);

namespace SimpleSAML\OpenID\Utils;

use stdClass;

/**
 * Compares decoded JSON values as JSON has them: a number is the same whether PHP reads it as an integer or as a float
 * (1 and 1.0), a string is never the same as a number, and the members of an object are in no order.
 *
 * @see \SimpleSAML\Test\OpenID\Utils\JsonValueTest
 */
final class JsonValue
{
    public static function isSame(mixed $value, mixed $other): bool
    {
        return self::canonicalize($value) === self::canonicalize($other);
    }


    /**
     * @param mixed[] $values
     */
    public static function isIn(mixed $value, array $values): bool
    {
        return self::containsAll($values, [$value]);
    }


    /**
     * @param mixed[] $values
     * @param mixed[] $others
     */
    public static function containsAll(array $values, array $others): bool
    {
        return array_diff_key(self::index($others), self::index($values)) === [];
    }


    /**
     * The values without the ones which are there before, in their order.
     *
     * @param mixed[] $values
     * @return list<mixed>
     */
    public static function unique(array $values): array
    {
        return array_values(self::index($values));
    }


    /**
     * The values which are among the others too, in their order.
     *
     * @param mixed[] $values
     * @param mixed[] $others
     * @return list<mixed>
     */
    public static function intersect(array $values, array $others): array
    {
        return array_values(array_intersect_key(self::index($values), self::index($others)));
    }


    /**
     * With what is the same under one key, lists are not compared value by value: parties the library does not trust
     * write them, and the time it takes would grow with the square of their length.
     *
     * @param mixed[] $values
     * @return array<string,mixed> The first of each value, by its canonical form.
     */
    private static function index(array $values): array
    {
        $index = [];

        foreach ($values as $value) {
            $canonicalForm = self::canonicalize($value);

            if (!array_key_exists($canonicalForm, $index)) {
                $index[$canonicalForm] = $value;
            }
        }

        return $index;
    }


    /**
     * A string which two values have in common only if they are the same. It starts with a letter for the type, so PHP
     * never takes it for an integer when it is the key of an array.
     */
    private static function canonicalize(mixed $value): string
    {
        $value = self::withoutFraction($value);

        return match (true) {
            is_string($value) => 's' . strlen($value) . ':' . $value,
            is_int($value) => 'i' . $value,
            is_float($value) => 'f' . bin2hex(pack('E', $value)),
            is_bool($value) => $value ? 'true' : 'false',
            is_null($value) => 'null',
            // An object can have the numbers of a list for names. In another order it is told from a list. In the same
            // order it is a list to everyone who gets the metadata as an array.
            is_array($value) && array_is_list($value) =>
            'l[' . implode(',', array_map(self::canonicalize(...), $value)) . ']',
            is_array($value) => 'm' . self::canonicalizeMembers($value),
            $value instanceof stdClass => 'm' . self::canonicalizeMembers(get_object_vars($value)),
            // Nothing JSON has.
            is_object($value) => 'x' . spl_object_id($value),
            default => 'x' . get_debug_type($value),
        };
    }


    /**
     * @param mixed[] $members
     */
    private static function canonicalizeMembers(array $members): string
    {
        ksort($members, SORT_STRING);
        $canonicalForms = [];

        foreach ($members as $name => $member) {
            $canonicalForms[] = strlen((string)$name) . ':' . $name . '=' . self::canonicalize($member);
        }

        return '{' . implode(',', $canonicalForms) . '}';
    }


    /**
     * The integer for a float which is one, such as 1 for 1.0. Not the other way around: a large integer would be
     * rounded, and be the same as another one.
     */
    private static function withoutFraction(mixed $value): mixed
    {
        // Both limits are a power of two, which a float has exactly, unlike the largest integer.
        return is_float($value) && floor($value) === $value &&
        $value >= (float)PHP_INT_MIN && $value < -(float)PHP_INT_MIN ?
        (int)$value :
        $value;
    }
}
