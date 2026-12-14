<?php
/**
 * Thêm / sửa nhà cung cấp (có tải logo) "PHP Form":
 * biến cho từng ô → kiểm tra khi POST → không lỗi thì INSERT / UPDATE → in lại form bằng echo.
 */
require dirname(__DIR__) . '/includes/bootstrap.php';
require dirname(__DIR__) . '/includes/layout.php';

$user = Auth::requirePage();
$isAdmin = $user['role'] == 'admin';

// ---- 1. Biến cho từng ô và biến lỗi tương ứng
$code = $name = $categoryId = $taxCode = $email = $phone = $address = $creditLimit = "";
$status = "active";
$codeErr = $nameErr = $categoryErr = $taxErr = $emailErr = $phoneErr = $addressErr = $creditErr = $statusErr = $logoErr = "";
$formErr = "";
$oldLogo = null;       
$oldCredit = 0;       

// Có ?id=... là SỬA: lấy dòng cũ từ MySQL điền sẵn vào form. Không có là THÊM.
$id = (int) ($_GET['id'] ?? 0);
$supplier = null;
if ($id > 0) {
    $supplier = Db::one('SELECT * FROM suppliers WHERE supplier_id = :id', ['id' => $id]);
    if ($supplier === null) {
        throw new ApiException('Không tìm thấy nhà cung cấp này. Có thể nó đã bị xóa.', 404);
    }
    $code = $supplier['supplier_code'];
    $name = $supplier['supplier_name'];
    $categoryId = (string) $supplier['category_id'];
    $taxCode = (string) $supplier['tax_code'];
    $email = (string) $supplier['email'];
    $phone = (string) $supplier['phone'];
    $address = (string) $supplier['address'];
    $oldCredit = (float) $supplier['credit_limit'];
    $creditLimit = $oldCredit > 0 ? fmt_num($oldCredit) : "";
    $status = $supplier['status'];
    $oldLogo = $supplier['logo_url'];
} else {
    // Mã gợi ý: NCC + số lớn nhất hiện có + 1 (ví dụ NCC016)
    $max = (int) Db::val("SELECT COALESCE(MAX(CAST(SUBSTRING(supplier_code, 4) AS UNSIGNED)), 0) FROM suppliers WHERE supplier_code REGEXP '^NCC[0-9]+$'");
    $code = sprintf('NCC%03d', $max + 1);
}

$categories = Db::all('SELECT category_id, category_name FROM supplier_categories ORDER BY category_name');

// ---- 2. Khi bấm nút Lưu (POST về chính trang này)
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    csrf_verify();

    $code = strtoupper(test_input($_POST["supplier_code"] ?? ""));
    $name = test_input($_POST["supplier_name"] ?? "");
    $categoryId = test_input($_POST["category_id"] ?? "");
    $taxCode = test_input($_POST["tax_code"] ?? "");
    $email = test_input($_POST["email"] ?? "");
    $phone = test_input($_POST["phone"] ?? "");
    $address = test_input($_POST["address"] ?? "");
    $status = test_input($_POST["status"] ?? "active");

    if ($code == "") {
        $codeErr = "Mã nhà cung cấp không được để trống.";
    } elseif (!preg_match('/^[A-Za-z0-9_-]{2,20}$/', $code)) {
        $codeErr = "Mã chỉ gồm chữ không dấu, số, dấu gạch ngang hoặc gạch dưới (2 đến 20 ký tự).";
    }

    if ($name == "") {
        $nameErr = "Tên nhà cung cấp không được để trống.";
    } elseif (mb_strlen($name) > 150) {
        $nameErr = "Tên nhà cung cấp không được dài quá 150 ký tự.";
    }

    if ($categoryId == "" || !ctype_digit($categoryId) || (int) $categoryId < 1) {
        $categoryErr = "Hãy chọn một nhóm.";
    }

    if ($taxCode == "") {
        $taxErr = "Mã số thuế không được để trống.";
    } elseif (!preg_match('/^\d{10}(-\d{3})?$/', $taxCode)) {
        $taxErr = "Mã số thuế gồm 10 chữ số, hoặc 10 số, dấu gạch ngang rồi 3 số cho chi nhánh.";
    }

    if ($email != "") {
        if (mb_strlen($email) > 100) {
            $emailErr = "Email không được dài quá 100 ký tự.";
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $emailErr = "Email không đúng định dạng email.";
        }
    }

    if ($phone != "" && !preg_match('/^[0-9+().\s-]{6,20}$/', $phone)) {
        $phoneErr = "Điện thoại chỉ gồm chữ số và các ký tự + ( ) . - (6 đến 20 ký tự).";
    }

    if (mb_strlen($address) > 255) {
        $addressErr = "Địa chỉ không được dài quá 255 ký tự.";
    }

    if ($status != "active" && $status != "inactive") {
        $statusErr = "Trạng thái không hợp lệ.";
    }

    // Hạn mức công nợ: chỉ admin được đặt / đổi. Nhân viên thì giữ nguyên số cũ (0 nếu thêm mới).
    $credit = $oldCredit;
    if ($isAdmin) {
        $digits = preg_replace('/\D+/', '', $_POST["credit_limit"] ?? "");   // "1.500.000" -> "1500000"
        $creditLimit = $digits;
        if (strlen($digits) > 13) {
            $creditErr = "Hạn mức công nợ quá lớn.";
        } else {
            $credit = $digits == "" ? 0 : (float) $digits;
        }
    } elseif (isset($_POST["credit_limit"])) {
        // Nhân viên không có quyền: ô này bị khóa nên trình duyệt không gửi. Nếu ai đó gửi giá trị khác số cũ thì từ chối.
        $digits = preg_replace('/\D+/', '', $_POST["credit_limit"]);
        if ($digits != "" && (float) $digits != $oldCredit) {
            $creditErr = $id > 0 ? "Chỉ quản trị viên được đổi hạn mức công nợ." : "Chỉ quản trị viên được đặt hạn mức công nợ.";
        }
    }

    // Logo: chọn file mới thì lưu file, tick "Xóa logo" thì bỏ, không làm gì thì giữ logo cũ
    $newLogo = null;
    $logoUrl = $oldLogo;
    if ($codeErr == "" && $nameErr == "" && $categoryErr == "" && $taxErr == "" && $emailErr == "" && $phoneErr == "" && $addressErr == "" && $statusErr == "" && $creditErr == "") {
        try {
            $file = Upload::incoming('logo');                      // $_FILES['logo']
            if ($file !== null) {
                $newLogo = Upload::store($file, 'logo', 'logo');   // kiểm tra loại file thật, tối đa 2 MB
                $logoUrl = $newLogo;
            } elseif (!empty($_POST['remove_logo']) && $oldLogo !== null) {
                $logoUrl = null;
            }
        } catch (ApiException $e) {
            $logoErr = $e->getMessage();
        }
    }

    // ---- 3. Không có lỗi nào thì ghi vào MySQL
    if ($codeErr == "" && $nameErr == "" && $categoryErr == "" && $taxErr == "" && $emailErr == "" && $phoneErr == "" && $addressErr == "" && $statusErr == "" && $creditErr == "" && $logoErr == "") {
        $params = [
            'code' => $code, 'cat' => (int) $categoryId, 'name' => $name, 'tax' => $taxCode,
            'email' => $email == "" ? null : $email, 'phone' => $phone == "" ? null : $phone,
            'address' => $address == "" ? null : $address, 'credit' => $credit, 'status' => $status, 'logo' => $logoUrl,
        ];
        try {
            if ($id > 0) {
                $params['id'] = $id;
                Db::exec(
                    'UPDATE suppliers SET supplier_code = :code, category_id = :cat, supplier_name = :name, tax_code = :tax, email = :email,
                            phone = :phone, address = :address, credit_limit = :credit, status = :status, logo_url = :logo
                      WHERE supplier_id = :id',
                    $params
                );
                if ($logoUrl !== $oldLogo) {
                    Upload::remove($oldLogo, 'logo');              // xóa file logo cũ khỏi máy chủ
                }
                flash('success', 'Đã lưu nhà cung cấp.');
                redirect('supplier.php?id=' . $id);
            }
            Db::exec(
                'INSERT INTO suppliers (supplier_code, category_id, supplier_name, tax_code, email, phone, address, credit_limit, status, logo_url)
                 VALUES (:code, :cat, :name, :tax, :email, :phone, :address, :credit, :status, :logo)',
                $params
            );
            flash('success', 'Đã thêm nhà cung cấp.');
            redirect('suppliers.php');
        } catch (PDOException $e) {
            if ($newLogo !== null) {
                Upload::remove($newLogo, 'logo');                  // lưu MySQL lỗi thì bỏ file vừa tải lên
            }
            $errno = Db::errno($e);
            if ($errno == 1062 && strpos($e->getMessage(), 'uq_suppliers_code') !== false) {
                $codeErr = "Mã này đã được dùng. Hãy nhập mã khác.";
            } elseif ($errno == 1062 && strpos($e->getMessage(), 'uq_suppliers_tax_code') !== false) {
                $taxErr = "Mã số thuế này đã thuộc về một nhà cung cấp khác.";
            } elseif ($errno == 1452) {
                $categoryErr = "Hãy chọn một nhóm hợp lệ.";
            } elseif ($errno == 3819 || $errno == 4025) {
                $formErr = "Dữ liệu vi phạm ràng buộc của cơ sở dữ liệu.";
            } else {
                throw $e;
            }
        }
    } elseif ($newLogo !== null) {
        Upload::remove($newLogo, 'logo');
    }
}

render_header($id > 0 ? 'Sửa nhà cung cấp' : 'Thêm nhà cung cấp', 'suppliers', $user);
?>
<a class="small d-inline-block mb-2" href="<?php echo $id > 0 ? 'supplier.php?id=' . $id : 'suppliers.php'; ?>"><i class="bi bi-chevron-left" aria-hidden="true"></i> <?php echo $id > 0 ? e($supplier['supplier_name']) : 'Danh sách nhà cung cấp'; ?></a>
<div class="page-head">
  <div><h1><?php echo $id > 0 ? 'Sửa nhà cung cấp' : 'Thêm nhà cung cấp'; ?></h1></div>
</div>

<form method="post" action="<?php echo e($_SERVER["REQUEST_URI"]); ?>" enctype="multipart/form-data" class="panel form-page" novalidate autocomplete="off">
  <input type="hidden" name="_csrf" value="<?php echo e(csrf_token()); ?>">
  <div class="panel-body">
    <?php if ($formErr): ?><div class="alert alert-danger py-2" role="alert"><?php echo e($formErr); ?></div><?php endif; ?>
    <div class="row g-3">

      <div class="col-md-4 field">
        <label class="form-label required" for="f_supplier_code">Mã nhà cung cấp</label>
        <input class="form-control<?php echo $codeErr ? ' is-invalid' : ''; ?>" type="text" id="f_supplier_code" name="supplier_code" maxlength="20" value="<?php echo e($code); ?>">
        <div class="invalid-feedback"><?php echo e($codeErr); ?></div>
      </div>

      <div class="col-md-8 field">
        <label class="form-label required" for="f_supplier_name">Tên nhà cung cấp</label>
        <input class="form-control<?php echo $nameErr ? ' is-invalid' : ''; ?>" type="text" id="f_supplier_name" name="supplier_name" maxlength="150" value="<?php echo e($name); ?>">
        <div class="invalid-feedback"><?php echo e($nameErr); ?></div>
      </div>

      <div class="col-md-6 field">
        <label class="form-label required" for="f_category_id">Nhóm</label>
        <select class="form-select<?php echo $categoryErr ? ' is-invalid' : ''; ?>" id="f_category_id" name="category_id">
          <option value="">Chọn nhóm</option>
          <?php foreach ($categories as $c): ?>
            <option value="<?php echo e($c['category_id']); ?>"<?php echo (string) $c['category_id'] === (string) $categoryId ? ' selected' : ''; ?>><?php echo e($c['category_name']); ?></option>
          <?php endforeach; ?>
        </select>
        <div class="invalid-feedback"><?php echo e($categoryErr); ?></div>
      </div>

      <div class="col-md-6 field">
        <label class="form-label required" for="f_tax_code">Mã số thuế</label>
        <input class="form-control<?php echo $taxErr ? ' is-invalid' : ''; ?>" type="text" id="f_tax_code" name="tax_code" maxlength="14" inputmode="numeric" value="<?php echo e($taxCode); ?>">
        <div class="form-text">10 chữ số, hoặc 10 số, gạch ngang, 3 số cho chi nhánh.</div>
        <div class="invalid-feedback"><?php echo e($taxErr); ?></div>
      </div>

      <div class="col-md-6 field">
        <label class="form-label" for="f_email">Email</label>
        <input class="form-control<?php echo $emailErr ? ' is-invalid' : ''; ?>" type="email" id="f_email" name="email" maxlength="100" value="<?php echo e($email); ?>">
        <div class="invalid-feedback"><?php echo e($emailErr); ?></div>
      </div>

      <div class="col-md-6 field">
        <label class="form-label" for="f_phone">Điện thoại</label>
        <input class="form-control<?php echo $phoneErr ? ' is-invalid' : ''; ?>" type="tel" id="f_phone" name="phone" maxlength="20" value="<?php echo e($phone); ?>">
        <div class="invalid-feedback"><?php echo e($phoneErr); ?></div>
      </div>

      <div class="col-12 field">
        <label class="form-label" for="f_address">Địa chỉ</label>
        <input class="form-control<?php echo $addressErr ? ' is-invalid' : ''; ?>" type="text" id="f_address" name="address" maxlength="255" value="<?php echo e($address); ?>">
        <div class="invalid-feedback"><?php echo e($addressErr); ?></div>
      </div>

      <div class="col-md-6 field">
        <label class="form-label" for="f_credit_limit">Hạn mức công nợ (₫)</label>
        <input class="form-control text-end tnum<?php echo $creditErr ? ' is-invalid' : ''; ?>" type="text" id="f_credit_limit" name="credit_limit" data-money placeholder="0" value="<?php echo e($creditLimit); ?>"<?php echo $isAdmin ? '' : ' disabled'; ?>>
        <div class="form-text"><?php echo $isAdmin ? 'Công nợ còn lại vượt số này sẽ bị cảnh báo.' : 'Chỉ quản trị viên được đặt hoặc đổi hạn mức công nợ.'; ?></div>
        <div class="invalid-feedback"><?php echo e($creditErr); ?></div>
      </div>

      <div class="col-md-6 field">
        <label class="form-label" for="f_status">Trạng thái</label>
        <select class="form-select<?php echo $statusErr ? ' is-invalid' : ''; ?>" id="f_status" name="status">
          <option value="active"<?php echo $status == 'active' ? ' selected' : ''; ?>>Đang hợp tác</option>
          <option value="inactive"<?php echo $status == 'inactive' ? ' selected' : ''; ?>>Ngừng hợp tác</option>
        </select>
        <div class="invalid-feedback"><?php echo e($statusErr); ?></div>
      </div>

      <div class="col-12 field">
        <label class="form-label" for="f_logo">Logo</label>
        <?php if ($supplier && $supplier['logo_url']): ?>
          <div class="logo-now"><?php echo logo_box($supplier); ?><span class="small text-secondary">Logo hiện tại</span></div>
        <?php endif; ?>
        <input class="form-control<?php echo $logoErr ? ' is-invalid' : ''; ?>" type="file" id="f_logo" name="logo" accept="image/png,image/jpeg,image/webp">
        <div class="form-text">JPG, PNG hoặc WebP, tối đa 2 MB. Bỏ trống thì giữ nguyên (hoặc hiện chữ cái đầu của tên).</div>
        <?php if ($supplier && $supplier['logo_url']): ?>
          <div class="form-check mt-1">
            <input class="form-check-input" type="checkbox" id="f_remove_logo" name="remove_logo" value="1">
            <label class="form-check-label" for="f_remove_logo">Xóa logo hiện tại</label>
          </div>
        <?php endif; ?>
        <div class="invalid-feedback"><?php echo e($logoErr); ?></div>
      </div>

    </div>
  </div>
  <div class="form-actions">
    <button type="submit" class="btn btn-primary">Lưu nhà cung cấp</button>
    <a class="btn btn-outline-secondary" href="<?php echo $id > 0 ? 'supplier.php?id=' . $id : 'suppliers.php'; ?>">Hủy</a>
  </div>
</form>
<?php render_footer(); ?>
