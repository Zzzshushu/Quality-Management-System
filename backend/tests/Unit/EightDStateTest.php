<?php

namespace tests\Unit;

use app\service\EightDState;
use PHPUnit\Framework\TestCase;

class EightDStateTest extends TestCase
{
    public function testOnlyOpenReportsCanBeSaved(): void
    {
        self::assertTrue(EightDState::canSave(EightDState::IN_PROGRESS));
        self::assertTrue(EightDState::canSave(EightDState::REVIEWING));
        self::assertFalse(EightDState::canSave(EightDState::CLOSED));
    }

    public function testSubmissionOnlyMovesForwardOneStep(): void
    {
        self::assertTrue(EightDState::canSubmit(EightDState::IN_PROGRESS, EightDState::REVIEWING));
        self::assertTrue(EightDState::canSubmit(EightDState::REVIEWING, EightDState::CLOSED));
        self::assertFalse(EightDState::canSubmit(EightDState::IN_PROGRESS, EightDState::CLOSED));
        self::assertFalse(EightDState::canSubmit(EightDState::REVIEWING, EightDState::REVIEWING));
        self::assertFalse(EightDState::canSubmit(EightDState::CLOSED, EightDState::CLOSED));
    }

    public function testReviewRequiresD1ToD7AndClosureRequiresD8(): void
    {
        $row = [
            'd1_team' => '团队',
            'd2_problem' => '问题',
            'd3_containment' => '遏制',
            'd4_root_cause' => '根因',
            'd5_corrective' => '措施',
            'd6_implement' => '实施',
            'd7_prevent' => '预防',
            'd8_close' => '',
        ];

        self::assertSame([], EightDState::requiredFields(EightDState::REVIEWING, $row));
        self::assertSame(['D8'], EightDState::requiredFields(EightDState::CLOSED, $row));

        $row['d3_containment'] = '   ';
        self::assertSame(['D3'], EightDState::requiredFields(EightDState::REVIEWING, $row));
    }
}
