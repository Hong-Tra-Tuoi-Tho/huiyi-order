-- VOUCHER-TEMP: voucher_assignments.status bỏ giá trị 'expired' (hết hạn tính theo vouchers.end_at, không ghi vào bảng này).
-- Chạy sau voucher_migrate_rule_unique.sql.
UPDATE voucher_assignments SET status = 'revoked' WHERE status = 'expired';

ALTER TABLE voucher_assignments
  MODIFY status ENUM('granted','used','revoked') NOT NULL DEFAULT 'granted';
