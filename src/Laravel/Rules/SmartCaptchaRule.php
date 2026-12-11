<?php

declare(strict_types=1);

namespace Tigusigalpa\YandexSmartCaptcha\Laravel\Rules;

use Closure;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\Request;
use Tigusigalpa\YandexSmartCaptcha\Exceptions\ConfigurationException;
use Tigusigalpa\YandexSmartCaptcha\Exceptions\SmartCaptchaException;
use Tigusigalpa\YandexSmartCaptcha\SmartCaptchaClient;
use Tigusigalpa\YandexSmartCaptcha\Support\Hostname;

class SmartCaptchaRule implements ValidationRule
{
    public function __construct(private ?SmartCaptchaClient $client = null)
    {
    }

    /** @param Closure(string): \Illuminate\Translation\PotentiallyTranslatedString $fail */
    public function validate(string $attribute, #[\SensitiveParameter] mixed $value, Closure $fail): void
    {
        if (!is_string($value) || trim($value) === '') {
            $fail('smartcaptcha::validation.failed')->translate();
            return;
        }

        try {
            $config = app(Repository::class);
            $secret = $config->get('smartcaptcha.secret_key');
            if (!is_string($secret) || trim($secret) === '') {
                throw new ConfigurationException('The SmartCaptcha server key must be configured.');
            }

            $hosts = $this->expectedHosts($config->get('smartcaptcha.expected_hosts', []));
            $client = $this->client ?? app(SmartCaptchaClient::class);
            $result = $client->validate($value, $secret, app(Request::class)->ip());

            if (
                !$result->isValid()
                || ($hosts !== [] && !in_array(Hostname::normalize($result->host ?? ''), $hosts, true))
            ) {
                $fail('smartcaptcha::validation.failed')->translate();
            }
        } catch (SmartCaptchaException $exception) {
            report($exception);
            $fail('smartcaptcha::validation.unavailable')->translate();
        }
    }

    /** @return list<string> */
    private function expectedHosts(mixed $hosts): array
    {
        if (is_string($hosts)) {
            $hosts = trim($hosts) === '' ? [] : explode(',', $hosts);
        }
        if (!is_array($hosts)) {
            throw new ConfigurationException('Expected SmartCaptcha hosts must be an array or comma-separated names.');
        }

        $normalized = [];
        foreach ($hosts as $host) {
            $name = is_string($host) ? Hostname::normalize(trim($host)) : null;
            if ($name === null) {
                throw new ConfigurationException('An expected SmartCaptcha host is invalid.');
            }
            $normalized[] = $name;
        }

        return $normalized;
    }
}
