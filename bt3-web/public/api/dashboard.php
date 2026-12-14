<?php
/**
 * Số liệu cho trang tổng quan (KPI, biểu đồ, danh sách cần chú ý). GET, cần đăng nhập.
 * Mỗi phần bên dưới là một (hoặc vài) câu SQL tổng hợp (SUM, COUNT, GROUP BY) rồi gom vào một JSON duy nhất;
 * dashboard.js nhận JSON này và vẽ KPI, bảng và biểu đồ Chart.js.
 */
require __DIR__ . '/_init.php';

require_method('GET');
Auth::requireApi();

// ---------------------------------------------------------------- Nhà cung cấp vượt hạn mức (dùng cho KPI và danh sách)
$overLimit = Db::all(
    'SELECT s.supplier_id, s.supplier_code, s.supplier_name, s.credit_limit,
            SUM(t.remaining_amount) AS outstanding
       FROM suppliers s JOIN supply_transactions t ON t.supplier_id = s.supplier_id
      GROUP BY s.supplier_id, s.supplier_code, s.supplier_name, s.credit_limit
     HAVING SUM(t.remaining_amount) > s.credit_limit
      ORDER BY (SUM(t.remaining_amount) - s.credit_limit) DESC'
);
foreach ($overLimit as &$r) {
    $r['supplier_id'] = (int) $r['supplier_id'];
    $r['credit_limit'] = (float) $r['credit_limit'];
    $r['outstanding'] = (float) $r['outstanding'];
}
unset($r);

// ---------------------------------------------------------------- KPI
$t = Db::one(
    'SELECT COALESCE(SUM(remaining_amount), 0) AS outstanding,
            COALESCE(SUM(CASE WHEN remaining_amount > 0 THEN 1 ELSE 0 END), 0) AS open_invoices,
            COALESCE(SUM(CASE WHEN remaining_amount > 0 AND due_date < CURDATE() THEN remaining_amount ELSE 0 END), 0) AS overdue_amount,
            COALESCE(SUM(CASE WHEN remaining_amount > 0 AND due_date < CURDATE() THEN 1 ELSE 0 END), 0) AS overdue_count,
            COALESCE(MAX(CASE WHEN remaining_amount > 0 AND due_date < CURDATE() THEN DATEDIFF(CURDATE(), due_date) END), 0) AS max_overdue_days,
            COALESCE(SUM(CASE WHEN remaining_amount > 0 AND due_date BETWEEN CURDATE() AND (CURDATE() + INTERVAL 7 DAY) THEN remaining_amount ELSE 0 END), 0) AS due_soon_amount,
            COALESCE(SUM(CASE WHEN remaining_amount > 0 AND due_date BETWEEN CURDATE() AND (CURDATE() + INTERVAL 7 DAY) THEN 1 ELSE 0 END), 0) AS due_soon_count
       FROM supply_transactions'
);
$s = Db::one(
    'SELECT COUNT(*) AS total,
            COALESCE(SUM(CASE WHEN status = \'active\' THEN 1 ELSE 0 END), 0) AS active,
            AVG(avg_rating) AS avg_rating,
            COALESCE(SUM(CASE WHEN avg_rating IS NOT NULL THEN 1 ELSE 0 END), 0) AS rated,
            COALESCE(SUM(CASE WHEN avg_rating IS NOT NULL AND avg_rating < 3 THEN 1 ELSE 0 END), 0) AS low_rated
       FROM suppliers'
);
$kpis = [
    'outstanding'      => (float) $t['outstanding'],
    'open_invoices'    => (int) $t['open_invoices'],
    'overdue_amount'   => (float) $t['overdue_amount'],
    'overdue_count'    => (int) $t['overdue_count'],
    'max_overdue_days' => (int) $t['max_overdue_days'],
    'due_soon_amount'  => (float) $t['due_soon_amount'],
    'due_soon_count'   => (int) $t['due_soon_count'],
    'suppliers_total'  => (int) $s['total'],
    'suppliers_active' => (int) $s['active'],
    'avg_rating'       => $s['avg_rating'] === null ? null : round((float) $s['avg_rating'], 2),
    'rated_count'      => (int) $s['rated'],
    'low_rated_count'  => (int) $s['low_rated'],
    'over_limit_count' => count($overLimit),
];

// ---------------------------------------------------------------- Biểu đồ bong bóng: mỗi hóa đơn còn nợ là một điểm (âm = đã quá hạn)
$timeline = Db::all(
    'SELECT t.transaction_id, t.invoice_number, t.due_date, t.remaining_amount,
            DATEDIFF(t.due_date, CURDATE()) AS days_to_due,
            s.supplier_id, s.supplier_code, s.supplier_name, c.category_name
       FROM supply_transactions t
       JOIN suppliers s ON s.supplier_id = t.supplier_id
       JOIN supplier_categories c ON c.category_id = s.category_id
      WHERE t.remaining_amount > 0
      ORDER BY t.due_date, t.transaction_id
      LIMIT 500'
);
foreach ($timeline as &$r) {
    $r['transaction_id'] = (int) $r['transaction_id'];
    $r['supplier_id'] = (int) $r['supplier_id'];
    $r['remaining_amount'] = (float) $r['remaining_amount'];
    $r['days_to_due'] = (int) $r['days_to_due'];
}
unset($r);

// ---------------------------------------------------------------- Biểu đồ cột: nợ quá hạn theo nhóm tuổi nợ
$agingLabels = [1 => '1–30 ngày', 2 => '31–60 ngày', 3 => '61–90 ngày', 4 => 'Trên 90 ngày'];
$rows = Db::all(
    'SELECT bucket, COUNT(*) AS n, SUM(remaining_amount) AS amount FROM (
         SELECT remaining_amount,
                CASE WHEN DATEDIFF(CURDATE(), due_date) <= 30 THEN 1
                     WHEN DATEDIFF(CURDATE(), due_date) <= 60 THEN 2
                     WHEN DATEDIFF(CURDATE(), due_date) <= 90 THEN 3
                     ELSE 4 END AS bucket
           FROM supply_transactions
          WHERE remaining_amount > 0 AND due_date < CURDATE()
     ) x GROUP BY bucket'
);
$byBucket = [];
foreach ($rows as $r) {
    $byBucket[(int) $r['bucket']] = $r;
}
$aging = [];
foreach ($agingLabels as $key => $label) {
    $aging[] = [
        'label'  => $label,
        'count'  => isset($byBucket[$key]) ? (int) $byBucket[$key]['n'] : 0,
        'amount' => isset($byBucket[$key]) ? (float) $byBucket[$key]['amount'] : 0.0,
    ];
}

// ---------------------------------------------------------------- Biểu đồ tròn: công nợ còn lại theo nhóm nhà cung cấp
$byCategory = Db::all(
    'SELECT c.category_name, COALESCE(SUM(t.remaining_amount), 0) AS outstanding
       FROM supplier_categories c
       LEFT JOIN suppliers s ON s.category_id = c.category_id
       LEFT JOIN supply_transactions t ON t.supplier_id = s.supplier_id
      GROUP BY c.category_id, c.category_name
     HAVING outstanding > 0
      ORDER BY outstanding DESC'
);
foreach ($byCategory as &$r) {
    $r['outstanding'] = (float) $r['outstanding'];
}
unset($r);

// ---------------------------------------------------------------- Biểu đồ cột: giá trị hóa đơn và số đã trả của 6 tháng gần nhất
$months = 6;
$first = (new DateTimeImmutable('first day of this month'))->modify('-' . ($months - 1) . ' months');
$rows = Db::all(
    'SELECT DATE_FORMAT(transaction_date, \'%Y-%m\') AS ym, SUM(total_amount) AS invoiced, SUM(paid_amount) AS paid
       FROM supply_transactions WHERE transaction_date >= :from GROUP BY ym',
    ['from' => $first->format('Y-m-d')]
);
$byMonth = [];
foreach ($rows as $r) {
    $byMonth[$r['ym']] = $r;
}
$monthly = [];
for ($i = 0; $i < $months; $i++) {
    $m = $first->modify('+' . $i . ' months');       // tháng không có dữ liệu thì để 0
    $key = $m->format('Y-m');
    $monthly[] = [
        'month'    => $key,
        'label'    => 'T' . $m->format('n'),
        'title'    => 'Tháng ' . $m->format('n/Y'),
        'invoiced' => isset($byMonth[$key]) ? (float) $byMonth[$key]['invoiced'] : 0.0,
        'paid'     => isset($byMonth[$key]) ? (float) $byMonth[$key]['paid'] : 0.0,
    ];
}

// ---------------------------------------------------------------- Biểu đồ: số nhà cung cấp theo khoảng điểm trung bình
$bandLabels = [1 => 'Dưới 2 điểm', 2 => '2 đến dưới 3', 3 => '3 đến dưới 4', 4 => '4 đến 5'];
$rows = Db::all(
    'SELECT CASE WHEN avg_rating < 2 THEN 1 WHEN avg_rating < 3 THEN 2 WHEN avg_rating < 4 THEN 3 ELSE 4 END AS band,
            COUNT(*) AS n
       FROM suppliers WHERE avg_rating IS NOT NULL GROUP BY band'
);
$byBand = [];
foreach ($rows as $r) {
    $byBand[(int) $r['band']] = (int) $r['n'];
}
$ratingBands = [];
foreach ($bandLabels as $key => $label) {
    $ratingBands[] = ['label' => $label, 'count' => $byBand[$key] ?? 0];
}
$ratingBands[] = ['label' => 'Chưa đánh giá', 'count' => (int) Db::val('SELECT COUNT(*) FROM suppliers WHERE avg_rating IS NULL')];

// ---------------------------------------------------------------- Top 5 nhà cung cấp nợ nhiều nhất
$topDebt = Db::all(
    'SELECT s.supplier_id, s.supplier_code, s.supplier_name, s.credit_limit,
            SUM(t.remaining_amount) AS outstanding
       FROM suppliers s JOIN supply_transactions t ON t.supplier_id = s.supplier_id
      GROUP BY s.supplier_id, s.supplier_code, s.supplier_name, s.credit_limit
     HAVING outstanding > 0
      ORDER BY outstanding DESC
      LIMIT :_limit',
    ['_limit' => 5]
);
foreach ($topDebt as &$r) {
    $r['supplier_id'] = (int) $r['supplier_id'];
    $r['credit_limit'] = (float) $r['credit_limit'];
    $r['outstanding'] = (float) $r['outstanding'];
}
unset($r);

// ---------------------------------------------------------------- Top 5 hóa đơn quá hạn lâu nhất
$overdueTop = Db::all(
    'SELECT transaction_id, supplier_id, supplier_code, supplier_name, invoice_number, due_date,
            remaining_amount, days_overdue
       FROM v_supply_transactions WHERE is_overdue = 1
      ORDER BY days_overdue DESC, remaining_amount DESC LIMIT :_limit',
    ['_limit' => 5]
);
foreach ($overdueTop as &$r) {
    $r['transaction_id'] = (int) $r['transaction_id'];
    $r['supplier_id'] = (int) $r['supplier_id'];
    $r['remaining_amount'] = (float) $r['remaining_amount'];
    $r['days_overdue'] = (int) $r['days_overdue'];
}
unset($r);

// ---------------------------------------------------------------- 5 đánh giá gần nhất
$recentRatings = Db::all(
    'SELECT e.evaluation_id, e.supplier_id, s.supplier_code, s.supplier_name, e.evaluation_date,
            e.overall_score, e.comment, u.full_name AS evaluator_name
       FROM supplier_evaluations e
       JOIN suppliers s ON s.supplier_id = e.supplier_id
       JOIN users u ON u.user_id = e.evaluated_by
      ORDER BY e.evaluation_date DESC, e.evaluation_id DESC LIMIT :_limit',
    ['_limit' => 5]
);
foreach ($recentRatings as &$r) {
    $r['evaluation_id'] = (int) $r['evaluation_id'];
    $r['supplier_id'] = (int) $r['supplier_id'];
    $r['overall_score'] = (float) $r['overall_score'];
}
unset($r);

api_ok([
    'kpis'           => $kpis,
    'timeline'       => $timeline,
    'aging'          => $aging,
    'by_category'    => $byCategory,
    'monthly'        => $monthly,
    'rating_bands'   => $ratingBands,
    'top_debt'       => $topDebt,
    'over_limit'     => $overLimit,
    'overdue_top'    => $overdueTop,
    'recent_ratings' => $recentRatings,
], ['as_of' => today()]);
