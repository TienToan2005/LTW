<?php
/**
 * Ghi nhận thanh toán thêm cho một hóa đơn, viết theo kiểu "PHP Form" của w3schools:
 * biến cho ô nhập → kiểm tra khi POST → không lỗi thì UPDATE → in lại form bằng echo.
 */
require dirname(__DIR__) . '/includes/bootstrap.php';
require dirname(__DIR__) . '/includes/layout.php';

$user = Auth::requirePage();

// Hóa đơn cần thanh toán lấy theo ?id=... (kèm tên nhà cung cấp để hiển thị)
$id = (int) ($_GET['id'] ?? 0);
$tx = Db::one(
    'SELECT t.transaction_id, t.supplier_id, t.invoice_number, t.total_amount, t.paid_amount, t.remaining_amount, s.supplier_name
       FROM supply_transactions t JOIN suppliers s ON s.supplier_id = t.supplier_id
      WHERE t.transaction_id = :id',
    ['id' => $id]
);
if ($tx === null) {
    throw new ApiException('Không tìm thấy giao dịch này.', 404);
}

// ---- 1. Biến cho ô nhập (mặc định là toàn bộ số còn nợ) và biến lỗi
$amount = $tx['remaining_amount'] > 0 ? fmt_num($tx['remaining_amount']) : "";
$amountErr = "";
$formErr = "";

// ---- 2. Khi bấm nút Ghi nhận (POST về chính trang này)
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    csrf_verify();

    $amount = preg_replace('/\D+/', '', $_POST["amount"] ?? "");      // "1.500.000" -> "1500000"
    $remaining = round((float) $tx['total_amount'] - (float) $tx['paid_amount'], 2);

    if ($amount == "") {
        $amountErr = "Số tiền thanh toán không được để trống.";
    } elseif (strlen($amount) > 13) {
        $amountErr = "Số tiền thanh toán quá lớn.";
    } elseif ((float) $amount <= 0) {
        $amountErr = "Số tiền thanh toán phải lớn hơn 0.";
    } elseif ($remaining <= 0) {
        $amountErr = "Hóa đơn đã thanh toán đủ.";
    } elseif ((float) $amount > $remaining) {
        $amountErr = "Công nợ còn lại là " . number_format($remaining, 0, ',', '.') . " ₫. Hãy nhập số nhỏ hơn hoặc bằng số này.";
    }

    // ---- 3. Không có lỗi nào thì cộng tiền vào MySQL
    if ($amountErr == "") {
        // Cộng ngay trong SQL và kiểm tra lại điều kiện, để hai người cùng trả một lúc không làm trả vượt
        $changed = Db::exec(
            'UPDATE supply_transactions SET paid_amount = paid_amount + :amt
              WHERE transaction_id = :id AND paid_amount + :amt2 <= total_amount',
            ['amt' => (float) $amount, 'amt2' => (float) $amount, 'id' => $id]
        );
        if ($changed == 0) {
            $formErr = "Công nợ vừa được người khác cập nhật. Hãy tải lại trang rồi thử lại.";
        } else {
            flash('success', 'Đã ghi nhận thanh toán ' . fmt_money($amount) . ' cho hóa đơn ' . $tx['invoice_number'] . '.');
            // Cảnh báo (không chặn) nếu công nợ của nhà cung cấp vẫn vượt hạn mức
            $r = Db::one(
                'SELECT s.credit_limit, COALESCE(SUM(t.remaining_amount), 0) AS outstanding
                   FROM suppliers s LEFT JOIN supply_transactions t ON t.supplier_id = s.supplier_id
                  WHERE s.supplier_id = :id GROUP BY s.supplier_id, s.credit_limit',
                ['id' => (int) $tx['supplier_id']]
            );
            if ($r !== null && (float) $r['outstanding'] > (float) $r['credit_limit']) {
                flash('warning', 'Công nợ của nhà cung cấp hiện là ' . number_format((float) $r['outstanding'], 0, ',', '.')
                    . ' ₫, vượt hạn mức ' . number_format((float) $r['credit_limit'], 0, ',', '.') . ' ₫.');
            }
            redirect('transactions.php');
        }
    }
}

render_header('Ghi nhận thanh toán', 'transactions', $user);
?>
<a class="small d-inline-block mb-2" href="transactions.php"><i class="bi bi-chevron-left" aria-hidden="true"></i> Danh sách giao dịch</a>
<div class="page-head">
  <div><h1>Ghi nhận thanh toán</h1></div>
</div>

<form method="post" action="<?php echo e($_SERVER["REQUEST_URI"]); ?>" class="panel form-page" novalidate autocomplete="off">
  <input type="hidden" name="_csrf" value="<?php echo e(csrf_token()); ?>">
  <div class="panel-body">
    <?php if ($formErr): ?><div class="alert alert-danger py-2" role="alert"><?php echo e($formErr); ?></div><?php endif; ?>
    <dl class="dl-grid mb-3">
      <dt>Hóa đơn</dt><dd><?php echo e($tx['invoice_number']); ?>, <?php echo e($tx['supplier_name']); ?></dd>
      <dt>Tổng tiền</dt><dd class="tnum"><?php echo fmt_money($tx['total_amount']); ?></dd>
      <dt>Đã trả</dt><dd class="tnum"><?php echo fmt_money($tx['paid_amount']); ?></dd>
      <dt>Còn lại</dt><dd class="tnum fw-semibold"><?php echo fmt_money($tx['remaining_amount']); ?></dd>
    </dl>
    <?php if ($tx['remaining_amount'] <= 0): ?>
      <div class="alert alert-success py-2 mb-0">Hóa đơn này đã được thanh toán đủ.</div>
    <?php else: ?>
      <div class="row g-3">
        <div class="col-md-6 field">
          <label class="form-label required" for="f_amount">Số tiền thanh toán lần này (₫)</label>
          <input class="form-control text-end tnum<?php echo $amountErr ? ' is-invalid' : ''; ?>" type="text" id="f_amount" name="amount" data-money placeholder="0" value="<?php echo e($amount); ?>">
          <div class="form-text">Mặc định là toàn bộ số còn nợ. Sửa lại nếu chỉ trả một phần.</div>
          <div class="invalid-feedback"><?php echo e($amountErr); ?></div>
        </div>
      </div>
    <?php endif; ?>
  </div>
  <div class="form-actions">
    <?php if ($tx['remaining_amount'] > 0): ?><button type="submit" class="btn btn-primary">Ghi nhận thanh toán</button><?php endif; ?>
    <a class="btn btn-outline-secondary" href="transactions.php">Quay lại</a>
  </div>
</form>
<?php render_footer(); ?>
