<div align="center">

<img src="https://raw.githubusercontent.com/marciopaiva/infinispan-hotrod-rs/main/docs/assets/logo.svg" width="96" alt="">

# infinispan-psr

**PSR-16 and PSR-6 caches and PHP sessions on [Infinispan](https://infinispan.org) and Red Hat Data Grid, with no framework.**

[![CI](https://img.shields.io/github/actions/workflow/status/marciopaiva/infinispan-psr/ci.yml?branch=main&style=flat-square&label=CI)](https://github.com/marciopaiva/infinispan-psr/actions/workflows/ci.yml)
[![Packagist](https://img.shields.io/packagist/v/marciopaiva/infinispan-psr?style=flat-square&label=packagist&color=6366f1)](https://packagist.org/packages/marciopaiva/infinispan-psr)
[![PHP](https://img.shields.io/packagist/dependency-v/marciopaiva/infinispan-psr/php?style=flat-square&label=PHP&color=0ea5e9)](https://packagist.org/packages/marciopaiva/infinispan-psr)

[Quick start](#quick-start) · [PSR-6](#psr-6) · [Sessions](#sessions) · [Good to know](#good-to-know) · [Changelog](CHANGELOG.md)

</div>

- **PSR-16** `SimpleCache` and **PSR-6** `CacheItemPool`, for any library that takes them, such as Doctrine
- **Session handler** for plain PHP, with expiry handled by the server
- **One class each**: every one takes an `Infinispan\Cache` and nothing else is needed

Using a framework? [infinispan-laravel](https://github.com/marciopaiva/infinispan-laravel) and [infinispan-symfony](https://github.com/marciopaiva/infinispan-symfony) connect its own cache, sessions and locks. This package is pre-1.0 and tested on Linux.

## Quick start

**1. Install** the extension with [PIE](https://github.com/php/pie) 1.6 or newer, then the package

```shell
pie install marciopaiva/infinispan-php
composer require marciopaiva/infinispan-psr
```

**2. Start a server** and create the caches. Skip this step if you already have them.

```shell
docker run -d --name infinispan -p 11222:11222 \
  -e USER=admin -e PASS=secret docker.io/infinispan/server:16.3

# Once the server is up
for cache in app sessions; do
  curl --digest -u admin:secret -H 'Content-Type: application/json' \
    -d '{"local-cache": {}}' "http://127.0.0.1:11222/rest/v2/caches/$cache"
done
```

**3. Use it**

```php
$client = new Infinispan\Client([
    'servers' => ['127.0.0.1:11222'],
    'username' => 'admin',
    'password' => 'secret',
    'intelligence' => 'basic', // only for a server in a local container
]);

$cache = new Infinispan\Psr\SimpleCache($client->cache('app'), prefix: 'shop:');

$cache->set('user-42', ['name' => 'Ana'], 300); // TTL in seconds
$cache->get('user-42');
```

## PSR-6

```php
$pool = new Infinispan\Psr\CacheItemPool($client->cache('app'), prefix: 'shop:', defaultLifetime: 3600);

$item = $pool->getItem('report');
if (! $item->isHit()) {
    $pool->save($item->set(build_report())->expiresAfter(600));
}
```

Deferred items are written by `commit()`, or when the pool is destroyed. `SimpleCache` and `CacheItemPool` store values the same way, so they can share a cache and a prefix.

For Doctrine's result cache, pass the pool to `$config->setResultCache($pool)`.

## Sessions

```php
session_set_save_handler(
    new Infinispan\Psr\SessionHandler($client->cache('sessions'), ttl: 3600),
    true,
);
session_start();
```

Without `ttl`, sessions last `session.gc_maxlifetime`. `session.lazy_write` and `session.use_strict_mode` are supported.

## Good to know

| Topic | Behavior |
|---|---|
| Values | Serialized, so any serializable value works, `null` and `false` included. `allowedClasses` limits the classes of cached objects. A value written by another client reads as a miss. |
| Keys | An empty key, or one with any of `{}()/\@:`, throws `Infinispan\Psr\InvalidArgumentException` |
| Expiration | Zero or less deletes the entry. Without a TTL, the Infinispan cache's default applies. |
| `clear()` | **Empties the whole Infinispan cache**, whatever the prefix. Give each application its own. |
| Server failures | Throw the extension's exceptions, such as `Infinispan\ConnectionException`, not PSR ones |

The [extension's guide](https://marciopaiva.github.io/infinispan-php/#_client_options) lists every client option, including TLS, and explains [`basic` intelligence](https://marciopaiva.github.io/infinispan-php/#_basic_intelligence).

## Development

```shell
composer install
vendor/bin/phpunit --testsuite unit    # Needs the extension

ci/infinispan/setup.sh                 # Tests against a real server, in Docker
INFINISPAN_LIVE=1 INFINISPAN_USERNAME=testuser INFINISPAN_PASSWORD=testpass \
  vendor/bin/phpunit --testsuite live
ci/infinispan/teardown.sh
```

## Help

Ask questions in the [Discussions](https://github.com/marciopaiva/infinispan-hotrod-rs/discussions), shared by every Infinispan package here, and report bugs as [issues](https://github.com/marciopaiva/infinispan-psr/issues).

## License

[MIT](LICENSE-MIT) or [Apache-2.0](LICENSE-APACHE), at your option.
