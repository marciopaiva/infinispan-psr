<?php

declare(strict_types=1);

namespace Infinispan\Psr;

/**
 * The key rules PSR-16 and PSR-6 share, and multi-key reads and writes
 * that keep any key's bytes. Infinispan itself accepts any string, but
 * both standards reserve some characters for future use and require
 * implementations to reject them, so a key that works here works with
 * any other implementation too. The Laravel package uses fetch() and
 * store() as well.
 */
final class Key
{
    public const RESERVED = '{}()/\\@:';

    /** The key as stored: the prefix and the validated key. */
    public static function stored(mixed $key, string $prefix): string
    {
        if (! is_string($key)) {
            throw new InvalidArgumentException('a cache key must be a string, got '.get_debug_type($key));
        }
        if ($key === '' || strpbrk($key, self::RESERVED) !== false) {
            throw new InvalidArgumentException(sprintf(
                'cache key "%s" is empty or holds one of the reserved characters %s',
                $key,
                self::RESERVED,
            ));
        }

        return $prefix.$key;
    }

    /**
     * The values of several stored keys, each to its value or null.
     *
     * The extension's getMultiple() answers with the keys as PHP array
     * keys and refuses a key that is not valid UTF-8, while PSR keys may
     * hold any bytes, so those keys are fetched one by one.
     *
     * @param  list<string>  $keys  Stored keys.
     * @return array<string, ?string>
     */
    public static function fetch(\Infinispan\Cache $cache, array $keys): array
    {
        $found = [];
        $batch = [];
        foreach ($keys as $key) {
            if (self::utf8($key)) {
                $batch[] = $key;
            } else {
                $found[$key] = $cache->get($key);
            }
        }
        if ($batch !== []) {
            $found += $cache->getMultiple($batch);
        }

        return $found;
    }

    /**
     * Stores several values with one lifespan.
     *
     * The extension's putMultiple() in 0.6.0 and earlier replaces the
     * bytes of a key that is not valid UTF-8 and stores the value under
     * another key, so those keys are written one by one.
     *
     * @param  array<string, string>  $values  Stored keys to values.
     */
    public static function store(\Infinispan\Cache $cache, array $values, int $seconds): void
    {
        $batch = [];
        foreach ($values as $key => $value) {
            $key = (string) $key;
            if (self::utf8($key)) {
                $batch[$key] = $value;
            } else {
                $cache->put($key, $value, $seconds);
            }
        }
        if ($batch !== []) {
            $cache->putMultiple($batch, $seconds);
        }
    }

    private static function utf8(string $key): bool
    {
        return preg_match('//u', $key) === 1;
    }

    private function __construct()
    {
    }
}
