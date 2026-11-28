<?php

namespace app\service;

final class CapaState
{
    public const IN_PROGRESS = 1;
    public const PENDING_VERIFY = 2;
    public const CLOSED = 3;

    public static function canEdit(int $status): bool
    {
        return in_array($status, [self::IN_PROGRESS, self::PENDING_VERIFY], true);
    }

    public static function canSubmitVerify(int $status): bool
    {
        return $status === self::IN_PROGRESS;
    }

    public static function canVerify(int $status): bool
    {
        return $status === self::PENDING_VERIFY;
    }

    public static function statusAfterVerify(int $result): int
    {
        return $result === 1 ? self::CLOSED : self::IN_PROGRESS;
    }
}
