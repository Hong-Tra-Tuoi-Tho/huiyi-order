-- VOUCHER-TEMP: phát mã "Chỉ khách được tặng" (audience = assigned) theo điều kiện tài khoản.
-- Chạy sau voucher_migrate_stackable.sql. Logic: lib/voucher_grant.php.
--
--   voucher_grant_fields  danh mục điều kiện (ô chọn trong form). Admin thêm / sửa tên / ẩn được.
--     source = 'column'  đọc thẳng một cột: source_table + source_column (chỉ bảng members, member_ipos_profiles)
--     source = 'preset'  phép tính viết sẵn trong code (đếm đơn, tổng tiền, liên kết Zalo...): preset_key
--   voucher_grant_rules   điều kiện của từng mã: mã nào + điều kiện nào + so sánh + giá trị
--   vouchers.grant_match / grant_mode  khớp tất cả/một trong, cách phát
--   Mã phát ra dùng chung thời gian hiệu lực của mã (không có hạn riêng từng khách).
--   voucher_assignments.source thêm 'rule': mã được phát theo điều kiện

CREATE TABLE voucher_grant_fields (
  id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
  field_key      VARCHAR(40) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  label          VARCHAR(120) NOT NULL,
  hint           VARCHAR(255) NOT NULL DEFAULT '',
  unit           VARCHAR(20) NOT NULL DEFAULT '',
  kind           ENUM('number','month','bool','text','list','date') NOT NULL,
  source         ENUM('column','preset') NOT NULL,
  source_table   VARCHAR(64) NULL,
  source_column  VARCHAR(64) NULL,
  preset_key     VARCHAR(40) NULL,
  sort_order     INT NOT NULL DEFAULT 0,
  is_active      TINYINT(1) NOT NULL DEFAULT 1,
  created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_grant_field_key (field_key),
  CONSTRAINT chk_grant_field_source CHECK (
    (source = 'column' AND source_table IS NOT NULL AND source_column IS NOT NULL AND preset_key IS NULL)
    OR (source = 'preset' AND preset_key IS NOT NULL AND source_table IS NULL AND source_column IS NULL)
  )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE voucher_grant_rules (
  id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  voucher_id  BIGINT UNSIGNED NOT NULL,
  field_id    INT UNSIGNED NOT NULL,
  op          VARCHAR(16) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  value       TEXT NOT NULL,
  sort_order  SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (id),
  KEY idx_grant_rule_voucher (voucher_id, sort_order),
  KEY idx_grant_rule_field (field_id),
  CONSTRAINT fk_grant_rule_voucher FOREIGN KEY (voucher_id) REFERENCES vouchers (id) ON DELETE CASCADE,
  -- Điều kiện đang được mã dùng thì không xóa được (chỉ ẩn).
  CONSTRAINT fk_grant_rule_field FOREIGN KEY (field_id) REFERENCES voucher_grant_fields (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE vouchers
  ADD COLUMN grant_match ENUM('all','any') NULL COMMENT 'Khớp tất cả / một trong các điều kiện' AFTER stackable,
  ADD COLUMN grant_mode ENUM('once','auto') NULL COMMENT 'once: phát lúc lưu, auto: phát cả cho tài khoản khớp về sau' AFTER grant_match;

ALTER TABLE voucher_assignments
  MODIFY source ENUM('first_login','campaign','manual','rule') NOT NULL DEFAULT 'first_login';

-- Danh mục điều kiện ban đầu.
INSERT INTO voucher_grant_fields (field_key, label, hint, unit, kind, source, source_table, source_column, preset_key, sort_order) VALUES
  ('birthday_month', 'Tháng sinh nhật', 'Lấy ngày sinh của tài khoản, không có thì lấy từ iPOS.', '', 'month', 'preset', NULL, NULL, 'birthday_month', 10),
  ('birthday_this_month', 'Sinh nhật trong tháng này', 'Tháng sinh trùng tháng hiện tại.', '', 'bool', 'preset', NULL, NULL, 'birthday_this_month', 20),
  ('new_since_start', 'Tài khoản tạo sau khi mã bắt đầu', 'Khách đăng ký lần đầu trong thời gian chạy mã.', '', 'bool', 'preset', NULL, NULL, 'new_since_start', 30),
  ('account_age_days', 'Số ngày từ khi tạo tài khoản', '', 'ngày', 'number', 'preset', NULL, NULL, 'account_age_days', 40),
  ('phone_verified', 'Đã xác minh số điện thoại', '', '', 'bool', 'column', 'members', 'phone_verified_at', NULL, 50),
  ('zalo_linked', 'Đã liên kết Zalo', '', '', 'bool', 'preset', NULL, NULL, 'zalo_linked', 60),
  ('zalo_since_start', 'Liên kết Zalo sau khi mã bắt đầu', 'Khách vào bằng Zalo / Mini App lần đầu trong thời gian chạy mã.', '', 'bool', 'preset', NULL, NULL, 'zalo_since_start', 70),
  ('points', 'Điểm tích lũy', '', 'điểm', 'number', 'column', 'members', 'points_balance', NULL, 80),
  ('ipos_tier', 'Hạng thành viên iPOS', '', '', 'text', 'column', 'member_ipos_profiles', 'tier_name', NULL, 90),
  ('order_count', 'Số đơn đã mua (web)', 'Chỉ tính đơn đã hoàn thành.', 'đơn', 'number', 'preset', NULL, NULL, 'order_count', 100),
  ('order_total', 'Tổng tiền đã mua (web)', 'Chỉ tính đơn đã hoàn thành.', '₫', 'number', 'preset', NULL, NULL, 'order_total', 110),
  ('days_since_order', 'Số ngày chưa mua', 'Tính từ đơn web gần nhất, chưa mua lần nào thì xem như rất lâu.', 'ngày', 'number', 'preset', NULL, NULL, 'days_since_order', 120),
  ('phones', 'Số điện thoại cụ thể', 'Nhiều số cách nhau bằng dấu phẩy hoặc xuống dòng.', '', 'list', 'column', 'members', 'phone', NULL, 130);
