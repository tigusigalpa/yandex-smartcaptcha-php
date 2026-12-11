# Yandex SmartCaptcha для PHP и Laravel

[![Версия на Packagist](https://img.shields.io/packagist/v/tigusigalpa/yandex-smartcaptcha-php)](https://packagist.org/packages/tigusigalpa/yandex-smartcaptcha-php)
[![PHP ^8.1](https://img.shields.io/badge/PHP-%5E8.1-777BB4?logo=php&logoColor=white)](composer.json)
[![CI](https://github.com/tigusigalpa/yandex-smartcaptcha-php/actions/workflows/ci.yml/badge.svg?branch=main)](https://github.com/tigusigalpa/yandex-smartcaptcha-php/actions/workflows/ci.yml)
[![CodeQL](https://github.com/tigusigalpa/yandex-smartcaptcha-php/actions/workflows/codeql.yml/badge.svg?branch=main)](https://github.com/tigusigalpa/yandex-smartcaptcha-php/actions/workflows/codeql.yml)
[![Codecov](https://codecov.io/github/tigusigalpa/yandex-smartcaptcha-php/branch/main/graph/badge.svg)](https://app.codecov.io/github/tigusigalpa/yandex-smartcaptcha-php)
[![Лицензия MIT](https://img.shields.io/badge/license-MIT-blue.svg)](LICENSE)

[English version](README.md)

Подключаете капчу к форме обратной связи или регистрации? Виджет выдаёт браузеру одноразовый токен, а SDK проверяет его на сервере. После успешной проверки приложение может отправить письмо, создать аккаунт или сохранить заявку. Через этот же клиент можно управлять капчами в Yandex Cloud.

![Yandex SmartCaptcha для PHP и Laravel](https://i.postimg.cc/vT7SBrcC/yandex-smartcaptcha-php-laravel.jpg)

[Установка](#установка) · [Чистый PHP](#чистый-php) · [Laravel](#laravel) · [Если проверка не проходит](#если-проверка-не-проходит) · [Управление капчами](#управление-капчами)

## Установка

```sh
composer require tigusigalpa/yandex-smartcaptcha-php
```

| Платформа | Версии PHP, которые проверяет CI |
| --- | --- |
| Чистый PHP | 8.1–8.5 |
| Laravel 10 | 8.1–8.3 |
| Laravel 11 | 8.2–8.4 |
| Laravel 12 | 8.2–8.5 |
| Laravel 13 | 8.3–8.5 |

Laravel подключается по желанию. PHP 8.1 и Laravel 10–11 уже вышли из поддержки безопасности. В тестах совместимости с Laravel 10–11 для отдельных устаревших зависимостей действуют точечные исключения. Предупреждения по этим зависимостям видны в аудите. См. [сроки поддержки PHP](https://www.php.net/supported-versions.php) и [политику поддержки Laravel](https://laravel.com/docs/13.x/releases).

## Получите ключи

Создайте капчу в Yandex Cloud и добавьте домены, на которых будет работать виджет. **Ключ клиента** укажите в HTML страницы, а **ключ сервера** храните в окружении приложения. Для проверки формы этих ключей достаточно. IAM- или OAuth-токен понадобится для работы с API управления. См. [ключи капчи](https://yandex.cloud/ru/docs/smartcaptcha/concepts/keys) и [проверку домена](https://yandex.cloud/ru/docs/smartcaptcha/concepts/domain-validation).

## Чистый PHP

Разместите виджет внутри формы. Тогда поле `smart-token`, которое создаёт виджет, уйдёт на сервер вместе с остальными данными. Пример для `public/contact.html`.

```html
<form method="post" action="/contact.php">
    <label for="message">Сообщение</label>
    <textarea id="message" name="message" required></textarea>

    <div class="smart-captcha" data-sitekey="YOUR_PUBLIC_CLIENT_KEY"></div>
    <button type="submit">Отправить</button>
</form>

<script src="https://smartcaptcha.cloud.yandex.ru/captcha.js" defer></script>
```

Установите `YANDEX_SMARTCAPTCHA_SECRET_KEY` в окружении PHP и сохраните обработчик в `public/contact.php`. В примере каталог `vendor/` находится на уровень выше `public/`.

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
    exit('Пройдите капчу.');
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
    exit('Проверка капчи недоступна. Попробуйте позже.');
}

if (!$result->isValid()) {
    http_response_code(422);
    exit('Пройдите капчу заново.');
}

// Проверьте сообщение и обработайте отправку формы.
echo 'Капча пройдена.';
```

Аргумент IP принимает IPv4, IPv6 или `null`. Если приложение стоит за обратным прокси, используйте IP, полученный через настроенные trusted proxies. Полный пример со сбросом виджета и обработкой истечения токена есть в [HTML-форме](examples/frontend-widget.html) и [PHP-обработчике](examples/basic-validation.php).

## Laravel

Laravel автоматически подключает Service Provider через Composer. Добавьте ключи в `.env`. Если приложению нужна дополнительная проверка хоста, укажите точные имена в `YANDEX_SMARTCAPTCHA_EXPECTED_HOSTS`. Яндекс продолжит сверять домены со списком в настройках капчи.

```dotenv
YANDEX_SMARTCAPTCHA_CLIENT_KEY=your-public-client-key
YANDEX_SMARTCAPTCHA_SECRET_KEY=your-private-server-key
YANDEX_SMARTCAPTCHA_EXPECTED_HOSTS=example.com,www.example.com
```

В Blade-форме добавьте `@csrf` и передайте `{{ config('smartcaptcha.client_key') }}` в атрибут виджета `data-sitekey`. Отправьте форму на защищённый маршрут, а в его обработчике добавьте `SmartCaptchaRule` к обычным правилам валидации.

```php
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Tigusigalpa\YandexSmartCaptcha\Laravel\Rules\SmartCaptchaRule;

Route::post('/contact', function (Request $request) {
    $validated = $request->validate([
        'message' => ['required', 'string', 'max:1000'],
        'smart-token' => ['bail', 'required', 'string', new SmartCaptchaRule()],
    ]);

    // Передайте $validated['message'] обработчику формы.
    return response()->noContent();
})->name('contact.submit');
```

Те же правила можно вынести в Form Request. IP берётся из запроса Laravel с учётом trusted proxies, а сообщения об ошибках доступны на русском и английском. Если Laravel при ошибке перенаправляет обратно к форме, добавьте `smart-token` в список полей, исключённых из flash-данных. См. [Blade-форму](examples/laravel-blade-view.blade.php), [контроллер](examples/laravel-controller.php) и [Form Request](examples/SmartCaptchaRule.php).

Чтобы настроить пакет через `config/smartcaptcha.php`, опубликуйте конфигурацию. Если на сервере включён кеш конфигурации, пересоберите его после изменения настроек.

```sh
php artisan vendor:publish --tag=smartcaptcha-config
php artisan config:cache
```

### Настройки

| Переменная окружения | Назначение | По умолчанию |
| --- | --- | --- |
| `YANDEX_SMARTCAPTCHA_CLIENT_KEY` | Публичный ключ для виджета | Пусто |
| `YANDEX_SMARTCAPTCHA_SECRET_KEY` | Секретный ключ серверной проверки | Пусто |
| `YANDEX_SMARTCAPTCHA_EXPECTED_HOSTS` | Дополнительный список хостов для правила Laravel | Пусто |
| `YANDEX_SMARTCAPTCHA_IAM_TOKEN` | IAM-токен для API управления | Пусто |
| `YANDEX_SMARTCAPTCHA_OAUTH_TOKEN` | OAuth-токен для получения IAM-токена | Пусто |
| `YANDEX_SMARTCAPTCHA_FOLDER_ID` | Идентификатор каталога для кода приложения | Пусто |
| `YANDEX_SMARTCAPTCHA_TIMEOUT` | Таймаут запросов к API управления и IAM, секунды | `30` |
| `YANDEX_SMARTCAPTCHA_VALIDATION_TIMEOUT` | Таймаут проверки токена, секунды | `10` |
| `YANDEX_SMARTCAPTCHA_CONNECT_TIMEOUT` | Таймаут подключения cURL, секунды | `5` |
| `YANDEX_SMARTCAPTCHA_OPERATION_TIMEOUT` | Лимит ожидания асинхронной операции, секунды | `30` |
| `YANDEX_SMARTCAPTCHA_POLL_INTERVAL` | Интервал опроса операции, секунды | `0.5` |
| `YANDEX_SMARTCAPTCHA_LOGGING` | Логирование HTTP-запросов SDK | `false` |
| `YANDEX_SMARTCAPTCHA_LOG_CHANNEL` | Канал логирования в Laravel | `stack` |

Допустимые имена можно задать через запятую в `.env` или массивом в опубликованном конфиге. Правило сравнивает хосты целиком, приводит ASCII-регистр к нижнему, убирает одну завершающую точку и допустимый суффикс порта. Укажите каждый разрешённый поддомен отдельно. Для международных доменов используйте punycode.

## Срок действия токена и ошибки проверки

Токен действует пять минут и проверяется один раз. После попытки отправки, которая могла дойти до сервера, сбросьте виджет и получите новый токен. Это относится и к сетевой ошибке AJAX, и к возврату формы с ошибками валидации. Для одной отправки выберите один способ серверной проверки. Исключите токены из логов, flash-данных и кеша. См. [серверную проверку](https://yandex.cloud/ru/docs/smartcaptcha/concepts/validation).

| Результат SDK | Что делать в приложении |
| --- | --- |
| `isValid()` вернул `true` | Яндекс вернул `ok` и корректный непустой хост. Продолжайте обработку запроса. |
| `isValid()` вернул `false` | Отклоните отправку и предложите пройти капчу заново. Сюда относятся отрицательный результат и ответы без пригодного для проверки хоста. |
| Выброшено `SmartCaptchaException` | Проверка сорвалась из-за сети, HTTP-ошибки, конфигурации или некорректного ответа сервиса. При необходимости запишите сообщение исключения в лог и покажите пользователю общее сообщение об ошибке. |

При сбое SDK отклоняет проверку и оставляет решение о повторной попытке приложению. Поле `ValidationResult::$message` содержит диагностический текст провайдера. Исключите его из логов и ответов приложения.

В невидимом режиме обработчик отправки вызывает `smartCaptcha.execute(widgetId)`, а callback успешной проверки отправляет форму. Серверный код одинаков для видимого и невидимого виджетов. См. [методы виджета](https://yandex.cloud/ru/docs/smartcaptcha/concepts/widget-methods) и [невидимую капчу](https://yandex.cloud/ru/docs/smartcaptcha/concepts/invisible-captcha).

## Если проверка не проходит

| Симптом | Что проверить |
| --- | --- |
| В запросе нет `smart-token` | Виджет должен быть внутри отправляемой формы. Для невидимой капчи дождитесь callback перед отправкой. |
| Первая отправка прошла, повторная отклоняется | Сбросьте виджет после предыдущей попытки. Для каждой отправки нужен свежий токен. |
| Проверка перестала работать после деплоя | Убедитесь, что клиентский и серверный ключи относятся к одной капче. Если Laravel кеширует конфигурацию, пересоберите кеш после обновления окружения. |
| Форма работает только на одном из хостов | Сверьте хост из ответа Яндекса с доменами в консоли Yandex Cloud и списком Laravel. Отдельно проверьте `www` и поддомены тестовой среды. |
| Пользователь видит «Проверка капчи недоступна» | Посмотрите сообщение исключения SDK в логах. Проверьте подключение к API, таймауты и настройки ключа сервера. |

## Управление капчами

Клиент управления пригодится, если капчу нужно создать или настроить из скрипта деплоя. Передайте готовый IAM-токен через `setIamToken()` или OAuth-токен в параметр `oauthToken` конструктора. При первом обращении к API SDK обменяет OAuth-токен на IAM. В Laravel токен IAM из конфигурации имеет приоритет, а вызов сеттера меняет учётные данные в пределах текущего HTTP-запроса или задачи очереди. См. [аутентификацию API](https://yandex.cloud/ru/docs/smartcaptcha/api-ref/authentication).

```php
use Tigusigalpa\YandexSmartCaptcha\DTO\CaptchaInfo;
use Tigusigalpa\YandexSmartCaptcha\SmartCaptchaClient;

$client = (new SmartCaptchaClient())->setIamToken($iamToken);

$captchas = $client->listCaptchas($folderId)['captchas'];
$captcha = $client->getCaptcha($captchaId);

// Запустите обновление и сохраните ID операции, чтобы проверить статус позже.
$operation = $client->updateCaptchaAsync($captcha->id, ['deletionProtection' => true]);
$updated = CaptchaInfo::fromArray($client->waitForOperation($operation)->result());
```

`createCaptcha()` и `updateCaptcha()` ждут готовности ресурса. Методы с суффиксом `Async` возвращают идентификатор операции сразу. `deleteCaptcha()` сразу возвращает массив операции, а `deleteCaptchaAsync()` — объект `Operation`. Для проверки статуса используйте `getOperation()`, для запроса отмены — `cancelOperation()`. Если время ожидания вышло, идентификатор из `OperationTimeoutException::$operationId` можно использовать для повторной проверки статуса.

`updateCaptcha()` строит маску по переданным полям. Для сброса к значению API по умолчанию передайте `null` или включите поле в явную маску и пропустите значение. SDK сохраняет `false` и пустые массивы. `listCaptchas()` возвращает все ресурсы каталога одним ответом. Устаревшие параметры пагинации не влияют на результат, а `nextPageToken` всегда равен `null`.

`getSecretKey($captchaId)->serverKey` возвращает серверный ключ капчи. Храните его как секрет. Полный список методов и ссылки на документацию есть в [матрице API](docs/api-coverage.md).

## Разработка

```sh
composer install
composer test
composer phpstan
composer cs-check
composer audit
composer test:coverage
```

CodeQL проверяет workflow GitHub Actions и JavaScript в HTML-примере. PHPStan анализирует PHP-код SDK, а Composer Audit проверяет зависимости.

Тесты используют заданные в фикстурах HTTP-ответы. Для запуска одной группы используйте `composer test:unit` или `composer test:integration`. Для локального измерения покрытия нужен Xdebug или PCOV. См. [гайд по обновлению](docs/UPGRADE.md), [историю изменений](CHANGELOG.md), [отчёт аудита](docs/CODE_REVIEW_REPORT.md) и [лицензию MIT](LICENSE).
