<?php

declare(strict_types=1);

namespace Tigusigalpa\YandexSmartCaptcha\DTO;

use JsonSerializable;
use LogicException;
use Tigusigalpa\YandexSmartCaptcha\Exceptions\InvalidResponseException;

class SecretKey implements JsonSerializable
{
    public function __construct(#[\SensitiveParameter] public readonly string $serverKey)
    {
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(#[\SensitiveParameter] array $data): self
    {
        $key = $data['serverKey'] ?? $data['server_key'] ?? null;
        if (!is_string($key) || trim($key) === '') {
            throw new InvalidResponseException('SmartCaptcha response is missing its server key.');
        }

        return new self($key);
    }

    /** @return array{serverKey: string} */
    public function toArray(): array
    {
        return ['serverKey' => $this->serverKey];
    }

    /** @return array{serverKey: string} */
    public function __debugInfo(): array
    {
        return ['serverKey' => '[redacted]'];
    }

    /** @return array{serverKey: string} */
    public function jsonSerialize(): array
    {
        return $this->__debugInfo();
    }

    /** @return never */
    public function __serialize(): array
    {
        throw new LogicException('Export the SmartCaptcha server key explicitly.');
    }
}
