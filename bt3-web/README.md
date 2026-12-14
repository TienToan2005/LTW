# Sổ nhà cung cấp (SRM)

Website quản lý nhà cung cấp cho bài tập BT3 môn Lập trình web (chủ đề 6, "Nhà cung cấp"): hồ sơ nhà cung cấp, công nợ phải trả, đánh giá chất lượng, và một cổng công khai (danh bạ nhà cung cấp) để khách vãng lai tra cứu mà không cần đăng nhập.

- Backend: PHP thuần (PDO), không dùng framework hay Composer.
- Database: MySQL 8.0.16+ hoặc MariaDB 10.4+ (đủ cho XAMPP).
- Frontend: Bootstrap 5, Chart.js, JavaScript thuần. Font chữ: IBM Plex Sans (sans-serif).
- Cách làm: phần chính (đăng nhập, thêm/sửa, ghi nhận thanh toán) là **form HTML** gửi POST rồi chuyển hướng, chạy được cả khi tắt JavaScript. **AJAX** (`fetch`) dùng cho: tìm kiếm/lọc/phân trang, xóa, đánh giá nhà cung cấp, biểu đồ ở Tổng quan, và danh bạ công khai.

## Hai vai

| Vai | Đăng nhập | Làm được gì |
|---|---|---|
| **Khách vãng lai** | Không | Chỉ ở cổng công khai (`index.php`): tìm nhà cung cấp theo tên, mã, nhóm hàng; lọc theo nhóm; xem chi tiết (liên hệ, điểm đánh giá). Không thấy công nợ, hạn mức, hóa đơn. Mọi chức năng khác đóng kín |
| **Admin** (bộ phận mua hàng) | Có | Toàn quyền: quản lý nhà cung cấp, công nợ, đánh giá, tài khoản, dashboard, xuất file |

Nhân viên (staff) là vai phụ nội bộ của bộ phận mua hàng: làm mọi việc của admin trừ xóa dữ liệu, đổi hạn mức công nợ và quản lý tài khoản. Bảng phân quyền đầy đủ ở mục "Quyền hạn" bên dưới.

## Tính năng

| Nhóm | Chức năng |
|---|---|
| Cổng công khai (khách vãng lai) | Danh bạ nhà cung cấp đang hợp tác dạng thẻ: tìm không dấu theo tên, mã, nhóm; lọc theo nhóm hàng; phân trang; chi tiết (địa chỉ, điện thoại, email, người liên hệ chính, điểm từng tiêu chí) |
| Tài khoản | Đăng nhập bằng session, đổi mật khẩu, khóa sau 5 lần nhập sai (60 giây), phân quyền admin / staff, quản lý tài khoản (admin) |
| Nhà cung cấp | Danh sách có tìm kiếm không dấu, lọc theo nhóm, trạng thái, điểm, vượt hạn mức, có nợ quá hạn; sắp xếp, phân trang; thêm, sửa, ngừng hợp tác, xóa; logo (tải lên hoặc logo mặc định); biểu tượng cho từng nhóm; hạn mức công nợ |
| Người liên hệ | Nhiều người mỗi nhà cung cấp, luôn có đúng một người liên hệ chính |
| Giao dịch và công nợ | Hóa đơn, hạn thanh toán, ghi nhận thanh toán từng phần, trạng thái đã trả, trả một phần, chưa trả, quá hạn; đính kèm file hóa đơn (PDF, JPG, PNG); cảnh báo khi vượt hạn mức |
| Đánh giá | Chấm 1 đến 5 sao về chất lượng, giao hàng, dịch vụ; điểm trung bình của nhà cung cấp tự cập nhật bằng trigger; biểu đồ xu hướng |
| Dashboard | KPI công nợ, dòng thời gian công nợ (Chart.js), tuổi nợ quá hạn, công nợ theo nhóm, hóa đơn theo tháng, phân bố điểm, các danh sách cần chú ý |
| Xuất file | Excel (.xlsx) và CSV cho nhà cung cấp, giao dịch, đánh giá, đúng theo bộ lọc đang chọn |

## Cài đặt với XAMPP

1. Chép cả thư mục dự án vào `C:\xampp\htdocs\bt3-web`.
2. Mở XAMPP Control Panel, bật Apache và MySQL.
3. Mở phpMyAdmin (`http://localhost/phpmyadmin`), chọn Import, chọn file `database/supplier_srm.sql`, bấm Import. File tự tạo database `supplier_srm` cùng 6 bảng, trigger, view và dữ liệu mẫu (chạy lại sẽ xóa và nạp lại dữ liệu mẫu).
4. Mở `http://localhost/bt3-web/` (tự chuyển sang thư mục `public/`): đây là cổng công khai dành cho khách vãng lai.
5. Muốn vào quản trị, bấm "Đăng nhập quản trị" (hoặc mở `login.php`) rồi dùng một trong các tài khoản demo bên dưới. Sau khi đăng nhập bạn vào `dashboard.php`.

Nếu MySQL của bạn đặt mật khẩu cho `root`, tạo file `includes/config.local.php`:

```php
<?php
return ['db' => ['pass' => 'mat-khau-cua-ban']];
```

Cần PHP 8.0 trở lên (đã chạy thử với PHP 8.3 và MySQL 8.0.46) với các extension `pdo_mysql`, `mbstring`, `fileinfo` (XAMPP bật sẵn). Muốn tải hóa đơn lớn hơn 2 MB, kiểm tra `upload_max_filesize` và `post_max_size` trong `php.ini` (XAMPP mặc định đủ).

Trang cần Internet để tải Bootstrap, Chart.js và font từ CDN (jsDelivr, Google Fonts). Phiên bản đã khóa cố định trong `includes/layout.php`.

### Tài khoản demo

Mật khẩu được băm bcrypt trong `database/supplier_srm.sql`. Mật khẩu gốc ghi ở phần chú thích đầu file đó.

| Tên đăng nhập | Vai trò | Ghi chú |
|---|---|---|
| `admin` | Quản trị viên | Toàn quyền |
| `nhanvien1`, `nhanvien2` | Nhân viên | Không xóa được, không đổi được hạn mức công nợ |
| `nhanvien3` | Nhân viên | Đã bị khóa, dùng để thử |

Hãy đổi mật khẩu (menu người dùng, Đổi mật khẩu) trước khi dùng thật.

## Chạy bằng Docker (tùy chọn)

```bash
docker compose up --build
```

Mở `http://localhost:8080`. Lần đầu, MySQL tự nạp `database/supplier_srm.sql`. Đổi cổng: `SRM_PORT=9000 docker compose up --build`. Nạp lại dữ liệu mẫu từ đầu: `docker compose down -v`.

## Cấu trúc thư mục

```
public/            thư mục web (document root)
  index.php, detail.php   cổng công khai: danh bạ nhà cung cấp và chi tiết (không cần đăng nhập)
  *-form.php       trang form thêm/sửa (supplier-form, category-form, transaction-form, transaction-pay,
                   user-form); mỗi trang tự nhận POST của chính nó, tự kiểm tra và tự chạy SQL (kiểu form PHP thuần như w3schools)
  dashboard.php ...  các trang quản trị: tổng quan, nhà cung cấp, chi tiết, giao dịch, đánh giá, nhóm, tài khoản
  api/             các endpoint JSON; portal.php là API công khai duy nhất (chỉ đọc), các API còn lại cần đăng nhập
  assets/          css, js (interact.js: tìm kiếm AJAX, xóa AJAX, xác nhận), favicon
  uploads/logos/   logo nhà cung cấp tải lên (công khai)
  assets/img/logos/  15 logo SVG mặc định cho dữ liệu mẫu (ncc001.svg ...)
includes/          mã PHP dùng chung, không truy cập trực tiếp qua web
  bootstrap.php, config.php   khởi động, cấu hình
  Db.php, Auth.php, Validator.php, Upload.php, Export.php, Xlsx.php   các lớp tiện ích nhỏ
  helpers.php, view.php, layout.php   hàm hỗ trợ, khung giao diện (header, footer)
  search.php       hàm tìm kiếm / lọc / phân trang dùng chung cho danh sách, API và xuất file
  partials/        các hộp thoại dùng chung
storage/invoices/  file hóa đơn riêng tư, chỉ tải qua api/invoice.php sau khi đăng nhập
database/          supplier_srm.sql (bảng, trigger, view, dữ liệu mẫu)
docs/              tài liệu thiết kế, gồm thiet-ke-chi-tiet-module-nha-cung-cap.md (module được thiết kế chi tiết)
tests/             kiểm thử tích hợp bằng PHP
```

Các file `.htaccess` chặn truy cập trực tiếp vào `includes/`, `storage/`, `database/`, `docs/`, `tests/` khi chạy trong `htdocs`.

## Quyền hạn

| Việc | Khách vãng lai | Admin | Staff |
|---|---|---|---|
| Xem danh bạ nhà cung cấp đang hợp tác (tìm, lọc, chi tiết) | có | có | có |
| Xem các trang quản trị còn lại (nhà cung cấp, công nợ, thanh toán, đánh giá, dashboard, xuất file) | **không** (chặn hoàn toàn) | có | có |
| Thêm, sửa nhà cung cấp, người liên hệ, giao dịch, đánh giá, nhóm | không | có | có |
| Ghi nhận thanh toán, ngừng hợp tác | không | có | có |
| Đặt hoặc đổi hạn mức công nợ | không | có | không |
| Xóa bất kỳ bản ghi nào | không | có | không |
| Quản lý tài khoản | không | có | không |

Quyền được kiểm tra ở máy chủ (PHP) trong từng API, giao diện chỉ ẩn nút cho gọn.

## Quy tắc nghiệp vụ

- Công nợ còn lại của một hóa đơn là `tổng tiền - đã thanh toán` (cột sinh trong MySQL). "Quá hạn" là hóa đơn còn nợ mà hạn thanh toán đã qua, tính theo ngày hiện tại.
- Vượt hạn mức chỉ cảnh báo, không chặn. Hạn mức 0 nghĩa là chưa cấp hạn mức.
- Nhà cung cấp đã có giao dịch không xóa được. Hãy chuyển sang "Ngừng hợp tác"; nhà cung cấp này không nhận thêm giao dịch mới nhưng vẫn giữ lịch sử.
- Nhóm đang có nhà cung cấp, tài khoản đã nhập dữ liệu không xóa được (tài khoản chỉ khóa).
- `paid_amount` là số lũy kế, hệ thống không lưu ngày và phương thức của từng lần trả.
- Điểm một lần đánh giá là trung bình của ba tiêu chí. Điểm trung bình của nhà cung cấp là trung bình các lần đánh giá, do trigger cập nhật.
- Tìm kiếm không phân biệt hoa thường và dấu tiếng Việt ("dai nam" tìm ra "Đại Nam").
- Danh bạ công khai chỉ hiện nhà cung cấp đang hợp tác; nhà cung cấp ngừng hợp tác biến khỏi danh bạ (chi tiết trả 404). Khách không bao giờ thấy hạn mức, công nợ, hóa đơn, mã số thuế, nhận xét đánh giá.

## Kiểm thử

Kiểm thử tích hợp gọi các API và trang web đang chạy như trình duyệt. Import lại `database/supplier_srm.sql` trước khi chạy để số liệu mẫu còn nguyên:

```bash
php tests/api_test.php http://localhost/bt3-web/public
```

Bộ test (265 kiểm tra) kiểm tra đăng nhập và CSRF, danh sách và bộ lọc, thêm, sửa, xóa, ràng buộc dữ liệu, phân quyền, upload file, trigger điểm trung bình, xuất CSV và Excel, các trang giao diện, chống đoán mật khẩu, và riêng cổng công khai: khách không đăng nhập tra cứu được danh bạ nhưng không chạm được dữ liệu nội bộ. File xuất được lưu trong `tests/out/`.

## Bảo mật đã làm

- Truy vấn bằng prepared statement thật của PDO, tham số sắp xếp qua danh sách cho phép.
- Mật khẩu băm bằng `password_hash()` (bcrypt), kiểm tra bằng `password_verify()`, tạo lại session sau khi đăng nhập.
- Token CSRF cho mọi thao tác ghi (header `X-CSRF-Token`), cookie phiên `HttpOnly` và `SameSite=Lax`.
- Dữ liệu hiển thị trong trang được escape; header `Content-Security-Policy` chỉ cho phép mã của chính site và CDN đã dùng.
- Upload: kiểm tra dung lượng và loại file thật theo nội dung, tên lưu ngẫu nhiên; hóa đơn nằm ngoài thư mục web và chỉ tải được sau khi đăng nhập; không nhận SVG.
- Khóa tạm 60 giây sau 5 lần đăng nhập sai (theo phiên làm việc).
- Cổng công khai: API công khai chỉ đọc, chỉ trả các cột được phép và chỉ nhà cung cấp đang hợp tác; mọi API nghiệp vụ vẫn trả 401 với khách.
- Chống CSV injection khi xuất CSV.

## Giới hạn đã biết

- Chưa có lịch sử từng lần thanh toán: chỉ lưu tổng đã trả của mỗi hóa đơn.
- Chưa có nhật ký thay đổi (ai sửa hạn mức, đổi trạng thái).
- File Excel (.xlsx) tạo bằng PHP thuần, đã kiểm tra cấu trúc nhưng chưa mở thử bằng Microsoft Excel.
- Khóa đăng nhập sai tính theo phiên, người cố tình có thể xóa cookie để thử tiếp; đây là mức bảo vệ đơn giản cho bài tập.
- Cần Internet cho Bootstrap, Chart.js và font. Muốn chạy offline, tải các file đó về `public/assets/vendor/` rồi đổi đường dẫn trong `includes/layout.php`.
