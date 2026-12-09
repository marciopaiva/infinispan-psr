<?php

declare(strict_types=1);

namespace Infinispan\Psr;

use Infinispan\Cache;
use Psr\Cache\CacheItemInterface;
use Psr\Cache\CacheItemPoolInterface;

/**
 * A PSR-6 cache pool on an Infinispan cache, for libraries that take a
 * pool, such as Doctrine's result and second-level caches.
 *
 * Values are serialized the same way as SimpleCache, so the two can share
 * an Infinispan cache and a prefix. Deferred items are written by
 * commit(), and by the destructor if commit() was not called. Connection
 * and server failures throw the extension's exceptions, which are not
 * PSR-6 exceptions.
 */
class CacheItemPool implements CacheItemPoolInterface
{
    /** @var array<string, CacheItem> Deferred items, by key. */
    private array $deferred = [];

    /**
     * @param  string  $prefix  Prepended to every key, so applications can
     *         share one Infinispan cache. clear() still clears all of it.
     * @param  array<int, class-string>|bool  $allowedClasses  The classes
     *         a cached object may be; true allows any class.
     * @param  int  $defaultLifetime  Seconds an item lives when it has no
     *         expiry of its own; 0 uses the Infinispan cache's default.
     */
    public function __construct(
        private readonly Cache $cache,
        private readonly string $prefix = '',
        private readonly array|bool $allowedClasses = true,
        private readonly int $defaultLifetime = 0,
    ) {
    }

    public function getItem(string $key): CacheItem
    {
        $stored = Key::stored($key, $this->prefix);
        if (isset($this->deferred[$key]) && ! $this->expired($this->deferred[$key])) {
            return new CacheItem($key, $this->deferred[$key]->get(), true);
        }

        return $this->item($key, $this->cache->get($stored));
    }

    /**
     * @param  array<string>  $keys
     * @return iterable<string, CacheItem>
     */
    public function getItems(array $keys = []): iterable
    {
        $keys = array_values($keys);
        $stored = array_map(fn (mixed $key): string => Key::stored($key, $this->prefix), $keys);
        $found = Key::fetch($this->cache, $stored);

        $items = [];
        foreach ($keys as $i => $key) {
            $items[$key] = isset($this->deferred[$key]) && ! $this->expired($this->deferred[$key])
                ? new CacheItem($key, $this->deferred[$key]->get(), true)
                : $this->item($key, $found[$stored[$i]] ?? null);
        }

        return $items;
    }

    public function hasItem(string $key): bool
    {
        $stored = Key::stored($key, $this->prefix);
        if (isset($this->deferred[$key]) && ! $this->expired($this->deferred[$key])) {
            return true;
        }

        return $this->cache->containsKey($stored);
    }

    /** Removes every entry of the Infinispan cache, whatever its prefix. */
    public function clear(): bool
    {
        $this->deferred = [];
        $this->cache->clear();

        return true;
    }

    public function deleteItem(string $key): bool
    {
        return $this->deleteItems([$key]);
    }

    /** @param  array<string>  $keys */
    public function deleteItems(array $keys): bool
    {
        $stored = array_map(fn (mixed $key): string => Key::stored($key, $this->prefix), array_values($keys));
        foreach ($keys as $key) {
            unset($this->deferred[$key]);
        }
        foreach ($stored as $key) {
            $this->cache->remove($key);
        }

        return true;
    }

    public function save(CacheItemInterface $item): bool
    {
        $item = $this->own($item);
        unset($this->deferred[$item->getKey()]);
        $this->write([$item]);

        return true;
    }

    public function saveDeferred(CacheItemInterface $item): bool
    {
        $item = $this->own($item);
        $this->deferred[$item->getKey()] = clone $item;

        return true;
    }

    public function commit(): bool
    {
        $items = $this->deferred;
        $this->deferred = [];
        $this->write(array_values($items));

        return true;
    }

    /**
     * Writes the deferred items. A failure here is lost rather than
     * thrown, since an exception from a destructor at shutdown is fatal;
     * the items then read as misses.
     */
    public function __destruct()
    {
        if ($this->deferred === []) {
            return;
        }
        try {
            $this->commit();
        } catch (\Throwable) {
        }
    }

    private function item(string $key, ?string $stored): CacheItem
    {
        if ($stored === null) {
            return new CacheItem($key, null, false);
        }
        // A value this class did not write, such as a raw string another
        // client stored, is a miss. A stored null is a hit, so the check
        // is on the raw text, not the result.
        if ($stored === serialize(null)) {
            return new CacheItem($key, null, true);
        }
        $value = ValueCodec::unserialize($stored, $this->allowedClasses);

        return new CacheItem($key, $value, $value !== null);
    }

    /**
     * Writes items, one putMultiple per lifetime, and removes those that
     * have already expired.
     *
     * @param  list<CacheItem>  $items
     */
    private function write(array $items): void
    {
        $byLifetime = [];
        foreach ($items as $item) {
            $key = $this->prefix.$item->getKey();
            $seconds = $this->seconds($item);
            if ($seconds !== null && $seconds <= 0) {
                $this->cache->remove($key);
                continue;
            }
            $byLifetime[$seconds ?? 0][$key] = serialize($item->get());
        }
        foreach ($byLifetime as $seconds => $values) {
            Key::store($this->cache, $values, $seconds);
        }
    }

    /** Whole seconds the item has left, rounded up, or null for the default. */
    private function seconds(CacheItem $item): ?int
    {
        $expiry = $item->expiry();
        if ($expiry === null) {
            return $this->defaultLifetime > 0 ? $this->defaultLifetime : null;
        }

        return (int) ceil($expiry - microtime(true));
    }

    private function expired(CacheItem $item): bool
    {
        $expiry = $item->expiry();

        return $expiry !== null && $expiry <= microtime(true);
    }

    private function own(CacheItemInterface $item): CacheItem
    {
        if (! $item instanceof CacheItem) {
            throw new InvalidArgumentException(sprintf(
                'the pool can only save items it created, not a %s',
                get_debug_type($item),
            ));
        }

        return $item;
    }
}
