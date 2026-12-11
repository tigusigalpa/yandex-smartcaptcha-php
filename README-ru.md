# Yandex SmartCaptcha PHP Client/SDK/Library

![Yandex SmartCaptcha PHP Client/SDK/Library](https://i.postimg.cc/vT7SBrcC/yandex-smartcaptcha-php-laravel.jpg)

[English version](README.md)

Серверная проверка токенов Yandex SmartCaptcha в чистом PHP и Laravel. Клиент также управляет капчами и их асинхронными операциями.

## Установка

```
composer require tigusigalpa/yandex-smartcaptcha-php
```

| Платформа | Версии PHP в матрице CI |
| --- | --- |
| Чистый PHP | 8.1–8.5 |
| Laravel 10 | 8.1–8.3 |
| Laravel 11 | 8.2–8.4 |
| Laravel 12 | 8.2–8.5 |
| Laravel 13 | 8.3–8.5 |

Подключение Laravel опционально. PHP 8.1 и Laravel 10–11 уже вышли из поддержки безопасности. См. [сроки поддержки PHP](https://www.php.net/supported-versions.php) и [политику Laravel](https://laravel.com/docs/13.x/releases).

## Проверка токена

Создайте капчу в Yandex Cloud и задайте разрешённые домены. Публичный ключ используйте в виджете, серверный храните на сервере. IAM и OAuth нужны для управления ресурсами. См. [документацию по ключам](https://yandex.cloud/ru/docs/smartcaptcha/concepts/keys) и [пример для чистого PHP](examples/basic-validation.php).

```php
$client = new \Tigusigalpa\YandexSmartCaptcha\SmartCaptchaClient();

try {
    $result = $client->validate($token, $serverKey, $trustedClientIp);
    if ($result->isValid()) {
        // Обработайте защищённый запрос.
    }
} catch (\Tigusigalpa\YandexSmartCaptcha\Exceptions\SmartCaptchaException $exception) {
    // Запишите безопасное сообщение об ошибке и отклоните запрос.
}
```

Передавайте IPv4 или IPv6, полученный от сервера или через настроенные trusted proxies. Если IP недоступен или его нужно пропустить, передайте null. Для дополнительной проверки хоста в чистом PHP сравните нормализованный hostname из ответа Яндекса со значением из конфигурации приложения.

Одноразовый токен действует пять минут. После попытки отправки формы, которая могла израсходовать токен, сбросьте виджет и получите новый. Исключите токены из логов, flash-данных сессии и кеша.

[Пример HTML](examples/frontend-widget.html) показывает видимый виджет. [Пример Blade](examples/laravel-blade-view.blade.php) также поддерживает невидимый режим. В этом режиме обработчик отправки вызывает `smartCaptcha.execute(widgetId)`, а callback отправляет форму после получения токена. См. [методы виджета](https://yandex.cloud/ru/docs/smartcaptcha/concepts/widget-methods) и [невидимую капчу](https://yandex.cloud/ru/docs/smartcaptcha/concepts/invisible-captcha).

### Ошибки проверки

Для успешного результата SDK требует статус `ok` и корректный непустой hostname. При статусе `failed`, пустом или отсутствующем host метод `isValid()` возвращает false. Некорректный JSON, неизвестный статус, поля неверных типов, HTTP-ответы с кодом, отличным от 200, и сетевые сбои приводят к исключениям SDK. Сообщение сервиса доступно для диагностики. Исключите его из логов и ответов приложения.

Яндекс рекомендует обрабатывать HTTP-ошибки с приоритетом доступности и описывает пустой host как возможный признак сбоя. SDK и правило Laravel по умолчанию отклоняют такие проверки. SDK не повторяет запросы автоматически. См. [серверную проверку](https://yandex.cloud/ru/docs/smartcaptcha/concepts/validation).

## Laravel

Laravel автоматически обнаруживает Service Provider и Facade через Composer. При необходимости опубликуйте конфигурацию.

```
php artisan vendor:publish --tag=smartcaptcha-config
php artisan config:cache
```

Заполните `YANDEX_SMARTCAPTCHA_CLIENT_KEY` и `YANDEX_SMARTCAPTCHA_SECRET_KEY`. Добавьте правило в контроллер или Form Request.

```php
use Tigusigalpa\YandexSmartCaptcha\Laravel\Rules\SmartCaptchaRule;

$request->validate([
    'smart-token' => ['bail', 'required', 'string', new SmartCaptchaRule()],
]);
```

Правило использует IP из запроса Laravel с учётом trusted proxies, передаёт безопасные ошибки SDK обработчику исключений и возвращает локализованные сообщения. Если при ошибках HTML-форма перенаправляет обратно, добавьте `smart-token` в список полей, исключённых из flash-данных. Для дополнительной проверки укажите `YANDEX_SMARTCAPTCHA_EXPECTED_HOSTS`. Правило сравнивает имена целиком и учитывает нормализацию регистра ASCII, одной завершающей точки и допустимого порта. Для IDN используйте punycode. Добавляйте поддомены отдельно.

| Переменная | Назначение | По умолчанию |
| --- | --- | --- |
| `YANDEX_SMARTCAPTCHA_CLIENT_KEY` | Публичный ключ виджета | Пусто |
| `YANDEX_SMARTCAPTCHA_SECRET_KEY` | Ключ серверной проверки | Пусто |
| `YANDEX_SMARTCAPTCHA_EXPECTED_HOSTS` | Дополнительные допустимые хосты через запятую | Пусто |
| `YANDEX_SMARTCAPTCHA_IAM_TOKEN` | Bearer-токен API управления | Пусто |
| `YANDEX_SMARTCAPTCHA_OAUTH_TOKEN` | OAuth-токен для получения IAM-токена | Пусто |
| `YANDEX_SMARTCAPTCHA_FOLDER_ID` | Идентификатор каталога для кода приложения | Пусто |
| `YANDEX_SMARTCAPTCHA_TIMEOUT` | Таймаут API управления и IAM, секунды | 30 |
| `YANDEX_SMARTCAPTCHA_VALIDATION_TIMEOUT` | Таймаут проверки, секунды | 10 |
| `YANDEX_SMARTCAPTCHA_CONNECT_TIMEOUT` | Таймаут подключения cURL, секунды | 5 |
| `YANDEX_SMARTCAPTCHA_OPERATION_TIMEOUT` | Лимит ожидания операции, секунды | 30 |
| `YANDEX_SMARTCAPTCHA_POLL_INTERVAL` | Интервал опроса, секунды | 0.5 |
| `YANDEX_SMARTCAPTCHA_LOGGING` | Логи HTTP-слоя SDK | false |
| `YANDEX_SMARTCAPTCHA_LOG_CHANNEL` | Канал логирования HTTP-слоя | stack |

## Управление капчами

Передайте IAM-токен через `setIamToken()` или OAuth-токен через конструктор для получения IAM-токена при первом обращении с помощью `yandex-cloud-client-php`. Для сервисного аккаунта получите IAM-токен поддерживаемым способом и передавайте актуальное значение. В Laravel IAM-токен из конфигурации имеет приоритет, а вызовы сеттеров действуют в пределах запроса или задачи. См. [аутентификацию API](https://yandex.cloud/ru/docs/smartcaptcha/api-ref/authentication).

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

`createCaptcha()` и `updateCaptcha()` ждут итоговый ресурс. Для немедленного получения идентификатора операции используйте методы с суффиксом `Async`. `deleteCaptcha()` возвращает массив операции сразу, `deleteCaptchaAsync()` возвращает объект `Operation`. Получить, отменить или дождаться операции можно через `getOperation()`, `cancelOperation()` и `waitForOperation()`. Исключение таймаута содержит `operationId`. Проверьте статус по этому ID перед решением о повторной отправке изменения.

`updateCaptcha()` строит маску по переданным полям. Для сброса поля передайте `null` или включите его в явную маску и пропустите значение. Значения `false` и пустые массивы сохраняются. Яндекс возвращает весь список капч каталога. Устаревшие параметры пагинации не влияют на результат, а `nextPageToken` всегда равен null.

## Разработка

```
composer install
composer validate --strict
composer audit
composer test
composer phpstan
composer cs-check
composer test:coverage
```

Тесты используют ответы, заданные в фикстурах. Для измерения покрытия нужен Xdebug или PCOV. См. [покрытие API](docs/api-coverage.md), [гайд по обновлению](docs/UPGRADE.md), [отчёт аудита](docs/CODE_REVIEW_REPORT.md) и [историю изменений](CHANGELOG.md).
