<?php
/**
 * Thêm / sửa tài khoản và đặt lại mật khẩu (chỉ admin), viết theo kiểu "PHP Form" của w3schools.
 * Trang có hai form POST riêng, phân biệt bằng ô ẩn "do": do=save (thêm/sửa) và do=reset (đặt lại mật khẩu).
 */
require dirname(__DIR__) . '/includes/bootstrap.php';
require dirname(__DIR__) . '/includes/layout.php';

$user = Auth::requirePage(true);          // true = chỉ admin vào được

// ---- 1. Biến cho từng ô và biến lỗi tương ứng
$username = $fullName = $password = "";
$role = "staff";
$isActive = 1;
$usernameErr = $fullNameErr = $roleErr = $passwordErr = $resetErr = "";
$formErr = "";

// Có ?id=... là SỬA: lấy dòng cũ từ MySQL. Không có là THÊM.
$id = (int) ($_GET['id'] ?? 0);
$target = null;
if ($id > 0) {
    $target = Db::one('SELECT user_id, username, full_name, role, is_active FROM users WHERE user_id = :id', ['id' => $id]);
    if ($target === null) {
        throw new ApiException('Không tìm thấy tài khoản này.', 404);
    }
    $username = $target['username'];
    $fullName = $target['full_name'];
    $role = $target['role'];
    $isActive = (int) $target['is_active'];
}

// ---- 2. Khi bấm nút (POST về chính trang này)
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    csrf_verify();
    $do = test_input($_POST["do"] ?? "save");

    if ($do == "reset" && $target) {
        // ----- Form 2: đặt lại mật khẩu
        $newPassword = (string) ($_POST["password"] ?? "");
        if (strlen($newPassword) < 8) {
            $resetErr = "Mật khẩu phải có ít nhất 8 ký tự.";
        } elseif (strlen($newPassword) > 72) {
            $resetErr = "Mật khẩu không được dài quá 72 ký tự.";
        } else {
            Db::exec(
                'UPDATE users SET password_hash = :h WHERE user_id = :id',
                ['h' => password_hash($newPassword, PASSWORD_DEFAULT), 'id' => $id]      // luôn lưu mật khẩu đã băm
            );
            flash('success', 'Đã đặt lại mật khẩu của ' . $target['username'] . '.');
            redirect('users.php');
        }
    } else {
        // ----- Form 1: thêm hoặc sửa tài khoản
        $fullName = test_input($_POST["full_name"] ?? "");
        $role = test_input($_POST["role"] ?? "");
        $isActive = !empty($_POST["is_active"]) ? 1 : 0;

        if ($fullName == "") {
            $fullNameErr = "Họ tên không được để trống.";
        } elseif (mb_strlen($fullName) > 100) {
            $fullNameErr = "Họ tên không được dài quá 100 ký tự.";
        }

        if ($role != "admin" && $role != "staff") {
            $roleErr = "Vai trò không hợp lệ.";
        }

        if (!$target) {
            // Chỉ khi THÊM mới nhập tên đăng nhập và mật khẩu
            $username = test_input($_POST["username"] ?? "");
            $password = (string) ($_POST["password"] ?? "");
            $isActive = 1;

            if ($username == "") {
                $usernameErr = "Tên đăng nhập không được để trống.";
            } elseif (mb_strlen($username) < 3) {
                $usernameErr = "Tên đăng nhập phải có ít nhất 3 ký tự.";
            } elseif (mb_strlen($username) > 50) {
                $usernameErr = "Tên đăng nhập không được dài quá 50 ký tự.";
            } elseif (!preg_match('/^[A-Za-z0-9_.-]+$/', $username)) {
                $usernameErr = "Tên đăng nhập chỉ gồm chữ không dấu, số, dấu chấm, gạch ngang hoặc gạch dưới.";
            }

            if (strlen($password) < 8) {
                $passwordErr = "Mật khẩu phải có ít nhất 8 ký tự.";
            } elseif (strlen($password) > 72) {
                $passwordErr = "Mật khẩu không được dài quá 72 ký tự.";
            }
        } else {
            // Khi SỬA: không cho tự khóa / hạ quyền mình, và hệ thống phải còn ít nhất một admin đang hoạt động
            $staysAdmin = $role == "admin" && $isActive == 1;
            if ($fullNameErr == "" && $roleErr == "") {
                if ($id == (int) $user['user_id'] && !$staysAdmin) {
                    $formErr = "Bạn không thể tự khóa hoặc hạ quyền chính mình.";
                } elseif ($target['role'] == 'admin' && (int) $target['is_active'] == 1 && !$staysAdmin) {
                    $admins = (int) Db::val("SELECT COUNT(*) FROM users WHERE role = 'admin' AND is_active = 1");
                    if ($admins <= 1) {
                        $formErr = "Hệ thống phải còn ít nhất một quản trị viên đang hoạt động.";
                    }
                }
            }
        }

        // ---- 3. Không có lỗi nào thì ghi vào MySQL
        if ($usernameErr == "" && $fullNameErr == "" && $roleErr == "" && $passwordErr == "" && $formErr == "") {
            if ($target) {
                Db::exec(
                    'UPDATE users SET full_name = :n, role = :r, is_active = :a WHERE user_id = :id',
                    ['n' => $fullName, 'r' => $role, 'a' => $isActive, 'id' => $id]
                );
                flash('success', 'Đã lưu tài khoản.');
                redirect('users.php');
            }
            try {
                Db::exec(
                    'INSERT INTO users (username, password_hash, full_name, role, is_active) VALUES (:u, :h, :n, :r, 1)',
                    ['u' => $username, 'h' => password_hash($password, PASSWORD_DEFAULT), 'n' => $fullName, 'r' => $role]
                );
                flash('success', 'Đã tạo tài khoản.');
                redirect('users.php');
            } catch (PDOException $e) {
                if (Db::errno($e) == 1062) {          // cột username có UNIQUE: trùng tên đăng nhập
                    $usernameErr = "Tên đăng nhập đã tồn tại. Hãy chọn tên khác.";
                } else {
                    throw $e;
                }
            }
        }
    }
}

render_header($target ? 'Sửa tài khoản' : 'Thêm tài khoản', 'users', $user);
?>
<a class="small d-inline-block mb-2" href="users.php"><i class="bi bi-chevron-left" aria-hidden="true"></i> Danh sách tài khoản</a>
<div class="page-head">
  <div><h1><?php echo $target ? 'Sửa tài khoản' : 'Thêm tài khoản'; ?></h1></div>
</div>

<form method="post" action="<?php echo e($_SERVER["REQUEST_URI"]); ?>" class="panel form-page" novalidate autocomplete="off">
  <input type="hidden" name="_csrf" value="<?php echo e(csrf_token()); ?>">
  <input type="hidden" name="do" value="save">
  <div class="panel-body">
    <?php if ($formErr): ?><div class="alert alert-danger py-2" role="alert"><?php echo e($formErr); ?></div><?php endif; ?>
    <div class="row g-3">

      <?php if ($target): ?>
        <div class="col-12 field">
          <label class="form-label">Tên đăng nhập</label>
          <div class="form-control-plaintext fw-medium"><?php echo e($target['username']); ?></div>
          <div class="form-text">Không đổi được sau khi tạo.</div>
        </div>
      <?php else: ?>
        <div class="col-12 field">
          <label class="form-label required" for="f_username">Tên đăng nhập</label>
          <input class="form-control<?php echo $usernameErr ? ' is-invalid' : ''; ?>" type="text" id="f_username" name="username" maxlength="50" autocapitalize="none" spellcheck="false" value="<?php echo e($username); ?>">
          <div class="form-text">Chữ không dấu, số, dấu chấm, gạch ngang hoặc gạch dưới. Không đổi được sau khi tạo.</div>
          <div class="invalid-feedback"><?php echo e($usernameErr); ?></div>
        </div>
      <?php endif; ?>

      <div class="col-12 field">
        <label class="form-label required" for="f_full_name">Họ tên</label>
        <input class="form-control<?php echo $fullNameErr ? ' is-invalid' : ''; ?>" type="text" id="f_full_name" name="full_name" maxlength="100" value="<?php echo e($fullName); ?>">
        <div class="invalid-feedback"><?php echo e($fullNameErr); ?></div>
      </div>

      <div class="col-12 field">
        <label class="form-label" for="f_role">Vai trò</label>
        <select class="form-select<?php echo $roleErr ? ' is-invalid' : ''; ?>" id="f_role" name="role">
          <option value="staff"<?php echo $role == 'staff' ? ' selected' : ''; ?>>Nhân viên: xem, thêm, sửa; không xóa, không đổi hạn mức</option>
          <option value="admin"<?php echo $role == 'admin' ? ' selected' : ''; ?>>Quản trị viên: toàn quyền</option>
        </select>
        <div class="invalid-feedback"><?php echo e($roleErr); ?></div>
      </div>

      <?php if ($target): ?>
        <div class="col-12 field form-check">
          <input class="form-check-input" type="checkbox" id="f_is_active" name="is_active" value="1"<?php echo $isActive ? ' checked' : ''; ?>>
          <label class="form-check-label" for="f_is_active">Cho phép đăng nhập</label>
        </div>
      <?php else: ?>
        <div class="col-12 field">
          <label class="form-label required" for="f_password">Mật khẩu</label>
          <input class="form-control<?php echo $passwordErr ? ' is-invalid' : ''; ?>" type="password" id="f_password" name="password" autocomplete="new-password">
          <div class="form-text">Từ 8 đến 72 ký tự.</div>
          <div class="invalid-feedback"><?php echo e($passwordErr); ?></div>
        </div>
      <?php endif; ?>

    </div>
  </div>
  <div class="form-actions">
    <button type="submit" class="btn btn-primary">Lưu tài khoản</button>
    <a class="btn btn-outline-secondary" href="users.php">Hủy</a>
  </div>
</form>

<?php if ($target): ?>
<form method="post" action="<?php echo e($_SERVER["REQUEST_URI"]); ?>" class="panel form-page mt-3" id="mat-khau" novalidate autocomplete="off">
  <input type="hidden" name="_csrf" value="<?php echo e(csrf_token()); ?>">
  <input type="hidden" name="do" value="reset">
  <div class="panel-head"><h2>Đặt lại mật khẩu</h2></div>
  <div class="panel-body">
    <div class="row g-3">
      <div class="col-md-8 field">
        <label class="form-label required" for="f_new_password">Mật khẩu mới</label>
        <input class="form-control<?php echo $resetErr ? ' is-invalid' : ''; ?>" type="password" id="f_new_password" name="password" autocomplete="new-password">
        <div class="form-text">Từ 8 đến 72 ký tự. Hãy gửi mật khẩu này cho người dùng qua kênh riêng.</div>
        <div class="invalid-feedback"><?php echo e($resetErr); ?></div>
      </div>
    </div>
  </div>
  <div class="form-actions">
    <button type="submit" class="btn btn-outline-secondary">Đặt lại mật khẩu</button>
  </div>
</form>
<?php endif; ?>
<?php render_footer(); ?>
