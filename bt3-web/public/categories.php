<?php
require dirname(__DIR__) . '/includes/bootstrap.php';
require dirname(__DIR__) . '/includes/layout.php';

$user = Auth::requirePage();
// Danh sách nhóm kèm số nhà cung cấp trong từng nhóm
$items = Db::all(
    'SELECT c.category_id, c.category_name, c.description, c.icon, COUNT(s.supplier_id) AS supplier_count
       FROM supplier_categories c
       LEFT JOIN suppliers s ON s.category_id = c.category_id
      GROUP BY c.category_id, c.category_name, c.description, c.icon
      ORDER BY c.category_name'
);
$isAdmin = $user['role'] === 'admin';

/** Bảng nhóm (dựng ở máy chủ; cũng là phần được tải lại bằng AJAX sau khi xóa). */
function categories_area(array $items, bool $isAdmin): void
{
    ?>
<div class="table-responsive">
  <table class="table table-ledger table-hover">
    <thead>
      <tr><th>Tên nhóm</th><th>Mô tả</th><th class="num">Số nhà cung cấp</th><th><span class="visually-hidden">Thao tác</span></th></tr>
    </thead>
    <tbody>
    <?php if (!$items): ?>
      <?= empty_row(4, 'Chưa có nhóm nào', 'Thêm nhóm để phân loại nhà cung cấp.', '<a class="btn btn-sm btn-primary" href="category-form.php">Thêm nhóm</a>') ?>
    <?php endif; ?>
    <?php foreach ($items as $c): ?>
      <tr>
        <td class="fw-medium"><span class="entity"><span class="cat-icon" aria-hidden="true"><i class="bi <?= e($c['icon']) ?>"></i></span><?= e($c['category_name']) ?></span></td>
        <td><?= $c['description'] !== null && $c['description'] !== '' ? e($c['description']) : '<span class="text-secondary">Chưa có mô tả</span>' ?></td>
        <td class="num"><?= $c['supplier_count'] > 0 ? '<a href="suppliers.php?category_id=' . $c['category_id'] . '">' . fmt_num($c['supplier_count']) . '</a>' : '<span class="text-secondary">0</span>' ?></td>
        <td class="text-end nowrap">
          <a class="btn btn-outline-secondary btn-icon" href="category-form.php?id=<?= $c['category_id'] ?>" title="Sửa" aria-label="Sửa nhóm <?= e($c['category_name']) ?>"><i class="bi bi-pencil"></i></a>
          <?php if ($isAdmin): ?>
            <?php if ($c['supplier_count'] > 0): ?>
              <button type="button" class="btn btn-outline-danger btn-icon" disabled title="Nhóm đang có nhà cung cấp nên không xóa được" aria-label="Không xóa được nhóm <?= e($c['category_name']) ?>"><i class="bi bi-trash"></i></button>
            <?php else: ?>
              <?= delete_button('api/categories.php?action=delete', ['category_id' => $c['category_id']], 'Xóa nhóm?', 'Xóa nhóm "' . $c['category_name'] . '"? Không thể hoàn tác.', 'Xóa nhóm ' . $c['category_name']) ?>
            <?php endif; ?>
          <?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>
<?php
}

if (is_partial()) {
    partial_headers();
    categories_area($items, $isAdmin);
    exit;
}

render_header('Nhóm nhà cung cấp', 'categories', $user);
?>
<div class="page-head">
  <div>
    <h1>Nhóm nhà cung cấp</h1>
    <p class="page-sub">Phân loại nhà cung cấp để lọc danh sách và xem công nợ theo nhóm.</p>
  </div>
  <div class="page-actions">
    <a class="btn btn-primary" href="category-form.php"><i class="bi bi-plus-lg me-1" aria-hidden="true"></i>Thêm nhóm</a>
  </div>
</div>

<section class="panel" id="listArea">
  <?php categories_area($items, $isAdmin); ?>
</section>
<?php render_footer(); ?>
