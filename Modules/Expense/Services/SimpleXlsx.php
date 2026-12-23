<?php

namespace Modules\Expense\Services;

use RuntimeException;
use ZipArchive;

/**
 * Writes a real .xlsx file with nothing but PHP's ZipArchive (the project has no Excel library).
 * One sheet: a bold header row, data rows, an optional bold totals row, frozen header, auto filter.
 *
 * Numbers become real numbers (so Excel can sum them); everything else is text.
 */
final class SimpleXlsx
{
    private const STYLE_HEADER = 1;
    private const STYLE_MONEY = 2;
    private const STYLE_BOLD = 3;
    private const STYLE_BOLD_MONEY = 4;

    /**
     * @param  array<int, string>  $headers
     * @param  array<int, array<int, mixed>>  $rows
     * @param  array<int, int>  $moneyColumns  zero-based column numbers shown as 1,234.50
     * @param  array<int, mixed>|null  $totals  a last, bold row
     * @param  array<int, int>  $widths  column widths in characters
     * @return string path of the temporary file (the caller deletes it)
     */
    public static function build(string $sheetName, array $headers, array $rows, array $moneyColumns = [], ?array $totals = null, array $widths = []): string
    {
        if (! class_exists(ZipArchive::class)) {
            throw new RuntimeException('The PHP zip extension is required to create Excel files.');
        }

        $path = tempnam(sys_get_temp_dir(), 'xlsx');
        $zip = new ZipArchive();
        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Could not create the Excel file.');
        }

        $zip->addFromString('[Content_Types].xml', self::contentTypes());
        $zip->addFromString('_rels/.rels', self::rootRels());
        $zip->addFromString('xl/workbook.xml', self::workbook($sheetName));
        $zip->addFromString('xl/_rels/workbook.xml.rels', self::workbookRels());
        $zip->addFromString('xl/styles.xml', self::styles());
        $zip->addFromString('xl/worksheets/sheet1.xml', self::sheet($headers, $rows, $moneyColumns, $totals, $widths));
        $zip->close();

        return $path;
    }

    private static function sheet(array $headers, array $rows, array $moneyColumns, ?array $totals, array $widths): string
    {
        $cols = '';
        foreach ($headers as $i => $_) {
            $w = $widths[$i] ?? 16;
            $cols .= '<col min="'.($i + 1).'" max="'.($i + 1).'" width="'.$w.'" customWidth="1"/>';
        }

        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>'
            .'<cols>'.$cols.'</cols><sheetData>';

        $xml .= self::row(1, $headers, [], self::STYLE_HEADER, true);

        $r = 2;
        foreach ($rows as $row) {
            $xml .= self::row($r++, $row, $moneyColumns, null);
        }

        if ($totals !== null) {
            $xml .= self::row($r, $totals, $moneyColumns, self::STYLE_BOLD, false, true);
        }

        $xml .= '</sheetData>';
        $lastCol = self::column(count($headers) - 1);
        // $r is the next free row (or the totals row), so the last data row is $r - 1.
        $xml .= '<autoFilter ref="A1:'.$lastCol.max(1, $r - 1).'"/>';

        return $xml.'</worksheet>';
    }

    private static function row(int $number, array $cells, array $moneyColumns, ?int $forcedStyle, bool $isHeader = false, bool $isTotals = false): string
    {
        $xml = '<row r="'.$number.'">';

        foreach (array_values($cells) as $i => $value) {
            $ref = self::column($i).$number;

            if ($value === null || $value === '') {
                $xml .= $forcedStyle ? '<c r="'.$ref.'" s="'.$forcedStyle.'"/>' : '';
                continue;
            }

            $isMoney = in_array($i, $moneyColumns, true);

            if (is_int($value) || is_float($value)) {
                $style = $isTotals ? self::STYLE_BOLD_MONEY : ($isMoney ? self::STYLE_MONEY : 0);
                $xml .= '<c r="'.$ref.'"'.($style ? ' s="'.$style.'"' : '').'><v>'.$value.'</v></c>';
                continue;
            }

            $style = $isHeader ? self::STYLE_HEADER : ($isTotals ? self::STYLE_BOLD : 0);
            $xml .= '<c r="'.$ref.'" t="inlineStr"'.($style ? ' s="'.$style.'"' : '').'><is><t xml:space="preserve">'
                .self::escape((string) $value).'</t></is></c>';
        }

        return $xml.'</row>';
    }

    /** 0 -> A, 25 -> Z, 26 -> AA */
    private static function column(int $index): string
    {
        $name = '';
        for ($n = $index + 1; $n > 0; $n = intdiv($n - 1, 26)) {
            $name = chr(65 + (($n - 1) % 26)).$name;
        }

        return $name;
    }

    private static function escape(string $value): string
    {
        // Control characters are not allowed in XML at all.
        $value = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $value) ?? '';

        return htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    private static function contentTypes(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            .'<Default Extension="xml" ContentType="application/xml"/>'
            .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            .'<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            .'<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            .'</Types>';
    }

    private static function rootRels(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            .'</Relationships>';
    }

    private static function workbook(string $sheetName): string
    {
        // Sheet names: at most 31 characters and none of  \ / ? * [ ] :
        $clean = preg_replace('/[\\\\\/\?\*\[\]:]/', ' ', $sheetName) ?: 'Sheet1';
        $name = function_exists('mb_substr') ? mb_substr($clean, 0, 31) : substr($clean, 0, 31);

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" '
            .'xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            .'<sheets><sheet name="'.self::escape($name).'" sheetId="1" r:id="rId1"/></sheets></workbook>';
    }

    private static function workbookRels(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            .'<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            .'</Relationships>';
    }

    private static function styles(): string
    {
        // cellXfs: 0 normal, 1 header (bold, grey), 2 money (#,##0.00), 3 bold, 4 bold money
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts>'
            .'<fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill>'
            .'<fill><patternFill patternType="solid"><fgColor rgb="FFE5E7EB"/><bgColor indexed="64"/></patternFill></fill></fills>'
            .'<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
            .'<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            .'<cellXfs count="5">'
            .'<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            .'<xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1"/>'
            .'<xf numFmtId="4" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
            .'<xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/>'
            .'<xf numFmtId="4" fontId="1" fillId="0" borderId="0" xfId="0" applyNumberFormat="1" applyFont="1"/>'
            .'</cellXfs></styleSheet>';
    }
}
