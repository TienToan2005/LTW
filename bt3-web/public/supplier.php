<?php
require dirname(__DIR__) . '/includes/bootstrap.php';
require dirname(__DIR__) . '/includes/layout.php';

$user = Auth::requirePage();
$id = (int) ($_GET['id'] ?? 0);
$supplier = $id > 0 ? supplier_find($id) : null;
if ($supplier === null) {
    throw new ApiException('Không tìm thấy nhà cung cấp này. Có thể nó đã bị xóa.', 404);
}

render_header($supplier['supplier_name'], 'suppliers', $user);
?>
<div id="supplierRoot" data-supplier-id="<?= $id ?>">
  <a class="small d-inline-block mb-2" href="suppliers.php"><i class="bi bi-chevron-left" aria-hidden="true"></i> Danh sách nhà cung cấp</a>

  <div class="page-head">
    <div class="entity">
      <span id="headLogo"><span class="logo-box lg" aria-hidden="true"></span></span>
      <div>
        <h1 id="supName"><?= e($supplier['supplier_name']) ?></h1>
        <p class="page-sub" id="supSub"><?= e($supplier['supplier_code']) ?>, <?= e($supplier['category_name']) ?></p>
      </div>
    </div>
    <div class="page-actions align-items-center">
      <span id="supStatus"></span>
      <a class="btn btn-outline-secondary" href="supplier-form.php?id=<?= $id ?>"><i class="bi bi-pencil me-1" aria-hidden="true"></i>Sửa hồ sơ</a>
      <button class="btn btn-outline-secondary" id="statusBtn" type="button"></button>
      <button class="btn btn-outline-danger" id="deleteBtn" type="button" data-admin-only><i class="bi bi-trash me-1" aria-hidden="true"></i>Xóa</button>
    </div>
  </div>

  <section class="kpi-band cols-4" id="supKpis" aria-label="Chỉ số của nhà cung cấp"></section>

  <ul class="nav nav-tabs mb-3" role="tablist">
    <li class="nav-item" role="presentation"><button class="nav-link active" id="tabInfoBtn" data-bs-toggle="tab" data-bs-target="#tabInfo" type="button" role="tab" aria-controls="tabInfo" aria-selected="true">Thông tin và liên hệ</button></li>
    <li class="nav-item" role="presentation"><button class="nav-link" id="tabTxBtn" data-bs-toggle="tab" data-bs-target="#tabTx" type="button" role="tab" aria-controls="tabTx" aria-selected="false">Giao dịch và công nợ</button></li>
    <li class="nav-item" role="presentation"><button class="nav-link" id="tabEvBtn" data-bs-toggle="tab" data-bs-target="#tabEv" type="button" role="tab" aria-controls="tabEv" aria-selected="false">Đánh giá</button></li>
  </ul>

  <div class="tab-content">
    <div class="tab-pane fade show active" id="tabInfo" role="tabpanel" aria-labelledby="tabInfoBtn" tabindex="0">
      <div class="row g-3">
        <div class="col-lg-5">
          <section class="panel h-100">
            <div class="panel-head"><h2>Thông tin nhà cung cấp</h2></div>
            <div class="panel-body"><dl class="dl-grid" id="profile"></dl></div>
          </section>
        </div>
        <div class="col-lg-7">
          <section class="panel h-100">
            <div class="panel-head">
              <h2>Người liên hệ</h2>
              <button class="btn btn-outline-secondary btn-sm" id="addContactBtn" type="button"><i class="bi bi-plus-lg me-1" aria-hidden="true"></i>Thêm người liên hệ</button>
            </div>
            <div class="table-responsive mt-2">
              <table class="table table-ledger">
                <thead><tr><th>Họ tên</th><th>Liên lạc</th><th><span class="visually-hidden">Thao tác</span></th></tr></thead>
                <tbody id="contactBody"></tbody>
              </table>
            </div>
          </section>
        </div>
      </div>
    </div>

    <div class="tab-pane fade" id="tabTx" role="tabpanel" aria-labelledby="tabTxBtn" tabindex="0">
      <div class="d-flex justify-content-between align-items-center mb-2">
        <h2 class="h6 m-0">Giao dịch và công nợ của nhà cung cấp này</h2>
        <button class="btn btn-primary btn-sm" id="addTxBtn" type="button"><i class="bi bi-plus-lg me-1" aria-hidden="true"></i>Thêm giao dịch</button>
      </div>
      <div id="txRoot"></div>
    </div>

    <div class="tab-pane fade" id="tabEv" role="tabpanel" aria-labelledby="tabEvBtn" tabindex="0">
      <section class="panel mb-3">
        <div class="panel-head"><h2>Điểm chung theo thời gian</h2></div>
        <div class="panel-body">
          <div class="chart-box chart-sm" id="trendBox"><canvas id="trendChart" role="img" aria-label="Biểu đồ điểm chung của các lần đánh giá theo thời gian"></canvas></div>
        </div>
      </section>
      <div class="d-flex justify-content-between align-items-center mb-2">
        <h2 class="h6 m-0">Các lần đánh giá</h2>
        <button class="btn btn-primary btn-sm" id="addEvBtn" type="button"><i class="bi bi-plus-lg me-1" aria-hidden="true"></i>Thêm đánh giá</button>
      </div>
      <div id="evRoot"></div>
    </div>
  </div>
</div>

<div class="modal fade" id="contactModal" tabindex="-1" aria-labelledby="contactModalTitle" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <form class="modal-content" id="contactForm" novalidate autocomplete="off">
      <div class="modal-header">
        <h2 class="modal-title" id="contactModalTitle">Thêm người liên hệ</h2>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button>
      </div>
      <div class="modal-body">
        <div class="alert alert-danger py-2 form-alert d-none" role="alert"></div>
        <input type="hidden" name="contact_id">
        <div class="row g-3">
          <div class="col-md-7 field">
            <label class="form-label required" for="ctName">Họ tên</label>
            <input class="form-control" id="ctName" name="full_name" maxlength="100" required>
            <div class="invalid-feedback"></div>
          </div>
          <div class="col-md-5 field">
            <label class="form-label" for="ctPosition">Chức vụ</label>
            <input class="form-control" id="ctPosition" name="position" maxlength="100">
            <div class="invalid-feedback"></div>
          </div>
          <div class="col-md-7 field">
            <label class="form-label" for="ctEmail">Email</label>
            <input class="form-control" id="ctEmail" name="email" type="email" maxlength="100">
            <div class="invalid-feedback"></div>
          </div>
          <div class="col-md-5 field">
            <label class="form-label" for="ctPhone">Điện thoại</label>
            <input class="form-control" id="ctPhone" name="phone" type="tel" maxlength="20">
            <div class="invalid-feedback"></div>
          </div>
          <div class="col-12">
            <div class="form-text mb-2">Nhập ít nhất email hoặc điện thoại.</div>
            <div class="form-check">
              <input class="form-check-input" type="checkbox" id="ctPrimary" name="is_primary">
              <label class="form-check-label" for="ctPrimary">Đặt làm người liên hệ chính</label>
            </div>
          </div>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Hủy</button>
        <button type="submit" class="btn btn-primary">Lưu người liên hệ</button>
      </div>
    </form>
  </div>
</div>

<?php require dirname(__DIR__) . '/includes/partials/transaction_modals.php'; ?>
<?php require dirname(__DIR__) . '/includes/partials/evaluation_modal.php'; ?>
<?php render_footer([
    'assets/js/transactions-view.js',
    'assets/js/evaluations-view.js',
    'assets/js/supplier-detail.js',
], true); ?>
