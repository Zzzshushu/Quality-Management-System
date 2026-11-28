<?php

namespace tests\Unit;

use app\service\SupplierQualityState;
use PHPUnit\Framework\TestCase;

class SupplierQualityStateTest extends TestCase
{
    public function testWeightedTotalUsesQualityDeliveryAndServiceScores(): void
    {
        self::assertSame(80.0, SupplierQualityState::totalScore(80, 80, 80));
        self::assertSame(92.1, SupplierQualityState::totalScore(95, 90, 88));
        self::assertSame(69.0, SupplierQualityState::totalScore(60, 80, 75));
    }

    public function testGradeBoundaries(): void
    {
        self::assertSame('A', SupplierQualityState::grade(90));
        self::assertSame('B', SupplierQualityState::grade(89.99));
        self::assertSame('B', SupplierQualityState::grade(80));
        self::assertSame('C', SupplierQualityState::grade(70));
        self::assertSame('D', SupplierQualityState::grade(69.99));
        self::assertTrue(SupplierQualityState::isLowGrade('D'));
        self::assertFalse(SupplierQualityState::isLowGrade('C'));
    }

    public function testImprovementWorkflowGuards(): void
    {
        self::assertTrue(SupplierQualityState::canReply(SupplierQualityState::IMPROVE_PENDING_REPLY));
        self::assertFalse(SupplierQualityState::canReply(SupplierQualityState::IMPROVE_PENDING_VERIFY));
        self::assertTrue(SupplierQualityState::canVerify(SupplierQualityState::IMPROVE_PENDING_VERIFY));
        self::assertFalse(SupplierQualityState::canVerify(SupplierQualityState::IMPROVE_CLOSED));
        self::assertTrue(SupplierQualityState::verificationCloses(SupplierQualityState::VERIFY_EFFECTIVE));
        self::assertFalse(SupplierQualityState::verificationCloses(SupplierQualityState::VERIFY_INVALID));
    }
}
