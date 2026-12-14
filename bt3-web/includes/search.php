<?php
/**
 * Câu SQL tìm kiếm, lọc, sắp xếp, phân trang cho 3 danh sách: nhà cung cấp, giao dịch, đánh giá.
 * Là các hàm thường (không có class). Được dùng chung ở 3 nơi để không viết lại bộ lọc nhiều lần:
 *   - trang danh sách (suppliers.php, transactions.php),
 *   - API trả JSON (api/suppliers.php, api/transactions.php, api/evaluations.php),
 *   - xuất Excel/CSV (api/export.php), xuất đúng theo bộ lọc đang chọn.
 * Tìm không phân biệt dấu tiếng Việt nhờ fold_term() (từ khóa) và sql_fold() (cột).
 */

/** Chuỗi có đúng dạng ngày Y-m-d không (dùng để chặn tham số lọc ngày sai). */
function is_ymd($s): bool
{
    return is_string($s) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $s) === 1;
}

// =====================================================================  NHÀ CUNG CẤP

const SUPPLIER_SORTS = [
    'code'   => 's.supplier_code',
    'name'   => 's.supplier_name',
    'rating' => 's.avg_rating',
    'debt'   => 'outstanding',
    'limit'  => 's.credit_limit',
    'newest' => 's.supplier_id',
];

/** Nhà cung cấp + nhóm + công nợ còn lại và công nợ quá hạn (gom từ supply_transactions). */
const SUPPLIER_FROM = 'FROM suppliers s
    JOIN supplier_categories c ON c.category_id = s.category_id
    LEFT JOIN (
        SELECT supplier_id,
               SUM(remaining_amount) AS outstanding,
               SUM(CASE WHEN remaining_amount > 0 AND due_date < CURDATE() THEN remaining_amount ELSE 0 END) AS overdue_amount
          FROM supply_transactions
         GROUP BY supplier_id
    ) d ON d.supplier_id = s.supplier_id';

const SUPPLIER_COLS = 's.supplier_id, s.supplier_code, s.category_id, c.category_name, s.supplier_name, s.tax_code,
    s.email, s.phone, s.address, s.logo_url, s.credit_limit, s.avg_rating, s.status, s.created_at, s.updated_at,
    COALESCE(d.outstanding, 0) AS outstanding, COALESCE(d.overdue_amount, 0) AS overdue_amount';

/** Ép kiểu số cho một dòng nhà cung cấp (để JSON trả số, không phải chuỗi). */
function supplier_cast(array $r): array
{
    $r['supplier_id'] = (int) $r['supplier_id'];
    $r['category_id'] = (int) $r['category_id'];
    $r['credit_limit'] = (float) $r['credit_limit'];
    $r['avg_rating'] = $r['avg_rating'] === null ? null : (float) $r['avg_rating'];
    $r['outstanding'] = (float) $r['outstanding'];
    $r['overdue_amount'] = (float) $r['overdue_amount'];
    return $r;
}

/** Một nhà cung cấp theo mã (đã ép kiểu) kèm số giao dịch, số đánh giá và danh sách người liên hệ; null nếu không có. */
function supplier_find(int $id): ?array
{
    $row = Db::one('SELECT ' . SUPPLIER_COLS . ' ' . SUPPLIER_FROM . ' WHERE s.supplier_id = :id', ['id' => $id]);
    if ($row === null) {
        return null;
    }
    $s = supplier_cast($row);
    $counts = Db::one(
        'SELECT (SELECT COUNT(*) FROM supply_transactions WHERE supplier_id = :a) AS transactions,
                (SELECT COUNT(*) FROM supply_transactions WHERE supplier_id = :b AND remaining_amount > 0) AS open_invoices,
                (SELECT COUNT(*) FROM supplier_evaluations WHERE supplier_id = :c) AS evaluations',
        ['a' => $id, 'b' => $id, 'c' => $id]
    );
    $s['transaction_count'] = (int) $counts['transactions'];
    $s['open_invoice_count'] = (int) $counts['open_invoices'];
    $s['evaluation_count'] = (int) $counts['evaluations'];
    $contacts = Db::all(
        'SELECT contact_id, supplier_id, full_name, position, email, phone, is_primary
           FROM supplier_contacts WHERE supplier_id = :sid ORDER BY is_primary DESC, contact_id',
        ['sid' => $id]
    );
    foreach ($contacts as &$c) {
        $c['contact_id'] = (int) $c['contact_id'];
        $c['supplier_id'] = (int) $c['supplier_id'];
        $c['is_primary'] = (int) $c['is_primary'] === 1;
    }
    unset($c);
    $s['contacts'] = $contacts;
    return $s;
}

/** Điều kiện WHERE cho danh sách nhà cung cấp; tham số được thêm vào $p. */
function supplier_filters(array $f, array &$p): string
{
    $w = ['1 = 1'];
    $q = trim((string) ($f['q'] ?? ''));
    if ($q !== '') {
        $like = '%' . like_escape(fold_term($q)) . '%';
        foreach (['q1', 'q2', 'q3', 'q4', 'q5', 'q6'] as $k) {
            $p[$k] = $like;
        }
        $w[] = '(' . sql_fold('s.supplier_name') . ' LIKE :q1 OR s.supplier_code LIKE :q2 OR s.tax_code LIKE :q3'
            . ' OR s.email LIKE :q4 OR s.phone LIKE :q5 OR ' . sql_fold('s.address') . ' LIKE :q6)';
    }
    if (!empty($f['category_id'])) {
        $p['cat'] = (int) $f['category_id'];
        $w[] = 's.category_id = :cat';
    }
    $status = (string) ($f['status'] ?? '');
    if ($status === 'active' || $status === 'inactive') {
        $p['st'] = $status;
        $w[] = 's.status = :st';
    }
    if (!empty($f['over_limit'])) {
        $w[] = 'COALESCE(d.outstanding, 0) > s.credit_limit';
    }
    if (!empty($f['has_overdue'])) {
        $w[] = 'COALESCE(d.overdue_amount, 0) > 0';
    }
    $rating = (string) ($f['rating'] ?? '');
    if ($rating === 'none') {
        $w[] = 's.avg_rating IS NULL';
    } elseif ($rating === 'low') {
        $w[] = 's.avg_rating < 3';
    } elseif ($rating === 'good') {
        $w[] = 's.avg_rating >= 4';
    }
    return implode(' AND ', $w);
}

/** Danh sách nhà cung cấp có lọc, sắp xếp, phân trang. $per = 0: lấy tất cả (tối đa export.max_rows). */
function supplier_search(array $f, int $per, int $offset): array
{
    $p = [];
    $where = supplier_filters($f, $p);
    $total = (int) Db::val('SELECT COUNT(*) ' . SUPPLIER_FROM . ' WHERE ' . $where, $p);

    $col = SUPPLIER_SORTS[(string) ($f['sort'] ?? '')] ?? SUPPLIER_SORTS['name'];
    $dir = strtolower((string) ($f['dir'] ?? 'asc')) === 'desc' ? 'DESC' : 'ASC';

    $sql = 'SELECT ' . SUPPLIER_COLS . ', pc.full_name AS primary_contact, pc.phone AS primary_phone ' . SUPPLIER_FROM . '
            LEFT JOIN supplier_contacts pc ON pc.contact_id = (
                SELECT MIN(x.contact_id) FROM supplier_contacts x WHERE x.supplier_id = s.supplier_id AND x.is_primary = 1)
            WHERE ' . $where . ' ORDER BY ' . $col . ' ' . $dir . ', s.supplier_id ASC LIMIT :_limit OFFSET :_offset';
    $p['_limit'] = $per > 0 ? $per : (int) config('export.max_rows');
    $p['_offset'] = $per > 0 ? $offset : 0;

    return ['items' => array_map('supplier_cast', Db::all($sql, $p)), 'total' => $total];
}

// =====================================================================  GIAO DỊCH

const TRANSACTION_SORTS = [
    'date'      => 'v.transaction_date',
    'due'       => 'v.due_date',
    'invoice'   => 'v.invoice_number',
    'supplier'  => 'v.supplier_name',
    'total'     => 'v.total_amount',
    'remaining' => 'v.remaining_amount',
    'newest'    => 'v.transaction_id',
];

/** Ép kiểu một dòng giao dịch; ẩn đường dẫn file hóa đơn riêng tư, chỉ báo có file hay không. */
function transaction_cast(array $r): array
{
    $r['transaction_id'] = (int) $r['transaction_id'];
    $r['supplier_id'] = (int) $r['supplier_id'];
    $r['total_amount'] = (float) $r['total_amount'];
    $r['paid_amount'] = (float) $r['paid_amount'];
    $r['remaining_amount'] = (float) $r['remaining_amount'];
    $r['is_overdue'] = (int) $r['is_overdue'] === 1;
    $r['days_overdue'] = (int) $r['days_overdue'];
    $r['has_invoice'] = $r['invoice_file_path'] !== null && $r['invoice_file_path'] !== '';
    unset($r['invoice_file_path']);
    return $r;
}

/** Một giao dịch theo mã (đã ép kiểu), hoặc null. Đọc qua view v_supply_transactions để có is_overdue, days_overdue. */
function transaction_find(int $id): ?array
{
    $row = Db::one(
        'SELECT v.*, u.full_name AS created_by_name
           FROM v_supply_transactions v JOIN users u ON u.user_id = v.created_by
          WHERE v.transaction_id = :id',
        ['id' => $id]
    );
    return $row === null ? null : transaction_cast($row);
}

/** Điều kiện WHERE cho danh sách giao dịch; tham số được thêm vào $p. */
function transaction_filters(array $f, array &$p): string
{
    $w = ['1 = 1'];
    $q = trim((string) ($f['q'] ?? ''));
    if ($q !== '') {
        $like = '%' . like_escape(fold_term($q)) . '%';
        foreach (['q1', 'q2', 'q3', 'q4'] as $k) {
            $p[$k] = $like;
        }
        $w[] = '(v.invoice_number LIKE :q1 OR ' . sql_fold('v.supplier_name') . ' LIKE :q2 OR v.supplier_code LIKE :q3 OR '
            . sql_fold('v.description') . ' LIKE :q4)';
    }
    if (!empty($f['supplier_id'])) {
        $p['sid'] = (int) $f['supplier_id'];
        $w[] = 'v.supplier_id = :sid';
    }
    $status = (string) ($f['status'] ?? '');
    if (in_array($status, ['unpaid', 'partial', 'paid'], true)) {
        $p['ps'] = $status;
        $w[] = 'v.payment_status = :ps';
    } elseif ($status === 'overdue') {
        $w[] = 'v.is_overdue = 1';
    } elseif ($status === 'open') {
        $w[] = 'v.remaining_amount > 0';
    } elseif ($status === 'due_soon') {
        $w[] = 'v.remaining_amount > 0 AND v.due_date BETWEEN CURDATE() AND (CURDATE() + INTERVAL 7 DAY)';
    }
    $ranges = [
        'date_from' => ['df', 'v.transaction_date >= :df'],
        'date_to'   => ['dt', 'v.transaction_date <= :dt'],
        'due_from'  => ['uf', 'v.due_date >= :uf'],
        'due_to'    => ['ut', 'v.due_date <= :ut'],
    ];
    foreach ($ranges as $key => [$param, $cond]) {
        if (is_ymd($f[$key] ?? null)) {
            $p[$param] = $f[$key];
            $w[] = $cond;
        }
    }
    return implode(' AND ', $w);
}

/** Danh sách giao dịch + tổng cộng theo bộ lọc. $per = 0: lấy tất cả (tối đa export.max_rows). */
function transaction_search(array $f, int $per, int $offset): array
{
    $p = [];
    $where = transaction_filters($f, $p);
    $totals = Db::one(
        'SELECT COUNT(*) AS n, COALESCE(SUM(v.total_amount), 0) AS total_amount,
                COALESCE(SUM(v.paid_amount), 0) AS paid_amount, COALESCE(SUM(v.remaining_amount), 0) AS remaining_amount
           FROM v_supply_transactions v WHERE ' . $where,
        $p
    );

    $col = TRANSACTION_SORTS[(string) ($f['sort'] ?? '')] ?? TRANSACTION_SORTS['date'];
    $dir = strtolower((string) ($f['dir'] ?? 'desc')) === 'asc' ? 'ASC' : 'DESC';
    $sql = 'SELECT v.*, u.full_name AS created_by_name
              FROM v_supply_transactions v JOIN users u ON u.user_id = v.created_by
             WHERE ' . $where . ' ORDER BY ' . $col . ' ' . $dir . ', v.transaction_id DESC LIMIT :_limit OFFSET :_offset';
    $p['_limit'] = $per > 0 ? $per : (int) config('export.max_rows');
    $p['_offset'] = $per > 0 ? $offset : 0;

    return [
        'items'  => array_map('transaction_cast', Db::all($sql, $p)),
        'total'  => (int) $totals['n'],
        'totals' => [
            'total_amount'     => (float) $totals['total_amount'],
            'paid_amount'      => (float) $totals['paid_amount'],
            'remaining_amount' => (float) $totals['remaining_amount'],
        ],
    ];
}

// =====================================================================  ĐÁNH GIÁ

const EVALUATION_SORTS = [
    'date'     => 'e.evaluation_date',
    'supplier' => 's.supplier_name',
    'overall'  => 'e.overall_score',
    'newest'   => 'e.evaluation_id',
];

const EVALUATION_FROM = 'FROM supplier_evaluations e
    JOIN suppliers s ON s.supplier_id = e.supplier_id
    JOIN users u ON u.user_id = e.evaluated_by';

const EVALUATION_COLS = 'e.evaluation_id, e.supplier_id, s.supplier_code, s.supplier_name, e.evaluation_date,
    e.quality_score, e.delivery_score, e.service_score, e.overall_score, e.comment,
    e.evaluated_by, u.full_name AS evaluator_name, e.created_at';

/** Ép kiểu số cho một dòng đánh giá. */
function evaluation_cast(array $r): array
{
    foreach (['evaluation_id', 'supplier_id', 'quality_score', 'delivery_score', 'service_score', 'evaluated_by'] as $k) {
        $r[$k] = (int) $r[$k];
    }
    $r['overall_score'] = (float) $r['overall_score'];
    return $r;
}

/** Một đánh giá theo mã (đã ép kiểu), hoặc null. */
function evaluation_find(int $id): ?array
{
    $row = Db::one('SELECT ' . EVALUATION_COLS . ' ' . EVALUATION_FROM . ' WHERE e.evaluation_id = :id', ['id' => $id]);
    return $row === null ? null : evaluation_cast($row);
}

/** Điều kiện WHERE cho danh sách đánh giá; tham số được thêm vào $p. */
function evaluation_filters(array $f, array &$p): string
{
    $w = ['1 = 1'];
    $q = trim((string) ($f['q'] ?? ''));
    if ($q !== '') {
        $like = '%' . like_escape(fold_term($q)) . '%';
        foreach (['q1', 'q2', 'q3'] as $k) {
            $p[$k] = $like;
        }
        $w[] = '(' . sql_fold('s.supplier_name') . ' LIKE :q1 OR s.supplier_code LIKE :q2 OR ' . sql_fold('e.comment') . ' LIKE :q3)';
    }
    if (!empty($f['supplier_id'])) {
        $p['sid'] = (int) $f['supplier_id'];
        $w[] = 'e.supplier_id = :sid';
    }
    if (!empty($f['evaluator_id'])) {
        $p['uid'] = (int) $f['evaluator_id'];
        $w[] = 'e.evaluated_by = :uid';
    }
    if (isset($f['min_score']) && $f['min_score'] !== '' && is_numeric($f['min_score'])) {
        $p['mn'] = (string) (float) $f['min_score'];
        $w[] = 'e.overall_score >= :mn';
    }
    if (isset($f['max_score']) && $f['max_score'] !== '' && is_numeric($f['max_score'])) {
        $p['mx'] = (string) (float) $f['max_score'];
        $w[] = 'e.overall_score <= :mx';
    }
    if (is_ymd($f['date_from'] ?? null)) {
        $p['df'] = $f['date_from'];
        $w[] = 'e.evaluation_date >= :df';
    }
    if (is_ymd($f['date_to'] ?? null)) {
        $p['dt'] = $f['date_to'];
        $w[] = 'e.evaluation_date <= :dt';
    }
    return implode(' AND ', $w);
}

/** Danh sách đánh giá có lọc, sắp xếp, phân trang + điểm trung bình theo bộ lọc. */
function evaluation_search(array $f, int $per, int $offset): array
{
    $p = [];
    $where = evaluation_filters($f, $p);
    $sum = Db::one('SELECT COUNT(*) AS n, AVG(e.overall_score) AS avg_overall ' . EVALUATION_FROM . ' WHERE ' . $where, $p);

    $col = EVALUATION_SORTS[(string) ($f['sort'] ?? '')] ?? EVALUATION_SORTS['date'];
    $dir = strtolower((string) ($f['dir'] ?? 'desc')) === 'asc' ? 'ASC' : 'DESC';
    $sql = 'SELECT ' . EVALUATION_COLS . ' ' . EVALUATION_FROM . ' WHERE ' . $where
        . ' ORDER BY ' . $col . ' ' . $dir . ', e.evaluation_id DESC LIMIT :_limit OFFSET :_offset';
    $p['_limit'] = $per > 0 ? $per : (int) config('export.max_rows');
    $p['_offset'] = $per > 0 ? $offset : 0;

    return [
        'items'   => array_map('evaluation_cast', Db::all($sql, $p)),
        'total'   => (int) $sum['n'],
        'summary' => ['avg_overall' => $sum['avg_overall'] === null ? null : round((float) $sum['avg_overall'], 2)],
    ];
}
