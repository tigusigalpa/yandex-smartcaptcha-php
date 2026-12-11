<?php

declare(strict_types=1);

namespace Tigusigalpa\YandexSmartCaptcha\Exceptions;

class OperationTimeoutException extends SmartCaptchaException
{
    public function __construct(public readonly string $operationId)
    {
        parent::__construct('SmartCaptcha operation did not complete before the polling deadline.');
    }
}
