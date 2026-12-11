# Yandex SmartCaptcha for PHP and Laravel

[![Latest release](https://img.shields.io/packagist/v/tigusigalpa/yandex-smartcaptcha-php)](https://packagist.org/packages/tigusigalpa/yandex-smartcaptcha-php)
[![PHP ^8.1](https://img.shields.io/badge/PHP-%5E8.1-777BB4?logo=php&logoColor=white)](composer.json)
[![CI](https://github.com/tigusigalpa/yandex-smartcaptcha-php/actions/workflows/ci.yml/badge.svg?branch=main)](https://github.com/tigusigalpa/yandex-smartcaptcha-php/actions/workflows/ci.yml)
[![CodeQL](https://github.com/tigusigalpa/yandex-smartcaptcha-php/actions/workflows/codeql.yml/badge.svg?branch=main)](https://github.com/tigusigalpa/yandex-smartcaptcha-php/actions/workflows/codeql.yml)
[![Codecov](https://codecov.io/github/tigusigalpa/yandex-smartcaptcha-php/branch/main/graph/badge.svg)](https://app.codecov.io/github/tigusigalpa/yandex-smartcaptcha-php)
[![MIT license](https://img.shields.io/badge/license-MIT-blue.svg)](LICENSE)

[Русская версия](README-ru.md)

Adding SmartCaptcha to a contact form or signup page? The widget gives the browser a one-time token. This SDK checks it on the server before your application sends mail, creates an account, or saves the submission. You can also use the SDK to manage CAPTCHA resources in Yandex Cloud.

![Yandex SmartCaptcha PHP SDK](https://i.postimg.cc/vT7SBrcC/yandex-smartcaptcha-php-laravel.jpg)

[Install](#install) · [Plain PHP](#plain-php) · [Laravel](#laravel) · [Troubleshooting](#troubleshooting) · [Manage CAPTCHA resources](#manage-captcha-resources)

## Install

```sh
composer require tigusigalpa/yandex-smartcaptcha-php
```

| Platform | PHP versions tested in CI |
| --- | --- |
| Plain PHP | 8.1–8.5 |
| Laravel 10 | 8.1–8.3 |
| Laravel 11 | 8.2–8.4 |
| Laravel 12 | 8.2–8.5 |
| Laravel 13 | 8.3–8.5 |

Laravel is optional. PHP 8.1 and Laravel 10–11 have reached upstream security end of life. The Laravel 10–11 compatibility jobs use narrowly scoped test-only exceptions for legacy dependencies and still surface their advisories. See the [PHP lifecycle](https://www.php.net/supported-versions.php) and [Laravel support policy](https://laravel.com/docs/13.x/releases).

## Get your keys

Create a CAPTCHA in Yandex Cloud and add the domains where the widget will run. Copy the **client key** into the page and store the **server key** in your application's environment. Those two keys are enough for form validation. IAM or OAuth credentials are needed when you call the resource management API. See [CAPTCHA keys](https://yandex.cloud/en/docs/smartcaptcha/concepts/keys) and [domain validation](https://yandex.cloud/en/docs/smartcaptcha/concepts/domain-validation).

## Plain PHP

Put the widget inside the form so the generated `smart-token` field travels with the submission. For example, save this as `public/contact.html`.

```html
<form method="post" action="/contact.php">
    <label for="message">Message</label>
    <textarea id="message" name="message" required></textarea>

    <div class="smart-captcha" data-sitekey="YOUR_PUBLIC_CLIENT_KEY"></div>
    <button type="submit">Send message</button>
</form>

<script src="https://smartcaptcha.cloud.yandex.ru/captcha.js" defer></script>
```

Set `YANDEX_SMARTCAPTCHA_SECRET_KEY` in your PHP runtime and save this handler as `public/contact.php`. It assumes `vendor/` is one directory above `public/`.

```php
<?php

use Tigusigalpa\YandexSmartCaptcha\Exceptions\SmartCaptchaException;
use Tigusigalpa\YandexSmartCaptcha\SmartCaptchaClient;

require dirname(__DIR__) . '/vendor/autoload.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    exit;
}

header('Content-Type: text/plain; charset=UTF-8');

$token = $_POST['smart-token'] ?? null;
if (!is_string($token) || trim($token) === '') {
    http_response_code(422);
    exit('Please complete the CAPTCHA.');
}

try {
    $result = (new SmartCaptchaClient())->validate(
        $token,
        (string) getenv('YANDEX_SMARTCAPTCHA_SECRET_KEY'),
        $_SERVER['REMOTE_ADDR'] ?? null,
    );
} catch (SmartCaptchaException $exception) {
    error_log($exception->getMessage());
    http_response_code(503);
    exit('CAPTCHA verification is unavailable. Please try again later.');
}

if (!$result->isValid()) {
    http_response_code(422);
    exit('Please complete a new CAPTCHA challenge.');
}

// Validate the message and process the protected form here.
echo 'CAPTCHA verified.';
```

The IP argument accepts IPv4, IPv6 or `null`. Behind a reverse proxy, use the client IP reported by your trusted-proxy configuration. For a full form with widget reset and expiration handling, see the [HTML example](examples/frontend-widget.html) and its [PHP handler](examples/basic-validation.php).

## Laravel

Laravel discovers the service provider through Composer. Add the keys to your application's `.env` and include any exact hostnames you want the rule to check in addition to the domains configured in Yandex Cloud.

```dotenv
YANDEX_SMARTCAPTCHA_CLIENT_KEY=your-public-client-key
YANDEX_SMARTCAPTCHA_SECRET_KEY=your-private-server-key
YANDEX_SMARTCAPTCHA_EXPECTED_HOSTS=example.com,www.example.com
```

In the Blade form, include `@csrf` and use `{{ config('smartcaptcha.client_key') }}` as the widget's `data-sitekey`. Let the form post to your protected route. Place `SmartCaptchaRule` alongside your existing validation rules.

```php
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Tigusigalpa\YandexSmartCaptcha\Laravel\Rules\SmartCaptchaRule;

Route::post('/contact', function (Request $request) {
    $validated = $request->validate([
        'message' => ['required', 'string', 'max:1000'],
        'smart-token' => ['bail', 'required', 'string', new SmartCaptchaRule()],
    ]);

    // Hand $validated['message'] to your contact form handler.
    return response()->noContent();
})->name('contact.submit');
```

The same rules work in a Form Request. The rule uses Laravel's request IP resolver and returns English or Russian validation messages based on the app locale. If a failed HTML submission redirects back, add `smart-token` to the exception handler's list of fields excluded from flash data. See the [Blade form](examples/laravel-blade-view.blade.php), [controller](examples/laravel-controller.php), and [Form Request](examples/SmartCaptchaRule.php) examples.

Publish `config/smartcaptcha.php` when you need to customize the package configuration. Rebuild the config cache after changing any settings in a deployment that uses cached configuration.

```sh
php artisan vendor:publish --tag=smartcaptcha-config
php artisan config:cache
```

### Configuration

| Environment variable | Used for | Default |
| --- | --- | --- |
| `YANDEX_SMARTCAPTCHA_CLIENT_KEY` | Public key for the widget | Empty |
| `YANDEX_SMARTCAPTCHA_SECRET_KEY` | Private key for server-side verification | Empty |
| `YANDEX_SMARTCAPTCHA_EXPECTED_HOSTS` | Additional hostname allowlist for the Laravel rule | Empty |
| `YANDEX_SMARTCAPTCHA_IAM_TOKEN` | Management API bearer token | Empty |
| `YANDEX_SMARTCAPTCHA_OAUTH_TOKEN` | OAuth credential for exchanging into an IAM token | Empty |
| `YANDEX_SMARTCAPTCHA_FOLDER_ID` | Folder ID available to application code | Empty |
| `YANDEX_SMARTCAPTCHA_TIMEOUT` | Management and IAM request timeout in seconds | `30` |
| `YANDEX_SMARTCAPTCHA_VALIDATION_TIMEOUT` | Validation request timeout in seconds | `10` |
| `YANDEX_SMARTCAPTCHA_CONNECT_TIMEOUT` | Connection timeout in seconds for cURL | `5` |
| `YANDEX_SMARTCAPTCHA_OPERATION_TIMEOUT` | Operation polling deadline in seconds | `30` |
| `YANDEX_SMARTCAPTCHA_POLL_INTERVAL` | Time between polls in seconds | `0.5` |
| `YANDEX_SMARTCAPTCHA_LOGGING` | Enable SDK transport logging | `false` |
| `YANDEX_SMARTCAPTCHA_LOG_CHANNEL` | Laravel transport log channel | `stack` |

The hostname allowlist accepts comma-separated names in `.env`, or an array in published configuration. It compares exact hostnames after normalizing ASCII case, a trailing DNS dot, and a valid port suffix. List each accepted subdomain separately and write internationalized domains in punycode.

## Token lifecycle and errors

A token expires after five minutes and can be verified once. If a submission could have reached the server, reset the widget and get a fresh token before trying again, including after an AJAX failure or a form validation error. Use one server-side validation entry point per submission and keep the token out of logs, session flash data and caches. See [server-side validation](https://yandex.cloud/en/docs/smartcaptcha/concepts/validation).

| SDK outcome | How to handle it |
| --- | --- |
| `isValid()` is `true` | Yandex returned `ok` and a valid, non-empty hostname. Continue processing the request. |
| `isValid()` is `false` | Reject the submission and ask the user to complete a new challenge. This includes failed checks and responses without a usable hostname. |
| The client throws `SmartCaptchaException` | The request could not be verified because of an HTTP, network, configuration, or response error. Log the SDK exception message where appropriate and return a generic error to the user. |

The SDK fails closed and leaves retry decisions to the application. The optional `ValidationResult::$message` is raw provider diagnostics. Keep it out of application responses and logs.

For an invisible widget, call `smartCaptcha.execute(widgetId)` when the user submits the form and send the form from the success callback. Both modes use the same server-side validation. See [widget methods](https://yandex.cloud/en/docs/smartcaptcha/concepts/widget-methods) and [invisible CAPTCHA](https://yandex.cloud/en/docs/smartcaptcha/concepts/invisible-captcha).

## Troubleshooting

| What you see | What to check |
| --- | --- |
| `smart-token` is missing | Make sure the widget is rendered inside the submitted form. For invisible mode, wait for the success callback before posting. |
| The first submission works and the next fails | Check that the widget reset after the previous submission. Each submission needs a fresh token. |
| Validation fails after a deployment | Verify that the client key and server key come from the same CAPTCHA resource. If Laravel config is cached, rebuild it after updating the environment. |
| The form works on one hostname | Compare the hostname returned by Yandex with the allowed domains in Yandex Cloud and the Laravel allowlist. Check aliases such as `www` and staging subdomains. |
| The user sees “CAPTCHA verification is unavailable” | Check application logs for the reported SDK exception. Review connectivity, timeout settings and the server key. |

## Manage CAPTCHA resources

Use a management client when you need to create resources or change settings from a deployment script. Provide an IAM token with `setIamToken()`, or pass `oauthToken` to the constructor for IAM exchange when needed. In Laravel, the configured IAM token takes precedence and credential setter calls are scoped to the current request or job. See [management API authentication](https://yandex.cloud/en/docs/smartcaptcha/api-ref/authentication).

```php
use Tigusigalpa\YandexSmartCaptcha\DTO\CaptchaInfo;
use Tigusigalpa\YandexSmartCaptcha\SmartCaptchaClient;

$client = (new SmartCaptchaClient())->setIamToken($iamToken);

$captchas = $client->listCaptchas($folderId)['captchas'];
$captcha = $client->getCaptcha($captchaId);

// Start the update and keep its ID if you need to check it later.
$operation = $client->updateCaptchaAsync($captcha->id, ['deletionProtection' => true]);
$updated = CaptchaInfo::fromArray($client->waitForOperation($operation)->result());
```

`createCaptcha()` and `updateCaptcha()` wait for the resource to be ready. Use the `Async` methods to get an operation ID immediately. `deleteCaptcha()` returns the operation array immediately, and `deleteCaptchaAsync()` returns an `Operation` object. Use `getOperation()` to check status or `cancelOperation()` to request cancellation. If polling times out, `OperationTimeoutException::$operationId` gives you the ID you can check later.

`updateCaptcha()` builds an update mask from the supplied fields. Use `null` to reset a field to its API default, or include it in an explicit mask and omit the value. The SDK preserves `false` and empty arrays. `listCaptchas()` returns all resources for the folder in one response. Its legacy pagination arguments have no effect and `nextPageToken` is always `null`.

`getSecretKey($captchaId)->serverKey` returns the server key for the resource. Handle it as a credential. For the full set of methods and endpoint links, see the [API coverage matrix](docs/api-coverage.md).

## Development

```sh
composer install
composer test
composer phpstan
composer cs-check
composer audit
composer test:coverage
```

CodeQL scans GitHub Actions workflows and JavaScript in the standalone HTML example. PHPStan checks the PHP SDK, and Composer Audit checks its dependencies.

The test suite uses HTTP fixtures. Use `composer test:unit` or `composer test:integration` to run one suite. Local coverage requires Xdebug or PCOV. See the [upgrade guide](docs/UPGRADE.md), [changelog](CHANGELOG.md), [review report](docs/CODE_REVIEW_REPORT.md) and [MIT license](LICENSE).
