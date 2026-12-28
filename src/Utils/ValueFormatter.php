<?php

declare(strict_types=1);

namespace SimpleSAML\OpenID\Utils;

use SimpleSAML\OpenID\Exceptions\OpenIdException;
use Throwable;

/**
 * Writes a value into the message of an exception or a log entry. Many of the values this library refuses come from a
 * party it does not trust, so what they add to a message is one line of printable ASCII and of a bounded length,
 * whatever they hold. var_export() gives neither: it indents each level of a nested value, so the length grows with
 * the square of the depth.
 *
 * @see \SimpleSAML\Test\OpenID\Utils\ValueFormatterTest
 */
final class ValueFormatter
{
    public const MAX_LENGTH = 500;

    /**
     * How many levels of nested arrays are shown.
     */
    public const MAX_DEPTH = 32;


    /**
     * The value much as JSON has it, cut if it is longer than MAX_LENGTH. Of an object there is only its class, since
     * it can hold a key, and a float which JSON does not have is named: INF, -INF or NAN.
     */
    public static function format(mixed $value): string
    {
        $output = '';
        self::append($output, $value, 0);

        return strlen($output) > self::MAX_LENGTH ?
        substr($output, 0, self::MAX_LENGTH) . '...' :
        $output;
    }


    /**
     * The message of an exception, to put into another message. One of this library's own is that already. Any other,
     * of another package or of PHP, can repeat a value as it is, such as an algorithm which is not supported.
     */
    public static function formatMessage(Throwable $throwable): string
    {
        return $throwable instanceof OpenIdException ?
        $throwable->getMessage() :
        self::format($throwable->getMessage());
    }


    /**
     * Stops as soon as there is more than is going to be shown, so the size of the value does not matter, nor whether
     * an array holds itself. The value is only read, since the elements of an array can be references to what the
     * caller has.
     */
    private static function append(string &$output, mixed $value, int $depth): void
    {
        if (!is_array($value)) {
            $output .= self::formatScalar($value);

            return;
        }

        if ($depth >= self::MAX_DEPTH) {
            $output .= '[...]';

            return;
        }

        // No more of the elements than can be shown.
        $shown = array_slice($value, 0, self::MAX_LENGTH + 1, true);
        $isList = array_is_list($shown);
        $output .= $isList ? '[' : '{';
        $separator = '';

        foreach ($shown as $key => $item) {
            $output .= $separator . ($isList ? '' : self::formatString((string)$key) . ':');
            self::append($output, $item, $depth + 1);
            $separator = ',';

            if (strlen($output) > self::MAX_LENGTH) {
                return;
            }
        }

        $output .= $isList ? ']' : '}';
    }


    private static function formatScalar(mixed $value): string
    {
        return match (true) {
            is_string($value) => self::formatString($value),
            // As of PHP 8.5, a cast of NAN to a string is a warning.
            is_float($value) && is_nan($value) => 'NAN',
            is_float($value) && is_infinite($value) => (string)$value,
            is_null($value), is_scalar($value) => json_encode(
                $value,
                JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR,
            ),
            default => self::formatString(get_debug_type($value)),
        };
    }


    /**
     * No byte takes less than a character, so what is cut off here would not be shown in any case. There is nothing
     * left to throw for: the flag keeps json_last_error() as the caller has it.
     */
    private static function formatString(string $value): string
    {
        $json = json_encode(
            substr($value, 0, self::MAX_LENGTH),
            JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR,
        );

        // The one control character JSON has as it is.
        return str_replace("\x7F", '\u007f', $json);
    }
}
