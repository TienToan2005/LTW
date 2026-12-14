<?php

/**
 * Đăng nhập, phiên làm việc và phân quyền (admin / staff).
 * Quyền được kiểm tra ở PHP; CSDL chỉ lưu cột role.
 */
final class Auth
{
    /** Băm giả để thời gian xử lý như nhau dù tên đăng nhập có tồn tại hay không. */
    private const DUMMY_HASH = '$2y$10$Tcj0foVTnJIa6J7KJZ/LXe.yU9W02U1CU.VXfZx2.z2euSVSvOfQq';

    private const MAX_FAILS = 5;
    private const BLOCK_SECONDS = 60;

    private static bool $loaded = false;
    private static ?array $user = null;

    /** Người dùng đang đăng nhập (đọc lại từ CSDL mỗi request để khóa tài khoản có hiệu lực ngay). */
    public static function user(): ?array
    {
        if (self::$loaded) {
            return self::$user;
        }
        self::$loaded = true;
        $id = (int) ($_SESSION['user_id'] ?? 0);
        if ($id <= 0) {
            return null;
        }
        $row = Db::one(
            'SELECT user_id, username, full_name, role, is_active FROM users WHERE user_id = :id',
            ['id' => $id]
        );
        if ($row === null || (int) $row['is_active'] !== 1) {
            unset($_SESSION['user_id']);
            return null;
        }
        self::$user = self::publicUser($row);
        return self::$user;
    }

    public static function publicUser(array $row): array
    {
        return [
            'user_id'   => (int) $row['user_id'],
            'username'  => $row['username'],
            'full_name' => $row['full_name'],
            'role'      => $row['role'],
        ];
    }

    public static function isAdmin(): bool
    {
        $u = self::user();
        return $u !== null && $u['role'] === 'admin';
    }

    /** Dùng trong API: bắt buộc đăng nhập (và tùy chọn: bắt buộc là admin). */
    public static function requireApi(bool $adminOnly = false): array
    {
        $u = self::user();
        if ($u === null) {
            throw new ApiException('Bạn cần đăng nhập để tiếp tục.', 401, [], 'unauthenticated');
        }
        if ($adminOnly && $u['role'] !== 'admin') {
            throw new ApiException('Chỉ quản trị viên được thực hiện thao tác này.', 403, [], 'forbidden');
        }
        // Yêu cầu chỉ đọc thì nhả khóa session để các request AJAX song song không phải chờ nhau.
        if (request_method() === 'GET' && session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
        return $u;
    }

    /** Dùng trong trang: chưa đăng nhập thì chuyển về trang đăng nhập. */
    public static function requirePage(bool $adminOnly = false): array
    {
        $u = self::user();
        if ($u === null) {
            header('Location: login.php');
            exit;
        }
        if ($adminOnly && $u['role'] !== 'admin') {
            throw new ApiException('Chỉ quản trị viên được xem trang này.', 403);
        }
        return $u;
    }

    /** Đăng nhập; trả về thông tin người dùng hoặc ném ApiException. */
    public static function login(string $username, string $password): array
    {
        $now = time();
        if ((int) ($_SESSION['login_block_until'] ?? 0) > $now) {
            $wait = (int) $_SESSION['login_block_until'] - $now;
            throw new ApiException("Bạn đã nhập sai quá nhiều lần. Hãy thử lại sau $wait giây.", 429, [], 'throttled');
        }

        $row = Db::one('SELECT * FROM users WHERE username = :u', ['u' => $username]);
        $verified = password_verify($password, $row['password_hash'] ?? self::DUMMY_HASH);

        if ($row === null || !$verified || (int) $row['is_active'] !== 1) {
            $fails = (int) ($_SESSION['login_fails'] ?? 0) + 1;
            $_SESSION['login_fails'] = $fails;
            if ($fails >= self::MAX_FAILS) {
                $_SESSION['login_block_until'] = $now + self::BLOCK_SECONDS;
                $_SESSION['login_fails'] = 0;
            }
            if ($row !== null && $verified && (int) $row['is_active'] !== 1) {
                throw new ApiException('Tài khoản này đã bị khóa. Hãy liên hệ quản trị viên.', 401, [], 'locked');
            }
            throw new ApiException('Tên đăng nhập hoặc mật khẩu không đúng.', 401, [], 'bad_credentials');
        }

        session_regenerate_id(true);
        $_SESSION['user_id'] = (int) $row['user_id'];
        $_SESSION['login_fails'] = 0;
        unset($_SESSION['login_block_until']);
        $_SESSION['csrf'] = bin2hex(random_bytes(32));

        if (password_needs_rehash($row['password_hash'], PASSWORD_DEFAULT)) {
            Db::exec(
                'UPDATE users SET password_hash = :h WHERE user_id = :id',
                ['h' => password_hash($password, PASSWORD_DEFAULT), 'id' => (int) $row['user_id']]
            );
        }

        self::$loaded = false;
        self::$user = null;
        return self::user();
    }

    public static function logout(): void
    {
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $p = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
        }
        session_destroy();
        self::$loaded = false;
        self::$user = null;
    }

    /** Quy tắc mật khẩu: 8-72 byte (bcrypt chỉ dùng 72 byte đầu). */
    public static function passwordError(string $password): ?string
    {
        if (strlen($password) < 8) {
            return 'Mật khẩu phải có ít nhất 8 ký tự.';
        }
        if (strlen($password) > 72) {
            return 'Mật khẩu không được dài quá 72 ký tự.';
        }
        return null;
    }
}
