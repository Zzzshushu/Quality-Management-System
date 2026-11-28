<?php

namespace tests\Unit;

use app\service\QualityStatState;
use PHPUnit\Framework\TestCase;

class QualityStatStateTest extends TestCase
{
    public function testRatesUseThreeDecimalPercentage(): void
    {
        self::assertSame(98.0, QualityStatState::rate(980, 1000));
        self::assertSame(2.5, QualityStatState::rate(1, 40));
        self::assertSame(0.0, QualityStatState::rate(10, 0));
    }

    public function testQuantitiesClampDefectsAndDerivePassQuantity(): void
    {
        $result = QualityStatState::quantities(100, 120);

        self::assertSame(100.0, $result['inspect_qty']);
        self::assertSame(100.0, $result['defect_qty']);
        self::assertSame(0.0, $result['pass_qty']);
        self::assertSame(0.0, $result['yield_rate']);
        self::assertSame(100.0, $result['defect_rate']);
    }

    public function testHigherIsBetterKpiStatuses(): void
    {
        self::assertSame(QualityStatState::KPI_OK, QualityStatState::kpiStatus('YIELD_RATE', 99, 98, 95));
        self::assertSame(QualityStatState::KPI_WARNING, QualityStatState::kpiStatus('YIELD_RATE', 96, 98, 95));
        self::assertSame(QualityStatState::KPI_ALERT, QualityStatState::kpiStatus('YIELD_RATE', 94, 98, 95));
        self::assertSame(QualityStatState::KPI_NO_DATA, QualityStatState::kpiStatus('YIELD_RATE', null, 98, 95));
    }

    public function testLowerIsBetterKpiStatuses(): void
    {
        self::assertSame(QualityStatState::KPI_OK, QualityStatState::kpiStatus('DEFECT_RATE', 2, 2, 5));
        self::assertSame(QualityStatState::KPI_WARNING, QualityStatState::kpiStatus('DEFECT_RATE', 3, 2, 5));
        self::assertSame(QualityStatState::KPI_ALERT, QualityStatState::kpiStatus('DEFECT_RATE', 6, 2, 5));
    }

    public function testPeriodAnchors(): void
    {
        self::assertSame('2026-11-23', QualityStatState::weekStart('2026-11-28'));
        self::assertSame('2026-11-01', QualityStatState::monthStart('2026-11-28'));
        self::assertSame('月', QualityStatState::periodName(QualityStatState::PERIOD_MONTH));
        self::assertSame('供应商', QualityStatState::dimensionName(QualityStatState::DIM_SUPPLIER));
    }
}
