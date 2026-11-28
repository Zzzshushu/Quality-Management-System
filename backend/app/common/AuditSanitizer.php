<?php

namespace app\common;

final class AuditSanitizer
{
    private const SENSITIVE_KEYS = [
        'password',
        'oldpassword',
        'newpassword',
        'confirmpassword',
        'token',
        'accesstoken',
        'refreshtoken',
        'authorization',
        'secret',
        'clientsecret',
        'filecontent',
        'filedata',
        'basedata',
    ];

    public static function sanitize(array $params): array
    {
        return self::sanitizeValue($params);
    }

    private static function sanitizeValue(mixed $value, ?string $key = null): mixed
    {
        if ($key !== null && self::isSensitiveKey($key)) {
            return '[REDACTED]';
        }
        if (is_array($value)) {
            $result = [];
            foreach ($value as $childKey => $childValue) {
                $result[$childKey] = self::sanitizeValue($childValue, (string) $childKey);
            }
            return $result;
        }
        if (is_object($value) || is_resource($value)) {
            return '[REDACTED]';
        }
        return $value;
    }

    private static function isSensitiveKey(string $key): bool
    {
        $normalized = strtolower((string) preg_replace('/[^a-z0-9]/i', '', $key));
        return in_array($normalized, self::SENSITIVE_KEYS, true)
            || str_contains($normalized, 'password')
            || str_contains($normalized, 'token')
            || str_contains($normalized, 'secret')
            || str_contains($normalized, 'authorization')
            || $normalized === 'base64';
    }
}
