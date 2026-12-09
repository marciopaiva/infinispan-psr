<?php

declare(strict_types=1);

namespace Infinispan\Psr;

use Infinispan\Cache;
use SessionHandlerInterface;
use SessionUpdateTimestampHandlerInterface;

/**
 * PHP sessions in an Infinispan cache, for session_set_save_handler()
 * without a framework.
 *
 * Each session is one entry, keyed by its ID, that expires after the TTL;
 * the server removes expired sessions, so garbage collection has nothing
 * to do. It implements the timestamp interface, so session.lazy_write
 * only refreshes the expiry of a session whose data did not change, and
 * session.use_strict_mode rejects IDs the server does not know.
 */
class SessionHandler implements SessionHandlerInterface, SessionUpdateTimestampHandlerInterface
{
    /**
     * @param  int|null  $ttl  Seconds a session lives after its last write;
     *         session.gc_maxlifetime when null.
     * @param  string  $prefix  Prepended to every session ID, so
     *         applications can share one Infinispan cache.
     */
    public function __construct(
        private readonly Cache $cache,
        private readonly ?int $ttl = null,
        private readonly string $prefix = '',
    ) {
    }

    public function open(string $path, string $name): bool
    {
        return true;
    }

    public function close(): bool
    {
        return true;
    }

    public function read(string $id): string
    {
        return $this->cache->get($this->prefix.$id) ?? '';
    }

    public function write(string $id, string $data): bool
    {
        $this->cache->put($this->prefix.$id, $data, $this->seconds());

        return true;
    }

    public function destroy(string $id): bool
    {
        $this->cache->remove($this->prefix.$id);

        return true;
    }

    public function gc(int $max_lifetime): int
    {
        return 0;
    }

    public function validateId(string $id): bool
    {
        return $this->cache->containsKey($this->prefix.$id);
    }

    public function updateTimestamp(string $id, string $data): bool
    {
        return $this->write($id, $data);
    }

    private function seconds(): int
    {
        return max(1, $this->ttl ?? (int) ini_get('session.gc_maxlifetime'));
    }
}
