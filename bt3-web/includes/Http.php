<?php
/**
 * Hàm hỗ trợ HTTP / JSON cho các endpoint API.
 *
 * Quy ước phản hồi:
 *   thành công : {"ok": true,  "data": ...}
 *   thất bại   : {"ok": false, "message": "...", "errors": {"truong": "..."}, "code": "..."}
 */

function json_response($payload, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR);
    exit;
}

function api_ok($data = null, array $extra = []): void
{
    json_response(['ok' => true, 'data' => $data] + $extra);
}

function request_method(): string
{
    return strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
}

/** Chỉ cho phép một số phương thức HTTP, ngược lại trả 405. */
function require_method(string ...$allowed): void
{
    if (!in_array(request_method(), $allowed, true)) {
        header('Allow: ' . implode(', ', $allowed));
        throw new ApiException('Phương thức không được hỗ trợ.', 405);
    }
}

/** Dữ liệu gửi lên: JSON body hoặc form (kể cả multipart). */
function input_all(): array
{
    static $data = null;
    if ($data !== null) {
        return $data;
    }
    $contentType = $_SERVER['CONTENT_TYPE'] ?? '';
    if (stripos($contentType, 'application/json') !== false) {
        $raw = (string) file_get_contents('php://input');
        $decoded = json_decode($raw, true);
        if ($raw !== '' && !is_array($decoded)) {
            throw new ApiException('Dữ liệu JSON không hợp lệ.', 400);
        }
        $data = is_array($decoded) ? $decoded : [];
    } else {
        $data = $_POST;
    }
    return $data;
}

/** Lấy một tham số trên query string (?a=b). */
function query(string $key, $default = null)
{
    return $_GET[$key] ?? $default;
}

/** Tham số phân trang: [trang, số dòng/trang, offset]. perPage = 0 nghĩa là lấy tất cả. */
function paging(int $defaultPerPage = 10, int $maxPerPage = 100): array
{
    $page = max(1, (int) query('page', 1));
    $per = (int) query('per_page', $defaultPerPage);
    if ($per < 1) {
        $per = $defaultPerPage;
    }
    $per = min($per, $maxPerPage);
    return [$page, $per, ($page - 1) * $per];
}

// ---------------------------------------------------------------- CSRF

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

/** Kiểm tra token CSRF gửi kèm (header X-CSRF-Token hoặc trường _csrf). */
function csrf_verify(): void
{
    $sent = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($_POST['_csrf'] ?? '');
    $expected = (string) ($_SESSION['csrf'] ?? '');
    if ($expected === '' || !is_string($sent) || !hash_equals($expected, $sent)) {
        throw new ApiException('Phiên làm việc không hợp lệ hoặc đã hết hạn. Hãy tải lại trang rồi thử lại.', 403, [], 'csrf');
    }
}

// ---------------------------------------------------------------- Định dạng dữ liệu trả về

function to_float($v): float
{
    return (float) $v;
}

function to_float_or_null($v): ?float
{
    return $v === null ? null : (float) $v;
}
