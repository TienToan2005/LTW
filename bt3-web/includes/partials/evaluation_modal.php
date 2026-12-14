<?php
/** Hộp thoại thêm / sửa đánh giá nhà cung cấp (logic ở assets/js/evaluations-view.js). */

/** Một nhóm 5 sao. Các radio xếp từ 5 xuống 1; CSS đảo chiều để hiển thị 1 đến 5 từ trái sang phải. */
function star_group(string $name, string $label, string $hint): void
{
    ?>
    <fieldset class="star-field field col-md-4">
      <legend class="form-label required"><?= e($label) ?></legend>
      <div class="star-input" role="radiogroup" aria-label="<?= e($label) ?>">
        <?php for ($i = 5; $i >= 1; $i--): ?>
          <input type="radio" name="<?= e($name) ?>" id="<?= e($name . '_' . $i) ?>" value="<?= $i ?>">
          <label for="<?= e($name . '_' . $i) ?>" title="<?= $i ?> sao"><i class="bi bi-star-fill" aria-hidden="true"></i><span class="visually-hidden"><?= $i ?> sao</span></label>
        <?php endfor; ?>
      </div>
      <div class="form-text"><?= e($hint) ?></div>
      <div class="invalid-feedback"></div>
    </fieldset>
    <?php
}
?>
<div class="modal fade" id="evModal" tabindex="-1" aria-labelledby="evModalTitle" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-scrollable">
    <form class="modal-content" id="evForm" novalidate autocomplete="off">
      <div class="modal-header">
        <h2 class="modal-title" id="evModalTitle">Thêm đánh giá</h2>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button>
      </div>
      <div class="modal-body">
        <div class="alert alert-danger py-2 form-alert d-none" role="alert"></div>
        <input type="hidden" name="evaluation_id">
        <div class="row g-3">
          <div class="col-md-8 field">
            <label class="form-label required" for="evSupplier">Nhà cung cấp</label>
            <select class="form-select" id="evSupplier" name="supplier_id" required></select>
            <div class="invalid-feedback"></div>
          </div>
          <div class="col-md-4 field">
            <label class="form-label required" for="evDate">Ngày đánh giá</label>
            <input class="form-control" type="date" id="evDate" name="evaluation_date" required>
            <div class="invalid-feedback"></div>
          </div>
          <?php star_group('quality_score', 'Chất lượng', 'Hàng hóa, dịch vụ đạt yêu cầu'); ?>
          <?php star_group('delivery_score', 'Giao hàng', 'Đúng hẹn, đủ số lượng'); ?>
          <?php star_group('service_score', 'Dịch vụ', 'Hỗ trợ, phản hồi, chứng từ'); ?>
          <div class="col-12">
            <div class="small text-secondary" id="evOverall" aria-live="polite">Chọn đủ 3 mục để xem điểm chung.</div>
          </div>
          <div class="col-12 field">
            <label class="form-label" for="evComment">Nhận xét</label>
            <textarea class="form-control" id="evComment" name="comment" rows="3" maxlength="1000" placeholder="Ví dụ: Giao hàng đúng hẹn, chất lượng ổn định."></textarea>
            <div class="invalid-feedback"></div>
          </div>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Hủy</button>
        <button type="submit" class="btn btn-primary">Lưu đánh giá</button>
      </div>
    </form>
  </div>
</div>
