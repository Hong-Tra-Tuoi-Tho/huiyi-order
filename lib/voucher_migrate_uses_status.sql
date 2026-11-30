-- VOUCHER-TEMP: voucher_uses.status chỉ còn 2 giá trị.
-- Chạy sau voucher_migrate_uses_drop_time.sql.
--   redeemed  đã dùng (ghi cùng transaction tạo đơn; lỗi thì cả đơn rollback nên không còn giữ chỗ)
--   refunded  admin hủy đơn đã đặt: trả lượt, trả mã về ví khách
--   Bỏ reserved và released (không còn chỗ nào dùng).

UPDATE voucher_uses SET status = 'redeemed' WHERE status = 'reserved';
UPDATE voucher_uses SET status = 'refunded' WHERE status = 'released';

ALTER TABLE voucher_uses
  MODIFY status ENUM('redeemed','refunded') NOT NULL DEFAULT 'redeemed';
