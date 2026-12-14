# Thiết kế cơ sở dữ liệu SRM: Quản lý nhà cung cấp

- Ngày: 2026-10-14
- Giai đoạn: 1/4 (cơ sở dữ liệu)
- Trạng thái: đã được dùng để xây website (xem 2026-10-26-supplier-srm-web-app-design.md). Script SQL đã chạy thử trên MySQL 8.0.46, chưa thử trên MariaDB (xem mục 13).
- File triển khai: [database/supplier_srm.sql](../../../database/supplier_srm.sql)

## 1. Mục tiêu và phạm vi

Đồ án cá nhân môn Lập trình web (BT3), chủ đề 6 "Nhà cung cấp": hệ thống SRM (Supplier Relationship Management) cân bằng ba mảng là hồ sơ nhà cung cấp, đánh giá chất lượng và công nợ.

Dự án chia thành 4 giai đoạn, mỗi giai đoạn một chu kỳ thiết kế, kế hoạch và code riêng:

1. **Cơ sở dữ liệu** (tài liệu này): ERD, mô tả bảng, SQL, trigger, view, dữ liệu mẫu.
2. Ứng dụng PHP thuần (PDO) + Bootstrap 5: đăng nhập, phân quyền, CRUD các bảng.
3. Dashboard KPI công nợ + biểu đồ Chart.js.
4. Xuất CSV/Excel.

Ngoài phạm vi: các bảng `products`, `purchase_orders`, `purchase_order_items` (thuộc nhóm khác), bảng nhân sự (thuộc chủ đề Quản lý nhân viên), bảng thanh toán từng lần.

## 2. Các quyết định đã chốt

| Chủ đề | Quyết định | Lý do |
|---|---|---|
| Hệ quản trị | MySQL 8.0.16+ là chuẩn tham chiếu, thiết kế để chạy được trên MariaDB 10.4+ (XAMPP) | `CHECK` và cột sinh cần các phiên bản này |
| Bảng ký tự | `utf8mb4` / `utf8mb4_unicode_ci` | Lưu tiếng Việt có dấu. Collation mặc định của MySQL 8 (`utf8mb4_0900_ai_ci`) không có trên MariaDB 10.4 của XAMPP, còn `utf8mb4_unicode_ci` thì có ở cả hai |
| Đặt tên | Tiếng Anh, `snake_case`, tên bảng số nhiều | Bạn đã chọn |
| Số bảng | 6: 5 bảng nghiệp vụ + `users` | Bạn quyết định thêm `users` để đăng nhập, phân quyền và lưu vết người thực hiện |
| Quan hệ | `suppliers` là trung tâm; các bảng chi tiết không nối chéo nhau | Đã chốt ở phần 1 |
| Giá trị dẫn xuất | `remaining_amount`, `payment_status`, `overall_score` là cột sinh `STORED` | DB tự đảm bảo nhất quán, PHP không phải cập nhật |
| Trạng thái quá hạn | Không lưu, tính qua view `v_supply_transactions` | Phụ thuộc ngày hiện tại, mà cột sinh không được dùng `CURDATE()` |
| `suppliers.avg_rating` | Cột lưu sẵn (cache) + 3 trigger đồng bộ | Lọc, sắp xếp theo điểm nhanh, DB tự giữ khớp với bảng đánh giá |
| Phân quyền | PHP kiểm tra `$_SESSION['role']`, DB chỉ lưu `role` | MySQL không có phân quyền theo vai trò ứng dụng |
| File đính kèm | `logo_url`, `invoice_file_path` lưu đường dẫn tương đối, không lưu file trong DB | Nhẹ, file đặt trong thư mục uploads (giai đoạn 2) |
| Dữ liệu mẫu | Ngày tính tương đối từ `CURDATE()` lúc import | Khi demo luôn có hóa đơn đã trả, sắp đến hạn và quá hạn |

## 3. ERD

```mermaid
erDiagram
  supplier_categories ||--o{ suppliers : "classifies / RESTRICT"
  suppliers ||--o{ supplier_contacts : "has / CASCADE"
  suppliers ||--o{ supply_transactions : "billed in / RESTRICT"
  suppliers ||--o{ supplier_evaluations : "rated in / CASCADE"
  users ||--o{ supply_transactions : "created_by / RESTRICT"
  users ||--o{ supplier_evaluations : "evaluated_by / RESTRICT"

  users {
    int user_id PK
    varchar username UK
    varchar password_hash
    varchar full_name
    enum role
    tinyint is_active
  }
  supplier_categories {
    int category_id PK
    varchar category_name UK
    varchar description
  }
  suppliers {
    int supplier_id PK
    varchar supplier_code UK
    int category_id FK
    varchar supplier_name
    varchar tax_code UK
    varchar email
    varchar phone
    varchar address
    varchar logo_url
    decimal credit_limit
    decimal avg_rating "cache"
    enum status
  }
  supplier_contacts {
    int contact_id PK
    int supplier_id FK
    varchar full_name
    varchar position
    varchar email
    varchar phone
    tinyint is_primary
  }
  supply_transactions {
    int transaction_id PK
    int supplier_id FK
    varchar invoice_number
    date transaction_date
    date due_date
    varchar description
    decimal total_amount
    decimal paid_amount
    decimal remaining_amount "generated"
    varchar payment_status "generated"
    varchar invoice_file_path
    int created_by FK
  }
  supplier_evaluations {
    int evaluation_id PK
    int supplier_id FK
    date evaluation_date
    tinyint quality_score
    tinyint delivery_score
    tinyint service_score
    decimal overall_score "generated"
    text comment
    int evaluated_by FK
  }
```

Cả 6 bảng đều có thêm `created_at` và `updated_at` (`DATETIME`, mặc định `CURRENT_TIMESTAMP`, `updated_at` tự đổi khi sửa dòng). Hai cột này không được lặp lại trong các bảng dưới đây.

## 4. Mô tả từng bảng

### 4.1 `users`: tài khoản đăng nhập

Chỉ chứa thông tin đăng nhập, không có chức vụ, phòng ban, email hay điện thoại, nên không trùng chủ đề Quản lý nhân viên của nhóm khác.

| Cột | Kiểu | Ràng buộc | Ý nghĩa |
|---|---|---|---|
| `user_id` | `INT UNSIGNED` | PK, `AUTO_INCREMENT` | Mã tài khoản |
| `username` | `VARCHAR(50)` | `NOT NULL`, `UNIQUE`, `CHECK` độ dài ≥ 3 | Tên đăng nhập, không phân biệt hoa thường |
| `password_hash` | `VARCHAR(255)` | `NOT NULL` | Kết quả `password_hash()`, kiểm tra bằng `password_verify()` |
| `full_name` | `VARCHAR(100)` | `NOT NULL` | Họ tên hiển thị |
| `role` | `ENUM('admin','staff')` | `NOT NULL`, mặc định `'staff'` | Vai trò |
| `is_active` | `TINYINT(1)` | `NOT NULL`, mặc định 1, `CHECK` thuộc {0,1} | 0 = khóa đăng nhập |

### 4.2 `supplier_categories`: nhóm nhà cung cấp

| Cột | Kiểu | Ràng buộc | Ý nghĩa |
|---|---|---|---|
| `category_id` | `INT UNSIGNED` | PK, `AUTO_INCREMENT` | Mã nhóm |
| `category_name` | `VARCHAR(100)` | `NOT NULL`, `UNIQUE` | Tên nhóm |
| `description` | `VARCHAR(255)` | `NULL` | Mô tả |
| `icon` | `VARCHAR(30)` | `NOT NULL`, mặc định `bi-tag` | Biểu tượng Bootstrap Icons của nhóm (chọn trong danh sách cố định) |

### 4.3 `suppliers`: hồ sơ nhà cung cấp

| Cột | Kiểu | Ràng buộc | Ý nghĩa |
|---|---|---|---|
| `supplier_id` | `INT UNSIGNED` | PK, `AUTO_INCREMENT` | Mã nội bộ |
| `supplier_code` | `VARCHAR(20)` | `NOT NULL`, `UNIQUE` | Mã hiển thị, ví dụ `NCC001` |
| `category_id` | `INT UNSIGNED` | `NOT NULL`, FK → `supplier_categories` | Thuộc nhóm nào |
| `supplier_name` | `VARCHAR(150)` | `NOT NULL` | Tên công ty |
| `tax_code` | `VARCHAR(14)` | `NOT NULL`, `UNIQUE`, `CHECK` khớp `^[0-9]{10}(-[0-9]{3})?$` | Mã số thuế: 10 số, hoặc 10 số-3 số cho chi nhánh |
| `email`, `phone`, `address` | `VARCHAR(100/20/255)` | `NULL` | Thông tin liên hệ chung |
| `logo_url` | `VARCHAR(255)` | `NULL` | Đường dẫn tương đối tới logo; `NULL` thì giao diện hiện chữ cái đầu |
| `credit_limit` | `DECIMAL(15,2)` | `NOT NULL`, mặc định 0, `CHECK` ≥ 0 | Hạn mức công nợ tối đa (VND) |
| `avg_rating` | `DECIMAL(3,2)` | `NULL`, `CHECK` `NULL` hoặc 1 đến 5 | Điểm trung bình, do trigger cập nhật; `NULL` = chưa có đánh giá |
| `status` | `ENUM('active','inactive')` | `NOT NULL`, mặc định `'active'` | Đang hợp tác hoặc ngừng hợp tác |

### 4.4 `supplier_contacts`: người liên hệ

| Cột | Kiểu | Ràng buộc | Ý nghĩa |
|---|---|---|---|
| `contact_id` | `INT UNSIGNED` | PK, `AUTO_INCREMENT` | Mã người liên hệ |
| `supplier_id` | `INT UNSIGNED` | `NOT NULL`, FK → `suppliers` | Thuộc nhà cung cấp nào |
| `full_name` | `VARCHAR(100)` | `NOT NULL` | Họ tên |
| `position` | `VARCHAR(100)` | `NULL` | Chức vụ |
| `email`, `phone` | `VARCHAR(100/20)` | `NULL`, `CHECK` phải có ít nhất một trong hai | Cách liên lạc |
| `is_primary` | `TINYINT(1)` | `NOT NULL`, mặc định 0, `CHECK` thuộc {0,1} | 1 = người liên hệ chính |

### 4.5 `supply_transactions`: giao dịch và công nợ

Mỗi dòng là một hóa đơn của nhà cung cấp.

| Cột | Kiểu | Ràng buộc | Ý nghĩa |
|---|---|---|---|
| `transaction_id` | `INT UNSIGNED` | PK, `AUTO_INCREMENT` | Mã giao dịch |
| `supplier_id` | `INT UNSIGNED` | `NOT NULL`, FK → `suppliers` | Nhà cung cấp |
| `invoice_number` | `VARCHAR(30)` | `NOT NULL`, `UNIQUE` cùng `supplier_id` | Số hóa đơn, trùng được giữa các nhà cung cấp khác nhau |
| `transaction_date` | `DATE` | `NOT NULL` | Ngày hóa đơn |
| `due_date` | `DATE` | `NOT NULL`, `CHECK` ≥ `transaction_date` | Hạn thanh toán |
| `description` | `VARCHAR(255)` | `NULL` | Nội dung giao dịch (cột thêm để giao diện có thông tin dễ đọc) |
| `total_amount` | `DECIMAL(15,2)` | `NOT NULL`, `CHECK` > 0 | Tổng tiền hóa đơn |
| `paid_amount` | `DECIMAL(15,2)` | `NOT NULL`, mặc định 0, `CHECK` từ 0 đến `total_amount` | Đã thanh toán (lũy kế) |
| `remaining_amount` | `DECIMAL(15,2)` | cột sinh `STORED` | `total_amount - paid_amount` |
| `payment_status` | `VARCHAR(10)` | cột sinh `STORED` | `unpaid`, `partial` hoặc `paid` |
| `invoice_file_path` | `VARCHAR(255)` | `NULL` | Đường dẫn tương đối tới file hóa đơn |
| `created_by` | `INT UNSIGNED` | `NOT NULL`, FK → `users` | Người nhập |

`payment_status` dùng `VARCHAR(10)` thay vì `ENUM` để giữ kiểu đơn giản nhất cho cột sinh, chạy được trên cả hai hệ quản trị mà không phải kiểm tra riêng hành vi `ENUM` của cột sinh.

### 4.6 `supplier_evaluations`: lịch sử đánh giá

| Cột | Kiểu | Ràng buộc | Ý nghĩa |
|---|---|---|---|
| `evaluation_id` | `INT UNSIGNED` | PK, `AUTO_INCREMENT` | Mã lần đánh giá |
| `supplier_id` | `INT UNSIGNED` | `NOT NULL`, FK → `suppliers` | Nhà cung cấp được đánh giá |
| `evaluation_date` | `DATE` | `NOT NULL` | Ngày đánh giá |
| `quality_score` | `TINYINT UNSIGNED` | `NOT NULL`, `CHECK` 1 đến 5 | Chất lượng |
| `delivery_score` | `TINYINT UNSIGNED` | `NOT NULL`, `CHECK` 1 đến 5 | Giao hàng |
| `service_score` | `TINYINT UNSIGNED` | `NOT NULL`, `CHECK` 1 đến 5 | Dịch vụ |
| `overall_score` | `DECIMAL(3,2)` | cột sinh `STORED` | Trung bình 3 tiêu chí |
| `comment` | `TEXT` | `NULL` | Nhận xét |
| `evaluated_by` | `INT UNSIGNED` | `NOT NULL`, FK → `users` | Người đánh giá |

## 5. Quan hệ và quy tắc ON DELETE / ON UPDATE

| # | Cha (1) → Con (N) | Khóa ngoại | ON DELETE | ON UPDATE | Hệ quả |
|---|---|---|---|---|---|
| 1 | `supplier_categories` → `suppliers` | `suppliers.category_id` | RESTRICT | CASCADE | Không xóa được nhóm đang có nhà cung cấp |
| 2 | `suppliers` → `supplier_contacts` | `supplier_contacts.supplier_id` | CASCADE | CASCADE | Xóa nhà cung cấp thì xóa luôn người liên hệ |
| 3 | `suppliers` → `supply_transactions` | `supply_transactions.supplier_id` | RESTRICT | CASCADE | Nhà cung cấp đã có giao dịch không xóa được, chuyển `status = 'inactive'` |
| 4 | `suppliers` → `supplier_evaluations` | `supplier_evaluations.supplier_id` | CASCADE | CASCADE | Xóa nhà cung cấp thì xóa luôn đánh giá |
| 5 | `users` → `supply_transactions` | `supply_transactions.created_by` | RESTRICT | CASCADE | Người đã nhập giao dịch không xóa được, khóa bằng `is_active = 0` |
| 6 | `users` → `supplier_evaluations` | `supplier_evaluations.evaluated_by` | RESTRICT | CASCADE | Như trên |

Tất cả khóa ngoại đều `NOT NULL`. `ON UPDATE CASCADE` chỉ là lưới an toàn vì khóa chính tự tăng không đổi. Không có khóa ngoại nào giữa các bảng chi tiết với nhau.

Hệ quả cho chức năng Xóa:

- Nhà cung cấp chưa có giao dịch: xóa được, kéo theo người liên hệ và đánh giá.
- Nhà cung cấp đã có giao dịch: DB từ chối xóa, giao diện thay bằng nút "Ngừng hợp tác".
- Nhóm đang được dùng, người dùng đã có lịch sử: DB từ chối xóa.

## 6. Ràng buộc nghiệp vụ

| Bảng | Ràng buộc | Nơi thi hành |
|---|---|---|
| `users` | `username` duy nhất, từ 3 ký tự; `role` thuộc enum; `is_active` thuộc {0,1} | DB |
| `supplier_categories` | Tên nhóm duy nhất | DB |
| `suppliers` | Mã và mã số thuế duy nhất; mã số thuế đúng định dạng; `credit_limit` ≥ 0; `avg_rating` là `NULL` hoặc 1 đến 5; phải có nhóm | DB |
| `suppliers` | Chỉ admin được đổi `credit_limit` | PHP |
| `supplier_contacts` | Có ít nhất email hoặc điện thoại; `is_primary` thuộc {0,1} | DB |
| `supplier_contacts` | Mỗi nhà cung cấp tối đa một người liên hệ chính | PHP |
| `supply_transactions` | Số hóa đơn duy nhất trong một nhà cung cấp; `total_amount` > 0; 0 ≤ `paid_amount` ≤ `total_amount`; hạn thanh toán không sớm hơn ngày giao dịch | DB |
| `supply_transactions` | Cảnh báo hoặc chặn khi tổng công nợ vượt `credit_limit` lúc thêm hóa đơn | PHP |
| `supplier_evaluations` | Ba điểm đều từ 1 đến 5; bắt buộc có người đánh giá | DB |

Ghi chú kỹ thuật:

- "Tối đa một người liên hệ chính" cần ràng buộc kiểu partial unique index mà MySQL không có. Cách dùng cột sinh kèm `UNIQUE` xung đột với `ON UPDATE CASCADE` của khóa ngoại (theo tài liệu MySQL, khóa ngoại trên cột nền của cột sinh `STORED` không được dùng `ON UPDATE CASCADE`), nên chốt ở PHP trong một transaction.
- Theo tài liệu MySQL 8, `CHECK` không được tham chiếu cột đang dùng trong hành động tham chiếu của khóa ngoại. Thiết kế đã tránh: không có `CHECK` nào dùng `category_id`, `supplier_id`, `created_by` hay `evaluated_by`. Khi sửa schema sau này cần giữ nguyên điều này.
- `CHECK` chỉ có hiệu lực từ MySQL 8.0.16 và MariaDB 10.2.1. Trên MySQL 5.7 chúng bị bỏ qua âm thầm, nên PHP vẫn phải kiểm tra dữ liệu đầu vào.
- Tên ràng buộc `CHECK` và khóa ngoại phải duy nhất trong cả database (MySQL yêu cầu), nên đều có tiền tố tên bảng.

## 7. Chỉ mục

| Bảng | Chỉ mục | Phục vụ |
|---|---|---|
| `users` | PK; `uq_users_username` | Đăng nhập theo tên |
| `supplier_categories` | PK; `uq_supplier_categories_name` | Chống trùng tên nhóm |
| `suppliers` | PK; `uq_suppliers_code`; `uq_suppliers_tax_code` | Tra theo mã, chống trùng |
| `suppliers` | `idx_suppliers_category` | Khóa ngoại, lọc theo nhóm, biểu đồ công nợ theo nhóm |
| `suppliers` | `idx_suppliers_name` | Sắp xếp danh sách theo tên, tìm theo tiền tố |
| `supplier_contacts` | `idx_contacts_supplier_primary (supplier_id, is_primary)` | Khóa ngoại và lấy người liên hệ chính |
| `supply_transactions` | `uq_transactions_supplier_invoice (supplier_id, invoice_number)` | Chống trùng hóa đơn, đồng thời là chỉ mục cho khóa ngoại `supplier_id` và lịch sử giao dịch của một nhà cung cấp |
| `supply_transactions` | `idx_transactions_status_due (payment_status, due_date)` | Danh sách nợ chưa trả theo hạn, hóa đơn quá hạn, phân tích tuổi nợ |
| `supply_transactions` | `idx_transactions_date (transaction_date)` | Biểu đồ theo tháng, lọc khoảng ngày |
| `supply_transactions` | `idx_transactions_created_by` | Khóa ngoại |
| `supplier_evaluations` | `idx_evaluations_supplier_date (supplier_id, evaluation_date)` | Khóa ngoại, lịch sử đánh giá theo ngày, phép `AVG` của trigger |
| `supplier_evaluations` | `idx_evaluations_evaluated_by` | Khóa ngoại |

Cố ý không đánh chỉ mục `suppliers.status` vì chỉ có 2 giá trị, độ chọn lọc thấp. Tìm kiếm `LIKE '%từ khóa%'` không dùng được chỉ mục B-tree; với vài nghìn dòng vẫn đủ nhanh, nếu cần thì thêm `FULLTEXT` sau.

## 8. Cách tính

### 8.1 Điểm của một lần đánh giá

`overall_score = ROUND((quality_score + delivery_score + service_score) / 3, 2)`

Ba tiêu chí trọng số bằng nhau, DB tự tính (cột sinh). Ví dụ 5, 4, 4 cho 4.33.

### 8.2 Điểm trung bình của nhà cung cấp

`suppliers.avg_rating = ROUND(AVG(overall_score), 2)` trên mọi lần đánh giá của nhà cung cấp đó, `NULL` khi chưa có lần nào.

- NCC001 có hai lần 4.33 và 4.67, trung bình 4.50.
- NCC005 có 4.00 và 4.67, trung bình đúng 4.335 và được làm tròn lên thành 4.34 (làm tròn half-up trên số thập phân chính xác).
- Có hai lần làm tròn (mỗi lần đánh giá, rồi đến trung bình), nên kết quả có thể lệch tối đa 0.01 so với trung bình của ba tiêu chí tính thẳng. Dùng đúng công thức này ở mọi nơi (giao diện, báo cáo) để các con số khớp nhau.

Ba trigger giữ cột này luôn khớp:

| Trigger | Khi nào | Cập nhật |
|---|---|---|
| `trg_evaluations_after_insert` | Thêm đánh giá | Nhà cung cấp của dòng mới |
| `trg_evaluations_after_update` | Sửa đánh giá | Nhà cung cấp cũ và mới (phòng khi đổi nhà cung cấp) |
| `trg_evaluations_after_delete` | Xóa đánh giá | Nhà cung cấp của dòng bị xóa |

Mỗi trigger chỉ có một câu `UPDATE` nên file SQL không cần `DELIMITER`. Câu lệnh có `updated_at = updated_at` để việc cập nhật điểm không làm đổi ngày sửa hồ sơ. Xóa nhà cung cấp kéo theo xóa đánh giá bằng `CASCADE` thì trigger không chạy (InnoDB không kích hoạt trigger cho hành động khóa ngoại), nhưng khi đó dòng nhà cung cấp cũng bị xóa nên không có gì sai lệch.

### 8.3 Công nợ còn lại

- Một hóa đơn: `remaining_amount = total_amount - paid_amount` (cột sinh, luôn đúng).
- Một nhà cung cấp: `SUM(remaining_amount)` trên mọi hóa đơn của nó. Hóa đơn đã trả đủ có còn lại bằng 0 nên không cần lọc.
- Hạn mức còn lại: `credit_limit - SUM(remaining_amount)`. Vượt hạn mức khi công nợ lớn hơn `credit_limit`. `credit_limit = 0` nghĩa là chưa cấp hạn mức, mọi khoản nợ đều bị coi là vượt.
- Mức sử dụng hạn mức (%): công nợ chia `credit_limit` nhân 100, chỉ tính khi `credit_limit > 0`.

### 8.4 Trạng thái thanh toán và quá hạn

`payment_status` (cột sinh, chỉ dựa vào số tiền):

| Điều kiện | Giá trị |
|---|---|
| `paid_amount = 0` | `unpaid` |
| `paid_amount >= total_amount` | `paid` |
| còn lại | `partial` |

"Quá hạn" không lưu vì phụ thuộc ngày hiện tại. View `v_supply_transactions` thêm ba cột:

- `is_overdue`: 1 khi `remaining_amount > 0` và `due_date < CURDATE()`.
- `days_overdue`: số ngày trễ, 0 nếu chưa quá hạn.
- `display_status`: `overdue`, `unpaid`, `partial` hoặc `paid` (để hiện nhãn trên giao diện).

Phân tích tuổi nợ: gom `days_overdue` thành các nhóm 1-30, 31-60, 61-90, trên 90 ngày, xem câu truy vấn mẫu cuối file SQL.

## 9. Phân quyền (kiểm tra ở PHP)

| Chức năng | admin | staff |
|---|---|---|
| Đăng nhập, xem danh sách, chi tiết, dashboard, xuất file | có | có |
| Thêm, sửa nhà cung cấp, nhóm, người liên hệ, giao dịch, đánh giá | có | có |
| Đổi `credit_limit` | có | không |
| Xóa bất kỳ bản ghi | có | không |

Chưa chốt: staff có được đổi `status` (ngừng hợp tác) hay không. Bạn chỉ nêu "Xóa" và "đổi hạn mức" là quyền riêng của admin, nên mặc định staff được đổi `status`; sẽ hỏi lại ở giai đoạn 2.

## 10. Giới hạn của thiết kế

1. **Không có lịch sử từng lần thanh toán.** `paid_amount` là số lũy kế: không biết ngày trả, phương thức, không hoàn tác được một lần trả. Biểu đồ "tiền đã trả theo tháng" chỉ xấp xỉ theo `transaction_date`. Khắc phục bằng một bảng `supplier_payments` (nằm ngoài phạm vi hiện tại).
2. **Hóa đơn không có dòng hàng.** Mỗi hóa đơn chỉ có tổng tiền, không phân tích theo mặt hàng (đúng yêu cầu, vì `products` thuộc nhóm khác).
3. **`avg_rating` là dữ liệu dẫn xuất lưu sẵn.** Trigger giữ khớp, nhưng nếu import dữ liệu khi trigger bị tắt (ví dụ `mysqldump --skip-triggers`) thì phải kiểm tra bằng câu truy vấn (1) cuối file SQL rồi cập nhật lại các dòng bị lệch.
4. **Không có nhật ký thay đổi.** Chỉ lưu `created_by` ở giao dịch và `evaluated_by` ở đánh giá; không biết ai đã sửa `credit_limit` hay đổi trạng thái.
5. **Phân quyền chỉ ở tầng PHP.** Ai vào thẳng MySQL (phpMyAdmin) vẫn xóa được mọi thứ.
6. **Mỗi nhà cung cấp chỉ thuộc một nhóm** (quan hệ 1-N). Muốn nhiều nhóm cần thêm bảng nối N-N.
7. **Một loại tiền (VND).** Không có tỷ giá.
8. **Đánh giá không gắn với hóa đơn cụ thể** (quyết định đã chốt).
9. **`users` tối giản.** Chưa có đổi mật khẩu, khóa sau nhiều lần đăng nhập sai, thời điểm đăng nhập cuối, và không liên kết với nhân viên.
10. **Một số ràng buộc nằm ở PHP** (một người liên hệ chính, cảnh báo vượt hạn mức) vì MySQL không biểu diễn được hoặc cần truy vấn chéo bảng.

## 11. Dữ liệu mẫu

| Bảng | Số dòng | Nội dung |
|---|---|---|
| `users` | 4 | 1 admin, 3 staff (1 người đã khóa nhưng còn lịch sử, dùng để minh họa khóa ngoại `RESTRICT`) |
| `supplier_categories` | 8 | Nhóm 8 chưa có nhà cung cấp nào, dùng để thử xóa nhóm |
| `suppliers` | 15 | 13 đang hợp tác (hạn mức từ 50 triệu đến 500 triệu), 1 ngừng hợp tác, 1 mới tạo chưa có giao dịch (thử xóa) |
| `supplier_contacts` | 26 | 1 đến 3 người mỗi nhà cung cấp, đúng một người liên hệ chính |
| `supply_transactions` | 41 | 19 đã trả đủ, 8 trả một phần, 14 chưa trả; trong đó 10 hóa đơn quá hạn từ 5 đến 105 ngày; NCC006 vượt hạn mức |
| `supplier_evaluations` | 25 | Điểm từ 2.00 đến 5.00, có nhận xét tiếng Việt |

Tài khoản demo ghi ở phần đầu file SQL. Dữ liệu là dữ liệu giả; email dùng miền `example.com`. Ngày tính tương đối từ `CURDATE()` nên số liệu quá hạn đúng ngay sau khi import và sẽ dịch dần theo thời gian.

Giá trị kỳ vọng sau khi import (để đối chiếu):

| Chỉ số | Giá trị |
|---|---|
| Tổng công nợ còn lại | 1.358.850.000 |
| Số hóa đơn theo `payment_status` | 14 `unpaid`, 8 `partial`, 19 `paid` |
| Ngay sau import: hóa đơn quá hạn | 10 hóa đơn, tổng 615.300.000, trễ nhất 105 ngày |
| Nhà cung cấp vượt hạn mức | Chỉ NCC006 (công nợ 62.500.000, hạn mức 50.000.000) |

`avg_rating` kỳ vọng:

| NCC001 | NCC002 | NCC003 | NCC004 | NCC005 | NCC006 | NCC007 | NCC008 |
|---|---|---|---|---|---|---|---|
| 4.50 | 3.50 | 4.67 | 4.22 | 4.34 | 2.83 | 4.00 | 4.84 |

| NCC009 | NCC010 | NCC011 | NCC012 | NCC013 | NCC014 | NCC015 |
|---|---|---|---|---|---|---|
| 4.33 | 3.67 | 3.17 | 4.67 | 4.67 | 2.00 | `NULL` |

## 12. Cách import

- phpMyAdmin: Import, chọn `database/supplier_srm.sql`.
- Dòng lệnh: `mysql -u root -p < database/supplier_srm.sql`.

File tự tạo database `supplier_srm`, xóa và tạo lại 6 bảng mỗi lần chạy (nên cẩn thận nếu đã có dữ liệu thật).

## 13. Kiểm chứng

Đã chạy thử trên **MySQL 8.0.46** (Docker, `utf8mb4_unicode_ci`):

- Import file `database/supplier_srm.sql` không có lỗi nào.
- Số dòng từng bảng đúng (4, 8, 15, 26, 41, 25); `avg_rating` do trigger điền khớp bảng kỳ vọng ở mục 11 cho cả 15 nhà cung cấp (kể cả 4.34 của NCC005 do làm tròn half-up và `NULL` của NCC015).
- Các tổng ở mục 11 đúng: công nợ 1.358.850.000, 14/8/19 hóa đơn theo `payment_status`, 10 hóa đơn quá hạn tổng 615.300.000, trễ nhất 105 ngày.
- 3 trigger, 13 ràng buộc `CHECK` và 6 khóa ngoại tồn tại đúng quy tắc ON DELETE / ON UPDATE.
- 14 trường hợp vi phạm bị MySQL từ chối đúng mã lỗi (1451, 1452, 1062, 3819); 2 trường hợp hợp lệ (cùng số hóa đơn ở nhà cung cấp khác, mã số thuế chi nhánh) được chấp nhận.
- Trigger đúng khi thêm, sửa, đổi nhà cung cấp và xóa đánh giá; `updated_at` của nhà cung cấp không đổi khi trigger cập nhật điểm; xóa nhà cung cấp kéo theo xóa người liên hệ.
- Tìm kiếm tiếng Việt: `utf8mb4_unicode_ci` bỏ qua dấu thanh (a = á = ạ) nhưng coi `Đ` khác `D`, nên website đổi `Đ/đ` thành `D/d` ở cả từ khóa lẫn cột khi tìm kiếm.
- Website và bộ kiểm thử tích hợp (`tests/api_test.php`, 177 kiểm tra) chạy trên PHP 8.3 + MySQL 8.0.46, cả với database tạo mới hoàn toàn bằng `docker compose`.

Ngoài ra đã sinh 4 mã băm bcrypt (cost 10) bằng cài đặt bcrypt tự viết và đối chiếu với 6 vector kiểm thử đã biết, nên `password_verify()` của PHP chấp nhận được (website đăng nhập được bằng các tài khoản demo).

**Chưa làm:** chạy thử trên MariaDB (XAMPP). File được viết để tương thích MariaDB 10.4+ nhưng chưa kiểm chứng. Nếu import báo lỗi, gửi lại nguyên văn thông báo lỗi để sửa.
## 14. Việc tiếp theo

Giai đoạn 2 đến 4 đã làm xong (xem 2026-10-26-supplier-srm-web-app-design.md). Việc có thể làm tiếp: bảng `supplier_payments` để lưu từng lần thanh toán, nhật ký đổi hạn mức, khóa đăng nhập theo IP trong CSDL.
