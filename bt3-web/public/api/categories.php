<?php
/**
 * Nhóm nhà cung cấp. Mỗi action tự chứa kiểm tra dữ liệu và câu SQL.
 *   GET  ?action=list
 *   POST ?action=save    -> {category_id?, category_name, description, icon}
 *   POST ?action=delete  -> {category_id}   (chỉ admin)
 */
require __DIR__ . '/_init.php';

$action = (string) query('action', 'list');

/** Một nhóm kèm số nhà cung cấp, ép kiểu số cho JSON. Trả về null nếu không có. */
function category_row(int $id): ?array
{
    $row = Db::one(
        'SELECT c.category_id, c.category_name, c.description, c.icon,
                (SELECT COUNT(*) FROM suppliers s WHERE s.category_id = c.category_id) AS supplier_count
           FROM supplier_categories c WHERE c.category_id = :id',
        ['id' => $id]
    );
    if ($row === null) {
        return null;
    }
    $row['category_id'] = (int) $row['category_id'];
    $row['supplier_count'] = (int) $row['supplier_count'];
    return $row;
}

switch ($action) {
    case 'list':
        require_method('GET');
        Auth::requireApi();
        $rows = Db::all(
            'SELECT c.category_id, c.category_name, c.description, c.icon, COUNT(s.supplier_id) AS supplier_count
               FROM supplier_categories c
               LEFT JOIN suppliers s ON s.category_id = c.category_id
              GROUP BY c.category_id, c.category_name, c.description, c.icon
              ORDER BY c.category_name'
        );
        foreach ($rows as &$r) {
            $r['category_id'] = (int) $r['category_id'];
            $r['supplier_count'] = (int) $r['supplier_count'];
        }
        unset($r);
        api_ok(['items' => $rows]);
        break;

    case 'save':
        require_method('POST');
        Auth::requireApi();
        csrf_verify();

        $v = new Validator(input_all());
        $id = $v->int('category_id', 'Mã nhóm');
        $name = $v->str('category_name', 'Tên nhóm', ['required' => true, 'max' => 100]);
        $desc = $v->str('description', 'Mô tả', ['max' => 255]);
        $icon = $v->enum('icon', 'Biểu tượng', array_keys(CATEGORY_ICONS), ['default' => 'bi-tag']);
        $v->assert();
        if ($id !== null && category_row($id) === null) {
            throw new ApiException('Không tìm thấy nhóm.', 404);
        }

        try {
            if ($id === null) {
                $id = Db::insert(
                    'INSERT INTO supplier_categories (category_name, description, icon) VALUES (:n, :d, :i)',
                    ['n' => $name, 'd' => $desc, 'i' => $icon]
                );
                $message = 'Đã thêm nhóm.';
            } else {
                Db::exec(
                    'UPDATE supplier_categories SET category_name = :n, description = :d, icon = :i WHERE category_id = :id',
                    ['n' => $name, 'd' => $desc, 'i' => $icon, 'id' => $id]
                );
                $message = 'Đã lưu nhóm.';
            }
        } catch (PDOException $e) {
            if (Db::errno($e) === 1062) {
                throw new ApiException('Tên nhóm đã tồn tại.', 422, ['category_name' => 'Tên nhóm đã tồn tại. Hãy chọn tên khác.']);
            }
            throw $e;
        }
        api_ok(category_row($id), ['message' => $message]);
        break;

    case 'delete':
        require_method('POST');
        Auth::requireApi(true);
        csrf_verify();
        $v = new Validator(input_all());
        $id = $v->int('category_id', 'Mã nhóm', ['required' => true]);
        $v->assert();
        if (category_row($id) === null) {
            throw new ApiException('Không tìm thấy nhóm.', 404);
        }
        try {
            Db::exec('DELETE FROM supplier_categories WHERE category_id = :id', ['id' => $id]);
        } catch (PDOException $e) {
            if (Db::errno($e) === 1451) {          // khóa ngoại: nhóm còn nhà cung cấp
                $n = (int) Db::val('SELECT COUNT(*) FROM suppliers WHERE category_id = :id', ['id' => $id]);
                throw new ApiException("Không thể xóa nhóm đang có $n nhà cung cấp. Hãy chuyển các nhà cung cấp sang nhóm khác trước.", 409);
            }
            throw $e;
        }
        api_ok(null, ['message' => 'Đã xóa nhóm.']);
        break;

    default:
        throw new ApiException('Hành động không hợp lệ.', 400);
}
