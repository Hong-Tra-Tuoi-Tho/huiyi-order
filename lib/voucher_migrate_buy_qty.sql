-- VOUCHER-TEMP: thay cột vouchers.config (JSON) bằng cột buy_qty.
-- Chạy sau voucher_migrate_rename_type.sql.
--   buy_qty = X của Mua X tặng Y (số ly phải mua). Chỉ mã buy_x_get_y có giá trị, loại khác phải NULL (CHECK).
--   Quà tặng (Y) vẫn nằm ở voucher_rewards. Các loại chưa có logic (giảm theo món, đồng giá, freeship)
--   sẽ cần chỗ lưu riêng khi được làm.

ALTER TABLE vouchers
  ADD COLUMN buy_qty INT UNSIGNED NULL AFTER max_discount;

UPDATE vouchers
SET buy_qty = CAST(JSON_UNQUOTE(JSON_EXTRACT(config, '$.buy_qty')) AS UNSIGNED)
WHERE type = 'buy_x_get_y' AND JSON_EXTRACT(config, '$.buy_qty') IS NOT NULL;

ALTER TABLE vouchers
  DROP COLUMN config,
  ADD CONSTRAINT chk_voucher_buy_qty CHECK ((type = 'buy_x_get_y' AND buy_qty IS NOT NULL AND buy_qty > 0) OR (type <> 'buy_x_get_y' AND buy_qty IS NULL));
