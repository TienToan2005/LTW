<?php
/**
 * Khởi động ứng dụng: cấu hình, autoload, xử lý lỗi, session, header bảo mật.
 * Mọi trang và API đều require file này đầu tiên.
 */

define('APP_ROOT', dirname(__DIR__));
define('PUBLIC_PATH', APP_ROOT . '/public');
define('STORAGE_PATH', APP_ROOT . '/storage');

require __DIR__ . '/helpers.php';
require __DIR__ . '/Http.php';
require __DIR__ . '/view.php';
require __DIR__ . '/search.php';

// Tự nạp các class tiện ích trong includes/ (Db, Auth, Validator, Upload, Export...)
spl_autoload_register(static function (string $class): void {
    $file = __DIR__ . '/' . $class . '.php';
    if (is_file($file)) {
        require $file;
    }
});

date_default_timezone_set((string) config('timezone', 'Asia/Ho_Chi_Minh'));

error_reporting(E_ALL);
ini_set('display_errors', config('debug') ? '1' : '0');
ini_set('log_errors', '1');

// Biến warning/notice thành exception để lỗi không bị bỏ qua âm thầm.
set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
    if (!(error_reporting() & $severity)) {
        return false;
    }
    if ($severity === E_DEPRECATED || $severity === E_USER_DEPRECATED) {
        error_log("Deprecated: $message in $file:$line");
        return true;
    }
    throw new ErrorException($message, 0, $severity, $file, $line);
});

set_exception_handler(static function (Throwable $e): void {
    if ($e instanceof ApiException) {
        $status = $e->status;
        $payload = ['ok' => false, 'message' => $e->getMessage(), 'errors' => (object) $e->errors, 'code' => $e->codeName];
    } else {
        error_log(get_class($e) . ': ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
        $status = 500;
        $payload = [
            'ok'      => false,
            'message' => config('debug')
                ? get_class($e) . ': ' . $e->getMessage() . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ')'
                : 'Đã xảy ra lỗi máy chủ. Vui lòng thử lại sau.',
            'errors'  => (object) [],
            'code'    => 'server_error',
        ];
    }

    if (defined('IS_API')) {
        json_response($payload, $status);
    }

    if (!headers_sent()) {
        http_response_code($status);
        header('Content-Type: text/html; charset=utf-8');
    }
    $title = $status === 403 ? 'Không có quyền truy cập' : ($status === 404 ? 'Không tìm thấy trang' : 'Đã xảy ra lỗi');
    echo '<!doctype html><html lang="vi"><meta charset="utf-8"><title>' . e($title) . '</title>'
        . '<body style="font-family:system-ui,sans-serif;max-width:32rem;margin:4rem auto;padding:0 1rem">'
        . '<h1>' . e($title) . '</h1><p>' . e($payload['message']) . '</p>'
        . '<p><a href="index.php">Về trang chủ</a></p></body></html>';
    exit;
});

header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
header('Referrer-Policy: same-origin');

// Session an toàn: cookie chỉ gửi qua HTTP (không đọc được bằng JavaScript), SameSite=Lax.
if (session_status() === PHP_SESSION_NONE) {
    $sessionCfg = config('session');
    session_name($sessionCfg['name']);
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'secure'   => is_https(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();

    $now = time();
    if (isset($_SESSION['last_activity']) && $now - (int) $_SESSION['last_activity'] > (int) $sessionCfg['idle_timeout']) {
        $_SESSION = [];
        session_regenerate_id(true);
    }
    $_SESSION['last_activity'] = $now;
}
