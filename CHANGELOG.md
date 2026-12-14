# Changelog

All notable changes to `marciopaiva/infinispan-psr` are documented here.
The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.0.0/), and versioning
follows [Semantic Versioning](https://semver.org/).


## [Unreleased]

## [0.1.4] - 2026-12-13

### Changed

- Accept version 0.10 of the infinispan extension, which adds
  `Cache::continuousQuery` and `Client::protoSchemaErrors`, and test
  against it in CI.

## [0.1.3] - 2026-12-13

### Changed

- Accept version 0.9 of the infinispan extension, which adds
  `Infinispan\ProtoStream`, and test against it in CI.

## [0.1.2] - 2026-12-12

### Changed

- Accept version 0.8 of the infinispan extension, which adds an
  `intelligence` option, and test against it in CI.

## [0.1.1] - 2026-12-11

### Changed

- Accept version 0.7 of the infinispan extension, which adds a `uri`
  option, and test against it in CI.

## [0.1.0] - 2026-12-09

### Added

- `Infinispan\Psr\SimpleCache`, a PSR-16 cache, moved from
  `marciopaiva/infinispan-laravel` with the same behavior.
- `Infinispan\Psr\CacheItemPool`, a PSR-6 cache pool, with deferred
  saves and a default lifetime.
- `Infinispan\Psr\SessionHandler`, for `session_set_save_handler()`,
  with `SessionUpdateTimestampHandlerInterface` for lazy writes and
  strict mode.
- `Infinispan\Psr\ValueCodec`, the value encoding the Laravel package
  shares.
- Keys that are not valid UTF-8 work in the multiple-key calls too: they
  are read and written one by one, since the extension's `getMultiple`
  refuses them and its `putMultiple` in 0.6.0 and earlier stores them
  under another key.
