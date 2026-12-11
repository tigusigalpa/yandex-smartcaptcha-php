<?php

declare(strict_types=1);

namespace Tigusigalpa\YandexSmartCaptcha;

use GuzzleHttp\Client;
use GuzzleHttp\ClientInterface;
use LogicException;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Throwable;
use Tigusigalpa\YandexCloudClient\Auth\IamTokenManager;
use Tigusigalpa\YandexSmartCaptcha\DTO\CaptchaInfo;
use Tigusigalpa\YandexSmartCaptcha\DTO\Operation;
use Tigusigalpa\YandexSmartCaptcha\DTO\SecretKey;
use Tigusigalpa\YandexSmartCaptcha\DTO\ValidationResult;
use Tigusigalpa\YandexSmartCaptcha\Exceptions\AuthenticationException;
use Tigusigalpa\YandexSmartCaptcha\Exceptions\ConfigurationException;
use Tigusigalpa\YandexSmartCaptcha\Exceptions\InvalidResponseException;
use Tigusigalpa\YandexSmartCaptcha\Exceptions\OperationTimeoutException;
use Tigusigalpa\YandexSmartCaptcha\Exceptions\TransportException;
use Tigusigalpa\YandexSmartCaptcha\Exceptions\ValidationException;
use Tigusigalpa\YandexSmartCaptcha\Http\Transport;

class SmartCaptchaClient
{
    private const CAPTCHAS = 'https://smartcaptcha.api.cloud.yandex.net/smartcaptcha/v1/captchas';
    private const OPERATIONS = 'https://operation.api.cloud.yandex.net/operations/';
    private const VALIDATE = 'https://smartcaptcha.cloud.yandex.ru/validate';

    private const UPDATE_FIELDS = [
        'name', 'allowedSites', 'complexity', 'styleJson', 'turnOffHostnameCheck',
        'preCheckType', 'challengeType', 'securityRules', 'deletionProtection',
        'overrideVariants', 'disallowDataProcessing', 'description', 'labels',
    ];

    private ClientInterface $httpClient;
    private ClientInterface $validationClient;
    private ClientInterface $authClient;
    private ?IamTokenManager $tokenManager = null;
    private ?string $iamToken = null;
    private Transport $transport;

    public function __construct(
        #[\SensitiveParameter] ?string $oauthToken = null,
        ?ClientInterface $httpClient = null,
        ?LoggerInterface $logger = null,
        ?ClientInterface $validationClient = null,
        private float $operationTimeout = 30.0,
        private float $pollInterval = 0.5,
        ?ClientInterface $authClient = null
    ) {
        if (
            !is_finite($operationTimeout) || $operationTimeout < 0.001
            || !is_finite($pollInterval) || $pollInterval < 0.001
        ) {
            throw new ConfigurationException('Operation timeout and polling interval must be at least 1 ms.');
        }

        $this->httpClient = $httpClient ?? new Client(['timeout' => 30, 'connect_timeout' => 5]);
        $this->validationClient = $validationClient ?? $httpClient ?? new Client([
            'timeout' => 10,
            'connect_timeout' => 5,
        ]);
        $this->authClient = $authClient ?? new Client([
            'timeout' => 10,
            'connect_timeout' => 5,
            'allow_redirects' => false,
            'debug' => false,
            'verify' => true,
        ]);
        $this->transport = new Transport($logger ?? new NullLogger());

        if ($oauthToken !== null && $oauthToken !== '') {
            $this->setOAuthToken($oauthToken);
        }
    }

    public function setOAuthToken(#[\SensitiveParameter] string $oauthToken): self
    {
        if (trim($oauthToken) === '') {
            throw new AuthenticationException('OAuth token cannot be empty.');
        }

        return $this->setTokenManager(new IamTokenManager($oauthToken, $this->authClient));
    }

    public function setIamToken(#[\SensitiveParameter] string $iamToken): self
    {
        $this->iamToken = self::checkIamToken($iamToken);
        $this->tokenManager = null;

        return $this;
    }

    public function setTokenManager(#[\SensitiveParameter] IamTokenManager $tokenManager): self
    {
        $this->tokenManager = $tokenManager;
        $this->iamToken = null;

        return $this;
    }

    public function validate(
        #[\SensitiveParameter] string $token,
        #[\SensitiveParameter] string $secret,
        #[\SensitiveParameter] ?string $ip = null
    ): ValidationResult {
        if (trim($secret) === '') {
            throw new ConfigurationException('The SmartCaptcha server key must be configured.');
        }

        if (trim($token) === '') {
            return new ValidationResult('failed');
        }

        $form = ['secret' => $secret, 'token' => $token];
        if ($ip !== null) {
            if (filter_var($ip, FILTER_VALIDATE_IP) === false) {
                throw new ValidationException('SmartCaptcha requires a valid IPv4 or IPv6 address.');
            }
            $form['ip'] = $ip;
        }

        $data = $this->transport->request($this->validationClient, 'POST', self::VALIDATE, [
            'headers' => null,
            'form_params' => $form,
        ]);

        return ValidationResult::fromArray($data);
    }

    /** @param array<string, mixed> $options */
    public function createCaptcha(string $folderId, string $name, array $options = []): CaptchaInfo
    {
        $operation = $this->createCaptchaAsync($folderId, $name, $options);

        return CaptchaInfo::fromArray($this->waitForOperation($operation)->result());
    }

    /** @param array<string, mixed> $options */
    public function createCaptchaAsync(string $folderId, string $name, array $options = []): Operation
    {
        $this->checkFolderId($folderId);
        $options = ['folderId' => $folderId, 'name' => $name] + $options;

        return Operation::fromArray($this->request('POST', self::CAPTCHAS, ['json' => self::encodeLabels($options)]));
    }

    public function getCaptcha(string $captchaId): CaptchaInfo
    {
        return CaptchaInfo::fromArray($this->request('GET', self::CAPTCHAS . '/' . self::pathId($captchaId)));
    }

    /**
     * @param int $pageSize Retained for compatibility (ignored by this API).
     * @param string|null $pageToken Retained for compatibility (ignored by this API).
     * @return array{captchas: list<CaptchaInfo>, nextPageToken: null}
     */
    public function listCaptchas(string $folderId, int $pageSize = 100, ?string $pageToken = null): array
    {
        $this->checkFolderId($folderId);
        $data = $this->request('GET', self::CAPTCHAS, ['query' => ['folderId' => $folderId]]);
        $resources = $data['resources'] ?? null;
        if (!is_array($resources) || !array_is_list($resources)) {
            throw new InvalidResponseException('SmartCaptcha response is missing its resources list.');
        }

        $captchas = [];
        foreach ($resources as $resource) {
            if (!is_array($resource)) {
                throw new InvalidResponseException('SmartCaptcha returned an invalid captcha resource.');
            }

            /** @var array<string, mixed> $resource */
            $captchas[] = CaptchaInfo::fromArray($resource);
        }

        return ['captchas' => $captchas, 'nextPageToken' => null];
    }

    /** @param array<string, mixed> $updates */
    public function updateCaptcha(string $captchaId, array $updates): CaptchaInfo
    {
        $operation = $this->updateCaptchaAsync($captchaId, $updates);

        return CaptchaInfo::fromArray($this->waitForOperation($operation)->result());
    }

    /** @param array<string, mixed> $updates */
    public function updateCaptchaAsync(string $captchaId, array $updates): Operation
    {
        $mask = array_key_exists('updateMask', $updates) ? $updates['updateMask'] : implode(',', array_keys($updates));
        unset($updates['updateMask']);
        $fields = is_string($mask) ? array_map('trim', explode(',', $mask)) : [];

        if (
            $fields === [] || count($fields) !== count(array_unique($fields))
            || array_diff($fields, self::UPDATE_FIELDS) !== []
            || array_diff(array_keys($updates), $fields) !== []
        ) {
            throw new ValidationException('Provide a non-empty update mask covering only supported captcha fields.');
        }

        // A field included in the mask but omitted from the body resets to its API default.
        $updates = array_filter($updates, static fn (mixed $value): bool => $value !== null);
        $updates['updateMask'] = implode(',', $fields);

        return Operation::fromArray($this->request('PATCH', self::CAPTCHAS . '/' . self::pathId($captchaId), [
            'json' => self::encodeLabels($updates),
        ]));
    }

    /** @return array<string, mixed> */
    public function deleteCaptcha(string $captchaId): array
    {
        return $this->deleteCaptchaAsync($captchaId)->toArray();
    }

    public function deleteCaptchaAsync(string $captchaId): Operation
    {
        return Operation::fromArray($this->request('DELETE', self::CAPTCHAS . '/' . self::pathId($captchaId)));
    }

    public function getSecretKey(string $captchaId): SecretKey
    {
        $url = self::CAPTCHAS . '/' . self::pathId($captchaId) . ':getSecretKey';

        return SecretKey::fromArray($this->request('GET', $url));
    }

    public function getOperation(string $operationId): Operation
    {
        return Operation::fromArray($this->request('GET', self::OPERATIONS . self::pathId($operationId)));
    }

    public function cancelOperation(string $operationId): Operation
    {
        return Operation::fromArray($this->request('GET', self::OPERATIONS . self::pathId($operationId) . ':cancel'));
    }

    public function waitForOperation(Operation|string $operation): Operation
    {
        $id = $operation instanceof Operation ? $operation->id : $operation;
        $deadline = (float) hrtime(true) / 1e9 + $this->operationTimeout;
        $url = self::OPERATIONS . self::pathId($id);
        $current = $operation instanceof Operation ? $operation : null;

        while ($current === null || (!$current->done && $current->error === null)) {
            $remaining = $deadline - (float) hrtime(true) / 1e9;
            if ($remaining < 0.001) {
                throw new OperationTimeoutException($id);
            }

            try {
                $current = Operation::fromArray($this->request('GET', $url, deadline: $deadline));
            } catch (TransportException $exception) {
                if ((float) hrtime(true) / 1e9 >= $deadline - 0.001) {
                    throw new OperationTimeoutException($id);
                }

                throw $exception;
            }

            if ($current->id !== $id) {
                throw new InvalidResponseException('SmartCaptcha returned a different operation ID.');
            }

            $remaining = $deadline - (float) hrtime(true) / 1e9;
            if ($remaining <= 0) {
                throw new OperationTimeoutException($id);
            }

            if (!$current->done && $current->error === null) {
                usleep((int) (min($this->pollInterval, $remaining, 1_000.0) * 1e6));
            }
        }

        $current->result();
        return $current;
    }

    /** @return array{authenticated: bool} */
    public function __debugInfo(): array
    {
        return ['authenticated' => $this->iamToken !== null || $this->tokenManager !== null];
    }

    public function __serialize(): never
    {
        throw new LogicException('A SmartCaptcha client cannot be serialized.');
    }

    /**
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    private function request(string $method, string $url, array $options = [], ?float $deadline = null): array
    {
        $options['headers'] = ['Accept' => 'application/json', 'Authorization' => 'Bearer ' . $this->getIamToken()];

        if ($deadline !== null) {
            $remaining = $deadline - (float) hrtime(true) / 1e9;
            if ($remaining < 0.001) {
                throw new TransportException('SmartCaptcha operation polling deadline elapsed.');
            }

            foreach (['timeout', 'connect_timeout'] as $setting) {
                $configured = $this->httpClient->getConfig($setting);
                $options[$setting] = is_numeric($configured) && (float) $configured > 0
                    ? min((float) $configured, $remaining)
                    : $remaining;
            }
        }

        return $this->transport->request($this->httpClient, $method, $url, $options);
    }

    private function getIamToken(): string
    {
        if ($this->iamToken !== null) {
            return $this->iamToken;
        }
        if ($this->tokenManager === null) {
            throw new AuthenticationException('IAM token is required. Set IAM credentials or configure OAuth.');
        }
        try {
            return self::checkIamToken($this->tokenManager->getValidIamToken());
        } catch (Throwable) {
            // The upstream exception can contain OAuth credentials and the original HTTP request.
            throw new AuthenticationException('SmartCaptcha could not obtain a valid IAM token.');
        }
    }

    private static function checkIamToken(#[\SensitiveParameter] string $token): string
    {
        if ($token === '' || preg_match('/[\x00-\x20\x7f]/', $token) !== 0) {
            throw new AuthenticationException('IAM token is empty or contains invalid whitespace.');
        }

        return $token;
    }

    private function checkFolderId(string $folderId): void
    {
        if (trim($folderId) === '' || strlen($folderId) > 50) {
            throw new ValidationException('A SmartCaptcha folder ID is required and must be at most 50 bytes.');
        }
    }

    private static function pathId(string $id): string
    {
        if (trim($id) === '' || $id === '.' || $id === '..') {
            throw new ValidationException('A valid SmartCaptcha resource or operation ID is required.');
        }

        return rawurlencode($id);
    }

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    private static function encodeLabels(array $payload): array
    {
        if (isset($payload['labels']) && is_array($payload['labels'])) {
            $payload['labels'] = (object) $payload['labels'];
        }

        return $payload;
    }
}
