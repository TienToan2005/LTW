<?php
/**
 * Giao dịch với nhà cung cấp và công nợ.
 * Mỗi action tự chứa kiểm tra dữ liệu và câu SQL (riêng phần tìm kiếm/lọc dùng chung nằm ở includes/search.php).
 *   GET  ?action=list     -> lọc: q, supplier_id, status (unpaid|partial|paid|overdue|open|due_soon),
 *                            date_from, date_to, due_from, due_to, sort, dir, page, per_page
 *   GET  ?action=get&id=
 *   POST ?action=save     -> multipart: transaction_id?, supplier_id, invoice_number, transaction_date, due_date,
 *                            description, total_amount, paid_amount, invoice_file (file), remove_invoice
 *   POST ?action=pay      -> {transaction_id, amount}   ghi nhận thanh toán thêm
 *   POST ?action=delete   -> {transaction_id}           (chỉ admin)
 * Vượt hạn mức công nợ chỉ cảnh báo (trường "warning"), không chặn.
 */
require __DIR__ . '/_init.php';

$action = (string) query('action', 'list');

/** Cảnh báo (không chặn) khi công nợ của nhà cung cấp vượt hạn mức; null nếu chưa vượt. */
function credit_warning(int $supplierId): ?string
{
    $r = Db::one(
        'SELECT s.credit_limit, COALESCE(SUM(t.remaining_amount), 0) AS outstanding
           FROM suppliers s LEFT JOIN supply_transactions t ON t.supplier_id = s.supplier_id
          WHERE s.supplier_id = :id GROUP BY s.supplier_id, s.credit_limit',
        ['id' => $supplierId]
    );
    if ($r === null || (float) $r['outstanding'] <= (float) $r['credit_limit']) {
        return null;
    }
    return 'Công nợ của nhà cung cấp hiện là ' . number_format((float) $r['outstanding'], 0, ',', '.')
        . ' ₫, vượt hạn mức ' . number_format((float) $r['credit_limit'], 0, ',', '.') . ' ₫.';
}

switch ($action) {
    case 'list':
        require_method('GET');
        Auth::requireApi();
        [$page, $per, $offset] = paging(10, 100);
        $result = transaction_search($_GET, $per, $offset);
        api_ok([
            'items'    => $result['items'],
            'total'    => $result['total'],
            'totals'   => $result['totals'],
            'page'     => $page,
            'per_page' => $per,
        ]);
        break;

    case 'get':
        require_method('GET');
        Auth::requireApi();
        $t = transaction_find((int) query('id', 0));
        if ($t === null) {
            throw new ApiException('Không tìm thấy giao dịch.', 404);
        }
        api_ok($t);
        break;

    case 'save':
        require_method('POST');
        $user = Auth::requireApi();
        csrf_verify();

        // ---- Kiểm tra dữ liệu
        $v = new Validator(input_all());
        $id = $v->int('transaction_id', 'Mã giao dịch');
        $existing = null;
        if ($id !== null) {
            $existing = Db::one('SELECT supplier_id, invoice_file_path FROM supply_transactions WHERE transaction_id = :id', ['id' => $id]);
            if ($existing === null) {
                throw new ApiException('Không tìm thấy giao dịch.', 404);
            }
        }
        $total = $v->money('total_amount', 'Tổng tiền', ['required' => true, 'min_exclusive' => 0]);
        $paid = $v->money('paid_amount', 'Đã thanh toán', ['min' => 0]);
        $date = $v->date('transaction_date', 'Ngày hóa đơn', ['required' => true, 'max_today' => true]);
        $due = $v->date('due_date', 'Hạn thanh toán', ['required' => true]);
        $d = [
            'supplier_id'      => $v->int('supplier_id', 'Nhà cung cấp', ['required' => true, 'min' => 1]),
            'invoice_number'   => $v->str('invoice_number', 'Số hóa đơn', ['required' => true, 'max' => 30]),
            'transaction_date' => $date,
            'due_date'         => $due,
            'description'      => $v->str('description', 'Nội dung', ['max' => 255]),
            'total_amount'     => $total,
            'paid_amount'      => $paid ?? 0.0,
        ];
        if ($date !== null && $due !== null && $due < $date) {
            $v->fail('due_date', 'Hạn thanh toán không được sớm hơn ngày hóa đơn.');
        }
        if ($total !== null && $paid !== null && $paid > $total) {
            $v->fail('paid_amount', 'Số đã thanh toán không được lớn hơn tổng tiền.');
        }
        $v->assert();

        // ---- Nhà cung cấp phải có thật; nhà cung cấp đã ngừng hợp tác thì không nhận hóa đơn mới
        $supplier = Db::one('SELECT supplier_id, status FROM suppliers WHERE supplier_id = :id', ['id' => (int) $d['supplier_id']]);
        if ($supplier === null) {
            throw new ApiException('Nhà cung cấp không tồn tại.', 422, ['supplier_id' => 'Hãy chọn một nhà cung cấp hợp lệ.']);
        }
        $changedSupplier = $existing === null || (int) $existing['supplier_id'] !== (int) $d['supplier_id'];
        if ($changedSupplier && $supplier['status'] !== 'active') {
            throw new ApiException(
                'Nhà cung cấp đã ngừng hợp tác nên không nhận thêm giao dịch.',
                422,
                ['supplier_id' => 'Hãy chuyển nhà cung cấp về "Đang hợp tác" trước khi nhập giao dịch mới.']
            );
        }

        // ---- File hóa đơn: có file mới thì lưu, remove_invoice thì gỡ, không thì giữ nguyên
        $newFile = null;
        $upload = Upload::incoming('invoice_file');
        if ($upload !== null) {
            $newFile = Upload::store($upload, 'invoice', 'invoice_file');
            $d['invoice_file_path'] = $newFile;
        } elseif ($v->bool('remove_invoice') && $existing !== null) {
            $d['invoice_file_path'] = null;
        }

        // ---- Ghi vào MySQL
        $cols = ['supplier_id', 'invoice_number', 'transaction_date', 'due_date', 'description', 'total_amount', 'paid_amount'];
        if (array_key_exists('invoice_file_path', $d)) {
            $cols[] = 'invoice_file_path';
        }
        $params = [];
        foreach ($cols as $c) {
            $params[$c] = $d[$c];
        }
        try {
            if ($id === null) {
                $cols[] = 'created_by';
                $params['created_by'] = $user['user_id'];
                $savedId = Db::insert(
                    'INSERT INTO supply_transactions (' . implode(', ', $cols) . ') VALUES ('
                    . implode(', ', array_map(static fn ($c) => ':' . $c, $cols)) . ')',
                    $params
                );
            } else {
                $params['_id'] = $id;
                Db::exec(
                    'UPDATE supply_transactions SET ' . implode(', ', array_map(static fn ($c) => $c . ' = :' . $c, $cols))
                    . ' WHERE transaction_id = :_id',
                    $params
                );
                $savedId = $id;
            }
        } catch (PDOException $e) {
            if ($newFile !== null) {
                Upload::remove($newFile, 'invoice');                  // lưu MySQL lỗi thì bỏ file vừa tải lên
            }
            $errno = Db::errno($e);
            if ($errno === 1062) {
                throw new ApiException('Số hóa đơn đã tồn tại.', 422, ['invoice_number' => 'Nhà cung cấp này đã có hóa đơn mang số này.']);
            }
            if ($errno === 3819 || $errno === 4025) {
                throw new ApiException('Dữ liệu vi phạm ràng buộc của cơ sở dữ liệu.', 422);
            }
            throw $e;
        }
        if ($existing !== null && array_key_exists('invoice_file_path', $d)) {
            Upload::remove($existing['invoice_file_path'], 'invoice');   // xóa file hóa đơn cũ
        }
        api_ok(
            transaction_find($savedId),
            ['message' => $id === null ? 'Đã thêm giao dịch.' : 'Đã lưu giao dịch.', 'warning' => credit_warning((int) $d['supplier_id'])]
        );
        break;

    case 'pay':
        require_method('POST');
        Auth::requireApi();
        csrf_verify();
        $v = new Validator(input_all());
        $id = $v->int('transaction_id', 'Mã giao dịch', ['required' => true]);
        $amount = $v->money('amount', 'Số tiền thanh toán', ['required' => true, 'min_exclusive' => 0]);
        $v->assert();

        $row = Db::one('SELECT supplier_id, total_amount, paid_amount FROM supply_transactions WHERE transaction_id = :id', ['id' => $id]);
        if ($row === null) {
            throw new ApiException('Không tìm thấy giao dịch.', 404);
        }
        $remaining = round((float) $row['total_amount'] - (float) $row['paid_amount'], 2);
        if ($remaining <= 0) {
            throw new ApiException('Hóa đơn này đã được thanh toán đủ.', 422, ['amount' => 'Hóa đơn đã thanh toán đủ.']);
        }
        if ($amount > $remaining) {
            throw new ApiException(
                'Số tiền vượt quá công nợ còn lại.',
                422,
                ['amount' => 'Công nợ còn lại là ' . number_format($remaining, 0, ',', '.') . ' ₫. Hãy nhập số nhỏ hơn hoặc bằng số này.']
            );
        }
        // Cộng ngay trong SQL và kiểm tra lại điều kiện để hai người cùng thanh toán không làm trả vượt
        $n = Db::exec(
            'UPDATE supply_transactions SET paid_amount = paid_amount + :amt
              WHERE transaction_id = :id AND paid_amount + :amt2 <= total_amount',
            ['amt' => $amount, 'amt2' => $amount, 'id' => $id]
        );
        if ($n === 0) {
            throw new ApiException('Công nợ vừa được người khác cập nhật. Hãy tải lại danh sách rồi thử lại.', 409);
        }
        api_ok(transaction_find($id), [
            'message' => 'Đã ghi nhận thanh toán ' . number_format($amount, 0, ',', '.') . ' ₫.',
            'warning' => credit_warning((int) $row['supplier_id']),
        ]);
        break;

    case 'delete':
        require_method('POST');
        Auth::requireApi(true);
        csrf_verify();
        $v = new Validator(input_all());
        $id = $v->int('transaction_id', 'Mã giao dịch', ['required' => true]);
        $v->assert();
        $row = Db::one('SELECT invoice_file_path FROM supply_transactions WHERE transaction_id = :id', ['id' => $id]);
        if ($row === null) {
            throw new ApiException('Không tìm thấy giao dịch.', 404);
        }
        Db::exec('DELETE FROM supply_transactions WHERE transaction_id = :id', ['id' => $id]);
        Upload::remove($row['invoice_file_path'], 'invoice');
        api_ok(null, ['message' => 'Đã xóa giao dịch.']);
        break;

    default:
        throw new ApiException('Hành động không hợp lệ.', 400);
}
