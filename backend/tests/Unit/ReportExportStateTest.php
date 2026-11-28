<?php

namespace tests\Unit;

use app\exception\BusinessException;
use app\service\ReportExportState;
use PHPUnit\Framework\TestCase;

class ReportExportStateTest extends TestCase
{
    public function testReportTypeAliases(): void
    {
        self::assertSame(
            ReportExportState::TYPE_INSPECTION_SUMMARY,
            ReportExportState::reportType(['module' => 'iqc'])
        );
        self::assertSame(
            ReportExportState::TYPE_DEFECT_LEDGER,
            ReportExportState::reportType(['report_type' => 'defect'])
        );
    }

    public function testDateRangeAndFileName(): void
    {
        [$start, $end] = ReportExportState::dateRange([
            'date_from' => '2026-11-01',
            'date_to' => '2026-11-30',
        ]);

        self::assertSame('2026-11-01', $start);
        self::assertSame('2026-11-30', $end);
        self::assertSame(
            '检验汇总报表_20261101-20261130.xlsx',
            ReportExportState::fileName(ReportExportState::TYPE_INSPECTION_SUMMARY, $start, $end)
        );
    }

    public function testInvalidTypeAndRangeAreRejected(): void
    {
        try {
            ReportExportState::reportType(['module' => 'unknown']);
            self::fail('Invalid report type should fail');
        } catch (BusinessException $exception) {
            self::assertSame(422, $exception->getBusinessCode());
        }

        $this->expectException(BusinessException::class);
        ReportExportState::dateRange(['date_from' => '2026-12-01', 'date_to' => '2026-11-30']);
    }
}
