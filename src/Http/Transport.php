<?php

declare(strict_types=1);

namespace Tigusigalpa\YandexSmartCaptcha\Http;

use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\BadResponseException;
use GuzzleHttp\Exception\GuzzleException;
use JsonException;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Tigusigalpa\YandexSmartCaptcha\Exceptions\AuthenticationException;
use Tigusigalpa\YandexSmartCaptcha\Exceptions\InvalidResponseException;
use Tigusigalpa\YandexSmartCaptcha\Exceptions\NotFoundException;
use Tigusigalpa\YandexSmartCaptcha\Exceptions\RateLimitException;
use Tigusigalpa\YandexSmartCaptcha\Exceptions\SmartCaptchaException;
use Tigusigalpa\YandexSmartCaptcha\Exceptions\TransportException;
use Tigusigalpa\YandexSmartCaptcha\Exceptions\ValidationException;

/** @internal */
final class Transport
{
    public function __construct(private LoggerInterface $logger)
    {
    }

    /**
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    public function request(
        ClientInterface $client,
        string $method,
        string $url,
        #[\SensitiveParameter] array $options
    ): array {
        $options += [
            'allow_redirects' => false,
            'http_errors' => false,
            'verify' => true,
            'debug' => false,
            'stream' => false,
            'auth' => null,
            'cookies' => false,
            'curl' => [],
        ];

        if (array_key_exists('json', $options)) {
            try {
                $options['body'] = json_encode($options['json'], JSON_THROW_ON_ERROR);
            } catch (JsonException) {
                throw new ValidationException('SmartCaptcha could not encode the HTTP request.');
            }
            unset($options['json']);
            $headers = is_array($options['headers'] ?? null) ? $options['headers'] : [];
            $options['headers'] = ['Content-Type' => 'application/json'] + $headers;
        }

        try {
            $response = $client->request($method, $url, $options);
        } catch (BadResponseException $exception) {
            $this->rejectStatus($exception->getResponse()->getStatusCode());
        } catch (GuzzleException | RuntimeException) {
            $this->logger->warning('SmartCaptcha transport failed.');
            throw new TransportException('SmartCaptcha transport failed.');
        }

        $status = $response->getStatusCode();
        if ($status !== 200) {
            $this->rejectStatus($status);
        }

        try {
            $body = (string) $response->getBody();
            $data = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException | RuntimeException) {
            throw new InvalidResponseException('SmartCaptcha returned an unreadable response.');
        }

        if (!is_array($data) || !str_starts_with(ltrim($body), '{')) {
            throw new InvalidResponseException('SmartCaptcha must return a JSON object.');
        }

        /** @var array<string, mixed> $data JSON object */
        return $data;
    }

    private function rejectStatus(int $status): never
    {
        $this->logger->warning('SmartCaptcha returned an HTTP error.', ['status_code' => $status]);
        $message = 'SmartCaptcha returned HTTP ' . $status . '.';

        throw match ($status) {
            400, 422 => new ValidationException($message, $status),
            401, 403 => new AuthenticationException($message, $status),
            404 => new NotFoundException($message, $status),
            429 => new RateLimitException($message, $status),
            408, 500, 502, 503, 504 => new TransportException($message, $status),
            default => new SmartCaptchaException($message, $status),
        };
    }
}
