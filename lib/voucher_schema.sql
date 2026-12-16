-- VOUCHER-TEMP: module mã giảm giá tạm. Cấu trúc CUỐI CÙNG, dùng để dựng DB mới.
-- Gỡ bỏ: DROP theo thứ tự voucher_catalog_log, voucher_reward_grants, voucher_grant_rules, voucher_grant_fields, voucher_assignments, voucher_uses, voucher_rewards, vouchers, voucher_type.
-- Yêu cầu: bảng members và orders đã tồn tại (id là BIGINT UNSIGNED). MySQL >= 8.0.16 để CHECK có hiệu lực.
-- Mọi DATETIME lưu theo giờ Việt Nam (lib/db.php đặt time_zone +07:00).
--
-- Tự chạy khi ứng dụng khởi động (voucher_schema() ở lib/voucher.php) nếu thiếu bảng; toàn CREATE TABLE IF NOT EXISTS / INSERT IGNORE nên chạy lại an toàn.
-- Không còn file voucher_migrate_*.sql. Sửa cấu trúc về sau: sửa file này cho DB mới VÀ thêm bước nâng cấp (ALTER có kiểm tra) trong voucher_schema() cho DB đã có bảng.
-- Lưu ý: không đặt dấu ; trong chú thích hoặc chuỗi vì voucher_schema() tách câu lệnh theo dấu ;.

-- Loại voucher. Cách tính của từng khóa nằm trong code (voucher_type_logic() ở lib/voucher.php); khóa chưa có logic hiện "Chưa có logic".
CREATE TABLE IF NOT EXISTS voucher_type (
  type_key    VARCHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY,
  label_vi    VARCHAR(120) NOT NULL DEFAULT '',
  label_en    VARCHAR(120) NOT NULL DEFAULT '',
  label_zh    VARCHAR(120) NOT NULL DEFAULT '',
  group_key   ENUM('discount','gift','shipping') NOT NULL DEFAULT 'discount',
  description VARCHAR(255) NOT NULL DEFAULT '',
  status      ENUM('pending','active') NOT NULL DEFAULT 'pending', -- pending: MKT đề xuất, chờ IT viết code | active: đã có code và bật
  admin_id    INT UNSIGNED NULL,                                   -- admin sửa gần nhất (không khóa ngoại)
  updated_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT chk_voucher_type_key CHECK (type_key REGEXP '^[a-z][a-z0-9_]{1,31}$')
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO voucher_type (type_key, label_vi, label_en, label_zh, group_key, description, status) VALUES
  ('percent',       'Giảm theo %',                 'Percent discount',              '百分比折扣',   'discount', 'Giảm theo phần trăm tạm tính, có thể đặt mức giảm tối đa.', 'active'),
  ('fixed',         'Giảm số tiền cố định',        'Fixed amount discount',         '固定金額折扣', 'discount', 'Giảm thẳng một số tiền.', 'active'),
  ('discount_item', 'Giảm theo món / danh mục',    'Discount on items / categories', '指定品項／分類折扣', 'discount', 'Chỉ giảm cho món hoặc danh mục được chọn.', 'active'),
  ('combo_price',   'Đồng giá nhóm món',           'Group flat price',              '組合均一價',   'discount', 'Mua đủ số món trong nhóm thì trả một giá cố định.', 'pending'),
  ('buy_x_get_y',   'Mua X tặng Y',                'Buy X get Y',                   '買 X 送 Y',    'gift',     'Mua đủ X ly thì nhận phần thưởng.', 'active'),
  ('gift',          'Tặng quà (đơn đạt tối thiểu)', 'Gift (minimum order)',         '贈品（滿額）', 'gift',     'Đơn đạt mức tối thiểu thì nhận phần thưởng.', 'active'),
  ('freeship',      'Miễn phí ship',               'Free shipping',                 '免運費',       'shipping', 'Miễn hoặc giảm phí giao hàng.', 'pending'),
  ('game_coupon',   'Mã thưởng mini-game',         'Mini-game coupon',              '小遊戲優惠券', 'gift',     'Hệ thống tự tạo mỗi lần khách trúng thưởng mini-game. Không tạo tay, không hiện ở trang quản lý mã.', 'pending');

CREATE TABLE IF NOT EXISTS vouchers (
  id             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  parent_id      BIGINT UNSIGNED NULL,                  -- mã con phát từ voucher mẫu; NULL = mã cha
  code           VARCHAR(50) CHARACTER SET ascii COLLATE ascii_bin NOT NULL, -- mã khách nhập, lưu IN HOA và đã trim
  type           VARCHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL, -- khóa ngoại sang voucher_type.type_key
  description_vi TEXT NULL,                            -- mô tả mã, không bắt buộc
  description_en TEXT NULL,
  description_zh TEXT NULL,
  value         BIGINT UNSIGNED NOT NULL,             -- ý nghĩa theo type, xem voucher_types() trong lib/voucher.php
                                                       -- percent: 1..100 (%) | fixed: số tiền | discount_item: số tiền giảm mỗi ly | combo_price: giá cố định
                                                       -- freeship: số tiền ship giảm tối đa | gift, buy_x_get_y: luôn 1 (phần thưởng nằm ở voucher_rewards)
  max_discount   BIGINT UNSIGNED NULL,                 -- trần giảm, chỉ dùng cho percent và discount_item (NULL = không trần)
  buy_qty        INT UNSIGNED NULL,                    -- chỉ buy_x_get_y: số ly phải mua cho mỗi lần nhận thưởng (loại khác phải NULL)
  min_order      BIGINT UNSIGNED NOT NULL DEFAULT 0,   -- đơn tối thiểu (tiền hàng, chưa gồm ship)
  total_quota    INT UNSIGNED NULL,                    -- tổng số lượt toàn hệ thống (NULL = không giới hạn)
  used_count     INT UNSIGNED NOT NULL DEFAULT 0,      -- số lượt đã dùng (= số dòng redeemed ở voucher_uses); +1 khi dùng, -1 khi hoàn
  per_user_limit INT UNSIGNED NOT NULL DEFAULT 1,      -- mỗi khách được dùng tối đa mấy lần
  audience       ENUM('all','login','assigned') NOT NULL DEFAULT 'all', -- all: ai cũng dùng; login: phải đăng nhập; assigned: chỉ khách được tặng
  stackable      TINYINT(1) NOT NULL DEFAULT 1,        -- 1: dùng chung được với mã song song khác (tối đa 3 mã / đơn); 0: chỉ dùng một mình
  product_ids    TEXT NULL,                            -- chỉ discount_item: JSON id các món nước được giảm
  auto_apply     TINYINT(1) NOT NULL DEFAULT 0,        -- chỉ discount_item: giỏ có món thì tự áp mã (giỏ cá nhân)
  with_promo     TINYINT(1) NOT NULL DEFAULT 1,        -- chỉ discount_item: 1 = dùng chung với Mua 4 tặng 1 / mini-game
  grant_match    ENUM('all','any') NULL,               -- mã phát theo điều kiện: khớp tất cả hay một trong các điều kiện (NULL = không phát theo điều kiện)
  grant_mode     ENUM('once','auto') NULL,             -- once: phát một lần lúc lưu | auto: phát tiếp cho tài khoản mới khớp
  start_at       DATETIME NOT NULL,                    -- bắt đầu hiệu lực
  end_at         DATETIME NULL,                        -- kết thúc hiệu lực; NULL = không giới hạn thời gian. Hết hạn tính từ cột này, không có status expired
  status         ENUM('running','paused') NOT NULL DEFAULT 'paused',
  created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

  UNIQUE KEY uq_voucher_code (code),
  KEY idx_voucher_parent (parent_id),
  KEY idx_voucher_status_time (status, start_at, end_at),
  CONSTRAINT fk_voucher_type FOREIGN KEY (type) REFERENCES voucher_type (type_key) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT fk_voucher_parent FOREIGN KEY (parent_id) REFERENCES vouchers(id) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT chk_voucher_time CHECK (end_at IS NULL OR start_at < end_at),
  CONSTRAINT chk_voucher_value CHECK (value > 0),
  CONSTRAINT chk_voucher_percent CHECK (type <> 'percent' OR value BETWEEN 1 AND 100),
  CONSTRAINT chk_voucher_max CHECK (max_discount IS NULL OR type IN ('percent','discount_item')),
  CONSTRAINT chk_voucher_buy_qty CHECK ((type = 'buy_x_get_y' AND buy_qty IS NOT NULL AND buy_qty > 0) OR (type <> 'buy_x_get_y' AND buy_qty IS NULL)),
  CONSTRAINT chk_voucher_user_limit CHECK (per_user_limit >= 1),
  CONSTRAINT chk_voucher_quota CHECK (total_quota IS NULL OR used_count <= total_quota)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Phần thưởng của voucher loại gift và buy_x_get_y. Một voucher có thể có nhiều phần thưởng; thứ tự theo id.
-- Số lần nhận = floor(số ly đủ điều kiện / buy_qty) với buy_x_get_y, = 1 với gift; tổng trao = lần nhận * qty.
CREATE TABLE IF NOT EXISTS voucher_rewards (
  id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  voucher_id  BIGINT UNSIGNED NOT NULL,
  kind        ENUM('cheapest_free','gift_drink','gift_topping','game_chance','pickup_gift','voucher','game_prize') NOT NULL,
                                                       -- cheapest_free: ly giá thấp nhất trong giỏ miễn phí
                                                       -- gift_drink / gift_topping: tặng món; config: mode (fixed|choose), product_ids | topping_ids
                                                       -- game_chance: cộng lượt chơi minigame
                                                       -- pickup_gift: quà nhận tại quán; config: title, note, partner_code, show_code
                                                       -- voucher: tặng voucher khác vào ví; config: voucher_id
                                                       -- game_prize: phần thưởng mini-game (chỉ voucher type game_coupon); config: toàn bộ reward_json
  qty         INT UNSIGNED NOT NULL DEFAULT 1,         -- số lượng cho mỗi lần đạt điều kiện
  config      JSON NULL,
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

  KEY idx_reward_voucher (voucher_id),
  CONSTRAINT chk_reward_qty CHECK (qty > 0),
  CONSTRAINT fk_reward_voucher FOREIGN KEY (voucher_id) REFERENCES vouchers(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Mỗi lần dùng mã, ghi cùng giao dịch tạo đơn. Lỗi ở bước nào thì rollback cả đơn nên không cần giữ chỗ.
-- Dòng tự đủ nghĩa nhờ voucher_code + voucher_snapshot nên xóa voucher không ảnh hưởng lịch sử
-- (xóa voucher: voucher_admin_delete ở lib/voucher_admin.php, chỉ cho xóa khi mã đang Tạm dừng / Nháp).
CREATE TABLE IF NOT EXISTS voucher_uses (
  id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  voucher_id      BIGINT UNSIGNED NOT NULL,            -- voucher đã áp. KHÔNG có khóa ngoại: xóa voucher thì cột này chỉ còn là số cũ, lịch sử đọc từ voucher_snapshot
  voucher_code    VARCHAR(50) CHARACTER SET ascii COLLATE ascii_bin NOT NULL, -- mã lúc dùng (bản sao, để tra cứu và thống kê theo mã đã xóa)
  member_id       BIGINT UNSIGNED NULL,                -- khách dùng (NULL = khách vãng lai, audience = all)
  order_id        BIGINT UNSIGNED NOT NULL,            -- đơn hàng áp voucher
  order_amount    BIGINT UNSIGNED NOT NULL,            -- snapshot tiền hàng lúc áp (để đối soát)
  discount_amount BIGINT UNSIGNED NOT NULL,            -- số tiền thực tế được giảm
  status          ENUM('redeemed','refunded') NOT NULL DEFAULT 'redeemed',
                                                       -- redeemed: đã dùng | refunded: admin hủy đơn nên hoàn mã (voucher_refund)
  used_at         DATETIME NULL,                       -- lúc dùng mã
  voucher_snapshot JSON NOT NULL,                      -- bản chụp mã lúc dùng: v, code, type, value, max_discount, buy_qty, min_order, rewards[]

  UNIQUE KEY uq_voucher_order (voucher_id, order_id),
  KEY idx_use_code (voucher_code),
  KEY idx_voucher_member (voucher_id, member_id, status), -- đếm per_user_limit (chỉ tính redeemed)
  KEY idx_use_order (order_id),
  CONSTRAINT chk_use_discount CHECK (discount_amount <= order_amount),
  CONSTRAINT fk_use_member  FOREIGN KEY (member_id)  REFERENCES members(id),
  CONSTRAINT fk_use_order   FOREIGN KEY (order_id)   REFERENCES orders(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Ví voucher. Khách thành viên: member_id có giá trị. Khách chưa đăng nhập (mã mini-game): member_id NULL, nhận ra bằng wallet_token
-- (token ví game, bảng game_wallets). Khi khách đăng nhập và nhận ví, wallet_token đổi sang ví thành viên, member_id vẫn NULL.
CREATE TABLE IF NOT EXISTS voucher_assignments (
  id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  voucher_id  BIGINT UNSIGNED NOT NULL,                -- voucher được tặng
  member_id   BIGINT UNSIGNED NULL,                    -- khách nhận. NULL = khách vãng lai, dùng wallet_token
  source      ENUM('first_login','campaign','manual','rule','game') NOT NULL DEFAULT 'first_login', -- rule: phát tự động theo voucher_grant_rules | game: trúng thưởng mini-game
  status      ENUM('granted','used','revoked') NOT NULL DEFAULT 'granted',
                                                       -- 'used' phải cập nhật CÙNG transaction với voucher_uses.status='redeemed'
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, -- lúc mã được phát cho khách
  used_at     DATETIME NULL,
  wallet_token VARCHAR(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL, -- token ví game của khách vãng lai (member_id NULL). Cùng charset/collation với game_wallets.wallet_token; khóa ngoại sang game_wallets do voucher_schema_upgrade() thêm (game_wallets tạo ở module khác)
  UNIQUE KEY uq_voucher_member (voucher_id, member_id),
  UNIQUE KEY uq_assign_wallet (voucher_id, wallet_token),
  KEY idx_member_status (member_id, status),
  KEY idx_assign_wallet (wallet_token, status),
  CONSTRAINT chk_assign_owner CHECK (member_id IS NOT NULL OR wallet_token IS NOT NULL),
  CONSTRAINT fk_assign_voucher FOREIGN KEY (voucher_id) REFERENCES vouchers(id),
  CONSTRAINT fk_assign_member  FOREIGN KEY (member_id)  REFERENCES members(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Danh mục điều kiện phát mã. Cách tính SQL của từng khóa nằm ở voucher_grant_logic() trong lib/voucher_grant.php;
-- khóa chưa có trong code là "Chưa có logic". Thêm điều kiện mới: viết cách tính trong code rồi INSERT một dòng vào đây.
CREATE TABLE IF NOT EXISTS voucher_grant_fields (
  grant_field_key VARCHAR(40) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY,
  label_vi        VARCHAR(120) NOT NULL,
  label_en        VARCHAR(120) NULL,                   -- trống thì dùng label_vi
  label_zh        VARCHAR(120) NULL,
  unit            ENUM('none','day','point','order','currency') NOT NULL DEFAULT 'none', -- đơn vị hiển thị sau con số
  kind            ENUM('number','month','bool','text','list','date') NOT NULL,            -- loại ô nhập + toán tử
  status          ENUM('pending','active') NOT NULL DEFAULT 'pending', -- pending: chờ IT viết code | active: đã có code và bật
  admin_id        INT UNSIGNED NULL,                                   -- admin sửa gần nhất (không khóa ngoại)
  updated_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO voucher_grant_fields (grant_field_key, label_vi, unit, kind, status) VALUES
  ('birthday_month',      'Tháng sinh nhật',                   'none',     'month',  'active'),
  ('birthday_this_month', 'Sinh nhật trong tháng này',         'none',     'bool',   'active'),
  ('new_since_start',     'Tài khoản tạo sau khi mã bắt đầu',  'none',     'bool',   'active'),
  ('account_age_days',    'Số ngày từ khi tạo tài khoản',      'day',      'number', 'active'),
  ('phone_verified_at',   'Đã xác minh số điện thoại',         'none',     'bool',   'active'),
  ('phone',               'Số điện thoại cụ thể',              'none',     'list',   'active'),
  ('points_balance',      'Điểm tích lũy',                     'point',    'number', 'active'),
  ('zalo_linked',         'Đã liên kết Zalo',                  'none',     'bool',   'active'),
  ('zalo_since_start',    'Liên kết Zalo sau khi mã bắt đầu',  'none',     'bool',   'active'),
  ('order_count',         'Số đơn đã mua (web)',               'order',    'number', 'active'),
  ('order_total',         'Tổng tiền đã mua (web)',            'currency', 'number', 'active'),
  ('days_since_order',    'Số ngày chưa mua',                  'day',      'number', 'active');

-- Điều kiện của từng mã. Cột op phải khớp voucher_grant_ops() trong lib/voucher_grant.php.
-- Khóa duy nhất cho phép khoảng (>= và <=) hoặc nhiều tháng khi "khớp một trong", nhưng chặn lưu trùng hệt một dòng.
CREATE TABLE IF NOT EXISTS voucher_grant_rules (
  id                      BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  voucher_id              BIGINT UNSIGNED NOT NULL,
  grant_field_key         VARCHAR(40) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  grant_fields_kind_op    ENUM('gte','lte','eq','is','contains','in','within_days','older_days','month_eq') NOT NULL,
  grant_fields_kind_value TEXT NOT NULL,
  UNIQUE KEY uq_grant_rule (voucher_id, grant_field_key, grant_fields_kind_op, grant_fields_kind_value(191)),
  KEY idx_grant_rule_field (grant_field_key),
  CONSTRAINT fk_grant_rule_voucher FOREIGN KEY (voucher_id) REFERENCES vouchers(id) ON DELETE CASCADE,
  CONSTRAINT fk_grant_rule_field FOREIGN KEY (grant_field_key) REFERENCES voucher_grant_fields (grant_field_key) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Ghi lại phần thưởng đã trao cho từng đơn. Quà nhận tại quán dùng bảng này để nhân viên biết đơn nào chưa phát.
CREATE TABLE IF NOT EXISTS voucher_reward_grants (
  id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  voucher_id   BIGINT UNSIGNED NOT NULL,               -- KHÔNG có khóa ngoại (xem voucher_uses.voucher_id)
  voucher_code VARCHAR(50) CHARACTER SET ascii COLLATE ascii_bin NOT NULL, -- mã lúc trao (bản sao)
  reward_id    BIGINT UNSIGNED NOT NULL,               -- KHÔNG có khóa ngoại: phần thưởng bị xóa theo voucher, nội dung quà nằm ở snapshot
  member_id    BIGINT UNSIGNED NULL,                   -- NULL = khách vãng lai (quà nhận tại quán)
  order_id     BIGINT UNSIGNED NOT NULL,
  kind         VARCHAR(20) NOT NULL,                   -- snapshot kind lúc trao
  qty          INT UNSIGNED NOT NULL,                  -- tổng số lượng đã trao cho đơn này
  snapshot     JSON NULL,                              -- snapshot cấu hình lúc trao (mã đối tác, món khách đã chọn...)
  status       ENUM('pending','granted','handed_over','cancelled') NOT NULL DEFAULT 'pending',
                                                       -- pending: chờ đơn chốt | granted: đã cộng (lượt chơi, voucher ví)
                                                       -- handed_over: nhân viên đã phát tại quán | cancelled: đơn hủy/hoàn
  granted_at   DATETIME NULL,
  handed_at    DATETIME NULL,
  handed_by    INT UNSIGNED NULL,                      -- id tài khoản admin đã bấm xác nhận phát
  created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

  UNIQUE KEY uq_grant_order_reward (order_id, reward_id),
  KEY idx_grant_status (status, kind),
  KEY idx_grant_member (member_id),
  KEY idx_grant_code (voucher_code),
  CONSTRAINT fk_grant_member  FOREIGN KEY (member_id)  REFERENCES members(id),
  CONSTRAINT fk_grant_order   FOREIGN KEY (order_id)   REFERENCES orders(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Nhật ký thay đổi của voucher_type và voucher_grant_fields: ai tạo, sửa, đổi trạng thái.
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
