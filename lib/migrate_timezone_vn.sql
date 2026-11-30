-- Chuyển các cột giờ cũ đang lưu UTC sang giờ Việt Nam (UTC+7), để toàn app dùng 1 múi giờ.
-- CHỈ CHẠY ĐÚNG 1 LẦN, cùng lúc với lúc đưa code mới (db() có SET time_zone '+07:00') lên.
-- Chạy lần 2 sẽ báo lỗi ngay ở lệnh INSERT đầu tiên và dừng, không làm lệch thêm.
-- Các cột DEFAULT CURRENT_TIMESTAMP (ví dụ voucher_assignments.created_at, orders.created_at) vốn đã là giờ VN nên KHÔNG đụng.

CREATE TABLE IF NOT EXISTS tz_migration_done (name VARCHAR(40) PRIMARY KEY, done_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP);
INSERT INTO tz_migration_done (name) VALUES ('utc_to_vn_20261128');

UPDATE checkout_game_sessions SET clock_at = clock_at + INTERVAL 7 HOUR, created_at = created_at + INTERVAL 7 HOUR, last_seen_at = last_seen_at + INTERVAL 7 HOUR;
UPDATE group_rooms SET expires_at = expires_at + INTERVAL 7 HOUR, payment_expires_at = payment_expires_at + INTERVAL 7 HOUR;
UPDATE group_members SET payment_completed_at = payment_completed_at + INTERVAL 7 HOUR, payment_confirmed_at = payment_confirmed_at + INTERVAL 7 HOUR, payment_invalidated_at = payment_invalidated_at + INTERVAL 7 HOUR, payment_requested_at = payment_requested_at + INTERVAL 7 HOUR;
UPDATE group_removed_members SET removed_at = removed_at + INTERVAL 7 HOUR;
UPDATE group_payment_events SET created_at = created_at + INTERVAL 7 HOUR;

UPDATE members SET created_at = created_at + INTERVAL 7 HOUR, updated_at = updated_at + INTERVAL 7 HOUR, phone_verified_at = phone_verified_at + INTERVAL 7 HOUR;
UPDATE member_zalo_links SET created_at = created_at + INTERVAL 7 HOUR;
UPDATE member_ipos_profiles SET last_synced_at = last_synced_at + INTERVAL 7 HOUR;
UPDATE member_ipos_transactions SET occurred_at = occurred_at + INTERVAL 7 HOUR, last_synced_at = last_synced_at + INTERVAL 7 HOUR;
UPDATE member_sync_states SET last_attempt_at = last_attempt_at + INTERVAL 7 HOUR, last_success_at = last_success_at + INTERVAL 7 HOUR;

UPDATE game_wallets SET claimed_at = claimed_at + INTERVAL 7 HOUR;
UPDATE game_matching_boards SET awarded_at = awarded_at + INTERVAL 7 HOUR;
UPDATE game_coupon_details SET expires_at = expires_at + INTERVAL 7 HOUR;

UPDATE order_status_events SET created_at = created_at + INTERVAL 7 HOUR;
UPDATE orders SET delivery_geo_at = delivery_geo_at + INTERVAL 7 HOUR, delivery_geo_attempted_at = delivery_geo_attempted_at + INTERVAL 7 HOUR, delivery_geo_expires_at = delivery_geo_expires_at + INTERVAL 7 HOUR, dispatch_assigned_at = dispatch_assigned_at + INTERVAL 7 HOUR;
UPDATE dispatch_history SET created_at = created_at + INTERVAL 7 HOUR;
UPDATE dispatch_stores SET created_at = created_at + INTERVAL 7 HOUR, updated_at = updated_at + INTERVAL 7 HOUR, geocoded_at = geocoded_at + INTERVAL 7 HOUR, expires_at = expires_at + INTERVAL 7 HOUR;

UPDATE transfer_store_accounts SET updated_at = updated_at + INTERVAL 7 HOUR;
UPDATE transfer_group_accounts SET created_at = created_at + INTERVAL 7 HOUR;
UPDATE transfer_order_receipts SET created_at = created_at + INTERVAL 7 HOUR, confirmed_at = confirmed_at + INTERVAL 7 HOUR, reported_at = reported_at + INTERVAL 7 HOUR;
UPDATE transfer_payment_events SET created_at = created_at + INTERVAL 7 HOUR;

UPDATE vouchers SET start_at = start_at + INTERVAL 7 HOUR, end_at = end_at + INTERVAL 7 HOUR;
UPDATE voucher_uses SET used_at = used_at + INTERVAL 7 HOUR;
UPDATE voucher_assignments SET used_at = used_at + INTERVAL 7 HOUR;
UPDATE voucher_reward_grants SET granted_at = granted_at + INTERVAL 7 HOUR, handed_at = handed_at + INTERVAL 7 HOUR;

UPDATE app_tracking_events SET occurred_at = occurred_at + INTERVAL 7 HOUR;
