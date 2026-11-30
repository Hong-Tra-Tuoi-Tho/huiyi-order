-- VOUCHER-TEMP: voucher_grant_rules.op đổi từ VARCHAR sang ENUM (DB tự chặn giá trị lạ).
-- Chạy sau voucher_migrate_grant_field_key.sql.
--   Chữ hiển thị và op nào hợp với loại ô nào (kind) vẫn nằm trong voucher_grant_ops() ở lib/voucher_grant.php.
--   Thêm phép so sánh mới: viết cách tính trong voucher_grant_rule_sql(), thêm vào voucher_grant_ops(), rồi ALTER ENUM này.

ALTER TABLE voucher_grant_rules
  MODIFY op ENUM('gte','lte','eq','is','contains','in','within_days','older_days','month_eq') NOT NULL;
