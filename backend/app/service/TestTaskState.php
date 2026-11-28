<?php

namespace app\service;

final class TestTaskState
{
    public const PENDING = 1;
    public const TESTING = 2;
    public const FINISHED = 3;

    public static function canFinish(int $status): bool
    {
        return in_array($status, [self::PENDING, self::TESTING], true);
    }
}
