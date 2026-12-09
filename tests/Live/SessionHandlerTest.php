<?php

declare(strict_types=1);

namespace Infinispan\Psr\Tests\Live;

use Infinispan\Psr\SessionHandler;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;

final class SessionHandlerTest extends LiveTestCase
{
    public function test_read_write_destroy_and_validate(): void
    {
        $prefix = self::prefix('sess');
        $handler = new SessionHandler(self::client()->cache('psr-sessions'), 60, $prefix);

        $this->assertTrue($handler->open('', 'PHPSESSID'));
        $this->assertSame('', $handler->read('abc'));
        $this->assertFalse($handler->validateId('abc'));

        $this->assertTrue($handler->write('abc', 'count|i:1;'));
        $this->assertSame('count|i:1;', $handler->read('abc'));
        $this->assertTrue($handler->validateId('abc'));
        $this->assertTrue($handler->updateTimestamp('abc', 'count|i:1;'));
        $this->assertSame(0, $handler->gc(1440));

        $this->assertTrue($handler->destroy('abc'));
        $this->assertSame('', $handler->read('abc'));
        $this->assertTrue($handler->close());
    }

    public function test_a_session_expires_after_its_ttl(): void
    {
        $handler = new SessionHandler(self::client()->cache('psr-sessions'), 1, self::prefix('sess'));
        $handler->write('short', 'x');
        sleep(2);
        $this->assertSame('', $handler->read('short'));
    }

    #[RunInSeparateProcess]
    public function test_php_sessions_use_it(): void
    {
        $cache = self::client()->cache('psr-sessions');
        $prefix = self::prefix('php');
        ini_set('session.use_cookies', '0');
        ini_set('session.use_strict_mode', '1');
        session_set_save_handler(new SessionHandler($cache, 60, $prefix), true);

        session_id('known-session-id');
        $cache->put($prefix.'known-session-id', 'count|i:41;');
        session_start();
        $this->assertSame(41, $_SESSION['count']);
        $_SESSION['count']++;
        session_write_close();
        $this->assertSame('count|i:42;', $cache->get($prefix.'known-session-id'));

        // Strict mode rejects an ID the server does not know and makes a new one.
        session_id('made-up-session-id');
        session_start();
        $this->assertNotSame('made-up-session-id', session_id());
        session_write_close();
    }
}
