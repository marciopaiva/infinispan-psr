<?php

declare(strict_types=1);

namespace Infinispan\Psr\Tests\Live;

use Infinispan\Client;
use PHPUnit\Framework\TestCase;

/**
 * Tests against a real server, started by ci/infinispan/setup.sh. They
 * run only with INFINISPAN_LIVE=1, and read the connection from the
 * INFINISPAN_SERVERS, INFINISPAN_USERNAME and INFINISPAN_PASSWORD
 * variables.
 */
abstract class LiveTestCase extends TestCase
{
    protected function setUp(): void
    {
        if (! getenv('INFINISPAN_LIVE')) {
            $this->markTestSkipped('set INFINISPAN_LIVE=1 with a server running (ci/infinispan/setup.sh)');
        }
    }

    protected static function client(): Client
    {
        $options = ['servers' => getenv('INFINISPAN_SERVERS') ?: '127.0.0.1:11222'];
        if ($username = getenv('INFINISPAN_USERNAME')) {
            $options['username'] = $username;
            $options['password'] = (string) getenv('INFINISPAN_PASSWORD');
        }

        return new Client($options);
    }

    /** A prefix no other test, or earlier run, uses. */
    protected static function prefix(string $name): string
    {
        return $name.'.'.bin2hex(random_bytes(4)).'.';
    }
}
