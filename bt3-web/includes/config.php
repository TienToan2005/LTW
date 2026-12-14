<?php
/**
 * Cấu hình ứng dụng.
 *
 * Mặc định chạy với XAMPP (MySQL/MariaDB trên 127.0.0.1, user root, mật khẩu rỗng).
 * Muốn đổi: đặt biến môi trường SRM_DB_* hoặc tạo file includes/config.local.php
 * trả về một mảng cùng cấu trúc (chỉ cần khai báo phần muốn ghi đè).
 */

$env = static function (string $key, $default = null) {
    $value = getenv($key);
    return ($value === false || $value === '') ? $default : $value;
};

$config = [
    'app_name' => 'Sổ nhà cung cấp',
    'timezone' => 'Asia/Ho_Chi_Minh',
    // Bật debug (SRM_DEBUG=1) để hiện chi tiết lỗi trong phản hồi API.
    'debug'    => $env('SRM_DEBUG', '0') === '1',
    'db'       => [
        'host'    => $env('SRM_DB_HOST', '127.0.0.1'),
        'port'    => (int) $env('SRM_DB_PORT', 3306),
        'name'    => $env('SRM_DB_NAME', 'supplier_srm'),
        'user'    => $env('SRM_DB_USER', 'root'),
        'pass'    => $env('SRM_DB_PASS', ''),
        'charset' => 'utf8mb4',
    ],
    'session'  => [
        'name'         => 'SRMSESSID',
        'idle_timeout' => 7200, // giây không hoạt động thì tự đăng xuất
    ],
    'upload'   => [
        'logo_max_bytes'    => 2 * 1024 * 1024,
        'invoice_max_bytes' => 5 * 1024 * 1024,
    ],
    'export'   => [
        'max_rows' => 20000,
    ],
];

$local = __DIR__ . '/config.local.php';
if (is_file($local)) {
    $config = array_replace_recursive($config, require $local);
}

return $config;
