# Thiết kế chi tiết module "Nhà cung cấp" (danh bạ công khai và quản trị hồ sơ)

- Môn: Lập trình web, BT3 (PHP thuần, thêm sửa xóa, AJAX). Chủ đề 6: Nhà cung cấp.
- Module được chọn để thiết kế chi tiết: **Nhà cung cấp**. Đây là chỗ hai vai gặp nhau: khách vãng lai tra cứu danh bạ, admin quản lý hồ sơ.
- Công nghệ: PHP thuần (PDO), Bootstrap 5, MySQL. Thêm/sửa làm bằng **form HTML**; tìm kiếm, lọc, xóa và danh bạ công khai dùng **AJAX** (`fetch`).
- Font chữ: **IBM Plex Sans** (sans-serif, mục 10).
- Mã nguồn chính: `public/index.php`, `detail.php`, `suppliers.php`, `supplier-form.php`, `public/api/portal.php`, `public/api/suppliers.php`, `includes/search.php` (hàm tìm kiếm dùng chung). Mỗi file tự chứa kiểm tra dữ liệu và câu SQL, không chia lớp Service/Repo.

## 1. Mục tiêu và phạm vi

- **Khách vãng lai (không đăng nhập):** tra cứu danh bạ nhà cung cấp đang hợp tác: tìm theo tên, mã hoặc nhóm hàng, lọc theo nhóm, xem thông tin liên hệ và điểm đánh giá.
- **Admin (đăng nhập):** quản lý hồ sơ nhà cung cấp: thêm, sửa, ngừng hợp tác, xóa, đặt hạn mức công nợ, kèm các phần liên quan (nhóm, giao dịch công nợ, đánh giá).

Khách **không** thấy dữ liệu tài chính: hạn mức, công nợ, hóa đơn, mã số thuế, nhận xét đánh giá. Các chức năng đó chỉ có sau đăng nhập.

## 2. Tác nhân và phân quyền

| Vai | Đăng nhập | Mô tả |
|---|---|---|
| **Khách vãng lai** | Không | Người bên ngoài tra cứu nhà cung cấp |
| **Quản trị viên (admin)** | Có | Toàn quyền |
| Nhân viên (staff) | Có | Vai phụ nội bộ: như admin nhưng không xóa, không đặt hạn mức, không quản lý tài khoản |

| Chức năng | Khách vãng lai | Nhân viên | Quản trị viên |
|---|---|---|---|
| Xem danh bạ nhà cung cấp đang hợp tác | Có | Có | Có |
| Tìm kiếm, lọc theo nhóm, xem chi tiết (liên hệ, điểm đánh giá) | Có | Có | Có |
| Xem nhà cung cấp đã ngừng hợp tác | Không | Có | Có |
| Thêm, sửa nhà cung cấp | Không | Có | Có |
| Đổi trạng thái hợp tác (ngừng, hợp tác lại) | Không | Có | Có |
| Đặt hoặc đổi hạn mức công nợ | Không | Không | Có |
| **Xóa nhà cung cấp** | Không | Không | Có |
| Giao dịch, công nợ, đánh giá, dashboard, xuất file | **Chặn hoàn toàn** | Có | Có |

Quyền được kiểm tra ở máy chủ: trang quản trị gọi `Auth::requirePage()`, API gọi `Auth::requireApi()` (`requireApi(true)` cho việc chỉ admin). Giao diện chỉ ẩn nút cho gọn.

## 3. Trạng thái

```mermaid
stateDiagram-v2
  [*] --> active: thêm nhà cung cấp
  active --> inactive: ngừng hợp tác
  inactive --> active: hợp tác lại
  active --> [*]: xóa (chỉ khi chưa có giao dịch)
```

- Khách chỉ thấy nhà cung cấp `active`. Nhà cung cấp `inactive` biến khỏi danh bạ, mở trang chi tiết bị 404.
- `inactive` không nhận thêm giao dịch mới nhưng giữ nguyên lịch sử.
- Nhà cung cấp đã có giao dịch không xóa được (khóa ngoại `RESTRICT`), phải chuyển sang `inactive`.

## 4. Use case

```mermaid
flowchart LR
  K([Khách vãng lai]) --> UC1[Tìm kiếm, lọc danh bạ]
  K --> UC2[Xem chi tiết nhà cung cấp]
  N([Nhân viên / Admin]) --> UC3[Thêm nhà cung cấp]
  N --> UC4[Sửa hồ sơ]
  N --> UC5[Ngừng hoặc mở lại hợp tác]
  A([Admin]) --> UC6[Xóa nhà cung cấp]
  A --> UC7[Đặt hạn mức công nợ]
```

### UC1. Tìm kiếm, lọc danh bạ (khách)

- Luồng chính: khách mở `index.php`. JavaScript gọi AJAX `api/portal.php?action=suppliers` và `action=categories`. Danh bạ hiện dạng thẻ (8 thẻ mỗi trang); các nút nhóm hàng ("Tất cả", "Bao bì và in ấn"...) nằm dưới ô tìm kiếm. Khách gõ từ khóa (không phân biệt dấu, đợi 280 ms rồi mới gọi) hoặc bấm một nhóm hoặc chuyển trang; địa chỉ trình duyệt được cập nhật (`?q=...&category_id=...&page=2`) nhưng trang không tải lại.
- Luồng thay thế: không có kết quả thì hiện "Không tìm thấy nhà cung cấp nào" kèm nút "Xóa bộ lọc"; lỗi mạng hiện thông báo kèm nút "Thử lại".

### UC2. Xem chi tiết (khách)

- Luồng chính: bấm tên hoặc "Xem chi tiết". `detail.php?id=` gọi `action=supplier&id=`. Hiện logo (hoặc chữ cái đầu), tên, mã, nhóm; địa chỉ, điện thoại và email (bấm để gọi hoặc gửi thư), người liên hệ chính; điểm trung bình và điểm từng tiêu chí (chất lượng, giao hàng, dịch vụ).
- Luồng thay thế: nhà cung cấp đã ngừng hợp tác hoặc mã không có thì 404 và hiện "Không tìm thấy nhà cung cấp".

### UC3. Thêm nhà cung cấp (nhân viên, admin)

- Luồng chính: vào "Nhà cung cấp", bấm "Thêm nhà cung cấp" để mở `supplier-form.php`. Form có sẵn mã gợi ý (`NCC016`). Điền mã, tên, nhóm, mã số thuế, email, điện thoại, địa chỉ, hạn mức (chỉ admin), trạng thái, logo. Bấm "Lưu": form gửi `POST` về chính trang, chuyển về danh sách kèm thông báo "Đã thêm nhà cung cấp."
- Luồng thay thế: dữ liệu sai thì form vẽ lại kèm lỗi dưới từng ô và giữ nguyên chữ đã gõ; trùng mã hoặc mã số thuế thì báo lỗi đúng ô; nhân viên đặt hạn mức thì bị từ chối (403) kèm lỗi ở ô hạn mức.

### UC4. Sửa hồ sơ (nhân viên, admin)

- Luồng chính: bấm nút bút chì ở danh sách (hoặc "Sửa hồ sơ" ở trang chi tiết). Form điền sẵn dữ liệu. Có thể đổi logo hoặc tích "Xóa logo hiện tại". Lưu xong chuyển về trang chi tiết kèm thông báo.

### UC5. Ngừng hoặc mở lại hợp tác (nhân viên, admin)

- Luồng chính: bấm nút tạm dừng ở dòng; hộp thoại xác nhận hiện khi ngừng. Một form POST nhỏ gửi `supplier_id` và `status`, rồi chuyển về đúng danh sách đang lọc.

### UC6. Xóa nhà cung cấp (chỉ admin)

- Luồng chính: bấm thùng rác, xác nhận trong hộp thoại; JavaScript gọi AJAX `POST api/suppliers.php?action=delete`; dòng biến mất, danh sách tải lại, không tải lại trang.
- Luồng thay thế: nhà cung cấp đã có giao dịch thì 409 kèm lời nhắc "hãy chọn Ngừng hợp tác". Nhân viên gọi thẳng API cũng bị 403.

## 5. Dữ liệu và quy tắc nhập

Bảng `suppliers` (xem mục 4.3 của [thiết kế cơ sở dữ liệu](superpowers/specs/2026-10-14-supplier-srm-database-design.md)). Quy tắc kiểm tra ở PHP (biến lỗi trong `supplier-form.php`, `Validator` trong `api/suppliers.php`), MySQL là lớp chặn thứ hai:

| Ô | Quy tắc |
|---|---|
| `supplier_code` | Bắt buộc; 2 đến 20 ký tự chữ không dấu, số, `-` hoặc `_`; duy nhất (tự viết hoa) |
| `supplier_name` | Bắt buộc, tối đa 150 ký tự |
| `category_id` | Bắt buộc, nhóm phải tồn tại |
| `tax_code` | Bắt buộc; 10 chữ số, hoặc 10 số + `-` + 3 số (chi nhánh); duy nhất |
| `email` | Tùy chọn, đúng định dạng email |
| `phone` | Tùy chọn; 6 đến 20 ký tự gồm số và `+ ( ) . -` khoảng trắng |
| `address` | Tùy chọn, tối đa 255 ký tự |
| `credit_limit` | Từ 0; chỉ admin được đặt hoặc đổi; tiền gõ kiểu `1.500.000` được đổi thành số |
| `status` | `active` hoặc `inactive` (mặc định `active`) |
| `logo` | JPG, PNG hoặc WebP, tối đa 2 MB; kiểm tra loại file thật, đặt tên ngẫu nhiên |

**Cột công khai** (`api/portal.php`): `supplier_id, supplier_code, supplier_name, category_id, category_name, email, phone, logo_url, avg_rating, rating_count`; chi tiết thêm `address`, người liên hệ chính (tên, chức vụ) và điểm từng tiêu chí. Cột nào không có trong danh sách này thì không bao giờ ra khỏi máy chủ.

## 6. Giao diện

Phần công khai: đầu trang nền xanh đậm có ô tìm kiếm lớn và các nút nhóm hàng; dưới là lưới thẻ nhà cung cấp (logo, tên, mã, nhóm, sao và điểm, điện thoại, email, "Xem chi tiết"). Phần quản trị: bảng kẻ dòng, thanh lọc, cùng bộ màu "cuốn sổ" (giấy xanh nhạt, mực xanh đậm). Hiển thị tốt từ 390 px. Trạng thái luôn có chữ đi kèm màu.

### 6.1 Cổng công khai

| Màn hình | Ảnh |
|---|---|
| Trang chủ: tìm kiếm, nhóm hàng, danh sách thẻ | ![Danh bạ công khai](images/cong-khai-danh-ba.png) |
| Lọc theo nhóm "Vận tải và logistics" | ![Lọc theo nhóm](images/cong-khai-loc-nhom.png) |
| Chi tiết nhà cung cấp | ![Chi tiết](images/cong-khai-chi-tiet.png) |
| Trên điện thoại (390 px, một cột) | ![Trên điện thoại](images/cong-khai-di-dong.png) |

### 6.2 Quản trị

| Màn hình | Ảnh |
|---|---|
| Danh sách: lọc, sắp xếp, phân trang, nút sửa/ngừng/xóa | ![Danh sách quản trị](images/quan-tri-nha-cung-cap.png) |
| Form thêm: lỗi dưới từng ô, dữ liệu đã nhập được giữ | ![Form thêm nhà cung cấp](images/quan-tri-form-nha-cung-cap.png) |

## 7. API và địa chỉ

### 7.1 Công khai: `public/api/portal.php` (GET, không cần đăng nhập)

| Hành động | Tham số | Kết quả |
|---|---|---|
| `suppliers` | `q`, `category_id`, `sort` (`name` hoặc `rating`), `page`, `per_page` (mặc định 8, tối đa 24) | `{items, total, page, per_page}` |
| `supplier` | `id` | Một nhà cung cấp; 404 nếu không có hoặc đã ngừng hợp tác |
| `categories` | không | Các nhóm còn nhà cung cấp đang hợp tác, kèm `supplier_count` |

Phản hồi thành công `{"ok": true, "data": ...}`; lỗi `{"ok": false, "message": ..., "errors": {...}, "code": ...}`.

### 7.2 Quản trị (cần đăng nhập)

| Việc | Cách làm | Địa chỉ |
|---|---|---|
| Danh sách, tìm kiếm, lọc, sắp xếp, phân trang | Trang PHP dựng sẵn; AJAX tải lại đoạn bảng (header `X-Partial: 1`) | `GET suppliers.php?q=...&page=2` |
| Thêm, sửa | Form HTML (`POST`, `multipart/form-data` vì có logo) | `supplier-form.php`, `supplier-form.php?id=3` |
| Đổi trạng thái hợp tác | Form `POST` nhỏ | `POST suppliers.php` |
| Xóa | AJAX, JSON | `POST api/suppliers.php?action=delete` `{"supplier_id": 3}` (chỉ admin) |

Mã trạng thái: 200 thành công; 302 chuyển hướng sau khi lưu; 400 hành động không hợp lệ; 401 chưa đăng nhập; 403 thiếu quyền hoặc sai CSRF; 404 không tìm thấy; 405 sai phương thức; 409 xung đột (đã có giao dịch); 422 dữ liệu sai.

## 8. Luồng xử lý

**Khách tìm kiếm danh bạ (AJAX, trả JSON)**

```mermaid
sequenceDiagram
  participant B as Trình duyệt (portal.js)
  participant P as api/portal.php
  participant D as MySQL
  B->>P: GET ?action=suppliers&q=dai+nam&category_id=5&page=1
  P->>D: SELECT ... WHERE status='active' AND ...
  D-->>P: các dòng
  P-->>B: {"ok": true, "data": {items, total, page}}
  B->>B: vẽ các thẻ, phân trang, ghi bộ lọc lên địa chỉ
```

Mỗi lần gõ phím, yêu cầu cũ bị hủy (`AbortController`) và chỉ kết quả của yêu cầu mới nhất được vẽ, nên không bị đảo thứ tự.

**Admin thêm nhà cung cấp (form HTML, Post/Redirect/Get)**

```mermaid
sequenceDiagram
  participant B as Trình duyệt
  participant P as supplier-form.php
  participant D as MySQL
  B->>P: POST (các ô + logo + _csrf)
  P->>P: yêu cầu đăng nhập, csrf_verify()
  P->>P: test_input từng ô, kiểm tra (biến *Err), quy tắc hạn mức, kiểm tra logo
  alt hợp lệ
    P->>D: INSERT INTO suppliers
    P-->>B: 302 Location: suppliers.php (kèm thông báo trong session)
    B->>P: GET suppliers.php
    P-->>B: danh sách có dòng mới và thông báo "Đã thêm nhà cung cấp."
  else sai dữ liệu
    P-->>B: 200, form vẽ lại: lỗi dưới từng ô, dữ liệu giữ nguyên
  end
```

**Admin tìm kiếm và xóa ở danh sách quản trị (AJAX)**

- Gõ vào ô tìm kiếm: `interact.js` gọi lại chính `suppliers.php` kèm header `X-Partial: 1`; máy chủ chỉ trả đoạn HTML của bảng (`#listArea`); JavaScript thay vào trang và cập nhật địa chỉ. Bộ lọc là form `GET` thật và phân trang là liên kết thật, nên trang vẫn dùng được khi tắt JavaScript.
- Xóa: `fetch` gửi `POST api/suppliers.php?action=delete` (JSON, header `X-CSRF-Token`); thành công thì tải lại đoạn bảng.

## 9. Xử lý lỗi và bảo mật

| Rủi ro | Cách xử lý |
|---|---|
| Khách vào chức năng nội bộ | Mọi API nghiệp vụ gọi `Auth::requireApi()` (401); các trang quản trị gọi `Auth::requirePage()` (chuyển về đăng nhập) |
| Lộ dữ liệu nội bộ qua API công khai | `api/portal.php` chọn tường minh từng cột; chỉ nhà cung cấp `active`; có kiểm thử so khớp danh sách cột và quét các chuỗi nhạy cảm |
| Giả mạo yêu cầu (CSRF) | Token trong phiên: form gửi bằng trường ẩn `_csrf`, AJAX gửi bằng header `X-CSRF-Token` |
| SQL injection | Prepared statement thật của PDO; cột sắp xếp lấy từ danh sách cho phép; ký tự `%` và `_` trong ô tìm kiếm được escape |
| XSS | Dữ liệu hiển thị được escape (`e()` ở PHP, `App.esc` ở JavaScript); header `Content-Security-Policy` |
| Tải file nguy hiểm | Kiểm tra loại file thật bằng nội dung (không tin đuôi hay Content-Type), không nhận SVG, tên lưu ngẫu nhiên |
| Thao tác vượt quyền | Nhân viên gọi thẳng API xóa bị 403 (kiểm tra ở máy chủ) |
| Địa chỉ quay lại bị chèn ký tự lạ | Địa chỉ `back` chỉ nhận chuỗi `?` + ký tự an toàn, ngược lại bỏ qua |

## 10. Font chữ và nhận diện

- **Font được chọn: IBM Plex Sans** (kiểu sans-serif).
- Lý do: hỗ trợ đầy đủ tiếng Việt (dấu thanh và chữ Đ); các chữ số có độ rộng đều nên cột số liệu thẳng hàng; rõ ở cỡ chữ nhỏ trong bảng và thẻ.
- Cách dùng: một font duy nhất cho toàn site (cổng công khai, quản trị, biểu đồ), ba độ đậm 400, 500, 600. Khai báo ở `public/assets/css/app.css` (biến `--bs-body-font-family`), nạp từ Google Fonts trong `src/layout.php`.
- Dự phòng khi không tải được font: `system-ui, -apple-system, 'Segoe UI', Roboto, 'Helvetica Neue', Arial, sans-serif`, vẫn là họ sans-serif.

## 11. Kiểm thử

Bộ kiểm thử tích hợp `tests/api_test.php` gọi API và trang như trình duyệt: **265 kiểm tra đạt, 0 lỗi** (PHP 8.3, MySQL 8.0.46). Các nhóm liên quan đến module này:

| Nhóm | Nội dung chính |
|---|---|
| E. Nhà cung cấp | Thêm, sửa, xóa, trùng mã và mã số thuế, logo, quyền hạn mức của nhân viên, không xóa được khi có giao dịch |
| L. Cổng công khai | Khách mở được trang chủ và chi tiết; các trang quản trị chuyển về đăng nhập; chỉ 14 nhà cung cấp đang hợp tác (không có NCC014); tìm không dấu theo tên, mã, nhóm; lọc nhóm; phân trang; sắp xếp theo điểm; điểm từng tiêu chí; 404 cho nhà cung cấp ngừng hợp tác; chỉ các cột công khai và không lộ cột nội bộ; mọi API nghiệp vụ trả 401 với khách |
| P. Trang form và AJAX | Danh sách dựng ở máy chủ; tìm kiếm AJAX chỉ trả đoạn HTML; thêm/sửa nhà cung cấp bằng form (tiền `1.500.000`, logo, lỗi giữ dữ liệu, quyền hạn mức); đổi trạng thái; địa chỉ `back` bị chèn ký tự lạ bị bỏ qua; token CSRF sai bị 403 |

Ngoài ra đã thao tác thật trên giao diện bằng trình duyệt (1366 px và 390 px): tìm kiếm không tải lại trang, lọc nhóm, phân trang, chi tiết, 404 cho nhà cung cấp ngừng hợp tác; không có lỗi JavaScript. Chạy thử: `php tests/api_test.php http://localhost/bt3-web/public` (import lại `database/supplier_srm.sql` trước).

## 12. Hạn chế và hướng mở rộng

- Danh bạ công khai chưa có sắp xếp theo điểm trên giao diện (API đã hỗ trợ `sort=rating`).
- Khách chưa gửi được yêu cầu liên hệ hay đánh giá; chỉ xem.
- Chưa có nhà cung cấp tự đăng nhập để xem điểm hay đơn hàng của chính mình.
- Chưa có nhật ký thay đổi (ai sửa hạn mức, ai đổi trạng thái).
