-- VOUCHER-TEMP: bỏ voucher_grant_rules.sort_order. Các dòng điều kiện của một mã xếp theo id (đúng thứ tự lúc lưu).
-- Chạy sau voucher_migrate_rule_columns.sql.

ALTER TABLE voucher_grant_rules
  DROP INDEX idx_grant_rule_voucher,
  DROP COLUMN sort_order,
  ADD KEY idx_grant_rule_voucher (voucher_id);
