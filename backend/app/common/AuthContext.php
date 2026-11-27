<?php

namespace app\common;

final class AuthContext
{
    private static ?array $user = null;
    private static ?array $tokenPayload = null;
    private static string $token = '';

    public static function set(array $user, array $tokenPayload, string $token): void
    {
        self::$user = $user;
        self::$tokenPayload = $tokenPayload;
        self::$token = $token;
    }

    public static function user(): ?array
    {
        return self::$user;
    }

    public static function tokenPayload(): ?array
    {
        return self::$tokenPayload;
    }

    public static function token(): string
    {
        return self::$token;
    }

    public static function clear(): void
    {
        self::$user = null;
        self::$tokenPayload = null;
        self::$token = '';
    }
}

