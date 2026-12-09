<?php

declare(strict_types=1);

namespace Infinispan\Psr\Tests\Unit;

use DateInterval;
use DateTimeImmutable;
use Infinispan\Psr\CacheItem;
use PHPUnit\Framework\TestCase;

final class CacheItemTest extends TestCase
{
    public function test_a_new_item_holds_its_key_value_and_hit(): void
    {
        $item = new CacheItem('k', 'v', true);
        $this->assertSame('k', $item->getKey());
        $this->assertSame('v', $item->get());
        $this->assertTrue($item->isHit());
        $this->assertNull($item->expiry());

        $this->assertSame($item, $item->set('w'));
        $this->assertSame('w', $item->get());
    }

    public function test_expiry_from_a_date_an_interval_or_seconds(): void
    {
        $item = new CacheItem('k', null, false);

        $item->expiresAt(new DateTimeImmutable('@2000000000'));
        $this->assertSame(2000000000.0, $item->expiry());

        $before = microtime(true);
        $item->expiresAfter(60);
        $this->assertEqualsWithDelta($before + 60, $item->expiry(), 1.0);

        $item->expiresAfter(new DateInterval('PT2M'));
        $this->assertEqualsWithDelta($before + 120, $item->expiry(), 1.0);

        $item->expiresAfter(null);
        $this->assertNull($item->expiry());
        $item->expiresAt(new DateTimeImmutable());
        $item->expiresAt(null);
        $this->assertNull($item->expiry());
    }
}
