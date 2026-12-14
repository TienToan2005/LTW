<?php
/**
 * Hàm tiện ích dùng chung. Không phụ thuộc cơ sở dữ liệu.
 */

/** Đọc cấu hình theo đường dẫn "db.host". */
function config(?string $path = null, $default = null)
{
    static $cfg = null;
    if ($cfg === null) {
        $cfg = require __DIR__ . '/config.php';
    }
    if ($path === null) {
        return $cfg;
    }
    $cur = $cfg;
    foreach (explode('.', $path) as $segment) {
        if (!is_array($cur) || !array_key_exists($segment, $cur)) {
            return $default;
        }
        $cur = $cur[$segment];
    }
    return $cur;
}

/** Escape HTML. */
function e($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * Làm sạch dữ liệu người dùng gõ vào form (giống test_input() của w3schools):
 * bỏ khoảng trắng đầu/cuối và dấu gạch chéo thừa. Chưa mã hóa HTML ở đây, vì dữ liệu
 * phải lưu vào MySQL đúng như người dùng gõ; chỉ mã hóa bằng e() khi in ra trang.
 */
function test_input($data): string
{
    return stripslashes(trim((string) $data));
}

function is_https(): bool
{
    if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') {
        return true;
    }
    return ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
}

/** Escape ký tự đặc biệt của LIKE (% _ \). */
function like_escape(string $s): string
{
    return addcslashes($s, '%_\\');
}

/**
 * Tìm kiếm tiếng Việt không phân biệt dấu.
 * Bảng mã utf8mb4_unicode_ci đã bỏ qua dấu thanh và chữ hoa/thường (a = á = ạ), nhưng coi Đ khác D.
 * Vì vậy ta đổi Đ/đ thành D/d ở cả từ khóa (fold_term) lẫn cột cần tìm (sql_fold).
 */
function fold_term(string $s): string
{
    return strtr($s, ['Đ' => 'D', 'đ' => 'd']);
}

/** Biểu thức SQL bỏ phân biệt Đ/D cho một cột, dùng cùng fold_term() ở phía từ khóa. */
function sql_fold(string $column): string
{
    return "REPLACE(REPLACE($column, 'Đ', 'D'), 'đ', 'd')";
}

/** Ngày hôm nay theo múi giờ cấu hình, dạng Y-m-d. */
function today(): string
{
    return date('Y-m-d');
}

/** Số lượng byte dạng dễ đọc (2 MB). */
function human_bytes(int $bytes): string
{
    if ($bytes >= 1048576) {
        return rtrim(rtrim(number_format($bytes / 1048576, 1, '.', ''), '0'), '.') . ' MB';
    }
    return max(1, (int) round($bytes / 1024)) . ' KB';
}

/** Biểu tượng chọn cho nhóm nhà cung cấp: tên icon Bootstrap Icons => nhãn hiển thị. */
const CATEGORY_ICONS = [
    'bi-tag' => 'Chung', 'bi-bricks' => 'Vật liệu', 'bi-gear-wide-connected' => 'Máy móc', 'bi-tools' => 'Dụng cụ',
    'bi-cpu' => 'Công nghệ', 'bi-pencil' => 'Văn phòng phẩm', 'bi-truck' => 'Vận tải', 'bi-box-seam' => 'Bao bì',
    'bi-briefcase' => 'Dịch vụ', 'bi-lightning-charge' => 'Năng lượng', 'bi-droplet' => 'Hóa chất',
    'bi-shop' => 'Thương mại', 'bi-snow' => 'Điện lạnh',
];
