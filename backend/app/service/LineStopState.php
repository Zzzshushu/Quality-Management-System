<?php

namespace app\service;

use app\exception\BusinessException;
use DateTimeImmutable;
use Exception;

final class LineStopState
{
    public static function canResume(array $record): bool
    {
        return (int) ($record['approve_status'] ?? 0) === 2
            && (int) ($record['status'] ?? 0) === 1;
    }

    public static function durationMinutes(?string $startTime, string $resumeTime): int
    {
        if ($startTime === null || trim($startTime) === '') {
            return 0;
        }

        try {
            $start = new DateTimeImmutable($startTime);
            $end = new DateTimeImmutable($resumeTime);
        } catch (Exception) {
            throw new BusinessException(422, '停线或恢复时间格式不正确');
        }

        $seconds = $end->getTimestamp() - $start->getTimestamp();
        if ($seconds < 0) {
            throw new BusinessException(422, '恢复时间不能早于停线时间');
        }

        return max(1, (int) ceil($seconds / 60));
    }

    public static function approvalUpdates(int $decision, ?string $startTime, string $now): array
    {
        if (!in_array($decision, [2, 3], true)) {
            throw new BusinessException(422, '审批结果只能为通过或驳回');
        }
        if ($decision === 2) {
            return ['approve_status' => 2];
        }

        return [
            'approve_status' => 3,
            'status' => 2,
            'resume_time' => $now,
            'duration_min' => self::durationMinutes($startTime, $now),
        ];
    }
}
