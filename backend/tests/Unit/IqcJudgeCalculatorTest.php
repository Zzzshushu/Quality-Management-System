<?php

namespace tests\Unit;

use app\exception\BusinessException;
use app\service\IqcJudgeCalculator;
use PHPUnit\Framework\TestCase;

class IqcJudgeCalculatorTest extends TestCase
{
    public function testQuantitativeLimitsAreInclusive(): void
    {
        $standardItem = ['judge_type' => 1, 'lsl' => '9.5000', 'usl' => '10.5000'];

        self::assertSame(1, IqcJudgeCalculator::judgeItem(
            $standardItem,
            ['measured_value' => '9.5'],
            null
        ));
        self::assertSame(1, IqcJudgeCalculator::judgeItem(
            $standardItem,
            ['measured_value' => '10.5000'],
            null
        ));
        self::assertSame(2, IqcJudgeCalculator::judgeItem(
            $standardItem,
            ['measured_value' => '10.5001'],
            null
        ));
    }

    public function testCountingUsesAcceptRejectNumbers(): void
    {
        $standardItem = ['judge_type' => 2];
        $plan = ['ac' => 1, 're' => 2, 'sample_size' => 50];

        self::assertSame(1, IqcJudgeCalculator::judgeItem(
            $standardItem,
            ['qty_inspected' => 50, 'qty_defect' => 1],
            $plan
        ));
        self::assertSame(2, IqcJudgeCalculator::judgeItem(
            $standardItem,
            ['qty_inspected' => 50, 'qty_defect' => 2],
            $plan
        ));
    }

    public function testCountingWithoutPlanUsesZeroDefectRule(): void
    {
        self::assertSame(1, IqcJudgeCalculator::judgeItem(
            ['judge_type' => 2],
            ['qty_inspected' => 10, 'qty_defect' => 0],
            null
        ));
        self::assertSame(2, IqcJudgeCalculator::judgeItem(
            ['judge_type' => 2],
            ['qty_inspected' => 10, 'qty_defect' => 1],
            null
        ));
    }

    public function testOrderIsRejectedWhenAnyItemFails(): void
    {
        self::assertSame(1, IqcJudgeCalculator::judgeOrder([1, 1]));
        self::assertSame(2, IqcJudgeCalculator::judgeOrder([1, 2]));
    }

    public function testRejectsDefectsGreaterThanInspectedQuantity(): void
    {
        $this->expectException(BusinessException::class);
        $this->expectExceptionCode(422);
        IqcJudgeCalculator::defectQuantity('11', '不良数量', '10');
    }
}
