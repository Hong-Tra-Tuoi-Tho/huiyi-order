-- VOUCHER-TEMP: bỏ voucher_uses.expires_at và created_at.
-- Chạy sau voucher_migrate_reward_drop_sort.sql.
--   Đơn đặt xong là chốt voucher ngay trong cùng transaction nên không còn giữ chỗ theo hạn;
--   hàm voucher_release_expired() và hằng VOUCHER_HOLD_MINUTES đã bỏ. Lúc chốt vẫn có used_at.

ALTER TABLE voucher_uses
  DROP INDEX idx_use_reserved_expires,
  DROP COLUMN expires_at,
  DROP COLUMN created_at;
