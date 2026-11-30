-- VOUCHER-TEMP: bỏ voucher_type.is_active (không còn ẩn / hiện loại; muốn bỏ một loại thì xóa khi chưa mã nào dùng).
-- Chạy sau voucher_migrate_uses_status.sql.
--   Loại nào dùng được hay chưa do voucher_type_logic() trong lib/voucher.php quyết định ("Chưa có logic").

ALTER TABLE voucher_type
  DROP COLUMN is_active;
