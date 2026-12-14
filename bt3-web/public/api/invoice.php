<?php
/**
 * Tải / xem file hóa đơn đính kèm. File nằm ngoài thư mục public (storage/invoices)
 * nên chỉ lấy được qua endpoint này, sau khi đã đăng nhập.
 *   GET ?id=<transaction_id>
 */
require __DIR__ . '/_init.php';

require_method('GET');
Auth::requireApi();

$row = Db::one(
    'SELECT supplier_code, invoice_number, invoice_file_path FROM v_supply_transactions WHERE transaction_id = :id',
    ['id' => (int) query('id', 0)]
);
if ($row === null || empty($row['invoice_file_path'])) {
    throw new ApiException('Giao dịch này chưa có file hóa đơn.', 404);
}
$path = Upload::absolute($row['invoice_file_path'], 'invoice');
if ($path === null || !is_file($path)) {
    throw new ApiException('Không tìm thấy file hóa đơn trên máy chủ.', 404);
}

$mime = Upload::detectMime($path);
$ext = ['application/pdf' => 'pdf', 'image/jpeg' => 'jpg', 'image/png' => 'png'][$mime] ?? null;
if ($ext === null) {
    throw new ApiException('Định dạng file hóa đơn không được hỗ trợ.', 415);
}

// Tên file tải về chỉ gồm ký tự an toàn
$safe = preg_replace('/[^A-Za-z0-9._-]+/', '-', $row['supplier_code'] . '-' . $row['invoice_number']);
$filename = 'hoa-don-' . trim((string) $safe, '-') . '.' . $ext;

header('Content-Type: ' . $mime);
header('Content-Length: ' . filesize($path));
header('Content-Disposition: inline; filename="' . $filename . '"');
header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
readfile($path);
exit;
