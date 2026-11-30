-- VOUCHER-TEMP: gọn bảng voucher_grant_fields.
-- Chạy sau voucher_migrate_drop_assign_expires.sql.
--   Bỏ hint, sort_order, created_at (danh sách xếp theo id).
--   Đổi is_active thành active.

ALTER TABLE voucher_grant_fields
  DROP COLUMN hint,
  DROP COLUMN sort_order,
  DROP COLUMN created_at,
  CHANGE COLUMN is_active active TINYINT(1) NOT NULL DEFAULT 1;
