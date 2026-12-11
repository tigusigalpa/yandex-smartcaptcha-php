<?php

declare(strict_types=1);

use Tigusigalpa\YandexSmartCaptcha\Exceptions\SmartCaptchaException;
use Tigusigalpa\YandexSmartCaptcha\SmartCaptchaClient;

require __DIR__ . '/../vendor/autoload.php';

header('Content-Type: text/plain; charset=UTF-8');

$token = $_POST['smart-token'] ?? null;
$secret = getenv('YANDEX_SMARTCAPTCHA_SECRET_KEY');

if (!is_string($token) || trim($token) === '') {
    http_response_code(422);
    exit('Complete the CAPTCHA.');
}

try {
    $result = (new SmartCaptchaClient())->validate($token, (string) $secret, $_SERVER['REMOTE_ADDR'] ?? null);
} catch (SmartCaptchaException $exception) {
    error_log($exception->getMessage());
    http_response_code(503);
    exit('CAPTCHA verification is unavailable.');
}

if (!$result->isValid()) {
    http_response_code(422);
    exit('The CAPTCHA could not be verified.');
}

echo 'Verification passed.';
