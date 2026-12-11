<?php

declare(strict_types=1);

namespace Tigusigalpa\YandexSmartCaptcha\Exceptions;

class OperationFailedException extends SmartCaptchaException
{
    public function __construct(public readonly string $operationId, int $statusCode)
    {
        parent::__construct('SmartCaptcha operation failed.', $statusCode);
    }
}
