-- VOUCHER-TEMP: bỏ cột value_label của voucher_type_defs (nhãn ô "Giá trị" nay lấy từ code theo loại).
-- Chạy sau voucher_migrate_type_labels.sql.

ALTER TABLE voucher_type_defs
  DROP COLUMN value_label;
