<?php
/**
 * Nhà cung cấp. Mỗi action tự chứa kiểm tra dữ liệu và câu SQL (riêng phần tìm kiếm/lọc dùng chung nằm ở includes/search.php).
 *   GET  ?action=list        -> lọc: q, category_id, status, rating, over_limit, has_overdue, sort, dir, page, per_page
 *   GET  ?action=get&id=
 *   GET  ?action=next_code   -> mã gợi ý cho nhà cung cấp mới
 *   POST ?action=save        -> multipart: supplier_id?, supplier_code, category_id, supplier_name, tax_code, email,
 *                               phone, address, status, credit_limit (chỉ admin), logo (file), remove_logo
 *   POST ?action=set_status  -> {supplier_id, status}
 *   POST ?action=delete      -> {supplier_id}   (chỉ admin)
 */
require __DIR__ . '/_init.php';

$action = (string) query('action', 'list');

switch ($action) {
    case 'list':
        require_method('GET');
        Auth::requireApi();
        [$page, $per, $offset] = paging(10, 100);
        $result = supplier_search($_GET, $per, $offset);
        api_ok([
            'items'    => $result['items'],
            'total'    => $result['total'],
            'page'     => $page,
            'per_page' => $per,
        ]);
        break;

    case 'get':
        require_method('GET');
        Auth::requireApi();
        $s = supplier_find((int) query('id', 0));
        if ($s === null) {
            throw new ApiException('Không tìm thấy nhà cung cấp.', 404);
        }
        api_ok($s);
        break;

    case 'next_code':
        require_method('GET');
        Auth::requireApi();
        // Mã gợi ý: NCC + số lớn nhất hiện có + 1 (ví dụ NCC016)
        $max = (int) Db::val("SELECT COALESCE(MAX(CAST(SUBSTRING(supplier_code, 4) AS UNSIGNED)), 0) FROM suppliers WHERE supplier_code REGEXP '^NCC[0-9]+\$'");
        api_ok(['code' => sprintf('NCC%03d', $max + 1)]);
        break;

    case 'save':
        require_method('POST');
        $user = Auth::requireApi();
        csrf_verify();

        // ---- Kiểm tra dữ liệu
        $v = new Validator(input_all());
        $id = $v->int('supplier_id', 'Mã nội bộ');
        $existing = null;
        if ($id !== null) {
            $existing = supplier_find($id);
            if ($existing === null) {
                throw new ApiException('Không tìm thấy nhà cung cấp.', 404);
            }
        }
        $data = [
            'supplier_code' => $v->str('supplier_code', 'Mã nhà cung cấp', [
                'required' => true, 'max' => 20,
                'pattern' => '/^[A-Za-z0-9_-]{2,20}$/', 'pattern_msg' => 'Mã chỉ gồm chữ không dấu, số, dấu gạch ngang hoặc gạch dưới (2 đến 20 ký tự).',
            ]),
            'category_id'   => $v->int('category_id', 'Nhóm nhà cung cấp', ['required' => true, 'min' => 1]),
            'supplier_name' => $v->str('supplier_name', 'Tên nhà cung cấp', ['required' => true, 'max' => 150]),
            'tax_code'      => $v->str('tax_code', 'Mã số thuế', [
                'required' => true, 'max' => 14,
                'pattern' => '/^\d{10}(-\d{3})?$/', 'pattern_msg' => 'Mã số thuế gồm 10 chữ số, hoặc 10 số, dấu gạch ngang rồi 3 số cho chi nhánh.',
            ]),
            'email'         => $v->email('email', 'Email'),
            'phone'         => $v->str('phone', 'Điện thoại', [
                'max' => 20, 'pattern' => '/^[0-9+().\s-]{6,20}$/', 'pattern_msg' => 'Điện thoại chỉ gồm chữ số và các ký tự + ( ) . - (6 đến 20 ký tự).',
            ]),
            'address'       => $v->str('address', 'Địa chỉ', ['max' => 255]),
            'status'        => $v->enum('status', 'Trạng thái', ['active', 'inactive'], ['default' => 'active']),
        ];
        if ($data['supplier_code'] !== null) {
            $data['supplier_code'] = strtoupper($data['supplier_code']);
        }

        // Hạn mức công nợ: chỉ admin được đặt / đổi
        $credit = $v->money('credit_limit', 'Hạn mức công nợ', ['min' => 0]);
        $v->assert();
        if ($existing === null) {
            if ($user['role'] === 'admin') {
                $data['credit_limit'] = $credit ?? 0.0;
            } else {
                if ($credit !== null && $credit > 0) {
                    throw new ApiException('Chỉ quản trị viên được đặt hạn mức công nợ.', 403, ['credit_limit' => 'Chỉ quản trị viên được đặt hạn mức công nợ.'], 'forbidden');
                }
                $data['credit_limit'] = 0.0;
            }
        } elseif ($credit !== null && abs($credit - $existing['credit_limit']) > 0.001) {
            if ($user['role'] !== 'admin') {
                throw new ApiException('Chỉ quản trị viên được đổi hạn mức công nợ.', 403, ['credit_limit' => 'Chỉ quản trị viên được đổi hạn mức công nợ.'], 'forbidden');
            }
            $data['credit_limit'] = $credit;
        }

        // ---- Logo: có file mới thì lưu, remove_logo thì gỡ, không thì giữ nguyên
        $newLogo = null;
        $upload = Upload::incoming('logo');
        if ($upload !== null) {
            $newLogo = Upload::store($upload, 'logo', 'logo');
            $data['logo_url'] = $newLogo;
        } elseif ($v->bool('remove_logo') && $existing !== null) {
            $data['logo_url'] = null;
        }

        // ---- Ghi vào MySQL (tên cột lấy từ danh sách cố định, giá trị truyền bằng tham số)
        $cols = ['supplier_code', 'category_id', 'supplier_name', 'tax_code', 'email', 'phone', 'address', 'status'];
        foreach (['credit_limit', 'logo_url'] as $optional) {
            if (array_key_exists($optional, $data)) {
                $cols[] = $optional;
            }
        }
        $params = [];
        foreach ($cols as $c) {
            $params[$c] = $data[$c];
        }
        try {
            if ($id === null) {
                $savedId = Db::insert(
                    'INSERT INTO suppliers (' . implode(', ', $cols) . ') VALUES ('
                    . implode(', ', array_map(static fn ($c) => ':' . $c, $cols)) . ')',
                    $params
                );
            } else {
                $params['_id'] = $id;
                Db::exec('UPDATE suppliers SET ' . implode(', ', array_map(static fn ($c) => $c . ' = :' . $c, $cols)) . ' WHERE supplier_id = :_id', $params);
                $savedId = $id;
            }
        } catch (PDOException $e) {
            if ($newLogo !== null) {
                Upload::remove($newLogo, 'logo');                    // lưu MySQL lỗi thì bỏ file vừa tải lên
            }
            $errno = Db::errno($e);
            $msg = $e->getMessage();
            if ($errno === 1062 && strpos($msg, 'uq_suppliers_code') !== false) {
                throw new ApiException('Mã nhà cung cấp đã tồn tại.', 422, ['supplier_code' => 'Mã này đã được dùng. Hãy nhập mã khác.']);
            }
            if ($errno === 1062 && strpos($msg, 'uq_suppliers_tax_code') !== false) {
                throw new ApiException('Mã số thuế đã tồn tại.', 422, ['tax_code' => 'Mã số thuế này đã thuộc về một nhà cung cấp khác.']);
            }
            if ($errno === 1452) {
                throw new ApiException('Nhóm nhà cung cấp không tồn tại.', 422, ['category_id' => 'Hãy chọn một nhóm hợp lệ.']);
            }
            if ($errno === 3819 || $errno === 4025) {
                throw new ApiException('Dữ liệu vi phạm ràng buộc của cơ sở dữ liệu.', 422);
            }
            throw $e;
        }
        if ($existing !== null && array_key_exists('logo_url', $data)) {
            Upload::remove($existing['logo_url'], 'logo');           // xóa file logo cũ khỏi máy chủ
        }
        api_ok(supplier_find($savedId), ['message' => $id === null ? 'Đã thêm nhà cung cấp.' : 'Đã lưu nhà cung cấp.']);
        break;

    case 'set_status':
        require_method('POST');
        Auth::requireApi();
        csrf_verify();
        $v = new Validator(input_all());
        $id = $v->int('supplier_id', 'Mã nội bộ', ['required' => true]);
        $status = $v->enum('status', 'Trạng thái', ['active', 'inactive'], ['required' => true]);
        $v->assert();
        if (supplier_find($id) === null) {
            throw new ApiException('Không tìm thấy nhà cung cấp.', 404);
        }
        Db::exec('UPDATE suppliers SET status = :s WHERE supplier_id = :id', ['s' => $status, 'id' => $id]);
        api_ok(supplier_find($id), ['message' => $status === 'active' ? 'Đã chuyển sang Đang hợp tác.' : 'Đã chuyển sang Ngừng hợp tác.']);
        break;

    case 'delete':
        require_method('POST');
        Auth::requireApi(true);
        csrf_verify();
        $v = new Validator(input_all());
        $id = $v->int('supplier_id', 'Mã nội bộ', ['required' => true]);
        $v->assert();
        $existing = supplier_find($id);
        if ($existing === null) {
            throw new ApiException('Không tìm thấy nhà cung cấp.', 404);
        }
        try {
            Db::exec('DELETE FROM suppliers WHERE supplier_id = :id', ['id' => $id]);
        } catch (PDOException $e) {
            if (Db::errno($e) === 1451) {                            // khóa ngoại: nhà cung cấp còn giao dịch
                $n = (int) Db::val('SELECT COUNT(*) FROM supply_transactions WHERE supplier_id = :id', ['id' => $id]);
                throw new ApiException(
                    "Không thể xóa nhà cung cấp đã có $n giao dịch. Hãy chuyển sang \"Ngừng hợp tác\" để giữ lại lịch sử công nợ.",
                    409
                );
            }
            throw $e;
        }
        Upload::remove($existing['logo_url'], 'logo');
        api_ok(null, ['message' => 'Đã xóa nhà cung cấp.']);
        break;

    default:
        throw new ApiException('Hành động không hợp lệ.', 400);
}
