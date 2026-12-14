<?php
/** Đăng nhập bằng form HTML kiểu w3schools: POST về chính trang này; đúng thì chuyển sang dashboard.php, sai thì hiện lỗi ngay trên form. */
require dirname(__DIR__) . '/includes/bootstrap.php';
require dirname(__DIR__) . '/includes/layout.php';

if (Auth::user() !== null) {
    header('Location: dashboard.php');
    exit;
}

// ---- 1. Biến cho từng ô và biến lỗi tương ứng (kiểu "PHP Form" của w3schools)
$username = "";
$usernameErr = $passwordErr = $formErr = "";

// ---- 2. Khi bấm nút Đăng nhập (POST về chính trang này)
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    csrf_verify();

    $username = test_input($_POST["username"] ?? "");
    $password = (string) ($_POST["password"] ?? "");      // mật khẩu không được trim hay biến đổi

    if ($username == "") {
        $usernameErr = "Hãy nhập tên đăng nhập.";
    }
    if ($password == "") {
        $passwordErr = "Hãy nhập mật khẩu.";
    }

    // ---- 3. Không có lỗi nào thì kiểm tra tài khoản (Auth::login so sánh mật khẩu đã băm, giới hạn đoán sai)
    if ($usernameErr == "" && $passwordErr == "") {
        try {
            Auth::login($username, $password);
            header('Location: dashboard.php');
            exit;
        } catch (ApiException $e) {
            if (in_array($e->status, [401, 403, 409, 422, 429], true)) {
                $formErr = $e->getMessage();           // sai mật khẩu, tài khoản bị khóa, nhập sai quá nhiều lần
            } else {
                throw $e;
            }
        }
    } else {
        $formErr = "Hãy nhập tên đăng nhập và mật khẩu.";
    }
}

render_head('Đăng nhập', 'login-page');
?>
<main class="login-sheet">
  <h1><?= e(config('app_name')) ?></h1>
  <p class="lead-note">Theo dõi công nợ và chất lượng nhà cung cấp.</p>

  <?php if (!empty($_GET['expired'])): ?>
    <div class="alert alert-warning py-2" role="status">Phiên làm việc đã hết hạn. Hãy đăng nhập lại.</div>
  <?php endif; ?>

  <form method="post" action="login.php" id="loginForm" novalidate>
    <input type="hidden" name="_csrf" value="<?php echo e(csrf_token()); ?>">
    <?php if ($formErr): ?><div class="alert alert-danger py-2" role="alert"><?php echo e($formErr); ?></div><?php endif; ?>
    <div class="row g-3 mb-3">
      <div class="col-12 field">
        <label class="form-label required" for="username">Tên đăng nhập</label>
        <input class="form-control<?php echo $usernameErr ? ' is-invalid' : ''; ?>" type="text" id="username" name="username" autocomplete="username" autocapitalize="none" spellcheck="false" autofocus value="<?php echo e($username); ?>">
        <div class="invalid-feedback"><?php echo e($usernameErr); ?></div>
      </div>
      <div class="col-12 field">
        <label class="form-label required" for="password">Mật khẩu</label>
        <input class="form-control<?php echo $passwordErr ? ' is-invalid' : ''; ?>" type="password" id="password" name="password" autocomplete="current-password">
        <div class="invalid-feedback"><?php echo e($passwordErr); ?></div>
      </div>
    </div>
    <button class="btn btn-primary w-100" type="submit">Đăng nhập</button>
  </form>
  <p class="login-back"><a href="index.php">Quay lại cổng công khai</a></p>
</main>
</body>
</html>
