-- VOUCHER-TEMP: đổi tên cột của voucher_grant_rules cho rõ nghĩa khi truy vết.
-- Chạy sau voucher_migrate_rule_op_enum.sql.
--   op     → grant_fields_kind_op     phép so sánh (hợp lệ theo voucher_grant_fields.kind, xem voucher_grant_ops())
--   value  → grant_fields_kind_value  giá trị so sánh
-- Trong code PHP, form và JS vẫn dùng khóa op / value.

ALTER TABLE voucher_grant_rules
  RENAME COLUMN op TO grant_fields_kind_op,
  RENAME COLUMN value TO grant_fields_kind_value;
