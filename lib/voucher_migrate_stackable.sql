-- VOUCHER-TEMP: cho phép một đơn dùng nhiều mã giảm giá cùng lúc (tối đa 3 mã).
-- Chạy sau voucher_migrate_audience.sql.
--   stackable = 1: mã dùng chung được với các mã song song khác.
--   stackable = 0: mã chỉ dùng một mình; đã chọn mã này thì các mã khác bị khóa, và ngược lại.
-- Bảng voucher_uses không cần đổi: khóa uq_voucher_order (voucher_id, order_id) đã cho một đơn có nhiều mã.

ALTER TABLE vouchers
  ADD COLUMN stackable TINYINT(1) NOT NULL DEFAULT 1
  COMMENT '1 = áp dụng song song với mã khác, 0 = không'
  AFTER audience;
