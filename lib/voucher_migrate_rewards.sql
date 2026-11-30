-- VOUCHER-TEMP: gộp gift_drink / gift_topping vào bảng phần thưởng.
-- Chạy MỘT lần, SAU lib/voucher_migrate_types.sql, và SAU KHI đã chạy lib/voucher_schema.sql (để có bảng voucher_rewards).
-- Voucher gift_drink / gift_topping cũ được đổi thành type 'gift' + một dòng voucher_rewards.

-- 1. Thêm tạm 'gift' vào ENUM, giữ các loại cũ.
ALTER TABLE vouchers
  MODIFY COLUMN type ENUM('percent','fixed','gift_drink','freeship','gift_topping','discount_item','combo_price','buy_x_get_y','gift') NOT NULL;

-- 2. Chuyển cấu hình quà tặng cũ sang voucher_rewards.
INSERT INTO voucher_rewards (voucher_id, kind, qty, config)
SELECT id, type, value,
       JSON_OBJECT('mode', JSON_UNQUOTE(JSON_EXTRACT(config, '$.mode')),
                   IF(type = 'gift_drink', 'product_ids', 'topping_ids'),
                   JSON_EXTRACT(config, IF(type = 'gift_drink', '$.product_ids', '$.topping_ids')))
FROM vouchers
WHERE type IN ('gift_drink', 'gift_topping');

-- 3. Đổi voucher cũ thành loại gift.
UPDATE vouchers SET type = 'gift', value = 1, config = NULL WHERE type IN ('gift_drink', 'gift_topping');

-- 4. Bỏ hai loại cũ khỏi ENUM; buy_x_get_y cũng không dùng value làm số tặng nữa (phần thưởng ở voucher_rewards).
ALTER TABLE vouchers
  MODIFY COLUMN type ENUM('percent','fixed','discount_item','combo_price','buy_x_get_y','gift','freeship') NOT NULL;
