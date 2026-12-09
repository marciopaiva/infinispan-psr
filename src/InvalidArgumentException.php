<?php

declare(strict_types=1);

namespace Infinispan\Psr;

/**
 * A cache key that is not a string, is empty, or holds a reserved
 * character, or a PSR-6 item this package did not create. It is the
 * invalid-argument exception of both PSR-16 and PSR-6.
 */
final class InvalidArgumentException extends \InvalidArgumentException implements
    \Psr\SimpleCache\InvalidArgumentException,
    \Psr\Cache\InvalidArgumentException
{
}
