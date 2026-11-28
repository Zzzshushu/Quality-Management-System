<?php

namespace tests\Unit;

use app\service\CapaState;
use PHPUnit\Framework\TestCase;

class CapaStateTest extends TestCase
{
    public function testCapaCanBeEditedUntilClosed(): void
    {
        self::assertTrue(CapaState::canEdit(CapaState::IN_PROGRESS));
        self::assertTrue(CapaState::canEdit(CapaState::PENDING_VERIFY));
        self::assertFalse(CapaState::canEdit(CapaState::CLOSED));
    }

    public function testVerificationIsAvailableOnlyInPendingVerifyState(): void
    {
        self::assertTrue(CapaState::canSubmitVerify(CapaState::IN_PROGRESS));
        self::assertFalse(CapaState::canSubmitVerify(CapaState::PENDING_VERIFY));
        self::assertFalse(CapaState::canVerify(CapaState::IN_PROGRESS));
        self::assertTrue(CapaState::canVerify(CapaState::PENDING_VERIFY));
        self::assertFalse(CapaState::canVerify(CapaState::CLOSED));
    }

    public function testInvalidVerificationReturnsToInProgress(): void
    {
        self::assertSame(CapaState::CLOSED, CapaState::statusAfterVerify(1));
        self::assertSame(CapaState::IN_PROGRESS, CapaState::statusAfterVerify(2));
    }
}
