<?php

namespace App\Services;

use Closure;

class XlsxExporter
{
    /**
     * Build an .xlsx file from rows and return the absolute path to a temp file.
     * Each row is an array of cells; each cell is a scalar or ['v' => value, 'type' => 'n'].
     *
     * @param string[] $headers
     * @param array<int, array<int, mixed>> $rows
     */
    public function build(string $sheetName, array $headers, array $rows): string
    {
        $sheetName = substr($this->escape($sheetName), 0, 31);
        $xml = $this->sheetXml($headers, $rows);

        $path = tempnam(sys_get_temp_dir(), 'xlsx_');
        $zip = new \ZipArchive();
        if ($zip->open($path, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
            throw new \RuntimeException('Unable to create xlsx archive.');
        }

        $zip->addFromString('[Content_Types].xml', $this->contentTypes());
        $zip->addFromString('_rels/.rels', $this->rootRels());
        $zip->addFromString('xl/workbook.xml', $this->workbook($sheetName));
        $zip->addFromString('xl/_rels/workbook.xml.rels', $this->workbookRels());
        $zip->addFromString('xl/styles.xml', $this->styles());
        $zip->addFromString('xl/worksheets/sheet1.xml', $xml);
        $zip->close();

        return $path;
    }

    /** @param string[] $headers */
    private function sheetXml(array $headers, array $rows): string
    {
        $cols = count($headers) + 1;
        $dimension = 'A1:' . $this->cellLetter(count($headers)) . ($cols > 0 ? count($rows) + 1 : 1);

        $out = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<dimension ref="' . $dimension . '"/><sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>'
            . '<sheetFormatPr defaultRowHeight="15"/>';
        $out .= '<cols>';
        foreach ($headers as $i => $h) {
            $width = max(12, min(42, strlen($h) + 6));
            $out .= '<col min="' . ($i + 1) . '" max="' . ($i + 1) . '" width="' . $width . '" customWidth="1"/>';
        }
        $out .= '</cols><sheetData>';

        // Header row (style 1 = bold white on brand blue)
        $out .= '<row r="1" spans="1:' . max(1, count($headers)) . '">';
        foreach ($headers as $i => $h) {
            $out .= '<c r="' . $this->cellLetter($i + 1) . '1" s="1" t="inlineStr"><is><t xml:space="preserve">' . $this->escape((string) $h) . '</t></is></c>';
        }
        $out .= '</row>';

        foreach ($rows as $rIdx => $row) {
            $r = $rIdx + 2;
            $out .= '<row r="' . $r . '">';
            foreach ($row as $cIdx => $cell) {
                $ref = $this->cellLetter($cIdx + 1) . $r;
                if (is_array($cell) && ($cell['type'] ?? '') === 'h') {
                    $out .= '<c r="' . $ref . '" s="1" t="inlineStr"><is><t xml:space="preserve">' . $this->escape((string) ($cell['v'] ?? '')) . '</t></is></c>';
                } elseif (is_array($cell) && ($cell['type'] ?? '') === 'n') {
                    $val = is_numeric($cell['v']) ? $cell['v'] + 0 : 0;
                    $out .= '<c r="' . $ref . '" s="2"><v>' . $val . '</v></c>';
                } elseif (is_numeric($cell) && !is_string($cell)) {
                    $out .= '<c r="' . $ref . '"><v>' . ($cell + 0) . '</v></c>';
                } else {
                    $out .= '<c r="' . $ref . '" t="inlineStr"><is><t xml:space="preserve">' . $this->escape((string) $cell) . '</t></is></c>';
                }
            }
            $out .= '</row>';
        }

        $out .= '</sheetData></worksheet>';
        return $out;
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

    private function rootRels(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            . '</Relationships>';
    }

    private function workbook(string $sheetName): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<sheets><sheet name="' . $sheetName . '" sheetId="1" r:id="rId1"/></sheets>'
            . '</workbook>';
    }

    private function workbookRels(): string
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
            . '<fonts count="3">'
            . '<font><sz val="11"/><name val="Calibri"/></font>'
            . '<font><b/><color rgb="FFFFFFFF"/><sz val="11"/><name val="Calibri"/></font>'
            . '<font><sz val="11"/><name val="Calibri"/></font>'
            . '</fonts>'
            . '<fills count="3">'
            . '<fill><patternFill patternType="none"/></fill>'
            . '<fill><patternFill patternType="gray125"/></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FF0E7490"/><bgColor indexed="64"/></patternFill></fill>'
            . '</fills>'
            . '<borders count="1"><border/></borders>'
            . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            . '<cellXfs count="3">'
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            . '<xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>'
            . '<xf numFmtId="4" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
            . '</cellXfs>'
            . '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
            . '</styleSheet>';
    }

    private function cellLetter(int $index): string
    {
        $letter = '';
        while ($index > 0) {
            $mod = ($index - 1) % 26;
            $letter = chr(65 + $mod) . $letter;
            $index = intdiv($index - $mod, 26);
        }
        return $letter ?: 'A';
    }

    private function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_XML1, 'UTF-8');
    }
}
