<?php

declare(strict_types=1);

namespace Tigusigalpa\YandexSmartCaptcha\Tests\Integration;

use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Bootstrap\LoadConfiguration;
use Illuminate\Foundation\PackageManifest;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Orchestra\Testbench\TestCase;
use Tigusigalpa\YandexSmartCaptcha\Exceptions\AuthenticationException;
use Tigusigalpa\YandexSmartCaptcha\Exceptions\ConfigurationException;
use Tigusigalpa\YandexSmartCaptcha\Laravel\Facades\SmartCaptcha;
use Tigusigalpa\YandexSmartCaptcha\Laravel\Rules\SmartCaptchaRule;
use Tigusigalpa\YandexSmartCaptcha\Laravel\SmartCaptchaServiceProvider;
use Tigusigalpa\YandexSmartCaptcha\SmartCaptchaClient;

class LaravelIntegrationTest extends TestCase
{
    private array $history = [];

    protected function getPackageProviders($app): array
    {
        return [SmartCaptchaServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('logging.default', 'null');
    }

    private function useValidationResponses(Response ...$responses): void
    {
        $stack = HandlerStack::create(new MockHandler($responses));
        $stack->push(Middleware::history($this->history));
        $this->app->instance(SmartCaptchaClient::class, new SmartCaptchaClient(
            validationClient: new Client(['handler' => $stack])
        ));
    }

    public function testContainerAliasAndFacadeUseTheSameScope(): void
    {
        $first = $this->app->make(SmartCaptchaClient::class);
        self::assertSame($first, $this->app->make('smartcaptcha'));
        self::assertSame($first, SmartCaptcha::getFacadeRoot());
        self::assertSame($first, SmartCaptcha::setIamToken('scope-iam'));
        $this->app->forgetScopedInstances();

        $second = $this->app->make(SmartCaptchaClient::class);
        self::assertNotSame($first, $second);
        self::assertSame($second, SmartCaptcha::getFacadeRoot());
        self::assertFalse($second->__debugInfo()['authenticated']);
        $this->expectException(AuthenticationException::class);
        $second->getCaptcha('example-id');
    }

    public function testConfigDefaultsPublishingAndStandaloneCredentials(): void
    {
        $config = $this->app->make(Repository::class);
        self::assertSame(10, (int) $config->get('smartcaptcha.http.validation_timeout'));
        $published = ServiceProvider::pathsToPublish(SmartCaptchaServiceProvider::class, 'smartcaptcha-config');
        self::assertSame([config_path('smartcaptcha.php')], array_values($published));

        $config->set('smartcaptcha.http', ['timeout' => 12]);
        (new SmartCaptchaServiceProvider($this->app))->register();
        self::assertSame(12, $config->get('smartcaptcha.http.timeout'));
        self::assertSame(10, (int) $config->get('smartcaptcha.http.validation_timeout'));
        self::assertFalse($this->app->make(SmartCaptchaClient::class)->__debugInfo()['authenticated']);

        $this->app->forgetScopedInstances();
        $config->set('smartcaptcha.iam_token', 'example-iam');
        $config->set('smartcaptcha.oauth_token', 'example-oauth');
        self::assertTrue(SmartCaptcha::getFacadeRoot()->__debugInfo()['authenticated']);
    }

    public function testRejectsInvalidTimeoutConfiguration(): void
    {
        $this->app['config']->set('smartcaptcha.http.timeout', 'invalid');
        $this->expectException(ConfigurationException::class);
        $this->app->make(SmartCaptchaClient::class);
    }

    public function testPackageManifestDiscoversProviderAndAlias(): void
    {
        $root = sys_get_temp_dir() . '/smartcaptcha-discovery-' . Str::random();
        $files = new Filesystem();
        $files->ensureDirectoryExists($root . '/vendor/composer');
        $metadata = json_decode((string) file_get_contents(__DIR__ . '/../../composer.json'), true);

        try {
            $files->put($root . '/vendor/composer/installed.json', json_encode(
                ['packages' => [['name' => $metadata['name'], 'extra' => $metadata['extra']]]],
                JSON_THROW_ON_ERROR
            ));
            $manifest = new PackageManifest($files, $root, $root . '/packages.php');
            self::assertSame([SmartCaptchaServiceProvider::class], $manifest->providers());
            self::assertSame(['SmartCaptcha' => SmartCaptcha::class], $manifest->aliases());
        } finally {
            $files->deleteDirectory($root);
        }
    }

    public function testProviderUsesCachedConfiguration(): void
    {
        $path = sys_get_temp_dir() . '/smartcaptcha-config-' . Str::random() . '.php';
        $original = $_ENV['APP_CONFIG_CACHE'] ?? null;
        // Laravel recognizes cache overrides starting with a directory separator.
        $_ENV['APP_CONFIG_CACHE'] = PHP_OS_FAMILY === 'Windows' ? substr($path, 2) : $path;

        try {
            $this->app['config']->set('smartcaptcha.http.timeout', 17);
            $cache = $this->app['config']->all();
            file_put_contents($path, '<?php return ' . var_export($cache, true) . ';');
            $this->app['config']->set('smartcaptcha.http.timeout', 99);

            (new LoadConfiguration())->bootstrap($this->app);
            self::assertTrue($this->app->configurationIsCached());
            (new SmartCaptchaServiceProvider($this->app))->register();
            self::assertSame(17, $this->app['config']->get('smartcaptcha.http.timeout'));
        } finally {
            if ($original === null) {
                unset($_ENV['APP_CONFIG_CACHE']);
            } else {
                $_ENV['APP_CONFIG_CACHE'] = $original;
            }
            if (is_file($path)) {
                unlink($path);
            }
        }
    }

    public function testFormRequestChecksAllowedHostAndDoesNotUseTheIncomingHost(): void
    {
        $this->app['config']->set('smartcaptcha.secret_key', 'example-secret');
        $this->app['config']->set('smartcaptcha.expected_hosts', ' Example.com., www.example.net ');
        $this->useValidationResponses(
            new Response(200, [], '{"status":"ok","host":"EXAMPLE.com:8443"}'),
            new Response(200, [], '{"status":"ok","host":"sub.example.com"}')
        );
        $this->app['router']->post(
            '/smartcaptcha-form',
            static fn (CaptchaFormRequest $request): array => ['ok' => true]
        );

        $this->postJson('/smartcaptcha-form', ['smart-token' => 'first-token'], [
            'Host' => 'unrelated.example',
        ])->assertOk()->assertJson(['ok' => true]);
        $this->postJson('/smartcaptcha-form', ['smart-token' => 'second-token'], [
            'Host' => 'sub.example.com',
        ])->assertUnprocessable()->assertJsonValidationErrors(['smart-token']);
        $this->postJson('/smartcaptcha-form', ['smart-token' => []])
            ->assertUnprocessable()->assertJsonValidationErrors(['smart-token']);

        self::assertCount(2, $this->history);
        parse_str((string) $this->history[0]['request']->getBody(), $form);
        self::assertSame('example-secret', $form['secret']);
        self::assertSame('127.0.0.1', $form['ip']);
    }

    public function testRuleUsesLocalizedFailuresAndRejectsUpstreamErrors(): void
    {
        $this->app->setLocale('ru');
        $this->app['config']->set('smartcaptcha.secret_key', 'example-secret');
        $this->app['config']->set('smartcaptcha.expected_hosts', ['example.com']);
        $this->useValidationResponses(
            new Response(200, [], '{"status":"ok","host":""}'),
            new Response(503, [], '{"message":"raw-sensitive-response"}')
        );
        $factory = $this->app['validator'];

        $rule = new SmartCaptchaRule($this->app->make(SmartCaptchaClient::class));
        $typeError = $factory->make(['token' => 12], ['token' => [$rule]]);
        self::assertSame(trans('smartcaptcha::validation.failed'), $typeError->errors()->first('token'));

        $invalid = $factory->make(['token' => 'token'], ['token' => [$rule]]);
        self::assertSame(trans('smartcaptcha::validation.failed'), $invalid->errors()->first('token'));

        $unavailable = $factory->make(['token' => 'token'], ['token' => [$rule]]);
        self::assertSame(trans('smartcaptcha::validation.unavailable'), $unavailable->errors()->first('token'));
        self::assertStringNotContainsString('raw-sensitive-response', $unavailable->errors()->first('token'));
        self::assertCount(2, $this->history);
    }

    public function testRuleRejectsMisconfigurationBeforeSendingToken(): void
    {
        $this->useValidationResponses();
        $factory = $this->app['validator'];

        $missingKey = $factory->make(['token' => 'token'], ['token' => [new SmartCaptchaRule()]]);
        self::assertSame(trans('smartcaptcha::validation.unavailable'), $missingKey->errors()->first('token'));

        $this->app['config']->set('smartcaptcha.secret_key', 'example-secret');
        $this->app['config']->set('smartcaptcha.expected_hosts', ['*.example.com']);
        $invalidHost = $factory->make(['token' => 'token'], ['token' => [new SmartCaptchaRule()]]);
        self::assertSame(trans('smartcaptcha::validation.unavailable'), $invalidHost->errors()->first('token'));

        $this->app['config']->set('smartcaptcha.expected_hosts', true);
        $invalidType = $factory->make(['token' => 'token'], ['token' => [new SmartCaptchaRule()]]);
        self::assertSame(trans('smartcaptcha::validation.unavailable'), $invalidType->errors()->first('token'));

        self::assertSame([], $this->history);
    }
}
