<?php
/**
 * Kiểm thử tích hợp: gọi các API và trang web đang chạy như trình duyệt sẽ làm.
 *
 * Cách chạy (CSDL phải vừa được import lại từ database/supplier_srm.sql để số liệu mẫu còn nguyên):
 *   php tests/api_test.php http://localhost/bt3-web/public
 *
 * Cần extension curl của PHP (XAMPP có sẵn). Thoát với mã 0 nếu mọi kiểm tra đều đạt.
 * File xuất (csv/xlsx) được lưu vào tests/out/ để có thể kiểm tra thêm.
 */

if (PHP_SAPI !== 'cli') {
    exit("Chỉ chạy bằng dòng lệnh.\n");
}
$base = rtrim($argv[1] ?? 'http://127.0.0.1:8080', '/');
$outDir = __DIR__ . '/out';
if (!is_dir($outDir)) {
    mkdir($outDir, 0775, true);
}

// ------------------------------------------------------------------ khung kiểm thử

$GLOBALS['pass'] = 0;
$GLOBALS['fail'] = 0;

function check(string $label, $cond, string $detail = ''): void
{
    if ($cond) {
        $GLOBALS['pass']++;
        echo "  ok    $label\n";
    } else {
        $GLOBALS['fail']++;
        echo "  FAIL  $label" . ($detail !== '' ? "  -> $detail" : '') . "\n";
    }
}

function section(string $name): void
{
    echo "\n== $name\n";
}

function short($v): string
{
    $s = is_string($v) ? $v : json_encode($v, JSON_UNESCAPED_UNICODE);
    return mb_substr((string) $s, 0, 300);
}

final class Client
{
    public string $base;
    public string $csrf = '';
    /** Header thêm vào mọi yêu cầu, ví dụ ['X-Partial: 1'] để mô phỏng tìm kiếm AJAX. */
    public array $extraHeaders = [];
    private string $jar;

    public function __construct(string $base)
    {
        $this->base = $base;
        $this->jar = tempnam(sys_get_temp_dir(), 'srmjar');
    }

    public function __destruct()
    {
        @unlink($this->jar);
    }

    /** @return array{status:int,headers:string,body:string,json:?array} */
    public function request(string $method, string $path, array $query = [], $body = null, bool $asJson = false, bool $follow = false): array
    {
        $url = $this->base . '/' . ltrim($path, '/') . ($query ? '?' . http_build_query($query) : '');
        $ch = curl_init($url);
        $headers = [];
        if ($this->csrf !== '') {
            $headers[] = 'X-CSRF-Token: ' . $this->csrf;
        }
        if ($asJson) {
            $headers[] = 'Content-Type: application/json';
        }
        foreach ($this->extraHeaders as $h) {
            $headers[] = $h;
        }
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HEADER         => true,
            CURLOPT_COOKIEJAR      => $this->jar,
            CURLOPT_COOKIEFILE     => $this->jar,
            CURLOPT_CUSTOMREQUEST  => $method,
            CURLOPT_TIMEOUT        => 60,
            CURLOPT_FOLLOWLOCATION => $follow,
            CURLOPT_HTTPHEADER     => $headers,
        ]);
        if ($body !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $asJson ? json_encode($body) : $body);
        }
        $resp = curl_exec($ch);
        if ($resp === false) {
            throw new RuntimeException('curl: ' . curl_error($ch) . " ($url)");
        }
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $hs = (int) curl_getinfo($ch, CURLINFO_HEADER_SIZE);
        curl_close($ch);
        $raw = substr($resp, $hs);
        $json = json_decode($raw, true);
        return ['status' => $status, 'headers' => substr($resp, 0, $hs), 'body' => $raw, 'json' => is_array($json) ? $json : null];
    }

    public function get(string $path, array $query = []): array
    {
        return $this->request('GET', $path, $query);
    }

    public function post(string $path, array $query, array $data): array
    {
        return $this->request('POST', $path, $query, $data, true);
    }

    public function upload(string $path, array $query, array $fields): array
    {
        return $this->request('POST', $path, $query, $fields, false);
    }

    /** Đăng nhập: lấy CSRF từ trang login.php rồi gọi API. */
    public function login(string $user, string $pass): array
    {
        $page = $this->get('login.php');
        if (preg_match('/<meta name="csrf-token" content="([a-f0-9]+)"/', $page['body'], $m)) {
            $this->csrf = $m[1];
        }
        $res = $this->post('api/auth.php', ['action' => 'login'], ['username' => $user, 'password' => $pass]);
        if (($res['json']['ok'] ?? false) === true) {
            $this->csrf = $res['json']['data']['csrf'];
        }
        return $res;
    }
}

function ok(array $res): bool
{
    return $res['status'] === 200 && ($res['json']['ok'] ?? false) === true;
}

function errField(array $res, string $field): bool
{
    return isset($res['json']['errors'][$field]);
}

function makeUpload(string $content, string $name): array
{
    $path = sys_get_temp_dir() . '/' . $name;
    file_put_contents($path, $content);
    return [$path, new CURLFile($path, null, $name)];
}

/** Khách vãng lai: chưa đăng nhập, lấy CSRF từ một trang công khai. */
function guestClient(string $base): Client
{
    $c = new Client($base);
    $page = $c->get('index.php');
    if (preg_match('/<meta name="csrf-token" content="([a-f0-9]+)"/', $page['body'], $m)) {
        $c->csrf = $m[1];
    }
    return $c;
}

/** Gửi form HTML (POST, multipart) kèm trường ẩn _csrf như trình duyệt làm. */
function formPost(Client $c, string $path, array $fields, array $query = []): array
{
    return $c->request('POST', $path, $query, ['_csrf' => $c->csrf] + $fields, false);
}

/** Địa chỉ trong header Location của một phản hồi chuyển hướng. */
function locationOf(array $res): string
{
    return preg_match('/^Location:\s*(\S+)/mi', $res['headers'], $m) ? $m[1] : '';
}

/** Đếm thẻ có class entity-name trỏ tới supplier.php trong HTML (số nhà cung cấp hiện ở bảng). */
function supplierRows(string $html): int
{
    return preg_match_all('/class="entity-name" href="supplier\.php\?id=\d+"/', $html);
}

// PNG 1x1 và PDF tối thiểu để thử upload
const PNG_1X1 = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==';
const PDF_MIN = "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\ntrailer\n<< /Root 1 0 R >>\n%%EOF\n";

// ================================================================== A. đăng nhập, phiên, CSRF

section('A. Đăng nhập, phiên và CSRF');
$anon = new Client($base);
$r = $anon->get('api/suppliers.php', ['action' => 'list']);
check('API cần đăng nhập: 401 khi chưa đăng nhập', $r['status'] === 401 && ($r['json']['code'] ?? '') === 'unauthenticated', short($r['body']));
$r = $anon->get('api/auth.php', ['action' => 'me']);
check('me khi chưa đăng nhập trả user = null', ok($r) && $r['json']['data']['user'] === null);
$r = $anon->get('dashboard.php');
check('trang quản trị chưa đăng nhập: chuyển hướng 302 về login.php', $r['status'] === 302 && stripos($r['headers'], 'Location: login.php') !== false, "status {$r['status']}");
$r = $anon->get('login.php');
check('trang đăng nhập hiển thị (200) và có meta csrf-token', $r['status'] === 200 && strpos($r['body'], 'name="csrf-token"') !== false);
$r = $anon->post('api/auth.php', ['action' => 'login'], ['username' => 'admin', 'password' => 'Admin@123']);
check('đăng nhập thiếu CSRF bị từ chối (403, code csrf)', $r['status'] === 403 && ($r['json']['code'] ?? '') === 'csrf', short($r['body']));
$anon->login('admin', 'sai-mat-khau');
$r = $anon->post('api/auth.php', ['action' => 'login'], ['username' => 'admin', 'password' => 'sai-mat-khau']);
check('sai mật khẩu: 401 bad_credentials', $r['status'] === 401 && ($r['json']['code'] ?? '') === 'bad_credentials', short($r['body']));
$r = $anon->post('api/auth.php', ['action' => 'login'], ['username' => 'khongtontai', 'password' => 'Admin@123']);
check('tên đăng nhập không tồn tại: cùng thông báo lỗi chung', $r['status'] === 401 && ($r['json']['code'] ?? '') === 'bad_credentials');
$r = $anon->post('api/auth.php', ['action' => 'login'], ['username' => '', 'password' => '']);
check('thiếu tên đăng nhập / mật khẩu: 422 kèm lỗi theo trường', $r['status'] === 422 && errField($r, 'username') && errField($r, 'password'));
$r = $anon->post('api/auth.php', ['action' => 'login'], ['username' => 'nhanvien3', 'password' => 'Staff@123']);
check('tài khoản bị khóa không đăng nhập được (code locked)', $r['status'] === 401 && ($r['json']['code'] ?? '') === 'locked', short($r['body']));

$admin = new Client($base);
$r = $admin->login('admin', 'Admin@123');
check('đăng nhập admin thành công', ok($r) && $r['json']['data']['user']['role'] === 'admin', short($r['body']));
check('cookie phiên có HttpOnly và SameSite', stripos($r['headers'], 'SRMSESSID') !== false && stripos($r['headers'], 'HttpOnly') !== false && stripos($r['headers'], 'SameSite=Lax') !== false);
$r = $admin->get('api/auth.php', ['action' => 'me']);
check('me trả đúng người dùng và CSRF', ok($r) && $r['json']['data']['user']['username'] === 'admin' && strlen($r['json']['data']['csrf']) === 64);

$staff = new Client($base);
$r = $staff->login('nhanvien1', 'Staff@123');
check('đăng nhập staff thành công', ok($r) && $r['json']['data']['user']['role'] === 'staff', short($r['body']));

// ================================================================== B. dashboard (số liệu mẫu còn nguyên)

section('B. Dashboard');
$r = $admin->get('api/dashboard.php');
check('dashboard trả 200', ok($r), short($r['body']));
$d = $r['json']['data'] ?? [];
$k = $d['kpis'] ?? [];
check('tổng công nợ còn lại = 1.358.850.000', abs(($k['outstanding'] ?? 0) - 1358850000) < 1, (string) ($k['outstanding'] ?? 'null'));
check('quá hạn: 10 hóa đơn, 615.300.000, trễ nhất 105 ngày', ($k['overdue_count'] ?? 0) === 10 && abs(($k['overdue_amount'] ?? 0) - 615300000) < 1 && ($k['max_overdue_days'] ?? 0) === 105);
check('nhà cung cấp: 15 tổng, 14 đang hợp tác', ($k['suppliers_total'] ?? 0) === 15 && ($k['suppliers_active'] ?? 0) === 14);
check('đúng 1 nhà cung cấp vượt hạn mức (NCC006)', ($k['over_limit_count'] ?? 0) === 1 && ($d['over_limit'][0]['supplier_code'] ?? '') === 'NCC006');
check('timeline có 22 hóa đơn còn nợ', count($d['timeline'] ?? []) === 22);
check('aging có 4 nhóm, tổng 10 hóa đơn', count($d['aging'] ?? []) === 4 && array_sum(array_column($d['aging'] ?? [], 'count')) === 10);
check('monthly có 6 tháng', count($d['monthly'] ?? []) === 6);
check('rating_bands cộng lại đủ 15 nhà cung cấp', array_sum(array_column($d['rating_bands'] ?? [], 'count')) === 15);
check('top nợ đứng đầu là NCC001 (360.750.000)', ($d['top_debt'][0]['supplier_code'] ?? '') === 'NCC001' && abs(($d['top_debt'][0]['outstanding'] ?? 0) - 360750000) < 1);
check('hóa đơn quá hạn nặng nhất trễ 105 ngày', ($d['overdue_top'][0]['days_overdue'] ?? 0) === 105);

// ================================================================== C. danh sách, lọc, sắp xếp, phân trang

section('C. Danh sách, lọc, sắp xếp, phân trang');
$r = $admin->get('api/suppliers.php', ['action' => 'list']);
check('suppliers: tổng 15, mặc định 10 dòng/trang', ok($r) && $r['json']['data']['total'] === 15 && count($r['json']['data']['items']) === 10);
$r = $admin->get('api/suppliers.php', ['action' => 'list', 'page' => 2]);
check('suppliers: trang 2 còn 5 dòng', count($r['json']['data']['items'] ?? []) === 5);
$r = $admin->get('api/suppliers.php', ['action' => 'list', 'q' => 'dai nam']);
check('tìm kiếm không dấu "dai nam" ra Đại Nam (NCC001)', ($r['json']['data']['total'] ?? 0) >= 1 && ($r['json']['data']['items'][0]['supplier_code'] ?? '') === 'NCC001', short($r['json']['data'] ?? []));
$r = $admin->get('api/suppliers.php', ['action' => 'list', 'q' => '%']);
check('ký tự % trong ô tìm kiếm được xem là chữ thường, không phải ký tự đại diện', ok($r) && $r['json']['data']['total'] === 0, (string) ($r['json']['data']['total'] ?? ''));
$r = $admin->get('api/suppliers.php', ['action' => 'list', 'status' => 'inactive']);
check('lọc ngừng hợp tác: 1 (NCC014)', ($r['json']['data']['total'] ?? 0) === 1 && $r['json']['data']['items'][0]['supplier_code'] === 'NCC014');
$r = $admin->get('api/suppliers.php', ['action' => 'list', 'rating' => 'low']);
check('lọc điểm thấp (dưới 3): 2 nhà cung cấp', ($r['json']['data']['total'] ?? 0) === 2);
$r = $admin->get('api/suppliers.php', ['action' => 'list', 'over_limit' => 1]);
check('lọc vượt hạn mức: 1', ($r['json']['data']['total'] ?? 0) === 1);
$r = $admin->get('api/suppliers.php', ['action' => 'list', 'has_overdue' => 1]);
check('lọc có nợ quá hạn: 10 nhà cung cấp', ($r['json']['data']['total'] ?? 0) === 10);
$r = $admin->get('api/suppliers.php', ['action' => 'list', 'sort' => 'debt', 'dir' => 'desc']);
check('sắp xếp theo công nợ giảm dần: NCC001 đầu tiên', ($r['json']['data']['items'][0]['supplier_code'] ?? '') === 'NCC001' && abs($r['json']['data']['items'][0]['outstanding'] - 360750000) < 1);
$r = $admin->get('api/suppliers.php', ['action' => 'list', 'sort' => 'name; DROP TABLE users', 'dir' => 'x']);
check('tham số sắp xếp lạ bị bỏ qua, không gây lỗi SQL', ok($r) && $r['json']['data']['total'] === 15);
$r = $admin->get('api/suppliers.php', ['action' => 'get', 'id' => 4]);
check('chi tiết NCC004 có 3 người liên hệ, 3 đánh giá, người chính đứng đầu', ok($r) && count($r['json']['data']['contacts']) === 3 && $r['json']['data']['evaluation_count'] === 3 && $r['json']['data']['contacts'][0]['is_primary'] === true);
$r = $admin->get('api/suppliers.php', ['action' => 'get', 'id' => 9999]);
check('chi tiết nhà cung cấp không tồn tại: 404', $r['status'] === 404);
$r = $admin->get('api/suppliers.php', ['action' => 'next_code']);
check('mã gợi ý tiếp theo là NCC016', ok($r) && $r['json']['data']['code'] === 'NCC016');

$r = $admin->get('api/transactions.php', ['action' => 'list', 'per_page' => 100]);
check('transactions: tổng 41 giao dịch', ok($r) && $r['json']['data']['total'] === 41 && count($r['json']['data']['items']) === 41);
foreach (['overdue' => 10, 'paid' => 19, 'partial' => 8, 'unpaid' => 14, 'open' => 22] as $st => $n) {
    $r = $admin->get('api/transactions.php', ['action' => 'list', 'status' => $st]);
    check("transactions: lọc trạng thái $st = $n", ($r['json']['data']['total'] ?? -1) === $n, (string) ($r['json']['data']['total'] ?? ''));
}
$r = $admin->get('api/transactions.php', ['action' => 'list', 'status' => 'open']);
check('transactions: tổng còn lại của các hóa đơn còn nợ = 1.358.850.000', abs(($r['json']['data']['totals']['remaining_amount'] ?? 0) - 1358850000) < 1);
$r = $admin->get('api/transactions.php', ['action' => 'list', 'supplier_id' => 1]);
check('transactions: NCC001 có 4 giao dịch', ($r['json']['data']['total'] ?? 0) === 4);
$r = $admin->get('api/transactions.php', ['action' => 'list', 'q' => 'HD0001154']);
check('transactions: tìm theo số hóa đơn', ($r['json']['data']['total'] ?? 0) === 1 && $r['json']['data']['items'][0]['days_overdue'] === 10 && $r['json']['data']['items'][0]['display_status'] === 'overdue');
$r = $admin->get('api/transactions.php', ['action' => 'list', 'date_from' => '2999-01-01']);
check('transactions: lọc ngày xa trong tương lai không có dòng nào', ($r['json']['data']['total'] ?? -1) === 0);
$r = $admin->get('api/transactions.php', ['action' => 'list', 'date_from' => "x' OR '1'='1"]);
check('transactions: ngày sai định dạng bị bỏ qua an toàn', ok($r) && $r['json']['data']['total'] === 41);
$r = $admin->get('api/transactions.php', ['action' => 'list', 'sort' => 'remaining', 'dir' => 'desc', 'per_page' => 1]);
check('transactions: lớn nhất theo còn lại là hóa đơn 198.750.000 (HD0001203)', ($r['json']['data']['items'][0]['invoice_number'] ?? '') === 'HD0001203' && abs(($r['json']['data']['items'][0]['remaining_amount'] ?? 0) - 198750000) < 1);
check('transactions: không lộ đường dẫn file hóa đơn', !array_key_exists('invoice_file_path', $r['json']['data']['items'][0] ?? []) && array_key_exists('has_invoice', $r['json']['data']['items'][0] ?? []));

$r = $admin->get('api/evaluations.php', ['action' => 'list', 'per_page' => 100]);
check('evaluations: tổng 25 đánh giá', ok($r) && $r['json']['data']['total'] === 25);
$r = $admin->get('api/evaluations.php', ['action' => 'list', 'supplier_id' => 4]);
check('evaluations: NCC004 có 3 đánh giá', ($r['json']['data']['total'] ?? 0) === 3);
$r = $admin->get('api/evaluations.php', ['action' => 'list', 'min_score' => '4.5']);
check('evaluations: điểm từ 4.5 trở lên có 8', ($r['json']['data']['total'] ?? 0) === 8);
$r = $admin->get('api/evaluations.php', ['action' => 'trend', 'supplier_id' => 4]);
check('evaluations: xu hướng điểm NCC004 có 3 mốc theo thời gian', count($r['json']['data']['items'] ?? []) === 3);

$r = $admin->get('api/categories.php', ['action' => 'list']);
check('categories: 8 nhóm, nhóm 1 có 4 nhà cung cấp', ok($r) && count($r['json']['data']['items']) === 8 && array_values(array_filter($r['json']['data']['items'], fn ($c) => $c['category_id'] === 1))[0]['supplier_count'] === 4);
$r = $admin->get('api/meta.php');
check('meta: có nhóm, nhà cung cấp và người đánh giá', ok($r) && count($r['json']['data']['categories']) === 8 && count($r['json']['data']['suppliers']) === 15 && count($r['json']['data']['evaluators']) === 4);

// ================================================================== D. nhóm nhà cung cấp

section('D. Nhóm nhà cung cấp (CRUD)');
$r = $admin->post('api/categories.php', ['action' => 'save'], ['category_name' => '', 'description' => '']);
check('thêm nhóm với tên rỗng: 422 lỗi theo trường', $r['status'] === 422 && errField($r, 'category_name'));
$r = $admin->post('api/categories.php', ['action' => 'save'], ['category_name' => 'Nhóm thử nghiệm', 'description' => 'Dùng cho kiểm thử']);
check('thêm nhóm hợp lệ', ok($r) && $r['json']['data']['category_name'] === 'Nhóm thử nghiệm', short($r['body']));
$catId = (int) ($r['json']['data']['category_id'] ?? 0);
$r = $admin->post('api/categories.php', ['action' => 'save'], ['category_name' => 'nhom thu nghiem']);
check('tên nhóm trùng (không phân biệt hoa thường và dấu): 422', $r['status'] === 422 && errField($r, 'category_name'), short($r['body']));
$r = $admin->post('api/categories.php', ['action' => 'save'], ['category_id' => $catId, 'category_name' => 'Nhóm thử nghiệm 2', 'description' => '']);
check('sửa nhóm', ok($r) && $r['json']['data']['category_name'] === 'Nhóm thử nghiệm 2');
$r = $admin->post('api/categories.php', ['action' => 'delete'], ['category_id' => 1]);
check('xóa nhóm đang có nhà cung cấp: 409 kèm thông báo', $r['status'] === 409 && strpos($r['json']['message'] ?? '', '4 nhà cung cấp') !== false, short($r['body']));
$r = $staff->post('api/categories.php', ['action' => 'delete'], ['category_id' => $catId]);
check('staff không được xóa nhóm: 403', $r['status'] === 403 && ($r['json']['code'] ?? '') === 'forbidden');
$r = $admin->post('api/categories.php', ['action' => 'delete'], ['category_id' => $catId]);
check('admin xóa nhóm chưa dùng', ok($r));
$r = $admin->post('api/categories.php', ['action' => 'delete'], ['category_id' => $catId]);
check('xóa nhóm đã xóa rồi: 404', $r['status'] === 404);
$r = $staff->post('api/categories.php', ['action' => 'save'], ['category_name' => 'Nhóm do staff tạo']);
check('staff được thêm nhóm', ok($r));
$staffCat = (int) ($r['json']['data']['category_id'] ?? 0);
$admin->post('api/categories.php', ['action' => 'delete'], ['category_id' => $staffCat]);

// ================================================================== E. nhà cung cấp

section('E. Nhà cung cấp (CRUD, logo, phân quyền hạn mức)');
$r = $admin->upload('api/suppliers.php', ['action' => 'save'], ['supplier_code' => '', 'category_id' => '1', 'supplier_name' => '', 'tax_code' => 'abc', 'email' => 'khong-phai-email']);
check('thêm nhà cung cấp sai dữ liệu: 422 với lỗi tô đúng ô', $r['status'] === 422 && errField($r, 'supplier_code') && errField($r, 'supplier_name') && errField($r, 'tax_code') && errField($r, 'email'), short($r['body']));
$newSupplier = ['supplier_code' => 'ncc900', 'category_id' => '2', 'supplier_name' => 'Công ty kiểm thử Alpha', 'tax_code' => '0999000111',
    'email' => 'alpha@example.com', 'phone' => '0281234567', 'address' => '1 Đường Thử, TP. Hồ Chí Minh', 'credit_limit' => '100000000', 'status' => 'active'];
$r = $admin->upload('api/suppliers.php', ['action' => 'save'], $newSupplier);
check('admin thêm nhà cung cấp hợp lệ (mã tự viết hoa, có hạn mức)', ok($r) && $r['json']['data']['supplier_code'] === 'NCC900' && $r['json']['data']['credit_limit'] == 100000000, short($r['body']));
$sid = (int) ($r['json']['data']['supplier_id'] ?? 0);
$r = $admin->upload('api/suppliers.php', ['action' => 'save'], ['supplier_code' => 'NCC900'] + $newSupplier + ['tax_code' => '0999000222']);
check('trùng mã nhà cung cấp: 422 lỗi ở ô mã', $r['status'] === 422 && errField($r, 'supplier_code'), short($r['body']));
$r = $admin->upload('api/suppliers.php', ['action' => 'save'], ['supplier_code' => 'NCC901', 'tax_code' => '3700412351'] + $newSupplier);
check('trùng mã số thuế: 422 lỗi ở ô mã số thuế', $r['status'] === 422 && errField($r, 'tax_code'), short($r['body']));
$r = $admin->upload('api/suppliers.php', ['action' => 'save'], ['supplier_code' => 'NCC902', 'tax_code' => '0999000333-001'] + $newSupplier);
check('mã số thuế chi nhánh 10-3 hợp lệ', ok($r), short($r['body']));
$branchId = (int) ($r['json']['data']['supplier_id'] ?? 0);
$admin->post('api/suppliers.php', ['action' => 'delete'], ['supplier_id' => $branchId]);

$r = $admin->upload('api/suppliers.php', ['action' => 'save'], ['supplier_id' => $sid, 'supplier_name' => 'Công ty kiểm thử Alpha (đã đổi tên)', 'credit_limit' => '150000000'] + $newSupplier);
check('admin sửa tên và đổi hạn mức', ok($r) && $r['json']['data']['credit_limit'] == 150000000 && strpos($r['json']['data']['supplier_name'], 'đã đổi tên') !== false, short($r['body']));
$r = $admin->post('api/suppliers.php', ['action' => 'set_status'], ['supplier_id' => $sid, 'status' => 'inactive']);
check('chuyển sang ngừng hợp tác', ok($r) && $r['json']['data']['status'] === 'inactive');
$r = $admin->post('api/suppliers.php', ['action' => 'set_status'], ['supplier_id' => $sid, 'status' => 'khac']);
check('trạng thái không hợp lệ: 422', $r['status'] === 422);
$admin->post('api/suppliers.php', ['action' => 'set_status'], ['supplier_id' => $sid, 'status' => 'active']);

// Logo
[$pngPath, $pngFile] = makeUpload(base64_decode(PNG_1X1), 'logo.png');
$r = $admin->upload('api/suppliers.php', ['action' => 'save'], ['supplier_id' => $sid, 'logo' => $pngFile] + $newSupplier);
$logoUrl = $r['json']['data']['logo_url'] ?? '';
check('tải logo PNG lên', ok($r) && strpos($logoUrl, 'uploads/logos/') === 0 && substr($logoUrl, -4) === '.png', short($r['body']));
$r = $admin->get($logoUrl);
check('logo truy cập được công khai qua đường dẫn tương đối (image/png)', $r['status'] === 200 && stripos($r['headers'], 'image/png') !== false);
[$fakePath, $fakeFile] = makeUpload('<?php echo 1; ?> day khong phai anh', 'fake.png');
$r = $admin->upload('api/suppliers.php', ['action' => 'save'], ['supplier_id' => $sid, 'logo' => $fakeFile] + $newSupplier);
check('file giả mạo đuôi .png bị từ chối (kiểm tra nội dung thật)', $r['status'] === 422 && errField($r, 'logo'), short($r['body']));
[$bigPath, $bigFile] = makeUpload(base64_decode(PNG_1X1) . str_repeat('0', 2 * 1024 * 1024 + 10), 'big.png');
$r = $admin->upload('api/suppliers.php', ['action' => 'save'], ['supplier_id' => $sid, 'logo' => $bigFile] + $newSupplier);
check('logo quá 2 MB bị từ chối', $r['status'] === 422 && errField($r, 'logo'), short($r['body']));
$r = $admin->get('api/suppliers.php', ['action' => 'get', 'id' => $sid]);
check('sau các lần tải lỗi, logo cũ vẫn còn', ($r['json']['data']['logo_url'] ?? '') === $logoUrl);
$r = $admin->upload('api/suppliers.php', ['action' => 'save'], ['supplier_id' => $sid, 'remove_logo' => '1'] + $newSupplier);
check('xóa logo', ok($r) && $r['json']['data']['logo_url'] === null);
$r = $admin->get($logoUrl);
check('file logo đã bị xóa khỏi máy chủ (404)', $r['status'] === 404);

// Phân quyền hạn mức
$r = $staff->upload('api/suppliers.php', ['action' => 'save'], ['supplier_code' => 'NCC910', 'tax_code' => '0999000444', 'credit_limit' => '5000000'] + $newSupplier);
check('staff đặt hạn mức khi thêm: 403', $r['status'] === 403 && errField($r, 'credit_limit'), short($r['body']));
$r = $staff->upload('api/suppliers.php', ['action' => 'save'], ['supplier_code' => 'NCC910', 'tax_code' => '0999000444', 'credit_limit' => ''] + $newSupplier);
check('staff thêm nhà cung cấp không đặt hạn mức: được, hạn mức = 0', ok($r) && $r['json']['data']['credit_limit'] == 0, short($r['body']));
$staffSid = (int) ($r['json']['data']['supplier_id'] ?? 0);
$r = $staff->upload('api/suppliers.php', ['action' => 'save'], ['supplier_id' => $staffSid, 'supplier_code' => 'NCC910', 'tax_code' => '0999000444', 'credit_limit' => '9000000'] + $newSupplier);
check('staff đổi hạn mức: 403', $r['status'] === 403 && errField($r, 'credit_limit'));
$r = $staff->upload('api/suppliers.php', ['action' => 'save'], ['supplier_id' => $staffSid, 'supplier_code' => 'NCC910', 'tax_code' => '0999000444', 'credit_limit' => '0', 'address' => 'Địa chỉ mới'] + $newSupplier);
check('staff sửa thông tin khác (giữ nguyên hạn mức): được', ok($r) && $r['json']['data']['address'] === 'Địa chỉ mới', short($r['body']));
$r = $staff->post('api/suppliers.php', ['action' => 'delete'], ['supplier_id' => $staffSid]);
check('staff xóa nhà cung cấp: 403', $r['status'] === 403);
$r = $admin->post('api/suppliers.php', ['action' => 'delete'], ['supplier_id' => $staffSid]);
check('admin xóa nhà cung cấp chưa có giao dịch', ok($r));

$r = $admin->post('api/suppliers.php', ['action' => 'delete'], ['supplier_id' => 1]);
check('xóa nhà cung cấp đã có giao dịch: 409, gợi ý ngừng hợp tác', $r['status'] === 409 && strpos($r['json']['message'] ?? '', 'Ngừng hợp tác') !== false, short($r['body']));
check('nhà cung cấp 1 vẫn còn nguyên sau khi xóa bị từ chối', ($admin->get('api/suppliers.php', ['action' => 'get', 'id' => 1])['status'] ?? 0) === 200);

// ================================================================== F. người liên hệ

section('F. Người liên hệ');
$r = $admin->post('api/contacts.php', ['action' => 'save'], ['supplier_id' => $sid, 'full_name' => 'Người A']);
check('liên hệ không có email lẫn điện thoại: 422', $r['status'] === 422 && errField($r, 'email') && errField($r, 'phone'));
$r = $admin->post('api/contacts.php', ['action' => 'save'], ['supplier_id' => $sid, 'full_name' => 'Người A', 'position' => 'Giám đốc', 'email' => 'a@example.com']);
check('liên hệ đầu tiên của nhà cung cấp tự thành liên hệ chính', ok($r) && $r['json']['data']['is_primary'] === true, short($r['body']));
$cA = (int) ($r['json']['data']['contact_id'] ?? 0);
$r = $admin->post('api/contacts.php', ['action' => 'save'], ['supplier_id' => $sid, 'full_name' => 'Người B', 'phone' => '0901234567', 'is_primary' => true]);
$cB = (int) ($r['json']['data']['contact_id'] ?? 0);
$list = $admin->get('api/contacts.php', ['action' => 'list', 'supplier_id' => $sid])['json']['data']['items'] ?? [];
check('đặt B làm chính thì A bị bỏ cờ chính (chỉ một người chính)', count($list) === 2 && $list[0]['contact_id'] === $cB && $list[0]['is_primary'] === true && $list[1]['is_primary'] === false);
$r = $admin->post('api/contacts.php', ['action' => 'set_primary'], ['contact_id' => $cA]);
$list = $admin->get('api/contacts.php', ['action' => 'list', 'supplier_id' => $sid])['json']['data']['items'] ?? [];
check('đổi người liên hệ chính sang A', ok($r) && $list[0]['contact_id'] === $cA && array_sum(array_map(fn ($c) => $c['is_primary'] ? 1 : 0, $list)) === 1);
$r = $admin->post('api/contacts.php', ['action' => 'save'], ['contact_id' => $cA, 'supplier_id' => $sid, 'full_name' => 'Người A (sửa)', 'email' => 'a@example.com', 'is_primary' => false]);
$list = $admin->get('api/contacts.php', ['action' => 'list', 'supplier_id' => $sid])['json']['data']['items'] ?? [];
check('bỏ cờ chính của người chính duy nhất thì hệ thống vẫn giữ một người chính', ok($r) && array_sum(array_map(fn ($c) => $c['is_primary'] ? 1 : 0, $list)) === 1);
$r = $staff->post('api/contacts.php', ['action' => 'delete'], ['contact_id' => $cA]);
check('staff xóa người liên hệ: 403', $r['status'] === 403);
$primaryNow = $list[0]['contact_id'];
$r = $admin->post('api/contacts.php', ['action' => 'delete'], ['contact_id' => $primaryNow]);
$list = $admin->get('api/contacts.php', ['action' => 'list', 'supplier_id' => $sid])['json']['data']['items'] ?? [];
check('xóa người chính thì người còn lại được nâng lên làm chính', ok($r) && count($list) === 1 && $list[0]['is_primary'] === true);
$r = $admin->post('api/suppliers.php', ['action' => 'delete'], ['supplier_id' => $sid]);
check('dọn dẹp: xóa nhà cung cấp thử nghiệm (kéo theo người liên hệ còn lại)', ok($r) && ($admin->get('api/suppliers.php', ['action' => 'get', 'id' => $sid])['status'] ?? 0) === 404);

// ================================================================== G. giao dịch và công nợ

section('G. Giao dịch và công nợ');
$today = date('Y-m-d');
$base30 = date('Y-m-d', strtotime('+30 days'));
$tx = ['supplier_id' => 5, 'invoice_number' => 'TEST-001', 'transaction_date' => $today, 'due_date' => $base30, 'description' => 'Giao dịch kiểm thử', 'total_amount' => '5000000', 'paid_amount' => '0'];

$r = $admin->upload('api/transactions.php', ['action' => 'save'], ['due_date' => date('Y-m-d', strtotime('-1 day'))] + $tx);
check('hạn thanh toán sớm hơn ngày hóa đơn: 422', $r['status'] === 422 && errField($r, 'due_date'), short($r['body']));
$r = $admin->upload('api/transactions.php', ['action' => 'save'], ['paid_amount' => '6000000'] + $tx);
check('đã thanh toán lớn hơn tổng tiền: 422', $r['status'] === 422 && errField($r, 'paid_amount'));
$r = $admin->upload('api/transactions.php', ['action' => 'save'], ['total_amount' => '0'] + $tx);
check('tổng tiền bằng 0: 422', $r['status'] === 422 && errField($r, 'total_amount'));
$r = $admin->upload('api/transactions.php', ['action' => 'save'], ['transaction_date' => date('Y-m-d', strtotime('+3 days')), 'due_date' => date('Y-m-d', strtotime('+40 days'))] + $tx);
check('ngày hóa đơn ở tương lai: 422', $r['status'] === 422 && errField($r, 'transaction_date'));
$r = $admin->upload('api/transactions.php', ['action' => 'save'], ['supplier_id' => 14, 'invoice_number' => 'TEST-INACTIVE'] + $tx);
check('nhà cung cấp đã ngừng hợp tác không nhận giao dịch mới: 422', $r['status'] === 422 && errField($r, 'supplier_id'), short($r['body']));
$r = $admin->upload('api/transactions.php', ['action' => 'save'], ['supplier_id' => 9999] + $tx);
check('nhà cung cấp không tồn tại: 422', $r['status'] === 422 && errField($r, 'supplier_id'));
$r = $admin->upload('api/transactions.php', ['action' => 'save'], ['supplier_id' => 1, 'invoice_number' => 'HD0001021'] + $tx);
check('trùng số hóa đơn trong cùng nhà cung cấp: 422', $r['status'] === 422 && errField($r, 'invoice_number'), short($r['body']));

$r = $staff->upload('api/transactions.php', ['action' => 'save'], $tx);
check('thêm giao dịch hợp lệ (staff), trạng thái chưa trả', ok($r) && $r['json']['data']['display_status'] === 'unpaid' && $r['json']['data']['remaining_amount'] == 5000000 && $r['json']['data']['created_by_name'] === 'Lê Thị Thu Hà', short($r['body']));
$tid = (int) ($r['json']['data']['transaction_id'] ?? 0);
check('giao dịch nhỏ trong hạn mức: không có cảnh báo', array_key_exists('warning', $r['json'] ?? []) && $r['json']['warning'] === null);
$r = $admin->upload('api/transactions.php', ['action' => 'save'], ['supplier_id' => 6, 'invoice_number' => 'TEST-OVER', 'total_amount' => '1000000'] + $tx);
check('nhà cung cấp đã vượt hạn mức (NCC006): lưu được nhưng có cảnh báo', ok($r) && is_string($r['json']['warning'] ?? null) && strpos($r['json']['warning'], 'vượt hạn mức') !== false, short($r['body']));
$overId = (int) ($r['json']['data']['transaction_id'] ?? 0);
$admin->post('api/transactions.php', ['action' => 'delete'], ['transaction_id' => $overId]);

$r = $admin->post('api/transactions.php', ['action' => 'pay'], ['transaction_id' => $tid, 'amount' => '6000000']);
check('thanh toán vượt công nợ còn lại: 422', $r['status'] === 422 && errField($r, 'amount'), short($r['body']));
$r = $admin->post('api/transactions.php', ['action' => 'pay'], ['transaction_id' => $tid, 'amount' => '0']);
check('thanh toán số tiền 0: 422', $r['status'] === 422);
$r = $admin->post('api/transactions.php', ['action' => 'pay'], ['transaction_id' => $tid, 'amount' => '2000000']);
check('ghi nhận thanh toán một phần: trả một phần, còn 3.000.000', ok($r) && $r['json']['data']['display_status'] === 'partial' && $r['json']['data']['remaining_amount'] == 3000000, short($r['body']));
$r = $admin->post('api/transactions.php', ['action' => 'pay'], ['transaction_id' => $tid, 'amount' => '3000000']);
check('thanh toán nốt: đã trả, còn 0', ok($r) && $r['json']['data']['display_status'] === 'paid' && $r['json']['data']['remaining_amount'] == 0);
$r = $admin->post('api/transactions.php', ['action' => 'pay'], ['transaction_id' => $tid, 'amount' => '1']);
check('thanh toán thêm khi đã trả đủ: 422', $r['status'] === 422);
$r = $admin->post('api/transactions.php', ['action' => 'pay'], ['transaction_id' => 99999, 'amount' => '1000']);
check('thanh toán giao dịch không tồn tại: 404', $r['status'] === 404);

$r = $admin->upload('api/transactions.php', ['action' => 'save'], ['transaction_id' => $tid, 'description' => 'Đã sửa nội dung', 'paid_amount' => '1000000'] + $tx);
check('sửa giao dịch (đổi nội dung, đặt lại đã trả 1.000.000)', ok($r) && $r['json']['data']['description'] === 'Đã sửa nội dung' && $r['json']['data']['display_status'] === 'partial' && $r['json']['data']['created_by_name'] === 'Lê Thị Thu Hà', short($r['body']));

// Hóa đơn đính kèm
[$pdfPath, $pdfFile] = makeUpload(PDF_MIN, 'hoadon.pdf');
$r = $admin->upload('api/transactions.php', ['action' => 'save'], ['transaction_id' => $tid, 'paid_amount' => '1000000', 'invoice_file' => $pdfFile] + $tx);
check('đính kèm file hóa đơn PDF', ok($r) && $r['json']['data']['has_invoice'] === true, short($r['body']));
$r = $admin->get('api/invoice.php', ['id' => $tid]);
check('tải file hóa đơn: đúng PDF, mở trực tiếp trong trình duyệt', $r['status'] === 200 && stripos($r['headers'], 'application/pdf') !== false && strpos($r['body'], '%PDF-') === 0 && stripos($r['headers'], 'inline') !== false);
$r = $anon->get('api/invoice.php', ['id' => $tid]);
check('chưa đăng nhập không tải được hóa đơn: 401', $r['status'] === 401);
$r = $admin->get('uploads/invoices/x.pdf');
check('thư mục hóa đơn không truy cập thẳng được qua web', $r['status'] === 404);
[$exePath, $exeFile] = makeUpload("MZ\x90\x00 chuong trinh", 'virus.pdf');
$r = $admin->upload('api/transactions.php', ['action' => 'save'], ['transaction_id' => $tid, 'paid_amount' => '1000000', 'invoice_file' => $exeFile] + $tx);
check('file không phải PDF/JPG/PNG bị từ chối dù đổi đuôi .pdf', $r['status'] === 422 && errField($r, 'invoice_file'), short($r['body']));
$r = $admin->upload('api/transactions.php', ['action' => 'save'], ['transaction_id' => $tid, 'paid_amount' => '1000000', 'remove_invoice' => '1'] + $tx);
check('gỡ file hóa đơn', ok($r) && $r['json']['data']['has_invoice'] === false);
$r = $admin->get('api/invoice.php', ['id' => $tid]);
check('sau khi gỡ, tải hóa đơn: 404', $r['status'] === 404);

$r = $staff->post('api/transactions.php', ['action' => 'delete'], ['transaction_id' => $tid]);
check('staff xóa giao dịch: 403', $r['status'] === 403);
$r = $admin->post('api/transactions.php', ['action' => 'delete'], ['transaction_id' => $tid]);
check('admin xóa giao dịch', ok($r));
$r = $admin->get('api/transactions.php', ['action' => 'list']);
check('sau các thao tác thử, số giao dịch trở lại 41', $r['json']['data']['total'] === 41);

// ================================================================== H. đánh giá và điểm trung bình

section('H. Đánh giá và điểm trung bình (trigger)');
$ev = ['supplier_id' => 15, 'evaluation_date' => $today, 'quality_score' => 4, 'delivery_score' => 4, 'service_score' => 4, 'comment' => 'Đánh giá kiểm thử'];
$r = $admin->post('api/evaluations.php', ['action' => 'save'], ['quality_score' => 6] + $ev);
check('điểm 6: 422', $r['status'] === 422 && errField($r, 'quality_score'));
$r = $admin->post('api/evaluations.php', ['action' => 'save'], ['delivery_score' => 0] + $ev);
check('điểm 0: 422', $r['status'] === 422 && errField($r, 'delivery_score'));
$r = $admin->post('api/evaluations.php', ['action' => 'save'], ['evaluation_date' => date('Y-m-d', strtotime('+2 days'))] + $ev);
check('ngày đánh giá ở tương lai: 422', $r['status'] === 422 && errField($r, 'evaluation_date'));
$r = $admin->post('api/evaluations.php', ['action' => 'save'], ['supplier_id' => 9999] + $ev);
check('đánh giá nhà cung cấp không tồn tại: 422', $r['status'] === 422 && errField($r, 'supplier_id'));
$r = $staff->post('api/evaluations.php', ['action' => 'save'], $ev);
check('thêm đánh giá đầu tiên của NCC015: điểm trung bình = 4.00', ok($r) && abs(($r['json']['avg_rating'] ?? 0) - 4.0) < 0.001 && $r['json']['data']['evaluator_name'] === 'Lê Thị Thu Hà' && abs($r['json']['data']['overall_score'] - 4.0) < 0.001, short($r['body']));
$e1 = (int) ($r['json']['data']['evaluation_id'] ?? 0);
$r = $admin->post('api/evaluations.php', ['action' => 'save'], ['quality_score' => 5, 'delivery_score' => 5, 'service_score' => 5] + $ev);
check('thêm đánh giá thứ hai: trung bình 4.50', ok($r) && abs(($r['json']['avg_rating'] ?? 0) - 4.5) < 0.001, short($r['body']));
$e2 = (int) ($r['json']['data']['evaluation_id'] ?? 0);
$r = $admin->post('api/evaluations.php', ['action' => 'save'], ['evaluation_id' => $e1, 'quality_score' => 2, 'delivery_score' => 2, 'service_score' => 2] + $ev);
check('sửa đánh giá thứ nhất xuống 2/2/2: trung bình 3.50, người đánh giá gốc được giữ', ok($r) && abs(($r['json']['avg_rating'] ?? 0) - 3.5) < 0.001 && $r['json']['data']['evaluator_name'] === 'Lê Thị Thu Hà', short($r['body']));
$sup = $admin->get('api/suppliers.php', ['action' => 'get', 'id' => 15])['json']['data'] ?? [];
check('hồ sơ nhà cung cấp phản ánh điểm mới (3.50) và số đánh giá (2)', abs(($sup['avg_rating'] ?? 0) - 3.5) < 0.001 && ($sup['evaluation_count'] ?? 0) === 2);
$r = $staff->post('api/evaluations.php', ['action' => 'delete'], ['evaluation_id' => $e2]);
check('staff xóa đánh giá: 403', $r['status'] === 403);
$r = $admin->post('api/evaluations.php', ['action' => 'delete'], ['evaluation_id' => $e2]);
check('admin xóa đánh giá thứ hai: trung bình về 2.00', ok($r) && abs(($r['json']['avg_rating'] ?? 0) - 2.0) < 0.001);
$r = $admin->post('api/evaluations.php', ['action' => 'delete'], ['evaluation_id' => $e1]);
check('xóa đánh giá cuối cùng: điểm trung bình về NULL', ok($r) && array_key_exists('avg_rating', $r['json']) && $r['json']['avg_rating'] === null);

// ================================================================== I. tài khoản người dùng

section('I. Tài khoản người dùng');
$r = $staff->get('api/users.php', ['action' => 'list']);
check('staff không xem được danh sách tài khoản: 403', $r['status'] === 403);
$r = $admin->get('api/users.php', ['action' => 'list']);
check('admin xem danh sách: 4 tài khoản, có đếm số giao dịch đã nhập', ok($r) && count($r['json']['data']['items']) === 4 && array_sum(array_column($r['json']['data']['items'], 'transaction_count')) === 41);
$r = $admin->post('api/users.php', ['action' => 'create'], ['username' => 'a b', 'full_name' => '', 'role' => 'x', 'password' => '123']);
check('tạo tài khoản sai dữ liệu: 422 nhiều lỗi', $r['status'] === 422 && errField($r, 'username') && errField($r, 'full_name') && errField($r, 'role') && errField($r, 'password'));
$r = $admin->post('api/users.php', ['action' => 'create'], ['username' => 'admin', 'full_name' => 'Trùng', 'role' => 'staff', 'password' => 'Matkhau@123']);
check('tên đăng nhập trùng: 422', $r['status'] === 422 && errField($r, 'username'));
$r = $admin->post('api/users.php', ['action' => 'create'], ['username' => 'tester01', 'full_name' => 'Người thử nghiệm', 'role' => 'staff', 'password' => 'Test@12345']);
check('tạo tài khoản staff mới', ok($r) && $r['json']['data']['role'] === 'staff' && $r['json']['data']['is_active'] === true, short($r['body']));
$uid = (int) ($r['json']['data']['user_id'] ?? 0);

$tester = new Client($base);
$r = $tester->login('tester01', 'Test@12345');
check('tài khoản mới đăng nhập được', ok($r));
$r = $tester->post('api/auth.php', ['action' => 'change_password'], ['current_password' => 'sai', 'new_password' => 'Moi@123456']);
check('đổi mật khẩu với mật khẩu hiện tại sai: 422', $r['status'] === 422 && errField($r, 'current_password'));
$r = $tester->post('api/auth.php', ['action' => 'change_password'], ['current_password' => 'Test@12345', 'new_password' => '123']);
check('mật khẩu mới quá ngắn: 422', $r['status'] === 422 && errField($r, 'new_password'));
$r = $tester->post('api/auth.php', ['action' => 'change_password'], ['current_password' => 'Test@12345', 'new_password' => 'Test@12345']);
check('mật khẩu mới trùng mật khẩu cũ: 422', $r['status'] === 422 && errField($r, 'new_password'));
$r = $tester->post('api/auth.php', ['action' => 'change_password'], ['current_password' => 'Test@12345', 'new_password' => 'Moi@123456']);
check('đổi mật khẩu thành công', ok($r));
$t2 = new Client($base);
check('mật khẩu cũ không còn dùng được, mật khẩu mới dùng được', $t2->login('tester01', 'Test@12345')['status'] === 401 && ok((new Client($base))->login('tester01', 'Moi@123456')));

$r = $admin->post('api/users.php', ['action' => 'reset_password'], ['user_id' => $uid, 'password' => 'Reset@123456']);
check('admin đặt lại mật khẩu', ok($r) && ok((new Client($base))->login('tester01', 'Reset@123456')));
$r = $admin->post('api/users.php', ['action' => 'update'], ['user_id' => $uid, 'full_name' => 'Người thử nghiệm', 'role' => 'staff', 'is_active' => false]);
check('admin khóa tài khoản', ok($r) && $r['json']['data']['is_active'] === false);
$r = $tester->get('api/suppliers.php', ['action' => 'list']);
check('tài khoản bị khóa mất quyền ngay ở request kế tiếp: 401', $r['status'] === 401, "status {$r['status']}");
$r = $admin->post('api/users.php', ['action' => 'update'], ['user_id' => 1, 'full_name' => 'Nguyễn Hoàng Long', 'role' => 'staff', 'is_active' => true]);
check('admin không thể tự hạ quyền mình: 422', $r['status'] === 422, short($r['body']));
$r = $admin->post('api/users.php', ['action' => 'update'], ['user_id' => 1, 'full_name' => 'Nguyễn Hoàng Long', 'role' => 'admin', 'is_active' => false]);
check('admin không thể tự khóa mình: 422', $r['status'] === 422);

// ================================================================== J. xuất CSV / Excel

section('J. Xuất CSV / Excel');
$r = $admin->get('api/export.php', ['type' => 'suppliers', 'format' => 'csv']);
$lines = preg_split('/\r?\n/', trim($r['body']));
check('CSV nhà cung cấp: Content-Type csv, có BOM UTF-8, 1 dòng tiêu đề + 15 dòng dữ liệu', $r['status'] === 200 && stripos($r['headers'], 'text/csv') !== false && strncmp($r['body'], "\xEF\xBB\xBF", 3) === 0 && count($lines) === 16, 'dòng: ' . count($lines));
file_put_contents($outDir . '/suppliers.csv', $r['body']);
check('CSV chứa tiếng Việt đúng chữ', strpos($r['body'], 'Công ty TNHH Thép Xây dựng Đại Nam') !== false && strpos($r['body'], 'Đang hợp tác') !== false);
$r = $admin->get('api/export.php', ['type' => 'suppliers', 'format' => 'csv', 'status' => 'inactive']);
check('CSV tôn trọng bộ lọc: chỉ 1 nhà cung cấp ngừng hợp tác', count(preg_split('/\r?\n/', trim($r['body']))) === 2);
$r = $admin->get('api/export.php', ['type' => 'transactions', 'format' => 'xlsx']);
check('XLSX giao dịch: Content-Type đúng, bắt đầu bằng chữ ký ZIP (PK)', $r['status'] === 200 && stripos($r['headers'], 'spreadsheetml.sheet') !== false && strncmp($r['body'], 'PK', 2) === 0 && strlen($r['body']) > 1000);
file_put_contents($outDir . '/transactions.xlsx', $r['body']);
$r = $admin->get('api/export.php', ['type' => 'evaluations', 'format' => 'xlsx', 'min_score' => '4.5']);
check('XLSX đánh giá (lọc điểm từ 4.5)', $r['status'] === 200 && strncmp($r['body'], 'PK', 2) === 0);
file_put_contents($outDir . '/evaluations.xlsx', $r['body']);
$r = $admin->get('api/export.php', ['type' => 'suppliers', 'format' => 'xlsx']);
file_put_contents($outDir . '/suppliers.xlsx', $r['body']);
$r = $admin->get('api/export.php', ['type' => 'khac', 'format' => 'csv']);
check('loại dữ liệu xuất không hợp lệ: 400', $r['status'] === 400);
$r = $admin->get('api/export.php', ['type' => 'suppliers', 'format' => 'pdf']);
check('định dạng xuất không hợp lệ: 400', $r['status'] === 400);
$r = $anon->get('api/export.php', ['type' => 'suppliers', 'format' => 'csv']);
check('chưa đăng nhập không xuất được: 401', $r['status'] === 401);

// ================================================================== K. các trang giao diện

section('K. Các trang giao diện');
$pages = ['dashboard.php' => 'Tổng quan', 'suppliers.php' => 'Nhà cung cấp', 'supplier.php?id=1' => 'Công ty TNHH Thép Xây dựng Đại Nam',
    'transactions.php' => 'Giao dịch', 'evaluations.php' => 'Đánh giá', 'categories.php' => 'Nhóm nhà cung cấp', 'users.php' => 'Tài khoản'];
foreach ($pages as $path => $needle) {
    $r = $admin->get($path);
    check("admin mở $path: 200 và có \"$needle\"", $r['status'] === 200 && strpos($r['body'], $needle) !== false, "status {$r['status']}");
}
$r = $admin->get('supplier.php?id=9999');
check('supplier.php với id không tồn tại: 404', $r['status'] === 404);
$r = $staff->get('users.php');
check('staff mở trang Tài khoản: 403', $r['status'] === 403);
$r = $staff->get('suppliers.php');
check('trang của staff không có nút xóa hay ô sửa hạn mức dành riêng cho admin (data-role="staff")', $r['status'] === 200 && strpos($r['body'], 'data-role="staff"') !== false);
$r = $admin->get('dashboard.php');
check('trang có header bảo mật (CSP, nosniff)', stripos($r['headers'], 'Content-Security-Policy') !== false && stripos($r['headers'], 'X-Content-Type-Options: nosniff') !== false);
$r = $admin->get('includes/config.php');
check('mã nguồn trong includes/ không truy cập được qua web', $r['status'] === 404);

// ================================================================== L. cổng công khai (danh bạ nhà cung cấp)

section('L. Cổng công khai cho khách vãng lai (danh bạ nhà cung cấp, không đăng nhập)');
$guest = guestClient($base);
$r = $guest->get('index.php');
check('trang chủ công khai mở được không cần đăng nhập (200), có ô tìm kiếm', $r['status'] === 200 && strpos($r['body'], 'Tìm nhà cung cấp') !== false && strpos($r['body'], 'id="fQ"') !== false, "status {$r['status']}");
check('trang công khai có header bảo mật và cho phép lập chỉ mục', stripos($r['headers'], 'Content-Security-Policy') !== false && strpos($r['body'], 'content="noindex"') === false);
check('trang công khai không lộ menu quản trị, chỉ có lối vào đăng nhập', strpos($r['body'], 'suppliers.php') === false && strpos($r['body'], 'transactions.php') === false && strpos($r['body'], 'Đăng nhập quản trị') !== false);
check('admin đã đăng nhập xem trang công khai: có lối "Vào trang quản trị"', strpos($admin->get('index.php')['body'], 'Vào trang quản trị') !== false);
$r = $guest->get('detail.php', ['id' => 1]);
check('khách mở detail.php: 200', $r['status'] === 200 && strpos($r['body'], 'Tất cả nhà cung cấp') !== false);
foreach (['dashboard.php', 'suppliers.php', 'supplier-form.php', 'supplier.php?id=1', 'transactions.php', 'categories.php', 'evaluations.php', 'users.php'] as $path) {
    $r = $guest->get($path);
    check("khách mở trang quản trị $path: chuyển về đăng nhập (302)", $r['status'] === 302 && stripos($r['headers'], 'Location: login.php') !== false, "status {$r['status']}");
}

$r = $guest->get('api/portal.php', ['action' => 'suppliers']);
$list = $r['json']['data'] ?? [];
check('khách xem được danh bạ: 14 nhà cung cấp đang hợp tác (không có NCC014 đã ngừng), 8 thẻ mỗi trang', ok($r) && ($list['total'] ?? 0) === 14 && count($list['items'] ?? []) === 8, short($r['body']));
$keys = array_keys($list['items'][0] ?? []);
sort($keys);
check('mỗi thẻ chỉ có các cột được phép công khai', $keys === ['avg_rating', 'category_icon', 'category_id', 'category_name', 'email', 'logo_url', 'phone', 'rating_count', 'supplier_code', 'supplier_id', 'supplier_name'], implode(',', $keys));
$bodies = $r['body'];
$r2 = $guest->get('api/portal.php', ['action' => 'suppliers', 'q' => 'kim khi']);
check('nhà cung cấp đã ngừng hợp tác (NCC014) không hiện, kể cả khi tìm đúng tên', ok($r2) && $r2['json']['data']['total'] === 0);
$r2 = $guest->get('api/portal.php', ['action' => 'suppliers', 'q' => 'dai nam']);
check('tìm không dấu "dai nam" ra Công ty Thép Xây dựng Đại Nam (id 1)', ok($r2) && $r2['json']['data']['total'] === 1 && $r2['json']['data']['items'][0]['supplier_id'] === 1, short($r2['body']));
$r2 = $guest->get('api/portal.php', ['action' => 'suppliers', 'q' => 'NCC005']);
check('tìm theo mã NCC005: 1 kết quả', ok($r2) && $r2['json']['data']['total'] === 1);
$r2 = $guest->get('api/portal.php', ['action' => 'suppliers', 'q' => 'van tai']);
check('tìm theo tên nhóm không dấu "van tai": 2 nhà cung cấp vận tải', ok($r2) && $r2['json']['data']['total'] === 2);
$r2 = $guest->get('api/portal.php', ['action' => 'suppliers', 'category_id' => 5]);
check('lọc theo nhóm Vận tải và logistics: 2 nhà cung cấp', ok($r2) && $r2['json']['data']['total'] === 2);
$r2 = $guest->get('api/portal.php', ['action' => 'suppliers', 'page' => 2]);
check('phân trang: trang 2 còn 6 nhà cung cấp trên tổng 14', ok($r2) && count($r2['json']['data']['items']) === 6 && $r2['json']['data']['total'] === 14);
$r2 = $guest->get('api/portal.php', ['action' => 'suppliers', 'per_page' => 100]);
check('số thẻ mỗi trang bị giới hạn tối đa 24', ok($r2) && $r2['json']['data']['per_page'] === 24);
$r2 = $guest->get('api/portal.php', ['action' => 'suppliers', 'q' => '%']);
check('ký tự % trong ô tìm kiếm không khớp mọi dòng', ok($r2) && $r2['json']['data']['total'] === 0);
$r2 = $guest->get('api/portal.php', ['action' => 'suppliers', 'sort' => 'rating', 'per_page' => 24]);
$ratings = array_values(array_filter(array_column($r2['json']['data']['items'] ?? [], 'avg_rating'), static fn ($v) => $v !== null));
$sorted = $ratings;
rsort($sorted);
check('sắp xếp theo điểm: điểm giảm dần, nhà cung cấp chưa đánh giá xếp cuối', $ratings === $sorted && count($ratings) === 13 && end($r2['json']['data']['items'])['avg_rating'] === null);

$r3 = $guest->get('api/portal.php', ['action' => 'supplier', 'id' => 1]);
$d = $r3['json']['data'] ?? [];
$bodies .= $r3['body'];
check('chi tiết NCC001: đủ liên hệ, người liên hệ chính, điểm 4,5 từ 2 lượt', ok($r3) && ($d['supplier_name'] ?? '') === 'Công ty TNHH Thép Xây dựng Đại Nam' && !empty($d['address']) && !empty($d['contact_name']) && ($d['avg_rating'] ?? 0) == 4.5 && ($d['rating_count'] ?? 0) === 2, short($r3['body']));
check('điểm từng tiêu chí là trung bình các lần đánh giá (5,00 / 4,50 / 4,00)', ($d['scores'] ?? []) == ['quality' => 5.0, 'delivery' => 4.5, 'service' => 4.0]);
$r3 = $guest->get('api/portal.php', ['action' => 'supplier', 'id' => 15]);
check('nhà cung cấp chưa có đánh giá: không có điểm', ok($r3) && $r3['json']['data']['avg_rating'] === null && $r3['json']['data']['scores'] === null && $r3['json']['data']['rating_count'] === 0);
foreach ([14 => 'nhà cung cấp đã ngừng hợp tác', 9999 => 'mã không tồn tại'] as $id => $label) {
    check("chi tiết $label: 404", $guest->get('api/portal.php', ['action' => 'supplier', 'id' => $id])['status'] === 404);
}
$r3 = $guest->get('api/portal.php', ['action' => 'categories']);
$bodies .= $r3['body'];
$cats = $r3['json']['data']['items'] ?? [];
$ck = array_keys($cats[0] ?? []);
sort($ck);
check('nhóm hàng công khai: chỉ nhóm còn nhà cung cấp đang hợp tác (7 nhóm), tổng 14', ok($r3) && count($cats) === 7 && $ck === ['category_icon', 'category_id', 'category_name', 'supplier_count'] && array_sum(array_column($cats, 'supplier_count')) === 14, short($r3['body']));
$logoBad = [];
foreach ($list['items'] as $it) {
    $lr = $guest->get($it['logo_url'] ?? 'x');
    if ($lr['status'] !== 200 || stripos($lr['headers'], 'image/svg') === false) { $logoBad[] = $it['supplier_code']; }
}
check('mọi thẻ trong danh bạ có logo mặc định truy cập được (SVG)', $logoBad === [], implode(',', $logoBad));
check('mọi thẻ và nhóm công khai có biểu tượng bi-*', count(array_filter($list['items'], fn ($i) => preg_match('/^bi-[a-z-]+$/', $i['category_icon'] ?? ''))) === count($list['items']) && count(array_filter($cats, fn ($c) => preg_match('/^bi-[a-z-]+$/', $c['category_icon'] ?? ''))) === count($cats));
$r = $admin->post('api/categories.php', ['action' => 'save'], ['category_name' => 'Nhóm icon sai', 'icon' => 'bi-khong-co']);
check('biểu tượng ngoài danh sách cho phép bị từ chối (422)', $r['status'] === 422 && errField($r, 'icon'), short($r['body']));
$r = $admin->post('api/categories.php', ['action' => 'save'], ['category_name' => 'Nhóm icon đúng', 'icon' => 'bi-truck']);
check('lưu nhóm với biểu tượng hợp lệ', ok($r) && ($r['json']['data']['category_id'] ?? 0) > 0, short($r['body']));
$iconCat = (int) ($r['json']['data']['category_id'] ?? 0);
check('trang sửa nhóm chọn sẵn biểu tượng đã lưu', strpos($admin->get('category-form.php', ['id' => $iconCat])['body'], 'value="bi-truck" checked') !== false);
$admin->post('api/categories.php', ['action' => 'delete'], ['category_id' => $iconCat]);
$leak = array_filter(['credit_limit', 'outstanding', 'tax_code', 'created_by', 'password', 'remaining_amount', '"status"', 'overdue', 'comment'], static fn ($n) => strpos($bodies, $n) !== false);
check('phản hồi công khai không lộ cột nội bộ (hạn mức, công nợ, mã số thuế, trạng thái, nhận xét...)', $leak === [], implode(',', $leak));

$r = $guest->request('POST', 'api/portal.php', ['action' => 'suppliers'], [], true);
check('POST vào API công khai (chỉ đọc): 405', $r['status'] === 405);
check('hành động không hợp lệ: 400', $guest->get('api/portal.php', ['action' => 'xoa-het'])['status'] === 400);

$closed = ['suppliers.php' => ['action' => 'list'], 'transactions.php' => ['action' => 'list'], 'evaluations.php' => ['action' => 'list'],
    'categories.php' => ['action' => 'list'], 'users.php' => ['action' => 'list'], 'dashboard.php' => [], 'meta.php' => [], 'invoice.php' => ['id' => 1]];
$notClosed = [];
foreach ($closed as $api => $q) {
    if ($guest->get('api/' . $api, $q)['status'] !== 401) {
        $notClosed[] = $api;
    }
}
check('mọi API nghiệp vụ (nhà cung cấp, công nợ, hóa đơn, đánh giá...) vẫn đóng kín: 401 với khách', $notClosed === [], implode(',', $notClosed));
check('khách không xóa được nhà cung cấp qua API: 401', $guest->post('api/suppliers.php', ['action' => 'delete'], ['supplier_id' => 1])['status'] === 401);
$r = formPost($guest, 'supplier-form.php', ['supplier_code' => 'KHACH1', 'supplier_name' => 'Khách thêm trái phép']);
check('khách gửi form thêm nhà cung cấp: bị chuyển về đăng nhập, không lưu gì', $r['status'] === 302 && stripos($r['headers'], 'Location: login.php') !== false && ($admin->get('api/suppliers.php', ['action' => 'list', 'q' => 'KHACH1'])['json']['data']['total'] ?? -1) === 0);

// ================================================================== P. trang form HTML và tìm kiếm AJAX

section('P. Trang dùng form HTML (thêm, sửa) và tìm kiếm AJAX');

// ---- danh sách dựng ở máy chủ, bộ lọc là form GET, AJAX chỉ trả đoạn HTML
$r = $admin->get('suppliers.php');
check('danh sách nhà cung cấp dựng ở máy chủ: có sẵn 10 dòng trong HTML (không cần JavaScript)', $r['status'] === 200 && supplierRows($r['body']) === 10 && strpos($r['body'], 'Công ty CP Bao bì Carton Sao Mai') !== false, 'rows=' . supplierRows($r['body']));
check('bộ lọc là form GET (data-live), có vùng #listArea và nạp interact.js', strpos($r['body'], 'method="get"') !== false && strpos($r['body'], 'data-live') !== false && strpos($r['body'], 'id="listArea"') !== false && strpos($r['body'], 'interact.js') !== false);
check('admin thấy nút xóa (AJAX) ở mỗi dòng', strpos($r['body'], 'data-delete-url="api/suppliers.php?action=delete"') !== false);
check('staff không thấy nút xóa', strpos($staff->get('suppliers.php')['body'], 'data-delete-url') === false);
$r = $admin->get('suppliers.php', ['page' => 2]);
check('phân trang bằng liên kết: trang 2 còn 5 nhà cung cấp', supplierRows($r['body']) === 5);
$r = $admin->get('suppliers.php', ['sort' => 'debt', 'dir' => 'desc']);
preg_match('/class="entity-name" href="supplier\.php\?id=(\d+)"/', $r['body'], $m);
check('sắp xếp theo công nợ giảm dần: NCC001 (nợ nhiều nhất) đứng đầu', ($m[1] ?? '') === '1', (string) ($m[1] ?? ''));

$admin->extraHeaders = ['X-Partial: 1'];
$r = $admin->get('suppliers.php', ['q' => 'dai nam']);
$rt = $admin->get('transactions.php', ['status' => 'overdue']);
$admin->extraHeaders = [];
check('tìm kiếm AJAX "dai nam": chỉ trả đoạn HTML của danh sách (không có menu, không có thẻ html), lọc không dấu đúng', $r['status'] === 200 && stripos($r['body'], '<html') === false && strpos($r['body'], 'sidebar') === false && supplierRows($r['body']) === 1 && strpos($r['body'], 'Thép Xây dựng Đại Nam') !== false);
check('lọc AJAX giao dịch quá hạn: 10 dòng và dòng tổng cộng', stripos($rt['body'], '<html') === false && supplierRows($rt['body']) === 10 && strpos($rt['body'], 'Tổng cộng, 10 giao dịch') !== false);
$guest->extraHeaders = ['X-Partial: 1'];
$r = $guest->get('suppliers.php');
$guest->extraHeaders = [];
check('khách gọi AJAX danh sách nhà cung cấp: bị chuyển về đăng nhập, không lộ dữ liệu', $r['status'] === 302 && strpos($r['body'], 'Carton') === false);
check('trang chi tiết nhà cung cấp: nút Sửa hồ sơ là liên kết tới trang form', strpos($admin->get('supplier.php', ['id' => 1])['body'], 'href="supplier-form.php?id=1"') !== false);

// ---- nhóm: form thêm, sửa, lỗi theo ô, chuyển hướng + thông báo
$r = $admin->get('category-form.php');
check('trang thêm nhóm là form POST có trường ẩn _csrf', $r['status'] === 200 && strpos($r['body'], 'method="post"') !== false && strpos($r['body'], 'name="_csrf"') !== false);
$r = formPost($admin, 'category-form.php', ['category_name' => '', 'description' => '']);
check('form gửi thiếu tên: hiện lại form (200) với lỗi ngay dưới ô', $r['status'] === 200 && strpos($r['body'], 'Tên nhóm không được để trống.') !== false && strpos($r['body'], 'is-invalid') !== false);
$r = formPost($admin, 'category-form.php', ['category_name' => 'Nhóm thử form', 'description' => 'Mô tả thử']);
check('form gửi đúng: chuyển hướng 302 về categories.php (không gửi lại khi F5)', $r['status'] === 302 && locationOf($r) === 'categories.php', locationOf($r));
$r = $admin->get('categories.php');
$again = $admin->get('categories.php');
check('thông báo "Đã thêm nhóm." hiện một lần rồi mất; dòng mới có trong bảng', strpos($r['body'], 'Đã thêm nhóm.') !== false && strpos($r['body'], 'Nhóm thử form') !== false && strpos($again['body'], 'Đã thêm nhóm.') === false);
$catId = 0;
foreach ($admin->get('api/categories.php', ['action' => 'list'])['json']['data']['items'] ?? [] as $c) {
    if ($c['category_name'] === 'Nhóm thử form') {
        $catId = $c['category_id'];
    }
}
$r = formPost($admin, 'category-form.php', ['category_name' => 'Nhóm thử form']);
check('tên nhóm trùng: hiện lại form với lỗi và giữ dữ liệu đã nhập', $r['status'] === 200 && strpos($r['body'], 'Tên nhóm đã tồn tại.') !== false && strpos($r['body'], 'value="Nhóm thử form"') !== false);
$r = formPost($admin, 'category-form.php', ['category_name' => 'Nhóm thử form (sửa)', 'description' => ''], ['id' => $catId]);
check('sửa nhóm bằng form (có ?id=): 302', $r['status'] === 302 && strpos($admin->get('categories.php')['body'], 'Nhóm thử form (sửa)') !== false);
check('trang sửa nhóm điền sẵn dữ liệu cũ', strpos($admin->get('category-form.php', ['id' => $catId])['body'], 'value="Nhóm thử form (sửa)"') !== false);
check('form sửa nhóm không tồn tại: 404', $admin->get('category-form.php', ['id' => 99999])['status'] === 404);
$x = new Client($base);
$x->login('admin', 'Admin@123');
$x->csrf = '';
$r = formPost($x, 'category-form.php', ['category_name' => 'Không có token', '_csrf' => str_repeat('0', 64)]);
check('form gửi sai token CSRF: 403, không lưu gì', $r['status'] === 403 && strpos($admin->get('categories.php')['body'], 'Không có token') === false);
$r = $admin->post('api/categories.php', ['action' => 'delete'], ['category_id' => $catId]);
check('xóa nhóm bằng AJAX (API xóa) và dọn dữ liệu thử', ok($r));

// ---- nhà cung cấp: form, tiền gõ kiểu 1.500.000, quyền hạn mức, logo, đổi trạng thái bằng form
$sf = ['supplier_code' => 'FRM01', 'supplier_name' => 'Công ty Thử Form', 'category_id' => '1', 'tax_code' => '9500000001', 'email' => 'form@example.com',
    'phone' => '0901 111 222', 'address' => '1 Đường Form', 'credit_limit' => '1.500.000', 'status' => 'active'];
$r = formPost($admin, 'supplier-form.php', $sf);
check('thêm nhà cung cấp bằng form: 302 về suppliers.php', $r['status'] === 302 && locationOf($r) === 'suppliers.php', locationOf($r) . ' ' . short($r['body']));
$sid = $admin->get('api/suppliers.php', ['action' => 'list', 'q' => 'FRM01'])['json']['data']['items'][0]['supplier_id'] ?? 0;
$sp = $admin->get('api/suppliers.php', ['action' => 'get', 'id' => $sid])['json']['data'] ?? [];
check('hạn mức gõ "1.500.000" được lưu là 1500000', ($sp['credit_limit'] ?? 0) == 1500000 && ($sp['supplier_name'] ?? '') === 'Công ty Thử Form');
$r = formPost($admin, 'supplier-form.php', ['supplier_code' => 'FRM02'] + $sf);
check('mã số thuế trùng: hiện lại form, báo lỗi đúng ô và giữ tên đã nhập', $r['status'] === 200 && strpos($r['body'], 'Mã số thuế này đã thuộc về một nhà cung cấp khác.') !== false && strpos($r['body'], 'value="Công ty Thử Form"') !== false);
$r = formPost($staff, 'supplier-form.php', ['supplier_code' => 'FRM03', 'tax_code' => '9500000003'] + $sf);
check('staff đặt hạn mức qua form: bị từ chối, báo lỗi ở ô hạn mức', $r['status'] === 200 && strpos($r['body'], 'Chỉ quản trị viên được đặt hạn mức công nợ.') !== false);
check('trang form của staff: ô hạn mức bị khóa', preg_match('/<input[^>]*name="credit_limit"[^>]*disabled/', $staff->get('supplier-form.php')['body']) === 1);
[$pngPath, $pngFile] = makeUpload(base64_decode(PNG_1X1), 'logo-form.png');
$r = formPost($admin, 'supplier-form.php', ['supplier_name' => 'Công ty Thử Form Sửa', 'logo' => $pngFile] + $sf, ['id' => $sid]);
$sp = $admin->get('api/suppliers.php', ['action' => 'get', 'id' => $sid])['json']['data'] ?? [];
check('sửa nhà cung cấp bằng form kèm tải logo: 302 về trang chi tiết, logo được lưu', $r['status'] === 302 && locationOf($r) === 'supplier.php?id=' . $sid && strpos((string) ($sp['logo_url'] ?? ''), 'uploads/logos/') === 0 && ($sp['supplier_name'] ?? '') === 'Công ty Thử Form Sửa');
@unlink($pngPath);
$r = formPost($admin, 'suppliers.php', ['supplier_id' => $sid, 'status' => 'inactive', 'back' => '?q=FRM01']);
check('đổi trạng thái bằng form POST: 302 về đúng danh sách đang lọc, trạng thái đã đổi', $r['status'] === 302 && locationOf($r) === 'suppliers.php?q=FRM01' && ($admin->get('api/suppliers.php', ['action' => 'get', 'id' => $sid])['json']['data']['status'] ?? '') === 'inactive');
$r = formPost($admin, 'suppliers.php', ['supplier_id' => $sid, 'status' => 'active', 'back' => "?x=1\r\nSet-Cookie: a=b"]);
check('địa chỉ quay lại không hợp lệ (có ký tự xuống dòng) bị bỏ qua', $r['status'] === 302 && locationOf($r) === 'suppliers.php' && stripos($r['headers'], 'Set-Cookie: a=b') === false);
$r = $admin->post('api/suppliers.php', ['action' => 'delete'], ['supplier_id' => $sid]);
check('xóa nhà cung cấp thử bằng AJAX', ok($r));

// ---- giao dịch và thanh toán
$yesterday = date('Y-m-d', strtotime('-1 day'));
$tf = ['supplier_id' => '1', 'invoice_number' => 'FRM-HD1', 'transaction_date' => $yesterday, 'due_date' => date('Y-m-d', strtotime('+29 days')),
    'description' => 'Hóa đơn thử bằng form', 'total_amount' => '2.500.000', 'paid_amount' => '500.000'];
$r = formPost($admin, 'transaction-form.php', ['due_date' => date('Y-m-d', strtotime('-3 days')), 'transaction_date' => $yesterday] + $tf);
check('giao dịch có hạn thanh toán sớm hơn ngày hóa đơn: hiện lại form kèm lỗi', $r['status'] === 200 && strpos($r['body'], 'Hạn thanh toán không được sớm hơn ngày hóa đơn.') !== false);
$r = formPost($admin, 'transaction-form.php', $tf);
preg_match_all('/(?:invalid-feedback">|alert-danger py-2" role="alert">)([^<]*)/', $r['body'], $errs);
check('thêm giao dịch bằng form (tiền gõ 2.500.000): 302 về transactions.php', $r['status'] === 302 && locationOf($r) === 'transactions.php', implode(' | ', $errs[1] ?? []));
$tx = $admin->get('api/transactions.php', ['action' => 'list', 'q' => 'FRM-HD1'])['json']['data']['items'][0] ?? [];
$tid = $tx['transaction_id'] ?? 0;
check('giao dịch đã lưu: tổng 2.500.000, đã trả 500.000, còn nợ 2.000.000', ($tx['total_amount'] ?? 0) == 2500000 && ($tx['paid_amount'] ?? 0) == 500000 && ($tx['remaining_amount'] ?? 0) == 2000000);
check('trang sửa giao dịch điền sẵn số hóa đơn và số tiền', ($pg = $admin->get('transaction-form.php', ['id' => $tid])['body']) && strpos($pg, 'value="FRM-HD1"') !== false && strpos($pg, 'value="2.500.000"') !== false);
$r = $admin->get('transaction-pay.php', ['id' => $tid]);
check('trang ghi nhận thanh toán điền sẵn số còn nợ 2.000.000', $r['status'] === 200 && strpos($r['body'], 'value="2.000.000"') !== false);
$r = formPost($admin, 'transaction-pay.php', ['amount' => '9.000.000.000'], ['id' => $tid]);
check('trả vượt số còn nợ: hiện lại form kèm "Công nợ còn lại là ..."', $r['status'] === 200 && strpos($r['body'], 'Công nợ còn lại là') !== false);
$r = formPost($admin, 'transaction-pay.php', ['amount' => '500.000'], ['id' => $tid]);
$tx = $admin->get('api/transactions.php', ['action' => 'get', 'id' => $tid])['json']['data'] ?? [];
check('thanh toán một phần 500.000: 302, đã trả 1.000.000, trạng thái "Trả một phần"', $r['status'] === 302 && ($tx['paid_amount'] ?? 0) == 1000000 && ($tx['display_status'] ?? '') === 'partial');
$r = formPost($admin, 'transaction-pay.php', ['amount' => '1.500.000'], ['id' => $tid]);
$tx = $admin->get('api/transactions.php', ['action' => 'get', 'id' => $tid])['json']['data'] ?? [];
check('trả nốt 1.500.000: hóa đơn "Đã trả", còn nợ 0', $r['status'] === 302 && ($tx['remaining_amount'] ?? -1) == 0 && ($tx['display_status'] ?? '') === 'paid');
check('hóa đơn đã trả đủ: trang thanh toán báo đã đủ và không còn ô nhập', ($pg = $admin->get('transaction-pay.php', ['id' => $tid])['body']) && strpos($pg, 'đã được thanh toán đủ') !== false && strpos($pg, 'name="amount"') === false);
$r = $admin->post('api/transactions.php', ['action' => 'delete'], ['transaction_id' => $tid]);
check('xóa giao dịch thử bằng AJAX', ok($r));

// ---- tài khoản
check('nhân viên mở trang thêm tài khoản: 403', $staff->get('user-form.php')['status'] === 403);
$r = formPost($admin, 'user-form.php', ['do' => 'save', 'username' => 'form.tester', 'full_name' => 'Người Thử Form', 'role' => 'staff', 'password' => '123']);
check('tạo tài khoản với mật khẩu ngắn: hiện lại form kèm lỗi ở ô mật khẩu', $r['status'] === 200 && strpos($r['body'], 'Mật khẩu phải có ít nhất 8 ký tự.') !== false && strpos($r['body'], 'value="form.tester"') !== false);
$r = formPost($admin, 'user-form.php', ['do' => 'save', 'username' => 'form.tester', 'full_name' => 'Người Thử Form', 'role' => 'staff', 'password' => 'Form@1234']);
check('tạo tài khoản bằng form: 302 về users.php', $r['status'] === 302 && locationOf($r) === 'users.php');
$r = formPost($admin, 'user-form.php', ['do' => 'save', 'username' => 'form.tester', 'full_name' => 'Trùng', 'role' => 'staff', 'password' => 'Form@1234']);
check('tên đăng nhập trùng: báo lỗi đúng ô', $r['status'] === 200 && strpos($r['body'], 'Tên đăng nhập đã tồn tại.') !== false);
$uid = 0;
foreach ($admin->get('api/users.php', ['action' => 'list'])['json']['data']['items'] ?? [] as $u) {
    if ($u['username'] === 'form.tester') {
        $uid = $u['user_id'];
    }
}
$r = formPost($admin, 'user-form.php', ['do' => 'save', 'full_name' => 'Người Thử Form Sửa', 'role' => 'staff', 'is_active' => '1'], ['id' => $uid]);
check('sửa tài khoản bằng form: 302', $r['status'] === 302 && strpos($admin->get('users.php')['body'], 'Người Thử Form Sửa') !== false);
$r = formPost($admin, 'users.php', ['user_id' => $uid, 'do' => 'lock']);
$locked = new Client($base);
check('khóa tài khoản bằng form POST: 302, người đó không đăng nhập được', $r['status'] === 302 && ($locked->login('form.tester', 'Form@1234')['json']['code'] ?? '') === 'locked');
$r = formPost($admin, 'user-form.php', ['do' => 'reset', 'password' => '1'], ['id' => $uid]);
check('đặt lại mật khẩu quá ngắn: hiện lại form kèm lỗi', $r['status'] === 200 && strpos($r['body'], 'Mật khẩu phải có ít nhất 8 ký tự.') !== false);
$r = formPost($admin, 'user-form.php', ['do' => 'reset', 'password' => 'Moi@12345'], ['id' => $uid]);
formPost($admin, 'users.php', ['user_id' => $uid, 'do' => 'unlock']);
$again = new Client($base);
check('đặt lại mật khẩu bằng form rồi mở khóa: đăng nhập được bằng mật khẩu mới', $r['status'] === 302 && ok($again->login('form.tester', 'Moi@12345')));
$r = formPost($admin, 'users.php', ['user_id' => 1, 'do' => 'lock']);
check('admin tự khóa chính mình qua form: bị chặn, hiện thông báo lỗi', $r['status'] === 302 && strpos($admin->get('users.php')['body'], 'Bạn không thể tự khóa hoặc hạ quyền chính mình.') !== false);

// ---- đăng nhập bằng form HTML
$lf = new Client($base);
$page = $lf->get('login.php');
preg_match('/<meta name="csrf-token" content="([a-f0-9]+)"/', $page['body'], $m);
$lf->csrf = $m[1] ?? '';
check('trang đăng nhập là form HTML (method post, _csrf)', strpos($page['body'], 'method="post"') !== false && strpos($page['body'], 'name="_csrf"') !== false);
$r = formPost($lf, 'login.php', ['username' => '', 'password' => '']);
check('đăng nhập bỏ trống: hiện lỗi từng ô', $r['status'] === 200 && strpos($r['body'], 'Hãy nhập tên đăng nhập.') !== false && strpos($r['body'], 'Hãy nhập mật khẩu.') !== false);
$r = formPost($lf, 'login.php', ['username' => 'admin', 'password' => 'sai-mat-khau']);
check('đăng nhập sai mật khẩu: hiện lỗi chung và giữ tên đăng nhập, không in lại mật khẩu', $r['status'] === 200 && strpos($r['body'], 'Tên đăng nhập hoặc mật khẩu không đúng.') !== false && strpos($r['body'], 'value="admin"') !== false && strpos($r['body'], 'sai-mat-khau') === false);
$r = formPost($lf, 'login.php', ['username' => 'admin', 'password' => 'Admin@123']);
check('đăng nhập đúng bằng form: 302 về dashboard.php rồi vào được trang quản trị', $r['status'] === 302 && locationOf($r) === 'dashboard.php' && $lf->get('dashboard.php')['status'] === 200);

// ================================================================== O. CSRF, đăng xuất, chống đoán mật khẩu

section('O. CSRF, đăng xuất, chống đoán mật khẩu');
$noCsrf = new Client($base);
$noCsrf->login('admin', 'Admin@123');
$noCsrf->csrf = '';
$r = $noCsrf->post('api/categories.php', ['action' => 'save'], ['category_name' => 'Không có token']);
check('POST thiếu CSRF token: 403 code csrf', $r['status'] === 403 && ($r['json']['code'] ?? '') === 'csrf');
$noCsrf->csrf = str_repeat('0', 64);
$r = $noCsrf->post('api/categories.php', ['action' => 'save'], ['category_name' => 'Token sai']);
check('POST sai CSRF token: 403', $r['status'] === 403);
$r = $admin->request('GET', 'api/categories.php', ['action' => 'save']);
check('GET cho hành động ghi bị chặn: 405', $r['status'] === 405);

$r = $admin->post('api/auth.php', ['action' => 'logout'], []);
check('đăng xuất', ok($r));
$r = $admin->get('api/suppliers.php', ['action' => 'list']);
check('sau đăng xuất API trả 401', $r['status'] === 401);
$r = $admin->get('dashboard.php');
check('sau đăng xuất mở trang quản trị bị chuyển về đăng nhập', $r['status'] === 302);

$brute = new Client($base);
$page = $brute->get('login.php');
preg_match('/<meta name="csrf-token" content="([a-f0-9]+)"/', $page['body'], $m);
$brute->csrf = $m[1] ?? '';
$statuses = [];
for ($i = 0; $i < 5; $i++) {
    $statuses[] = $brute->post('api/auth.php', ['action' => 'login'], ['username' => 'admin', 'password' => 'sai' . $i])['status'];
}
$r = $brute->post('api/auth.php', ['action' => 'login'], ['username' => 'admin', 'password' => 'Admin@123']);
check('nhập sai 5 lần thì bị khóa tạm thời, kể cả nhập đúng ngay sau đó (429)', $statuses === [401, 401, 401, 401, 401] && $r['status'] === 429, implode(',', $statuses) . ' -> ' . $r['status']);

// ================================================================== tổng kết

echo "\n----------------------------------------\n";
echo 'Đạt: ' . $GLOBALS['pass'] . '   Lỗi: ' . $GLOBALS['fail'] . "\n";
exit($GLOBALS['fail'] > 0 ? 1 : 0);
