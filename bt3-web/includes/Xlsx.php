<?php

/**
 * Tạo file Excel (.xlsx) bằng PHP thuần, không cần thư viện hay extension zip.
 * Một file .xlsx là một file ZIP chứa vài file XML; lớp này tự ghép các file XML đó
 * và tự đóng gói ZIP (nén deflate bằng zlib có sẵn trong PHP).
 *
 * $columns: [['key' => 'ten_cot_trong_mang', 'title' => 'Tiêu đề', 'type' => 'text|int|money|decimal|date', 'width' => 18], ...]
 * $rows   : danh sách mảng kết hợp, lấy giá trị theo 'key'.
 */
final class Xlsx
{
    // Chỉ số kiểu ô trong xl/styles.xml (cellXfs)
    private const S_DEFAULT = 0;
    private const S_HEADER = 1;
    private const S_MONEY = 2;
    private const S_DATE = 3;
    private const S_DECIMAL = 4;

    public static function build(string $sheetTitle, array $columns, array $rows): string
    {
        $files = [
            '[Content_Types].xml'        => self::contentTypes(),
            '_rels/.rels'                => self::rootRels(),
            'xl/workbook.xml'            => self::workbook($sheetTitle),
            'xl/_rels/workbook.xml.rels' => self::workbookRels(),
            'xl/styles.xml'              => self::styles(),
            'xl/worksheets/sheet1.xml'   => self::sheet($columns, $rows),
        ];
        return self::zip($files);
    }

    // ------------------------------------------------------------ các phần XML

    private static function xmlHeader(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n";
    }

    private static function contentTypes(): string
    {
        return self::xmlHeader()
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            . '</Types>';
    }

    private static function rootRels(): string
    {
        return self::xmlHeader()
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            . '</Relationships>';
    }

    private static function workbook(string $title): string
    {
        // Tên sheet tối đa 31 ký tự và không chứa []:*?/\
        $name = trim(preg_replace('/[\[\]:*?\/\\\\]/u', ' ', $title));
        $name = mb_substr($name === '' ? 'Sheet1' : $name, 0, 31);
        return self::xmlHeader()
            . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" '
            . 'xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<sheets><sheet name="' . self::esc($name) . '" sheetId="1" r:id="rId1"/></sheets>'
            . '</workbook>';
    }

    private static function workbookRels(): string
    {
        return self::xmlHeader()
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            . '</Relationships>';
    }

    private static function styles(): string
    {
        return self::xmlHeader()
            . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<numFmts count="1"><numFmt numFmtId="164" formatCode="dd/mm/yyyy"/></numFmts>'
            . '<fonts count="2">'
            . '<font><sz val="11"/><name val="Calibri"/></font>'
            . '<font><b/><sz val="11"/><name val="Calibri"/></font>'
            . '</fonts>'
            . '<fills count="3">'
            . '<fill><patternFill patternType="none"/></fill>'
            . '<fill><patternFill patternType="gray125"/></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FFE3ECE6"/><bgColor indexed="64"/></patternFill></fill>'
            . '</fills>'
            . '<borders count="2">'
            . '<border><left/><right/><top/><bottom/><diagonal/></border>'
            . '<border><left/><right/><top/><bottom style="thin"><color rgb="FF1C2B4A"/></bottom><diagonal/></border>'
            . '</borders>'
            . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            . '<cellXfs count="5">'
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            . '<xf numFmtId="0" fontId="1" fillId="2" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1"/>'
            . '<xf numFmtId="3" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
            . '<xf numFmtId="164" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
            . '<xf numFmtId="2" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
            . '</cellXfs>'
            . '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
            . '</styleSheet>';
    }

    private static function sheet(array $columns, array $rows): string
    {
        $colCount = count($columns);
        $lastCol = self::colName($colCount - 1);
        $lastRow = count($rows) + 1;

        $cols = '';
        foreach ($columns as $i => $c) {
            $w = (float) ($c['width'] ?? 16);
            $cols .= '<col min="' . ($i + 1) . '" max="' . ($i + 1) . '" width="' . $w . '" customWidth="1"/>';
        }

        $data = '<row r="1">';
        foreach ($columns as $i => $c) {
            $data .= self::textCell(self::colName($i) . '1', (string) $c['title'], self::S_HEADER);
        }
        $data .= '</row>';

        $r = 2;
        foreach ($rows as $row) {
            $data .= '<row r="' . $r . '">';
            foreach ($columns as $i => $c) {
                $ref = self::colName($i) . $r;
                $value = $row[$c['key']] ?? null;
                $data .= self::cell($ref, $value, $c['type'] ?? 'text');
            }
            $data .= '</row>';
            $r++;
        }

        return self::xmlHeader()
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<dimension ref="A1:' . $lastCol . $lastRow . '"/>'
            . '<sheetViews><sheetView workbookViewId="0">'
            . '<pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/>'
            . '<selection pane="bottomLeft" activeCell="A2" sqref="A2"/>'
            . '</sheetView></sheetViews>'
            . '<sheetFormatPr defaultRowHeight="15"/>'
            . '<cols>' . $cols . '</cols>'
            . '<sheetData>' . $data . '</sheetData>'
            . '<autoFilter ref="A1:' . $lastCol . $lastRow . '"/>'
            . '</worksheet>';
    }

    private static function cell(string $ref, $value, string $type): string
    {
        if ($value === null || $value === '') {
            return '';
        }
        switch ($type) {
            case 'int':
                return '<c r="' . $ref . '" s="' . self::S_DEFAULT . '"><v>' . (int) $value . '</v></c>';
            case 'money':
                return '<c r="' . $ref . '" s="' . self::S_MONEY . '"><v>' . self::num($value) . '</v></c>';
            case 'decimal':
                return '<c r="' . $ref . '" s="' . self::S_DECIMAL . '"><v>' . self::num($value) . '</v></c>';
            case 'date':
                $ts = strtotime((string) $value . ' 00:00:00 UTC');
                if ($ts === false) {
                    return self::textCell($ref, (string) $value, self::S_DEFAULT);
                }
                return '<c r="' . $ref . '" s="' . self::S_DATE . '"><v>' . ((int) floor($ts / 86400) + 25569) . '</v></c>';
            default:
                return self::textCell($ref, (string) $value, self::S_DEFAULT);
        }
    }

    private static function textCell(string $ref, string $text, int $style): string
    {
        return '<c r="' . $ref . '" s="' . $style . '" t="inlineStr"><is><t xml:space="preserve">' . self::esc($text) . '</t></is></c>';
    }

    private static function num($v): string
    {
        // Không dùng số mũ (1.0E+9) trong XML
        return rtrim(rtrim(number_format((float) $v, 4, '.', ''), '0'), '.');
    }

    /** Escape XML và bỏ ký tự điều khiển không hợp lệ. */
    private static function esc(string $s): string
    {
        $s = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $s) ?? '';
        return htmlspecialchars($s, ENT_XML1 | ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /** Tên cột Excel từ chỉ số 0: 0 => A, 25 => Z, 26 => AA. */
    private static function colName(int $index): string
    {
        $name = '';
        $n = $index + 1;
        while ($n > 0) {
            $mod = ($n - 1) % 26;
            $name = chr(65 + $mod) . $name;
            $n = intdiv($n - 1, 26);
        }
        return $name;
    }

    // ------------------------------------------------------------ đóng gói ZIP

    /** @param array<string,string> $files tên file => nội dung */
    private static function zip(array $files): string
    {
        $now = time();
        $dosTime = ((int) date('G', $now) << 11) | ((int) date('i', $now) << 5) | ((int) date('s', $now) >> 1);
        $dosDate = (((int) date('Y', $now) - 1980) << 9) | ((int) date('n', $now) << 5) | (int) date('j', $now);

        $out = '';
        $central = '';
        $offset = 0;
        $count = 0;
        foreach ($files as $name => $data) {
            $name = (string) $name;
            $crc = crc32($data);
            $comp = function_exists('gzdeflate') ? gzdeflate($data, 6) : false;
            if ($comp === false) {
                $method = 0;
                $comp = $data;
            } else {
                $method = 8;
            }
            $csize = strlen($comp);
            $usize = strlen($data);
            $nameLen = strlen($name);

            $local = pack('VvvvvvVVVvv', 0x04034b50, 20, 0x0800, $method, $dosTime, $dosDate, $crc, $csize, $usize, $nameLen, 0) . $name;
            $out .= $local . $comp;
            $central .= pack(
                'VvvvvvvVVVvvvvvVV',
                0x02014b50, 20, 20, 0x0800, $method, $dosTime, $dosDate, $crc, $csize, $usize, $nameLen, 0, 0, 0, 0, 0, $offset
            ) . $name;
            $offset += strlen($local) + $csize;
            $count++;
        }
        $end = pack('VvvvvVVv', 0x06054b50, 0, 0, $count, $count, strlen($central), $offset, 0);
        return $out . $central . $end;
    }
}
