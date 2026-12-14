<?php
/**
 * Thêm / sửa giao dịch (hóa đơn) có tải file hóa đơn, viết theo kiểu "PHP Form" của w3schools:
 * biến cho từng ô → kiểm tra khi POST → không lỗi thì INSERT / UPDATE → in lại form bằng echo.
 */
require dirname(__DIR__) . '/includes/bootstrap.php';
require dirname(__DIR__) . '/includes/layout.php';

$user = Auth::requirePage();

/** Chuỗi có đúng dạng ngày Y-m-d và là ngày có thật không (ví dụ 2026-02-30 là sai). */
function is_valid_date(string $s): bool
{
    $d = DateTime::createFromFormat('Y-m-d', $s);
    return $d !== false && $d->format('Y-m-d') === $s;
}

// ---- 1. Biến cho từng ô và biến lỗi tương ứng
$supplierId = $invoiceNumber = $transactionDate = $dueDate = $description = $totalAmount = $paidAmount = "";
$supplierErr = $invoiceErr = $dateErr = $dueErr = $descErr = $totalErr = $paidErr = $fileErr = "";
$formErr = "";
$oldFile = null;       // đường dẫn file hóa đơn đang lưu (khi sửa)

// Có ?id=... là SỬA: lấy dòng cũ từ MySQL. Không có là THÊM.
$id = (int) ($_GET['id'] ?? 0);
$tx = null;
if ($id > 0) {
    $tx = Db::one('SELECT * FROM supply_transactions WHERE transaction_id = :id', ['id' => $id]);
    if ($tx === null) {
        throw new ApiException('Không tìm thấy giao dịch này.', 404);
    }
    $supplierId = (string) $tx['supplier_id'];
    $invoiceNumber = $tx['invoice_number'];
    $transactionDate = $tx['transaction_date'];
    $dueDate = $tx['due_date'];
    $description = (string) $tx['description'];
    $totalAmount = fmt_num($tx['total_amount']);
    $paidAmount = $tx['paid_amount'] > 0 ? fmt_num($tx['paid_amount']) : "";
    $oldFile = $tx['invoice_file_path'];
} else {
    $supplierId = (int) ($_GET['supplier_id'] ?? 0) ?: "";
    $transactionDate = today();
    $dueDate = date('Y-m-d', strtotime(today() . ' +30 days'));
}

// ---- 2. Khi bấm nút Lưu (POST về chính trang này)
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    csrf_verify();

    $supplierId = test_input($_POST["supplier_id"] ?? "");
    $invoiceNumber = test_input($_POST["invoice_number"] ?? "");
    $transactionDate = test_input($_POST["transaction_date"] ?? "");
    $dueDate = test_input($_POST["due_date"] ?? "");
    $description = test_input($_POST["description"] ?? "");
    $totalAmount = preg_replace('/\D+/', '', $_POST["total_amount"] ?? "");   // "1.500.000" -> "1500000"
    $paidAmount = preg_replace('/\D+/', '', $_POST["paid_amount"] ?? "");

    // Nhà cung cấp phải có thật; nhà cung cấp đã ngừng hợp tác thì không nhận hóa đơn mới
    $supplier = null;
    if ($supplierId == "" || !ctype_digit($supplierId) || (int) $supplierId < 1) {
        $supplierErr = "Hãy chọn nhà cung cấp.";
    } else {
        $supplier = Db::one('SELECT supplier_id, status FROM suppliers WHERE supplier_id = :id', ['id' => (int) $supplierId]);
        if ($supplier === null) {
            $supplierErr = "Hãy chọn một nhà cung cấp hợp lệ.";
        } elseif ($supplier['status'] != 'active' && (!$tx || (int) $tx['supplier_id'] != (int) $supplierId)) {
            $supplierErr = 'Hãy chuyển nhà cung cấp về "Đang hợp tác" trước khi nhập giao dịch mới.';
        }
    }

    if ($invoiceNumber == "") {
        $invoiceErr = "Số hóa đơn không được để trống.";
    } elseif (mb_strlen($invoiceNumber) > 30) {
        $invoiceErr = "Số hóa đơn không được dài quá 30 ký tự.";
    }

    if ($transactionDate == "") {
        $dateErr = "Ngày hóa đơn không được để trống.";
    } elseif (!is_valid_date($transactionDate)) {
        $dateErr = "Ngày hóa đơn không phải ngày hợp lệ.";
    } elseif ($transactionDate > today()) {
        $dateErr = "Ngày hóa đơn không được là ngày trong tương lai.";
    }

    if ($dueDate == "") {
        $dueErr = "Hạn thanh toán không được để trống.";
    } elseif (!is_valid_date($dueDate)) {
        $dueErr = "Hạn thanh toán không phải ngày hợp lệ.";
    } elseif ($dateErr == "" && $dueDate < $transactionDate) {
        $dueErr = "Hạn thanh toán không được sớm hơn ngày hóa đơn.";
    }

    if (mb_strlen($description) > 255) {
        $descErr = "Nội dung không được dài quá 255 ký tự.";
    }

    if ($totalAmount == "") {
        $totalErr = "Tổng tiền không được để trống.";
    } elseif (strlen($totalAmount) > 13) {
        $totalErr = "Tổng tiền quá lớn.";
    } elseif ((float) $totalAmount <= 0) {
        $totalErr = "Tổng tiền phải lớn hơn 0.";
    }

    if (strlen($paidAmount) > 13) {
        $paidErr = "Số đã thanh toán quá lớn.";
    } elseif ($totalErr == "" && $paidAmount != "" && (float) $paidAmount > (float) $totalAmount) {
        $paidErr = "Số đã thanh toán không được lớn hơn tổng tiền.";
    }

    // File hóa đơn: chọn file mới thì lưu, tick "Gỡ file" thì bỏ, không làm gì thì giữ file cũ
    $newFile = null;
    $filePath = $oldFile;
    $noError = $supplierErr == "" && $invoiceErr == "" && $dateErr == "" && $dueErr == "" && $descErr == "" && $totalErr == "" && $paidErr == "";
    if ($noError) {
        try {
            $file = Upload::incoming('invoice_file');                           // $_FILES['invoice_file']
            if ($file !== null) {
                $newFile = Upload::store($file, 'invoice', 'invoice_file');     // PDF/JPG/PNG tối đa 5 MB
                $filePath = $newFile;
            } elseif (!empty($_POST['remove_invoice']) && $oldFile !== null) {
                $filePath = null;
            }
        } catch (ApiException $e) {
            $fileErr = $e->getMessage();
        }
    }

    // ---- 3. Không có lỗi nào thì ghi vào MySQL
    if ($noError && $fileErr == "") {
        $params = [
            'sup' => (int) $supplierId, 'inv' => $invoiceNumber, 'tdate' => $transactionDate, 'due' => $dueDate,
            'descr' => $description == "" ? null : $description,
            'total' => (float) $totalAmount, 'paid' => $paidAmount == "" ? 0 : (float) $paidAmount, 'file' => $filePath,
        ];
        try {
            if ($id > 0) {
                $params['id'] = $id;
                Db::exec(
                    'UPDATE supply_transactions SET supplier_id = :sup, invoice_number = :inv, transaction_date = :tdate, due_date = :due,
                            description = :descr, total_amount = :total, paid_amount = :paid, invoice_file_path = :file
                      WHERE transaction_id = :id',
                    $params
                );
                if ($filePath !== $oldFile) {
                    Upload::remove($oldFile, 'invoice');                         // xóa file hóa đơn cũ
                }
                flash('success', 'Đã lưu giao dịch.');
            } else {
                $params['by'] = $user['user_id'];
                Db::exec(
                    'INSERT INTO supply_transactions (supplier_id, invoice_number, transaction_date, due_date, description, total_amount, paid_amount, invoice_file_path, created_by)
                     VALUES (:sup, :inv, :tdate, :due, :descr, :total, :paid, :file, :by)',
                    $params
                );
                flash('success', 'Đã thêm giao dịch.');
            }

            // Cảnh báo (không chặn) nếu công nợ của nhà cung cấp vượt hạn mức
            $r = Db::one(
                'SELECT s.credit_limit, COALESCE(SUM(t.remaining_amount), 0) AS outstanding
                   FROM suppliers s LEFT JOIN supply_transactions t ON t.supplier_id = s.supplier_id
                  WHERE s.supplier_id = :id GROUP BY s.supplier_id, s.credit_limit',
                ['id' => (int) $supplierId]
            );
            if ($r !== null && (float) $r['outstanding'] > (float) $r['credit_limit']) {
                flash('warning', 'Công nợ của nhà cung cấp hiện là ' . number_format((float) $r['outstanding'], 0, ',', '.')
                    . ' ₫, vượt hạn mức ' . number_format((float) $r['credit_limit'], 0, ',', '.') . ' ₫.');
            }
            redirect('transactions.php');
        } catch (PDOException $e) {
            if ($newFile !== null) {
                Upload::remove($newFile, 'invoice');                             // lưu MySQL lỗi thì bỏ file vừa tải lên
            }
            $errno = Db::errno($e);
            if ($errno == 1062) {
                $invoiceErr = "Nhà cung cấp này đã có hóa đơn mang số này.";
            } elseif ($errno == 3819 || $errno == 4025) {
                $formErr = "Dữ liệu vi phạm ràng buộc của cơ sở dữ liệu.";
            } else {
                throw $e;
            }
        }
    } elseif ($newFile !== null) {
        Upload::remove($newFile, 'invoice');
    }
}

// Danh sách nhà cung cấp cho ô chọn (nhà cung cấp ngừng hợp tác bị khóa lựa chọn, trừ khi đang là của hóa đơn này)
$suppliers = Db::all('SELECT supplier_id, supplier_code, supplier_name, status FROM suppliers ORDER BY supplier_name');

render_header($id > 0 ? 'Sửa giao dịch' : 'Thêm giao dịch', 'transactions', $user);
?>
<a class="small d-inline-block mb-2" href="transactions.php"><i class="bi bi-chevron-left" aria-hidden="true"></i> Danh sách giao dịch</a>
<div class="page-head">
  <div><h1><?php echo $id > 0 ? 'Sửa giao dịch' : 'Thêm giao dịch'; ?></h1></div>
</div>

<form method="post" action="<?php echo e($_SERVER["REQUEST_URI"]); ?>" enctype="multipart/form-data" class="panel form-page" novalidate autocomplete="off">
  <input type="hidden" name="_csrf" value="<?php echo e(csrf_token()); ?>">
  <div class="panel-body">
    <?php if ($formErr): ?><div class="alert alert-danger py-2" role="alert"><?php echo e($formErr); ?></div><?php endif; ?>
    <div class="row g-3">

      <div class="col-md-8 field">
        <label class="form-label required" for="f_supplier_id">Nhà cung cấp</label>
        <select class="form-select<?php echo $supplierErr ? ' is-invalid' : ''; ?>" id="f_supplier_id" name="supplier_id">
          <option value="">Chọn nhà cung cấp</option>
          <?php foreach ($suppliers as $s): ?>
            <?php $stopped = $s['status'] != 'active'; ?>
            <option value="<?php echo e($s['supplier_id']); ?>"<?php echo (string) $s['supplier_id'] === (string) $supplierId ? ' selected' : ''; ?><?php echo ($stopped && (!$tx || (int) $tx['supplier_id'] != (int) $s['supplier_id'])) ? ' disabled' : ''; ?>><?php echo e($s['supplier_name'] . ' (' . $s['supplier_code'] . ')' . ($stopped ? ', ngừng hợp tác' : '')); ?></option>
          <?php endforeach; ?>
        </select>
        <div class="invalid-feedback"><?php echo e($supplierErr); ?></div>
      </div>

      <div class="col-md-4 field">
        <label class="form-label required" for="f_invoice_number">Số hóa đơn</label>
        <input class="form-control<?php echo $invoiceErr ? ' is-invalid' : ''; ?>" type="text" id="f_invoice_number" name="invoice_number" maxlength="30" value="<?php echo e($invoiceNumber); ?>">
        <div class="invalid-feedback"><?php echo e($invoiceErr); ?></div>
      </div>

      <div class="col-md-6 field">
        <label class="form-label required" for="f_transaction_date">Ngày hóa đơn</label>
        <input class="form-control<?php echo $dateErr ? ' is-invalid' : ''; ?>" type="date" id="f_transaction_date" name="transaction_date" value="<?php echo e($transactionDate); ?>">
        <div class="invalid-feedback"><?php echo e($dateErr); ?></div>
      </div>

      <div class="col-md-6 field">
        <label class="form-label required" for="f_due_date">Hạn thanh toán</label>
        <input class="form-control<?php echo $dueErr ? ' is-invalid' : ''; ?>" type="date" id="f_due_date" name="due_date" data-autofill value="<?php echo e($dueDate); ?>">
        <div class="form-text">Tự điền sau ngày hóa đơn 30 ngày, bạn có thể đổi.</div>
        <div class="invalid-feedback"><?php echo e($dueErr); ?></div>
      </div>

      <div class="col-12 field">
        <label class="form-label" for="f_description">Nội dung</label>
        <input class="form-control<?php echo $descErr ? ' is-invalid' : ''; ?>" type="text" id="f_description" name="description" maxlength="255" placeholder="Ví dụ: Thép cuộn cán nóng, đợt 1" value="<?php echo e($description); ?>">
        <div class="invalid-feedback"><?php echo e($descErr); ?></div>
      </div>

      <div class="col-md-6 field">
        <label class="form-label required" for="f_total_amount">Tổng tiền hóa đơn (₫)</label>
        <input class="form-control text-end tnum<?php echo $totalErr ? ' is-invalid' : ''; ?>" type="text" id="f_total_amount" name="total_amount" data-money placeholder="0" value="<?php echo e($totalAmount); ?>">
        <div class="invalid-feedback"><?php echo e($totalErr); ?></div>
      </div>

      <div class="col-md-6 field">
        <label class="form-label" for="f_paid_amount">Đã thanh toán (₫)</label>
        <input class="form-control text-end tnum<?php echo $paidErr ? ' is-invalid' : ''; ?>" type="text" id="f_paid_amount" name="paid_amount" data-money placeholder="0" value="<?php echo e($paidAmount); ?>">
        <div class="form-text">Để trống nếu chưa trả. Về sau dùng "Ghi nhận thanh toán" để cộng thêm.</div>
        <div class="invalid-feedback"><?php echo e($paidErr); ?></div>
      </div>

      <div class="col-12 field">
        <label class="form-label" for="f_invoice_file">File hóa đơn</label>
        <input class="form-control<?php echo $fileErr ? ' is-invalid' : ''; ?>" type="file" id="f_invoice_file" name="invoice_file" accept="application/pdf,image/png,image/jpeg">
        <div class="form-text">PDF, JPG hoặc PNG, tối đa 5 MB. Chỉ người đã đăng nhập mới xem được.</div>
        <?php if ($tx && $tx['invoice_file_path']): ?>
          <div class="form-check mt-1">
            <input class="form-check-input" type="checkbox" id="f_remove_invoice" name="remove_invoice" value="1">
            <label class="form-check-label" for="f_remove_invoice">Gỡ file hóa đơn hiện có (<a href="api/invoice.php?id=<?php echo $id; ?>" target="_blank" rel="noopener">xem file</a>)</label>
          </div>
        <?php endif; ?>
        <div class="invalid-feedback"><?php echo e($fileErr); ?></div>
      </div>

    </div>
  </div>
  <div class="form-actions">
    <button type="submit" class="btn btn-primary">Lưu giao dịch</button>
    <a class="btn btn-outline-secondary" href="transactions.php">Hủy</a>
  </div>
</form>
<?php render_footer(); ?>
