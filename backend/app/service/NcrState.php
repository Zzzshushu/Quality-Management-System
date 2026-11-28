<?php

namespace app\service;

use app\exception\BusinessException;

final class NcrState
{
    public const PENDING = 1;
    public const REVIEWING = 2;
    public const DISPOSED = 3;
    public const CLOSED = 4;

    public static function canSubmitMrb(int $status): bool
    {
        return in_array($status, [self::PENDING, self::REVIEWING], true);
    }

    public static function canDispose(int $status): bool
    {
        return in_array($status, [self::REVIEWING, self::DISPOSED], true);
    }

    public static function disposalStatus(bool $close): int
    {
        return $close ? self::CLOSED : self::DISPOSED;
    }

    public static function assertDisposition(int $disposition): void
    {
        if (!in_array($disposition, [1, 2, 3, 4, 5], true)) {
            throw new BusinessException(422, 'MRB 处置方式只能为退货、让步、返工、挑选或报废');
        }
    }
}
