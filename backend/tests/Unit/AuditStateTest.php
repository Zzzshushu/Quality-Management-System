<?php

namespace tests\Unit;

use app\service\AuditState;
use PHPUnit\Framework\TestCase;

class AuditStateTest extends TestCase
{
    public function testAuditFollowsPlannedInProgressCompletedFlow(): void
    {
        self::assertTrue(AuditState::canTransition(AuditState::PLANNED, AuditState::IN_PROGRESS));
        self::assertTrue(AuditState::canTransition(AuditState::IN_PROGRESS, AuditState::COMPLETED));
        self::assertFalse(AuditState::canTransition(AuditState::PLANNED, AuditState::COMPLETED));
        self::assertFalse(AuditState::canTransition(AuditState::COMPLETED, AuditState::PLANNED));
    }
}
