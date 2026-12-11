# Yandex SmartCaptcha PHP Client/SDK/Library

![Yandex SmartCaptcha PHP Client/SDK/Library](https://i.postimg.cc/vT7SBrcC/yandex-smartcaptcha-php-laravel.jpg)

[Русская версия](README-ru.md)

Validate Yandex SmartCaptcha tokens from standalone PHP or Laravel. The same client exposes the SmartCaptcha resource and operation APIs.

## Install

```
composer require tigusigalpa/yandex-smartcaptcha-php
```

| Platform | PHP versions in the CI matrix |
| --- | --- |
| Standalone | 8.1–8.5 |
| Laravel 10 | 8.1–8.3 |
| Laravel 11 | 8.2–8.4 |
| Laravel 12 | 8.2–8.5 |
| Laravel 13 | 8.3–8.5 |

Laravel is optional. PHP 8.1 and Laravel 10–11 have reached upstream security end of life. See the [PHP lifecycle](https://www.php.net/supported-versions.php) and [Laravel support policy](https://laravel.com/docs/13.x/releases).

## Validate a token

Create a CAPTCHA in Yandex Cloud and register the allowed domains. Copy the client key into the widget and keep the server key on the server. IAM and OAuth are required only for resource management. See the [key documentation](https://yandex.cloud/en/docs/smartcaptcha/concepts/keys) and the [standalone PHP example](examples/basic-validation.php).

```php
$client = new \Tigusigalpa\YandexSmartCaptcha\SmartCaptchaClient();

try {
    $result = $client->validate($token, $serverKey, $trustedClientIp);
    if ($result->isValid()) {
        // Process the protected request.
    }
} catch (\Tigusigalpa\YandexSmartCaptcha\Exceptions\SmartCaptchaException $exception) {
    // Record the sanitized error and reject the protected request.
}
```

Pass an IPv4 or IPv6 address obtained from the server or trusted-proxy configuration. Pass null when the IP is unavailable or should be omitted. For a separate hostname restriction in standalone code, use the expected hostname from application configuration and compare it with the normalized hostname returned by Yandex.

Tokens are single-use and expire after five minutes. Reset the widget and obtain a fresh token after any submission attempt that consumed or may have consumed the token. Keep tokens out of logs, session flash data and caches.

The visible [HTML example](examples/frontend-widget.html) uses the official JS widget. The [Blade example](examples/laravel-blade-view.blade.php) also supports invisible mode. In that mode the widget starts with `smartCaptcha.execute(widgetId)` on submit and sends the form after the callback supplies a token. See the [widget methods](https://yandex.cloud/en/docs/smartcaptcha/concepts/widget-methods) and [invisible CAPTCHA guide](https://yandex.cloud/en/docs/smartcaptcha/concepts/invisible-captcha).

### Failure behavior

The SDK requires status `ok` and a valid, non-empty hostname. Status `failed` and empty or missing host return a result whose `isValid()` is false. Invalid JSON, unsupported status values, unexpected field types, non-200 responses and network failures raise SDK exceptions. The server message is available as diagnostic data. Keep it out of application responses and logs.

Yandex documents an availability-oriented fallback for non-200 responses and describes an empty host as possible service degradation. The SDK and Laravel validation rule fail closed. Requests are never automatically retried by the SDK. See [server-side validation](https://yandex.cloud/en/docs/smartcaptcha/concepts/validation).

## Laravel

Laravel discovers the provider and facade through Composer. Publish the configuration when you need to customize it.

```
php artisan vendor:publish --tag=smartcaptcha-config
php artisan config:cache
```

Set `YANDEX_SMARTCAPTCHA_CLIENT_KEY` and `YANDEX_SMARTCAPTCHA_SECRET_KEY`. Add the rule to a controller or a Form Request.

```php
use Tigusigalpa\YandexSmartCaptcha\Laravel\Rules\SmartCaptchaRule;

$request->validate([
    'smart-token' => ['bail', 'required', 'string', new SmartCaptchaRule()],
]);
```

The rule uses Laravel's request IP resolver, so configure trusted proxies for your infrastructure. It reports sanitized SDK errors and returns localized validation errors. Add `smart-token` to your application's validation exception handler's excluded flash fields if failed HTML requests redirect back. Configure `YANDEX_SMARTCAPTCHA_EXPECTED_HOSTS` for an additional exact hostname allowlist. It accepts comma-separated names, ignores ASCII case, one trailing DNS dot and valid port suffixes, and supports punycode. Add child domains explicitly.

| Environment variable | Purpose | Default |
| --- | --- | --- |
| `YANDEX_SMARTCAPTCHA_CLIENT_KEY` | Public widget key | Empty |
| `YANDEX_SMARTCAPTCHA_SECRET_KEY` | Server-side validation key | Empty |
| `YANDEX_SMARTCAPTCHA_EXPECTED_HOSTS` | Additional exact host allowlist | Empty |
| `YANDEX_SMARTCAPTCHA_IAM_TOKEN` | Management bearer token | Empty |
| `YANDEX_SMARTCAPTCHA_OAUTH_TOKEN` | OAuth credential for IAM exchange | Empty |
| `YANDEX_SMARTCAPTCHA_FOLDER_ID` | Folder ID available to app code | Empty |
| `YANDEX_SMARTCAPTCHA_TIMEOUT` | Management and IAM request timeout, seconds | 30 |
| `YANDEX_SMARTCAPTCHA_VALIDATION_TIMEOUT` | Validation request timeout, seconds | 10 |
| `YANDEX_SMARTCAPTCHA_CONNECT_TIMEOUT` | Connection timeout, seconds, for cURL | 5 |
| `YANDEX_SMARTCAPTCHA_OPERATION_TIMEOUT` | Polling deadline, seconds | 30 |
| `YANDEX_SMARTCAPTCHA_POLL_INTERVAL` | Polling interval, seconds | 0.5 |
| `YANDEX_SMARTCAPTCHA_LOGGING` | SDK transport logging | false |
| `YANDEX_SMARTCAPTCHA_LOG_CHANNEL` | Transport log channel | stack |

## Resource management

Supply an IAM token with `setIamToken()` or configure OAuth in the constructor for lazy IAM exchange through `yandex-cloud-client-php`. For credentials issued to a service account, obtain or rotate the IAM token using the account's supported mechanism and inject it. In Laravel, the configured IAM token takes precedence and credential setter calls are scoped to the current request or job. See [management authentication](https://yandex.cloud/en/docs/smartcaptcha/api-ref/authentication).

```php
$client->setIamToken($iamToken);

$captchas = $client->listCaptchas($folderId)['captchas'];
$captcha = $client->getCaptcha($captchaId);
$secret = $client->getSecretKey($captcha->id)->serverKey;

$operation = $client->updateCaptchaAsync($captchaId, ['deletionProtection' => true]);
$updated = \Tigusigalpa\YandexSmartCaptcha\DTO\CaptchaInfo::fromArray(
    $client->waitForOperation($operation)->result()
);
```

`createCaptcha()` and `updateCaptcha()` wait for the final resource. Use their `Async` counterparts to obtain the operation ID immediately. `deleteCaptcha()` returns the operation array immediately and `deleteCaptchaAsync()` returns an `Operation`. Retrieve, cancel or await operations with `getOperation()`, `cancelOperation()` and `waitForOperation()`. A polling timeout carries `operationId`. Resume inspection by ID before deciding whether a mutation should be resubmitted.

`updateCaptcha()` generates an update mask from the supplied fields. Use `null` to reset a field to its API default or supply its name in an explicit mask and omit the value. `false` and empty arrays are preserved. Yandex currently returns all folder resources in a single list. The legacy pagination parameters have no effect and `nextPageToken` is always null.

## Development

```
composer install
composer validate --strict
composer audit
composer test
composer phpstan
composer cs-check
composer test:coverage
```

Tests use HTTP fixtures. Coverage requires Xdebug or PCOV. See the [API coverage matrix](docs/api-coverage.md), [upgrade guide](docs/UPGRADE.md), [review report](docs/CODE_REVIEW_REPORT.md) and [changelog](CHANGELOG.md).
