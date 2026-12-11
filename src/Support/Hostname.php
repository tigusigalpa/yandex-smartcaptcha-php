<?php

declare(strict_types=1);

namespace Tigusigalpa\YandexSmartCaptcha\Support;

/** @internal */
final class Hostname
{
    public static function normalize(string $host): ?string
    {
        if (!preg_match('/^([a-z0-9.-]+\.?)(?::([0-9]{1,5}))?$/iD', $host, $parts)) {
            return null;
        }

        if (isset($parts[2]) && ((int) $parts[2] < 1 || (int) $parts[2] > 65535)) {
            return null;
        }

        $name = strtolower(str_ends_with($parts[1], '.') ? substr($parts[1], 0, -1) : $parts[1]);
        if ($name === '' || !filter_var($name, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)) {
            return null;
        }

        return $name;
    }
}
