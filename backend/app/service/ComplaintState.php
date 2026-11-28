<?php

namespace app\service;

final class ComplaintState
{
    public const PENDING = 1;
    public const PROCESSING = 2;
    public const REPLIED = 3;
    public const CLOSED = 4;

    public static function canEdit(int $status): bool
    {
        return in_array($status, [self::PENDING, self::PROCESSING], true);
    }

    public static function canReply(int $status): bool
    {
        return in_array($status, [self::PENDING, self::PROCESSING, self::REPLIED], true);
    }

    public static function replyStatus(bool $close): int
    {
        return $close ? self::CLOSED : self::REPLIED;
    }

    public static function canClose(bool $need8d, ?int $eightDStatus): bool
    {
        return !$need8d || $eightDStatus === EightDState::CLOSED;
    }
}
