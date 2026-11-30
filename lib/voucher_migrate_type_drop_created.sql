-- VOUCHER-TEMP: bỏ voucher_type.created_at (không có chỗ nào đọc).
-- Chạy sau voucher_migrate_type_drop_active.sql.

ALTER TABLE voucher_type
  DROP COLUMN created_at;
