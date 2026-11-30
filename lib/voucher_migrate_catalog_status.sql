-- Danh mục loại voucher và điều kiện phát mã trở thành "sổ yêu cầu" giữa MKT và IT:
--   status  pending = MKT đề xuất, IT chưa viết code | active = IT đã viết code và bật
--   admin_id = tài khoản admin sửa gần nhất (không có khóa ngoại để xóa tài khoản admin không bị chặn)
-- Mọi thay đổi ghi vào voucher_catalog_log. Không còn chức năng xóa.
-- Chạy sau voucher_migrate_end_at_null.sql. Chạy một lần.

ALTER TABLE voucher_type
  ADD COLUMN status ENUM('pending','active') NOT NULL DEFAULT 'pending' AFTER description,
  ADD COLUMN admin_id INT UNSIGNED NULL AFTER status,
  ADD COLUMN updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP AFTER admin_id;

ALTER TABLE voucher_grant_fields
  ADD COLUMN status ENUM('pending','active') NOT NULL DEFAULT 'pending' AFTER kind,
  ADD COLUMN admin_id INT UNSIGNED NULL AFTER status,
  ADD COLUMN updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP AFTER admin_id;

-- Dòng đang có: loại đã có logic trong code thì active, còn lại pending.
UPDATE voucher_type SET status = 'active' WHERE type_key IN ('percent', 'fixed', 'buy_x_get_y', 'gift');
UPDATE voucher_grant_fields SET status = 'active'
 WHERE grant_field_key IN ('birthday_month','birthday_this_month','new_since_start','account_age_days','phone_verified_at',
                           'phone','points_balance','zalo_linked','zalo_since_start','order_count','order_total','days_since_order');

CREATE TABLE IF NOT EXISTS voucher_catalog_log (
  id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  catalog    ENUM('type','grant_field') NOT NULL,
  item_key   VARCHAR(40) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  action     ENUM('create','edit','status') NOT NULL,
  old_status ENUM('pending','active') NULL,
  new_status ENUM('pending','active') NULL,
  admin_id   INT UNSIGNED NULL,
  note       VARCHAR(255) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_catalog_item (catalog, item_key, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
