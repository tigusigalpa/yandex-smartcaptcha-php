<?php

declare(strict_types=1);

namespace Tigusigalpa\YandexSmartCaptcha\DTO;

use Tigusigalpa\YandexSmartCaptcha\Exceptions\InvalidResponseException;
use Tigusigalpa\YandexSmartCaptcha\Exceptions\OperationFailedException;

final class Operation
{
    /**
     * @param array<string, mixed>|null $response
     * @param array<string, mixed>|null $error
     * @param array<string, mixed> $data
     */
    private function __construct(
        public readonly string $id,
        public readonly bool $done,
        public readonly ?array $response,
        public readonly ?array $error,
        private readonly array $data
    ) {
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        $id = $data['id'] ?? null;
        $done = array_key_exists('done', $data) ? $data['done'] : false;
        $response = $data['response'] ?? null;
        $error = $data['error'] ?? null;

        if (
            !is_string($id) || trim($id) === '' || !is_bool($done)
            || ($response !== null && (!is_array($response) || ($response !== [] && array_is_list($response))))
            || ($error !== null && (!is_array($error) || !is_int($error['code'] ?? null)))
            || ($response !== null && (!$done || $error !== null))
            || ($done && $response === null && $error === null)
        ) {
            throw new InvalidResponseException('SmartCaptcha returned an invalid operation.');
        }

        /** @var array<string, mixed>|null $response */
        /** @var array<string, mixed>|null $error */
        return new self($id, $done, $response, $error, $data);
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return $this->data;
    }

    /** @return array<string, mixed> */
    public function result(): array
    {
        if ($this->error !== null) {
            $code = $this->error['code'] ?? 0;
            throw new OperationFailedException($this->id, is_int($code) ? $code : 0);
        }

        if (!$this->done || $this->response === null) {
            throw new InvalidResponseException('SmartCaptcha operation has no completed result.');
        }

        return $this->response;
    }
}
