<?php
/**
 * Cổng công khai cho khách vãng lai: KHÔNG cần đăng nhập, chỉ ĐỌC danh bạ nhà cung cấp đang hợp tác.
 *   GET ?action=suppliers  -> q, category_id, sort (name|rating), page, per_page
 *   GET ?action=supplier&id=
 *   GET ?action=categories -> các nhóm có nhà cung cấp, kèm số lượng
 * Mỗi action tự chứa câu SQL. Chỉ trả những cột được phép công khai và chỉ nhà cung cấp đang hợp tác (status = 'active');
 * tuyệt đối không đụng tới hạn mức, công nợ, hóa đơn, mã số thuế hay nhận xét đánh giá nội bộ.
 */
require __DIR__ . '/_init.php';

$action = (string) query('action', 'suppliers');
require_method('GET');

// Yêu cầu chỉ đọc thì nhả khóa session để các request AJAX song song không phải chờ nhau.
if (session_status() === PHP_SESSION_ACTIVE) {
    session_write_close();
}

/** Cột công khai của một nhà cung cấp (dùng cho danh sách và trang chi tiết). */
const PORTAL_COLS = 's.supplier_id, s.supplier_code, s.supplier_name, s.category_id, c.category_name, c.icon AS category_icon,
    s.email, s.phone, s.logo_url, s.avg_rating,
    (SELECT COUNT(*) FROM supplier_evaluations e WHERE e.supplier_id = s.supplier_id) AS rating_count';
const PORTAL_FROM = 'FROM suppliers s JOIN supplier_categories c ON c.category_id = s.category_id';

/** Ép kiểu số cho một dòng nhà cung cấp công khai. */
function portal_cast(array $r): array
{
    $r['supplier_id'] = (int) $r['supplier_id'];
    $r['category_id'] = (int) $r['category_id'];
    $r['avg_rating'] = $r['avg_rating'] === null ? null : (float) $r['avg_rating'];
    $r['rating_count'] = (int) $r['rating_count'];
    return $r;
}

switch ($action) {
    case 'suppliers':
        [$page, $per, $offset] = paging(8, 24);

        // Tìm theo tên, mã, nhóm (không phân biệt dấu); lọc nhóm; sắp xếp theo tên hoặc điểm
        $p = [];
        $w = ["s.status = 'active'"];
        $q = trim((string) query('q', ''));
        if ($q !== '') {
            $like = '%' . like_escape(fold_term($q)) . '%';
            foreach (['q1', 'q2', 'q3'] as $k) {
                $p[$k] = $like;
            }
            $w[] = '(' . sql_fold('s.supplier_name') . ' LIKE :q1 OR s.supplier_code LIKE :q2 OR ' . sql_fold('c.category_name') . ' LIKE :q3)';
        }
        if (query('category_id', '') !== '' && (int) query('category_id', 0) > 0) {
            $p['cat'] = (int) query('category_id', 0);
            $w[] = 's.category_id = :cat';
        }
        $where = implode(' AND ', $w);
        $order = query('sort', '') === 'rating'
            ? 's.avg_rating IS NULL, s.avg_rating DESC, s.supplier_name ASC'
            : 's.supplier_name ASC';

        $total = (int) Db::val('SELECT COUNT(*) ' . PORTAL_FROM . ' WHERE ' . $where, $p);
        $p['_limit'] = $per;
        $p['_offset'] = $offset;
        $rows = Db::all(
            'SELECT ' . PORTAL_COLS . ' ' . PORTAL_FROM . ' WHERE ' . $where . ' ORDER BY ' . $order . ', s.supplier_id LIMIT :_limit OFFSET :_offset',
            $p
        );
        api_ok(['items' => array_map('portal_cast', $rows), 'total' => $total, 'page' => $page, 'per_page' => $per]);
        break;

    case 'supplier':
        $id = (int) query('id', 0);
        $row = Db::one(
            'SELECT ' . PORTAL_COLS . ', s.address ' . PORTAL_FROM . " WHERE s.supplier_id = :id AND s.status = 'active'",
            ['id' => $id]
        );
        if ($row === null) {
            throw new ApiException('Không tìm thấy nhà cung cấp này, hoặc nhà cung cấp đã ngừng hợp tác.', 404);
        }
        $s = portal_cast($row);
        // Người liên hệ chính
        $contact = Db::one(
            'SELECT full_name, position FROM supplier_contacts WHERE supplier_id = :id ORDER BY is_primary DESC, contact_id LIMIT 1',
            ['id' => $id]
        );
        $s['contact_name'] = $contact['full_name'] ?? null;
        $s['contact_position'] = $contact['position'] ?? null;
        // Điểm trung bình từng tiêu chí
        $avg = Db::one(
            'SELECT AVG(quality_score) AS quality, AVG(delivery_score) AS delivery, AVG(service_score) AS service
               FROM supplier_evaluations WHERE supplier_id = :id',
            ['id' => $id]
        );
        $s['scores'] = $s['rating_count'] > 0 ? [
            'quality'  => round((float) $avg['quality'], 2),
            'delivery' => round((float) $avg['delivery'], 2),
            'service'  => round((float) $avg['service'], 2),
        ] : null;
        api_ok($s);
        break;

    case 'categories':
        // Chỉ các nhóm còn nhà cung cấp đang hợp tác, kèm số nhà cung cấp
        $rows = Db::all(
            "SELECT c.category_id, c.category_name, c.icon AS category_icon, COUNT(s.supplier_id) AS supplier_count
               FROM supplier_categories c
               JOIN suppliers s ON s.category_id = c.category_id AND s.status = 'active'
              GROUP BY c.category_id, c.category_name, c.icon
              ORDER BY c.category_name"
        );
        foreach ($rows as &$r) {
            $r['category_id'] = (int) $r['category_id'];
            $r['supplier_count'] = (int) $r['supplier_count'];
        }
        unset($r);
        api_ok(['items' => $rows]);
        break;

    default:
        throw new ApiException('Hành động không hợp lệ.', 400);
}
