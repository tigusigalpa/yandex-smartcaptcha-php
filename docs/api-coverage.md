# SmartCaptcha REST API coverage

All entries have mock-based request or response coverage. See the [review report](CODE_REVIEW_REPORT.md) for the scope of execution.

| Operation | SDK method | HTTP contract | Tested behavior |
| --- | --- | --- | --- |
| [Validate](https://yandex.cloud/en/docs/smartcaptcha/concepts/validation) | validate | POST to smartcaptcha.cloud.yandex.ru/validate with form fields secret, token and optional ip | Form encoding, IPv4/IPv6, failed and ambiguous results, malformed responses, HTTP and transport errors |
| [Captcha.Get](https://yandex.cloud/en/docs/smartcaptcha/api-ref/Captcha/get) | getCaptcha | GET /smartcaptcha/v1/captchas/{captchaId} | Absolute URL, encoded ID, IAM, resource fields |
| [Captcha.GetSecretKey](https://yandex.cloud/en/docs/smartcaptcha/api-ref/Captcha/getSecretKey) | getSecretKey | GET /smartcaptcha/v1/captchas/{captchaId}:getSecretKey | Key decoding and redaction, invalid result |
| [Captcha.Create](https://yandex.cloud/en/docs/smartcaptcha/api-ref/Captcha/create) | createCaptcha, createCaptchaAsync | POST /smartcaptcha/v1/captchas with a JSON body | Request payload, pending metadata, final resource |
| [Captcha.Delete](https://yandex.cloud/en/docs/smartcaptcha/api-ref/Captcha/delete) | deleteCaptcha, deleteCaptchaAsync | DELETE /smartcaptcha/v1/captchas/{captchaId} | Async result, empty successful operation response |
| [Captcha.Update](https://yandex.cloud/en/docs/smartcaptcha/api-ref/Captcha/update) | updateCaptcha, updateCaptchaAsync | PATCH /smartcaptcha/v1/captchas/{captchaId} with a JSON field mask | False, empty arrays and maps, deliberate resets, invalid masks |
| [Captcha.List](https://yandex.cloud/en/docs/smartcaptcha/api-ref/Captcha/list) | listCaptchas | GET /smartcaptcha/v1/captchas?folderId=… and read resources | Query, result mapping and empty or malformed lists |
| [Operation.Get](https://yandex.cloud/en/docs/smartcaptcha/api-ref/Operation/get) | getOperation, waitForOperation | GET /operations/{operationId} | Pending, completed and failed operations, mismatched IDs, deadline |
| [Operation.Cancel](https://yandex.cloud/en/docs/smartcaptcha/api-ref/Operation/cancel) | cancelOperation | GET /operations/{operationId}:cancel | Documented HTTP method, URL, operation result |

Resource management uses smartcaptcha.api.cloud.yandex.net. Operation requests use operation.api.cloud.yandex.net. Both use an IAM bearer token. List currently omits pagination, sorting and filtering. Update accepts documented top-level writable fields. The SDK preserves nested rule and override arrays, including string values for REST int64 fields.
