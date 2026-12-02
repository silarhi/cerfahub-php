# Changelog

All notable changes to this project are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Added

- The CerfaHub API client: client credentials token kept and renewed, in memory or in a PSR-16 cache.
- `cerfas()`, `cerfa()`, `versions()`, `schema()`, `validate()` and `generate()`, which returns a `GeneratedPdf`.
- An exception per API error, all implementing `CerfaHubException`.
