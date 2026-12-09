<?php

declare(strict_types=1);

namespace Infinispan\Psr;

use DateInterval;
use DateTimeImmutable;
use DateTimeInterface;
use Psr\Cache\CacheItemInterface;

/**
 * A PSR-6 item of a CacheItemPool. Only the pool creates items: get them
 * with getItem() or getItems().
 */
final class CacheItem implements CacheItemInterface
{
    /** Unix time the item expires at, or null for the pool's default. */
    private ?float $expiry = null;

    /** @internal Created by CacheItemPool. */
    public function __construct(
        private readonly string $key,
        private mixed $value,
        private readonly bool $hit,
    ) {
    }

    public function getKey(): string
    {
        return $this->key;
    }

    public function get(): mixed
    {
        return $this->value;
    }

    public function isHit(): bool
    {
        return $this->hit;
    }

    public function set(mixed $value): static
    {
        $this->value = $value;

        return $this;
    }

    public function expiresAt(?DateTimeInterface $expiration): static
    {
        $this->expiry = $expiration === null ? null : (float) $expiration->format('U.u');

        return $this;
    }

    public function expiresAfter(int|DateInterval|null $time): static
    {
        if ($time === null) {
            $this->expiry = null;
        } elseif ($time instanceof DateInterval) {
            $this->expiry = (float) (new DateTimeImmutable())->add($time)->format('U.u');
        } else {
            $this->expiry = microtime(true) + $time;
        }

        return $this;
    }

    /** @internal Unix time the item expires at, or null for no expiry set. */
    public function expiry(): ?float
    {
        return $this->expiry;
    }
}
