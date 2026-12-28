<?php

declare(strict_types=1);

namespace SimpleSAML\OpenID\Decorators;

use DateInterval;
use Psr\SimpleCache\CacheInterface;

/**
 * @see \SimpleSAML\Test\OpenID\Decorators\CacheDecoratorTest
 */
class CacheDecorator
{
    public function __construct(public readonly CacheInterface $cache)
    {
    }


    /**
     * @throws \Psr\SimpleCache\InvalidArgumentException
     */
    public function get(mixed $default, string $keyElement, string ...$keyElements): mixed
    {
        return $this->cache->get(self::keyFor($keyElement, ...$keyElements), $default);
    }


    /**
     * @throws \Psr\SimpleCache\InvalidArgumentException
     */
    public function set(mixed $value, int|DateInterval $ttl, string $keyElement, string ...$keyElements): bool
    {
        return $this->cache->set(self::keyFor($keyElement, ...$keyElements), $value, $ttl);
    }


    /**
     * @throws \Psr\SimpleCache\InvalidArgumentException
     */
    public function has(string $keyElement, string ...$keyElements): bool
    {
        return $this->cache->has(self::keyFor($keyElement, ...$keyElements));
    }


    /**
     * @throws \Psr\SimpleCache\InvalidArgumentException
     */
    public function delete(string $keyElement, string ...$keyElements): bool
    {
        return $this->cache->delete(self::keyFor($keyElement, ...$keyElements));
    }


    /**
     * Each element goes in with its length, so that no two lists of elements have the same key: many of the elements
     * are identifiers and URIs which the parties this library does not trust choose. Releases up to 0.16 joined them
     * with a hyphen and used SHA-256, so with another hash function no key is one of an entry they left behind.
     */
    public static function keyFor(string $element, string ...$elements): string
    {
        return hash('sha512/256', implode('', array_map(
            static fn(string $element): string => strlen($element) . ':' . $element,
            [$element, ...$elements],
        )));
    }
}
