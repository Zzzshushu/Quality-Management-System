<?php

namespace app\service;

final class NpiState
{
    public const IN_PROGRESS = 1;
    public const COMPLETED = 2;

    public const STAGES = ['EV', 'DV', 'PV', 'MP'];

    public static function stageIndex(string $stage): int
    {
        $index = array_search(strtoupper($stage), self::STAGES, true);

        return $index === false ? -1 : $index + 1;
    }

    public static function canMoveStage(string $from, string $to): bool
    {
        $fromIndex = self::stageIndex($from);
        $toIndex = self::stageIndex($to);
        if ($fromIndex < 1 || $toIndex < 1) {
            return false;
        }

        return $toIndex === $fromIndex || $toIndex === $fromIndex + 1;
    }

    public static function nextStage(string $stage): ?string
    {
        $index = self::stageIndex($stage);

        return $index > 0 && $index < count(self::STAGES) ? self::STAGES[$index] : null;
    }

    public static function isFinalStage(string $stage): bool
    {
        return strtoupper($stage) === self::STAGES[array_key_last(self::STAGES)];
    }
}
