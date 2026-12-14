<?php
/** Dữ liệu dùng chung cho các ô chọn (nhóm, nhà cung cấp, người dùng). GET, cần đăng nhập. */
require __DIR__ . '/_init.php';

require_method('GET');
$user = Auth::requireApi();

$categories = Db::all(
    'SELECT c.category_id, c.category_name, c.description, c.icon, COUNT(s.supplier_id) AS supplier_count
       FROM supplier_categories c
       LEFT JOIN suppliers s ON s.category_id = c.category_id
      GROUP BY c.category_id, c.category_name, c.description, c.icon
      ORDER BY c.category_name'
);
foreach ($categories as &$c) {
    $c['category_id'] = (int) $c['category_id'];
    $c['supplier_count'] = (int) $c['supplier_count'];
}
unset($c);

$suppliers = Db::all('SELECT supplier_id, supplier_code, supplier_name, status FROM suppliers ORDER BY supplier_name');
foreach ($suppliers as &$s) {
    $s['supplier_id'] = (int) $s['supplier_id'];
}
unset($s);

$evaluators = Db::all('SELECT user_id, full_name FROM users ORDER BY full_name');
foreach ($evaluators as &$e) {
    $e['user_id'] = (int) $e['user_id'];
}

api_ok([
    'user'       => $user,
    'categories' => $categories,
    'suppliers'  => $suppliers,
    'evaluators' => $evaluators,
]);
