-- VOUCHER-TEMP: bỏ voucher_rewards.sort_order. Phần thưởng của một mã xếp theo id (đúng thứ tự lúc lưu).
-- Chạy sau voucher_migrate_rule_drop_sort.sql.

ALTER TABLE voucher_rewards
  DROP INDEX idx_reward_voucher,
  DROP COLUMN sort_order,
  ADD KEY idx_reward_voucher (voucher_id);
