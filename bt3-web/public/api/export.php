<?php
/**
 * Xuất danh sách ra CSV hoặc Excel, dùng đúng bộ lọc đang áp dụng trên màn hình.
 *   GET ?type=suppliers|transactions|evaluations&format=csv|xlsx&<các bộ lọc như API danh sách>
 */
require __DIR__ . '/_init.php';

require_method('GET');
Auth::requireApi();

$type = (string) query('type', '');
$format = (string) query('format', 'xlsx');
if (!in_array($format, ['csv', 'xlsx'], true)) {
    throw new ApiException('Định dạng xuất không hợp lệ.', 400);
}

$statusLabels = ['paid' => 'Đã trả', 'partial' => 'Trả một phần', 'unpaid' => 'Chưa trả', 'overdue' => 'Quá hạn'];

switch ($type) {
    case 'suppliers':
        $rows = supplier_search($_GET, 0, 0)['items'];
        foreach ($rows as &$r) {
            $r['status_label'] = $r['status'] === 'active' ? 'Đang hợp tác' : 'Ngừng hợp tác';
        }
        unset($r);
        Export::send($format, 'nha-cung-cap', 'Nhà cung cấp', [
            ['key' => 'supplier_code',    'title' => 'Mã NCC',               'type' => 'text',    'width' => 11],
            ['key' => 'supplier_name',    'title' => 'Tên nhà cung cấp',     'type' => 'text',    'width' => 42],
            ['key' => 'category_name',    'title' => 'Nhóm',                 'type' => 'text',    'width' => 26],
            ['key' => 'tax_code',         'title' => 'Mã số thuế',           'type' => 'text',    'width' => 16],
            ['key' => 'email',            'title' => 'Email',                'type' => 'text',    'width' => 32],
            ['key' => 'phone',            'title' => 'Điện thoại',           'type' => 'text',    'width' => 16],
            ['key' => 'address',          'title' => 'Địa chỉ',              'type' => 'text',    'width' => 48],
            ['key' => 'primary_contact',  'title' => 'Người liên hệ chính',  'type' => 'text',    'width' => 24],
            ['key' => 'credit_limit',     'title' => 'Hạn mức công nợ (₫)',  'type' => 'money',   'width' => 20],
            ['key' => 'outstanding',      'title' => 'Công nợ còn lại (₫)',  'type' => 'money',   'width' => 20],
            ['key' => 'overdue_amount',   'title' => 'Công nợ quá hạn (₫)',  'type' => 'money',   'width' => 20],
            ['key' => 'avg_rating',       'title' => 'Điểm đánh giá',        'type' => 'decimal', 'width' => 14],
            ['key' => 'status_label',     'title' => 'Trạng thái',           'type' => 'text',    'width' => 15],
        ], $rows);
        break;

    case 'transactions':
        $rows = transaction_search($_GET, 0, 0)['items'];
        foreach ($rows as &$r) {
            $r['status_label'] = $statusLabels[$r['display_status']] ?? $r['display_status'];
        }
        unset($r);
        Export::send($format, 'giao-dich-cong-no', 'Giao dịch công nợ', [
            ['key' => 'invoice_number',    'title' => 'Số hóa đơn',          'type' => 'text',  'width' => 18],
            ['key' => 'supplier_code',     'title' => 'Mã NCC',              'type' => 'text',  'width' => 11],
            ['key' => 'supplier_name',     'title' => 'Nhà cung cấp',        'type' => 'text',  'width' => 40],
            ['key' => 'transaction_date',  'title' => 'Ngày hóa đơn',        'type' => 'date',  'width' => 14],
            ['key' => 'due_date',          'title' => 'Hạn thanh toán',      'type' => 'date',  'width' => 15],
            ['key' => 'description',       'title' => 'Nội dung',            'type' => 'text',  'width' => 40],
            ['key' => 'total_amount',      'title' => 'Tổng tiền (₫)',       'type' => 'money', 'width' => 18],
            ['key' => 'paid_amount',       'title' => 'Đã thanh toán (₫)',   'type' => 'money', 'width' => 18],
            ['key' => 'remaining_amount',  'title' => 'Còn lại (₫)',         'type' => 'money', 'width' => 18],
            ['key' => 'status_label',      'title' => 'Trạng thái',          'type' => 'text',  'width' => 15],
            ['key' => 'days_overdue',      'title' => 'Số ngày quá hạn',     'type' => 'int',   'width' => 16],
            ['key' => 'created_by_name',   'title' => 'Người nhập',          'type' => 'text',  'width' => 22],
        ], $rows);
        break;

    case 'evaluations':
        $rows = evaluation_search($_GET, 0, 0)['items'];
        Export::send($format, 'danh-gia-nha-cung-cap', 'Đánh giá nhà cung cấp', [
            ['key' => 'evaluation_date', 'title' => 'Ngày đánh giá',   'type' => 'date',    'width' => 15],
            ['key' => 'supplier_code',   'title' => 'Mã NCC',          'type' => 'text',    'width' => 11],
            ['key' => 'supplier_name',   'title' => 'Nhà cung cấp',    'type' => 'text',    'width' => 40],
            ['key' => 'quality_score',   'title' => 'Chất lượng',      'type' => 'int',     'width' => 12],
            ['key' => 'delivery_score',  'title' => 'Giao hàng',       'type' => 'int',     'width' => 12],
            ['key' => 'service_score',   'title' => 'Dịch vụ',         'type' => 'int',     'width' => 12],
            ['key' => 'overall_score',   'title' => 'Điểm chung',      'type' => 'decimal', 'width' => 12],
            ['key' => 'comment',         'title' => 'Nhận xét',        'type' => 'text',    'width' => 60],
            ['key' => 'evaluator_name',  'title' => 'Người đánh giá',  'type' => 'text',    'width' => 22],
        ], $rows);
        break;

    default:
        throw new ApiException('Loại dữ liệu cần xuất không hợp lệ.', 400);
}
