<?php

declare(strict_types=1);

namespace Tigusigalpa\YandexSmartCaptcha\Tests\Integration;

use Illuminate\Foundation\Http\FormRequest;
use Tigusigalpa\YandexSmartCaptcha\Laravel\Rules\SmartCaptchaRule;

class CaptchaFormRequest extends FormRequest
{
    public function rules(): array
    {
        return ['smart-token' => ['bail', 'required', 'string', new SmartCaptchaRule()]];
    }
}
