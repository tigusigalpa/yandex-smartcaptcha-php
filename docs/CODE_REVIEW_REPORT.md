# SmartCaptcha PHP SDK code review

## Summary

The audit reviewed the standalone PHP client, Laravel integration, DTOs, dependency constraints, examples and the documented validation, resource and operation APIs. The starting revision was dbb6fa332782ca235fd886ad45eca41a4555f3dd. The working tree was clean at the start.

The management API now uses absolute provider endpoints and interprets asynchronous results. Validation requires a usable response hostname and distinguishes a negative result from an unavailable or malformed provider response. Raw provider diagnostics are excluded from SDK exceptions and transport logs.

## Findings and remediation

| Priority | Finding | Correction |
| --- | --- | --- |
| P0 | A success status with an empty or missing host could pass validation. Transport errors exposed raw Guzzle exceptions and could carry credentials or response data. | Require a valid hostname, normalize transport failures, disable redirects, and redact secret-key output. |
| P1 | The Laravel-created HTTP client lacked a management base URI. Listing read the wrong response key. Create and update could mistake pending metadata for a finished resource. | Use absolute URLs, map resources, and implement operation polling with a deadline. |
| P1 | Partial updates could reset unrelated fields. Validation transport was difficult to mock independently, and IAM setter usage diverged from implementation. | Build targeted update masks, permit explicitly scoped resets, inject the validation transport, and support setIamToken(). |
| P2 | Credentials could persist across Laravel request lifecycles. Configuration inheritance and DTO parsing were inconsistent. | Use scoped bindings and resolve the facade in the current scope. Merge nested defaults and validate required response data. |
| P3 | Examples and package metadata described obsolete API shapes or compatibility. | Update examples, minimum constraints, both READMEs and the [upgrade guide](UPGRADE.md). |

## API and compatibility

See the [endpoint matrix](api-coverage.md) for all nine reviewed operations. Standalone runtime requirements contain Guzzle, PSR logging and the Yandex Cloud auth client. Laravel packages are development or optional integration dependencies.

| Target | PHP interval | Validation |
| --- | --- | --- |
| Standalone | 8.1–8.5 | Composer resolved five cached platform configurations and a lowest-dependency configuration on 8.1. The standalone smoke test passed on PHP 8.3.31 with an installed dependency set containing no Laravel. |
| Laravel 10 | 8.1–8.3 | Composer advisory blocking prevented fresh resolution. |
| Laravel 11 | 8.2–8.4 | Composer advisory blocking prevented fresh resolution. The test suite passed with a locally installed 11.x-dev build. |
| Laravel 12 | 8.2–8.5 | Composer resolved all four cached platform configurations. The test suite passed with Laravel 12.64.0. |
| Laravel 13 | 8.3–8.5 | Composer resolved all three cached platform configurations. The test suite passed with Laravel 13.38.0. |

Composer platform overrides exercise dependency resolution. Actual execution here used PHP 8.3.31. PHP 8.1 and Laravel 10–11 have reached upstream security end of life. See the [PHP lifecycle](https://www.php.net/supported-versions.php) and [Laravel support policy](https://laravel.com/docs/13.x/releases).

## Verification

- Composer validation passed. The full PHPUnit suite passed on each of the three locally installed Laravel versions listed above (80 tests and 225 assertions per run). Tests use Guzzle request construction and HTTP fixtures.
- PHPStan level 9, PSR-12 and PHP syntax checks passed. The README PHP snippets and widget JavaScript passed syntax checks. The local runs used installed dependency sets and a temporary bootstrap because the development package downloads were unavailable.
- The Laravel tests cover package discovery, the cached configuration loading path, request scope, form requests, localization, and fail-closed handling.
- A fresh Composer Audit requires access to Packagist. The local run failed DNS resolution. Cached Composer advisory data blocked fresh resolution for Laravel 10 and 11. The repository retains those advisory checks.
- CI uses Xdebug and enforces 85% overall line coverage with 95% for critical classes. No Xdebug or PCOV driver was available locally. CI execution and the Clover thresholds remain unverified.
- No live Yandex Cloud API calls were made. REST contracts were checked against the provider reference and tested with mocks.

## Upgrade decision

A major release is recommended. The stricter validation, credential scope and DTO parsing change observable behavior. The updated methods and return contracts are described in the [upgrade guide](UPGRADE.md).

Treat this change as verified for the local environments listed above. A release still needs a successful current dependency audit, a CI coverage result, and a decision on the support claim for upstream versions blocked by Composer.
