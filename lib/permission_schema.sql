-- PHAN-QUYEN: module phân quyền theo chức vụ (RBAC) dùng chung cho nhiều loại tài khoản.
-- Cấu trúc CUỐI CÙNG, dùng để dựng DB mới. Được nạp bởi hrp_schema() ở lib/permissions.php.
--
-- Ý tưởng: mỗi loại tài khoản là một "guard" (hiện có 'admin', sau này thêm 'partner' hoặc 'member' mà không phải đổi cấu trúc).
-- Chức vụ, quyền và gán quyền đều mang guard, nên chức vụ của admin không lẫn với chức vụ của partner.
-- account_id trỏ tới admins.id hoặc partners.id tùy guard. Đó là liên kết logic, không có khóa ngoại cứng,
-- nên khi xóa tài khoản thì code phải xóa luôn dòng trong account_roles và account_permissions cùng transaction.
--
-- 5 bảng: roles, permissions, role_permissions, account_roles, account_permissions.
-- Quyền có hai loại: page (một màn hình, không có cha) và action (một thao tác trên page, bắt buộc có page cha cùng guard).
-- Không có nhóm trong DB. Nhóm hiển thị trên giao diện sẽ gom bằng mảng PHP theo route_path.
--
-- route_path: danh sách mẫu đường dẫn, cách nhau bằng dấu phẩy, tính từ thư mục gốc của ứng dụng, viết thường, không có query string.
-- Ví dụ admin/product*.php hoặc admin/index.php,admin/order.php. Ký tự * khớp mọi ký tự trừ dấu /.
-- Glob chỉ để tìm ra route này cần quyền nào, KHÔNG dùng để cấp quyền. Thứ tự ưu tiên: khớp chính xác, glob cụ thể hơn, glob tổng quát hơn, từ chối.
-- Độ cụ thể của glob là độ dài chuỗi cố định đứng trước ký tự * đầu tiên. Hai mẫu cùng độ cụ thể mà có thể cùng khớp một đường dẫn là xung đột (hrp_catalog_conflicts).
-- element_selector: mảng JSON các CSS selector, ví dụ ["a[href*=\"export.php\"]","#btn-export"]. Một quyền có thể kiểm soát nhiều phần tử.
-- NULL hoặc mảng rỗng là không kiểm soát phần tử nào. DB bắt buộc là mảng gồm các chuỗi không rỗng (tối đa 255 ký tự) và không trùng nhau.
-- Chỉ là gợi ý giao diện để ẩn phần tử. KHÔNG phải cơ chế bảo mật, backend vẫn phải kiểm tra mã quyền.
--
-- Quyền thực tế của một tài khoản = quyền của chức vụ, nhưng quyền riêng (account_permissions) được ưu tiên hơn: allow=1 cấp thêm, allow=0 thu hồi.
-- Action chỉ có hiệu lực khi page cha có hiệu lực. Thu hồi page không xóa cấu hình action, chỉ vô hiệu hóa chúng.
-- Chức vụ owner của guard tương ứng bỏ qua kiểm tra RBAC (nhưng không bỏ qua đăng nhập, guard, hay phạm vi dữ liệu). Xem permissions.php.
--
-- Chạy lại nhiều lần an toàn. Danh mục quyền (permissions) chỉ được THÊM quyền mới, không ghi đè quyền đã có,
-- vì admin tự cấu hình tên, route_path, element_selector và thứ tự qua giao diện. Dòng đã tồn tại thì bỏ qua (ON DUPLICATE KEY UPDATE permissions.id = permissions.id, không dùng INSERT IGNORE để lỗi khóa ngoại hay CHECK vẫn báo ra).
-- Hệ quả: sửa tên hay route của một quyền đã seed ngay trong file này không tác động DB đang chạy, phải sửa qua giao diện hoặc viết bước nâng cấp.
-- Phần gán quyền mặc định cho chức vụ hệ thống chỉ chạy khi chức vụ đó chưa có quyền nào, để không ghi đè chỉnh sửa của admin.
-- Quyền mới thêm về sau không tự được gán cho admin hay operator, owner thì luôn có nhờ bypass.
-- Yêu cầu: bảng admins đã có cột role. MySQL >= 8.0.17 (CHECK có hiệu lực từ 8.0.16, JSON_SCHEMA_VALID từ 8.0.17).
-- Lưu ý: không đặt dấu chấm phẩy hoặc hai dấu gạch ngang liền nhau trong chú thích hay chuỗi, vì loader tách câu lệnh theo dấu chấm phẩy.

-- 1. Chức vụ.
CREATE TABLE IF NOT EXISTS roles (
  id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  guard       VARCHAR(16) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  code        VARCHAR(40) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  name        VARCHAR(120) NOT NULL,
  is_system   TINYINT(1) NOT NULL DEFAULT 0,
  created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_roles_guard_code (guard, code),
  UNIQUE KEY uq_roles_guard_id (guard, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 2. Danh mục quyền (cây hai tầng: page và action).
-- parent_kind là cột sinh tự động: bằng 'page' khi là action, NULL khi là page.
-- Khóa ngoại ghép (guard, parent_id, parent_kind) buộc cha của action phải là một PAGE cùng guard. Action không thể là cha của action.
CREATE TABLE IF NOT EXISTS permissions (
  id                BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  guard             VARCHAR(16) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  code              VARCHAR(60) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  name_vi           VARCHAR(160) NOT NULL DEFAULT '',
  name_en           VARCHAR(160) NOT NULL DEFAULT '',
  name_zh           VARCHAR(160) NOT NULL DEFAULT '',
  type              ENUM('page','action') NOT NULL,
  parent_id         BIGINT UNSIGNED NULL,
  parent_kind       ENUM('page','action') GENERATED ALWAYS AS (IF(type = 'action', 'page', NULL)) STORED,
  route_path        VARCHAR(500) CHARACTER SET ascii COLLATE ascii_bin NULL,
  element_selector  JSON NULL,
  sort_order        INT NOT NULL DEFAULT 0,
  UNIQUE KEY uq_permissions_guard_code (guard, code),
  UNIQUE KEY uq_permissions_guard_id (guard, id),
  UNIQUE KEY uq_permissions_guard_id_type (guard, id, type),
  CONSTRAINT chk_permissions_parent
    CHECK ((type = 'page' AND parent_id IS NULL) OR (type = 'action' AND parent_id IS NOT NULL)),
  CONSTRAINT chk_permissions_selector
    CHECK (element_selector IS NULL OR JSON_SCHEMA_VALID('{"type":"array","items":{"type":"string","minLength":1,"maxLength":255},"uniqueItems":true}', element_selector)),
  CONSTRAINT fk_permissions_parent
    FOREIGN KEY (guard, parent_id, parent_kind) REFERENCES permissions (guard, id, type) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 3. Quyền của từng chức vụ. Cột guard cùng khóa ngoại ghép chặn việc gán quyền của guard này cho chức vụ của guard khác.
CREATE TABLE IF NOT EXISTS role_permissions (
  guard          VARCHAR(16) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  role_id        BIGINT UNSIGNED NOT NULL,
  permission_id  BIGINT UNSIGNED NOT NULL,
  PRIMARY KEY (role_id, permission_id),
  KEY idx_role_permissions_permission (permission_id),
  CONSTRAINT fk_role_permissions_role
    FOREIGN KEY (guard, role_id) REFERENCES roles (guard, id) ON DELETE CASCADE,
  CONSTRAINT fk_role_permissions_permission
    FOREIGN KEY (guard, permission_id) REFERENCES permissions (guard, id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 4. Gán chức vụ cho tài khoản. Mỗi tài khoản một chức vụ. Muốn một người giữ nhiều chức vụ thì đổi khóa chính thành (guard, account_id, role_id).
-- Không cho xóa chức vụ đang có người dùng (RESTRICT).
CREATE TABLE IF NOT EXISTS account_roles (
  guard       VARCHAR(16) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  account_id  BIGINT UNSIGNED NOT NULL,
  role_id     BIGINT UNSIGNED NOT NULL,
  PRIMARY KEY (guard, account_id),
  KEY idx_account_roles_role (role_id),
  CONSTRAINT fk_account_roles_role
    FOREIGN KEY (guard, role_id) REFERENCES roles (guard, id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 5. Quyền riêng của tài khoản. Ưu tiên hơn quyền của chức vụ: allow=1 cấp thêm, allow=0 thu hồi dù chức vụ có quyền đó.
CREATE TABLE IF NOT EXISTS account_permissions (
  guard          VARCHAR(16) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  account_id     BIGINT UNSIGNED NOT NULL,
  permission_id  BIGINT UNSIGNED NOT NULL,
  allow          TINYINT(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (guard, account_id, permission_id),
  KEY idx_account_permissions_permission (permission_id),
  CONSTRAINT fk_account_permissions_permission
    FOREIGN KEY (guard, permission_id) REFERENCES permissions (guard, id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------------------------------------------------------------------------
-- Danh mục quyền xem (page) của guard admin. Mã quyền dạng khu_vực.hành_động.
-- Mọi route nằm trong DB phải có trong danh sách này, route không khai báo sẽ bị từ chối với mọi chức vụ trừ owner.
-- ---------------------------------------------------------------------------
INSERT INTO permissions (guard, code, name_vi, name_en, name_zh, type, route_path, element_selector, sort_order) VALUES
  ('admin', 'order.view',             'Xem và xử lý đơn hàng',        'View and handle orders',        '檢視與處理訂單',   'page', 'admin/index.php,admin/order.php,admin/api_new_orders.php,admin/push_subscription.php,admin/payment_export.php,mobile-admin/*.php', NULL, 10),
  ('admin', 'product.manage',         'Quản lý đồ uống',              'Manage products',               '商品管理',         'page', 'admin/product*.php',          NULL, 110),
  ('admin', 'category.manage',        'Quản lý danh mục',             'Manage categories',             '分類管理',         'page', 'admin/categories.php',        NULL, 120),
  ('admin', 'topping.manage',         'Quản lý topping',              'Manage toppings',               '配料管理',         'page', 'admin/topping*.php',          NULL, 130),
  ('admin', 'combo.manage',           'Quản lý combo',                'Manage combos',                 '套餐管理',         'page', 'admin/combo*.php',            NULL, 140),
  ('admin', 'profile.manage',         'Quản lý đá và đường',          'Manage ice and sugar',          '甜度冰量管理',     'page', 'admin/profiles.php',          NULL, 150),
  ('admin', 'game.manage',            'Quản lý mini game',            'Manage mini game',              '小遊戲管理',       'page', 'admin/game.php',              NULL, 160),
  ('admin', 'game_wheel.manage',      'Quản lý vòng quay may mắn',    'Manage prize wheel',            '幸運轉盤管理',     'page', 'admin/mini-game.php',         NULL, 165),
  ('admin', 'voucher.manage',         'Quản lý mã giảm giá',          'Manage vouchers',               '優惠碼管理',       'page', 'admin/vouchers.php',          NULL, 170),
  ('admin', 'banner.manage',          'Quản lý banner',               'Manage banners',                '首頁橫幅管理',     'page', 'admin/banners.php',           NULL, 180),
  ('admin', 'store.manage',           'Quản lý chi nhánh',            'Manage stores',                 '門市管理',         'page', 'admin/stores.php',            NULL, 210),
  ('admin', 'payment_account.manage', 'Quản lý tài khoản thu',        'Manage payment accounts',       '收款帳戶管理',     'page', 'admin/payment_accounts.php',  NULL, 220),
  ('admin', 'member.view',            'Xem thành viên',               'View members',                  '檢視會員',         'page', 'admin/members.php',           NULL, 310),
  ('admin', 'member.settings',        'Thiết lập thành viên',         'Member settings',               '會員設定',         'page', 'admin/member-settings.php',   NULL, 340),
  ('admin', 'dashboard.view',         'Xem thống kê truy cập',        'View traffic statistics',       '檢視訪問統計',     'page', 'admin/dashboard.php',         NULL, 410),
  ('admin', 'settings.manage',        'Thiết lập hệ thống',           'Manage system settings',        '系統設定',         'page', 'admin/settings.php',          NULL, 420),
  ('admin', 'developer.view',         'Xem tài liệu nhà phát triển',  'View developer docs',           '檢視開發文件',     'page', 'admin/developer.php',         NULL, 430),
  ('admin', 'account.manage',         'Quản lý tài khoản',            'Manage accounts',               '帳號管理',         'page', 'admin/accounts.php',          NULL, 440),
  ('admin', 'role.manage',            'Quản lý chức vụ và quyền',     'Manage roles and permissions',  '職務與權限管理',   'page', 'admin/roles.php',             NULL, 450)
ON DUPLICATE KEY UPDATE permissions.id = permissions.id;

-- Mặc định CHỈ có quyền xem (page). Không seed quyền thao tác (action) nào.
-- Quyền thao tác do admin tự tạo trong giao diện (tab Danh mục quyền): gắn vào một page và chọn phần tử (element_selector) cần kiểm soát.
-- Máy chủ chặn POST theo chính cấu hình đó (hrp_action_gate trong lib/permission_ui.php), không có bảng viết tay trong code.

-- Chức vụ hệ thống. Mã owner, admin, operator khớp với giá trị cột admins.role hiện có.
INSERT IGNORE INTO roles (guard, code, name, is_system) VALUES
  ('admin', 'owner',    'Chủ sở hữu',          1),
  ('admin', 'admin',    'Quản trị viên',       1),
  ('admin', 'operator', 'Nhân viên đơn hàng',  1);

-- owner: toàn bộ quyền (code còn bỏ qua kiểm tra, dòng này để màn hình phân quyền hiển thị đầy đủ).
INSERT IGNORE INTO role_permissions (guard, role_id, permission_id)
SELECT 'admin', r.id, p.id
FROM roles r
JOIN permissions p ON p.guard = 'admin'
WHERE r.guard = 'admin' AND r.code = 'owner'
  AND NOT EXISTS (SELECT 1 FROM role_permissions x WHERE x.role_id = r.id);

-- admin: giống hiện trạng, tức mọi quyền trừ quản lý tài khoản và chức vụ.
INSERT IGNORE INTO role_permissions (guard, role_id, permission_id)
SELECT 'admin', r.id, p.id
FROM roles r
JOIN permissions p ON p.guard = 'admin' AND p.code NOT IN ('account.manage', 'role.manage')
WHERE r.guard = 'admin' AND r.code = 'admin'
  AND NOT EXISTS (SELECT 1 FROM role_permissions x WHERE x.role_id = r.id);

-- operator: giống hiện trạng, chỉ xem và xử lý đơn, không xuất file.
INSERT IGNORE INTO role_permissions (guard, role_id, permission_id)
SELECT 'admin', r.id, p.id
FROM roles r
JOIN permissions p ON p.guard = 'admin' AND p.code = 'order.view'
WHERE r.guard = 'admin' AND r.code = 'operator'
  AND NOT EXISTS (SELECT 1 FROM role_permissions x WHERE x.role_id = r.id);

-- Chuyển tài khoản admin hiện có sang bảng mới theo cột admins.role cũ. Giữ nguyên cột cũ trong giai đoạn chuyển đổi.
INSERT IGNORE INTO account_roles (guard, account_id, role_id)
SELECT 'admin', a.id, r.id
FROM admins a
JOIN roles r ON r.guard = 'admin' AND r.code = a.role;
