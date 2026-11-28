<?php

namespace tests\Unit;

use app\common\XlsxExporter;
use PHPUnit\Framework\TestCase;
use ZipArchive;

class XlsxExporterTest extends TestCase
{
    public function testCreatesReadableXlsxWithInlineStringsAndNumbers(): void
    {
        $path = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'qms_xlsx_' . bin2hex(random_bytes(5)) . '.xlsx';
        try {
            $size = (new XlsxExporter())->write(
                $path,
                '检验汇总',
                ['检验单号', '数量'],
                [['IQC-TEST-001', 12.5]]
            );
            self::assertGreaterThan(0, $size);

            $zip = new ZipArchive();
            self::assertTrue($zip->open($path) === true);
            self::assertNotFalse($zip->getFromName('xl/workbook.xml'));
            self::assertNotFalse($zip->getFromName('xl/styles.xml'));
            $sheet = $zip->getFromName('xl/worksheets/sheet1.xml');
            $zip->close();

            self::assertIsString($sheet);
            self::assertStringContainsString('IQC-TEST-001', $sheet);
            self::assertStringContainsString('<v>12.5</v>', $sheet);
            self::assertStringContainsString('<autoFilter', $sheet);
        } finally {
            @unlink($path);
        }
    }
}
