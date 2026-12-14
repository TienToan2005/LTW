<?php
require dirname(__DIR__) . '/includes/bootstrap.php';
require dirname(__DIR__) . '/includes/layout.php';

$user = Auth::requirePage();
$isAdmin = $user['role'] === 'admin';

// ---- Bộ lọc, sắp xếp, trang đọc từ địa chỉ
$sorts = ['date', 'due', 'invoice', 'supplier', 'total', 'remaining', 'newest'];
$isDate = static fn ($s): bool => is_string($s) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $s) === 1;
$state = [
    'q'           => trim((string) ($_GET['q'] ?? '')),
    'supplier_id' => (int) ($_GET['supplier_id'] ?? 0) ?: '',
    'status'      => in_array($_GET['status'] ?? '', ['open', 'overdue', 'due_soon', 'unpaid', 'partial', 'paid'], true) ? $_GET['status'] : '',
    'date_from'   => $isDate($_GET['date_from'] ?? null) ? $_GET['date_from'] : '',
    'date_to'     => $isDate($_GET['date_to'] ?? null) ? $_GET['date_to'] : '',
    'sort'        => in_array($_GET['sort'] ?? '', $sorts, true) ? $_GET['sort'] : 'date',
    'dir'         => ($_GET['dir'] ?? '') === 'asc' ? 'asc' : (($_GET['dir'] ?? '') === 'desc' ? 'desc' : (($_GET['sort'] ?? '') === 'date' || ($_GET['sort'] ?? '') === '' ? 'desc' : 'asc')),
];
$per = 10;
$page = max(1, (int) ($_GET['page'] ?? 1));
$result = transaction_search($state, $per, ($page - 1) * $per);
$pages = max(1, (int) ceil($result['total'] / $per));
if ($page > $pages) {
    $page = $pages;
    $result = transaction_search($state, $per, ($page - 1) * $per);
}
// Danh sách nhà cung cấp cho ô lọc
$suppliers = Db::all('SELECT supplier_id, supplier_code, supplier_name, status FROM suppliers ORDER BY supplier_name');
foreach ($suppliers as &$sup) {
    $sup['supplier_id'] = (int) $sup['supplier_id'];
}
unset($sup);
$hasFilter = $state['q'] !== '' || $state['supplier_id'] !== '' || $state['status'] !== '' || $state['date_from'] !== '' || $state['date_to'] !== '';

function transactions_area(array $result, array $state, int $page, int $per, bool $hasFilter, bool $isAdmin): void
{
    $exportQuery = static fn (string $fmt): string => 'api/export.php' . query_url(['type' => 'transactions', 'format' => $fmt] + $state);
    ?>
<div class="table-responsive">
  <table class="table table-ledger table-hover">
    <thead>
      <tr>
        <?= sort_th('Hóa đơn', 'invoice', $state, 'asc', 'col-name') ?>
        <?= sort_th('Ngày hóa đơn', 'date', $state, 'desc') ?>
        <?= sort_th('Hạn thanh toán', 'due', $state, 'asc') ?>
        <?= sort_th('Tổng tiền', 'total', $state, 'desc', 'num') ?>
        <th class="num">Đã trả</th>
        <?= sort_th('Còn lại', 'remaining', $state, 'desc', 'num') ?>
        <th>Trạng thái</th>
        <th><span class="visually-hidden">Thao tác</span></th>
      </tr>
    </thead>
    <tbody>
    <?php if (!$result['items']): ?>
      <?= $hasFilter
          ? empty_row(8, 'Không có giao dịch nào khớp bộ lọc', 'Thử bỏ bớt bộ lọc hoặc đổi khoảng ngày.', '<a class="btn btn-sm btn-outline-secondary" data-live-link href="transactions.php">Xóa bộ lọc</a>')
          : empty_row(8, 'Chưa có giao dịch nào', 'Thêm hóa đơn đầu tiên để theo dõi công nợ.', '<a class="btn btn-sm btn-primary" href="transaction-form.php">Thêm giao dịch</a>') ?>
    <?php endif; ?>
    <?php foreach ($result['items'] as $t): ?>
      <tr>
        <td>
          <div class="fw-medium"><?= e($t['invoice_number']) ?></div>
          <div class="small"><a class="entity-name" href="supplier.php?id=<?= $t['supplier_id'] ?>"><?= e($t['supplier_name']) ?></a></div>
          <?php if ($t['description']): ?><div class="small text-secondary text-truncate" style="max-width:300px" title="<?= e($t['description']) ?>"><?= e($t['description']) ?></div><?php endif; ?>
        </td>
        <td class="nowrap"><?= fmt_date($t['transaction_date']) ?></td>
        <td class="nowrap"><?= fmt_date($t['due_date']) ?><?= $t['is_overdue'] ? '<div class="small text-danger">Trễ ' . fmt_num($t['days_overdue']) . ' ngày</div>' : '' ?></td>
        <td class="num"><?= fmt_num($t['total_amount']) ?></td>
        <td class="num"><?= fmt_num($t['paid_amount']) ?></td>
        <td class="num fw-semibold<?= $t['is_overdue'] ? ' text-danger' : '' ?>"><?= fmt_num($t['remaining_amount']) ?></td>
        <td><?= payment_pill($t['display_status'], $t['days_overdue']) ?></td>
        <td class="text-end nowrap">
          <?php if ($t['has_invoice']): ?>
            <a class="btn btn-outline-secondary btn-icon" href="api/invoice.php?id=<?= $t['transaction_id'] ?>" target="_blank" rel="noopener" title="Xem file hóa đơn" aria-label="Xem file hóa đơn <?= e($t['invoice_number']) ?>"><i class="bi bi-paperclip"></i></a>
          <?php endif; ?>
          <?php if ($t['remaining_amount'] > 0): ?>
            <a class="btn btn-outline-secondary btn-icon" href="transaction-pay.php?id=<?= $t['transaction_id'] ?>" title="Ghi nhận thanh toán" aria-label="Ghi nhận thanh toán cho hóa đơn <?= e($t['invoice_number']) ?>"><i class="bi bi-cash-coin"></i></a>
          <?php endif; ?>
          <a class="btn btn-outline-secondary btn-icon" href="transaction-form.php?id=<?= $t['transaction_id'] ?>" title="Sửa" aria-label="Sửa hóa đơn <?= e($t['invoice_number']) ?>"><i class="bi bi-pencil"></i></a>
          <?php if ($isAdmin): ?>
            <?= delete_button('api/transactions.php?action=delete', ['transaction_id' => $t['transaction_id']], 'Xóa giao dịch?',
                'Xóa hóa đơn ' . $t['invoice_number'] . ' của ' . $t['supplier_name'] . ' (' . fmt_money($t['total_amount']) . ')? Công nợ sẽ được tính lại. Không thể hoàn tác.',
                'Xóa hóa đơn ' . $t['invoice_number']) ?>
          <?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
    <?php if ($result['items']): ?>
      <tfoot>
        <tr>
          <td colspan="3">Tổng cộng, <?= fmt_num($result['total']) ?> giao dịch</td>
          <td class="num"><?= fmt_num($result['totals']['total_amount']) ?></td>
          <td class="num"><?= fmt_num($result['totals']['paid_amount']) ?></td>
          <td class="num"><?= fmt_num($result['totals']['remaining_amount']) ?></td>
          <td colspan="2"></td>
        </tr>
      </tfoot>
    <?php endif; ?>
  </table>
</div>
<div class="export-bar small">
  <span class="text-secondary">Xuất theo bộ lọc đang chọn:</span>
  <a href="<?= e($exportQuery('xlsx')) ?>">Excel (.xlsx)</a>
  <a href="<?= e($exportQuery('csv')) ?>">CSV (.csv)</a>
</div>
<?= pager_html($result['total'], $page, $per, $state) ?>
<?php
}

if (is_partial()) {
    partial_headers();
    transactions_area($result, $state, $page, $per, $hasFilter, $isAdmin);
    exit;
}

$statusOptions = ['' => 'Tất cả', 'open' => 'Còn nợ', 'overdue' => 'Quá hạn', 'due_soon' => 'Đến hạn trong 7 ngày', 'unpaid' => 'Chưa trả', 'partial' => 'Trả một phần', 'paid' => 'Đã trả'];
render_header('Giao dịch và công nợ', 'transactions', $user);
?>
<div class="page-head">
  <div>
    <h1>Giao dịch và công nợ</h1>
    <p class="page-sub">Hóa đơn của nhà cung cấp, số đã trả, số còn nợ và hạn thanh toán.</p>
  </div>
  <div class="page-actions">
    <a class="btn btn-primary" href="transaction-form.php"><i class="bi bi-plus-lg me-1" aria-hidden="true"></i>Thêm giao dịch</a>
  </div>
</div>

<section class="panel">
  <form class="filter-bar" id="filterForm" method="get" action="transactions.php" data-live role="search" aria-label="Lọc giao dịch">
    <input type="hidden" name="sort" value="<?= e(($_GET['sort'] ?? '') !== '' ? $state['sort'] : '') ?>">
    <input type="hidden" name="dir" value="<?= e(($_GET['dir'] ?? '') !== '' ? $state['dir'] : '') ?>">
    <div class="f-search">
      <label class="form-label" for="txq">Tìm kiếm</label>
      <div class="input-icon"><i class="bi bi-search" aria-hidden="true"></i><input class="form-control" id="txq" name="q" type="search" value="<?= e($state['q']) ?>" placeholder="Số hóa đơn, nhà cung cấp, nội dung" autocomplete="off"></div>
    </div>
    <div class="f-sm"><label class="form-label" for="txsup">Nhà cung cấp</label>
      <select class="form-select" id="txsup" name="supplier_id">
        <option value="">Tất cả nhà cung cấp</option>
        <?php foreach ($suppliers as $s): ?><option value="<?= $s['supplier_id'] ?>"<?= (string) $state['supplier_id'] === (string) $s['supplier_id'] ? ' selected' : '' ?>><?= e($s['supplier_name']) ?></option><?php endforeach; ?>
      </select>
    </div>
    <div class="f-sm"><label class="form-label" for="txstatus">Trạng thái</label>
      <select class="form-select" id="txstatus" name="status">
        <?php foreach ($statusOptions as $val => $text): ?><option value="<?= e($val) ?>"<?= $state['status'] === $val ? ' selected' : '' ?>><?= e($text) ?></option><?php endforeach; ?>
      </select>
    </div>
    <div class="f-sm" style="flex-basis:150px"><label class="form-label" for="txfrom">Từ ngày</label><input class="form-control" type="date" id="txfrom" name="date_from" value="<?= e($state['date_from']) ?>"></div>
    <div class="f-sm" style="flex-basis:150px"><label class="form-label" for="txto">Đến ngày</label><input class="form-control" type="date" id="txto" name="date_to" value="<?= e($state['date_to']) ?>"></div>
    <button type="submit" class="btn btn-outline-secondary btn-sm mb-1 live-hide">Lọc</button>
    <a class="btn btn-link btn-sm mb-1" data-live-link href="transactions.php">Xóa bộ lọc</a>
  </form>

  <div id="listArea">
    <?php transactions_area($result, $state, $page, $per, $hasFilter, $isAdmin); ?>
  </div>
</section>
<?php render_footer(); ?>
