<?php
/**
 * Khung giao diện dùng chung cho các trang: thanh bên, thanh trên, hộp thoại xác nhận,
 * hộp thoại đổi mật khẩu và vùng hiện thông báo. Dữ liệu từng trang được tải bằng AJAX.
 */

const BOOTSTRAP_VERSION = '5.3.3';
const BOOTSTRAP_ICONS_VERSION = '1.11.3';
const CHARTJS_VERSION = '4.4.7';

/** Mục menu: [khóa, đường dẫn, icon, nhãn, chỉ admin]. */
function nav_items(): array
{
    return [
        ['dashboard',     'dashboard.php',     'bi-speedometer2', 'Tổng quan',           false],
        ['suppliers',     'suppliers.php',     'bi-buildings',    'Nhà cung cấp',         false],
        ['transactions',  'transactions.php',  'bi-receipt',      'Giao dịch và công nợ', false],
        ['evaluations',   'evaluations.php',   'bi-star-half',    'Đánh giá',             false],
        ['categories',    'categories.php',    'bi-tags',         'Nhóm nhà cung cấp',    false],
        ['users',         'users.php',         'bi-people',       'Tài khoản',            true],
    ];
}

/** Chữ cái đầu của tên gọi (từ cuối trong họ tên) để làm ảnh đại diện. */
function initial_of(string $name): string
{
    $parts = preg_split('/\s+/u', trim($name)) ?: [];
    $last = $parts ? end($parts) : '';
    return $last === '' ? '?' : mb_strtoupper(mb_substr($last, 0, 1));
}

/** Đường dẫn tài nguyên kèm số phiên bản theo thời gian sửa file để trình duyệt không dùng bản cũ. */
function asset(string $path): string
{
    $file = PUBLIC_PATH . '/' . $path;
    return $path . '?v=' . (is_file($file) ? filemtime($file) : '1');
}

function role_label(string $role): string
{
    return $role === 'admin' ? 'Quản trị viên' : 'Nhân viên';
}

/** Header bảo mật cho trang HTML (CSP chỉ cho phép mã nguồn của chính site và CDN đã dùng). */
function send_page_headers(): void
{
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store');
    header("Content-Security-Policy: default-src 'self'; "
        . "script-src 'self' https://cdn.jsdelivr.net; "
        . "style-src 'self' 'unsafe-inline' https://cdn.jsdelivr.net https://fonts.googleapis.com; "
        . "font-src 'self' https://cdn.jsdelivr.net https://fonts.gstatic.com; "
        . "img-src 'self' data: blob:; connect-src 'self'; object-src 'none'; "
        . "base-uri 'self'; form-action 'self'; frame-ancestors 'self'");
}

/**
 * In phần <head> dùng chung. $bodyClass: lớp CSS cho <body>.
 * $opts: 'index' => true cho trang công khai được phép lập chỉ mục; 'css' => các file CSS thêm (tính từ public/).
 */
function render_head(string $title, string $bodyClass = '', array $bodyAttrs = [], array $opts = []): void
{
    send_page_headers();
    $attrs = '';
    foreach ($bodyAttrs as $k => $v) {
        $attrs .= ' ' . e($k) . '="' . e($v) . '"';
    }
    ?>
<!doctype html>
<html lang="vi">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
<?php if (empty($opts['index'])): ?>
  <meta name="robots" content="noindex">
<?php endif; ?>
  <meta name="csrf-token" content="<?= e(csrf_token()) ?>">
  <title><?= e($title) ?> | <?= e(config('app_name')) ?></title>
  <link rel="icon" type="image/svg+xml" href="assets/img/favicon.svg">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans:wght@400;500;600&amp;display=swap">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@<?= BOOTSTRAP_VERSION ?>/dist/css/bootstrap.min.css">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@<?= BOOTSTRAP_ICONS_VERSION ?>/font/bootstrap-icons.min.css">
  <link rel="stylesheet" href="<?= e(asset('assets/css/app.css')) ?>">
<?php foreach (($opts['css'] ?? []) as $css): ?>
  <link rel="stylesheet" href="<?= e(asset($css)) ?>">
<?php endforeach; ?>
</head>
<body<?= $bodyClass !== '' ? ' class="' . e($bodyClass) . '"' : '' ?><?= $attrs ?>>
<?php
}

/** Mở khung trang đã đăng nhập: thanh bên, thanh trên và vùng nội dung. */
function render_header(string $title, string $active, array $user): void
{
    render_head($title, '', ['data-role' => $user['role'], 'data-page' => $active]);
    ?>
<div class="app">
  <header class="topbar">
    <div class="topbar-inner">
      <a class="topbar-brand" href="dashboard.php">
        <span class="brand-mark" aria-hidden="true"><i class="bi bi-journal-text"></i></span>
        <span><?= e(config('app_name')) ?></span>
      </a>
      <button class="btn btn-outline-secondary btn-icon menu-btn" type="button" data-bs-toggle="collapse" data-bs-target="#mainNav" aria-controls="mainNav" aria-expanded="false" aria-label="Mở menu">
        <i class="bi bi-list fs-5" aria-hidden="true"></i>
      </button>
      <nav class="topnav collapse" id="mainNav" aria-label="Menu chính">
        <?php foreach (nav_items() as [$key, $href, $icon, $label, $adminOnly]): ?>
          <?php if ($adminOnly && $user['role'] !== 'admin') { continue; } ?>
          <a href="<?= e($href) ?>"<?= $key === $active ? ' class="active" aria-current="page"' : '' ?>>
            <i class="bi <?= e($icon) ?>" aria-hidden="true"></i><span><?= e($label) ?></span>
          </a>
        <?php endforeach; ?>
      </nav>
      <div class="dropdown topbar-user">
        <button class="user-chip" type="button" data-bs-toggle="dropdown" aria-expanded="false" id="userMenuBtn">
          <span class="avatar" aria-hidden="true"><?= e(initial_of($user['full_name'])) ?></span>
          <span class="user-meta d-none d-xxl-block">
            <span class="name d-block"><?= e($user['full_name']) ?></span>
            <span class="role d-block"><?= e(role_label($user['role'])) ?></span>
          </span>
          <i class="bi bi-chevron-down small text-secondary" aria-hidden="true"></i>
        </button>
        <ul class="dropdown-menu dropdown-menu-end" aria-labelledby="userMenuBtn">
          <li class="px-3 py-2">
            <div class="fw-semibold"><?= e($user['full_name']) ?></div>
            <div class="small text-secondary"><?= e(role_label($user['role'])) ?></div>
          </li>
          <li><hr class="dropdown-divider"></li>
          <li><a class="dropdown-item" href="index.php"><i class="bi bi-box-arrow-up-right me-2" aria-hidden="true"></i>Xem cổng công khai</a></li>
          <li><button class="dropdown-item" type="button" data-bs-toggle="modal" data-bs-target="#passwordModal"><i class="bi bi-key me-2" aria-hidden="true"></i>Đổi mật khẩu</button></li>
          <li><hr class="dropdown-divider"></li>
          <li><button class="dropdown-item" type="button" id="logoutBtn"><i class="bi bi-box-arrow-right me-2" aria-hidden="true"></i>Đăng xuất</button></li>
        </ul>
      </div>
    </div>
  </header>

  <div class="main">
    <main class="content" id="main">
<?php
    render_flash();
}

/**
 * Đóng khung trang và nạp script. $scripts: các file JS của trang (tính từ public/).
 * $chart = true để nạp thêm Chart.js.
 */
function render_footer(array $scripts = [], bool $chart = false): void
{
    ?>
    </main>
  </div>
</div>

<div class="toast-stack" id="toastStack" aria-live="polite" aria-atomic="false"></div>

<div class="modal fade" id="confirmModal" tabindex="-1" aria-labelledby="confirmTitle" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content">
      <div class="modal-header">
        <h2 class="modal-title" id="confirmTitle">Xác nhận</h2>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button>
      </div>
      <div class="modal-body" id="confirmBody"></div>
      <div class="modal-footer">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal" id="confirmCancel">Hủy</button>
        <button type="button" class="btn btn-danger" id="confirmOk">Xác nhận</button>
      </div>
    </div>
  </div>
</div>

<div class="modal fade" id="passwordModal" tabindex="-1" aria-labelledby="passwordTitle" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <form class="modal-content" id="passwordForm" novalidate autocomplete="off">
      <div class="modal-header">
        <h2 class="modal-title" id="passwordTitle">Đổi mật khẩu</h2>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button>
      </div>
      <div class="modal-body">
        <input type="text" name="username" value="<?= e((string) (Auth::user()['username'] ?? '')) ?>" autocomplete="username" readonly hidden>
        <div class="mb-3">
          <label class="form-label" for="pwCurrent">Mật khẩu hiện tại</label>
          <input class="form-control" type="password" id="pwCurrent" name="current_password" autocomplete="current-password" required>
          <div class="invalid-feedback"></div>
        </div>
        <div class="mb-3">
          <label class="form-label" for="pwNew">Mật khẩu mới</label>
          <input class="form-control" type="password" id="pwNew" name="new_password" autocomplete="new-password" required>
          <div class="form-text">Từ 8 đến 72 ký tự.</div>
          <div class="invalid-feedback"></div>
        </div>
        <div class="mb-1">
          <label class="form-label" for="pwConfirm">Nhập lại mật khẩu mới</label>
          <input class="form-control" type="password" id="pwConfirm" name="confirm_password" autocomplete="new-password" required>
          <div class="invalid-feedback"></div>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Hủy</button>
        <button type="submit" class="btn btn-primary">Đổi mật khẩu</button>
      </div>
    </form>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@<?= BOOTSTRAP_VERSION ?>/dist/js/bootstrap.bundle.min.js"></script>
<?php if ($chart): ?>
<script src="https://cdn.jsdelivr.net/npm/chart.js@<?= CHARTJS_VERSION ?>/dist/chart.umd.min.js"></script>
<?php endif; ?>
<script src="<?= e(asset('assets/js/app.js')) ?>"></script>
<script src="<?= e(asset('assets/js/interact.js')) ?>"></script>
<?php foreach ($scripts as $script): ?>
<script src="<?= e(asset($script)) ?>"></script>
<?php endforeach; ?>
</body>
</html>
<?php
}

/**
 * Mở khung trang công khai cho khách vãng lai: thanh trên có tên cổng và lối vào đăng nhập quản trị.
 * Không có thanh bên, không cần Bootstrap JS.
 */
function render_public_header(string $title, string $active = ''): void
{
    render_head($title, 'public-page', ['data-page' => $active], ['index' => true, 'css' => ['assets/css/portal.css']]);
    $user = Auth::user();
    ?>
<a class="skip-link" href="#main">Bỏ qua, đến nội dung chính</a>
<header class="portal-bar">
  <div class="portal-bar-inner">
    <a class="portal-brand" href="index.php">
      <span class="brand-mark" aria-hidden="true"><i class="bi bi-journal-text"></i></span>
      <span class="portal-brand-text"><?= e(config('app_name')) ?></span>
    </a>
    <nav class="portal-nav" aria-label="Cổng công khai">
      <a href="index.php"<?= $active === 'home' ? ' class="active" aria-current="page"' : '' ?>>Nhà cung cấp</a>
      <?php if ($user !== null): ?>
        <a class="btn btn-outline-secondary btn-sm" href="dashboard.php"><i class="bi bi-person-circle me-1" aria-hidden="true"></i>Vào trang quản trị</a>
      <?php else: ?>
        <a class="btn btn-outline-secondary btn-sm" href="login.php"><i class="bi bi-box-arrow-in-right me-1" aria-hidden="true"></i>Đăng nhập quản trị</a>
      <?php endif; ?>
    </nav>
  </div>
</header>
<main class="portal-main" id="main">
<?php
}

/** Đóng khung trang công khai và nạp script (app.js dùng chung, rồi các file của trang). */
function render_public_footer(array $scripts = []): void
{
    ?>
</main>
<footer class="portal-foot">
  <div class="portal-foot-inner">
    <span><?= e(config('app_name')) ?>: danh bạ nhà cung cấp.</span>
    <span>Chỉ hiển thị thông tin liên hệ và điểm đánh giá của các nhà cung cấp đang hợp tác.</span>
  </div>
</footer>

<div class="toast-stack" id="toastStack" aria-live="polite" aria-atomic="false"></div>

<script src="<?= e(asset('assets/js/app.js')) ?>"></script>
<?php foreach ($scripts as $script): ?>
<script src="<?= e(asset($script)) ?>"></script>
<?php endforeach; ?>
</body>
</html>
<?php
}
