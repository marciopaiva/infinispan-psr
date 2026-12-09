<?php

declare(strict_types=1);

namespace Infinispan\Psr\Tests\Live;

use DateInterval;
use Infinispan\Psr\InvalidArgumentException;
use Infinispan\Psr\SimpleCache;
use PHPUnit\Framework\Attributes\DataProvider;

final class SimpleCacheTest extends LiveTestCase
{
    private SimpleCache $cache;

    private \Infinispan\Cache $raw;

    private string $prefix;

    protected function setUp(): void
    {
        parent::setUp();
        $this->raw = self::client()->cache('psr-cache');
        $this->prefix = self::prefix('psr16');
        $this->cache = new SimpleCache($this->raw, $this->prefix);
    }

    public function test_a_value_another_client_wrote_is_a_miss_even_under_a_strict_error_handler(): void
    {
        $this->raw->put($this->prefix.'foreign', 'hello');
        set_error_handler(static function (int $level, string $message): never {
            throw new \ErrorException($message, 0, $level);
        });
        try {
            $this->assertSame('default', $this->cache->get('foreign', 'default'));
            $this->assertSame(['foreign' => 'default'], $this->cache->getMultiple(['foreign'], 'default'));
        } finally {
            restore_error_handler();
        }
    }

    public function test_a_stored_null_or_false_is_not_a_miss(): void
    {
        $this->assertSame('default', $this->cache->get('missing', 'default'));
        $this->assertFalse($this->cache->has('missing'));

        $this->assertTrue($this->cache->set('null', null));
        $this->assertTrue($this->cache->has('null'));
        $this->assertNull($this->cache->get('null', 'default'));

        $this->cache->set('false', false);
        $this->assertFalse($this->cache->get('false', 'default'));
    }

    public function test_values_round_trip(): void
    {
        foreach (['s' => 'text', 'i' => 42, 'f' => 1.5, 'a' => ['x' => [1]], 'n' => '42'] as $key => $value) {
            $this->cache->set($key, $value, 60);
            $this->assertSame($value, $this->cache->get($key));
        }
    }

    public function test_a_ttl_of_zero_or_less_deletes(): void
    {
        $this->cache->set('gone', 'value');
        $this->assertTrue($this->cache->set('gone', 'value', 0));
        $this->assertFalse($this->cache->has('gone'));

        $this->cache->setMultiple(['g1' => 1, 'g2' => 2]);
        $this->cache->setMultiple(['g1' => 1, 'g2' => 2], new DateInterval('PT0S'));
        $this->assertFalse($this->cache->has('g1'));
    }

    public function test_values_expire_after_a_date_interval(): void
    {
        $this->cache->set('soon', 'value', new DateInterval('PT1S'));
        $this->assertTrue($this->cache->has('soon'));
        sleep(2);
        $this->assertFalse($this->cache->has('soon'));
    }

    public function test_multiple_operations(): void
    {
        $this->assertTrue($this->cache->setMultiple(['a' => 1, 'b' => 'two'], 60));
        $this->assertSame(
            ['a' => 1, 'b' => 'two', 'c' => 'none'],
            $this->cache->getMultiple(['a', 'b', 'c'], 'none'),
        );
        $this->assertSame([], $this->cache->getMultiple([]));

        $this->assertTrue($this->cache->deleteMultiple((function () {
            yield 'a';
            yield 'b';
        })()));
        $this->assertSame(['a' => null, 'b' => null], $this->cache->getMultiple(['a', 'b']));
    }

    /** @return iterable<string, array{string}> */
    public static function invalidKeys(): iterable
    {
        yield 'empty' => [''];
        foreach (str_split(\Infinispan\Psr\Key::RESERVED) as $char) {
            yield "with $char" => ["key{$char}name"];
        }
    }

    #[DataProvider('invalidKeys')]
    public function test_invalid_keys_are_rejected(string $key): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->cache->get($key);
    }

    public function test_keys_in_a_list_must_be_strings(): void
    {
        $this->expectException(\Psr\SimpleCache\InvalidArgumentException::class);
        $this->cache->getMultiple(['ok', 42]);
    }

    public function test_keys_that_are_not_valid_utf8_work_in_lists_too(): void
    {
        $this->cache->setMultiple(["\xff\xfe" => 'bytes', 'plain' => 'text'], 60);
        $this->assertSame(
            ["\xff\xfe" => 'bytes', 'plain' => 'text'],
            $this->cache->getMultiple(["\xff\xfe", 'plain']),
        );
    }

    public function test_clear_empties_the_whole_cache(): void
    {
        $raw = self::client()->cache('psr-clear-test');
        $raw->put('someone-else', 'x');
        $cache = new SimpleCache($raw, self::prefix('mine'));
        $cache->set('a', 1);
        $this->assertTrue($cache->clear());
        $this->assertFalse($cache->has('a'));
        $this->assertNull($raw->get('someone-else'));
    }
}
