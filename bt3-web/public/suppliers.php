<?php
require dirname(__DIR__) . '/includes/bootstrap.php';
require dirname(__DIR__) . '/includes/layout.php';

$user = Auth::requirePage();
$isAdmin = $user['role'] === 'admin';

if (request_method() === 'POST') {
    csrf_verify();
    $v = new Validator($_POST);
    $sid = $v->int('supplier_id', 'Mã nội bộ', ['required' => true]);
    $status = $v->enum('status', 'Trạng thái', ['active', 'inactive'], ['required' => true]);
    $v->assert();
    if (supplier_find($sid) === null) {
        throw new ApiException('Không tìm thấy nhà cung cấp.', 404);
    }
    Db::exec('UPDATE suppliers SET status = :s WHERE supplier_id = :id', ['s' => $status, 'id' => $sid]);
    flash('success', $status === 'active' ? 'Đã chuyển sang Đang hợp tác.' : 'Đã chuyển sang Ngừng hợp tác.');
    $back = (string) ($_POST['back'] ?? '');
    redirect('suppliers.php' . (preg_match('/^\?[A-Za-z0-9_%&=.+-]*$/', $back) ? $back : ''));
}

$sorts = ['code', 'name', 'rating', 'debt', 'limit', 'newest'];
$state = [
    'q'           => trim((string) ($_GET['q'] ?? '')),
    'category_id' => (int) ($_GET['category_id'] ?? 0) ?: '',
    'status'      => in_array($_GET['status'] ?? '', ['active', 'inactive'], true) ? $_GET['status'] : '',
    'rating'      => in_array($_GET['rating'] ?? '', ['good', 'low', 'none'], true) ? $_GET['rating'] : '',
    'over_limit'  => !empty($_GET['over_limit']) ? '1' : '',
    'has_overdue' => !empty($_GET['has_overdue']) ? '1' : '',
    'sort'        => in_array($_GET['sort'] ?? '', $sorts, true) ? $_GET['sort'] : 'name',
    'dir'         => ($_GET['dir'] ?? '') === 'desc' ? 'desc' : 'asc',
];
$per = 10;
$page = max(1, (int) ($_GET['page'] ?? 1));
$result = supplier_search($state, $per, ($page - 1) * $per);
$pages = max(1, (int) ceil($result['total'] / $per));
if ($page > $pages) {
    $page = $pages;
    $result = supplier_search($state, $per, ($page - 1) * $per);
}
$categories = Db::all('SELECT category_id, category_name FROM supplier_categories ORDER BY category_name');
$hasFilter = $state['q'] !== '' || $state['category_id'] !== '' || $state['status'] !== '' || $state['rating'] !== '' || $state['over_limit'] !== '' || $state['has_overdue'] !== '';
$qs = (string) ($_SERVER['QUERY_STRING'] ?? '');
$back = $qs !== '' ? '?' . $qs : '';

function suppliers_area(array $result, array $state, int $page, int $per, bool $hasFilter, bool $isAdmin, string $back): void
{
    $filterParams = $state;
    $exportQuery = static fn (string $fmt): string => 'api/export.php' . query_url(['type' => 'suppliers', 'format' => $fmt] + $filterParams);
    ?>
<div class="table-responsive">
  <table class="table table-ledger table-hover">
    <thead>
      <tr>
        <?= sort_th('Nhà cung cấp', 'name', $state, 'asc', 'col-name') ?>
        <th class="col-contact">Liên hệ chính</th>
        <?= sort_th('Công nợ và hạn mức', 'debt', $state, 'desc', 'num') ?>
        <?= sort_th('Đánh giá', 'rating', $state, 'desc') ?>
        <th>Trạng thái</th>
        <th><span class="visually-hidden">Thao tác</span></th>
      </tr>
    </thead>
    <tbody>
    <?php if (!$result['items']): ?>
      <?= $hasFilter
          ? empty_row(6, 'Không có nhà cung cấp nào khớp bộ lọc', 'Thử bỏ bớt bộ lọc hoặc tìm bằng từ khóa khác.', '<a class="btn btn-sm btn-outline-secondary" data-live-link href="suppliers.php">Xóa bộ lọc</a>')
          : empty_row(6, 'Chưa có nhà cung cấp nào', 'Thêm nhà cung cấp đầu tiên để bắt đầu theo dõi công nợ.', '<a class="btn btn-sm btn-primary" href="supplier-form.php">Thêm nhà cung cấp</a>') ?>
    <?php endif; ?>
    <?php foreach ($result['items'] as $s): ?>
      <tr>
        <td>
          <div class="entity">
            <?= logo_box($s) ?>
            <div class="min-w-0">
              <a class="entity-name" href="supplier.php?id=<?= $s['supplier_id'] ?>"><?= e($s['supplier_name']) ?></a>
              <div class="entity-sub"><?= e($s['supplier_code']) ?>, <?= e($s['category_name']) ?></div>
            </div>
          </div>
        </td>
        <td>
          <?php if ($s['primary_contact']): ?>
            <?= e($s['primary_contact']) ?><?= $s['primary_phone'] ? '<div class="small text-secondary">' . e($s['primary_phone']) . '</div>' : '' ?>
          <?php else: ?><span class="text-secondary">Chưa có</span><?php endif; ?>
        </td>
        <td class="num">
          <div class="fw-semibold<?= $s['outstanding'] > $s['credit_limit'] ? ' text-danger' : '' ?>"><?= fmt_num($s['outstanding']) ?></div>
          <?= usage_bar($s['outstanding'], $s['credit_limit']) ?>
          <div class="small text-secondary"><?= $s['credit_limit'] > 0 ? 'Hạn mức ' . fmt_num($s['credit_limit']) : 'Chưa cấp hạn mức' ?></div>
          <?php if ($s['overdue_amount'] > 0): ?><div class="small text-danger">Quá hạn <?= fmt_money($s['overdue_amount']) ?></div><?php endif; ?>
        </td>
        <td><?= stars_html($s['avg_rating']) ?></td>
        <td><?= supplier_pill($s['status']) ?></td>
        <td class="text-end nowrap">
          <a class="btn btn-outline-secondary btn-icon" href="supplier-form.php?id=<?= $s['supplier_id'] ?>" title="Sửa" aria-label="Sửa <?= e($s['supplier_name']) ?>"><i class="bi bi-pencil"></i></a>
          <form method="post" action="suppliers.php" class="inline">
            <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="supplier_id" value="<?= $s['supplier_id'] ?>">
            <input type="hidden" name="status" value="<?= $s['status'] === 'active' ? 'inactive' : 'active' ?>">
            <input type="hidden" name="back" value="<?= e($back) ?>">
            <?php $toggle = $s['status'] === 'active' ? 'Chuyển sang Ngừng hợp tác' : 'Hợp tác lại'; ?>
            <button type="submit" class="btn btn-outline-secondary btn-icon" title="<?= e($toggle) ?>" aria-label="<?= e($toggle . ': ' . $s['supplier_name']) ?>"
              <?php if ($s['status'] === 'active'): ?>data-confirm="Vẫn giữ nguyên hồ sơ và lịch sử công nợ của <?= e($s['supplier_name']) ?>, nhưng không nhập thêm giao dịch mới cho nhà cung cấp này." data-confirm-title="Chuyển sang Ngừng hợp tác?" data-confirm-ok="Ngừng hợp tác"<?php endif; ?>>
              <i class="bi <?= $s['status'] === 'active' ? 'bi-pause-circle' : 'bi-play-circle' ?>"></i>
            </button>
          </form>
          <?php if ($isAdmin): ?>
            <?= delete_button('api/suppliers.php?action=delete', ['supplier_id' => $s['supplier_id']], 'Xóa nhà cung cấp?',
                'Xóa vĩnh viễn ' . $s['supplier_name'] . ' cùng người liên hệ và đánh giá của nhà cung cấp này. Nhà cung cấp đã có giao dịch không xóa được, hãy chọn Ngừng hợp tác.',
                'Xóa ' . $s['supplier_name']) ?>
          <?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>
<div class="export-bar small">
  <span class="text-secondary">Xuất theo bộ lọc đang chọn:</span>
  <a href="<?= e($exportQuery('xlsx')) ?>">Excel (.xlsx)</a>
  <a href="<?= e($exportQuery('csv')) ?>">CSV (.csv)</a>
</div>
<?= pager_html($result['total'], $page, $per, $filterParams) ?>
<?php
}

if (is_partial()) {
    partial_headers();
    suppliers_area($result, $state, $page, $per, $hasFilter, $isAdmin, $back);
    exit;
}

render_header('Nhà cung cấp', 'suppliers', $user);
?>
<div class="page-head">
  <div>
    <h1>Nhà cung cấp</h1>
    <p class="page-sub">Hồ sơ, hạn mức và công nợ của từng nhà cung cấp.</p>
  </div>
  <div class="page-actions">
    <a class="btn btn-primary" href="supplier-form.php"><i class="bi bi-plus-lg me-1" aria-hidden="true"></i>Thêm nhà cung cấp</a>
  </div>
</div>

<section class="panel">
  <form class="filter-bar" id="filterForm" method="get" action="suppliers.php" data-live role="search" aria-label="Lọc nhà cung cấp">
    <input type="hidden" name="sort" value="<?= e(($_GET['sort'] ?? '') !== '' ? $state['sort'] : '') ?>">
    <input type="hidden" name="dir" value="<?= e(($_GET['dir'] ?? '') !== '' ? $state['dir'] : '') ?>">
    <div class="f-search">
      <label class="form-label" for="fq">Tìm kiếm</label>
      <div class="input-icon"><i class="bi bi-search" aria-hidden="true"></i><input class="form-control" id="fq" name="q" type="search" value="<?= e($state['q']) ?>" placeholder="Tên, mã, mã số thuế, email, điện thoại" autocomplete="off"></div>
    </div>
    <div class="f-sm"><label class="form-label" for="fcat">Nhóm</label>
      <select class="form-select" id="fcat" name="category_id">
        <option value="">Tất cả nhóm</option>
        <?php foreach ($categories as $c): ?><option value="<?= $c['category_id'] ?>"<?= (string) $state['category_id'] === (string) $c['category_id'] ? ' selected' : '' ?>><?= e($c['category_name']) ?></option><?php endforeach; ?>
      </select>
    </div>
    <div class="f-sm"><label class="form-label" for="fstatus">Trạng thái</label>
      <select class="form-select" id="fstatus" name="status">
        <option value="">Tất cả</option>
        <option value="active"<?= $state['status'] === 'active' ? ' selected' : '' ?>>Đang hợp tác</option>
        <option value="inactive"<?= $state['status'] === 'inactive' ? ' selected' : '' ?>>Ngừng hợp tác</option>
      </select>
    </div>
    <div class="f-sm"><label class="form-label" for="frating">Đánh giá</label>
      <select class="form-select" id="frating" name="rating">
        <option value="">Tất cả</option>
        <option value="good"<?= $state['rating'] === 'good' ? ' selected' : '' ?>>Từ 4 điểm trở lên</option>
        <option value="low"<?= $state['rating'] === 'low' ? ' selected' : '' ?>>Dưới 3 điểm</option>
        <option value="none"<?= $state['rating'] === 'none' ? ' selected' : '' ?>>Chưa đánh giá</option>
      </select>
    </div>
    <div class="form-check"><input class="form-check-input" type="checkbox" id="fover" name="over_limit" value="1"<?= $state['over_limit'] ? ' checked' : '' ?>><label class="form-check-label" for="fover">Vượt hạn mức</label></div>
    <div class="form-check"><input class="form-check-input" type="checkbox" id="foverdue" name="has_overdue" value="1"<?= $state['has_overdue'] ? ' checked' : '' ?>><label class="form-check-label" for="foverdue">Có nợ quá hạn</label></div>
    <button type="submit" class="btn btn-outline-secondary btn-sm mb-1 live-hide">Lọc</button>
    <a class="btn btn-link btn-sm mb-1" data-live-link href="suppliers.php">Xóa bộ lọc</a>
  </form>

  <div id="listArea">
    <?php suppliers_area($result, $state, $page, $per, $hasFilter, $isAdmin, $back); ?>
  </div>
</section>
<?php render_footer(); ?>
