<?php

declare(strict_types=1);

namespace Tigusigalpa\YandexSmartCaptcha\Laravel;

use GuzzleHttp\Client;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\Foundation\CachesConfiguration;
use Illuminate\Log\LogManager;
use Illuminate\Support\ServiceProvider;
use Psr\Log\LoggerInterface;
use Tigusigalpa\YandexSmartCaptcha\Exceptions\ConfigurationException;
use Tigusigalpa\YandexSmartCaptcha\SmartCaptchaClient;

class SmartCaptchaServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $path = __DIR__ . '/../../config/smartcaptcha.php';
        if (!$this->app instanceof CachesConfiguration || !$this->app->configurationIsCached()) {
            $config = $this->app->make(Repository::class);
            $current = $config->get('smartcaptcha', []);
            if (!is_array($current)) {
                throw new ConfigurationException('SmartCaptcha config must be an array.');
            }
            $config->set('smartcaptcha', array_replace_recursive(
                require $path,
                $current
            ));
        }

        $this->app->scoped(SmartCaptchaClient::class, function (Application $app): SmartCaptchaClient {
            $config = $app->make(Repository::class);
            $logger = null;
            if ($config->get('smartcaptcha.logging.enabled', false)) {
                $channel = $config->get('smartcaptcha.logging.channel');
                $logger = is_string($channel) && $channel !== ''
                    ? $app->make(LogManager::class)->channel($channel)
                    : $app->make(LoggerInterface::class);
            }

            $connectTimeout = self::seconds($config->get('smartcaptcha.http.connect_timeout', 5), 'connect_timeout');
            $managementTimeout = self::seconds($config->get('smartcaptcha.http.timeout', 30), 'timeout');
            $validationTimeout = self::seconds(
                $config->get('smartcaptcha.http.validation_timeout', 10),
                'validation_timeout'
            );
            $operationTimeout = self::seconds(
                $config->get('smartcaptcha.operations.timeout', 30),
                'operations.timeout'
            );
            $pollInterval = self::seconds(
                $config->get('smartcaptcha.operations.poll_interval', 0.5),
                'operations.poll_interval'
            );
            $iamToken = $config->get('smartcaptcha.iam_token');
            $oauthToken = $config->get('smartcaptcha.oauth_token');
            if (($iamToken !== null && !is_string($iamToken)) || ($oauthToken !== null && !is_string($oauthToken))) {
                throw new ConfigurationException('SmartCaptcha IAM and OAuth tokens must be strings.');
            }

            $client = new SmartCaptchaClient(
                oauthToken: $iamToken === null || $iamToken === '' ? $oauthToken : null,
                httpClient: new Client(['timeout' => $managementTimeout, 'connect_timeout' => $connectTimeout]),
                logger: $logger,
                validationClient: new Client(['timeout' => $validationTimeout, 'connect_timeout' => $connectTimeout]),
                operationTimeout: $operationTimeout,
                pollInterval: $pollInterval,
                authClient: new Client([
                    'timeout' => $managementTimeout,
                    'connect_timeout' => $connectTimeout,
                    'allow_redirects' => false,
                ])
            );

            if ($iamToken !== null && $iamToken !== '') {
                $client->setIamToken($iamToken);
            }

            return $client;
        });
        $this->app->alias(SmartCaptchaClient::class, 'smartcaptcha');
    }

    public function boot(): void
    {
        $this->loadTranslationsFrom(__DIR__ . '/../../lang', 'smartcaptcha');

        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__ . '/../../config/smartcaptcha.php' => config_path('smartcaptcha.php'),
            ], 'smartcaptcha-config');
        }
    }

    /** @return list<string> */
    public function provides(): array
    {
        return [SmartCaptchaClient::class, 'smartcaptcha'];
    }

    private static function seconds(mixed $value, string $setting): float
    {
        if (!is_numeric($value) || !is_finite((float) $value) || (float) $value < 0.001) {
            throw new ConfigurationException('SmartCaptcha timing setting must be at least 1 ms: ' . $setting);
        }

        return (float) $value;
    }
}
