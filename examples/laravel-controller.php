<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Tigusigalpa\YandexSmartCaptcha\Laravel\Rules\SmartCaptchaRule;

class ContactController extends Controller
{
    public function show(): View
    {
        return view('contact', ['clientKey' => config('smartcaptcha.client_key')]);
    }

    public function submit(Request $request): RedirectResponse
    {
        $request->validate([
            'email' => ['required', 'email'],
            'message' => ['required', 'string', 'max:1000'],
            'smart-token' => ['bail', 'required', 'string', new SmartCaptchaRule()],
        ]);

        // Process the protected contact form.
        return back()->with('success', 'Your message has been received.');
    }
}
