<?php

/**
 * Xuất dữ liệu ra CSV hoặc Excel (.xlsx) rồi gửi về trình duyệt dưới dạng tải xuống.
 * $columns: [['key' => ..., 'title' => ..., 'type' => 'text|int|money|decimal|date', 'width' => ...], ...]
 */
final class Export
{
    public static function send(string $format, string $baseName, string $sheetTitle, array $columns, array $rows): void
    {
        $file = $baseName . '_' . date('Ymd-Hi');
        header('Cache-Control: no-store');
        header('X-Content-Type-Options: nosniff');

        if ($format === 'xlsx') {
            $bytes = Xlsx::build($sheetTitle, $columns, $rows);
            header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
            header('Content-Disposition: attachment; filename="' . $file . '.xlsx"');
            header('Content-Length: ' . strlen($bytes));
            echo $bytes;
            exit;
        }

        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $file . '.csv"');
        $out = fopen('php://output', 'wb');
        fwrite($out, "\xEF\xBB\xBF"); // BOM để Excel đọc đúng tiếng Việt
        fputcsv($out, array_map(static fn ($c) => $c['title'], $columns));
        foreach ($rows as $row) {
            $line = [];
            foreach ($columns as $c) {
                $line[] = self::csvValue($row[$c['key']] ?? null, $c['type'] ?? 'text');
            }
            fputcsv($out, $line);
        }
        fclose($out);
        exit;
    }

    private static function csvValue($value, string $type)
    {
        if ($value === null) {
            return '';
        }
        if ($type === 'money' || $type === 'decimal' || $type === 'int') {
            return rtrim(rtrim(number_format((float) $value, 2, '.', ''), '0'), '.');
        }
        $s = (string) $value;
        // Chống CSV injection: ô bắt đầu bằng = + - @ có thể bị Excel hiểu là công thức.
        if ($s !== '' && strpos("=+-@\t\r", $s[0]) !== false) {
            $s = "'" . $s;
        }
        return $s;
    }
}
