<?php

declare(strict_types=1);

use Tigusigalpa\YandexSmartCaptcha\DTO\CaptchaInfo;
use Tigusigalpa\YandexSmartCaptcha\Exceptions\OperationTimeoutException;
use Tigusigalpa\YandexSmartCaptcha\Exceptions\SmartCaptchaException;
use Tigusigalpa\YandexSmartCaptcha\SmartCaptchaClient;

require __DIR__ . '/../vendor/autoload.php';

$folderId = (string) getenv('YANDEX_SMARTCAPTCHA_FOLDER_ID');
$iamToken = getenv('YANDEX_SMARTCAPTCHA_IAM_TOKEN');
$client = new SmartCaptchaClient(oauthToken: getenv('YANDEX_SMARTCAPTCHA_OAUTH_TOKEN') ?: null);

try {
    if ($iamToken !== false && $iamToken !== '') {
        $client->setIamToken($iamToken);
    }

    $operation = $client->createCaptchaAsync($folderId, 'example-captcha', [
        'allowedSites' => ['example.com'],
        'complexity' => 'MEDIUM',
        'preCheckType' => 'CHECKBOX',
        'challengeType' => 'IMAGE_TEXT',
    ]);
    $captcha = CaptchaInfo::fromArray($client->waitForOperation($operation)->result());
    printf("Created %s (%s)\n", $captcha->name, $captcha->id);

    $updated = $client->updateCaptcha($captcha->id, ['deletionProtection' => true]);
    printf("Deletion protection for %s is %s\n", $updated->id, $updated->deletionProtection ? 'on' : 'off');

    $captchas = $client->listCaptchas($folderId)['captchas'];
    printf("Found %d CAPTCHA resources\n", count($captchas));
} catch (OperationTimeoutException $exception) {
    fprintf(STDERR, "Operation %s did not finish within the polling deadline.\n", $exception->operationId);
    exit(1);
} catch (SmartCaptchaException $exception) {
    fwrite(STDERR, $exception->getMessage() . PHP_EOL);
    exit(1);
}
