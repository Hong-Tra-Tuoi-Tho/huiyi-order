-- VOUCHER-TEMP: danh sách loại voucher lưu trong DB (trước đây viết cứng trong code + ENUM).
-- Chạy sau voucher_migrate_grant.sql. Logic: voucher_types() / voucher_type_logic() trong lib/voucher.php.
--
--   voucher_type_defs: tên hiển thị, nhóm, nhãn ô giá trị, mô tả, thứ tự, ẩn/hiện của từng loại. Admin sửa được.
--   Cách tính tiền của mỗi loại vẫn nằm trong code theo type_key (voucher_type_logic). Loại chưa có logic
--   thì tạo được nhưng form cảnh báo "Chưa được hỗ trợ tại checkout" và giỏ hàng không cho dùng.
--   vouchers.type đổi từ ENUM sang VARCHAR + khóa ngoại: thêm loại không cần ALTER TABLE.

CREATE TABLE voucher_type_defs (
  type_key     VARCHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  label        VARCHAR(120) NOT NULL,
  group_label  VARCHAR(60) NOT NULL,
  value_label  VARCHAR(120) NOT NULL DEFAULT '',
  description  VARCHAR(255) NOT NULL DEFAULT '',
  sort_order   INT NOT NULL DEFAULT 0,
  is_active    TINYINT(1) NOT NULL DEFAULT 1,
  created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (type_key),
  CONSTRAINT chk_voucher_type_key CHECK (type_key REGEXP '^[a-z][a-z0-9_]{1,31}$')
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO voucher_type_defs (type_key, label, group_label, value_label, description, sort_order) VALUES
  ('percent', 'Giảm theo %', 'Giảm tiền', 'Số % giảm (1-100)', 'Giảm theo phần trăm tạm tính, có thể đặt mức giảm tối đa.', 10),
  ('fixed', 'Giảm số tiền cố định', 'Giảm tiền', 'Số tiền giảm', 'Giảm thẳng một số tiền.', 20),
  ('discount_item', 'Giảm theo món / danh mục', 'Giảm tiền', 'Số % giảm (1-100)', 'Chỉ giảm cho món hoặc danh mục được chọn.', 30),
  ('combo_price', 'Đồng giá nhóm món', 'Giảm tiền', 'Giá cố định cho cả nhóm', 'Mua đủ số món trong nhóm thì trả một giá cố định.', 40),
  ('buy_x_get_y', 'Mua X tặng Y', 'Tặng món', '', 'Mua đủ X ly thì nhận phần thưởng.', 50),
  ('gift', 'Tặng quà (đơn đạt tối thiểu)', 'Tặng món', '', 'Đơn đạt mức tối thiểu thì nhận phần thưởng.', 60),
  ('freeship', 'Miễn phí ship', 'Giao hàng', 'Số km tối đa', 'Miễn hoặc giảm phí giao hàng.', 70);

ALTER TABLE vouchers
  MODIFY type VARCHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL;

ALTER TABLE vouchers
  ADD CONSTRAINT fk_voucher_type FOREIGN KEY (type) REFERENCES voucher_type_defs (type_key) ON DELETE RESTRICT ON UPDATE RESTRICT;
