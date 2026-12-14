<?php
/**
 * Đăng nhập / đăng xuất / thông tin phiên / đổi mật khẩu.
 *   GET  ?action=me               -> người dùng hiện tại và CSRF token
 *   POST ?action=login            -> {username, password}
 *   POST ?action=logout
 *   POST ?action=change_password  -> {current_password, new_password}
 */
require __DIR__ . '/_init.php';

$action = (string) query('action', 'me');

switch ($action) {
    case 'me':
        require_method('GET');
        $u = Auth::user();
        api_ok(['user' => $u, 'csrf' => $u === null ? null : csrf_token()]);
        break;

    case 'login':
        require_method('POST');
        csrf_verify();
        $in = input_all();
        $username = trim((string) ($in['username'] ?? ''));
        $password = (string) ($in['password'] ?? '');
        $errors = [];
        if ($username === '') {
            $errors['username'] = 'Hãy nhập tên đăng nhập.';
        }
        if ($password === '') {
            $errors['password'] = 'Hãy nhập mật khẩu.';
        }
        if ($errors) {
            throw new ApiException('Hãy nhập tên đăng nhập và mật khẩu.', 422, $errors);
        }
        $user = Auth::login($username, $password);
        api_ok(['user' => $user, 'csrf' => csrf_token(), 'redirect' => 'dashboard.php']);
        break;

    case 'logout':
        require_method('POST');
        csrf_verify();
        Auth::logout();
        api_ok(['redirect' => 'login.php']);
        break;

    case 'change_password':
        require_method('POST');
        $user = Auth::requireApi();
        csrf_verify();
        $in = input_all();
        $current = (string) ($in['current_password'] ?? '');
        $new = (string) ($in['new_password'] ?? '');
        $errors = [];
        $hash = Db::val('SELECT password_hash FROM users WHERE user_id = :id', ['id' => $user['user_id']]);
        if ($current === '' || $hash === null || $hash === false || !password_verify($current, $hash)) {
            $errors['current_password'] = 'Mật khẩu hiện tại không đúng.';
        }
        $problem = Auth::passwordError($new);
        if ($problem !== null) {
            $errors['new_password'] = $problem;
        } elseif ($current !== '' && hash_equals($current, $new)) {
            $errors['new_password'] = 'Mật khẩu mới phải khác mật khẩu hiện tại.';
        }
        if ($errors) {
            throw new ApiException('Chưa đổi được mật khẩu. Hãy kiểm tra các ô được tô đỏ.', 422, $errors);
        }
        Db::exec('UPDATE users SET password_hash = :h WHERE user_id = :id', ['h' => password_hash($new, PASSWORD_DEFAULT), 'id' => $user['user_id']]);
        api_ok(null, ['message' => 'Đã đổi mật khẩu.']);
        break;

    default:
        throw new ApiException('Hành động không hợp lệ.', 400);
}
