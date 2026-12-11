<?php

declare(strict_types=1);

namespace Tigusigalpa\YandexSmartCaptcha\Laravel\Facades;

use Illuminate\Support\Facades\Facade;
use Tigusigalpa\YandexCloudClient\Auth\IamTokenManager;
use Tigusigalpa\YandexSmartCaptcha\DTO\CaptchaInfo;
use Tigusigalpa\YandexSmartCaptcha\DTO\Operation;
use Tigusigalpa\YandexSmartCaptcha\DTO\SecretKey;
use Tigusigalpa\YandexSmartCaptcha\DTO\ValidationResult;
use Tigusigalpa\YandexSmartCaptcha\SmartCaptchaClient;

/**
 * @phpstan-type CaptchaList array{captchas: list<CaptchaInfo>, nextPageToken: null}
 *
 * @method static ValidationResult validate(string $token, string $secret, ?string $ip = null)
 * @method static CaptchaInfo createCaptcha(string $folderId, string $name, array<string, mixed> $options = [])
 * @method static Operation createCaptchaAsync(string $folderId, string $name, array<string, mixed> $options = [])
 * @method static CaptchaInfo getCaptcha(string $captchaId)
 * @method static CaptchaList listCaptchas(string $folderId, int $pageSize = 100, ?string $pageToken = null)
 * @method static CaptchaInfo updateCaptcha(string $captchaId, array<string, mixed> $updates)
 * @method static Operation updateCaptchaAsync(string $captchaId, array<string, mixed> $updates)
 * @method static array<string, mixed> deleteCaptcha(string $captchaId)
 * @method static Operation deleteCaptchaAsync(string $captchaId)
 * @method static SecretKey getSecretKey(string $captchaId)
 * @method static Operation getOperation(string $operationId)
 * @method static Operation cancelOperation(string $operationId)
 * @method static Operation waitForOperation(Operation|string $operation)
 * @method static SmartCaptchaClient setIamToken(string $iamToken)
 * @method static SmartCaptchaClient setOAuthToken(string $oauthToken)
 * @method static SmartCaptchaClient setTokenManager(IamTokenManager $tokenManager)
 *
 * @see SmartCaptchaClient
 */
class SmartCaptcha extends Facade
{
    protected static $cached = false;

    protected static function getFacadeAccessor(): string
    {
        return 'smartcaptcha';
    }
}
