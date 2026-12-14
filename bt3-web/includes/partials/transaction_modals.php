<?php
/** Hộp thoại thêm / sửa giao dịch và ghi nhận thanh toán (logic ở assets/js/transactions-view.js). */
?>
<div class="modal fade" id="txModal" tabindex="-1" aria-labelledby="txModalTitle" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-scrollable">
    <form class="modal-content" id="txForm" novalidate autocomplete="off">
      <div class="modal-header">
        <h2 class="modal-title" id="txModalTitle">Thêm giao dịch</h2>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button>
      </div>
      <div class="modal-body">
        <div class="alert alert-danger py-2 form-alert d-none" role="alert"></div>
        <input type="hidden" name="transaction_id">
        <div class="row g-3">
          <div class="col-md-8 field">
            <label class="form-label required" for="txSupplier">Nhà cung cấp</label>
            <select class="form-select" id="txSupplier" name="supplier_id" required></select>
            <div class="invalid-feedback"></div>
          </div>
          <div class="col-md-4 field">
            <label class="form-label required" for="txInvoice">Số hóa đơn</label>
            <input class="form-control" id="txInvoice" name="invoice_number" maxlength="30" required>
            <div class="invalid-feedback"></div>
          </div>
          <div class="col-md-6 field">
            <label class="form-label required" for="txDate">Ngày hóa đơn</label>
            <input class="form-control" type="date" id="txDate" name="transaction_date" required>
            <div class="invalid-feedback"></div>
          </div>
          <div class="col-md-6 field">
            <label class="form-label required" for="txDue">Hạn thanh toán</label>
            <input class="form-control" type="date" id="txDue" name="due_date" required>
            <div class="form-text">Tự điền sau ngày hóa đơn 30 ngày, bạn có thể đổi.</div>
            <div class="invalid-feedback"></div>
          </div>
          <div class="col-12 field">
            <label class="form-label" for="txDesc">Nội dung</label>
            <input class="form-control" id="txDesc" name="description" maxlength="255" placeholder="Ví dụ: Thép cuộn cán nóng, đợt 1">
            <div class="invalid-feedback"></div>
          </div>
          <div class="col-md-6 field">
            <label class="form-label required" for="txTotal">Tổng tiền hóa đơn (₫)</label>
            <input class="form-control text-end tnum" id="txTotal" name="total_amount" placeholder="0" required>
            <div class="invalid-feedback"></div>
          </div>
          <div class="col-md-6 field">
            <label class="form-label" for="txPaid">Đã thanh toán (₫)</label>
            <input class="form-control text-end tnum" id="txPaid" name="paid_amount" placeholder="0">
            <div class="form-text">Để trống nếu chưa trả. Về sau dùng "Ghi nhận thanh toán" để cộng thêm.</div>
            <div class="invalid-feedback"></div>
          </div>
          <div class="col-12 field">
            <label class="form-label" for="txFile">File hóa đơn</label>
            <input class="form-control" type="file" id="txFile" name="invoice_file" accept="application/pdf,image/png,image/jpeg">
            <div class="form-text">PDF, JPG hoặc PNG, tối đa 5 MB. Chỉ người đã đăng nhập mới xem được.</div>
            <div class="form-check mt-1 d-none" id="txCurrentFile">
              <input class="form-check-input" type="checkbox" id="txRemoveFile" name="remove_invoice" value="1">
              <label class="form-check-label" for="txRemoveFile">Gỡ file hóa đơn hiện có (<a href="#" id="txFileLink" target="_blank" rel="noopener">xem file</a>)</label>
            </div>
            <div class="invalid-feedback"></div>
          </div>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Hủy</button>
        <button type="submit" class="btn btn-primary">Lưu giao dịch</button>
      </div>
    </form>
  </div>
</div>

<div class="modal fade" id="payModal" tabindex="-1" aria-labelledby="payModalTitle" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <form class="modal-content" id="payForm" novalidate autocomplete="off">
      <div class="modal-header">
        <h2 class="modal-title" id="payModalTitle">Ghi nhận thanh toán</h2>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button>
      </div>
      <div class="modal-body">
        <div class="alert alert-danger py-2 form-alert d-none" role="alert"></div>
        <input type="hidden" name="transaction_id">
        <dl class="dl-grid mb-3" id="payInfo"></dl>
        <div class="field">
          <label class="form-label required" for="payAmount">Số tiền thanh toán lần này (₫)</label>
          <div class="input-group">
            <input class="form-control text-end tnum" id="payAmount" name="amount" placeholder="0" required>
            <button class="btn btn-outline-secondary" type="button" id="payAll">Trả đủ</button>
          </div>
          <div class="invalid-feedback d-block"></div>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Hủy</button>
        <button type="submit" class="btn btn-primary">Ghi nhận thanh toán</button>
      </div>
    </form>
  </div>
</div>
