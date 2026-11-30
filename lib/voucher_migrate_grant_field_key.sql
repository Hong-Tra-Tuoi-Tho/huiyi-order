-- VOUCHER-TEMP: danh mục điều kiện phát mã theo khóa chữ.
-- Chạy sau voucher_migrate_drop_field_key.sql.
--
--   voucher_grant_fields
--     grant_field_key  khóa chính (vd birthday_month, order_count). Cách tính SQL của từng khóa nằm ở
--                      voucher_grant_logic() trong lib/voucher_grant.php; khóa chưa có trong code là "Chưa có logic".
--     label_vi / label_en / label_zh  tên hiển thị theo ngôn ngữ (en, zh trống thì dùng vi)
--     unit             đơn vị hiển thị sau con số
--     kind             loại ô nhập + toán tử
--   Bỏ: id, source, source_table, source_column, active, label, unit (chữ).
--
--   voucher_grant_rules.field_id  →  grant_field_key (khóa ngoại, không xóa được điều kiện đang có mã dùng).
--   Thêm điều kiện mới: viết cách tính trong voucher_grant_logic() rồi INSERT một dòng vào voucher_grant_fields.

-- 1) Khóa chữ cho danh mục, lấy từ source_column (đang là tên cột / tên phép tính, không trùng nhau).
ALTER TABLE voucher_grant_fields
  ADD COLUMN grant_field_key VARCHAR(40) CHARACTER SET ascii COLLATE ascii_bin NULL FIRST,
  ADD COLUMN label_vi VARCHAR(120) NULL AFTER grant_field_key,
  ADD COLUMN label_en VARCHAR(120) NULL AFTER label_vi,
  ADD COLUMN label_zh VARCHAR(120) NULL AFTER label_en,
  ADD COLUMN unit_key ENUM('none','day','point','order','currency') NOT NULL DEFAULT 'none' AFTER label_zh;

UPDATE voucher_grant_fields
SET grant_field_key = source_column,
    label_vi = label,
    unit_key = CASE unit
      WHEN 'ngày' THEN 'day'
      WHEN 'điểm' THEN 'point'
      WHEN 'đơn' THEN 'order'
      WHEN '₫' THEN 'currency'
      ELSE 'none'
    END;

-- 2) Điều kiện của từng mã: chuyển field_id sang khóa chữ.
ALTER TABLE voucher_grant_rules
  ADD COLUMN grant_field_key VARCHAR(40) CHARACTER SET ascii COLLATE ascii_bin NULL AFTER voucher_id;

UPDATE voucher_grant_rules r
JOIN voucher_grant_fields f ON f.id = r.field_id
SET r.grant_field_key = f.grant_field_key;

ALTER TABLE voucher_grant_rules
  DROP FOREIGN KEY fk_grant_rule_field;

ALTER TABLE voucher_grant_rules
  DROP INDEX idx_grant_rule_field,
  DROP COLUMN field_id,
  MODIFY grant_field_key VARCHAR(40) CHARACTER SET ascii COLLATE ascii_bin NOT NULL;

-- 3) Bỏ cột cũ của danh mục, đặt khóa chính mới.
ALTER TABLE voucher_grant_fields
  DROP CHECK chk_grant_field_source;

ALTER TABLE voucher_grant_fields
  MODIFY id INT UNSIGNED NOT NULL;

ALTER TABLE voucher_grant_fields
  DROP PRIMARY KEY,
  DROP COLUMN id,
  DROP COLUMN source,
  DROP COLUMN source_table,
  DROP COLUMN source_column,
  DROP COLUMN active,
  DROP COLUMN label,
  DROP COLUMN unit,
  MODIFY grant_field_key VARCHAR(40) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  MODIFY label_vi VARCHAR(120) NOT NULL,
  RENAME COLUMN unit_key TO unit,
  ADD PRIMARY KEY (grant_field_key);

-- 4) Khóa ngoại mới. Đổi khóa trong danh mục thì điều kiện của mã đổi theo (nhớ đổi cả trong code).
ALTER TABLE voucher_grant_rules
  ADD KEY idx_grant_rule_field (grant_field_key),
  ADD CONSTRAINT fk_grant_rule_field FOREIGN KEY (grant_field_key)
    REFERENCES voucher_grant_fields (grant_field_key) ON DELETE RESTRICT ON UPDATE CASCADE;
