# Thiết kế website SRM: Sổ nhà cung cấp

- Ngày: 2026-10-26
- Giai đoạn: 2, 3 và 4 của kế hoạch trong [2026-10-14-supplier-srm-database-design.md](2026-10-14-supplier-srm-database-design.md) (ứng dụng PHP + Bootstrap, dashboard Chart.js, xuất CSV/Excel), làm trong một lượt theo yêu cầu "hoàn thiện website".
- Yêu cầu từ bạn: backend PHP thuần, frontend Bootstrap, MySQL, có AJAX.
- Cách chạy và tài khoản demo: xem [README.md](../../../README.md).

## 1. Quyết định chốt thay bạn

Các điểm giai đoạn 1 để ngỏ, tôi đã chọn mặc định và ghi rõ để bạn đổi nếu muốn:

| Câu hỏi | Quyết định | Lý do |
|---|---|---|
| Staff có được đổi trạng thái "Ngừng hợp tác" không | Có. Chỉ xóa và đổi hạn mức là quyền riêng của admin | Đúng như bạn mô tả quyền |
| Vượt hạn mức khi nhập hóa đơn | Chỉ cảnh báo, không chặn | Công ty thường vẫn nhận hàng rồi xin nâng hạn mức |
| Staff tạo nhà cung cấp mới thì hạn mức bao nhiêu | 0 (chưa cấp). Admin đặt sau | Staff không được đặt hạn mức |
| Nhà cung cấp "Ngừng hợp tác" có nhận giao dịch mới không | Không (giữ nguyên lịch sử cũ) | Tránh nhập nhầm vào nhà cung cấp đã dừng |
| Upload | Logo (JPG, PNG, WebP, 2 MB) công khai; hóa đơn (PDF, JPG, PNG, 5 MB) riêng tư | Hóa đơn là chứng từ tài chính |
| Thư viện Excel | Tự viết bộ tạo `.xlsx` bằng PHP thuần | Không cần Composer hay extension zip |
| Chạy offline | Không. Bootstrap, Chart.js, font lấy từ CDN | Tôi chưa được phép tải thư viện về máy |

## 2. Kiến trúc

```
Trình duyệt ──fetch (JSON)──▶ public/api/*.php ──PDO (SQL viết trong file)──▶ MySQL
     ▲                              │ kiểm tra: đăng nhập, quyền, CSRF, dữ liệu
     └── trang HTML (khung PHP) ◀───┘ includes/layout.php, dữ liệu đổ vào bằng JavaScript
```

- Mỗi trang PHP chỉ dựng khung (menu, tiêu đề, hộp thoại); danh sách và số liệu được tải bằng AJAX từ API.
- Mỗi API xử lý nhiều hành động qua `?action=` (list, get, save, delete...). Đọc dùng GET, ghi dùng POST kèm CSRF.
- Phản hồi thống nhất: `{"ok": true, "data": ..., "message": ..., "warning": ...}` hoặc `{"ok": false, "message": ..., "errors": {"truong": "..."}, "code": ...}`. Lỗi theo trường được JavaScript tô đúng ô nhập.
- Không chia lớp Model / Service / Repo: mỗi trang form và mỗi file API tự kiểm tra dữ liệu, quyền rồi chạy SQL của nó. Riêng bộ lọc tìm kiếm của 3 danh sách nằm ở `includes/search.php` (hàm thường) để trang danh sách, API và xuất file dùng chung một truy vấn.
- `TransactionsView` và `EvaluationsView` là hai thành phần JavaScript dùng lại ở trang riêng và ở tab của trang chi tiết nhà cung cấp.

## 3. Giao diện

Ý tưởng là cuốn sổ kế toán: nền giấy xanh nhạt, mực xanh đậm, đỏ con dấu dành riêng cho quá hạn, đường kẻ ngang như dòng kẻ sổ, số liệu căn phải và thẳng hàng (chữ số đều chiều rộng).

- Bảng màu: giấy `#f5f8f5`, mực `#1c2b4a`, xanh chữ ký `#244a8f` cho hành động chính, đỏ `#bf2f2a` cho quá hạn, xanh lá `#2b7a57` cho đã trả, hổ phách `#a8680f` cho sắp đến hạn và trả một phần.
- Chữ: IBM Plex Sans (có tiếng Việt).
- Thanh bên sáng có vạch lề đỏ kép như lề sổ; trang đăng nhập là một tờ sổ kẻ dòng.
- Điểm nhấn duy nhất: "dòng thời gian công nợ" trên dashboard. Mỗi hóa đơn còn nợ là một bong bóng (kích thước theo số tiền) trên trục ngày, phần quá hạn nằm bên trái vạch "Hôm nay", mỗi hàng là một nhóm nhà cung cấp.
- Trạng thái luôn có chữ đi kèm màu. Đã làm các trạng thái đang tải, lỗi, trống; hộp thoại có tiêu điểm bàn phím; hiển thị tốt từ 390 px.

## 4. Bảo mật

Truy vấn tham số hóa, CSRF, session cookie `HttpOnly` + `SameSite=Lax`, bcrypt, khóa tạm sau 5 lần đăng nhập sai, escape khi hiển thị, `Content-Security-Policy`, kiểm tra loại file theo nội dung, hóa đơn riêng tư, chống CSV injection, quyền kiểm tra ở máy chủ. Chi tiết trong README.

## 5. Kiểm chứng

Đã chạy thật trên PHP 8.3 và MySQL 8.0.46 (Docker):

- `tests/api_test.php`: 265 kiểm tra đạt, 0 lỗi (xác thực, CSRF, phân quyền, bộ lọc, CRUD, ràng buộc, upload, trigger, xuất file, các trang, khóa đăng nhập, cổng công khai, trang form). Bản 177 kiểm tra trước khi thêm cổng công khai đã chạy cả trên database tạo mới bằng `docker compose`.
- Kịch bản Playwright qua giao diện thật (74 bước): lọc, tìm không dấu, sắp xếp, phân trang, thêm, sửa, xóa, thanh toán, đánh giá bằng sao, quyền staff, giao diện 390 px, không có lỗi JavaScript.
- File Excel: kiểm tra CRC của ZIP, XML đúng chuẩn, số hàng và ngày chuyển đổi đúng.
- Xem ảnh chụp từng trang ở 1366 px và 390 px, sửa các chỗ bảng bị bóp hẹp hoặc nhãn biểu đồ bị đè.

Chưa kiểm chứng: mở file `.xlsx` bằng Microsoft Excel, chạy trên XAMPP (Apache + MariaDB), PHP dưới 8.3, trình duyệt ngoài Chromium.

## 6. Việc có thể làm tiếp

- Bảng `supplier_payments` để lưu từng lần thanh toán (ngày, phương thức) và nhật ký thay đổi hạn mức.
- Tải Bootstrap, Chart.js, font về `public/assets/vendor/` để chạy không cần mạng.
- Khóa đăng nhập theo IP lưu trong CSDL thay vì theo phiên.

## 7. Cổng công khai cho khách vãng lai: danh bạ nhà cung cấp (2026-11-04)

Đề bài BT3 yêu cầu có hai vai, một vai không cần đăng nhập. Vai đó là **khách vãng lai tra cứu danh bạ nhà cung cấp** (tìm, lọc theo nhóm, xem chi tiết). Dữ liệu tài chính (hạn mức, công nợ, hóa đơn, mã số thuế, nhận xét đánh giá) vẫn đóng kín sau đăng nhập.

| Quyết định | Lý do |
|---|---|
| `index.php` là trang chủ công khai (danh bạ); dashboard quản trị ở `dashboard.php` | Người lạ vào địa chỉ gốc phải thấy danh bạ, không phải trang đăng nhập |
| Không thêm bảng nào: danh bạ đọc từ `suppliers`, `supplier_categories`, `supplier_contacts`, `supplier_evaluations` | Giữ cơ sở dữ liệu 6 bảng |
| API công khai riêng `api/portal.php`, chỉ GET, chỉ cột được phép, chỉ nhà cung cấp `active` | Không lộ dữ liệu nội bộ; nhà cung cấp ngừng hợp tác tự biến khỏi danh bạ |
| Tìm kiếm, lọc nhóm, phân trang bằng AJAX (JSON) | Đáp ứng yêu cầu AJAX ngay ở phía khách |
| Hiển thị người liên hệ chính (tên, chức vụ) nhưng không có nhận xét đánh giá | Khách cần biết hỏi ai; nhận xét là ý kiến nội bộ |

Lịch sử: hai hướng đã thử và bỏ là tin tuyển chọn kèm đăng ký làm nhà cung cấp (thêm 2 bảng và trang duyệt hồ sơ) vì quá nhiều chức năng cho một bài tập.

## 8. Phân chia form HTML và AJAX (2026-11-04)

Phần chính làm bằng form, AJAX cho một vài chỗ:

| Làm bằng form HTML (PHP dựng trang, POST rồi chuyển hướng) | Làm bằng AJAX |
|---|---|
| Đăng nhập; thêm/sửa nhóm, nhà cung cấp (kèm logo), giao dịch (kèm file hóa đơn), tài khoản; ghi nhận thanh toán; đổi trạng thái nhà cung cấp, khóa tài khoản | Tìm kiếm, lọc, sắp xếp, phân trang (máy chủ trả đoạn HTML); nút xóa (JSON); trang Đánh giá và các tab ở trang chi tiết nhà cung cấp; biểu đồ Tổng quan; danh bạ công khai |

Quyết định chính:

| Quyết định | Lý do |
|---|---|
| Thêm/sửa ở **trang riêng** (`*-form.php`), không dùng hộp thoại | Đúng kiểu cổ điển, dễ giải thích; lỗi hiện lại ngay trong form |
| Bỏ lớp Service/Repo; mỗi trang form và mỗi API tự kiểm tra + chạy SQL (kiểu PHP thuần của w3schools) | Dễ đọc và dễ trình bày; đổi lại một quy tắc kiểm tra có thể phải sửa ở cả trang form và API |
| Danh sách do PHP dựng sẵn; AJAX chỉ lấy lại phần `#listArea` bằng header `X-Partial: 1` | Một nơi dựng HTML, chạy được khi tắt JavaScript (form GET, liên kết phân trang thật) |
| Thông báo sau khi lưu qua `flash()` trong session, chuyển hướng theo mẫu Post/Redirect/Get | F5 không gửi lại form |
| CSRF: trường ẩn `_csrf` cho form, header `X-CSRF-Token` cho AJAX | `csrf_verify()` nhận cả hai |
| Tab Giao dịch/Đánh giá/Người liên hệ ở trang chi tiết nhà cung cấp giữ AJAX | Là các thành phần con, ngoài phạm vi chuyển đổi |

