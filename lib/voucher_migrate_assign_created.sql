-- VOUCHER-TEMP: voucher_assignments.granted_at đổi tên thành created_at (lúc mã được phát cho khách).
-- Chạy sau voucher_migrate_type_drop_created.sql.

ALTER TABLE voucher_assignments
  RENAME COLUMN granted_at TO created_at;
