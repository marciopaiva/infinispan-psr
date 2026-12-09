<?php

declare(strict_types=1);

namespace Infinispan\Psr\Tests\Unit;

use Infinispan\Psr\InvalidArgumentException;
use Infinispan\Psr\Key;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class KeyTest extends TestCase
{
    public function test_a_valid_key_gets_the_prefix(): void
    {
        $this->assertSame('app.user-42_x', Key::stored('user-42_x', 'app.'));
        $this->assertSame('42', Key::stored('42', ''));
    }

    /** @return iterable<string, array{mixed}> */
    public static function invalidKeys(): iterable
    {
        yield 'empty' => [''];
        yield 'integer' => [42];
        yield 'null' => [null];
        foreach (str_split(Key::RESERVED) as $char) {
            yield "with $char" => ["key{$char}name"];
        }
    }

    #[DataProvider('invalidKeys')]
    public function test_invalid_keys_throw_the_exception_both_standards_name(mixed $key): void
    {
        try {
            Key::stored($key, '');
            $this->fail('no exception');
        } catch (InvalidArgumentException $e) {
            $this->assertInstanceOf(\Psr\SimpleCache\InvalidArgumentException::class, $e);
            $this->assertInstanceOf(\Psr\Cache\InvalidArgumentException::class, $e);
        }
    }
}
