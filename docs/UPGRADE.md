# Upgrading from 1.0

- PHP 8.1 and Guzzle 7.9 are the new minimums. Laravel remains optional.
- The first three constructor arguments are unchanged. If you inject an HTTP client and need to isolate validation traffic, supply validationClient explicitly. Otherwise, the injected client also handles validation requests.
- Check ValidationResult::isValid(). A successful status with no usable host now returns false. Catch SmartCaptchaException for HTTP failures and malformed responses. Acquire a fresh token before resubmitting a protected form. Error messages and previous exceptions omit raw provider diagnostics.
- New applications can use the built-in Laravel rule. Merge published config with the package defaults and rebuild the config cache. Move management credentials shared across requests into configuration. Calling credential setters now changes the current request or job scope only.
- listCaptchas() retains its captchas and nextPageToken keys. Remove pagination loops. Legacy named arguments pageSize and pageToken have no effect.
- createCaptcha() and updateCaptcha() now wait for a completed resource. Call their Async counterparts for immediate operation IDs. Restart status checks using the operationId on an OperationTimeoutException. deleteCaptcha() still returns an operation array immediately.
- updateCaptcha() limits changes to the supplied fields. Use an explicit mask to request additional resets. The client rejects empty changes and fields outside the mask.
- Resource DTO factories reject missing core fields and incompatible types. Use the documented response fields in mocks or construct fixture DTOs directly. SecretKey::toArray() and serverKey remain explicit accessors. JSON and debug output redact the value. Serializing the secret key or the client with PHP serialize() throws.

See the [example environment file](../.env.example) for settings and the [review report](CODE_REVIEW_REPORT.md) for verification details.
