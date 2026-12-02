# Changelog

All notable changes to this project are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

## [1.0.1] - 2026-12-02

### Fixed

- `GeneratedPdf::save()` no longer raises a PHP warning beside its `RuntimeException` when the file cannot be written,
  and the exception gives the reason.

## [1.0.0] - 2026-12-02

### Added

- The CerfaHub API client: client credentials token kept and renewed, in memory or in a PSR-16 cache.
- `cerfas()`, `cerfa()`, `versions()`, `schema()`, `validate()` and `generate()`, which returns a `GeneratedPdf`.
- An exception per API error, all implementing `CerfaHubException`.

[Unreleased]: https://github.com/silarhi/cerfahub-php/compare/v1.0.1...HEAD
[1.0.1]: https://github.com/silarhi/cerfahub-php/compare/v1.0.0...v1.0.1
[1.0.0]: https://github.com/silarhi/cerfahub-php/releases/tag/v1.0.0
