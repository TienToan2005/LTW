<?php
require dirname(__DIR__) . '/includes/bootstrap.php';
require dirname(__DIR__) . '/includes/layout.php';

$user = Auth::requirePage();
render_header('Đánh giá nhà cung cấp', 'evaluations', $user);
?>
<div class="page-head">
  <div>
    <h1>Đánh giá nhà cung cấp</h1>
    <p class="page-sub">Chấm điểm 1 đến 5 sao về chất lượng, giao hàng và dịch vụ. Điểm trung bình của nhà cung cấp tự cập nhật.</p>
  </div>
  <div class="page-actions">
    <div class="dropdown">
      <button class="btn btn-outline-secondary dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false"><i class="bi bi-download me-1" aria-hidden="true"></i>Xuất file</button>
      <ul class="dropdown-menu dropdown-menu-end">
        <li><a class="dropdown-item" id="exportXlsx" href="api/export.php?type=evaluations&amp;format=xlsx">Excel (.xlsx)</a></li>
        <li><a class="dropdown-item" id="exportCsv" href="api/export.php?type=evaluations&amp;format=csv">CSV (.csv)</a></li>
      </ul>
    </div>
    <button class="btn btn-primary" id="addBtn" type="button"><i class="bi bi-plus-lg me-1" aria-hidden="true"></i>Thêm đánh giá</button>
  </div>
</div>

<div id="evRoot"></div>

<?php require dirname(__DIR__) . '/includes/partials/evaluation_modal.php'; ?>
<?php render_footer(['assets/js/evaluations-view.js', 'assets/js/evaluations.js']); ?>
