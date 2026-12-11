<?php

declare(strict_types=1);

namespace Tigusigalpa\YandexSmartCaptcha\DTO;

use Tigusigalpa\YandexSmartCaptcha\Exceptions\InvalidResponseException;

class CaptchaInfo
{
    /**
     * @param list<string> $allowedSites
     * @param list<non-empty-array<string, mixed>>|null $securityRules
     * @param list<non-empty-array<string, mixed>>|null $overrideVariants
     * @param array<string, string>|null $labels
     */
    public function __construct(
        public readonly string $id,
        public readonly string $folderId,
        public readonly string $cloudId,
        public readonly string $clientKey,
        public readonly string $createdAt,
        public readonly string $name,
        public readonly array $allowedSites,
        public readonly string $complexity,
        public readonly string $preCheckType,
        public readonly string $challengeType,
        public readonly ?array $securityRules = null,
        public readonly ?bool $deletionProtection = null,
        public readonly ?array $overrideVariants = null,
        public readonly ?bool $turnOffHostnameCheck = null,
        public readonly ?string $styleJson = null,
        public readonly ?bool $suspend = null,
        public readonly ?bool $disallowDataProcessing = null,
        public readonly ?string $description = null,
        public readonly ?array $labels = null
    ) {
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        $sites = $data['allowedSites'] ?? $data['allowed_sites'] ?? [];
        if (!is_array($sites) || !array_is_list($sites) || $sites !== array_filter($sites, 'is_string')) {
            throw new InvalidResponseException('SmartCaptcha returned invalid allowed sites.');
        }

        $labels = $data['labels'] ?? null;
        if ($labels !== null && (!is_array($labels) || $labels !== array_filter($labels, 'is_string'))) {
            throw new InvalidResponseException('SmartCaptcha returned invalid resource labels.');
        }

        /** @var list<string> $sites */
        /** @var array<string, string>|null $labels */
        return new self(
            id: self::requiredString($data['id'] ?? null, 'id'),
            folderId: self::requiredString($data['folderId'] ?? $data['folder_id'] ?? null, 'folderId'),
            cloudId: self::requiredString($data['cloudId'] ?? $data['cloud_id'] ?? null, 'cloudId'),
            clientKey: self::requiredString($data['clientKey'] ?? $data['client_key'] ?? null, 'clientKey'),
            createdAt: self::requiredString($data['createdAt'] ?? $data['created_at'] ?? null, 'createdAt'),
            name: self::requiredString($data['name'] ?? null, 'name'),
            allowedSites: $sites,
            complexity: self::requiredString($data['complexity'] ?? null, 'complexity'),
            preCheckType: self::requiredString(
                $data['preCheckType'] ?? $data['pre_check_type'] ?? null,
                'preCheckType'
            ),
            challengeType: self::requiredString(
                $data['challengeType'] ?? $data['challenge_type'] ?? null,
                'challengeType'
            ),
            securityRules: self::objectList($data['securityRules'] ?? $data['security_rules'] ?? null),
            deletionProtection: self::optionalBool($data['deletionProtection'] ?? $data['deletion_protection'] ?? null),
            overrideVariants: self::objectList($data['overrideVariants'] ?? $data['override_variants'] ?? null),
            turnOffHostnameCheck: self::optionalBool(
                $data['turnOffHostnameCheck'] ?? $data['turn_off_hostname_check'] ?? null
            ),
            styleJson: self::optionalString($data['styleJson'] ?? $data['style_json'] ?? null),
            suspend: self::optionalBool($data['suspend'] ?? null),
            disallowDataProcessing: self::optionalBool(
                $data['disallowDataProcessing'] ?? $data['disallow_data_processing'] ?? null
            ),
            description: self::optionalString($data['description'] ?? null),
            labels: $labels
        );
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return array_filter([
            'id' => $this->id,
            'folderId' => $this->folderId,
            'cloudId' => $this->cloudId,
            'clientKey' => $this->clientKey,
            'createdAt' => $this->createdAt,
            'name' => $this->name,
            'allowedSites' => $this->allowedSites,
            'complexity' => $this->complexity,
            'preCheckType' => $this->preCheckType,
            'challengeType' => $this->challengeType,
            'securityRules' => $this->securityRules,
            'deletionProtection' => $this->deletionProtection,
            'overrideVariants' => $this->overrideVariants,
            'turnOffHostnameCheck' => $this->turnOffHostnameCheck,
            'styleJson' => $this->styleJson,
            'suspend' => $this->suspend,
            'disallowDataProcessing' => $this->disallowDataProcessing,
            'description' => $this->description,
            'labels' => $this->labels,
        ], static fn (mixed $value): bool => $value !== null);
    }

    private static function requiredString(mixed $value, string $field): string
    {
        if (!is_string($value) || trim($value) === '') {
            throw new InvalidResponseException('SmartCaptcha response is missing a valid ' . $field . ' field.');
        }

        return $value;
    }

    private static function optionalString(mixed $value): ?string
    {
        if ($value !== null && !is_string($value)) {
            throw new InvalidResponseException('SmartCaptcha returned an invalid string field.');
        }

        return $value;
    }

    private static function optionalBool(mixed $value): ?bool
    {
        if ($value !== null && !is_bool($value)) {
            throw new InvalidResponseException('SmartCaptcha returned an invalid boolean field.');
        }

        return $value;
    }

    /** @return list<non-empty-array<string, mixed>>|null */
    private static function objectList(mixed $value): ?array
    {
        if ($value === null) {
            return null;
        }

        if (!is_array($value) || !array_is_list($value)) {
            throw new InvalidResponseException('SmartCaptcha returned an invalid resource object list.');
        }

        $objects = [];
        foreach ($value as $item) {
            if (
                !is_array($item) || $item === []
                || array_keys($item) !== array_filter(array_keys($item), 'is_string')
            ) {
                throw new InvalidResponseException('SmartCaptcha returned an invalid object within a resource list.');
            }

            /** @var non-empty-array<string, mixed> $item */
            $objects[] = $item;
        }

        return $objects;
    }
}
