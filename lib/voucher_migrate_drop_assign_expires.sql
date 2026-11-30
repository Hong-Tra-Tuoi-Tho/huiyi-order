-- VOUCHER-TEMP: bỏ voucher_assignments.expires_at. Hạn của mã trong ví = vouchers.end_at (một nơi duy nhất).
-- Chạy sau voucher_migrate_buy_qty.sql.

ALTER TABLE voucher_assignments
  DROP INDEX idx_assign_expires;

ALTER TABLE voucher_assignments
  DROP COLUMN expires_at;
