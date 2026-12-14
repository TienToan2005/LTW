-- =====================================================================
--  SUPPLIER SRM - Quản lý quan hệ nhà cung cấp (BT3, môn Lập trình web)
--
--  Cơ sở dữ liệu : supplier_srm  (InnoDB, utf8mb4_unicode_ci)
--  Nhắm tới      : MySQL 8.0.16+ (chuẩn tham chiếu) và MariaDB 10.4+ (XAMPP).
--                  CHECK cần MySQL 8.0.16+ hoặc MariaDB 10.2.1+ mới có hiệu lực.
--  Đã chạy thử   : MySQL 8.0.46, import không lỗi; ràng buộc CHECK, khóa ngoại,
--                  trigger và view đều hoạt động đúng. Chưa chạy thử trên MariaDB;
--                  nếu import báo lỗi, hãy gửi lại nguyên văn thông báo lỗi để sửa.
--  Gồm           : 6 bảng, 3 trigger (cập nhật suppliers.avg_rating),
--                  1 view (v_supply_transactions), dữ liệu mẫu tiếng Việt.
--
--  Cách dùng
--    - phpMyAdmin : Import > chọn file này > Thực hiện
--    - Dòng lệnh  : mysql -u root -p < supplier_srm.sql
--
--  CẢNH BÁO: chạy lại file sẽ XÓA 6 bảng rồi tạo lại và nạp lại dữ liệu mẫu.
--
--  Tài khoản demo (mật khẩu được băm bcrypt trong phần dữ liệu mẫu):
--      admin      / Admin@123   vai trò admin
--      nhanvien1  / Staff@123   vai trò staff
--      nhanvien2  / Staff@123   vai trò staff
--      nhanvien3  / Staff@123   vai trò staff, đã khóa (is_active = 0)
--  Hãy đổi mật khẩu trước khi triển khai thật.
--
--  Dữ liệu mẫu là dữ liệu giả: tên công ty, mã số thuế, số điện thoại, email
--  (miền example.com) không thuộc doanh nghiệp hay cá nhân có thật. Các ngày
--  trong dữ liệu mẫu tính tương đối từ CURDATE() lúc import, nên luôn có hóa
--  đơn quá hạn, sắp đến hạn và đã thanh toán dù bạn import vào thời điểm nào.
-- =====================================================================

SET NAMES utf8mb4;
-- Dữ liệu mẫu tính ngày tương đối từ CURDATE(); đặt múi giờ Việt Nam để khớp với ứng dụng (MySQL trong Docker mặc định UTC).
SET time_zone = '+07:00';

CREATE DATABASE IF NOT EXISTS supplier_srm
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE supplier_srm;

-- ---------------------------------------------------------------------
-- 0. Dọn dẹp: xóa view và các bảng con trước, bảng cha sau
-- ---------------------------------------------------------------------
DROP VIEW  IF EXISTS v_supply_transactions;
DROP TABLE IF EXISTS supplier_evaluations;
DROP TABLE IF EXISTS supply_transactions;
DROP TABLE IF EXISTS supplier_contacts;
DROP TABLE IF EXISTS suppliers;
DROP TABLE IF EXISTS supplier_categories;
DROP TABLE IF EXISTS users;

-- ---------------------------------------------------------------------
-- 1. users - tài khoản đăng nhập (gọn nhẹ, không chứa thông tin nhân sự)
-- ---------------------------------------------------------------------
CREATE TABLE users (
  user_id        INT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT 'Mã tài khoản',
  username       VARCHAR(50)  NOT NULL COMMENT 'Tên đăng nhập, duy nhất (không phân biệt hoa thường)',
  password_hash  VARCHAR(255) NOT NULL COMMENT 'Mật khẩu đã băm bằng password_hash() của PHP',
  full_name      VARCHAR(100) NOT NULL COMMENT 'Họ tên hiển thị',
  role           ENUM('admin','staff') NOT NULL DEFAULT 'staff' COMMENT 'admin: toàn quyền; staff: không được xóa, không được đổi hạn mức nợ',
  is_active      TINYINT(1)   NOT NULL DEFAULT 1 COMMENT '1 = được đăng nhập, 0 = đã khóa',
  created_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'Ngày tạo',
  updated_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT 'Lần sửa gần nhất',
  PRIMARY KEY (user_id),
  UNIQUE KEY uq_users_username (username),
  CONSTRAINT chk_users_username  CHECK (CHAR_LENGTH(username) >= 3),
  CONSTRAINT chk_users_is_active CHECK (is_active IN (0, 1))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Tài khoản đăng nhập và phân quyền';

-- ---------------------------------------------------------------------
-- 2. supplier_categories - nhóm / phân loại nhà cung cấp
-- ---------------------------------------------------------------------
CREATE TABLE supplier_categories (
  category_id    INT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT 'Mã nhóm',
  category_name  VARCHAR(100) NOT NULL COMMENT 'Tên nhóm, duy nhất',
  description    VARCHAR(255) NULL COMMENT 'Mô tả nhóm',
  icon           VARCHAR(30)  NOT NULL DEFAULT 'bi-tag' COMMENT 'Biểu tượng của nhóm: tên icon Bootstrap Icons, ví dụ bi-truck',
  created_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'Ngày tạo',
  updated_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT 'Lần sửa gần nhất',
  PRIMARY KEY (category_id),
  UNIQUE KEY uq_supplier_categories_name (category_name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Nhóm / phân loại nhà cung cấp';

-- ---------------------------------------------------------------------
-- 3. suppliers - hồ sơ nhà cung cấp (bảng trung tâm)
-- ---------------------------------------------------------------------
CREATE TABLE suppliers (
  supplier_id    INT UNSIGNED  NOT NULL AUTO_INCREMENT COMMENT 'Mã nội bộ',
  supplier_code  VARCHAR(20)   NOT NULL COMMENT 'Mã nhà cung cấp, ví dụ NCC001, duy nhất',
  category_id    INT UNSIGNED  NOT NULL COMMENT 'Thuộc nhóm nào (FK -> supplier_categories)',
  supplier_name  VARCHAR(150)  NOT NULL COMMENT 'Tên công ty / nhà cung cấp',
  tax_code       VARCHAR(14)   NOT NULL COMMENT 'Mã số thuế: 10 số, hoặc 10 số-3 số cho chi nhánh; duy nhất',
  email          VARCHAR(100)  NULL COMMENT 'Email liên hệ chung',
  phone          VARCHAR(20)   NULL COMMENT 'Điện thoại liên hệ chung',
  address        VARCHAR(255)  NULL COMMENT 'Địa chỉ',
  logo_url       VARCHAR(255)  NULL COMMENT 'Đường dẫn tương đối tới logo; NULL thì giao diện hiện chữ cái đầu',
  credit_limit   DECIMAL(15,2) NOT NULL DEFAULT 0.00 COMMENT 'Hạn mức công nợ tối đa (VND); chỉ admin được đổi',
  avg_rating     DECIMAL(3,2)  NULL DEFAULT NULL COMMENT 'Điểm đánh giá trung bình 1-5 (cache do trigger cập nhật); NULL = chưa có đánh giá',
  status         ENUM('active','inactive') NOT NULL DEFAULT 'active' COMMENT 'active: đang hợp tác; inactive: ngừng hợp tác',
  created_at     DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'Ngày tạo',
  updated_at     DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT 'Lần sửa hồ sơ gần nhất',
  PRIMARY KEY (supplier_id),
  UNIQUE KEY uq_suppliers_code (supplier_code),
  UNIQUE KEY uq_suppliers_tax_code (tax_code),
  KEY idx_suppliers_category (category_id),
  KEY idx_suppliers_name (supplier_name),
  CONSTRAINT fk_suppliers_category
    FOREIGN KEY (category_id) REFERENCES supplier_categories (category_id)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT chk_suppliers_tax_code     CHECK (tax_code REGEXP '^[0-9]{10}(-[0-9]{3})?$'),
  CONSTRAINT chk_suppliers_credit_limit CHECK (credit_limit >= 0),
  CONSTRAINT chk_suppliers_avg_rating   CHECK (avg_rating IS NULL OR avg_rating BETWEEN 1 AND 5)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Hồ sơ nhà cung cấp';

-- ---------------------------------------------------------------------
-- 4. supplier_contacts - nhiều người liên hệ cho mỗi nhà cung cấp
-- ---------------------------------------------------------------------
CREATE TABLE supplier_contacts (
  contact_id   INT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT 'Mã người liên hệ',
  supplier_id  INT UNSIGNED NOT NULL COMMENT 'Thuộc nhà cung cấp nào (FK -> suppliers)',
  full_name    VARCHAR(100) NOT NULL COMMENT 'Họ tên người liên hệ',
  position     VARCHAR(100) NULL COMMENT 'Chức vụ',
  email        VARCHAR(100) NULL COMMENT 'Email',
  phone        VARCHAR(20)  NULL COMMENT 'Điện thoại',
  is_primary   TINYINT(1)   NOT NULL DEFAULT 0 COMMENT '1 = người liên hệ chính (mỗi nhà cung cấp tối đa 1, do PHP kiểm soát)',
  created_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'Ngày tạo',
  updated_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT 'Lần sửa gần nhất',
  PRIMARY KEY (contact_id),
  KEY idx_contacts_supplier_primary (supplier_id, is_primary),
  CONSTRAINT fk_contacts_supplier
    FOREIGN KEY (supplier_id) REFERENCES suppliers (supplier_id)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT chk_contacts_reachable  CHECK (email IS NOT NULL OR phone IS NOT NULL),
  CONSTRAINT chk_contacts_is_primary CHECK (is_primary IN (0, 1))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Người liên hệ của nhà cung cấp';

-- ---------------------------------------------------------------------
-- 5. supply_transactions - lịch sử giao dịch và công nợ
-- ---------------------------------------------------------------------
CREATE TABLE supply_transactions (
  transaction_id     INT UNSIGNED  NOT NULL AUTO_INCREMENT COMMENT 'Mã giao dịch',
  supplier_id        INT UNSIGNED  NOT NULL COMMENT 'Nhà cung cấp (FK -> suppliers)',
  invoice_number     VARCHAR(30)   NOT NULL COMMENT 'Số hóa đơn; duy nhất trong phạm vi một nhà cung cấp',
  transaction_date   DATE          NOT NULL COMMENT 'Ngày giao dịch / ngày hóa đơn',
  due_date           DATE          NOT NULL COMMENT 'Hạn thanh toán, không sớm hơn ngày giao dịch',
  description        VARCHAR(255)  NULL COMMENT 'Nội dung giao dịch',
  total_amount       DECIMAL(15,2) NOT NULL COMMENT 'Tổng tiền hóa đơn (VND), lớn hơn 0',
  paid_amount        DECIMAL(15,2) NOT NULL DEFAULT 0.00 COMMENT 'Số tiền đã thanh toán (lũy kế), từ 0 đến total_amount',
  remaining_amount   DECIMAL(15,2) GENERATED ALWAYS AS (total_amount - paid_amount) STORED COMMENT 'Công nợ còn lại = total_amount - paid_amount (DB tự tính)',
  payment_status     VARCHAR(10)   GENERATED ALWAYS AS (
                       CASE
                         WHEN paid_amount = 0 THEN 'unpaid'
                         WHEN paid_amount >= total_amount THEN 'paid'
                         ELSE 'partial'
                       END
                     ) STORED COMMENT 'Tự tính: unpaid / partial / paid. Quá hạn xem view v_supply_transactions',
  invoice_file_path  VARCHAR(255)  NULL COMMENT 'Đường dẫn tương đối tới file hóa đơn đã tải lên',
  created_by         INT UNSIGNED  NOT NULL COMMENT 'Người nhập giao dịch (FK -> users)',
  created_at         DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'Ngày tạo',
  updated_at         DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT 'Lần sửa gần nhất',
  PRIMARY KEY (transaction_id),
  UNIQUE KEY uq_transactions_supplier_invoice (supplier_id, invoice_number),
  KEY idx_transactions_status_due (payment_status, due_date),
  KEY idx_transactions_date (transaction_date),
  KEY idx_transactions_created_by (created_by),
  CONSTRAINT fk_transactions_supplier
    FOREIGN KEY (supplier_id) REFERENCES suppliers (supplier_id)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT fk_transactions_created_by
    FOREIGN KEY (created_by) REFERENCES users (user_id)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT chk_transactions_total CHECK (total_amount > 0),
  CONSTRAINT chk_transactions_paid  CHECK (paid_amount >= 0 AND paid_amount <= total_amount),
  CONSTRAINT chk_transactions_due   CHECK (due_date >= transaction_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Giao dịch với nhà cung cấp và công nợ phải trả';

-- ---------------------------------------------------------------------
-- 6. supplier_evaluations - lịch sử đánh giá nhà cung cấp (thang 1-5 sao)
-- ---------------------------------------------------------------------
CREATE TABLE supplier_evaluations (
  evaluation_id    INT UNSIGNED     NOT NULL AUTO_INCREMENT COMMENT 'Mã lần đánh giá',
  supplier_id      INT UNSIGNED     NOT NULL COMMENT 'Nhà cung cấp được đánh giá (FK -> suppliers)',
  evaluation_date  DATE             NOT NULL COMMENT 'Ngày đánh giá',
  quality_score    TINYINT UNSIGNED NOT NULL COMMENT 'Chất lượng hàng hóa / dịch vụ, 1-5 sao',
  delivery_score   TINYINT UNSIGNED NOT NULL COMMENT 'Giao hàng đúng hẹn, 1-5 sao',
  service_score    TINYINT UNSIGNED NOT NULL COMMENT 'Dịch vụ và hỗ trợ, 1-5 sao',
  overall_score    DECIMAL(3,2) GENERATED ALWAYS AS (ROUND((quality_score + delivery_score + service_score) / 3, 2)) STORED COMMENT 'Điểm lần đánh giá = trung bình 3 tiêu chí (DB tự tính)',
  comment          TEXT             NULL COMMENT 'Nhận xét',
  evaluated_by     INT UNSIGNED     NOT NULL COMMENT 'Người đánh giá (FK -> users)',
  created_at       DATETIME         NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'Ngày tạo',
  updated_at       DATETIME         NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT 'Lần sửa gần nhất',
  PRIMARY KEY (evaluation_id),
  KEY idx_evaluations_supplier_date (supplier_id, evaluation_date),
  KEY idx_evaluations_evaluated_by (evaluated_by),
  CONSTRAINT fk_evaluations_supplier
    FOREIGN KEY (supplier_id) REFERENCES suppliers (supplier_id)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_evaluations_evaluated_by
    FOREIGN KEY (evaluated_by) REFERENCES users (user_id)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT chk_evaluations_quality  CHECK (quality_score  BETWEEN 1 AND 5),
  CONSTRAINT chk_evaluations_delivery CHECK (delivery_score BETWEEN 1 AND 5),
  CONSTRAINT chk_evaluations_service  CHECK (service_score  BETWEEN 1 AND 5)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Lịch sử đánh giá nhà cung cấp';

-- ---------------------------------------------------------------------
-- 7. Trigger: giữ suppliers.avg_rating luôn khớp với supplier_evaluations
--    avg_rating = ROUND(AVG(overall_score), 2); NULL khi chưa có đánh giá nào.
--    Mỗi trigger chỉ có MỘT câu lệnh nên không cần DELIMITER.
--    "updated_at = updated_at" để việc cập nhật điểm không làm đổi ngày sửa hồ sơ.
-- ---------------------------------------------------------------------
CREATE TRIGGER trg_evaluations_after_insert
AFTER INSERT ON supplier_evaluations
FOR EACH ROW
  UPDATE suppliers AS s
     SET s.avg_rating = (SELECT ROUND(AVG(e.overall_score), 2)
                           FROM supplier_evaluations AS e
                          WHERE e.supplier_id = s.supplier_id),
         s.updated_at = s.updated_at
   WHERE s.supplier_id = NEW.supplier_id;

CREATE TRIGGER trg_evaluations_after_update
AFTER UPDATE ON supplier_evaluations
FOR EACH ROW
  UPDATE suppliers AS s
     SET s.avg_rating = (SELECT ROUND(AVG(e.overall_score), 2)
                           FROM supplier_evaluations AS e
                          WHERE e.supplier_id = s.supplier_id),
         s.updated_at = s.updated_at
   WHERE s.supplier_id IN (OLD.supplier_id, NEW.supplier_id);

CREATE TRIGGER trg_evaluations_after_delete
AFTER DELETE ON supplier_evaluations
FOR EACH ROW
  UPDATE suppliers AS s
     SET s.avg_rating = (SELECT ROUND(AVG(e.overall_score), 2)
                           FROM supplier_evaluations AS e
                          WHERE e.supplier_id = s.supplier_id),
         s.updated_at = s.updated_at
   WHERE s.supplier_id = OLD.supplier_id;

-- ---------------------------------------------------------------------
-- 8. View: trạng thái "quá hạn" phụ thuộc ngày hiện tại nên không thể nằm
--    trong cột sinh (cột sinh không được dùng CURDATE()). Tính tại đây.
--    display_status: overdue / unpaid / partial / paid
-- ---------------------------------------------------------------------
CREATE VIEW v_supply_transactions AS
SELECT
  t.transaction_id,
  t.supplier_id,
  s.supplier_code,
  s.supplier_name,
  t.invoice_number,
  t.transaction_date,
  t.due_date,
  t.description,
  t.total_amount,
  t.paid_amount,
  t.remaining_amount,
  t.payment_status,
  CASE WHEN t.remaining_amount > 0 AND t.due_date < CURDATE() THEN 1 ELSE 0 END AS is_overdue,
  CASE WHEN t.remaining_amount > 0 AND t.due_date < CURDATE()
       THEN DATEDIFF(CURDATE(), t.due_date) ELSE 0 END AS days_overdue,
  CASE WHEN t.remaining_amount > 0 AND t.due_date < CURDATE()
       THEN 'overdue' ELSE t.payment_status END AS display_status,
  t.invoice_file_path,
  t.created_by,
  t.created_at,
  t.updated_at
FROM supply_transactions AS t
JOIN suppliers AS s ON s.supplier_id = t.supplier_id;

-- =====================================================================
-- DỮ LIỆU MẪU
-- Thứ tự nạp: users -> supplier_categories -> suppliers -> supplier_contacts
--             -> supply_transactions -> supplier_evaluations
-- (nạp supplier_evaluations sau cùng để trigger tự điền suppliers.avg_rating)
-- =====================================================================

-- users (4)
INSERT INTO users (user_id, username, password_hash, full_name, role, is_active) VALUES
  (1, 'admin', '$2y$10$YMAaFeIGvQ369WRbmn631eLbvSMV5g1Ev7w8pDzrpfcz6ytlRW5Ru', 'Nguyễn Hoàng Long', 'admin', 1),
  (2, 'nhanvien1', '$2y$10$6Gp96oYoSHEpvvNZDoTKnOvCJ7CYazamd8lo09hC64RByuKTC/eiC', 'Lê Thị Thu Hà', 'staff', 1),
  (3, 'nhanvien2', '$2y$10$7ZJCK4LZHB3CdTAiUxC.2.H2czuiembcpr0dFIIhyGYHjwRNB6l7u', 'Phạm Văn Đức', 'staff', 1),
  (4, 'nhanvien3', '$2y$10$Tcj0foVTnJIa6J7KJZ/LXe.yU9W02U1CU.VXfZx2.z2euSVSvOfQq', 'Võ Thanh Tùng', 'staff', 0);

-- supplier_categories (8)
INSERT INTO supplier_categories (category_id, category_name, description, icon) VALUES
  (1, 'Nguyên vật liệu sản xuất', 'Nguyên liệu thô, phụ liệu và vật tư đầu vào cho sản xuất', 'bi-bricks'),
  (2, 'Thiết bị và máy móc', 'Máy móc, thiết bị điện, cơ khí và phụ tùng thay thế', 'bi-gear-wide-connected'),
  (3, 'Văn phòng phẩm và nội thất', 'Giấy, mực in, dụng cụ văn phòng, bàn ghế', 'bi-pencil'),
  (4, 'Công nghệ thông tin', 'Phần cứng, phần mềm, mạng và dịch vụ hạ tầng IT', 'bi-cpu'),
  (5, 'Vận tải và logistics', 'Vận chuyển, kho bãi, giao nhận, thông quan', 'bi-truck'),
  (6, 'Bao bì và in ấn', 'Thùng carton, nhãn mác, ấn phẩm quảng cáo', 'bi-box-seam'),
  (7, 'Dịch vụ và tư vấn', 'Pháp lý, kiểm toán, marketing, bảo trì', 'bi-briefcase'),
  (8, 'Năng lượng và nhiên liệu', 'Điện, gas, xăng dầu, năng lượng tái tạo', 'bi-lightning-charge');

-- suppliers (15): avg_rating để trống, trigger sẽ điền khi nạp đánh giá
INSERT INTO suppliers (supplier_id, supplier_code, category_id, supplier_name, tax_code, email, phone, address, credit_limit, status, logo_url) VALUES
  (1, 'NCC001', 1, 'Công ty TNHH Thép Xây dựng Đại Nam', '3700412351', 'kinhdoanh@thepdainam.example.com', '0274 3812 351', 'Lô C5, đường số 3, KCN Sóng Thần 1, TP. Hồ Chí Minh', 500000000, 'active', 'assets/img/logos/ncc001.svg'),
  (2, 'NCC002', 1, 'Công ty CP Nhựa Công nghiệp Hưng Thịnh', '3700587264', 'sales@nhuahungthinh.example.com', '0274 3745 264', '85 Đại lộ Bình Dương, TP. Hồ Chí Minh', 300000000, 'active', 'assets/img/logos/ncc002.svg'),
  (3, 'NCC003', 1, 'Công ty TNHH Hóa chất Phương Nam', '3600731985', 'order@hoachatphuongnam.example.com', '0251 3891 985', 'Đường số 9, KCN Biên Hòa 2, Đồng Nai', 200000000, 'active', 'assets/img/logos/ncc003.svg'),
  (4, 'NCC004', 2, 'Công ty TNHH Cơ khí Chính xác Minh Long', '0108456127', 'cokhi@minhlong.example.com', '024 3764 1127', 'Số 18, ngõ 120 đường Lĩnh Nam, Hà Nội', 400000000, 'active', 'assets/img/logos/ncc004.svg'),
  (5, 'NCC005', 2, 'Công ty CP Thiết bị Điện Tân Phát', '0401827346', 'kinhdoanh@thietbidientanphat.example.com', '0236 3659 346', '214 Nguyễn Văn Linh, Đà Nẵng', 250000000, 'active', 'assets/img/logos/ncc005.svg'),
  (6, 'NCC006', 3, 'Công ty TNHH Văn phòng phẩm Bình Minh', '0314729856', 'donhang@vppbinhminh.example.com', '028 3835 9856', '47 Nguyễn Thị Minh Khai, TP. Hồ Chí Minh', 50000000, 'active', 'assets/img/logos/ncc006.svg'),
  (7, 'NCC007', 6, 'Công ty CP Bao bì Carton Sao Mai', '0316107742', 'saomai@baobicarton.example.com', '028 3756 7742', 'Lô 12, KCN Tân Tạo, TP. Hồ Chí Minh', 150000000, 'active', 'assets/img/logos/ncc007.svg'),
  (8, 'NCC008', 4, 'Công ty TNHH Công nghệ Số Thiên Ân', '0316284975', 'hotro@thienan-digital.example.com', '028 3622 4975', '128 Hoàng Văn Thụ, TP. Hồ Chí Minh', 120000000, 'active', 'assets/img/logos/ncc008.svg'),
  (9, 'NCC009', 4, 'Công ty CP Giải pháp Mạng Hải Âu', '0109237581', 'kd@haiau-network.example.com', '024 3562 7581', 'Tầng 3, tòa nhà ICT, 82 Duy Tân, Hà Nội', 180000000, 'active', 'assets/img/logos/ncc009.svg'),
  (10, 'NCC010', 5, 'Công ty TNHH Vận tải Nam Hải', '0201538462', 'dieuphoi@vantainamhai.example.com', '0225 3841 462', '36 Lạch Tray, Hải Phòng', 100000000, 'active', 'assets/img/logos/ncc010.svg'),
  (11, 'NCC011', 5, 'Công ty CP Logistics Đông Dương', '0312659473', 'cs@logisticsdongduong.example.com', '028 3910 9473', '215 Nguyễn Văn Hưởng, TP. Hồ Chí Minh', 200000000, 'active', 'assets/img/logos/ncc011.svg'),
  (12, 'NCC012', 6, 'Công ty TNHH In và Quảng cáo Phúc An', '0107946238', 'inan@phucan.example.com', '024 3857 6238', 'Số 9 phố Nguyễn Ngọc Nại, Hà Nội', 60000000, 'active', 'assets/img/logos/ncc012.svg'),
  (13, 'NCC013', 7, 'Công ty TNHH Tư vấn Pháp lý Việt Tín', '0313847261', 'tuvan@viettin-legal.example.com', '028 3930 7261', 'Tầng 12, 35 Nguyễn Huệ, TP. Hồ Chí Minh', 80000000, 'active', 'assets/img/logos/ncc013.svg'),
  (14, 'NCC014', 1, 'Công ty TNHH Thương mại Kim khí Hòa Bình', '0305172938', 'info@kimkhihoabinh.example.com', '028 3855 2938', '112 Lý Chiêu Hoàng, TP. Hồ Chí Minh', 100000000, 'inactive', 'assets/img/logos/ncc014.svg'),
  (15, 'NCC015', 2, 'Công ty TNHH Điện lạnh Sài Gòn Cool', '0317492650', 'info@saigoncool.example.com', '028 3770 2650', '76 Tô Ký, TP. Hồ Chí Minh', 50000000, 'active', 'assets/img/logos/ncc015.svg');

-- supplier_contacts (26)
INSERT INTO supplier_contacts (contact_id, supplier_id, full_name, position, email, phone, is_primary) VALUES
  (1, 1, 'Trần Văn Nghĩa', 'Giám đốc kinh doanh', 'nghia.tran@thepdainam.example.com', '0903 410 201', 1),
  (2, 1, 'Lê Thị Hồng Nhung', 'Kế toán trưởng', 'nhung.le@thepdainam.example.com', '0903 410 202', 0),
  (3, 2, 'Phạm Quốc Bảo', 'Trưởng phòng bán hàng', 'bao.pham@nhuahungthinh.example.com', '0908 520 301', 1),
  (4, 2, 'Nguyễn Thị Mai', 'Nhân viên chăm sóc khách hàng', 'mai.nguyen@nhuahungthinh.example.com', '0908 520 302', 0),
  (5, 3, 'Đặng Minh Tuấn', 'Giám đốc kinh doanh', 'tuan.dang@hoachatphuongnam.example.com', '0912 630 401', 1),
  (6, 4, 'Hoàng Văn Thắng', 'Trưởng phòng kỹ thuật', 'thang.hoang@minhlong.example.com', '0913 740 501', 1),
  (7, 4, 'Vũ Thị Lan Anh', 'Kế toán công nợ', 'lananh.vu@minhlong.example.com', '0913 740 502', 0),
  (8, 4, 'Bùi Quang Huy', 'Giám đốc', 'huy.bui@minhlong.example.com', '0913 740 500', 0),
  (9, 5, 'Ngô Thanh Sơn', 'Trưởng phòng kinh doanh', 'son.ngo@thietbidientanphat.example.com', '0905 850 601', 1),
  (10, 5, 'Trương Thị Kim Ngân', 'Kế toán', 'ngan.truong@thietbidientanphat.example.com', '0905 850 602', 0),
  (11, 6, 'Lý Thị Bích Ngọc', 'Giám đốc', 'ngoc.ly@vppbinhminh.example.com', '0909 960 701', 1),
  (12, 7, 'Đỗ Văn Khánh', 'Phụ trách bán hàng', 'khanh.do@baobicarton.example.com', '0916 070 801', 1),
  (13, 7, 'Cao Thị Thanh Thủy', 'Kế toán', 'thuy.cao@baobicarton.example.com', '0916 070 802', 0),
  (14, 8, 'Nguyễn Hữu Phước', 'Quản lý dự án', 'phuoc.nguyen@thienan-digital.example.com', '0937 180 901', 1),
  (15, 8, 'Trần Thị Ái Vân', 'Hỗ trợ kỹ thuật', 'van.tran@thienan-digital.example.com', '0937 180 902', 0),
  (16, 9, 'Lê Đức Thịnh', 'Giám đốc kinh doanh', 'thinh.le@haiau-network.example.com', '0983 290 101', 1),
  (17, 10, 'Phan Văn Hải', 'Điều phối vận tải', 'hai.phan@vantainamhai.example.com', '0936 301 201', 1),
  (18, 10, 'Nguyễn Thị Thu Hiền', 'Kế toán', 'hien.nguyen@vantainamhai.example.com', '0936 301 202', 0),
  (19, 11, 'Võ Minh Triết', 'Quản lý tài khoản khách hàng', 'triet.vo@logisticsdongduong.example.com', '0918 412 301', 1),
  (20, 11, 'Huỳnh Thị Kim Chi', 'Chuyên viên chứng từ', 'chi.huynh@logisticsdongduong.example.com', '0918 412 302', 0),
  (21, 11, 'Lâm Quốc Việt', 'Giám đốc vận hành', 'viet.lam@logisticsdongduong.example.com', '0918 412 300', 0),
  (22, 12, 'Mai Thanh Bình', 'Giám đốc', 'binh.mai@phucan.example.com', '0975 523 401', 1),
  (23, 13, 'Tạ Quang Vinh', 'Giám đốc, luật sư điều hành', 'vinh.ta@viettin-legal.example.com', '0988 634 501', 1),
  (24, 13, 'Dương Thị Hoài Thu', 'Trợ lý pháp lý', 'thu.duong@viettin-legal.example.com', '0988 634 502', 0),
  (25, 14, 'Châu Văn Lợi', 'Giám đốc', 'loi.chau@kimkhihoabinh.example.com', '0902 745 601', 1),
  (26, 15, 'Trịnh Thị Hồng Hạnh', 'Trưởng phòng kinh doanh', 'hanh.trinh@saigoncool.example.com', '0933 856 701', 1);

-- supply_transactions (41): ngày tính từ CURDATE(); remaining_amount, payment_status do DB tự tính
INSERT INTO supply_transactions (transaction_id, supplier_id, invoice_number, transaction_date, due_date, description, total_amount, paid_amount, created_by) VALUES
  (1, 1, 'HD0001021', CURDATE() - INTERVAL 170 DAY, CURDATE() - INTERVAL 140 DAY, 'Thép cuộn cán nóng, đợt 1', 185000000, 185000000, 2),
  (2, 1, 'HD0001088', CURDATE() - INTERVAL 125 DAY, CURDATE() - INTERVAL 65 DAY, 'Thép hình U, I theo lô', 240500000, 240500000, 2),
  (3, 1, 'HD0001154', CURDATE() - INTERVAL 70 DAY, CURDATE() - INTERVAL 10 DAY, 'Thép tấm cắt theo bản vẽ', 312000000, 150000000, 3),
  (4, 1, 'HD0001203', CURDATE() - INTERVAL 25 DAY, CURDATE() + INTERVAL 35 DAY, 'Thép ống mạ kẽm D114', 198750000, 0, 3),
  (5, 2, 'NHT-26-0310', CURDATE() - INTERVAL 150 DAY, CURDATE() - INTERVAL 120 DAY, 'Hạt nhựa PP nguyên sinh', 96400000, 96400000, 2),
  (6, 2, 'NHT-26-0377', CURDATE() - INTERVAL 95 DAY, CURDATE() - INTERVAL 65 DAY, 'Hạt nhựa PE tái sinh', 88200000, 88200000, 3),
  (7, 2, 'NHT-26-0431', CURDATE() - INTERVAL 48 DAY, CURDATE() - INTERVAL 18 DAY, 'Hạt nhựa ABS đen', 104300000, 50000000, 2),
  (8, 2, 'NHT-26-0466', CURDATE() - INTERVAL 15 DAY, CURDATE() + INTERVAL 15 DAY, 'Hạt nhựa PP homopolymer', 72600000, 0, 2),
  (9, 3, '0000345', CURDATE() - INTERVAL 110 DAY, CURDATE() - INTERVAL 80 DAY, 'Dung môi công nghiệp, thùng 200L', 45000000, 45000000, 3),
  (10, 3, '0000362', CURDATE() - INTERVAL 60 DAY, CURDATE() - INTERVAL 30 DAY, 'Chất tẩy rửa công nghiệp', 52800000, 0, 2),
  (11, 3, '0000391', CURDATE() - INTERVAL 12 DAY, CURDATE() + INTERVAL 18 DAY, 'Keo dán công nghiệp', 38900000, 0, 3),
  (12, 4, 'CK-26-0087', CURDATE() - INTERVAL 160 DAY, CURDATE() - INTERVAL 100 DAY, 'Gia công trục truyền động', 275000000, 275000000, 1),
  (13, 4, 'CK-26-0123', CURDATE() - INTERVAL 88 DAY, CURDATE() - INTERVAL 28 DAY, 'Gia công khuôn ép nhựa', 342000000, 200000000, 3),
  (14, 4, 'CK-26-0151', CURDATE() - INTERVAL 30 DAY, CURDATE() + INTERVAL 30 DAY, 'Chế tạo gá kẹp và đồ gá', 128500000, 0, 2),
  (15, 5, 'TP26E-0412', CURDATE() - INTERVAL 140 DAY, CURDATE() - INTERVAL 110 DAY, 'Tủ điện điều khiển 3 pha', 64000000, 64000000, 3),
  (16, 5, 'TP26E-0498', CURDATE() - INTERVAL 55 DAY, CURDATE() - INTERVAL 25 DAY, 'Biến tần 22kW', 118900000, 118900000, 2),
  (17, 5, 'TP26E-0533', CURDATE() - INTERVAL 20 DAY, CURDATE() + INTERVAL 10 DAY, 'Cáp điện và phụ kiện lắp đặt', 86400000, 40000000, 2),
  (18, 6, 'VPP-0231', CURDATE() - INTERVAL 90 DAY, CURDATE() - INTERVAL 60 DAY, 'Giấy A4, bút, bìa hồ sơ', 12800000, 12800000, 3),
  (19, 6, 'VPP-0268', CURDATE() - INTERVAL 52 DAY, CURDATE() - INTERVAL 22 DAY, 'Máy photocopy và mực in', 38500000, 0, 3),
  (20, 6, 'VPP-0302', CURDATE() - INTERVAL 18 DAY, CURDATE() + INTERVAL 12 DAY, 'Bàn ghế văn phòng', 24000000, 0, 2),
  (21, 7, 'BB0007731', CURDATE() - INTERVAL 130 DAY, CURDATE() - INTERVAL 100 DAY, 'Thùng carton 5 lớp', 57600000, 57600000, 2),
  (22, 7, 'BB0007802', CURDATE() - INTERVAL 75 DAY, CURDATE() - INTERVAL 45 DAY, 'Thùng carton in offset', 69300000, 30000000, 3),
  (23, 7, 'BB0007886', CURDATE() - INTERVAL 22 DAY, CURDATE() + INTERVAL 8 DAY, 'Màng PE co nhiệt', 48000000, 0, 2),
  (24, 8, 'TA-26-0054', CURDATE() - INTERVAL 100 DAY, CURDATE() - INTERVAL 70 DAY, 'Máy chủ và thiết bị lưu trữ', 85000000, 85000000, 1),
  (25, 8, 'TA-26-0071', CURDATE() - INTERVAL 40 DAY, CURDATE() - INTERVAL 10 DAY, 'Bản quyền phần mềm kế toán', 32400000, 32400000, 2),
  (26, 8, 'TA-26-0089', CURDATE() - INTERVAL 9 DAY, CURDATE() + INTERVAL 21 DAY, 'Bảo trì hệ thống CNTT theo quý', 21600000, 0, 3),
  (27, 9, 'HA26-1180', CURDATE() - INTERVAL 118 DAY, CURDATE() - INTERVAL 88 DAY, 'Thiết bị mạng và switch', 143000000, 143000000, 1),
  (28, 9, 'HA26-1264', CURDATE() - INTERVAL 63 DAY, CURDATE() - INTERVAL 33 DAY, 'Firewall và license bảo mật', 94500000, 60000000, 3),
  (29, 9, 'HA26-1309', CURDATE() - INTERVAL 14 DAY, CURDATE() + INTERVAL 16 DAY, 'Đường truyền Internet theo quý', 57200000, 0, 3),
  (30, 10, 'VT-0925', CURDATE() - INTERVAL 105 DAY, CURDATE() - INTERVAL 75 DAY, 'Cước vận chuyển Hải Phòng đi TP. Hồ Chí Minh', 28400000, 28400000, 2),
  (31, 10, 'VT-0968', CURDATE() - INTERVAL 44 DAY, CURDATE() - INTERVAL 14 DAY, 'Cước vận chuyển container 40ft', 35700000, 20000000, 3),
  (32, 10, 'VT-1002', CURDATE() - INTERVAL 10 DAY, CURDATE() + INTERVAL 20 DAY, 'Cước vận chuyển nội địa', 22900000, 0, 2),
  (33, 11, 'DD-LG-2045', CURDATE() - INTERVAL 165 DAY, CURDATE() - INTERVAL 135 DAY, 'Dịch vụ kho bãi theo quý', 91000000, 91000000, 1),
  (34, 11, 'DD-LG-2112', CURDATE() - INTERVAL 135 DAY, CURDATE() - INTERVAL 105 DAY, 'Phí thông quan và giao nhận', 40200000, 0, 3),
  (35, 11, 'DD-LG-2190', CURDATE() - INTERVAL 33 DAY, CURDATE() + INTERVAL 27 DAY, 'Kho bãi và phân phối nội địa', 118300000, 60000000, 2),
  (36, 12, 'PA-0612', CURDATE() - INTERVAL 58 DAY, CURDATE() - INTERVAL 28 DAY, 'In catalogue sản phẩm', 18600000, 18600000, 3),
  (37, 12, 'PA-0655', CURDATE() - INTERVAL 21 DAY, CURDATE() + INTERVAL 9 DAY, 'In tem nhãn và brochure', 26400000, 0, 2),
  (38, 13, 'VT-TV-0145', CURDATE() - INTERVAL 120 DAY, CURDATE() - INTERVAL 90 DAY, 'Tư vấn pháp lý hợp đồng', 45000000, 45000000, 2),
  (39, 13, 'VT-TV-0198', CURDATE() - INTERVAL 35 DAY, CURDATE() - INTERVAL 5 DAY, 'Dịch vụ kiểm toán nội bộ', 36000000, 0, 3),
  (40, 14, 'HB-0332', CURDATE() - INTERVAL 175 DAY, CURDATE() - INTERVAL 145 DAY, 'Kim khí tấm và lá', 58000000, 58000000, 4),
  (41, 14, 'HB-0371', CURDATE() - INTERVAL 160 DAY, CURDATE() - INTERVAL 130 DAY, 'Bu lông, ốc vít, long đen', 33500000, 33500000, 4);

-- supplier_evaluations (25): overall_score do DB tự tính, avg_rating do trigger cập nhật
INSERT INTO supplier_evaluations (evaluation_id, supplier_id, evaluation_date, quality_score, delivery_score, service_score, comment, evaluated_by) VALUES
  (1, 1, CURDATE() - INTERVAL 150 DAY, 5, 4, 4, 'Thép đúng chủng loại, có đủ chứng chỉ chất lượng (CO, CQ). Giao hàng đôi lúc trễ 1-2 ngày.', 2),
  (2, 1, CURDATE() - INTERVAL 60 DAY, 5, 5, 4, 'Tiến độ giao hàng cải thiện rõ rệt, bộ phận kỹ thuật hỗ trợ nhiệt tình.', 3),
  (3, 2, CURDATE() - INTERVAL 120 DAY, 4, 4, 3, 'Chất lượng hạt nhựa ổn định nhưng phản hồi báo giá còn chậm.', 2),
  (4, 2, CURDATE() - INTERVAL 40 DAY, 3, 4, 3, 'Lô hạt nhựa ABS có tạp chất cao hơn cam kết, đã yêu cầu đổi hàng.', 2),
  (5, 3, CURDATE() - INTERVAL 90 DAY, 4, 5, 5, 'Giao hàng nhanh, đóng gói an toàn, cung cấp đầy đủ phiếu an toàn hóa chất (MSDS).', 3),
  (6, 4, CURDATE() - INTERVAL 140 DAY, 5, 3, 4, 'Gia công chính xác, dung sai đạt yêu cầu nhưng thời gian hoàn thành dài hơn dự kiến.', 2),
  (7, 4, CURDATE() - INTERVAL 70 DAY, 5, 4, 5, 'Đúng tiến độ đợt gia công khuôn, chính sách bảo hành rõ ràng.', 3),
  (8, 4, CURDATE() - INTERVAL 15 DAY, 4, 4, 4, 'Chất lượng ổn định, cần chủ động báo sớm khi phát sinh chậm tiến độ.', 1),
  (9, 5, CURDATE() - INTERVAL 100 DAY, 4, 4, 4, 'Thiết bị chính hãng, đủ chứng từ nhập khẩu, hỗ trợ lắp đặt đúng hẹn.', 3),
  (10, 5, CURDATE() - INTERVAL 30 DAY, 5, 4, 5, 'Biến tần vận hành ổn định, kỹ sư đến hiệu chỉnh tận nơi trong ngày.', 2),
  (11, 6, CURDATE() - INTERVAL 80 DAY, 3, 3, 4, 'Hàng đúng mẫu nhưng đôi khi giao thiếu so với đơn đặt.', 3),
  (12, 6, CURDATE() - INTERVAL 25 DAY, 2, 2, 3, 'Giao thiếu hàng hai lần liên tiếp, chứng từ chậm. Cần xem lại hạn mức công nợ.', 1),
  (13, 7, CURDATE() - INTERVAL 110 DAY, 4, 5, 4, 'Thùng carton đạt độ bền yêu cầu, giao hàng đúng lịch.', 2),
  (14, 7, CURDATE() - INTERVAL 35 DAY, 4, 3, 4, 'Một lô giao trễ 3 ngày do máy in hỏng, đã thông báo trước.', 3),
  (15, 8, CURDATE() - INTERVAL 95 DAY, 5, 5, 5, 'Triển khai đúng hạn, bàn giao tài liệu đầy đủ, hỗ trợ kỹ thuật 24/7.', 1),
  (16, 8, CURDATE() - INTERVAL 20 DAY, 5, 4, 5, 'Xử lý sự cố nhanh, báo cáo bảo trì chi tiết.', 2),
  (17, 9, CURDATE() - INTERVAL 85 DAY, 4, 4, 5, 'Thiết bị mạng chính hãng, kỹ sư tư vấn giải pháp rất tốt.', 3),
  (18, 10, CURDATE() - INTERVAL 75 DAY, 4, 3, 3, 'Xe đến muộn vào mùa cao điểm nhưng hàng hóa nguyên vẹn.', 2),
  (19, 10, CURDATE() - INTERVAL 28 DAY, 4, 4, 4, 'Điều phối linh hoạt, thông báo lộ trình rõ ràng.', 2),
  (20, 11, CURDATE() - INTERVAL 125 DAY, 3, 2, 3, 'Chậm trễ thông quan nhiều lần, thiếu chủ động cập nhật tình trạng lô hàng.', 3),
  (21, 11, CURDATE() - INTERVAL 50 DAY, 4, 3, 4, 'Có cải thiện về thời gian xử lý chứng từ, vẫn cần theo dõi sát.', 2),
  (22, 12, CURDATE() - INTERVAL 45 DAY, 5, 4, 5, 'Màu in chuẩn, giao đúng hẹn, giá cạnh tranh.', 3),
  (23, 13, CURDATE() - INTERVAL 100 DAY, 5, 5, 5, 'Tư vấn chuyên sâu, phản hồi trong ngày, hồ sơ pháp lý chặt chẽ.', 2),
  (24, 13, CURDATE() - INTERVAL 30 DAY, 4, 4, 5, 'Báo cáo kiểm toán đầy đủ, hơi chậm so với lịch cam kết.', 1),
  (25, 14, CURDATE() - INTERVAL 150 DAY, 2, 2, 2, 'Chất lượng hàng không đồng đều, bảo hành kém. Đề xuất ngừng hợp tác.', 1);

-- =====================================================================
-- CÂU TRUY VẤN KIỂM TRA / DÙNG CHO DASHBOARD (đang để dạng chú thích)
-- =====================================================================

-- (1) avg_rating phải khớp dữ liệu đánh giá: kết quả đúng là 0 dòng
-- SELECT s.supplier_id, s.avg_rating, ROUND(AVG(e.overall_score), 2) AS tinh_lai
--   FROM suppliers s
--   LEFT JOIN supplier_evaluations e ON e.supplier_id = s.supplier_id
--  GROUP BY s.supplier_id, s.avg_rating
-- HAVING NOT (s.avg_rating <=> ROUND(AVG(e.overall_score), 2));

-- (2) Công nợ, hạn mức còn lại và cờ vượt hạn mức của từng nhà cung cấp
-- SELECT s.supplier_code, s.supplier_name, s.credit_limit,
--        COALESCE(SUM(t.remaining_amount), 0)                        AS outstanding,
--        s.credit_limit - COALESCE(SUM(t.remaining_amount), 0)       AS credit_available,
--        COALESCE(SUM(t.remaining_amount), 0) > s.credit_limit       AS over_limit
--   FROM suppliers s
--   LEFT JOIN supply_transactions t ON t.supplier_id = s.supplier_id
--  GROUP BY s.supplier_id, s.supplier_code, s.supplier_name, s.credit_limit
--  ORDER BY outstanding DESC;

-- (3) Hóa đơn quá hạn, nặng nhất lên đầu
-- SELECT supplier_code, invoice_number, due_date, remaining_amount, days_overdue
--   FROM v_supply_transactions
--  WHERE is_overdue = 1
--  ORDER BY days_overdue DESC;

-- (4) Phân tích tuổi nợ quá hạn (aging)
-- SELECT CASE WHEN days_overdue <= 30 THEN '1-30 ngày'
--             WHEN days_overdue <= 60 THEN '31-60 ngày'
--             WHEN days_overdue <= 90 THEN '61-90 ngày'
--             ELSE 'Trên 90 ngày' END AS nhom_tuoi_no,
--        COUNT(*) AS so_hoa_don, SUM(remaining_amount) AS tong_no
--   FROM v_supply_transactions
--  WHERE is_overdue = 1
--  GROUP BY nhom_tuoi_no;

-- (5) Công nợ theo nhóm nhà cung cấp (biểu đồ tròn)
-- SELECT c.category_name, COALESCE(SUM(t.remaining_amount), 0) AS outstanding
--   FROM supplier_categories c
--   LEFT JOIN suppliers s ON s.category_id = c.category_id
--   LEFT JOIN supply_transactions t ON t.supplier_id = s.supplier_id
--  GROUP BY c.category_id, c.category_name
--  ORDER BY outstanding DESC;
