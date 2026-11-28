<?php

namespace app\service;

use app\exception\BusinessException;

final class PasswordPolicy
{
    public const MIN_LENGTH = 10;

    public static function assert(string $password): void
    {
        if (mb_strlen($password) < self::MIN_LENGTH) {
            throw new BusinessException(422, '密码至少需要 10 位');
        }
        if (!preg_match('/[A-Za-z]/', $password) || !preg_match('/\d/', $password)) {
            throw new BusinessException(422, '密码必须同时包含字母和数字');
        }
    }
}
