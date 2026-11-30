-- VOUCHER-TEMP: thêm wallet_token vào voucher_assignments (token tra cứu voucher trong ví).
-- Chạy sau voucher_migrate_assign_drop_expired.sql. Chỉ chạy trên DB cũ; DB mới dùng voucher_schema.sql.
-- Cột cho phép NULL nên các dòng cũ không bị ảnh hưởng; UNIQUE chấp nhận nhiều dòng NULL.

ALTER TABLE voucher_assignments
  ADD COLUMN wallet_token VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL AFTER used_at,
  ADD UNIQUE KEY uq_assign_wallet_token (wallet_token);
