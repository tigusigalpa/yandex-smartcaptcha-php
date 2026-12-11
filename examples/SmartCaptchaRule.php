<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Tigusigalpa\YandexSmartCaptcha\Laravel\Rules\SmartCaptchaRule;

class ContactRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'email' => ['required', 'email'],
            'message' => ['required', 'string', 'max:1000'],
            'smart-token' => ['bail', 'required', 'string', new SmartCaptchaRule()],
        ];
    }
}
