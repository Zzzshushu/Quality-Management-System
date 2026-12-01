<?php

namespace app\common;

use RuntimeException;
use ZipArchive;

final class XlsxExporter
{
    public function write(string $path, string $sheetName, array $headers, iterable $rows, ?int &$rowCount = null): int
    {
        if ($headers === []) {
            throw new RuntimeException('Excel 表头不能为空');
        }

        $sheetPath = tempnam(sys_get_temp_dir(), 'qms-sheet-');
        if ($sheetPath === false) {
            throw new RuntimeException('无法创建工作表临时文件');
        }

        $tempPath = null;
        try {
            $rowCount = $this->writeWorksheet($sheetPath, $headers, $rows);
            $tempPath = tempnam(dirname($path), 'qms-xlsx-');
            if ($tempPath === false) {
                throw new RuntimeException('无法创建 Excel 临时文件');
            }
            $zip = new ZipArchive();
            if ($zip->open($tempPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('无法创建 Excel 文件');
            }
            $added = $zip->addFromString('[Content_Types].xml', $this->contentTypes())
                && $zip->addFromString('_rels/.rels', $this->rootRelationships())
                && $zip->addFromString('xl/workbook.xml', $this->workbook($this->sheetName($sheetName)))
                && $zip->addFromString('xl/_rels/workbook.xml.rels', $this->workbookRelationships())
                && $zip->addFromString('xl/styles.xml', $this->styles())
                && $zip->addFile($sheetPath, 'xl/worksheets/sheet1.xml');
            if (!$zip->close() || !$added) {
                throw new RuntimeException('Excel 文件写入失败');
            }
            if (!@rename($tempPath, $path)) {
                throw new RuntimeException('Excel 文件保存失败');
            }
            return (int) filesize($path);
        } finally {
            @unlink($sheetPath);
            if (is_string($tempPath) && is_file($tempPath)) {
                @unlink($tempPath);
            }
        }
    }

    private function writeWorksheet(string $path, array $headers, iterable $rows): int
    {
        $sheet = fopen($path, 'wb');
        if ($sheet === false) {
            throw new RuntimeException('无法打开工作表临时文件');
        }

        try {
            $this->writeXml($sheet, '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
                . '<sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>'
                . '<cols>' . $this->columnsXml(count($headers)) . '</cols><sheetData>');
            $lastRow = 1;
            $this->writeXml($sheet, $this->rowXml($lastRow, $headers, 1));
            foreach ($rows as $row) {
                $this->writeXml($sheet, $this->rowXml(++$lastRow, $row, 2));
            }
            $lastColumn = $this->columnName(count($headers));
            $this->writeXml($sheet, '</sheetData><autoFilter ref="A1:' . $lastColumn . $lastRow . '"/></worksheet>');
        } finally {
            fclose($sheet);
        }

        return $lastRow - 1;
    }

    private function writeXml($sheet, string $xml): void
    {
        if (fwrite($sheet, $xml) !== strlen($xml)) {
            throw new RuntimeException('工作表写入失败');
        }
    }

    private function rowXml(int $rowNumber, array $values, int $style): string
    {
        $xml = '<row r="' . $rowNumber . '"' . ($style === 1 ? ' ht="24" customHeight="1"' : '') . '>';
        foreach (array_values($values) as $index => $value) {
            $cell = $this->columnName($index + 1) . $rowNumber;
            if (is_int($value) || is_float($value)) {
                $xml .= '<c r="' . $cell . '" s="' . $style . '"><v>' . $this->numberValue($value) . '</v></c>';
            } else {
                $xml .= '<c r="' . $cell . '" s="' . $style . '" t="inlineStr"><is><t xml:space="preserve">'
                    . $this->escape((string) ($value ?? '')) . '</t></is></c>';
            }
        }

        return $xml . '</row>';
    }

    private function columnsXml(int $count): string
    {
        $xml = '';
        for ($index = 1; $index <= $count; $index++) {
            $width = $index === 1 ? 22 : ($index <= 5 ? 18 : 14);
            $xml .= '<col min="' . $index . '" max="' . $index . '" width="' . $width . '" customWidth="1"/>';
        }

        return $xml;
    }

    private function contentTypes(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            . '</Types>';
    }

    private function rootRelationships(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            . '</Relationships>';
    }

    private function workbook(string $sheetName): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" '
            . 'xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<sheets><sheet name="' . $this->escape($sheetName) . '" sheetId="1" r:id="rId1"/></sheets></workbook>';
    }

    private function workbookRelationships(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            . '</Relationships>';
    }

    private function styles(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<fonts count="2"><font><sz val="10"/><name val="Microsoft YaHei"/></font>'
            . '<font><b/><color rgb="FFFFFFFF"/><sz val="10"/><name val="Microsoft YaHei"/></font></fonts>'
            . '<fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FF1F5FAD"/><bgColor indexed="64"/></patternFill></fill></fills>'
            . '<borders count="2"><border/><border><left style="thin"><color rgb="FFD9E1EE"/></left>'
            . '<right style="thin"><color rgb="FFD9E1EE"/></right><top style="thin"><color rgb="FFD9E1EE"/></top>'
            . '<bottom style="thin"><color rgb="FFD9E1EE"/></bottom></border></borders>'
            . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            . '<cellXfs count="3"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            . '<xf numFmtId="0" fontId="1" fillId="2" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>'
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyBorder="1" applyAlignment="1"><alignment vertical="center"/></xf></cellXfs>'
            . '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>';
    }

    private function sheetName(string $name): string
    {
        $name = str_replace(['\\', '/', '?', '*', '[', ']', ':'], '_', trim($name)) ?: '报表';
        return mb_substr($name, 0, 31);
    }

    private function columnName(int $index): string
    {
        $name = '';
        while ($index > 0) {
            $index--;
            $name = chr(65 + ($index % 26)) . $name;
            $index = (int) floor($index / 26);
        }

        return $name;
    }

    private function numberValue(int|float $value): string
    {
        return is_int($value) ? (string) $value : (rtrim(rtrim(sprintf('%.8F', $value), '0'), '.') ?: '0');
    }

    private function escape(string $value): string
    {
        $value = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/u', '', $value) ?? '';
        return htmlspecialchars($value, ENT_QUOTES | ENT_XML1, 'UTF-8');
    }
}
