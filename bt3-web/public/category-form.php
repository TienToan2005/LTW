<?php
/**
 * Thêm / sửa nhóm nhà cung cấp, viết theo kiểu "PHP Form" của w3schools:
 *   1. khai báo biến cho từng ô (giá trị + biến lỗi *Err)
 *   2. nếu là POST: lấy dữ liệu bằng test_input(), kiểm tra, gán lỗi vào biến *Err
 *   3. không có lỗi thì chạy SQL (INSERT hoặc UPDATE) rồi chuyển trang
 *   4. HTML bên dưới in lại giá trị và lỗi bằng echo
 */
require dirname(__DIR__) . '/includes/bootstrap.php';
require dirname(__DIR__) . '/includes/layout.php';

$user = Auth::requirePage();

// ---- 1. Biến cho từng ô
$name = $description = "";
$icon = "bi-tag";
$nameErr = $descriptionErr = $iconErr = "";

// Có ?id=... thì là SỬA: lấy dòng cũ trong MySQL để điền sẵn vào form. Không có thì là THÊM.
$id = (int) ($_GET['id'] ?? 0);
if ($id > 0) {
    $row = Db::one('SELECT category_name, description, icon FROM supplier_categories WHERE category_id = :id', ['id' => $id]);
    if ($row === null) {
        throw new ApiException('Không tìm thấy nhóm này.', 404);
    }
    $name = $row['category_name'];
    $description = (string) $row['description'];
    $icon = $row['icon'];
}

// ---- 2. Khi bấm nút Lưu (POST về chính trang này)
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    csrf_verify();

    $name = test_input($_POST["category_name"] ?? "");
    $description = test_input($_POST["description"] ?? "");
    $icon = test_input($_POST["icon"] ?? "bi-tag");

    if ($name == "") {
        $nameErr = "Tên nhóm không được để trống.";
    } elseif (mb_strlen($name) > 100) {
        $nameErr = "Tên nhóm không được dài quá 100 ký tự.";
    }

    if (mb_strlen($description) > 255) {
        $descriptionErr = "Mô tả không được dài quá 255 ký tự.";
    }

    if (!array_key_exists($icon, CATEGORY_ICONS)) {
        $iconErr = "Biểu tượng không hợp lệ.";
    }

    // ---- 3. Không có lỗi nào thì ghi vào MySQL
    if ($nameErr == "" && $descriptionErr == "" && $iconErr == "") {
        $descriptionOrNull = $description === "" ? null : $description;
        try {
            if ($id > 0) {
                Db::exec(
                    'UPDATE supplier_categories SET category_name = :n, description = :d, icon = :i WHERE category_id = :id',
                    ['n' => $name, 'd' => $descriptionOrNull, 'i' => $icon, 'id' => $id]
                );
                flash('success', 'Đã lưu nhóm.');
            } else {
                Db::exec(
                    'INSERT INTO supplier_categories (category_name, description, icon) VALUES (:n, :d, :i)',
                    ['n' => $name, 'd' => $descriptionOrNull, 'i' => $icon]
                );
                flash('success', 'Đã thêm nhóm.');
            }
            redirect('categories.php');
        } catch (PDOException $e) {
            if (Db::errno($e) == 1062) {          // cột category_name có UNIQUE: trùng tên
                $nameErr = "Tên nhóm đã tồn tại. Hãy chọn tên khác.";
            } else {
                throw $e;
            }
        }
    }
}

render_header($id > 0 ? 'Sửa nhóm' : 'Thêm nhóm', 'categories', $user);
?>
<a class="small d-inline-block mb-2" href="categories.php"><i class="bi bi-chevron-left" aria-hidden="true"></i> Danh sách nhóm</a>
<div class="page-head">
  <div><h1><?php echo $id > 0 ? 'Sửa nhóm' : 'Thêm nhóm'; ?></h1></div>
</div>

<form method="post" action="<?php echo e($_SERVER["REQUEST_URI"]); ?>" class="panel form-page" novalidate autocomplete="off">
  <input type="hidden" name="_csrf" value="<?php echo e(csrf_token()); ?>">
  <div class="panel-body">
    <div class="row g-3">

      <div class="col-12 field">
        <label class="form-label required" for="f_category_name">Tên nhóm</label>
        <input class="form-control<?php echo $nameErr ? ' is-invalid' : ''; ?>" type="text" id="f_category_name" name="category_name" maxlength="100" value="<?php echo e($name); ?>">
        <div class="invalid-feedback"><?php echo e($nameErr); ?></div>
      </div>

      <div class="col-12 field">
        <label class="form-label" for="f_description">Mô tả</label>
        <textarea class="form-control<?php echo $descriptionErr ? ' is-invalid' : ''; ?>" id="f_description" name="description" rows="2" maxlength="255"><?php echo e($description); ?></textarea>
        <div class="invalid-feedback"><?php echo e($descriptionErr); ?></div>
      </div>

      <div class="col-12 field">
        <span class="form-label" id="iconLabel">Biểu tượng</span>
        <div class="icon-picker" role="radiogroup" aria-labelledby="iconLabel">
          <?php foreach (CATEGORY_ICONS as $cls => $label): ?>
            <input type="radio" name="icon" id="ic_<?php echo e($cls); ?>" value="<?php echo e($cls); ?>"<?php echo $icon == $cls ? ' checked' : ''; ?>>
            <label for="ic_<?php echo e($cls); ?>"><i class="bi <?php echo e($cls); ?>" aria-hidden="true"></i><span><?php echo e($label); ?></span></label>
          <?php endforeach; ?>
        </div>
        <div class="form-text">Hiện ở danh bạ công khai và danh sách nhóm.</div>
        <?php if ($iconErr): ?><div class="invalid-feedback d-block"><?php echo e($iconErr); ?></div><?php endif; ?>
      </div>

    </div>
  </div>
  <div class="form-actions">
    <button type="submit" class="btn btn-primary">Lưu nhóm</button>
    <a class="btn btn-outline-secondary" href="categories.php">Hủy</a>
  </div>
</form>
<?php render_footer(); ?>
