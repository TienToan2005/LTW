<?php
/**
 * Quản lý tài khoản (chỉ admin). Tài khoản không bị xóa, chỉ khóa / mở vì còn gắn với giao dịch và đánh giá.
 * Mỗi action tự chứa kiểm tra dữ liệu và câu SQL.
 *   GET  ?action=list
 *   POST ?action=create          -> {username, full_name, role, password}
 *   POST ?action=update          -> {user_id, full_name, role, is_active}
 *   POST ?action=reset_password  -> {user_id, password}
 */
require __DIR__ . '/_init.php';

$action = (string) query('action', 'list');

/** Một tài khoản (không có mật khẩu), ép kiểu cho JSON. Trả về null nếu không có. */
function user_row(int $id): ?array
{
    $row = Db::one(
        'SELECT u.user_id, u.username, u.full_name, u.role, u.is_active, u.created_at,
                0 AS transaction_count, 0 AS evaluation_count
           FROM users u WHERE u.user_id = :id',
        ['id' => $id]
    );
    if ($row === null) {
        return null;
    }
    $row['user_id'] = (int) $row['user_id'];
    $row['is_active'] = (int) $row['is_active'] === 1;
    $row['transaction_count'] = (int) $row['transaction_count'];
    $row['evaluation_count'] = (int) $row['evaluation_count'];
    return $row;
}

/** Mật khẩu phải từ 8 đến 72 ký tự. Trả về câu báo lỗi hoặc null nếu hợp lệ. */
function password_problem(string $password): ?string
{
    if (strlen($password) < 8) {
        return 'Mật khẩu phải có ít nhất 8 ký tự.';
    }
    if (strlen($password) > 72) {
        return 'Mật khẩu không được dài quá 72 ký tự.';
    }
    return null;
}

switch ($action) {
    case 'list':
        require_method('GET');
        Auth::requireApi(true);
        $rows = Db::all(
            'SELECT u.user_id, u.username, u.full_name, u.role, u.is_active, u.created_at,
                    (SELECT COUNT(*) FROM supply_transactions t WHERE t.created_by = u.user_id) AS transaction_count,
                    (SELECT COUNT(*) FROM supplier_evaluations e WHERE e.evaluated_by = u.user_id) AS evaluation_count
               FROM users u ORDER BY u.is_active DESC, u.role, u.username'
        );
        foreach ($rows as &$r) {
            $r['user_id'] = (int) $r['user_id'];
            $r['is_active'] = (int) $r['is_active'] === 1;
            $r['transaction_count'] = (int) $r['transaction_count'];
            $r['evaluation_count'] = (int) $r['evaluation_count'];
        }
        unset($r);
        api_ok(['items' => $rows]);
        break;

    case 'create':
        require_method('POST');
        Auth::requireApi(true);
        csrf_verify();

        $v = new Validator(input_all());
        $username = $v->str('username', 'Tên đăng nhập', [
            'required' => true, 'min' => 3, 'max' => 50,
            'pattern' => '/^[A-Za-z0-9_.-]+$/', 'pattern_msg' => 'Tên đăng nhập chỉ gồm chữ không dấu, số, dấu chấm, gạch ngang hoặc gạch dưới.',
        ]);
        $fullName = $v->str('full_name', 'Họ tên', ['required' => true, 'max' => 100]);
        $role = $v->enum('role', 'Vai trò', ['admin', 'staff'], ['required' => true]);
        $password = (string) $v->raw('password');
        $problem = password_problem($password);
        if ($problem !== null) {
            $v->fail('password', $problem);
        }
        $v->assert();

        try {
            $id = Db::insert(
                'INSERT INTO users (username, password_hash, full_name, role, is_active) VALUES (:u, :h, :n, :r, 1)',
                ['u' => $username, 'h' => password_hash($password, PASSWORD_DEFAULT), 'n' => $fullName, 'r' => $role]
            );
        } catch (PDOException $e) {
            if (Db::errno($e) === 1062) {
                throw new ApiException('Tên đăng nhập đã tồn tại.', 422, ['username' => 'Tên đăng nhập đã tồn tại. Hãy chọn tên khác.']);
            }
            throw $e;
        }
        api_ok(user_row($id), ['message' => 'Đã tạo tài khoản.']);
        break;

    case 'update':
        require_method('POST');
        $actor = Auth::requireApi(true);
        csrf_verify();

        $v = new Validator(input_all());
        $id = $v->int('user_id', 'Mã tài khoản', ['required' => true]);
        $fullName = $v->str('full_name', 'Họ tên', ['required' => true, 'max' => 100]);
        $role = $v->enum('role', 'Vai trò', ['admin', 'staff'], ['required' => true]);
        $active = $v->bool('is_active');
        $v->assert();

        $target = user_row($id);
        if ($target === null) {
            throw new ApiException('Không tìm thấy tài khoản.', 404);
        }
        // Không cho tự khóa / hạ quyền mình, và hệ thống phải còn ít nhất một quản trị viên đang hoạt động
        $staysAdmin = $role === 'admin' && $active;
        if ($id === (int) $actor['user_id'] && !$staysAdmin) {
            throw new ApiException('Bạn không thể tự khóa hoặc hạ quyền chính mình.', 422);
        }
        if ($target['role'] === 'admin' && $target['is_active'] && !$staysAdmin) {
            $admins = (int) Db::val("SELECT COUNT(*) FROM users WHERE role = 'admin' AND is_active = 1");
            if ($admins <= 1) {
                throw new ApiException('Hệ thống phải còn ít nhất một quản trị viên đang hoạt động.', 422);
            }
        }
        Db::exec(
            'UPDATE users SET full_name = :n, role = :r, is_active = :a WHERE user_id = :id',
            ['n' => $fullName, 'r' => $role, 'a' => $active ? 1 : 0, 'id' => $id]
        );
        api_ok(user_row($id), ['message' => 'Đã lưu tài khoản.']);
        break;

    case 'reset_password':
        require_method('POST');
        Auth::requireApi(true);
        csrf_verify();

        $v = new Validator(input_all());
        $id = $v->int('user_id', 'Mã tài khoản', ['required' => true]);
        $password = (string) $v->raw('password');
        $problem = password_problem($password);
        if ($problem !== null) {
            $v->fail('password', $problem);
        }
        $v->assert();
        if (user_row($id) === null) {
            throw new ApiException('Không tìm thấy tài khoản.', 404);
        }
        Db::exec('UPDATE users SET password_hash = :h WHERE user_id = :id', ['h' => password_hash($password, PASSWORD_DEFAULT), 'id' => $id]);
        api_ok(null, ['message' => 'Đã đặt lại mật khẩu.']);
        break;

    default:
        throw new ApiException('Hành động không hợp lệ.', 400);
}
