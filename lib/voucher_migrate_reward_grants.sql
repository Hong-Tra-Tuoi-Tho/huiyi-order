-- VOUCHER-TEMP: ghi nhận quà đã trao theo đơn (voucher_reward_grants), cho cả khách vãng lai.
-- Chạy sau voucher_migrate_type_defs.sql. Logic: lib/voucher_rewards.php.
--   member_id cho phép NULL: mã dành cho mọi khách (audience = all) có thể tặng quà nhận tại quán cho khách chưa đăng nhập.
--   Phần thưởng "Tặng voucher khác" vẫn bắt buộc khách đăng nhập (voucher_check chặn), nên luôn có member_id.

ALTER TABLE voucher_reward_grants
  MODIFY member_id BIGINT UNSIGNED NULL;
