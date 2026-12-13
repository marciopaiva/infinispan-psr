# infinispan-psr

[![CI](https://github.com/marciopaiva/infinispan-psr/actions/workflows/ci.yml/badge.svg)](https://github.com/marciopaiva/infinispan-psr/actions/workflows/ci.yml)
[![Packagist](https://img.shields.io/packagist/v/marciopaiva/infinispan-psr.svg)](https://packagist.org/packages/marciopaiva/infinispan-psr)
[![PHP](https://img.shields.io/packagist/dependency-v/marciopaiva/infinispan-psr/php.svg)](https://packagist.org/packages/marciopaiva/infinispan-psr)
[![ext-infinispan](https://img.shields.io/packagist/dependency-v/marciopaiva/infinispan-psr/ext-infinispan.svg?label=ext-infinispan)](https://packagist.org/packages/marciopaiva/infinispan-psr)
[![License](https://img.shields.io/badge/license-MIT%20OR%20Apache--2.0-blue.svg)](#license)

A PSR-16 cache, a PSR-6 cache pool and a PHP session handler for
[Infinispan](https://infinispan.org) and Red Hat Data Grid, with no
framework. It talks Hot Rod, Infinispan's binary protocol, through the
[`infinispan` PHP
extension](https://github.com/marciopaiva/infinispan-hotrod-rs/tree/main/php-ext),
which keeps its connections for the life of the PHP process: a PHP-FPM
worker connects once and reuses them for every request.

It needs only the extension and the PSR interfaces, so it fits Slim,
Mezzio, WordPress, Drupal, Doctrine or plain PHP. For Laravel and
Symfony, use
[`marciopaiva/infinispan-laravel`](https://github.com/marciopaiva/infinispan-laravel)
and
[`marciopaiva/infinispan-symfony`](https://github.com/marciopaiva/infinispan-symfony),
which wire the framework's own cache, sessions and locks.

**Status: early, pre-1.0.** PHP 8.2 to 8.5, Linux, with the `infinispan`
extension in the versions the `ext-infinispan` badge shows.

## Install

```sh
pie install marciopaiva/infinispan-php
composer require marciopaiva/infinispan-psr
```

## Use

Every class takes an `Infinispan\Cache`, from a client you create once:

```php
$client = new Infinispan\Client([
    'servers' => 'cache-1.example.com:11222,cache-2.example.com:11222',
    'username' => 'app',
    'password' => 'secret',
]);
```

The client's options, including TLS, are in the
[extension's guide](https://marciopaiva.github.io/infinispan-php/#_client_options).
With the server in a container under Docker Desktop, Podman without root
or WSL, add `'intelligence' => 'basic'` (extension 0.8 or newer); the
guide's [Basic Intelligence](https://marciopaiva.github.io/infinispan-php/#_basic_intelligence)
section explains why.

### PSR-16

```php
$cache = new Infinispan\Psr\SimpleCache($client->cache('app'), prefix: 'shop:');

$cache->set('user:42', $user, 300);
$cache->get('user:42');
$cache->getMultiple(['a', 'b'], default: 'none');
```

### PSR-6

```php
$pool = new Infinispan\Psr\CacheItemPool($client->cache('app'), prefix: 'shop:', defaultLifetime: 3600);

$item = $pool->getItem('report');
if (! $item->isHit()) {
    $pool->save($item->set(build_report())->expiresAfter(600));
}
```

Deferred items are written by `commit()`, or when the pool is destroyed.
`SimpleCache` and `CacheItemPool` store values the same way, so they can
share a cache and a prefix. Doctrine takes the pool for its result and
second-level caches:

```php
$config->setResultCache($pool);
```

### Sessions

```php
session_set_save_handler(
    new Infinispan\Psr\SessionHandler($client->cache('sessions'), ttl: 3600),
    true,
);
session_start();
```

Each session is one entry that expires after the TTL
(`session.gc_maxlifetime` when not given), so the server removes old
sessions and garbage collection does nothing. The handler implements
`SessionUpdateTimestampHandlerInterface`, so `session.lazy_write`
refreshes an unchanged session's expiry without rewriting it, and
`session.use_strict_mode` rejects session IDs the server does not know.

## What it does

- **Values** are serialized, so any serializable value round-trips, null
  and false included. `allowedClasses` limits which classes a cached
  object may be. A value another client wrote, such as a raw string,
  reads as a miss.
- **Keys** follow PSR-16 and PSR-6: an empty key, or one with any of
  `{}()/\@:`, throws `Infinispan\Psr\InvalidArgumentException`, which is
  the invalid-argument exception of both standards. Any other bytes are
  fine.
- **Expiration.** A TTL or expiry of zero or less deletes the entry. With
  no TTL, the entry gets the Infinispan cache's default lifespan, or none.
  Eviction and memory limits are set in the cache's configuration on the
  server.
- **`clear()`** empties the whole Infinispan cache, whatever the prefix.
  Give each application a cache of its own.
- **Failures** to connect or of the server throw the extension's
  exceptions, such as `Infinispan\ConnectionException`. They are not PSR
  exceptions.

## Tests

```sh
composer install
vendor/bin/phpunit --testsuite unit

ci/infinispan/setup.sh
INFINISPAN_LIVE=1 INFINISPAN_USERNAME=testuser INFINISPAN_PASSWORD=testpass \
  vendor/bin/phpunit --testsuite live
ci/infinispan/teardown.sh
```

The live tests need the extension and Docker. CI runs both suites on
PHP 8.2 to 8.5, and once with the lowest dependency versions.

## Questions and bug reports

Ask questions in the
[Discussions](https://github.com/marciopaiva/infinispan-hotrod-rs/discussions)
of the source repository, shared by every Infinispan package here.
Report bugs in this package as [issues](https://github.com/marciopaiva/infinispan-psr/issues).

## License

MIT or Apache-2.0, at your option.
