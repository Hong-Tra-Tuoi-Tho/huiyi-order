-- VOUCHER-TEMP: bỏ cột field_key của voucher_grant_fields (form và mã đều tham chiếu bằng id).
-- Chạy sau voucher_migrate_drop_preset_key.sql.
--   Điều kiện nào đọc dữ liệu gì do source + source_table + source_column quyết định, không phụ thuộc tên hiển thị.

ALTER TABLE voucher_grant_fields
  DROP INDEX uq_grant_field_key,
  DROP COLUMN field_key;
