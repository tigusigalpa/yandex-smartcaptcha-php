# Changelog

## 2.0.0 - 2026-12-11

- Added static IAM authentication, separate validation transport injection, typed async CRUD and operation retrieval, cancellation and bounded polling.
- Added the optional Laravel validation rule, English and Russian messages, a hostname allowlist, and request-scoped management credentials.
- Fixed absolute management URLs, list resource decoding and automatic update masks. Create and update now return the completed resource.
- Validation now requires a valid non-empty host. Malformed responses, HTTP errors and transport failures raise sanitized SDK exceptions. Secret keys are masked in debug and JSON output.
- Raised the PHP floor to 8.1 and added Composer, code style, static analysis, coverage and Laravel compatibility checks.
- See the [upgrade guide](docs/UPGRADE.md) for changes that affect existing integrations.
