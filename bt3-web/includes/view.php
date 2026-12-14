<?php
/**
 * Hàm hỗ trợ dựng HTML ở phía máy chủ cho các trang dùng form: định dạng số và ngày, nhãn trạng thái,
 * thông báo sau khi lưu (flash), phân trang, liên kết sắp xếp.
 * Cùng quy ước hiển thị với assets/js/app.js để giao diện không đổi.
 */

// ---------------------------------------------------------------- định dạng

/** 1234567.5 thành 1.234.567,5 (số nguyên thì không có phần thập phân). */
function fmt_num($n): string
{
    $n = (float) $n;
    return number_format($n, abs($n - round($n)) < 0.005 ? 0 : 2, ',', '.');
}

function fmt_money($n): string
{
    return fmt_num($n) . ' ₫';
}

/** 4,5 thành "4,50". */
function fmt_score($n): string
{
    return number_format((float) $n, 2, ',', '.');
}

/** 2026-10-26 hoặc 2026-10-26 08:30:00 thành 26/10/2026. */
function fmt_date(?string $s): string
{
    if ($s === null || $s === '') {
        return '';
    }
    return preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $s, $m) ? "$m[3]/$m[2]/$m[1]" : $s;
}

function fmt_datetime(?string $s): string
{
    if ($s === null || $s === '') {
        return '';
    }
    return fmt_date($s) . (preg_match('/(\d{2}:\d{2})/', $s, $m) ? ' ' . $m[1] : '');
}

// ---------------------------------------------------------------- thành phần HTML nhỏ

function pill(string $class, string $text): string
{
    return '<span class="pill ' . e($class) . '">' . e($text) . '</span>';
}

function payment_pill(string $status, int $daysOverdue = 0): string
{
    switch ($status) {
        case 'overdue':
            return pill('pill-overdue', 'Quá hạn ' . fmt_num($daysOverdue) . ' ngày');
        case 'partial':
            return pill('pill-partial', 'Trả một phần');
        case 'paid':
            return pill('pill-paid', 'Đã trả');
        default:
            return pill('pill-unpaid', 'Chưa trả');
    }
}

function supplier_pill(string $status): string
{
    return $status === 'active' ? pill('pill-active', 'Đang hợp tác') : pill('pill-inactive', 'Ngừng hợp tác');
}

function role_pill(string $role): string
{
    return $role === 'admin' ? pill('pill-role-admin', 'Quản trị viên') : pill('pill-role-staff', 'Nhân viên');
}

/** Năm sao (có nửa sao) và số điểm; null là chưa đánh giá. */
function stars_html($value): string
{
    if ($value === null || $value === '') {
        return '<span class="text-secondary small">Chưa đánh giá</span>';
    }
    $v = round((float) $value * 2) / 2;
    $html = '<span class="stars" aria-hidden="true">';
    for ($i = 1; $i <= 5; $i++) {
        $html .= $v >= $i ? '<i class="bi bi-star-fill"></i>' : ($v >= $i - 0.5 ? '<i class="bi bi-star-half"></i>' : '<i class="bi bi-star"></i>');
    }
    return $html . '</span><span class="rating-num">' . fmt_score($value) . '</span><span class="visually-hidden"> trên 5 sao</span>';
}

/** Chữ cái đầu của tên thương hiệu (bỏ tiền tố Công ty TNHH / CP...). */
function brand_initial(string $name): string
{
    $s = trim($name);
    $s = preg_replace('/^(công ty|cty)\s+/iu', '', $s);
    $s = preg_replace('/^(trách nhiệm hữu hạn|tnhh|cổ phần|cp)\s+/iu', '', $s);
    $s = preg_replace('/^(một thành viên|mtv)\s+/iu', '', $s);
    return $s === '' ? '?' : mb_strtoupper(mb_substr($s, 0, 1));
}

/** Ô logo vuông: ảnh nếu có, không thì chữ cái đầu. */
function logo_box(array $supplier): string
{
    if (!empty($supplier['logo_url'])) {
        return '<span class="logo-box"><img src="' . e($supplier['logo_url']) . '" alt="" loading="lazy"></span>';
    }
    return '<span class="logo-box" aria-hidden="true">' . e(brand_initial((string) $supplier['supplier_name'])) . '</span>';
}

/** Thanh mức dùng hạn mức: công nợ so với hạn mức. */
function usage_bar(float $outstanding, float $limit): string
{
    if (!($limit > 0)) {
        return '<div class="small ' . ($outstanding > 0 ? 'text-danger' : 'text-secondary') . '">Chưa cấp hạn mức</div>';
    }
    $pct = min(100, (int) round($outstanding / $limit * 100));
    $cls = $outstanding > $limit ? 'over' : ($pct >= 80 ? 'warn' : '');
    return '<div class="usage ' . $cls . '" role="img" aria-label="Đã dùng ' . (int) round($outstanding / $limit * 100) . '% hạn mức"><span style="width:' . $pct . '%"></span></div>';
}

// ---------------------------------------------------------------- thông báo sau khi lưu, chuyển hướng

/** Ghi một thông báo hiện ở trang kế tiếp ($type: success, warning, danger). */
function flash(string $type, string $message): void
{
    $_SESSION['flash'][] = [$type, $message];
}

/** In các thông báo đang chờ rồi xóa chúng. */
function render_flash(): void
{
    $items = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    foreach ($items as [$type, $message]) {
        $icon = ['success' => 'bi-check-circle-fill', 'warning' => 'bi-exclamation-triangle-fill', 'danger' => 'bi-exclamation-octagon-fill'][$type] ?? 'bi-info-circle-fill';
        echo '<div class="alert alert-' . e($type) . ' flash d-flex align-items-start gap-2" role="' . ($type === 'danger' ? 'alert' : 'status') . '">'
            . '<i class="bi ' . $icon . ' mt-1" aria-hidden="true"></i><div>' . e($message) . '</div></div>' . "\n";
    }
}

/** Chuyển sang trang khác (Post/Redirect/Get: gửi form xong thì chuyển trang để F5 không gửi lại). */
function redirect(string $url): void
{
    header('Location: ' . $url);
    exit;
}

/** Yêu cầu AJAX chỉ lấy phần danh sách (không phải cả trang). */
function is_partial(): bool
{
    return ($_SERVER['HTTP_X_PARTIAL'] ?? '') === '1';
}

/** Gửi header cho phản hồi là một đoạn HTML (kết quả tìm kiếm AJAX). */
function partial_headers(): void
{
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store');
}

// ---------------------------------------------------------------- phân trang, sắp xếp, địa chỉ có tham số

/** Địa chỉ tương đối "?a=1&b=2" từ mảng tham số, bỏ tham số rỗng. */
function query_url(array $params): string
{
    $clean = [];
    foreach ($params as $k => $v) {
        if ($v !== null && $v !== '' && $v !== false) {
            $clean[$k] = $v === true ? '1' : $v;
        }
    }
    return $clean ? '?' . http_build_query($clean) : '?';
}

/** Dòng "Hiển thị a đến b trong n kết quả" và các nút trang. $params: bộ lọc hiện tại (không gồm page). */
function pager_html(int $total, int $page, int $per, array $params): string
{
    $pages = max(1, (int) ceil($total / $per));
    $from = $total === 0 ? 0 : ($page - 1) * $per + 1;
    $to = min($total, $page * $per);
    $html = '<div class="list-foot"><div>' . ($total === 0 ? 'Không có kết quả' : 'Hiển thị ' . fmt_num($from) . ' đến ' . fmt_num($to) . ' trong ' . fmt_num($total) . ' kết quả') . '</div>';
    if ($pages > 1) {
        $list = [];
        if ($pages <= 7) {
            $list = range(1, $pages);
        } else {
            $list[] = 1;
            if ($page > 3) {
                $list[] = '…';
            }
            for ($i = max(2, $page - 1); $i <= min($pages - 1, $page + 1); $i++) {
                $list[] = $i;
            }
            if ($page < $pages - 2) {
                $list[] = '…';
            }
            $list[] = $pages;
        }
        $link = static function (string $label, ?int $target, bool $disabled, bool $active, string $aria = '') use ($params): string {
            $cls = 'page-item' . ($disabled ? ' disabled' : '') . ($active ? ' active' : '');
            if ($disabled || $target === null) {
                return '<li class="' . $cls . '"><span class="page-link">' . $label . '</span></li>';
            }
            return '<li class="' . $cls . '"><a class="page-link" data-live-link href="' . e(query_url($params + ['page' => $target > 1 ? $target : null])) . '"'
                . ($aria !== '' ? ' aria-label="' . e($aria) . '"' : '') . ($active ? ' aria-current="page"' : '') . '>' . $label . '</a></li>';
        };
        $html .= '<nav aria-label="Phân trang"><ul class="pagination">'
            . $link('<i class="bi bi-chevron-left"></i>', $page - 1, $page <= 1, false, 'Trang trước');
        foreach ($list as $p) {
            $html .= $p === '…' ? $link('…', null, true, false) : $link((string) $p, (int) $p, false, $p === $page);
        }
        $html .= $link('<i class="bi bi-chevron-right"></i>', $page + 1, $page >= $pages, false, 'Trang sau') . '</ul></nav>';
    }
    return $html . '</div>';
}

/**
 * Tiêu đề cột bấm để sắp xếp. $state: bộ lọc hiện tại gồm cả sort và dir.
 * $defaultDir: chiều khi bấm vào cột lần đầu.
 */
function sort_th(string $label, string $key, array $state, string $defaultDir = 'asc', string $class = ''): string
{
    $on = ($state['sort'] ?? '') === $key;
    $dir = $on ? ($state['dir'] === 'asc' ? 'desc' : 'asc') : $defaultDir;
    $params = $state;
    unset($params['page']);
    $params['sort'] = $key;
    $params['dir'] = $dir;
    $icon = $on ? ($state['dir'] === 'asc' ? 'bi-arrow-up' : 'bi-arrow-down') : 'bi-arrow-down-up';
    return '<th class="sortable' . ($on ? ' sorted' : '') . ($class !== '' ? ' ' . e($class) : '') . '"' . ' aria-sort="' . ($on ? ($state['dir'] === 'asc' ? 'ascending' : 'descending') : 'none') . '">'
        . '<a class="th-sort" data-live-link href="' . e(query_url($params)) . '">' . e($label) . ' <i class="bi ' . $icon . ' sort-ind" aria-hidden="true"></i></a></th>';
}

/** Dòng báo trạng thái trống trong bảng. */
function empty_row(int $colspan, string $title, string $text = '', string $actionHtml = ''): string
{
    return '<tr class="state-row"><td colspan="' . $colspan . '"><div class="state-title">' . e($title) . '</div>'
        . ($text !== '' ? '<div>' . e($text) . '</div>' : '') . ($actionHtml !== '' ? '<div class="mt-2">' . $actionHtml . '</div>' : '') . '</td></tr>';
}

/** Nút xóa bằng AJAX: bấm thì hỏi xác nhận rồi gọi API xóa (assets/js/interact.js). */
function delete_button(string $apiUrl, array $body, string $title, string $message, string $label): string
{
    return '<button type="button" class="btn btn-outline-danger btn-icon" data-delete-url="' . e($apiUrl) . '" data-delete-body="' . e(json_encode($body)) . '"'
        . ' data-delete-title="' . e($title) . '" data-delete-message="' . e($message) . '" title="Xóa" aria-label="' . e($label) . '"><i class="bi bi-trash"></i></button>';
}
