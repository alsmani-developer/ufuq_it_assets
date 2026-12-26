<?php

/*
 * Minimal single-sheet .xlsx writer for the report download.
 * No Composer package or PHP zip extension needed.
 */

const XLSX_PLAIN = 0;
const XLSX_TITLE = 1;
const XLSX_HEAD = 2;
const XLSX_CELL = 3;
const XLSX_TOTAL = 4;
const XLSX_BAND = 5;
const XLSX_HEAD_NUM = 6;
const XLSX_CELL_NUM = 7;
const XLSX_TOTAL_NUM = 8;

/**
 * @param array $rows   Rows in order; each row is a list of [value, style] cells.
 * @param array $widths Column widths, left to right.
 * @param array $merges Ranges such as "A11:D11".
 */
function xlsx_build(array $rows, array $widths, array $merges, bool $rtl): string
{
    $ns = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
    $rel = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
    $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';

    $cols = '';
    foreach ($widths as $i => $width) {
        $n = $i + 1;
        $cols .= '<col min="' . $n . '" max="' . $n . '" width="' . $width . '" customWidth="1"/>';
    }

    $data = '';
    foreach ($rows as $r => $cells) {
        if (!$cells) {
            continue;
        }
        $number = $r + 1;
        $height = ($cells[0][1] ?? XLSX_PLAIN) === XLSX_TITLE ? ' ht="21" customHeight="1"' : '';
        $data .= '<row r="' . $number . '"' . $height . '>';
        foreach ($cells as $c => [$value, $style]) {
            $ref = chr(65 + $c) . $number;
            if (is_int($value)) {
                $data .= '<c r="' . $ref . '" s="' . $style . '"><v>' . $value . '</v></c>';
            } elseif ((string) $value === '') {
                $data .= '<c r="' . $ref . '" s="' . $style . '"/>';
            } else {
                // Inline strings are never run as formulas.
                $data .= '<c r="' . $ref . '" s="' . $style . '" t="inlineStr"><is><t xml:space="preserve">'
                    . xlsx_text((string) $value) . '</t></is></c>';
            }
        }
        $data .= '</row>';
    }

    $merge = '';
    if ($merges) {
        $merge = '<mergeCells count="' . count($merges) . '">';
        foreach ($merges as $range) {
            $merge .= '<mergeCell ref="' . $range . '"/>';
        }
        $merge .= '</mergeCells>';
    }

    $sheet = $xml . '<worksheet xmlns="' . $ns . '">'
        . '<sheetPr><pageSetUpPr fitToPage="1"/></sheetPr>'
        . '<sheetViews><sheetView workbookViewId="0"' . ($rtl ? ' rightToLeft="1"' : '') . '/></sheetViews>'
        . '<sheetFormatPr defaultRowHeight="13.8"/>'
        . '<cols>' . $cols . '</cols>'
        . '<sheetData>' . $data . '</sheetData>'
        . $merge
        . '<pageMargins left="0.7" right="0.7" top="0.75" bottom="0.75" header="0.3" footer="0.3"/>'
        . '<pageSetup paperSize="9" fitToHeight="0" orientation="portrait"/>'
        . '</worksheet>';

    $type = 'application/vnd.openxmlformats-officedocument.spreadsheetml.';

    return xlsx_zip([
        '[Content_Types].xml' => $xml
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="' . $type . 'sheet.main+xml"/>'
            . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="' . $type . 'worksheet+xml"/>'
            . '<Override PartName="/xl/styles.xml" ContentType="' . $type . 'styles+xml"/>'
            . '</Types>',
        '_rels/.rels' => $xml
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="' . $rel . '/officeDocument" Target="xl/workbook.xml"/>'
            . '</Relationships>',
        'xl/workbook.xml' => $xml
            . '<workbook xmlns="' . $ns . '" xmlns:r="' . $rel . '">'
            . '<sheets><sheet name="IT Assets" sheetId="1" r:id="rId1"/></sheets>'
            . '</workbook>',
        'xl/_rels/workbook.xml.rels' => $xml
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="' . $rel . '/worksheet" Target="worksheets/sheet1.xml"/>'
            . '<Relationship Id="rId2" Type="' . $rel . '/styles" Target="styles.xml"/>'
            . '</Relationships>',
        'xl/styles.xml' => $xml . xlsx_styles($ns),
        'xl/worksheets/sheet1.xml' => $sheet,
    ]);
}

function xlsx_styles(string $ns): string
{
    $font = function (int $size, bool $bold, string $color = 'FF000000'): string {
        return '<font>' . ($bold ? '<b/>' : '') . '<sz val="' . $size . '"/><color rgb="' . $color . '"/>'
            . '<name val="Aptos Narrow"/><family val="2"/></font>';
    };
    $fill = function (string $color): string {
        return '<fill><patternFill patternType="solid"><fgColor rgb="' . $color . '"/>'
            . '<bgColor indexed="64"/></patternFill></fill>';
    };
    $xf = function (int $fontId, int $fillId, int $borderId, bool $center = false): string {
        return '<xf numFmtId="0" fontId="' . $fontId . '" fillId="' . $fillId . '" borderId="' . $borderId . '" xfId="0"'
            . ' applyFont="1" applyFill="1" applyBorder="1"'
            . ($center ? ' applyAlignment="1"><alignment horizontal="center"/></xf>' : '/>');
    };
    $side = '';
    foreach (['left', 'right', 'top', 'bottom'] as $edge) {
        $side .= '<' . $edge . ' style="thin"><color indexed="64"/></' . $edge . '>';
    }

    // The order of the cell formats matches the XLSX_* constants.
    $formats = [
        $xf(0, 0, 0),
        $xf(1, 0, 0),
        $xf(2, 2, 1),
        $xf(0, 0, 1),
        $xf(2, 0, 1),
        $xf(3, 3, 1),
        $xf(2, 2, 1, true),
        $xf(0, 0, 1, true),
        $xf(2, 0, 1, true),
    ];

    return '<styleSheet xmlns="' . $ns . '">'
        . '<fonts count="4">' . $font(11, false) . $font(16, true) . $font(11, true) . $font(11, true, 'FFFFFFFF') . '</fonts>'
        . '<fills count="4"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill>'
        . $fill('FFE6E6E6') . $fill('FF333333') . '</fills>'
        . '<borders count="2"><border><left/><right/><top/><bottom/><diagonal/></border>'
        . '<border>' . $side . '<diagonal/></border></borders>'
        . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
        . '<cellXfs count="' . count($formats) . '">' . implode('', $formats) . '</cellXfs>'
        . '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
        . '</styleSheet>';
}

function xlsx_text(string $value): string
{
    $value = preg_replace('/[^\x09\x0A\x0D\x20-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', $value) ?? '';
    return htmlspecialchars($value, ENT_QUOTES | ENT_XML1 | ENT_SUBSTITUTE, 'UTF-8');
}

/** Zip archive with stored (uncompressed) entries. */
function xlsx_zip(array $files): string
{
    $now = getdate();
    $time = ($now['hours'] << 11) | ($now['minutes'] << 5) | ($now['seconds'] >> 1);
    $date = (($now['year'] - 1980) << 9) | ($now['mon'] << 5) | $now['mday'];

    $body = '';
    $directory = '';
    foreach ($files as $name => $content) {
        $meta = pack('vvvvvVVVvv', 20, 0, 0, $time, $date, crc32($content), strlen($content), strlen($content), strlen($name), 0);
        $offset = strlen($body);
        $body .= "PK\x03\x04" . $meta . $name . $content;
        $directory .= "PK\x01\x02" . pack('v', 20) . $meta . pack('vvvVV', 0, 0, 0, 0, $offset) . $name;
    }

    return $body . $directory . "PK\x05\x06"
        . pack('vvvvVVv', 0, 0, count($files), count($files), strlen($directory), strlen($body), 0);
}
