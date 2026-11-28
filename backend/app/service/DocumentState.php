<?php

namespace app\service;

final class DocumentState
{
    public const DRAFT = 1;
    public const REVIEW = 2;
    public const EFFECTIVE = 3;
    public const OBSOLETE = 4;

    public const TYPES = ['SIP', 'PFMEA', '控制计划', '程序文件', '记录'];

    public static function canEdit(int $status): bool
    {
        return $status === self::DRAFT;
    }

    public static function canTransition(int $from, int $to): bool
    {
        return match ($from) {
            self::DRAFT => $to === self::REVIEW,
            self::REVIEW => $to === self::EFFECTIVE,
            self::EFFECTIVE => $to === self::OBSOLETE,
            default => false,
        };
    }
}
