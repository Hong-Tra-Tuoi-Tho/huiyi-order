-- VOUCHER-TEMP: nâng bảng vouchers từ 2 loại (percent, fixed) lên 8 loại + cột config.
-- Chạy MỘT lần trên DB đã có bảng vouchers bản cũ. DB mới chỉ cần chạy voucher_schema.sql (đã ở dạng cuối).
ALTER TABLE vouchers
  DROP CHECK chk_voucher_percent,
  DROP CHECK chk_voucher_fixed,
  DROP CHECK chk_voucher_max,
  MODIFY COLUMN type ENUM('percent','fixed','gift_drink','freeship','gift_topping','discount_item','combo_price','buy_x_get_y') NOT NULL,
  ADD COLUMN config JSON NULL AFTER max_discount,
  ADD CONSTRAINT chk_voucher_value CHECK (value > 0),
  ADD CONSTRAINT chk_voucher_percent CHECK (type NOT IN ('percent','discount_item') OR value BETWEEN 1 AND 100),
  ADD CONSTRAINT chk_voucher_max CHECK (max_discount IS NULL OR type IN ('percent','discount_item'));
