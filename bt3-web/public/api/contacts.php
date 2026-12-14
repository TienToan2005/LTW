<?php
/**
 * Người liên hệ của nhà cung cấp. Mỗi action tự chứa kiểm tra dữ liệu và câu SQL.
 *   GET  ?action=list&supplier_id=
 *   POST ?action=save         -> {contact_id?, supplier_id, full_name, position, email, phone, is_primary}
 *   POST ?action=set_primary  -> {contact_id}
 *   POST ?action=delete       -> {contact_id}   (chỉ admin)
 * Quy tắc: mỗi nhà cung cấp có đúng một người liên hệ chính nếu đã có ít nhất một liên hệ.
 */
require __DIR__ . '/_init.php';

$action = (string) query('action', 'list');

/** Ép kiểu một dòng liên hệ cho JSON. */
function contact_cast(array $r): array
{
    $r['contact_id'] = (int) $r['contact_id'];
    $r['supplier_id'] = (int) $r['supplier_id'];
    $r['is_primary'] = (int) $r['is_primary'] === 1;
    return $r;
}

/** Một người liên hệ, hoặc null nếu không có. */
function contact_row(int $id): ?array
{
    $row = Db::one(
        'SELECT contact_id, supplier_id, full_name, position, email, phone, is_primary
           FROM supplier_contacts WHERE contact_id = :id',
        ['id' => $id]
    );
    return $row === null ? null : contact_cast($row);
}

/**
 * Đảm bảo nhà cung cấp có đúng một liên hệ chính (nếu có liên hệ).
 * $preferId: liên hệ được chọn làm chính (các liên hệ khác bị bỏ cờ).
 */
function ensure_primary(int $supplierId, ?int $preferId): void
{
    if ($preferId !== null) {
        Db::exec('UPDATE supplier_contacts SET is_primary = 0 WHERE supplier_id = :sid AND contact_id <> :id', ['sid' => $supplierId, 'id' => $preferId]);
        return;
    }
    $primaries = (int) Db::val('SELECT COUNT(*) FROM supplier_contacts WHERE supplier_id = :sid AND is_primary = 1', ['sid' => $supplierId]);
    if ($primaries === 1) {
        return;
    }
    if ($primaries > 1) {
        $keep = (int) Db::val('SELECT MIN(contact_id) FROM supplier_contacts WHERE supplier_id = :sid AND is_primary = 1', ['sid' => $supplierId]);
        Db::exec('UPDATE supplier_contacts SET is_primary = 0 WHERE supplier_id = :sid AND contact_id <> :id', ['sid' => $supplierId, 'id' => $keep]);
        return;
    }
    $first = Db::val('SELECT MIN(contact_id) FROM supplier_contacts WHERE supplier_id = :sid', ['sid' => $supplierId]);
    if ($first !== null) {
        Db::exec('UPDATE supplier_contacts SET is_primary = 1 WHERE contact_id = :id', ['id' => (int) $first]);
    }
}

switch ($action) {
    case 'list':
        require_method('GET');
        Auth::requireApi();
        $rows = Db::all(
            'SELECT contact_id, supplier_id, full_name, position, email, phone, is_primary
               FROM supplier_contacts WHERE supplier_id = :sid
              ORDER BY is_primary DESC, contact_id',
            ['sid' => (int) query('supplier_id', 0)]
        );
        api_ok(['items' => array_map('contact_cast', $rows)]);
        break;

    case 'save':
        require_method('POST');
        Auth::requireApi();
        csrf_verify();
        $v = new Validator(input_all());
        $id = $v->int('contact_id', 'Mã người liên hệ');
        $d = [
            'supplier_id' => $v->int('supplier_id', 'Nhà cung cấp', ['required' => true, 'min' => 1]),
            'full_name'   => $v->str('full_name', 'Họ tên', ['required' => true, 'max' => 100]),
            'position'    => $v->str('position', 'Chức vụ', ['max' => 100]),
            'email'       => $v->email('email', 'Email'),
            'phone'       => $v->str('phone', 'Điện thoại', [
                'max' => 20, 'pattern' => '/^[0-9+().\s-]{6,20}$/', 'pattern_msg' => 'Điện thoại chỉ gồm chữ số và các ký tự + ( ) . - (6 đến 20 ký tự).',
            ]),
            'is_primary'  => $v->bool('is_primary'),
        ];
        if ($d['email'] === null && $d['phone'] === null) {
            $v->fail('email', 'Hãy nhập email hoặc điện thoại để liên lạc.');
            $v->fail('phone', 'Hãy nhập email hoặc điện thoại để liên lạc.');
        }
        $v->assert();

        if (Db::one('SELECT supplier_id FROM suppliers WHERE supplier_id = :id', ['id' => $d['supplier_id']]) === null) {
            throw new ApiException('Không tìm thấy nhà cung cấp.', 404);
        }
        if ($id !== null) {
            $current = contact_row($id);
            if ($current === null) {
                throw new ApiException('Không tìm thấy người liên hệ.', 404);
            }
            $d['supplier_id'] = $current['supplier_id']; // không đổi nhà cung cấp của một liên hệ
        }

        $savedId = Db::transaction(static function () use ($d, $id) {
            $sid = (int) $d['supplier_id'];
            $primary = (bool) $d['is_primary'];
            if ($id === null) {
                if ((int) Db::val('SELECT COUNT(*) FROM supplier_contacts WHERE supplier_id = :sid', ['sid' => $sid]) === 0) {
                    $primary = true; // liên hệ đầu tiên luôn là liên hệ chính
                }
                $newId = Db::insert(
                    'INSERT INTO supplier_contacts (supplier_id, full_name, position, email, phone, is_primary)
                     VALUES (:sid, :n, :p, :e, :ph, :pr)',
                    ['sid' => $sid, 'n' => $d['full_name'], 'p' => $d['position'], 'e' => $d['email'], 'ph' => $d['phone'], 'pr' => $primary ? 1 : 0]
                );
            } else {
                Db::exec(
                    'UPDATE supplier_contacts SET full_name = :n, position = :p, email = :e, phone = :ph, is_primary = :pr
                      WHERE contact_id = :id',
                    ['n' => $d['full_name'], 'p' => $d['position'], 'e' => $d['email'], 'ph' => $d['phone'], 'pr' => $primary ? 1 : 0, 'id' => $id]
                );
                $newId = $id;
            }
            ensure_primary($sid, $primary ? $newId : null);
            return $newId;
        });
        api_ok(contact_row($savedId), ['message' => $id === null ? 'Đã thêm người liên hệ.' : 'Đã lưu người liên hệ.']);
        break;

    case 'set_primary':
        require_method('POST');
        Auth::requireApi();
        csrf_verify();
        $v = new Validator(input_all());
        $id = $v->int('contact_id', 'Mã người liên hệ', ['required' => true]);
        $v->assert();
        Db::transaction(static function () use ($id) {
            $c = Db::one('SELECT supplier_id FROM supplier_contacts WHERE contact_id = :id', ['id' => $id]);
            if ($c === null) {
                throw new ApiException('Không tìm thấy người liên hệ.', 404);
            }
            Db::exec('UPDATE supplier_contacts SET is_primary = 1 WHERE contact_id = :id', ['id' => $id]);
            ensure_primary((int) $c['supplier_id'], $id);
        });
        api_ok(null, ['message' => 'Đã đặt làm người liên hệ chính.']);
        break;

    case 'delete':
        require_method('POST');
        Auth::requireApi(true);
        csrf_verify();
        $v = new Validator(input_all());
        $id = $v->int('contact_id', 'Mã người liên hệ', ['required' => true]);
        $v->assert();
        Db::transaction(static function () use ($id) {
            $c = Db::one('SELECT supplier_id FROM supplier_contacts WHERE contact_id = :id', ['id' => $id]);
            if ($c === null) {
                throw new ApiException('Không tìm thấy người liên hệ.', 404);
            }
            Db::exec('DELETE FROM supplier_contacts WHERE contact_id = :id', ['id' => $id]);
            ensure_primary((int) $c['supplier_id'], null);
        });
        api_ok(null, ['message' => 'Đã xóa người liên hệ.']);
        break;

    default:
        throw new ApiException('Hành động không hợp lệ.', 400);
}
