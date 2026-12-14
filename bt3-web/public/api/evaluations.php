<?php
/**
 * Đánh giá nhà cung cấp (thang 1 đến 5 sao: chất lượng, giao hàng, dịch vụ).
 * Mỗi action tự chứa kiểm tra dữ liệu và câu SQL (riêng phần tìm kiếm/lọc dùng chung nằm ở includes/search.php).
 *   GET  ?action=list    -> lọc: q, supplier_id, evaluator_id, min_score, max_score, date_from, date_to, sort, dir, page, per_page
 *   GET  ?action=get&id=
 *   GET  ?action=trend&supplier_id=
 *   POST ?action=save    -> {evaluation_id?, supplier_id, evaluation_date, quality_score, delivery_score, service_score, comment}
 *   POST ?action=delete  -> {evaluation_id}   (chỉ admin)
 * Điểm trung bình của nhà cung cấp (suppliers.avg_rating) do trigger trong CSDL cập nhật; API trả về giá trị mới.
 */
require __DIR__ . '/_init.php';

$action = (string) query('action', 'list');

/** Điểm trung bình hiện tại của một nhà cung cấp (do trigger tính), hoặc null nếu chưa có đánh giá. */
function avg_rating_of(int $supplierId): ?float
{
    $v = Db::val('SELECT avg_rating FROM suppliers WHERE supplier_id = :id', ['id' => $supplierId]);
    return $v === null ? null : (float) $v;
}

switch ($action) {
    case 'list':
        require_method('GET');
        Auth::requireApi();
        [$page, $per, $offset] = paging(10, 100);
        $result = evaluation_search($_GET, $per, $offset);
        api_ok([
            'items'    => $result['items'],
            'total'    => $result['total'],
            'summary'  => $result['summary'],
            'page'     => $page,
            'per_page' => $per,
        ]);
        break;

    case 'get':
        require_method('GET');
        Auth::requireApi();
        $e = evaluation_find((int) query('id', 0));
        if ($e === null) {
            throw new ApiException('Không tìm thấy đánh giá.', 404);
        }
        api_ok($e);
        break;

    case 'trend':
        require_method('GET');
        Auth::requireApi();
        $rows = Db::all(
            'SELECT evaluation_date, overall_score, quality_score, delivery_score, service_score
               FROM supplier_evaluations WHERE supplier_id = :id ORDER BY evaluation_date, evaluation_id',
            ['id' => (int) query('supplier_id', 0)]
        );
        foreach ($rows as &$r) {
            $r['overall_score'] = (float) $r['overall_score'];
            $r['quality_score'] = (int) $r['quality_score'];
            $r['delivery_score'] = (int) $r['delivery_score'];
            $r['service_score'] = (int) $r['service_score'];
        }
        unset($r);
        api_ok(['items' => $rows]);
        break;

    case 'save':
        require_method('POST');
        $user = Auth::requireApi();
        csrf_verify();
        $v = new Validator(input_all());
        $id = $v->int('evaluation_id', 'Mã đánh giá');
        $d = [
            'supplier_id'     => $v->int('supplier_id', 'Nhà cung cấp', ['required' => true, 'min' => 1]),
            'evaluation_date' => $v->date('evaluation_date', 'Ngày đánh giá', ['required' => true, 'max_today' => true]),
            'quality_score'   => $v->int('quality_score', 'Điểm chất lượng', ['required' => true, 'min' => 1, 'max' => 5]),
            'delivery_score'  => $v->int('delivery_score', 'Điểm giao hàng', ['required' => true, 'min' => 1, 'max' => 5]),
            'service_score'   => $v->int('service_score', 'Điểm dịch vụ', ['required' => true, 'min' => 1, 'max' => 5]),
            'comment'         => $v->str('comment', 'Nhận xét', ['max' => 1000]),
        ];
        $v->assert();

        $isNew = $id === null;
        $supplierId = (int) $d['supplier_id'];
        if (Db::one('SELECT supplier_id FROM suppliers WHERE supplier_id = :id', ['id' => $supplierId]) === null) {
            throw new ApiException('Nhà cung cấp không tồn tại.', 422, ['supplier_id' => 'Hãy chọn một nhà cung cấp hợp lệ.']);
        }
        try {
            if ($id === null) {
                // Thêm: người đánh giá là người đang đăng nhập
                $id = Db::insert(
                    'INSERT INTO supplier_evaluations
                        (supplier_id, evaluation_date, quality_score, delivery_score, service_score, comment, evaluated_by)
                     VALUES (:sid, :dt, :q, :d, :s, :c, :uid)',
                    [
                        'sid' => $supplierId, 'dt' => $d['evaluation_date'], 'q' => $d['quality_score'],
                        'd' => $d['delivery_score'], 's' => $d['service_score'], 'c' => $d['comment'], 'uid' => $user['user_id'],
                    ]
                );
            } else {
                // Sửa: giữ nguyên người đánh giá ban đầu
                if (evaluation_find($id) === null) {
                    throw new ApiException('Không tìm thấy đánh giá.', 404);
                }
                Db::exec(
                    'UPDATE supplier_evaluations
                        SET supplier_id = :sid, evaluation_date = :dt, quality_score = :q, delivery_score = :d,
                            service_score = :s, comment = :c
                      WHERE evaluation_id = :id',
                    [
                        'sid' => $supplierId, 'dt' => $d['evaluation_date'], 'q' => $d['quality_score'],
                        'd' => $d['delivery_score'], 's' => $d['service_score'], 'c' => $d['comment'], 'id' => $id,
                    ]
                );
            }
        } catch (PDOException $e) {
            if (Db::errno($e) === 3819 || Db::errno($e) === 4025) {
                throw new ApiException('Điểm đánh giá phải từ 1 đến 5.', 422);
            }
            throw $e;
        }
        api_ok(
            evaluation_find($id),
            ['message' => $isNew ? 'Đã thêm đánh giá.' : 'Đã lưu đánh giá.', 'avg_rating' => avg_rating_of($supplierId)]
        );
        break;

    case 'delete':
        require_method('POST');
        Auth::requireApi(true);
        csrf_verify();
        $v = new Validator(input_all());
        $id = $v->int('evaluation_id', 'Mã đánh giá', ['required' => true]);
        $v->assert();
        $e = evaluation_find($id);
        if ($e === null) {
            throw new ApiException('Không tìm thấy đánh giá.', 404);
        }
        Db::exec('DELETE FROM supplier_evaluations WHERE evaluation_id = :id', ['id' => $id]);
        api_ok(null, ['message' => 'Đã xóa đánh giá.', 'avg_rating' => avg_rating_of($e['supplier_id'])]);
        break;

    default:
        throw new ApiException('Hành động không hợp lệ.', 400);
}
