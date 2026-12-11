<?php

declare(strict_types=1);

use Composer\InstalledVersions;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use Tigusigalpa\YandexSmartCaptcha\SmartCaptchaClient;

require $argv[1];

if (InstalledVersions::isInstalled('laravel/framework') || InstalledVersions::isInstalled('illuminate/support')) {
    throw new RuntimeException('Unexpected Laravel runtime dependency.');
}

$handler = HandlerStack::create(new MockHandler([
    new Response(200, [], '{"status":"ok","host":"example.com"}'),
    new Response(200, [], '{"status":"ok","host":""}'),
]));
$client = new SmartCaptchaClient(validationClient: new Client(['handler' => $handler]));
if (!$client->validate('example-token', 'example-secret')->isValid()) {
    throw new RuntimeException('Standalone validation failed.');
}

if ($client->validate('another-example-token', 'example-secret')->isValid()) {
    throw new RuntimeException('An unverified result was accepted.');
}

echo 'Standalone validation passed without Laravel.', PHP_EOL;
