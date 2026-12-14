# Ôn tập: đường đi của 6 chức năng, từ giao diện đến SQL

Cách đọc mỗi chức năng: **bấm gì → trang PHP (form) hoặc JavaScript (AJAX) → hàm kiểm tra và lưu → hàm SQL → bảng trong MySQL → kết quả trở lại giao diện**. Cuối mỗi phần có câu thầy hay hỏi và cách trả lời ngắn.

Quy ước: `file:dòng` là vị trí trong dự án (đường dẫn từ thư mục gốc `bt3-web`). Số dòng có thể lệch vài dòng nếu bạn sửa file.

Công thức nói chung cho mọi chức năng:

```text
Form HTML :  public/<tên>-form.php  →  (kiểm tra + câu SQL viết thẳng trong chính file)  →  MySQL
             (HTML + nhận POST)         (test_input, biến *Err, INSERT / UPDATE)

AJAX      :  public/<trang>.php  →  public/assets/js/interact.js  →  public/api/<tên>.php  →  (kiểm tra + SQL trong file)  →  MySQL
             (HTML dựng sẵn)         (bắt sự kiện, gọi fetch)         (JSON, hoặc đoạn HTML)
```

---

## 0. Dự án chia hai cách làm: form HTML và AJAX

Phần chính (thêm, sửa, đăng nhập, ghi nhận thanh toán) làm bằng **form HTML**. AJAX chỉ dùng cho 4 việc: **tìm kiếm và lọc**, **xóa**, **đánh giá nhà cung cấp**, **biểu đồ**.

| | Form HTML (cách cổ điển) | AJAX |
|---|---|---|
| Dùng ở | Đăng nhập, thêm/sửa nhóm, nhà cung cấp, giao dịch, tài khoản; ghi nhận thanh toán; đổi trạng thái nhà cung cấp, khóa tài khoản | Tìm kiếm/lọc/sắp xếp/phân trang các danh sách; nút xóa; trang Đánh giá và tab Giao dịch/Đánh giá/Người liên hệ ở trang chi tiết nhà cung cấp; biểu đồ Tổng quan; danh bạ nhà cung cấp ở cổng công khai |
| Trình duyệt gửi | `<form method="post">` gửi cả trang, PHP trả về trang mới hoặc chuyển hướng | `fetch()` gửi ngầm |
| PHP trả về | Cả trang HTML, hoặc `302` chuyển hướng (Post/Redirect/Get) | JSON, hoặc một **đoạn HTML** của danh sách |
| Thông báo sau khi lưu | `flash()` lưu vào `$_SESSION`, trang kế tiếp in ra một lần | Thông báo nhanh (toast) bằng JavaScript |
| Lỗi nhập | Hiện lại form, ô sai tô đỏ, giữ nguyên dữ liệu đã gõ | `422` JSON, JavaScript tô đỏ |

**Không có lớp trung gian:** dự án không chia Model / Controller / Service / Repo. Mỗi trang form và mỗi file `api/*.php` tự chứa phần kiểm tra dữ liệu và câu SQL của nó (kiểu PHP thuần như bài "PHP Form" của w3schools). Duy nhất bộ lọc tìm kiếm của 3 danh sách (nhà cung cấp, giao dịch, đánh giá) nằm chung ở `includes/search.php` vì phải dùng ở 3 nơi: trang danh sách, API JSON và xuất file.

### Các file nền của phần form

| File | Việc |
|---|---|
| `includes/helpers.php` | `test_input()` (làm sạch dữ liệu form), `e()` (mã hóa HTML khi in ra, chống XSS), hàm tìm không dấu |
| `includes/view.php` | Định dạng số, ngày; nhãn trạng thái; `flash()`, `redirect()`; phân trang `pager_html`, sắp xếp `sort_th`; nút xóa `delete_button` |
| `includes/search.php` | Hàm tìm kiếm, lọc, phân trang dùng chung: `supplier_search`, `transaction_search`, `evaluation_search` |
| `public/assets/js/interact.js` | Tìm kiếm trực tiếp, xóa bằng AJAX, hỏi xác nhận, ô tiền |

Mẫu của mọi trang form (ví dụ `public/category-form.php`, viết theo kiểu w3schools):

```php
$name = "";  $nameErr = "";                             // [1] biến cho từng ô + biến lỗi tương ứng
if ($_SERVER["REQUEST_METHOD"] == "POST") {              // [2] bấm Lưu → trình duyệt gửi POST về chính trang này
    csrf_verify();                                       //     kiểm tra trường ẩn _csrf
    $name = test_input($_POST["category_name"] ?? "");   //     lấy dữ liệu, bỏ khoảng trắng thừa
    if ($name == "") { $nameErr = "Tên nhóm không được để trống."; }   //  gán lỗi vào biến
    if ($nameErr == "") {                                // [3] không có lỗi thì ghi MySQL
        Db::exec('INSERT INTO supplier_categories (...) VALUES (:n, ...)', [...]);
        flash('success', 'Đã thêm nhóm.');               //     thông báo cho trang kế tiếp
        redirect('categories.php');                      //     Post/Redirect/Get: F5 không gửi lại form
    }
}
// [4] phần HTML: <input value="<?php echo e($name); ?>">  và  <div class="invalid-feedback"><?php echo e($nameErr); ?></div>
```

---

## 1. Đăng nhập (form HTML)

### Đường đi

```text
login.php  (form method="post", trường ẩn _csrf)
  └─ bấm "Đăng nhập" → trình duyệt gửi POST về login.php
        └─ login.php:12-31
              ├─ csrf_verify()
              ├─ thiếu tên hoặc mật khẩu → ApiException 422 kèm lỗi từng ô
              └─ Auth::login($username, $password)          [includes/Auth.php:89-129]
                    └─ SELECT * FROM users WHERE username = :u
              ├─ đúng  → header('Location: dashboard.php')   chuyển trang
              └─ sai   → gán $formErr rồi vẽ lại form với lỗi chung, giữ tên đăng nhập
```

### Từng bước

| Bước | File:dòng | Việc làm |
|---|---|---|
| Kiểm tra CSRF | `login.php:13` | So `_csrf` trong form với token trong session |
| Kiểm tra rỗng | `login.php:15-25` | Thiếu ô nào báo lỗi ô đó |
| Chặn đoán mật khẩu | `Auth.php:92-95` | Sai 5 lần khóa 60 giây (đếm trong `$_SESSION`) |
| Tìm người dùng | `Auth.php:97` | `SELECT * FROM users WHERE username = :u` |
| Kiểm tra mật khẩu | `Auth.php:98` | `password_verify($password, $hash)` so với mã băm bcrypt |
| Từ chối | `Auth.php:100-110` | Sai tên hoặc sai mật khẩu đều báo **cùng một câu** |
| Thành công | `Auth.php:113-117` | `session_regenerate_id(true)`, `$_SESSION['user_id'] = ...` |
| Chuyển trang | `login.php:28-29` | `Location: dashboard.php` |

Mật khẩu **không bao giờ in lại** trong form (ô `type="password"` không có thuộc tính `value`).

Sau khi đăng nhập: mọi trang quản trị gọi `Auth::requirePage()` (chưa đăng nhập thì chuyển về `login.php`), mọi API gọi `Auth::requireApi()` (trả 401). `Auth::user()` đọc lại người dùng từ DB mỗi lần, nên khóa tài khoản có hiệu lực ngay.

Bảng liên quan: `users` (`username` duy nhất, `password_hash`, `role`, `is_active`).

### Thầy hay hỏi

- **Mật khẩu lưu thế nào?** Chỉ lưu mã băm bcrypt bằng `password_hash()`, kiểm tra bằng `password_verify()`.
- **Vì sao đăng nhập dùng form mà không AJAX?** Đăng nhập là thao tác cả trang (chuyển vào khu quản trị), form HTML là cách tự nhiên nhất và chạy cả khi tắt JavaScript.
- **Chống đoán mật khẩu?** Sai 5 lần khóa 60 giây; thông báo lỗi chung chung để không lộ tên đăng nhập nào tồn tại.

---

## 2. Thêm nhà cung cấp (form HTML, có tải logo)

### Đường đi

```text
suppliers.php  → nút "Thêm nhà cung cấp" là liên kết tới supplier-form.php
supplier-form.php  (form method="post" enctype="multipart/form-data")
  ├─ GET: tính mã gợi ý NCC016 bằng một câu SELECT MAX(...)
  └─ bấm "Lưu" → POST về chính trang này                                   [supplier-form.php:24-34]
        ├─ csrf_verify()
        ├─ test_input() từng ô; preg_replace('/\D+/', '', ...) cho ô tiền: "1.500.000" thành "1500000"
        └─ kiểm tra ngay trong file, mỗi lỗi gán vào một biến $...Err
              ├─ mã, nhóm, tên, mã số thuế, email, điện thoại, địa chỉ
              ├─ quy tắc hạn mức: staff không được đặt > 0
              ├─ logo: Upload::incoming / Upload::store (kiểm tra loại file thật)
              └─ Db::exec('INSERT INTO suppliers (...) VALUES (...)')
        ├─ thành công → flash('Đã thêm nhà cung cấp.') + redirect('suppliers.php')
        └─ sai dữ liệu → vẽ lại form: lỗi dưới ô, dữ liệu giữ nguyên (value="<?php echo e($name); ?>")
```

### Điểm đáng nói

| Điểm | Giải thích |
|---|---|
| `enctype="multipart/form-data"` | Bắt buộc khi form có ô tải file (logo). Không có thì `$_FILES` rỗng |
| Ô hạn mức của staff bị khóa | Ô có `disabled` nên không gửi lên; PHP vẫn kiểm tra lại ngay trong `supplier-form.php` (staff gửi giá trị khác thì báo lỗi ở ô hạn mức) |
| Tiền gõ kiểu `1.500.000` | `preg_replace('/\D+/', '', ...)` bỏ ký tự không phải số trước khi kiểm tra; `interact.js` tự thêm dấu chấm khi gõ |
| Bắt lỗi trùng | khối `catch (PDOException $e)` đổi lỗi 1062 của MySQL thành "Mã số thuế đã tồn tại" đúng ô |
| Chống gửi lại khi F5 | Thành công thì `redirect()` (mẫu Post/Redirect/Get) |

Bảng `suppliers`: `supplier_code` và `tax_code` đều UNIQUE; `category_id` khóa ngoại; `CHECK` mã số thuế đúng định dạng, `credit_limit >= 0`.

### Thầy hay hỏi

- **Vì sao form có `novalidate`?** Để lỗi do máy chủ kiểm tra hiện đồng bộ trên mọi trình duyệt; PHP mới là nơi kiểm tra thật.
- **Staff đặt hạn mức được không?** Không: ô bị khóa ở giao diện và `supplier-form.php` chặn ở máy chủ.
- **Sao lưu xong chuyển trang?** `redirect()` để F5 không gửi lại form (PRG); thông báo "Đã thêm" đi qua session bằng `flash()`.

---

## 3. Ghi nhận thanh toán (form HTML)

### Đường đi

```text
transactions.php  → nút 💵 ở dòng còn nợ là liên kết tới transaction-pay.php?id=...
transaction-pay.php  (form POST; ô "Số tiền" điền sẵn số còn nợ)
  └─ bấm "Ghi nhận thanh toán" → POST                                     [transaction-pay.php:15-27]
        ├─ csrf_verify(); bỏ dấu chấm ở ô tiền
        └─ kiểm tra ngay trong file                    [transaction-pay.php]
              ├─ số tiền > 0
                    ├─ hết nợ rồi → 422 "đã thanh toán đủ"
                    ├─ amount > còn nợ → 422 "Công nợ còn lại là ..."
                    └─ UPDATE supply_transactions SET paid_amount = paid_amount + :amt
                         WHERE transaction_id = :id AND paid_amount + :amt2 <= total_amount
        ├─ thành công → flash success (+ flash warning nếu vượt hạn mức) + redirect('transactions.php')
        └─ sai → vẽ lại form kèm lỗi ở ô số tiền
```

### Điểm đáng nói

| Điểm | Ở đâu | Giải thích |
|---|---|---|
| "Còn nợ" không tính ở PHP | `database/supplier_srm.sql:153-154` | `remaining_amount`, `payment_status` là **cột sinh** của MySQL: `total_amount - paid_amount` |
| "Quá hạn" tính theo ngày | view `v_supply_transactions` | `remaining_amount > 0 AND due_date < CURDATE()` |
| Hai người trả cùng lúc | `transaction-pay.php` (câu `UPDATE ... WHERE paid_amount + :amt2 <= total_amount`) | `UPDATE` tự cộng và có điều kiện; không khớp dòng nào thì trả 409 |
| Cảnh báo vượt hạn mức | câu `SELECT ... SUM(remaining_amount)` sau khi lưu | Chỉ cảnh báo, hiện bằng thông báo màu vàng (`flash('warning', ...)`) |
| Lớp bảo vệ cuối | `supplier_srm.sql:177` | `CHECK (paid_amount <= total_amount)` |

Hóa đơn đã trả đủ thì trang thanh toán chỉ hiện "đã được thanh toán đủ", không có ô nhập.

### Thầy hay hỏi

- **Số "còn lại" lưu ở đâu?** Không lưu tay; là cột sinh `remaining_amount` của MySQL.
- **Hai nhân viên trả cùng lúc?** `UPDATE` có điều kiện nên chỉ một người thành công, người kia nhận lỗi 409.
- **Hệ thống lưu từng lần trả không?** Không, chỉ lưu tổng đã trả; có thể mở rộng bằng bảng `supplier_payments`.

---

## 4. Khách vãng lai tra cứu danh bạ nhà cung cấp (AJAX, không đăng nhập)

### Đường đi

```text
index.php  (HTML tĩnh: ô tìm kiếm #fQ, vùng nút nhóm #chips, vùng thẻ #cards, vùng phân trang #pager)
  └─ portal.js chạy khi mở trang:
        ├─ App.api('api/portal.php', {action:'categories'})                      → vẽ các nút nhóm hàng
        └─ App.api('api/portal.php', {action:'suppliers', q, category_id, page}) → vẽ các thẻ nhà cung cấp
              └─ api/portal.php  (KHÔNG gọi Auth::requireApi, chỉ nhận GET)
                    └─ case 'suppliers': câu SQL viết thẳng trong api/portal.php
                          SELECT <cột công khai> FROM suppliers s JOIN supplier_categories c ...
                          WHERE s.status = 'active' AND (tên/mã/nhóm LIKE ...) AND category_id = ...
        ◄── {"ok":true,"data":{"items":[...],"total":14,"page":1,"per_page":8}}
  └─ gõ vào ô tìm kiếm / bấm nút nhóm / chuyển trang → portal.js đổi state rồi gọi lại API,
     đổi địa chỉ bằng history.replaceState (index.php?q=dai+nam&category_id=5), trang không tải lại

bấm "Xem chi tiết" → detail.php?id=1 → portal-detail.js gọi api/portal.php?action=supplier&id=1
        └─ case 'supplier' trong api/portal.php: thông tin liên hệ + người liên hệ chính + điểm từng tiêu chí
        ◄── 404 nếu không có hoặc nhà cung cấp đã ngừng hợp tác
```

### Điểm đáng nói

| Điểm | Giải thích |
|---|---|
| Khách gọi được mà không đăng nhập | `api/portal.php` không gọi `Auth::requireApi()`. Mọi API khác đều gọi nên khách nhận 401 |
| Không lộ dữ liệu nội bộ | `api/portal.php` liệt kê **tường minh** từng cột được công khai (`PORTAL_COLS`); hạn mức, công nợ, mã số thuế, nhận xét không nằm trong đó |
| Chỉ nhà cung cấp đang hợp tác | Điều kiện `s.status = 'active'` nằm trong mọi truy vấn công khai |
| Tìm không dấu | `fold_term()` và `sql_fold()` đổi `Đ` thành `D` cả ở từ khóa lẫn cột; `like_escape()` chặn ký tự `%`, `_` |
| Chỉ đọc | `require_method('GET')`; gửi POST nhận 405 |
| Kết quả cũ không đè kết quả mới | `AbortController` hủy yêu cầu cũ; số thứ tự `seq` bỏ kết quả về muộn; gõ phím có `debounce` 280 ms |
| Điểm đánh giá | `avg_rating` do **trigger** MySQL cập nhật; điểm từng tiêu chí là `AVG(...)` trên `supplier_evaluations` |

### Thầy hay hỏi

- **Khách làm được gì, không làm được gì?** Chỉ tra cứu danh bạ nhà cung cấp đang hợp tác; mọi chức năng khác cần đăng nhập (API trả 401, trang chuyển về đăng nhập).
- **Làm sao đảm bảo khách không thấy công nợ?** API công khai chọn cột tường minh, và có kiểm thử quét các chuỗi như `credit_limit`, `outstanding`, `tax_code` trong phản hồi.
- **Chứng minh đây là AJAX?** F12, tab Network, lọc Fetch/XHR: gõ vào ô tìm kiếm thì xuất hiện yêu cầu `api/portal.php?action=suppliers&q=...` với phản hồi JSON; địa chỉ đổi nhưng trang không chớp.

---

## 4b. Tìm kiếm, lọc, phân trang bằng AJAX (cách "trả về đoạn HTML")

Đây là phần AJAX chính của các trang danh sách.

### Đường đi

```text
suppliers.php  (PHP dựng sẵn bảng; bộ lọc là form method="get" có data-live)
  └─ người dùng gõ vào ô tìm kiếm → interact.js                       [interact.js:19-76]
        └─ debounce 300 ms → fetch("suppliers.php?q=dai+nam", { headers: { 'X-Partial': '1' } })
              └─ suppliers.php: is_partial() là true → chỉ in phần #listArea (bảng + phân trang)   [view.php: is_partial]
        ◄── một đoạn HTML (không có menu, không có <html>)
  └─ interact.js: area.innerHTML = html; history.replaceState(...)    đổi địa chỉ nhưng không tải lại trang
```

### Điểm đáng nói

- **Một nơi dựng giao diện:** hàm `suppliers_area()` trong `suppliers.php` được dùng cho cả trang đầy đủ lẫn đoạn AJAX, nên không có hai bản HTML phải giữ khớp nhau.
- **Chạy cả khi tắt JavaScript:** bộ lọc là form GET thật có nút "Lọc" (ẩn khi có JS), phân trang và sắp xếp là liên kết thật; JavaScript chỉ làm cho nó mượt.
- **Địa chỉ phản ánh bộ lọc** (`?q=...&sort=debt&page=2`): sao chép gửi cho người khác vẫn đúng.
- **Chống kết quả cũ đè kết quả mới:** `AbortController` hủy yêu cầu cũ; `seq` bỏ kết quả về muộn.
- **Hết phiên đăng nhập:** `fetch` bị chuyển hướng tới `login.php` (`res.redirected`) thì tải lại trang.

### Xóa bằng AJAX

```text
nút 🗑 có data-delete-url, data-delete-body        (view.php: delete_button)
  └─ bấm → App.confirm (hộp thoại) → App.api(url, { method: 'POST', json: body })     [interact.js:78-96]
        └─ api/suppliers.php?action=delete  → Auth::requireApi(true) (chỉ admin), csrf_verify, DELETE FROM suppliers
  └─ xong → toast + tải lại phần #listArea (dòng biến mất, không tải lại trang)
```

### Thầy hay hỏi

- **Chứng minh đây là AJAX?** F12, tab Network, lọc Fetch/XHR: gõ vào ô tìm kiếm thì xuất hiện yêu cầu `suppliers.php?q=...` với header `X-Partial: 1`, phản hồi là đoạn HTML; thanh địa chỉ đổi nhưng trang không chớp.
- **Vì sao trả HTML mà không phải JSON?** Để chỉ dựng giao diện ở một nơi (PHP). JSON vẫn dùng cho xóa, đánh giá và biểu đồ.
- **Trang có chạy khi tắt JavaScript không?** Có: lọc bằng nút "Lọc", phân trang bằng liên kết; chỉ mất tìm kiếm trực tiếp và xóa bằng AJAX.

---

## 5. Xuất Excel / CSV

### Điểm khác biệt quan trọng

**Chức năng này không dùng AJAX và cũng không dùng form.** "Xuất file" là thẻ liên kết `<a href>` thường: trình duyệt đi tới địa chỉ đó, máy chủ trả về **file** (không phải JSON hay HTML) và trình duyệt tự tải xuống.

### Đường đi

```text
suppliers.php  (hàm suppliers_area(): hai liên kết "Excel" và "CSV" nằm trong phần #listArea)
  └─ PHP viết sẵn href theo bộ lọc hiện tại (query_url): api/export.php?type=suppliers&q=...&sort=...&format=xlsx
     (mỗi lần tìm kiếm AJAX, #listArea được dựng lại nên liên kết luôn khớp bộ lọc)
  └─ người dùng bấm → trình duyệt GET địa chỉ đó
        └─ api/export.php                                            [export.php:8-9] chỉ GET, phải đăng nhập
              ├─ chọn định dạng (csv/xlsx), loại dữ liệu (suppliers/transactions/evaluations)
              ├─ supplier_search($_GET, 0, 0)         ← cùng hàm (includes/search.php) với danh sách, per_page = 0 nghĩa là lấy HẾT
              ├─ khai báo cột: tiêu đề, kiểu (text/money/date...), độ rộng      [export.php:26-40]
              └─ Export::send($format, ...)                                      [includes/Export.php:9-38]
                    ├─ xlsx → Xlsx::build()  tự tạo file .xlsx (một file ZIP chứa XML)
                    │         header Content-Type: ...spreadsheetml.sheet
                    │         header Content-Disposition: attachment; filename="nha-cung-cap_20261102-0930.xlsx"
                    └─ csv  → fputcsv, ghi thêm BOM UTF-8 (\xEF\xBB\xBF) để Excel đọc đúng tiếng Việt
  └─ trình duyệt thấy "attachment" nên lưu file xuống máy
```

### Điểm đáng nói

| Điểm | Giải thích |
|---|---|
| Xuất đúng cái đang lọc | `suppliers_area()` gắn các bộ lọc vào địa chỉ, và `export.php` dùng đúng hàm `search` của danh sách |
| Không giới hạn trang | `per = 0` bỏ phân trang, nhưng tối đa `export.max_rows` (20.000 dòng, trong `config.php`) |
| Cần đăng nhập | `Auth::requireApi()` ở `export.php:9`; khách không xuất được |
| Tự viết `.xlsx` | `includes/Xlsx.php` không dùng thư viện: dựng các file XML rồi nén ZIP bằng PHP thuần |
| Chống CSV injection | `Export.php:50-52`: ô bắt đầu bằng `= + - @` được thêm dấu `'` để Excel không hiểu là công thức |
| Số tiền, ngày | Kiểu cột `money`, `date` giúp Excel nhận là số, ngày thật |

### Thầy hay hỏi

- **Có dùng thư viện xuất Excel không?** Không. `.xlsx` thực chất là file ZIP chứa XML; `Xlsx.php` tự dựng.
- **Vì sao không dùng AJAX hay form cho xuất file?** Vì kết quả là file tải xuống, không phải dữ liệu để đổi giao diện; một liên kết thường là đủ và đơn giản nhất.
- **File CSV mở bằng Excel có lỗi font tiếng Việt không?** Không, vì có BOM UTF-8 ở đầu file.

---

## 6. Vẽ các biểu đồ ở trang Tổng quan

### Đường đi

```text
dashboard.php  (khung HTML: thẻ <canvas id="timelineChart">, "agingChart", "categoryChart", "monthlyChart", "ratingChart")
  └─ render_footer([..., 'assets/js/dashboard.js'], true)   ← tham số true: nạp thêm thư viện Chart.js từ CDN   [includes/layout.php]
  └─ dashboard.js:312  load()  chạy ngay khi mở trang; nút "Làm mới" (dòng 311) gọi lại load()
        └─ App.api('api/dashboard.php')                                       [dashboard.js:284]
              └─ api/dashboard.php   requireApi() rồi chạy lần lượt các câu SQL tổng hợp
                    └─ mỗi biểu đồ một khối SQL, gom thành một mảng JSON   [api/dashboard.php]
        ◄── JSON {kpis, timeline, aging, by_category, monthly, rating_bands, top_debt, overdue_top, over_limit, recent_ratings}
  └─ dashboard.js:286-301  chia dữ liệu cho từng khối vẽ:
        renderKpis(d.kpis)  renderTopDebt  renderOverdue  renderOverLimit  renderRecent     ← chỉ dựng HTML
        chartDefaults()  → nếu Chart.js đã tải:
             renderTimeline(d.timeline)    renderAging(d.aging)    renderCategory(d.by_category)
             renderMonthly(d.monthly)      renderRating(d.rating_bands)                      ← vẽ bằng Chart.js
```

Chỉ có **một** lần gọi AJAX cho cả trang. Dữ liệu về một lượt, rồi mỗi hàm `render...` lấy đúng phần của mình.

### Từng bước chung của mọi biểu đồ

| Bước | File:dòng | Việc làm |
|---|---|---|
| Có thẻ để vẽ | `public/dashboard.php` | Mỗi biểu đồ là một `<canvas id="...">` nằm trong `div.chart-box` |
| Nạp thư viện | `includes/layout.php` (`render_footer(..., true)`) | Chèn `<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.7/...">` trước `dashboard.js` |
| Cài đặt chung | `dashboard.js:8-15` `chartDefaults()` | Đặt font giống font của trang (IBM Plex Sans), cỡ chữ 12, màu chữ và màu đường kẻ. Trả `false` nếu `window.Chart` chưa có (mất mạng) |
| Lấy dữ liệu | `dashboard.js:280-309` `load()` | Gọi `api/dashboard.php`, rồi gọi các hàm `render...` |
| Vẽ | `dashboard.js:17-20` `mount(id, config)` | Nếu đã có biểu đồ cũ cùng `id` thì `destroy()` rồi `new Chart(canvas, config)`. Nhờ vậy bấm "Làm mới" không vẽ chồng lên nhau |
| Phòng khi Chart.js không tải được | `dashboard.js:298-301` | Thay mỗi `.chart-box` bằng dòng "Không tải được thư viện biểu đồ. Hãy kiểm tra kết nối mạng" |

`config` của Chart.js luôn có ba phần: `type` (loại biểu đồ: `bubble`, `bar`), `data` (nhãn và số liệu), `options` (trục, màu, tooltip, sự kiện).

### Dữ liệu cho từng biểu đồ đến từ đâu

| Biểu đồ | Hàm PHP và SQL | Hàm JS vẽ | Loại |
|---|---|---|---|
| **Dòng thời gian công nợ** | khối "Biểu đồ bong bóng" trong `api/dashboard.php`: mỗi hóa đơn còn nợ một dòng, kèm `DATEDIFF(due_date, CURDATE()) AS days_to_due` | `renderTimeline` (dòng 74) | `bubble` |
| **Tuổi nợ quá hạn** | `aging` (dòng 83): `CASE WHEN DATEDIFF(...) <= 30 THEN 1 ... END` rồi `GROUP BY` | `renderAging` (dòng 166) | `bar` dọc |
| **Công nợ theo nhóm** | `byCategory` (dòng 113): `LEFT JOIN` ba bảng, `GROUP BY` nhóm, `HAVING outstanding > 0` | `renderCategory` (dòng 184) | `bar` ngang (`indexAxis: 'y'`) |
| **Hóa đơn theo tháng** | `monthly` (dòng 131): `GROUP BY` tháng; vòng lặp PHP (dòng 144) điền tháng thiếu bằng 0 | `renderMonthly` (dòng 201) | `bar` hai cột (tổng tiền, đã trả) |
| **Phân bố điểm đánh giá** | `ratingBands` (dòng 159): `CASE WHEN avg_rating < 2 THEN 1 ...` rồi `GROUP BY` | `renderRating` (dòng 219) | `bar` dọc |

(Mỗi khối SQL nằm trong `public/api/dashboard.php`, theo từng tiêu đề chú thích; số dòng JS thuộc `public/assets/js/dashboard.js`.)

### Giải phẫu một biểu đồ cột: "Tuổi nợ quá hạn" (`renderAging`)

```js
mount('agingChart', {
  type: 'bar',
  data: {
    labels: rows.map((r) => wrap(r.label, 7)),          // nhãn trục X: "1–30 ngày", "31–60 ngày"... (bẻ dòng nếu dài)
    datasets: [{ label: 'Còn nợ',
                 data: rows.map((r) => r.amount),        // chiều cao mỗi cột = số tiền còn nợ
                 backgroundColor: ['#d9a441', '#d6803a', '#cc5a35', COLOR.red] }],   // 4 cột 4 màu, càng cũ càng đỏ
  },
  options: {
    scales: { x: {...}, y: moneyAxis },                  // trục Y dùng chung moneyAxis: nhãn rút gọn "1,36 tỷ"
    plugins: { legend: { display: false },               // ẩn chú giải vì chỉ có một chuỗi
               tooltip: { callbacks: { label: (c) => [App.money(c.parsed.y), rows[c.dataIndex].count + ' hóa đơn'] } } },   // rê chuột: số tiền và số hóa đơn
  },
});
```

Cách đọc: `labels` là các nhãn, `datasets[].data` là các giá trị tương ứng theo thứ tự; Chart.js ghép hai mảng này lại. Các biểu đồ cột khác chỉ khác ở dữ liệu, màu và loại trục.

### Biểu đồ bong bóng (hay nhất để trình bày): cách biến hóa đơn thành bóng

`renderTimeline` (dòng 74-162) làm 5 việc:

1. **Chia hàng**: cộng nợ theo nhóm (`totals`), sắp từ nhiều nợ đến ít (`lanes`), mỗi nhóm một hàng (`laneOf`) (dòng 80-84).
2. **Tính vị trí và cỡ bóng** (dòng 86): `x = days_to_due` (số ngày tới hạn), `y = số thứ tự hàng`, `r = 5 + 15·√(còn nợ / nợ lớn nhất)`. Lấy căn bậc hai để **diện tích** bóng tỉ lệ với số tiền (bán kính tỉ lệ thì bóng nhìn lớn hơn thực tế).
3. **Chia ba màu** (dòng 88-92): ba `dataset` theo `days_to_due`: nhỏ hơn 0 là đỏ (quá hạn), từ 0 đến 7 là hổ phách, trên 7 là xanh.
4. **Vạch "Hôm nay"** (dòng 98-118): Chart.js không có sẵn nên mình viết một **plugin** `todayLine`. Trước khi vẽ bóng nó dùng `ctx` (canvas 2D) để tô nền hồng bên trái `x = 0`, kẻ vạch đỏ và viết chữ "Hôm nay".
5. **Tương tác**:
   - `onClick` (dòng 129-133): bấm bóng thì chuyển sang `transactions.php?q=<số hóa đơn>`.
   - `onHover` (dòng 134): chuột đổi thành bàn tay khi rê vào bóng.
   - `tooltip.callbacks` (dòng 147-158): hộp thông tin gồm tên nhà cung cấp, số hóa đơn, còn nợ, "Quá hạn N ngày".

Trục X có `ticks.callback` (dòng 138) đổi số thành chữ: `-120` thành "120 ngày trước", `60` thành "60 ngày nữa".

### Chi tiết nên biết

- **Số liệu tính ở MySQL**, không tính ở JavaScript: `SUM`, `CASE`, `GROUP BY`, `DATEDIFF`. JS chỉ chuyển sang hình.
- **"Quá hạn" tính theo ngày hiện tại** (`CURDATE()`), nên mở trang vào ngày khác thì biểu đồ tự đổi, không cần cập nhật dữ liệu.
- **Tháng không có hóa đơn** vẫn có cột giá trị 0 (vòng lặp ở `monthly`), để trục thời gian không bị thủng.
- `destroy()` trước khi vẽ lại là điều bắt buộc với Chart.js, nếu không canvas giữ biểu đồ cũ và sinh lỗi hoặc vẽ chồng.
- Bấm "Làm mới" gọi lại **toàn bộ** `load()`: một lần AJAX mới, cập nhật cả thẻ KPI, danh sách và 5 biểu đồ.

### Thầy hay hỏi

- **Biểu đồ dùng thư viện nào?** Chart.js 4.4.7, nạp từ CDN trong `includes/layout.php`. Dữ liệu vẽ là JSON do `api/dashboard.php` trả về.
- **Dữ liệu biểu đồ lấy từ đâu, tính ở đâu?** Các khối SQL trong `api/dashboard.php`; mọi con số tổng hợp tính bằng MySQL.
- **Bóng càng to nghĩa là gì?** Còn nợ càng nhiều; bán kính lấy căn bậc hai để diện tích tỉ lệ với số tiền.
- **Vạch "Hôm nay" là của Chart.js không?** Không, đó là plugin tự viết (`todayLine`), vẽ trực tiếp lên canvas.
- **Mất mạng thì sao?** Chart.js không tải được, trang vẫn hiện thẻ KPI và danh sách, riêng các khung biểu đồ báo "Không tải được thư viện biểu đồ".
- **Trang bị kẹt "Đang tải số liệu..." thì do đâu?** Do JavaScript hoặc lời gọi API chưa chạy được. Mở F12, tab Console xem lỗi chữ đỏ; ví dụ lỗi cú pháp ở `dashboard.js` làm cả file không chạy.

---

## Bảng tóm tắt một trang để học thuộc

| Chức năng | Cách làm | Trang | Xử lý | Hàm lõi | Bảng chính |
|---|---|---|---|---|---|
| Đăng nhập | Form | `login.php` | chính trang đó | `Auth::login` | `users` |
| Thêm/sửa nhà cung cấp | Form | `supplier-form.php` | chính trang đó | kiểm tra + INSERT/UPDATE ngay trong file | `suppliers` |
| Ghi nhận thanh toán | Form | `transaction-pay.php` | chính trang đó | kiểm tra + UPDATE ngay trong file | `supply_transactions` |
| Khách tra cứu danh bạ | **AJAX** (JSON) | `index.php`, `detail.php` | `portal.js` gọi `api/portal.php` | SQL trong `api/portal.php` | `suppliers` (+ nhóm, liên hệ, đánh giá) |
| Tìm kiếm, lọc, phân trang | **AJAX** (đoạn HTML) | `suppliers.php`... | `interact.js` + `is_partial()` | `supplier_search` (`includes/search.php`) | `suppliers` |
| Xóa | **AJAX** (JSON) | nút 🗑 ở các danh sách | `interact.js` | `api/*.php?action=delete` | tùy bảng |
| Đánh giá nhà cung cấp | **AJAX** (JSON) | `evaluations.php` | `evaluations-view.js` | `api/evaluations.php` | `supplier_evaluations` |
| Vẽ biểu đồ | **AJAX** (JSON) | `dashboard.php` | `dashboard.js` | SQL trong `api/dashboard.php` | `supply_transactions`, `suppliers`... |
| Xuất Excel/CSV | Liên kết tải file | các danh sách | `api/export.php` | `Export::send` | tùy loại |

**Ba câu nên thuộc lòng:**

1. "Giao diện chỉ ẩn nút cho gọn; quyền thật được kiểm tra ở PHP (trang gọi `Auth::requirePage()`, API gọi `Auth::requireApi()`)."
2. "Mọi giá trị người dùng nhập đi vào MySQL qua prepared statement của PDO, nên không bị SQL injection; dữ liệu hiển thị được escape nên không bị XSS; form POST có token CSRF."
3. "Những con số như công nợ còn lại, trạng thái quá hạn, điểm trung bình do MySQL tự tính (cột sinh, view, trigger), PHP và JavaScript chỉ đọc."


---

## Phụ lục: nút nào là FORM, nút nào là AJAX (học thuộc, không cần F12)

**Mẹo nhận biết bằng mắt:** bấm xong trang nháy tải lại và URL đổi thì là **form**. Bấm xong trang đứng yên, chỉ nội dung đổi hoặc hiện popup thì là **AJAX**. Popup và nút Xóa luôn là AJAX. Trang riêng `*-form.php` luôn là form.

### A. FORM HTML (POST về chính file, xong thì redirect)

Mẫu trả lời chung: `<form method="post">` kèm `_csrf` → đầu file có `csrf_verify()` → kiểm tra dữ liệu (biến `*Err`) → SQL → thành công: `flash()` + `redirect()` (302); lỗi: hiện lại form, giữ dữ liệu đã nhập, báo lỗi từng ô.

| Nút | File (dòng xử lý POST) | Gọi | Redirect về |
|---|---|---|---|
| Đăng nhập | `login.php:13` | `Auth` | `dashboard.php` |
| Lưu nhà cung cấp (thêm/sửa, có logo) | `supplier-form.php:25-31` | kiểm tra + INSERT/UPDATE trong file | thêm: `suppliers.php`; sửa: `supplier.php?id=` |
| Lưu nhóm (có biểu tượng) | `category-form.php:16-22` | kiểm tra + INSERT/UPDATE trong file | `categories.php` |
| Lưu giao dịch (hóa đơn, có file) | `transaction-form.php:27-36` | kiểm tra + INSERT/UPDATE trong file | `transactions.php` |
| Ghi nhận thanh toán | `transaction-pay.php:16-25` | kiểm tra + UPDATE trong file | `transactions.php` |
| Lưu tài khoản / đặt lại mật khẩu | `user-form.php:19-37` | kiểm tra + INSERT/UPDATE trong file | `users.php` |
| Ngừng / hợp tác lại nhà cung cấp (form nhỏ trong dòng) | `suppliers.php:10-21` | UPDATE trong file | `suppliers.php` (giữ bộ lọc qua tham số `back`) |
| Khóa / mở tài khoản (form nhỏ trong dòng) | `users.php:9-25` | UPDATE trong file | `users.php` |

### B. AJAX trả về đoạn HTML (không dùng JSON)

Nút: ô tìm kiếm, lọc, sắp xếp, phân trang ở `suppliers.php` và `transactions.php`.
- JS: `interact.js:46` gọi `fetch(url, {headers:{'X-Partial':'1'}})`.
- Máy chủ: `is_partial()` → chỉ in phần `#listArea` rồi `exit`.
- JS thay nội dung `#listArea`, cập nhật URL bằng `history`, không tải lại trang.
- Lưu ý: thẻ `<form method="get" data-live>` trông giống form nhưng là AJAX.

### C. AJAX gọi API, nhận JSON

Mẫu trả lời chung: JS `App.api(...)` (`app.js`, tự gắn header `X-CSRF-Token`) → `public/api/xxx.php?action=...` → `Auth::requireApi` → kiểm tra dữ liệu → SQL → JSON `{ok, data}` hoặc lỗi 422 theo trường → JS vẽ lại / hiện toast.

| Nút | JS | API |
|---|---|---|
| Xóa (nhà cung cấp, giao dịch, nhóm) | `interact.js:81-90` (nút có `data-delete-url`, tạo bằng `delete_button()` trong `view.php`) | `api/suppliers.php`, `api/transactions.php`, `api/categories.php` với `?action=delete`; sau khi xóa JS tải lại `#listArea` |
| Popup thêm/sửa/xóa người liên hệ, đặt liên hệ chính | `supplier-detail.js:156-196` | `api/contacts.php` (`save`, `set_primary`, `delete`) |
| Popup đánh giá nhà cung cấp, trang Đánh giá | `evaluations-view.js` | `api/evaluations.php` |
| Popup giao dịch / thanh toán, danh sách giao dịch | `transactions-view.js` | `api/transactions.php` |
| Popup đổi mật khẩu, nút Đăng xuất | `app.js:419-439` | `api/auth.php` (`change_password`, `logout`) |
| Các biểu đồ ở Tổng quan | `dashboard.js:284` | `api/dashboard.php` |
| Danh bạ công khai: tìm kiếm, chip nhóm, phân trang | `portal.js` | `api/portal.php?action=suppliers` / `categories` (GET, không cần đăng nhập) |
| Trang chi tiết công khai | `portal-detail.js` | `api/portal.php?action=supplier` |

### D. Link tải file (`<a href>`, GET, không phải form cũng không phải AJAX)

Xuất Excel/CSV: `api/export.php?type=...&format=xlsx|csv`. Tải hóa đơn: `api/invoice.php?id=`.

### Mẫu trả lời khi thầy chỉ vào một nút

1. "Nút này là **form / AJAX** vì … (trang riêng hay popup, trang tải lại hay đứng yên)."
2. "Nó nằm ở file …, dòng …"
3. "Gửi đi: POST kèm `_csrf` (form) hoặc `fetch` kèm header `X-CSRF-Token` (AJAX)."
4. "Máy chủ: kiểm tra CSRF và quyền → kiểm tra dữ liệu → chạy SQL ngay trong file (câu lệnh chuẩn bị, tham số hóa)."
5. "Kết quả: `flash` + `redirect` (form) hoặc JSON để JS vẽ lại (AJAX)."
