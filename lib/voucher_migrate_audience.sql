-- VOUCHER-TEMP: chạy một lần, sau voucher_migrate_rewards.sql.
-- audience: all = ai cũng dùng (không cần đăng nhập, không giới hạn lượt mỗi khách)
--           login = phải đăng nhập thành viên, giới hạn theo per_user_limit
--           assigned = chỉ khách có voucher trong ví, giới hạn theo per_user_limit
-- voucher_uses.member_id được NULL để ghi nhận lượt dùng của khách vãng lai (audience = all).
ALTER TABLE vouchers
  MODIFY audience ENUM('all','login','assigned') NOT NULL DEFAULT 'all';

ALTER TABLE voucher_uses
  MODIFY member_id BIGINT UNSIGNED NULL;
