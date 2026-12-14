# Luồng hoạt động của từng nút (form / AJAX / link): nằm ở đâu, bấm thì chuyện gì xảy ra

Dùng để ôn: thầy chỉ vào **một nút** trên web, bạn nói được: nút này là **form**, **AJAX** hay **link**; **code nằm ở file nào**; **bấm xong gửi gì đi, máy chủ làm gì, nhận gì về, màn hình đổi ra sao**.

## 0. Ba loại nút và cách phân biệt (không cần F12)

| Loại | Dấu hiệu khi bấm | Code HTML nằm ở | Code xử lý nằm ở |
|---|---|---|---|
| **FORM** | Trang nháy tải lại, URL đổi | file `public/xxx.php` (thẻ `<form method="post">`) | **chính file đó**, đoạn `if (request_method()==='POST')` ở đầu file |
| **AJAX** | Trang đứng yên, chỉ một phần đổi hoặc hiện popup/thông báo | file `public/xxx.php` (chỉ có nút) | file **JS** trong `public/assets/js/` gọi `fetch` tới `public/api/xxx.php` |
| **LINK** | Chuyển sang trang khác hoặc tải file | thẻ `<a href=…>` | trang đích (hoặc `api/export.php`, `api/invoice.php`) |

### Chuỗi xử lý chung

**FORM:** nút submit → `POST` về chính trang (kèm `_csrf`) → `csrf_verify()` → kiểm tra dữ liệu (biến `*Err`) → câu SQL INSERT/UPDATE, đều viết ngay trong file → thành công: `flash()` + `redirect()` (302, trang mới tải lại); lỗi: vẽ lại form kèm lỗi từng ô, giữ dữ liệu đã nhập.

**AJAX:** nút → JS bắt sự kiện → `App.api('api/xxx.php', {query:{action:…}, json:{…}})` (`app.js` tự gắn header `X-CSRF-Token`) → `Auth::requireApi()` → kiểm tra dữ liệu → câu SQL (viết ngay trong file API) → trả JSON `{ok:true,data}` hoặc lỗi 422/403/404 → JS `toast()` và vẽ lại phần bảng, không tải lại trang.

**Hai kiểu AJAX trong dự án (hay bị hỏi):**
1. **AJAX trả HTML** (lọc, tìm, phân trang ở `suppliers.php`, `transactions.php`): `interact.js` gọi lại chính trang với header `X-Partial: 1`, máy chủ chỉ trả đoạn `#listArea`.
2. **AJAX trả JSON** (xóa, popup, biểu đồ, danh bạ công khai): gọi `api/*.php`, nhận JSON.

---

## 1. Trang Đăng nhập: `login.php`

| Nút | Loại | Luồng |
|---|---|---|
| **Đăng nhập** | FORM | `<form method="post" action="login.php">` (dòng 45). Gửi `username`, `password`, `_csrf`. Đầu file `csrf_verify()` (dòng 13) rồi `Auth` kiểm tra mật khẩu (băm bằng `password_verify`), giới hạn 5 lần sai (khóa tạm). Đúng thì `redirect('dashboard.php')`. Sai thì hiện lại form với lỗi, giữ tên đăng nhập, không in lại mật khẩu. |

## 2. Thanh menu và menu người dùng (có ở mọi trang quản trị): `includes/layout.php`

| Nút | Loại | Luồng |
|---|---|---|
| Các mục menu (Tổng quan, Nhà cung cấp…) | LINK | thẻ `<a href>` trong `nav_items()` (layout.php); mục đang mở có `class="active"` |
| ☰ (màn hình hẹp) | giao diện | Bootstrap `data-bs-toggle="collapse"`, chỉ xổ menu, không gọi máy chủ |
| **Đổi mật khẩu** (menu người dùng) | **AJAX JSON** | Mở popup `#passwordModal` (Bootstrap). Submit bị `preventDefault()` ở `app.js` (hàm `initChrome`, khoảng dòng 410–450): JS kiểm tra mật khẩu nhập lại khớp, rồi `POST api/auth.php?action=change_password` với `{current_password,new_password}`. Máy chủ kiểm tra mật khẩu cũ, lưu băm mới. Thành công: đóng popup + toast; lỗi: hiện dưới từng ô. |
| **Đăng xuất** | **AJAX JSON** | `app.js` (`logoutBtn`): `POST api/auth.php?action=logout`, xong thì `window.location.href='login.php'`. |
| Xem cổng công khai | LINK | `<a href="index.php">` |

## 3. Tổng quan: `dashboard.php` + `dashboard.js`

| Nút / vùng | Loại | Luồng |
|---|---|---|
| Khi mở trang (tự chạy) | **AJAX JSON** | `dashboard.js` hàm `load()` (khoảng dòng 281): `GET api/dashboard.php` → các khối SQL `SUM/COUNT/GROUP BY` trong `api/dashboard.php` → JSON gồm KPI, `timeline`, `aging`, `by_category`, `monthly`, `rating_bands` → các hàm `renderKpis`, `renderTimeline`… vẽ; biểu đồ bằng `new Chart(canvas, config)` (Chart.js). |
| **Làm mới** | **AJAX JSON** | `dashboard.js:311`: bấm thì gọi lại `load()`, vẽ lại, không tải lại trang. |
| **Hóa đơn quá hạn** | LINK | `<a href="transactions.php?status=overdue">` → trang giao dịch lọc sẵn. |
| Ô KPI (Công nợ còn lại, Quá hạn…) | LINK | thẻ `<a class="kpi" href="transactions.php?status=…">` do `dashboard.js` dựng (dòng 40–66); chuyển sang trang đã lọc sẵn. |
| Bấm vào bong bóng ở biểu đồ "Dòng thời gian công nợ" | JS điều hướng | `dashboard.js:132`: `window.location.href = 'transactions.php?q=' + số hóa đơn` (mở trang, không gọi API mới). |

## 4. Nhà cung cấp, danh sách: `suppliers.php`

| Nút | Loại | Luồng |
|---|---|---|
| Ô tìm kiếm, ô lọc (Nhóm, Trạng thái, Đánh giá…), sắp xếp cột, số trang | **AJAX trả HTML** | `<form id="filterForm" method="get" data-live>` (dòng 149). `interact.js:64–66`: bắt `input/change/submit`, `preventDefault()`, `fetch(url + '?q=…', {headers:{'X-Partial':'1'}})`. Máy chủ chạy `is_partial()`: chỉ in phần `#listArea` rồi `exit`. JS thay nội dung `#listArea`, đổi URL bằng `history.replaceState`. Trình duyệt không tải lại. |
| **Lọc**, **Xóa bộ lọc** | AJAX trả HTML | cùng cơ chế (`live-hide` ẩn nút Lọc vì đã tự lọc; `data-live-link` bắt click để lọc tiếp). |
| **Thêm nhà cung cấp** | LINK → FORM | `<a href="supplier-form.php">` (dòng 144). Trang đó là form, xem mục 5. |
| ✏️ **Sửa** (mỗi dòng) | LINK → FORM | `supplier-form.php?id=…` |
| ⏸ / ▶ **Ngừng hợp tác / Hợp tác lại** (mỗi dòng) | **FORM** | `<form method="post" action="suppliers.php">` (dòng 99). Nút có `data-confirm`: `interact.js:100` chặn submit, hiện popup xác nhận, đồng ý thì `requestSubmit()`. Máy chủ: `suppliers.php:10` `csrf_verify()` → câu `UPDATE suppliers SET status` ngay trong file → `redirect('suppliers.php' + bộ lọc cũ)` (tham số `back` được lọc bằng regex). |
| 🗑 **Xóa** (mỗi dòng, chỉ admin) | **AJAX JSON** | nút do `delete_button()` (`includes/view.php`) tạo, có `data-delete-url="api/suppliers.php?action=delete"` và `data-delete-body`. `interact.js:80–95`: hiện popup xác nhận → `App.api(url,{method:'POST',json:{supplier_id}})` → `DELETE FROM suppliers` (MySQL chặn nếu còn giao dịch, lỗi 1451 → 409) → JSON → JS `toast` và tải lại `#listArea`. |
| **Excel (.xlsx)**, **CSV (.csv)** | LINK (tải file) | `<a href="api/export.php?type=suppliers&format=xlsx&<bộ lọc>">` (dòng 53, 121–124). `export.php`: `Auth::requireApi()` → `supplier_search(bộ lọc, không phân trang)` (`includes/search.php`) → `Export::send()` → header `Content-Disposition: attachment`, trình duyệt tải file. |

## 5. Thêm/Sửa nhà cung cấp: `supplier-form.php`

| Nút | Loại | Luồng |
|---|---|---|
| **Lưu nhà cung cấp** | **FORM** (`enctype=multipart/form-data`, có logo) | POST về chính trang (dòng 49). Dòng 25 `csrf_verify()`, dòng 29 các khối kiểm tra và `Db::exec(INSERT/UPDATE)` ngay trong file: kiểm tra dữ liệu, hạn mức chỉ admin được đổi, kiểm tra logo bằng loại file thật (PNG/JPG/WebP ≤ 2 MB, **không nhận SVG**), `INSERT/UPDATE`. Dòng 31: thêm xong → `suppliers.php`, sửa xong → `supplier.php?id=…`. Lỗi: hiện lại form, giữ dữ liệu. |
| **Hủy** | LINK | về trang trước |

## 6. Chi tiết nhà cung cấp: `supplier.php` + `supplier-detail.js`

Trang tải dữ liệu bằng AJAX: `supplier-detail.js` gọi `GET api/suppliers.php?action=get&id=…`, rồi vẽ thông tin, người liên hệ, các tab.

| Nút | Loại | Luồng |
|---|---|---|
| **Sửa hồ sơ** | LINK → FORM | `supplier-form.php?id=…` (dòng 27) |
| **Ngừng hợp tác / Hợp tác lại** (`statusBtn`) | **AJAX JSON** | `supplier-detail.js:94`: popup xác nhận → `POST api/suppliers.php?action=set_status` `{supplier_id,status}` → toast → `load()` vẽ lại. *(Khác với nút cùng tên ở danh sách, là FORM.)* |
| **Xóa** (`deleteBtn`, admin) | **AJAX JSON** | `supplier-detail.js:114`: popup xác nhận → `POST api/suppliers.php?action=delete` → thành công thì `window.location.href='suppliers.php'`. |
| Các tab Thông tin / Giao dịch / Đánh giá | giao diện + AJAX | Bootstrap đổi tab; tab Giao dịch/Đánh giá được **tải lười** khi bấm lần đầu (`ensureTx()`, `ensureEv()`, dòng 249–250): gọi `api/transactions.php` / `api/evaluations.php` theo nhà cung cấp. |
| **Thêm người liên hệ**, ✏️ Sửa | **AJAX JSON** | Mở popup `#contactModal` (`openContact()`). `contactForm` submit (dòng 150): `POST api/contacts.php?action=save` `{contact_id?,supplier_id,full_name,position,email,phone,is_primary}` → đóng popup, toast, `load()`. Lỗi 422: tô đỏ từng ô (`showFormErrors`). |
| ⭐ **Đặt làm liên hệ chính** | **AJAX JSON** | `supplier-detail.js:185`: `POST api/contacts.php?action=set_primary`. |
| 🗑 **Xóa người liên hệ** (admin) | **AJAX JSON** | `supplier-detail.js:189`: popup xác nhận → `POST api/contacts.php?action=delete`. |
| **Thêm giao dịch** (tab Giao dịch) | **AJAX JSON** | `addTxBtn` → `ensureTx().openCreate()`: mở popup trong `includes/partials/transaction_modals.php`; submit (`transactions-view.js:241`) → `POST api/transactions.php?action=save`. |
| 💰 **Thanh toán**, ✏️ Sửa, 🗑 Xóa (trong bảng giao dịch của tab) | **AJAX JSON** | `transactions-view.js:332`: bắt `data-act="pay|edit|delete"`; pay: popup `#payModal`, submit (dòng 294) → `POST api/transactions.php?action=pay`; nút **Trả đủ** (`payAll`) chỉ điền số tiền còn lại vào ô, không gọi máy chủ. |
| **Thêm đánh giá** (tab Đánh giá) | **AJAX JSON** | `addEvBtn` → popup `evaluation_modal.php`; submit (`evaluations-view.js:212`) → `POST api/evaluations.php?action=save`. Sau đó máy chủ cập nhật `avg_rating` bằng **trigger MySQL**. |

## 7. Giao dịch và công nợ: `transactions.php`

| Nút | Loại | Luồng |
|---|---|---|
| Tìm, lọc (Nhà cung cấp, Trạng thái, Từ ngày, Đến ngày), phân trang | **AJAX trả HTML** | giống `suppliers.php` (`interact.js` + `X-Partial`). |
| **Thêm giao dịch** | LINK → FORM | `transaction-form.php` (dòng 122). Lưu: `transaction-form.php:27–36`: `csrf_verify()` → các khối kiểm tra và `INSERT/UPDATE` ngay trong file (kiểm tra số hóa đơn trùng, hạn thanh toán ≥ ngày giao dịch, file hóa đơn ≤ 5 MB lưu ở `storage/invoices/`) → `redirect('transactions.php')`. |
| ✏️ **Sửa** | LINK → FORM | `transaction-form.php?id=…` |
| 💰 **Ghi nhận thanh toán** | LINK → FORM | `transaction-pay.php?id=…`. Lưu: `transaction-pay.php:16–25`: `csrf_verify()` → khối kiểm tra và câu `UPDATE paid_amount = paid_amount + ...` ngay trong file (không trả quá số còn nợ; trạng thái `paid/partial/unpaid/overdue` là **cột sinh tự động** của MySQL) → `redirect('transactions.php')`. |
| 🧾 **Xem file hóa đơn** | LINK | `api/invoice.php?id=…`: kiểm tra đăng nhập rồi đọc file trong `storage/` trả về (khách không tải được). |
| 🗑 **Xóa** (admin) | **AJAX JSON** | `delete_button()` → `POST api/transactions.php?action=delete` → tải lại `#listArea`. |
| **Excel / CSV** | LINK (tải file) | `api/export.php?type=transactions&format=…&<bộ lọc>` |

## 8. Đánh giá: `evaluations.php` (toàn trang là AJAX)

Trang chỉ có khung; `evaluations.js` gắn `EvaluationsView` (`evaluations-view.js`) vào `#evRoot`.

| Nút | Loại | Luồng |
|---|---|---|
| Tìm, lọc (nhà cung cấp, người chấm, điểm tối thiểu, ngày), phân trang | **AJAX JSON** | `evaluations-view.js`: `GET api/evaluations.php?action=list&…` → JSON → JS vẽ lại bảng (`render`). *(Trang này lọc bằng JSON, khác với `suppliers.php` lọc bằng HTML.)* |
| **Thêm đánh giá**, ✏️ Sửa | **AJAX JSON** | `addBtn` / `data-act="edit"` → popup; chọn 3 điểm (radio) → `updateOverall` hiện điểm tổng; submit (dòng 212) → `POST api/evaluations.php?action=save`. |
| 🗑 **Xóa** (admin) | **AJAX JSON** | `data-act="delete"` (dòng 255) → xác nhận → `POST api/evaluations.php?action=delete`. |
| **Xuất** (Excel/CSV) | LINK (tải file) | `<a id="exportXlsx" href="api/export.php?type=evaluations&…">`; `evaluations.js` cập nhật `href` theo bộ lọc mỗi khi lọc xong (callback `onLoad`). |

## 9. Nhóm nhà cung cấp: `categories.php`, `category-form.php`

| Nút | Loại | Luồng |
|---|---|---|
| **Thêm nhóm**, ✏️ Sửa | LINK → FORM | `category-form.php` |
| **Lưu nhóm** (chọn tên, mô tả, biểu tượng) | **FORM** | `category-form.php:16–22`: `csrf_verify()` → các khối kiểm tra và `INSERT/UPDATE` ngay trong file (tên không trùng, biểu tượng phải nằm trong danh sách `CATEGORY_ICONS`) → `CategoryRepo` → `redirect('categories.php')`. |
| 🗑 **Xóa** | **AJAX JSON** | `delete_button()` → `POST api/categories.php?action=delete`; nút bị vô hiệu nếu nhóm còn nhà cung cấp (và khóa ngoại `RESTRICT` chặn ở cơ sở dữ liệu). |

## 10. Tài khoản (chỉ admin): `users.php`, `user-form.php`

| Nút | Loại | Luồng |
|---|---|---|
| **Thêm tài khoản**, ✏️ Sửa, 🔑 Đặt lại mật khẩu | LINK → FORM | `user-form.php` (`?id=…`, `#mat-khau`) |
| **Lưu tài khoản** | **FORM** | `user-form.php:19–37`: `csrf_verify()` → các khối kiểm tra và `INSERT/UPDATE` ngay trong file → `redirect('users.php')`. |
| **Đặt mật khẩu** (form thứ hai trên cùng trang) | **FORM** | khối đặt lại mật khẩu (`password_hash`, `UPDATE users`) (dòng 23) → `redirect('users.php')`. |
| 🔒 / 🔓 **Khóa / Mở khóa** | **FORM** | `<form method="post" action="users.php">` (dòng ~65), nút `name="do" value="lock|unlock"`. `users.php:9` `csrf_verify()` → câu `UPDATE users SET is_active` (admin không tự khóa mình) → `redirect('users.php')`. |

## 11. Trang công khai (khách, không đăng nhập)

### Danh bạ: `index.php` + `portal.js`

`index.php` chỉ có khung trống `#chips`, `#cards`, `#pager` (không có dữ liệu). `portal.js` đổ dữ liệu vào.

| Nút | Loại | Luồng |
|---|---|---|
| Khi mở trang | **AJAX JSON** | `load()` (`portal.js`, dòng 47): `GET api/portal.php?action=suppliers&q=&category_id=&page=&per_page=8` và `loadCategories()`: `GET api/portal.php?action=categories`. API: câu SQL trong `api/portal.php` (chỉ nhà cung cấp `active`, chỉ các cột công khai) → JSON → `card(s)` dựng HTML → `cards.innerHTML = …`. |
| Ô tìm kiếm / **Tìm** | **AJAX JSON** | `portal.js:90–91`: `submit` (có `preventDefault`) và `input` (chờ 280 ms, `debounce`) → đặt `q`, về trang 1, gọi lại `load()`. Có `AbortController` hủy yêu cầu cũ khi gõ tiếp. Tìm không phân biệt dấu (`fold_term`). |
| Chip nhóm (Tất cả, Bao bì…) | **AJAX JSON** | `portal.js:93`: lấy `data-cat`, đặt `category_id`, về trang 1, `paintChips()`, gọi lại `load()`. |
| Số trang | **AJAX JSON** | `App.pager(...)`: đặt `state.page` rồi `load()`. |
| **Xóa bộ lọc** / **Thử lại** (khi rỗng / lỗi) | **AJAX JSON** | `portal.js:102`: `data-act="clear"` đặt lại bộ lọc, `data-act="retry"` gọi lại. |
| **Xem chi tiết** | LINK | `detail.php?id=…` |
| **Đăng nhập quản trị** | LINK | `login.php` |

### Chi tiết: `detail.php` + `portal-detail.js`

Mở trang thì `GET api/portal.php?action=supplier&id=…` → vẽ thông tin liên hệ, điểm đánh giá (3 thanh). Nhà cung cấp đã ngừng hợp tác hoặc không tồn tại: API trả 404, trang hiện "Không tìm thấy nhà cung cấp". Nút **Về danh bạ** là LINK `index.php`.

---

## 12. Những chỗ thầy dễ hỏi "bẫy" (cùng tên nút nhưng khác loại)

| Cặp dễ nhầm | Khác nhau |
|---|---|
| **Ngừng hợp tác** ở danh sách vs ở trang chi tiết | danh sách: **FORM** (POST, redirect). Chi tiết: **AJAX** (`set_status`, vẽ lại). |
| **Thêm giao dịch** ở `transactions.php` vs ở tab của `supplier.php` | trang giao dịch: LINK sang **FORM**. Tab chi tiết nhà cung cấp: **popup AJAX**. |
| **Thêm đánh giá** | luôn **popup AJAX** (không có trang form riêng). |
| Ô lọc ở `suppliers.php` trông như `<form>` | thực chất **AJAX** (`method="get" data-live`, `interact.js`). |
| **Xóa** | luôn **AJAX** (`delete_button` hoặc `data-act="delete"`), không bao giờ là form. |
| **Xuất Excel/CSV**, **Xem hóa đơn** | chỉ là **LINK** tải file, không có JavaScript. |

## 13. Mẫu trả lời ngắn (thuộc lòng)

- **Form:** "Nút này là **form HTML**, nằm ở `xxx.php`. Bấm thì trình duyệt **POST** về chính file, kèm token `_csrf`. Đầu file có `csrf_verify()`, rồi kiểm tra dữ liệu (biến `*Err`) và chạy SQL (prepared statement) **ngay trong file đó**. Đúng thì `flash` và **redirect 302** (để F5 không gửi lại), sai thì hiện lại form kèm lỗi và giữ dữ liệu."
- **AJAX:** "Nút này là **AJAX**. File `xxx.js` bắt click, gọi `App.api()` (= `fetch`) tới `api/xxx.php?action=…`, kèm header **`X-CSRF-Token`**. API kiểm tra đăng nhập và quyền, kiểm tra dữ liệu rồi chạy **SQL ngay trong file API**, trả **JSON**. JS nhận JSON, hiện **toast** và vẽ lại phần bảng, **trang không tải lại**."
- **Link tải file:** "Đây chỉ là thẻ `<a href>` (GET) tới `api/export.php`. Máy chủ kiểm tra đăng nhập, lấy dữ liệu đúng theo bộ lọc, trả file kèm `Content-Disposition: attachment` nên trình duyệt tải về."
