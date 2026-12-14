<?php
require dirname(__DIR__) . '/includes/bootstrap.php';
require dirname(__DIR__) . '/includes/layout.php';

$user = Auth::requirePage(true);

// ---- Khóa / mở khóa tài khoản bằng form POST thường
if (request_method() === 'POST') {
    csrf_verify();
    $uid = (int) ($_POST['user_id'] ?? 0);
    $target = $uid > 0 ? Db::one('SELECT user_id, username, full_name, role, is_active FROM users WHERE user_id = :id', ['id' => $uid]) : null;
    if ($target === null) {
        throw new ApiException('Không tìm thấy tài khoản.', 404);
    }
    $lock = ($_POST['do'] ?? '') === 'lock';
    // Không cho tự khóa mình, và hệ thống phải còn ít nhất một quản trị viên đang hoạt động
    $problem = null;
    if ($lock && $uid === (int) $user['user_id']) {
        $problem = 'Bạn không thể tự khóa hoặc hạ quyền chính mình.';
    } elseif ($lock && $target['role'] === 'admin' && (int) $target['is_active'] === 1
        && (int) Db::val("SELECT COUNT(*) FROM users WHERE role = 'admin' AND is_active = 1") <= 1) {
        $problem = 'Hệ thống phải còn ít nhất một quản trị viên đang hoạt động.';
    }
    if ($problem !== null) {
        flash('danger', $problem);
    } else {
        Db::exec('UPDATE users SET is_active = :a WHERE user_id = :id', ['a' => $lock ? 0 : 1, 'id' => $uid]);
        flash('success', $lock ? 'Đã khóa tài khoản ' . $target['username'] . '.' : 'Đã mở khóa tài khoản ' . $target['username'] . '.');
    }
    redirect('users.php');
}

// Danh sách tài khoản kèm số giao dịch và đánh giá đã nhập
$items = Db::all(
    'SELECT u.user_id, u.username, u.full_name, u.role, u.is_active, u.created_at,
            (SELECT COUNT(*) FROM supply_transactions t WHERE t.created_by = u.user_id) AS transaction_count,
            (SELECT COUNT(*) FROM supplier_evaluations e WHERE e.evaluated_by = u.user_id) AS evaluation_count
       FROM users u ORDER BY u.is_active DESC, u.role, u.username'
);

render_header('Tài khoản', 'users', $user);
?>
<div class="page-head">
  <div>
    <h1>Tài khoản</h1>
    <p class="page-sub">Ai được đăng nhập và quyền của họ. Tài khoản đã nhập dữ liệu không xóa được, chỉ khóa.</p>
  </div>
  <div class="page-actions">
    <a class="btn btn-primary" href="user-form.php"><i class="bi bi-plus-lg me-1" aria-hidden="true"></i>Thêm tài khoản</a>
  </div>
</div>

<section class="panel">
  <div class="table-responsive">
    <table class="table table-ledger table-hover">
      <thead>
        <tr><th>Họ tên</th><th>Vai trò</th><th>Trạng thái</th><th class="num">Giao dịch đã nhập</th><th class="num">Đánh giá đã nhập</th><th>Ngày tạo</th><th><span class="visually-hidden">Thao tác</span></th></tr>
      </thead>
      <tbody>
      <?php foreach ($items as $u): ?>
        <tr<?= $u['is_active'] ? '' : ' class="row-muted"' ?>>
          <td>
            <div class="entity">
              <span class="avatar" aria-hidden="true"><?= e(initial_of($u['full_name'])) ?></span>
              <div><span class="entity-name"><?= e($u['full_name']) ?></span><div class="entity-sub"><?= e($u['username']) ?></div></div>
            </div>
          </td>
          <td><?= role_pill($u['role']) ?></td>
          <td><?= $u['is_active'] ? pill('pill-active', 'Đang hoạt động') : pill('pill-inactive', 'Đã khóa') ?></td>
          <td class="num"><?= fmt_num($u['transaction_count']) ?></td>
          <td class="num"><?= fmt_num($u['evaluation_count']) ?></td>
          <td class="nowrap"><?= fmt_date($u['created_at']) ?></td>
          <td class="text-end nowrap">
            <a class="btn btn-outline-secondary btn-icon" href="user-form.php?id=<?= $u['user_id'] ?>" title="Sửa" aria-label="Sửa tài khoản <?= e($u['username']) ?>"><i class="bi bi-pencil"></i></a>
            <a class="btn btn-outline-secondary btn-icon" href="user-form.php?id=<?= $u['user_id'] ?>#mat-khau" title="Đặt lại mật khẩu" aria-label="Đặt lại mật khẩu của <?= e($u['username']) ?>"><i class="bi bi-key"></i></a>
            <form method="post" action="users.php" class="inline">
              <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
              <input type="hidden" name="user_id" value="<?= $u['user_id'] ?>">
              <?php $lock = $u['is_active']; ?>
              <button type="submit" name="do" value="<?= $lock ? 'lock' : 'unlock' ?>" class="btn btn-outline-secondary btn-icon"
                title="<?= $lock ? 'Khóa tài khoản' : 'Mở khóa tài khoản' ?>" aria-label="<?= ($lock ? 'Khóa' : 'Mở khóa') . ' tài khoản ' . e($u['username']) ?>"
                data-confirm="<?= $lock ? e($u['full_name']) . ' sẽ không đăng nhập được nữa, kể cả phiên đang mở. Dữ liệu họ đã nhập vẫn được giữ.' : e($u['full_name']) . ' sẽ đăng nhập lại được.' ?>"
                data-confirm-title="<?= $lock ? 'Khóa tài khoản?' : 'Mở khóa tài khoản?' ?>" data-confirm-ok="<?= $lock ? 'Khóa tài khoản' : 'Mở khóa' ?>" data-confirm-tone="<?= $lock ? 'danger' : 'primary' ?>">
                <i class="bi <?= $lock ? 'bi-lock' : 'bi-unlock' ?>"></i>
              </button>
            </form>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>
<?php render_footer(); ?>
