<?php

declare(strict_types=1);

namespace Tigusigalpa\YandexSmartCaptcha\DTO;

use Tigusigalpa\YandexSmartCaptcha\Exceptions\InvalidResponseException;
use Tigusigalpa\YandexSmartCaptcha\Support\Hostname;

class ValidationResult
{
    public function __construct(
        public readonly string $status,
        public readonly ?string $message = null,
        public readonly ?string $host = null
    ) {
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        $status = $data['status'] ?? null;
        $message = $data['message'] ?? null;
        $host = $data['host'] ?? null;

        if (
            ($status !== 'ok' && $status !== 'failed')
            || ($message !== null && !is_string($message))
            || ($host !== null && (!is_string($host) || ($host !== '' && Hostname::normalize($host) === null)))
        ) {
            throw new InvalidResponseException('SmartCaptcha returned an invalid validation result.');
        }

        return new self($status, $message, $host);
    }

    public function isValid(): bool
    {
        return $this->status === 'ok' && $this->host !== null && Hostname::normalize($this->host) !== null;
    }

    /** @return array{status: string, message?: string, host?: string} */
    public function toArray(): array
    {
        return array_filter([
            'status' => $this->status,
            'message' => $this->message,
            'host' => $this->host,
        ], static fn (?string $value): bool => $value !== null);
    }
}
