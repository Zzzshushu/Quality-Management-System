<?php

namespace tests\Unit;

use app\service\FqcOqcState;
use PHPUnit\Framework\TestCase;

class FqcOqcStateTest extends TestCase
{
    public function testOnlyOpenInspectionCanBeJudged(): void
    {
        self::assertTrue(FqcOqcState::canJudge(1));
        self::assertTrue(FqcOqcState::canJudge(2));
        self::assertFalse(FqcOqcState::canJudge(3));
        self::assertFalse(FqcOqcState::canJudge(4));
    }

    public function testPassingFqcCreatesOqcAndFailedFqcCreatesNcr(): void
    {
        self::assertTrue(FqcOqcState::createsOqc(1));
        self::assertFalse(FqcOqcState::createsOqc(2));
        self::assertTrue(FqcOqcState::requiresNcr(2));
        self::assertFalse(FqcOqcState::requiresNcr(1));
    }

    public function testOnlyReleasedFqcAllowsOqcAndOnlyPassingOqcReleasesShipment(): void
    {
        self::assertTrue(FqcOqcState::fqcAllowsOqc(3, 1));
        self::assertFalse(FqcOqcState::fqcAllowsOqc(3, 2));
        self::assertFalse(FqcOqcState::fqcAllowsOqc(1, 1));
        self::assertTrue(FqcOqcState::isReleased('OQC', 1));
        self::assertFalse(FqcOqcState::isReleased('OQC', 2));
        self::assertFalse(FqcOqcState::isReleased('FQC', 1));
    }
}
