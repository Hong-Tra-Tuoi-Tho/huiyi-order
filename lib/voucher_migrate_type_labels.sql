-- VOUCHER-TEMP: voucher_type_defs đa ngôn ngữ, nhóm dạng ENUM, bỏ sort_order.
-- Chạy sau voucher_migrate_reward_grants.sql.
--   label        -> label_vi, label_en, label_zh (thiếu en/zh thì hiện tiếng Việt)
--   group_label  -> group_key ENUM(discount, gift, shipping), chữ hiển thị của nhóm nằm trong code theo ngôn ngữ
--   sort_order   bỏ, danh sách xếp theo nhóm rồi theo type_key

ALTER TABLE voucher_type_defs
  ADD COLUMN label_vi VARCHAR(120) NOT NULL DEFAULT '' AFTER type_key,
  ADD COLUMN label_en VARCHAR(120) NOT NULL DEFAULT '' AFTER label_vi,
  ADD COLUMN label_zh VARCHAR(120) NOT NULL DEFAULT '' AFTER label_en,
  ADD COLUMN group_key ENUM('discount','gift','shipping') NOT NULL DEFAULT 'discount' AFTER label_zh;

UPDATE voucher_type_defs SET label_vi = label;

UPDATE voucher_type_defs SET group_key = CASE group_label
  WHEN 'Tặng món' THEN 'gift'
  WHEN 'Giao hàng' THEN 'shipping'
  ELSE 'discount' END;

UPDATE voucher_type_defs SET label_en = 'Percent discount', label_zh = '百分比折扣' WHERE type_key = 'percent';
UPDATE voucher_type_defs SET label_en = 'Fixed amount discount', label_zh = '固定金額折扣' WHERE type_key = 'fixed';
UPDATE voucher_type_defs SET label_en = 'Discount on items / categories', label_zh = '指定品項／分類折扣' WHERE type_key = 'discount_item';
UPDATE voucher_type_defs SET label_en = 'Group flat price', label_zh = '組合均一價' WHERE type_key = 'combo_price';
UPDATE voucher_type_defs SET label_en = 'Buy X get Y', label_zh = '買 X 送 Y' WHERE type_key = 'buy_x_get_y';
UPDATE voucher_type_defs SET label_en = 'Gift (minimum order)', label_zh = '贈品（滿額）' WHERE type_key = 'gift';
UPDATE voucher_type_defs SET label_en = 'Free shipping', label_zh = '免運費' WHERE type_key = 'freeship';

ALTER TABLE voucher_type_defs
  DROP COLUMN label,
  DROP COLUMN group_label,
  DROP COLUMN sort_order;
