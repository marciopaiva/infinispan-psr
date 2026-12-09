<?php

declare(strict_types=1);

namespace Infinispan\Psr\Tests\Live;

use DateInterval;
use DateTimeImmutable;
use Infinispan\Psr\CacheItemPool;
use Infinispan\Psr\InvalidArgumentException;
use Infinispan\Psr\SimpleCache;
use Psr\Cache\CacheItemInterface;

final class CacheItemPoolTest extends LiveTestCase
{
    private CacheItemPool $pool;

    private \Infinispan\Cache $raw;

    private string $prefix;

    protected function setUp(): void
    {
        parent::setUp();
        $this->raw = self::client()->cache('psr-cache');
        $this->prefix = self::prefix('psr6');
        $this->pool = new CacheItemPool($this->raw, $this->prefix);
    }

    public function test_a_miss_then_a_saved_hit(): void
    {
        $item = $this->pool->getItem('k');
        $this->assertSame('k', $item->getKey());
        $this->assertFalse($item->isHit());
        $this->assertNull($item->get());

        $this->assertTrue($this->pool->save($item->set(['a' => 1])));
        $again = $this->pool->getItem('k');
        $this->assertTrue($again->isHit());
        $this->assertSame(['a' => 1], $again->get());
        $this->assertTrue($this->pool->hasItem('k'));
    }

    public function test_null_and_false_are_hits(): void
    {
        $this->pool->save($this->pool->getItem('null')->set(null));
        $this->pool->save($this->pool->getItem('false')->set(false));
        $this->assertTrue($this->pool->getItem('null')->isHit());
        $this->assertNull($this->pool->getItem('null')->get());
        $this->assertTrue($this->pool->getItem('false')->isHit());
        $this->assertFalse($this->pool->getItem('false')->get());
    }

    public function test_a_value_another_client_wrote_is_a_miss(): void
    {
        $this->raw->put($this->prefix.'foreign', 'hello');
        $this->assertFalse($this->pool->getItem('foreign')->isHit());
    }

    public function test_get_items_and_delete_items(): void
    {
        $this->pool->save($this->pool->getItem('a')->set(1));
        $this->pool->save($this->pool->getItem('b')->set('two'));

        $items = $this->pool->getItems(['a', 'b', 'c', "\xff"]);
        $this->assertSame(['a', 'b', 'c', "\xff"], array_keys($items));
        $this->assertSame(1, $items['a']->get());
        $this->assertSame('two', $items['b']->get());
        $this->assertFalse($items['c']->isHit());
        $this->assertSame([], $this->pool->getItems());

        $this->assertTrue($this->pool->deleteItems(['a', 'b']));
        $this->assertFalse($this->pool->hasItem('a'));
        $this->assertTrue($this->pool->deleteItem('missing'));
    }

    public function test_items_expire(): void
    {
        $this->pool->save($this->pool->getItem('after')->set('v')->expiresAfter(1));
        $this->pool->save($this->pool->getItem('at')->set('v')->expiresAt(new DateTimeImmutable('+1 second')));
        $this->pool->save($this->pool->getItem('interval')->set('v')->expiresAfter(new DateInterval('PT1S')));
        $this->assertTrue($this->pool->hasItem('after'));
        sleep(2);
        $this->assertFalse($this->pool->hasItem('after'));
        $this->assertFalse($this->pool->hasItem('at'));
        $this->assertFalse($this->pool->hasItem('interval'));
    }

    public function test_an_item_saved_already_expired_is_removed(): void
    {
        $this->pool->save($this->pool->getItem('k')->set('v'));
        $this->pool->save($this->pool->getItem('k')->set('v')->expiresAt(new DateTimeImmutable('-1 minute')));
        $this->assertFalse($this->pool->hasItem('k'));
    }

    public function test_a_default_lifetime_applies_to_items_without_an_expiry(): void
    {
        $pool = new CacheItemPool($this->raw, $this->prefix, defaultLifetime: 1);
        $pool->save($pool->getItem('short')->set('v'));
        $pool->save($pool->getItem('long')->set('v')->expiresAfter(60));
        sleep(2);
        $this->assertFalse($pool->hasItem('short'));
        $this->assertTrue($pool->hasItem('long'));
    }

    public function test_deferred_items_are_visible_and_written_on_commit(): void
    {
        $this->pool->saveDeferred($this->pool->getItem('d1')->set('one'));
        $this->pool->saveDeferred($this->pool->getItem('d2')->set('two')->expiresAfter(60));
        $this->assertTrue($this->pool->hasItem('d1'));
        $this->assertSame('one', $this->pool->getItem('d1')->get());
        $this->assertNull($this->raw->get($this->prefix.'d1'));

        $this->assertTrue($this->pool->commit());
        $this->assertNotNull($this->raw->get($this->prefix.'d1'));
        $this->assertNotNull($this->raw->get($this->prefix.'d2'));
    }

    public function test_keys_that_are_not_valid_utf8_survive_a_batch(): void
    {
        $this->pool->saveDeferred($this->pool->getItem("\xff\xfe")->set('bytes'));
        $this->pool->saveDeferred($this->pool->getItem('plain')->set('text'));
        $this->pool->commit();

        $items = $this->pool->getItems(["\xff\xfe", 'plain']);
        $this->assertSame('bytes', $items["\xff\xfe"]->get());
        $this->assertSame('text', $items['plain']->get());
    }

    public function test_a_dropped_pool_writes_what_it_deferred(): void
    {
        $pool = new CacheItemPool($this->raw, $this->prefix);
        $pool->saveDeferred($pool->getItem('late')->set('v'));
        unset($pool);
        $this->assertTrue($this->pool->getItem('late')->isHit());
    }

    public function test_it_shares_entries_with_the_psr16_cache(): void
    {
        $simple = new SimpleCache($this->raw, $this->prefix);
        $simple->set('shared', ['x' => 1]);
        $this->assertSame(['x' => 1], $this->pool->getItem('shared')->get());

        $this->pool->save($this->pool->getItem('back')->set(2.5));
        $this->assertSame(2.5, $simple->get('back'));
    }

    public function test_it_saves_only_its_own_items(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->pool->save($this->createStub(CacheItemInterface::class));
    }

    public function test_invalid_keys_are_rejected(): void
    {
        $this->expectException(\Psr\Cache\InvalidArgumentException::class);
        $this->pool->getItem('a:b');
    }

    public function test_clear_empties_the_whole_cache_and_the_deferred_items(): void
    {
        $raw = self::client()->cache('psr-clear-test');
        $raw->put('someone-else', 'x');
        $pool = new CacheItemPool($raw, self::prefix('mine'));
        $pool->save($pool->getItem('a')->set(1));
        $pool->saveDeferred($pool->getItem('b')->set(2));
        $this->assertTrue($pool->clear());
        $this->assertFalse($pool->hasItem('a'));
        $this->assertFalse($pool->hasItem('b'));
        $this->assertNull($raw->get('someone-else'));
    }
}
