# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Added

- **`verify_ssl` config option** (`TREBLLE_VERIFY_SSL`, default `true`) — controls TLS certificate verification for the ingress endpoint

### Fixed

- **`TREBLLE_ENABLE=false` now stops data transmission** — the flag was only checked before the request ran, so payloads were still built and sent afterwards
- **Masked fields hide non-string and nested values** — numbers under a masked key (e.g. `card_number`, `ccv`) and arrays/objects under a masked key (e.g. `password: {current, new}`) were previously sent unmasked
- **Queue retries work** — transport errors, 5xx and 429 responses are retried with backoff up to `$tries` attempts; previously the job failed permanently on the first error and HTTP error statuses were treated as success
- **Undeliverable payloads no longer land in `failed_jobs`** — after the last attempt the job is dropped instead of being recorded as failed with the full payload and SDK token

### Changed

- **TLS certificate verification is now on by default** — it was previously always disabled. On-prem deployments whose ingress uses a certificate that cannot be verified must set `TREBLLE_VERIFY_SSL=false`, otherwise transmission will fail
- **Masked numeric values are sent as strings of `*`** instead of the original number

- **Masking is driven only by `masked_fields`** — the `Authorization` and `X-Api-Key` headers are no longer masked by hardcoded rules. `authorization` is now part of the default `masked_fields` list, so default installs keep masking it; remove it from the list to send the header unmasked
- **`X-Api-Key` is no longer masked by default** — add `'x-api-key'` to `masked_fields` to keep masking it
- **Published configs** — a published `config/treblle.php` replaces the default `masked_fields` list entirely; add `'authorization'` (and `'x-api-key'` if needed) to keep those headers masked

## [6.1.0] - 2026-05-07

### Added

- **`Treblle` facade** — attach per-request metadata from anywhere without injecting the `Request` object (`Treblle::meta('key', 'value')` or `Treblle::meta([...])`)
- **`php artisan treblle:test`** — verifies credentials, environment, and connectivity by sending a real synthetic payload to the ingress endpoint; returns a non-zero exit code on failure for CI/CD use
- **Custom metadata support** — `metadata` field on every payload; set statically via `config('treblle.metadata')` or at runtime via the facade; per-request values merge over static config values
- **`ignored_methods` config option** — HTTP methods to skip entirely (default: `HEAD`, `OPTIONS`); prevents high-volume noise from polluting the dashboard
- **Laravel 13 support** — added Orchestra Testbench `^12.0` to dev dependencies
- **CI/CD workflows** — GitHub Actions for tests (PHP 8.2–8.4 × Laravel 10–13 matrix) and lint (Laravel Pint)
- **`CONTRIBUTING.md`**, **`SECURITY.md`**, **`LICENSE`** — standard open source project files
- **GitHub PR template** — `.github/PULL_REQUEST_TEMPLATE.md`

### Changed

- **Persistent HTTP client** — replaced per-request `Http::` facade calls with a singleton `GuzzleHttp\Client`; reuses TCP connections and TLS sessions to the ingress endpoint across requests
- **Singleton `SensitiveDataMasker`** — registered once per process instead of rebuilding the lowercase field hash map on every request
- **Cached OS data** — `ServerDataProvider` caches the `Os` DTO statically; eliminates three `php_uname()` syscalls per request (material under Octane)
- **`buildBody` fix** — masking now happens before the size check so the 2 MB limit is evaluated against the data that will actually be sent
- **Byte-correct size checks** — replaced `mb_strlen` with `strlen` in response/request size enforcement; HTTP sizes are bytes, not characters
- **Explicit `guzzlehttp/guzzle` dependency** — added `^7.4` to `require` in `composer.json`
- **`.editorconfig` fix** — corrected broken glob pattern `{*.(yml, json)}` → `{*.yml,*.yaml,*.json}`
- **`.gitignore` improvements** — added `.pint.cache`, `.phpunit.cache/`, `coverage/`, `build/`, `Thumbs.db`

## [6.0.0] - 2025-10-10

### Breaking Changes

- **Updated to treblle-php v5**: Upgraded core dependency from treblle-php v4 to v5
- **Configuration key changes**:
  - `TREBLLE_PROJECT_ID` is now `TREBLLE_API_KEY`
  - `TREBLLE_API_KEY` is now `TREBLLE_SDK_TOKEN`
  - Config file keys updated: `project_id` → `api_key`, `api_key` → `sdk_token`
- **Middleware parameter change**: Dynamic middleware parameter changed from `project_id` to `api_key`
  - Old: `Route::middleware(['treblle:project-id-1'])`
  - New: `Route::middleware(['treblle:api-key-1'])`
- **Exception method changes**:
  - `TreblleException::missingProjectId()` renamed to `TreblleException::missingApiKey()`
  - Added new `TreblleException::missingSdkToken()` method
- **Helper classes removed**: No longer using custom `HeaderProcessor` - now uses `Treblle\Php\Helpers\HeaderFilter` from core SDK
- **Data masking class changed**: Now uses `Treblle\Php\Helpers\SensitiveDataMasker` instead of `FieldMasker`

### Added

- Support for Laravel 11+ via Orchestra Testbench ^9, ^10, ^11
- Laravel 12 compatibility
- Updated SDK version to 6.0
- Comprehensive README with detailed examples

### Changed

- Data providers now use `SensitiveDataMasker` from treblle-php v5
- Header filtering now uses `HeaderFilter::filter()` from treblle-php v5
- Updated composer dependencies for latest Laravel versions

### Migration Guide

1. Update your `.env` file:
   ```shell
   # Old configuration (v5.x)
   TREBLLE_API_KEY=your_old_api_key
   TREBLLE_PROJECT_ID=your_old_project_id

   # New configuration (v6.0)
   TREBLLE_SDK_TOKEN=your_old_api_key
   TREBLLE_API_KEY=your_old_project_id
   ```

2. If using dynamic middleware parameters, update route definitions:
   ```php
   // Old (v5.x)
   Route::middleware(['treblle:project-id-1'])->group(function () { ... });

   // New (v6.0)
   Route::middleware(['treblle:api-key-1'])->group(function () { ... });
   ```

3. Republish the config file (optional but recommended):
   ```bash
   php artisan vendor:publish --provider="Treblle\Laravel\TreblleServiceProvider" --force
   ```

4. Clear caches:
   ```bash
   php artisan config:clear
   php artisan cache:clear
   ```

> For a complete upgrade guide with troubleshooting tips, see the "Upgrading from v5.x to v6.0" section in [README.md](README.md#upgrading-from-v5x-to-v60)

## [5.0.0] - Previous Release

- Initial release with treblle-php v4 support
- Laravel 10 compatibility
