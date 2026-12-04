<?php

/**
 * VOUCHER-TEMP: module mã giảm giá tạm, độc lập với hệ thống khuyến mãi cũ.
 * Bảng: vouchers, voucher_assignments, voucher_uses (tự tạo khi ứng dụng chạy, xem voucher_schema() và lib/voucher_schema.sql).
 *
 * Giao diện chính (sau này thay hướng khuyến mãi mới chỉ cần thay ruột các hàm này):
 *   voucher_validate()  kiểm tra mã và tính tiền giảm, không ghi DB
 *   voucher_redeem()    ghi dùng mã cho đơn (cùng transaction tạo đơn; lỗi thì cả đơn rollback)
 *   (Không hoàn mã: đơn bị hủy thì mã vẫn tính là đã dùng, lượt và mã trong ví không được trả lại.)
 *
 * Quy ước:
 *   - Tiền là số nguyên (đơn vị nhỏ nhất của tiền tệ, cùng đơn vị với giá trong giỏ hàng).
 *   - $subtotal là tiền hàng, chưa gồm ship. Voucher dùng cùng lúc với ưu đãi của promotions.php.
 *   - Một đơn dùng tối đa voucher_max_per_order() mã (admin nhập). Nhiều mã chỉ khi tất cả có stackable = 1 (xem voucher_stack_error).
 *   - Mọi mốc thời gian trong DB là giờ Việt Nam (UTC+7), so sánh bằng NOW().
 *   - Hàm ghi DB ném RuntimeException với mã lỗi (vd 'voucher_exhausted'); voucher_validate trả mảng.
 */

require_once __DIR__ . '/voucher_grant.php';
require_once __DIR__ . '/voucher_rewards.php';
require_once __DIR__ . '/game_vouchers.php';

const VOUCHER_MAX_PER_ORDER_DEFAULT = 3;
const VOUCHER_MAX_PER_ORDER_LIMIT = 10;

/** Số mã tối đa mỗi đơn, admin nhập ở trang Mã giảm giá (setting voucher_max_per_order). Luôn trong 1..10. */
function voucher_max_per_order(): int
{
    $value = (int)setting('voucher_max_per_order', (string)VOUCHER_MAX_PER_ORDER_DEFAULT);
    if ($value < 1) {
        return VOUCHER_MAX_PER_ORDER_DEFAULT;
    }
    return min($value, VOUCHER_MAX_PER_ORDER_LIMIT);
}

/** Công tắc bật/tắt toàn bộ voucher. Mặc định tắt. */
function voucher_enabled(): bool
{
    return setting('voucher_enabled', '0') === '1';
}

/** Các bảng của module voucher, thứ tự tạo (bảng cha trước). Dùng để kiểm tra nhanh đã đủ chưa. */
const VOUCHER_TABLES = [
    'voucher_type', 'vouchers', 'voucher_rewards', 'voucher_uses', 'voucher_assignments',
    'voucher_grant_fields', 'voucher_grant_rules', 'voucher_reward_grants', 'voucher_catalog_log',
];

/**
 * Tự tạo bảng voucher khi ứng dụng chạy (giống ensure_*_schema của các module khác).
 * Chạy lib/voucher_schema.sql: toàn câu CREATE TABLE IF NOT EXISTS / INSERT IGNORE nên chạy lại không hại gì.
 * Đã đủ bảng thì chỉ tốn một câu truy vấn. Lỗi (thiếu quyền CREATE, thiếu bảng members/orders...) chỉ ghi log,
 * không làm sập trang; voucher_tables_ready() sẽ trả false và tính năng voucher tự tắt.
 * Sửa cấu trúc về sau: sửa voucher_schema.sql cho DB mới VÀ thêm bước nâng cấp ở đây cho DB đã có bảng.
 */
function voucher_schema(): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;
    try {
        $in = "'" . implode("','", VOUCHER_TABLES) . "'";
        $have = (int)db()->query(
            "SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ($in)"
        )->fetchColumn();
        if ($have === count(VOUCHER_TABLES)) {
            voucher_schema_upgrade();
            return;
        }
        $sql = (string)file_get_contents(__DIR__ . '/voucher_schema.sql');
        // Bỏ chú thích "-- ..." (cả cuối dòng) rồi tách từng câu lệnh theo dấu ;
        $sql = preg_replace('/--[^

]*/', '', $sql);
        foreach (explode(';', $sql) as $statement) {
            $statement = trim($statement);
            if ($statement === '') {
                continue;
            }
            db()->exec($statement);
        }
        voucher_schema_upgrade();
    } catch (Throwable $e) {
        error_log('voucher_schema: ' . $e->getMessage());
    }
}

/**
 * Nâng cấp DB đã có đủ bảng lên cấu trúc mới (mỗi bước tự kiểm tra, chạy lại an toàn).
 *   1. voucher_assignments: member_id cho phép NULL, thêm source 'game', khóa duy nhất (voucher_id, wallet_token) thay cho wallet_token,
 *      wallet_token cùng collation với game_wallets + khóa ngoại fk_assign_wallet, CHECK phải có chủ (member_id hoặc wallet_token).
 *   2. voucher_rewards.kind: thêm 'game_prize'.
 *   3. voucher_type: thêm loại 'game_coupon' (mã thưởng mini-game, thay cho bảng customer_coupons cũ).
 * Mỗi bước nằm trong try riêng: một bước lỗi (vd thiếu quyền ALTER) không chặn các bước sau.
 */
function voucher_schema_upgrade(): void
{
    $pdo = db();
    $column = function (string $table, string $name) use ($pdo): ?array {
        $st = $pdo->prepare('SELECT IS_NULLABLE, COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?');
        $st->execute([$table, $name]);
        return $st->fetch() ?: null;
    };
    $indexExists = function (string $table, string $name) use ($pdo): bool {
        $st = $pdo->prepare('SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND INDEX_NAME = ?');
        $st->execute([$table, $name]);
        return (int)$st->fetchColumn() > 0;
    };

    try {
        $member = $column('voucher_assignments', 'member_id');
        if ($member !== null && $member['IS_NULLABLE'] === 'NO') {
            $pdo->exec('ALTER TABLE voucher_assignments MODIFY member_id BIGINT UNSIGNED NULL');
        }
        $source = $column('voucher_assignments', 'source');
        if ($source !== null && !str_contains((string)$source['COLUMN_TYPE'], "'game'")) {
            $pdo->exec("ALTER TABLE voucher_assignments MODIFY source ENUM('first_login','campaign','manual','rule','game') NOT NULL DEFAULT 'first_login'");
        }
        if ($indexExists('voucher_assignments', 'uq_assign_wallet_token')) {
            $pdo->exec('ALTER TABLE voucher_assignments DROP INDEX uq_assign_wallet_token');
        }
        if (!$indexExists('voucher_assignments', 'uq_assign_wallet')) {
            $pdo->exec('ALTER TABLE voucher_assignments ADD UNIQUE KEY uq_assign_wallet (voucher_id, wallet_token)');
        }
        if (!$indexExists('voucher_assignments', 'idx_assign_wallet')) {
            $pdo->exec('ALTER TABLE voucher_assignments ADD KEY idx_assign_wallet (wallet_token, status)');
        }
        // wallet_token cùng charset/collation với game_wallets.wallet_token thì mới tạo được khóa ngoại và JOIN dùng được index.
        $walletCol = $pdo->query("SELECT COLLATION_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'game_wallets' AND COLUMN_NAME = 'wallet_token'")->fetchColumn();
        if (is_string($walletCol) && $walletCol !== '') {
            $mine = $pdo->query("SELECT COLLATION_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'voucher_assignments' AND COLUMN_NAME = 'wallet_token'")->fetchColumn();
            if ($mine !== $walletCol) {
                $charset = explode('_', $walletCol)[0];
                $pdo->exec("ALTER TABLE voucher_assignments MODIFY wallet_token VARCHAR(64) CHARACTER SET $charset COLLATE $walletCol NULL");
            }
            $fk = $pdo->query("SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'voucher_assignments' AND CONSTRAINT_NAME = 'fk_assign_wallet'")->fetchColumn();
            if ((int)$fk === 0) {
                $pdo->exec('ALTER TABLE voucher_assignments ADD CONSTRAINT fk_assign_wallet FOREIGN KEY (wallet_token) REFERENCES game_wallets (wallet_token) ON DELETE RESTRICT ON UPDATE RESTRICT');
                // Không dùng CASCADE: MySQL cấm cột có CHECK (chk_assign_owner) đồng thời nằm trong khóa ngoại CASCADE. Code không xóa / đổi token của game_wallets.
            }
        }
        $check = $pdo->query("SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'voucher_assignments' AND CONSTRAINT_NAME = 'chk_assign_owner'")->fetchColumn();
        if ((int)$check === 0) {
            $pdo->exec('ALTER TABLE voucher_assignments ADD CONSTRAINT chk_assign_owner CHECK (member_id IS NOT NULL OR wallet_token IS NOT NULL)');
        }
    } catch (Throwable $e) {
        error_log('voucher_schema_upgrade assignments: ' . $e->getMessage());
    }

    try {
        $kind = $column('voucher_rewards', 'kind');
        if ($kind !== null && !str_contains((string)$kind['COLUMN_TYPE'], "'game_prize'")) {
            $pdo->exec("ALTER TABLE voucher_rewards MODIFY kind ENUM('cheapest_free','gift_drink','gift_topping','game_chance','pickup_gift','voucher','game_prize') NOT NULL");
        }
    } catch (Throwable $e) {
        error_log('voucher_schema_upgrade rewards: ' . $e->getMessage());
    }

    try {
        $status = $column('voucher_type', 'status') !== null ? 'pending' : null;
        if ($status !== null) {
            $pdo->exec("INSERT IGNORE INTO voucher_type (type_key, label_vi, label_en, label_zh, group_key, description, status)
                        VALUES ('game_coupon', 'Mã thưởng mini-game', 'Mini-game coupon', '小遊戲優惠券', 'gift',
                                'Hệ thống tự tạo mỗi lần khách trúng thưởng mini-game. Không tạo tay, không hiện ở trang quản lý mã.', 'pending')");
        }
    } catch (Throwable $e) {
        error_log('voucher_schema_upgrade type: ' . $e->getMessage());
    }
}

/** Đã đủ các bảng voucher chưa (voucher_schema() tự tạo). */
function voucher_tables_ready(): bool
{
    static $ready = null;
    if ($ready !== null) {
        return $ready;
    }
    $sql = "SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('vouchers','voucher_assignments','voucher_uses')";
    $ready = (int)db()->query($sql)->fetchColumn() === 3;
    return $ready;
}

/** Chuẩn hóa mã khách nhập: trim, IN HOA. Trả '' nếu sai định dạng. */
function voucher_normalize_code($code): string
{
    if (!is_string($code)) {
        return '';
    }
    $code = strtoupper(trim($code));
    if (!preg_match('/^[A-Z0-9_-]{3,50}$/', $code)) {
        return '';
    }
    return $code;
}

/** Chạy $fn trong transaction; nếu caller đã mở transaction thì dùng luôn transaction đó. */
function voucher_in_transaction(callable $fn)
{
    $pdo = db();
    if ($pdo->inTransaction()) {
        return $fn();
    }
    $pdo->beginTransaction();
    try {
        $result = $fn();
        $pdo->commit();
        return $result;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

/**
 * Phần logic của từng loại voucher (phải viết bằng code, theo type_key):
 *   ready    true khi đã có cách tính tiền ở giỏ hàng / checkout (voucher_calc_discount). false thì voucher_check từ chối.
 *   rewards  loại dùng phần thưởng (bảng voucher_rewards) thay cho cột value
 *   config   thông số riêng loại này cần (buy_qty là cột vouchers.buy_qty; các khóa khác chưa có chỗ lưu nên loại đó chưa tạo được)
 * Tên hiển thị, nhóm, thứ tự, ẩn/hiện nằm ở bảng voucher_type (admin sửa được).
 */
function voucher_type_logic(): array
{
    return [
        'percent' => ['ready' => true, 'config' => []],
        'fixed' => ['ready' => true, 'config' => []],
        'discount_item' => ['ready' => false, 'config' => ['product_ids', 'category_ids']],
        'combo_price' => ['ready' => false, 'config' => ['qty', 'product_ids', 'category_ids']],
        // Mua X tặng Y: đã có logic cho phần thưởng "Miễn phí ly giá thấp nhất"; phần thưởng khác xem voucher_supported().
        'buy_x_get_y' => ['ready' => true, 'rewards' => true, 'config' => ['buy_qty']],
        'gift' => ['ready' => true, 'rewards' => true, 'config' => []],
        'freeship' => ['ready' => false, 'config' => ['max_ship_discount']],
    ];
}

/** Bảng voucher_type đã có chưa. */
function voucher_type_table_ready(): bool
{
    static $ready = null;
    if ($ready === null) {
        $sql = "SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'voucher_type'";
        $ready = (int)db()->query($sql)->fetchColumn() === 1;
    }
    return $ready;
}

/** Bảng voucher_type đã có cột status và bảng nhật ký chưa. */
function voucher_catalog_ready(): bool
{
    static $ready = null;
    if ($ready === null) {
        $sql = "SELECT COUNT(*) FROM information_schema.COLUMNS
                WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'voucher_type' AND COLUMN_NAME = 'status'";
        $ready = (int)db()->query($sql)->fetchColumn() === 1
            && (int)db()->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'voucher_catalog_log'")->fetchColumn() === 1;
    }
    return $ready;
}

/** Id tài khoản admin đang đăng nhập (null nếu không có). */
function voucher_current_admin_id(): ?int
{
    $id = (int)($_SESSION['admin_id'] ?? 0);
    return $id > 0 ? $id : null;
}

/**
 * Ghi một dòng nhật ký thay đổi của danh mục.
 *   $catalog 'type' | 'grant_field'; $action 'create' | 'edit' | 'status'
 */
function voucher_catalog_log(string $catalog, string $key, string $action, ?string $oldStatus = null, ?string $newStatus = null, ?string $note = null): void
{
    $sql = 'INSERT INTO voucher_catalog_log (catalog, item_key, action, old_status, new_status, admin_id, note) VALUES (?, ?, ?, ?, ?, ?, ?)';
    db()->prepare($sql)->execute([$catalog, $key, $action, $oldStatus, $newStatus, voucher_current_admin_id(), $note]);
}

/**
 * Danh sách loại voucher: dòng của bảng voucher_type + logic trong code, khóa theo type_key, theo thứ tự hiển thị.
 *   label_vi, label_en, label_zh, group_key, description  (từ DB)
 *   label, group_label                                    (tính sẵn theo ngôn ngữ hiện tại, thiếu bản dịch thì dùng tiếng Việt)
 *   ready, rewards, config                                (từ voucher_type_logic; loại không có logic: ready = false)
 *   used_count                                            số mã đang dùng loại này
 * Chưa có bảng thì dùng danh sách dự phòng trong code.
 */
function voucher_types(): array
{
    $cache = &$GLOBALS['__voucher_types_cache'];
    $logic = voucher_type_logic();
    if ($cache === null) {
        $cache = [];
        if (voucher_type_table_ready()) {
            // Chưa có cột status (DB cũ chưa nâng cấp) thì coi mọi loại là active để trang vẫn chạy như cũ.
            $statusSql = voucher_catalog_ready()
                ? 'd.status, d.admin_id, d.updated_at, (SELECT a.username FROM admins a WHERE a.id = d.admin_id) AS admin_name'
                : "'active' AS status, NULL AS admin_id, NULL AS updated_at, NULL AS admin_name";
            $sql = 'SELECT d.type_key, d.label_vi, d.label_en, d.label_zh, d.group_key, d.description, ' . $statusSql . ',
                           (SELECT COUNT(*) FROM vouchers v WHERE v.type = d.type_key) AS used_count
                    FROM voucher_type d
                    WHERE d.type_key <> \'game_coupon\'
                    ORDER BY d.group_key, d.type_key';
            foreach (db()->query($sql)->fetchAll() as $row) {
                $cache[$row['type_key']] = voucher_type_localize($row);
            }
        } else {
            $fallback = ['percent' => 'Giảm theo %', 'fixed' => 'Giảm số tiền cố định'];
            foreach ($fallback as $key => $label) {
                $cache[$key] = voucher_type_localize(['type_key' => $key, 'label_vi' => $label, 'label_en' => '', 'label_zh' => '', 'group_key' => 'discount', 'description' => '', 'used_count' => 0]);
            }
        }
    }
    $types = [];
    foreach ($cache as $key => $row) {
        $hasLogic = !empty($logic[$key]['ready']);
        $types[$key] = $row + [
            'has_logic' => $hasLogic,
            // Chỉ dùng được khi code đã có logic VÀ IT đã bật (status active).
            'ready' => $hasLogic && ($row['status'] ?? 'active') === 'active',
            'rewards' => !empty($logic[$key]['rewards']),
            'config' => $logic[$key]['config'] ?? [],
        ];
    }
    return $types;
}

/** Các nhóm loại voucher (khớp ENUM group_key của voucher_type) và chữ hiển thị theo ngôn ngữ. */
function voucher_type_groups(): array
{
    return [
        'discount' => ['vi' => 'Giảm tiền', 'en' => 'Discounts', 'zh' => '折扣'],
        'gift' => ['vi' => 'Tặng món', 'en' => 'Gifts', 'zh' => '贈品'],
        'shipping' => ['vi' => 'Giao hàng', 'en' => 'Delivery', 'zh' => '配送'],
    ];
}

/** Tên nhóm theo ngôn ngữ hiện tại. */
function voucher_type_group_label(string $groupKey): string
{
    $lang = function_exists('current_lang') ? current_lang() : 'vi';
    $names = voucher_type_groups()[$groupKey] ?? null;
    return $names === null ? $groupKey : ($names[$lang] ?? $names['vi']);
}

/** Thêm 'label' (theo ngôn ngữ hiện tại, thiếu thì tiếng Việt) và 'group_label' vào một dòng voucher_type. */
function voucher_type_localize(array $row): array
{
    $lang = function_exists('current_lang') ? current_lang() : 'vi';
    $label = trim((string)($row['label_' . $lang] ?? ''));
    $row['label'] = $label !== '' ? $label : (string)$row['label_vi'];
    $row['group_label'] = voucher_type_group_label((string)$row['group_key']);
    return $row;
}
/** Xóa bộ nhớ đệm của voucher_types() (sau khi admin sửa bảng loại). */
function voucher_types_reset(): void
{
    unset($GLOBALS['__voucher_types_cache']);
}

/**
 * Các loại phần thưởng của voucher gift và buy_x_get_y (bảng voucher_rewards).
 *   label  tên hiển thị
 *   ready  true khi đã có logic trao thưởng ở checkout
 * Cấu hình thêm của từng loại nằm ở cột config, xem voucher_admin_reward_config().
 */
function voucher_reward_kinds(): array
{
    return [
        'gift_drink' => ['label' => 'Tặng nước', 'ready' => true],
        'cheapest_free' => ['label' => 'Miễn phí ly giá thấp nhất trong giỏ', 'ready' => true],
        'gift_topping' => ['label' => 'Tặng topping', 'ready' => true],
        'game_chance' => ['label' => 'Tặng lượt chơi mini-game', 'ready' => false],
        'pickup_gift' => ['label' => 'Quà nhận tại quán', 'ready' => true],
        'voucher' => ['label' => 'Tặng voucher khác vào ví', 'ready' => true],
    ];
}

/** Loại này đã có logic áp dụng chưa. Chưa thì không cho khách dùng, tránh mã nhập được mà không có tác dụng. */
function voucher_type_ready(string $type): bool
{
    $types = voucher_types();
    return !empty($types[$type]['ready']);
}

/** Các phần thưởng của voucher (bảng voucher_rewards), theo thứ tự. Nhớ tạm trong request. */
function voucher_rewards_of(int $voucherId): array
{
    static $cache = [];
    if (!isset($cache[$voucherId])) {
        $st = db()->prepare('SELECT id, kind, qty, config FROM voucher_rewards WHERE voucher_id = ? ORDER BY id');
        $st->execute([$voucherId]);
        $cache[$voucherId] = $st->fetchAll();
    }
    return $cache[$voucherId];
}

/**
 * Mã này dùng được ở giỏ hàng chưa: loại đã có logic, và với loại có phần thưởng (Mua X tặng Y, Tặng quà)
 * thì mọi phần thưởng của mã đều đã có logic trao (voucher_reward_kinds ready). Thiếu một cái là không cho dùng,
 * tránh khách áp mã mà chỉ nhận được một phần quà.
 */
function voucher_supported(array $voucher): bool
{
    $type = (string)$voucher['type'];
    if (!voucher_type_ready($type)) {
        return false;
    }
    if (empty(voucher_types()[$type]['rewards'])) {
        return true;
    }
    $rewards = voucher_rewards_of((int)$voucher['id']);
    if ($rewards === []) {
        return false;
    }
    foreach ($rewards as $reward) {
        if (!voucher_reward_ready($reward)) {
            return false;
        }
    }
    return true;
}

/** Phần thưởng này đã có logic trao chưa (và cấu hình đủ để trao). Chi tiết cách trao: lib/voucher_rewards.php. */
function voucher_reward_ready(array $reward): bool
{
    $kinds = voucher_reward_kinds();
    if (empty($kinds[$reward['kind']]['ready'])) {
        return false;
    }
    $config = json_decode((string)($reward['config'] ?? ''), true) ?: [];
    $mode = ($config['mode'] ?? 'fixed') === 'choose' ? 'choose' : 'fixed';
    switch ($reward['kind']) {
        case 'gift_drink':
        case 'gift_topping':
            $ids = (array)($config[$reward['kind'] === 'gift_drink' ? 'product_ids' : 'topping_ids'] ?? []);
            // Cách "Khách chọn" cần ít nhất qty món để khách chọn.
            return $ids !== [] && ($mode === 'fixed' || count($ids) >= (int)$reward['qty']);
        case 'pickup_gift':
            return trim((string)($config['title'] ?? '')) !== '';
        case 'voucher':
            return (int)($config['voucher_id'] ?? 0) > 0 && voucher_find_by_id((int)$config['voucher_id']) !== null;
    }
    return true;
}

/** Giỏ hàng dùng để tính mã: giỏ truyền vào, không có thì lấy giỏ cá nhân trong session. */
function voucher_cart(?array $cart): array
{
    return $cart ?? (is_array($_SESSION['cart'] ?? null) ? $_SESSION['cart'] : []);
}

/**
 * Mua X tặng Y, phần thưởng "Miễn phí ly giá thấp nhất" (cách đếm giống ưu đãi Mua 4 tặng 1 của quán):
 *   cứ mỗi X ly trả tiền thì Y ly rẻ nhất tiếp theo được miễn phí → một nhóm đủ = X + Y ly.
 *   Vd Mua 4 tặng 1: 5 ly trả 4, 10 ly trả 8. Chỉ tính ly nước (không tính topping lẻ, ly trong combo), miễn giá ly gốc (base_price).
 * X = vouchers.buy_qty, Y = tổng qty các phần thưởng cheapest_free.
 * Trả ['eligible'=>số ly tính, 'buy'=>X, 'free_per'=>Y, 'times'=>số lần được thưởng, 'free'=>số ly được miễn, 'discount'=>tiền giảm,
 *      'lines'=>[khóa dòng => tiền giảm], 'need'=>số ly cần mua thêm để được lần thưởng đầu tiên (0 nếu đã đủ)].
 */
function voucher_buy_x_breakdown(array $voucher, array $cart): array
{
    $buy = max(1, (int)($voucher['buy_qty'] ?? 0));
    $freePer = 0;
    foreach (voucher_rewards_of((int)$voucher['id']) as $reward) {
        if ($reward['kind'] === 'cheapest_free') {
            $freePer += max(0, (int)$reward['qty']);
        }
    }
    $units = [];
    foreach ($cart as $key => $row) {
        if (empty($row['product_id']) || !empty($row['standalone_topping_id']) || !empty($row['combo_drink'])) {
            continue;
        }
        $qty = max(0, (int)($row['qty'] ?? 0));
        $base = max(0, (float)($row['base_price'] ?? 0));
        for ($i = 0; $i < $qty; $i++) {
            $units[] = ['key' => (string)$key, 'base' => $base];
        }
    }
    $eligible = count($units);
    $result = ['eligible' => $eligible, 'buy' => $buy, 'free_per' => $freePer, 'times' => 0, 'free' => 0, 'discount' => 0, 'lines' => [], 'need' => 0];
    // Ly được miễn nằm trong giỏ nên mỗi nhóm cần X + Y ly; quà tặng thêm (Tặng nước) không nằm trong giỏ nên chỉ cần X ly.
    $group = $buy + $freePer;
    $times = intdiv($eligible, $group);
    $result['times'] = $times;
    if ($times <= 0) {
        $result['need'] = $group - $eligible;
        return $result;
    }
    if ($freePer <= 0) {
        return $result;
    }
    usort($units, fn($a, $b) => $a['base'] <=> $b['base']);
    $free = $times * $freePer;
    $result['free'] = $free;
    for ($i = 0; $i < $free; $i++) {
        $unit = $units[$i];
        $amount = (int)round($unit['base']);
        $result['discount'] += $amount;
        $result['lines'][$unit['key']] = ($result['lines'][$unit['key']] ?? 0) + $amount;
    }
    return $result;
}

/** Tìm voucher theo mã. $lock = true thì khóa dòng (FOR UPDATE), chỉ dùng trong transaction. */
function voucher_find(string $code, bool $lock = false): ?array
{
    $sql = 'SELECT *, (start_at <= NOW()) AS is_started, (end_at IS NULL OR end_at > NOW()) AS is_live FROM vouchers WHERE code = ?';
    if ($lock) {
        $sql .= ' FOR UPDATE';
    }
    $st = db()->prepare($sql);
    $st->execute([$code]);
    $row = $st->fetch();
    return $row ?: null;
}

/** Số tiền giảm của một voucher trên $subtotal ($cart: giỏ để tính Mua X tặng Y). Không bao giờ vượt quá $subtotal. */
function voucher_calc_discount(array $voucher, int $subtotal, ?array $cart = null): int
{
    $subtotal = max(0, $subtotal);
    if ($voucher['type'] === 'percent') {
        $discount = intdiv($subtotal * (int)$voucher['value'], 100);
        if ($voucher['max_discount'] !== null) {
            $discount = min($discount, (int)$voucher['max_discount']);
        }
    } elseif ($voucher['type'] === 'fixed') {
        $discount = (int)$voucher['value'];
    } elseif ($voucher['type'] === 'buy_x_get_y') {
        $discount = voucher_buy_x_breakdown($voucher, voucher_cart($cart))['discount'];
    } else {
        // Các loại còn lại chưa có logic áp dụng (xem voucher_types, ready = false).
        return 0;
    }
    return min($discount, $subtotal);
}

/**
 * Bản chụp voucher lúc dùng, lưu vào voucher_uses.voucher_snapshot để dòng lịch sử tự đủ nghĩa
 * (mã bị đổi hoặc xóa về sau không làm đổi cách hiểu đơn cũ). Trường "v" là phiên bản cấu trúc;
 * thêm trường mới thì tăng "v" và khi đọc luôn dùng giá trị mặc định cho trường thiếu.
 */
function voucher_snapshot_data(array $voucher): array
{
    $rewards = [];
    foreach (voucher_rewards_of((int)$voucher['id']) as $reward) {
        $config = $reward['config'] === null ? null : json_decode((string)$reward['config'], true);
        $rewards[] = ['kind' => (string)$reward['kind'], 'qty' => (int)$reward['qty'], 'config' => $config];
    }
    return [
        'v' => 1,
        'code' => (string)$voucher['code'],
        'type' => (string)$voucher['type'],
        'value' => (int)$voucher['value'],
        'max_discount' => $voucher['max_discount'] === null ? null : (int)$voucher['max_discount'],
        'buy_qty' => $voucher['buy_qty'] === null ? null : (int)$voucher['buy_qty'],
        'min_order' => (int)$voucher['min_order'],
        'rewards' => $rewards,
    ];
}

function voucher_snapshot_json(array $voucher): string
{
    return json_encode(voucher_snapshot_data($voucher), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
}

/** Số lượt đang giữ hoặc đã dùng của khách với voucher, không tính đơn $exceptOrderId. */
function voucher_member_use_count(int $voucherId, int $memberId, int $exceptOrderId = 0): int
{
    $sql = "SELECT COUNT(*) FROM voucher_uses WHERE voucher_id = ? AND member_id = ? AND order_id <> ? AND status = 'redeemed'";
    $st = db()->prepare($sql);
    $st->execute([$voucherId, $memberId, $exceptOrderId]);
    return (int)$st->fetchColumn();
}

/** Khách có voucher này trong ví còn dùng được không (audience = assigned). */
function voucher_member_has_assignment(int $voucherId, int $memberId): bool
{
    $sql = "SELECT COUNT(*) FROM voucher_assignments WHERE voucher_id = ? AND member_id = ? AND status = 'granted'";
    $st = db()->prepare($sql);
    $st->execute([$voucherId, $memberId]);
    return (int)$st->fetchColumn() > 0;
}

/**
 * Kiểm tra tất cả điều kiện, không ghi DB.
 * $subtotal: tạm tính gốc, voucher tính tiền giảm trên số này.
 * $promoDiscount: tiền ưu đãi khác của đơn (Mua 4 tặng 1...). Đơn tối thiểu xét trên $subtotal - $promoDiscount,
 * và tiền giảm của voucher không vượt phần còn lại đó (tổng giảm không quá tạm tính).
 * $cart: giỏ để tính Mua X tặng Y (null = giỏ cá nhân trong session).
 * Trả ['ok'=>bool, 'error'=>string, 'voucher'=>?array, 'discount'=>int, 'gifts'=>quà tặng thêm (voucher_gift_lines), 'need_qty'=>int (Mua X tặng Y: số ly cần mua thêm)].
 */
function voucher_check(?array $voucher, int $memberId, int $subtotal, int $exceptOrderId = 0, int $promoDiscount = 0, ?array $cart = null): array
{
    $payable = max(0, $subtotal - max(0, $promoDiscount));
    $fail = fn(string $error, int $need = 0) => ['ok' => false, 'error' => $error, 'voucher' => $voucher, 'discount' => 0, 'gifts' => [], 'pending' => [], 'extras' => [], 'need_qty' => $need];
    if (!voucher_enabled() || !voucher_tables_ready()) {
        return $fail('voucher_disabled');
    }
    if (!$voucher) {
        return $fail('voucher_invalid');
    }
    // audience = all: ai cũng dùng, không cần đăng nhập. login / assigned: phải đăng nhập.
    $audience = (string)$voucher['audience'];
    if ($audience !== 'all' && $memberId <= 0) {
        return $fail('voucher_login_required');
    }
    if ($voucher['status'] !== 'running') {
        return $fail('voucher_invalid');
    }
    if (!voucher_supported($voucher)) {
        return $fail('voucher_type_unsupported');
    }
    if (!(int)$voucher['is_started']) {
        return $fail('voucher_not_started');
    }
    if (!(int)$voucher['is_live']) {
        return $fail('voucher_expired');
    }
    if ($payable < (int)$voucher['min_order']) {
        return $fail('voucher_min_order');
    }
    if ($voucher['total_quota'] !== null && (int)$voucher['used_count'] >= (int)$voucher['total_quota']) {
        return $fail('voucher_exhausted');
    }
    if ($audience === 'assigned' && !voucher_member_has_assignment((int)$voucher['id'], $memberId)) {
        return $fail('voucher_not_assigned');
    }
    // audience = all không đếm lượt mỗi khách, chỉ bị chặn bởi total_quota.
    if ($audience !== 'all' && voucher_member_use_count((int)$voucher['id'], $memberId, $exceptOrderId) >= (int)$voucher['per_user_limit']) {
        return $fail('voucher_user_limit');
    }
    // Mua X tặng Y: chưa đủ số ly thì báo cần mua thêm bao nhiêu ly.
    if ($voucher['type'] === 'buy_x_get_y') {
        $breakdown = voucher_buy_x_breakdown($voucher, voucher_cart($cart));
        if ($breakdown['times'] <= 0) {
            return $fail('voucher_buy_more', $breakdown['need']);
        }
    }
    $discount = min(voucher_calc_discount($voucher, $subtotal, $cart), $payable);
    // Quà của mã (lib/voucher_rewards.php): món tặng thêm vào đơn, món khách còn phải chọn, voucher / quà nhận tại quán.
    $gifts = voucher_gift_lines($voucher, $cart);
    $pending = voucher_gift_pending($voucher, $cart);
    $extras = voucher_extra_rewards($voucher);
    // Tặng voucher khác vào ví: khách phải đăng nhập mới nhận được.
    foreach ($extras as $extra) {
        if ($extra['kind'] === 'voucher' && $memberId <= 0) {
            return $fail('voucher_login_required');
        }
    }
    // Mã chỉ tặng quà có tiền giảm = 0 nhưng vẫn dùng được.
    if ($discount <= 0 && $gifts === [] && $pending === [] && $extras === []) {
        // Món quà đã ngừng bán: báo riêng để khách / admin biết nguyên nhân.
        $hasGiftReward = array_filter(voucher_rewards_of((int)$voucher['id']), fn($reward) => in_array($reward['kind'], ['gift_drink', 'gift_topping'], true)) !== [];
        return $fail($hasGiftReward ? 'voucher_gift_unavailable' : 'voucher_invalid');
    }
    return ['ok' => true, 'error' => '', 'voucher' => $voucher, 'discount' => $discount, 'gifts' => $gifts, 'pending' => $pending, 'extras' => $extras, 'need_qty' => 0];
}

/** Kiểm tra mã khách nhập và tính tiền giảm. Dùng ở giỏ hàng / checkout, không ghi DB. */
function voucher_validate(string $code, int $memberId, int $subtotal, int $promoDiscount = 0, ?array $cart = null): array
{
    if (!voucher_enabled() || !voucher_tables_ready()) {
        return ['ok' => false, 'error' => 'voucher_disabled', 'voucher' => null, 'discount' => 0, 'need_qty' => 0];
    }
    $code = voucher_normalize_code($code);
    $voucher = $code !== '' ? voucher_find($code) : null;
    return voucher_check($voucher, $memberId, $subtotal, 0, $promoDiscount, $cart);
}

/**
 * Ghi dùng voucher cho đơn: trừ lượt, lưu voucher_uses (status = redeemed) và đánh dấu mã trong ví khách là đã dùng.
 * Gọi khi đã có order_id, trong transaction tạo đơn nên lỗi ở bất kỳ bước nào thì cả đơn rollback, lượt tự trả lại.
 * Gọi lại với cùng đơn + mã là an toàn (không trừ lượt hai lần).
 * $cart: giỏ để tính Mua X tặng Y (null = giỏ cá nhân trong session).
 * $cap: tiền giảm tối đa của mã này (đơn nhiều mã: phần còn lại sau các mã trước). null = không chặn thêm.
 * Trả ['voucher_id'=>int, 'code'=>string, 'discount'=>int].
 */
function voucher_redeem(string $code, int $memberId, int $orderId, int $subtotal, int $promoDiscount = 0, ?int $cap = null, ?array $cart = null): array
{
    return voucher_in_transaction(function () use ($code, $memberId, $orderId, $subtotal, $promoDiscount, $cap, $cart) {
        $pdo = db();
        $voucher = voucher_find(voucher_normalize_code($code), true);
        if (!$voucher) {
            throw new RuntimeException('voucher_invalid');
        }

        $st = $pdo->prepare('SELECT * FROM voucher_uses WHERE voucher_id = ? AND order_id = ? FOR UPDATE');
        $st->execute([(int)$voucher['id'], $orderId]);
        $existing = $st->fetch() ?: null;

        // Retry của cùng đơn: đã ghi dùng thì trả kết quả cũ, không trừ lượt lần nữa.
        if ($existing && $existing['status'] === 'redeemed') {
            return ['voucher_id' => (int)$voucher['id'], 'code' => $voucher['code'], 'discount' => (int)$existing['discount_amount']];
        }

        $check = voucher_check($voucher, $memberId, $subtotal, $orderId, $promoDiscount, $cart);
        if (!$check['ok']) {
            throw new RuntimeException($check['error']);
        }
        $discount = $check['discount'];
        if ($cap !== null) {
            $discount = min($discount, $cap);
        }
        // Mã chỉ tặng quà có tiền giảm = 0 nhưng vẫn dùng được.
        if ($discount <= 0 && $check['gifts'] === [] && $check['extras'] === []) {
            throw new RuntimeException('voucher_no_room');
        }

        // Trừ lượt nguyên tử: chỉ thành công khi còn lượt.
        $st = $pdo->prepare('UPDATE vouchers SET used_count = used_count + 1 WHERE id = ? AND (total_quota IS NULL OR used_count < total_quota)');
        $st->execute([(int)$voucher['id']]);
        if ($st->rowCount() !== 1) {
            throw new RuntimeException('voucher_exhausted');
        }

        // Khách vãng lai (chỉ audience = all mới qua được voucher_check) lưu member_id = NULL.
        $memberId = $memberId > 0 ? $memberId : null;
        if ($existing) {
            // Dòng refunded là dữ liệu cũ (trước khi bỏ hoàn mã): dùng lại dòng đó để không vi phạm uq_voucher_order.
            $sql = "UPDATE voucher_uses SET member_id = ?, order_amount = ?, discount_amount = ?, status = 'redeemed', used_at = NOW(), voucher_code = ?, voucher_snapshot = ? WHERE id = ?";
            $pdo->prepare($sql)->execute([$memberId, $subtotal, $discount, $voucher['code'], voucher_snapshot_json($voucher), (int)$existing['id']]);
        } else {
            $sql = "INSERT INTO voucher_uses (voucher_id, voucher_code, member_id, order_id, order_amount, discount_amount, status, used_at, voucher_snapshot) VALUES (?, ?, ?, ?, ?, ?, 'redeemed', NOW(), ?)";
            $pdo->prepare($sql)->execute([(int)$voucher['id'], $voucher['code'], $memberId, $orderId, $subtotal, $discount, voucher_snapshot_json($voucher)]);
        }
        // Cập nhật ví cùng transaction để hai bảng không lệch nhau.
        if ($memberId !== null) {
            $pdo->prepare("UPDATE voucher_assignments SET status = 'used', used_at = NOW() WHERE voucher_id = ? AND member_id = ? AND status = 'granted'")->execute([(int)$voucher['id'], $memberId]);
        }

        return ['voucher_id' => (int)$voucher['id'], 'code' => $voucher['code'], 'discount' => $discount];
    });
}

/** Tặng voucher vào ví khách. Trả true nếu tặng mới, false nếu khách đã có (chống tặng trùng). */
function voucher_assign(int $voucherId, int $memberId, string $source = 'manual'): bool
{
    if (!in_array($source, ['first_login', 'campaign', 'manual', 'rule'], true)) {
        throw new RuntimeException('voucher_invalid');
    }
    $st = db()->prepare('INSERT IGNORE INTO voucher_assignments (voucher_id, member_id, source) VALUES (?, ?, ?)');
    $st->execute([$voucherId, $memberId, $source]);
    return $st->rowCount() === 1;
}

/** Ví voucher của khách: các voucher được tặng còn dùng được và voucher đang chạy. */
function voucher_wallet(int $memberId): array
{
    if ($memberId <= 0 || !voucher_tables_ready()) {
        return [];
    }
    $sql = "SELECT v.id, v.code, v.type, v.value, v.max_discount, v.min_order, v.end_at
            FROM voucher_assignments a
            JOIN vouchers v ON v.id = a.voucher_id
            WHERE a.member_id = ?
              AND a.status = 'granted'
              AND v.status = 'running'
              AND v.start_at <= NOW()
              AND (v.end_at IS NULL OR v.end_at > NOW())
            ORDER BY v.end_at IS NULL, v.end_at ASC";
    $st = db()->prepare($sql);
    $st->execute([$memberId]);
    return $st->fetchAll();
}

/* ------------------------------------------------------------------
 * VOUCHER-TEMP: phần nối với giỏ hàng / checkout. Voucher tách riêng, dùng cùng lúc với ưu đãi (promotion_mode).
 * ------------------------------------------------------------------ */

/** Thông báo lỗi cho khách (tiếng Việt). */
function voucher_error_text(string $code): string
{
    $texts = [
        'voucher_disabled' => 'Hiện chưa áp dụng mã giảm giá.',
        'voucher_invalid' => 'Mã giảm giá không hợp lệ.',
        'voucher_login_required' => 'Vui lòng đăng nhập thành viên để dùng mã giảm giá.',
        'voucher_type_unsupported' => 'Loại mã này chưa được hỗ trợ khi thanh toán.',
        'voucher_not_started' => 'Mã chưa đến thời gian sử dụng.',
        'voucher_expired' => 'Mã đã hết hạn.',
        'voucher_min_order' => 'Đơn hàng chưa đạt giá trị tối thiểu để dùng mã này.',
        'voucher_exhausted' => 'Mã đã hết lượt sử dụng.',
        'voucher_not_assigned' => 'Mã này chỉ dành cho khách được tặng.',
        'voucher_user_limit' => 'Bạn đã dùng hết số lượt của mã này.',
        'voucher_already_applied' => 'Mã này đang được dùng.',
        'voucher_stack_blocked' => 'Mã đang dùng không áp dụng chung với mã khác.',
        'voucher_not_stackable' => 'Mã này không áp dụng chung với mã khác.',
        'voucher_stack_limit' => 'Mỗi đơn dùng tối đa ' . voucher_max_per_order() . ' mã.',
        'voucher_no_room' => 'Đơn đã được giảm hết, không cần thêm mã này.',
        'voucher_buy_more' => 'Giỏ hàng chưa đủ số ly để nhận ưu đãi của mã này.',
        'voucher_gift_unavailable' => 'Món quà của mã này hiện đã ngừng bán nên chưa dùng được.',
        'voucher_gift_pick' => 'Hãy chọn quà tặng của mã giảm giá trước khi đặt hàng.',
    ];
    return $texts[$code] ?? 'Không áp dụng được mã giảm giá.';
}

/**
 * Luật dùng nhiều mã. $applied: các mã đã áp trước đó (mỗi phần tử có 'code', 'stackable').
 * Trả '' nếu thêm được $voucher, ngược lại mã lỗi:
 *   voucher_already_applied  mã đã có trong danh sách
 *   voucher_stack_blocked    trong danh sách có mã không song song → khóa mọi mã khác
 *   voucher_not_stackable    $voucher không song song mà đã có mã khác
 *   voucher_stack_limit      đã đủ voucher_max_per_order() mã
 */
function voucher_stack_error(array $voucher, array $applied): string
{
    $code = (string)$voucher['code'];
    foreach ($applied as $other) {
        if ((string)$other['code'] === $code) {
            return 'voucher_already_applied';
        }
    }
    if ($applied === []) {
        return '';
    }
    foreach ($applied as $other) {
        if (!(int)$other['stackable']) {
            return 'voucher_stack_blocked';
        }
    }
    if (!(int)($voucher['stackable'] ?? 1)) {
        return 'voucher_not_stackable';
    }
    if (count($applied) >= voucher_max_per_order()) {
        return 'voucher_stack_limit';
    }
    return '';
}

/** Các mã khách đang áp ở giỏ cá nhân, theo thứ tự áp (session riêng, tách khỏi promotion_mode / coupon_code của ưu đãi). */
function voucher_session_codes(): array
{
    $raw = $_SESSION['voucher_codes'] ?? [];
    // Phiên cũ lưu một mã ở voucher_code.
    if (!$raw && isset($_SESSION['voucher_code'])) {
        $raw = [$_SESSION['voucher_code']];
    }
    if (!is_array($raw)) {
        return [];
    }
    $codes = [];
    foreach ($raw as $code) {
        $code = voucher_normalize_code($code);
        if ($code !== '' && !in_array($code, $codes, true)) {
            $codes[] = $code;
        }
    }
    // Admin giảm số mã tối đa: các mã vượt số mới không được tính nữa.
    return array_slice($codes, 0, voucher_max_per_order());
}

/** Ghi danh sách mã đang áp. */
function voucher_session_set_codes(array $codes): void
{
    unset($_SESSION['voucher_code']);
    $codes = array_values($codes);
    if ($codes === []) {
        unset($_SESSION['voucher_codes']);
        return;
    }
    $_SESSION['voucher_codes'] = $codes;
}

/** Bỏ hết mã voucher khỏi giỏ (đặt đơn xong, khách bấm Bỏ mã). */
function voucher_clear_session(): void
{
    unset($_SESSION['voucher_code'], $_SESSION['voucher_codes']);
    voucher_picks_clear();
}

/**
 * Chia $discount vào line_discounts theo tỉ lệ phần còn lại của từng dòng (sau các khoản giảm trước),
 * để order_items lưu đúng discount_amount. Không dòng nào giảm quá tiền dòng. Trả số tiền đã chia được.
 * $preferred [khóa dòng => tiền]: chia trước vào đúng các dòng này (vd Mua X tặng Y: các ly được miễn phí),
 * phần còn lại (nếu dòng đó không đủ tiền) mới chia theo tỉ lệ cho các dòng khác.
 */
function voucher_spread_discount(array $cart, array &$summary, int $discount, array $preferred = []): int
{
    $given = 0;
    foreach ($preferred as $key => $want) {
        $key = (string)$key;
        if (!isset($cart[$key]) || $given >= $discount) {
            continue;
        }
        $room = (float)($cart[$key]['unit_price'] ?? 0) * (int)($cart[$key]['qty'] ?? 0) - (float)($summary['line_discounts'][$key] ?? 0);
        $share = min((int)$want, $discount - $given, (int)floor(max(0, $room)));
        if ($share > 0) {
            $summary['line_discounts'][$key] = ($summary['line_discounts'][$key] ?? 0) + $share;
            $given += $share;
        }
    }
    $discount -= $given;
    if ($discount <= 0) {
        return $given;
    }

    $lines = [];
    $base = 0.0;
    foreach ($cart as $key => $row) {
        $amount = (float)($row['unit_price'] ?? 0) * (int)($row['qty'] ?? 0);
        $amount -= (float)($summary['line_discounts'][(string)$key] ?? 0);
        if ($amount > 0) {
            $lines[$key] = $amount;
            $base += $amount;
        }
    }
    if ($base <= 0) {
        return $given;
    }
    $left = $discount;
    $lastKey = array_key_last($lines);
    foreach ($lines as $key => $amount) {
        $share = $key === $lastKey ? $left : (int)floor($discount * $amount / $base);
        $share = min($left, $share, (int)floor($amount));
        if ($share > 0) {
            $summary['line_discounts'][(string)$key] = ($summary['line_discounts'][(string)$key] ?? 0) + $share;
            $left -= $share;
        }
    }
    return $given + $discount - $left;
}

/**
 * Cộng tiền giảm của các voucher vào kết quả cart_coupon_summary() (giỏ cá nhân).
 *   promo_discount  tiền giảm của ưu đãi (Mua 4 tặng 1...) trước khi cộng voucher
 *   vouchers        các mã đang áp theo thứ tự: ['code','ok','error','discount','stackable']
 *   discount / line_discounts  tổng của tất cả, các chỗ cũ (tổng tiền, order_items) dùng thẳng
 * Mỗi mã tính trên tạm tính gốc, đơn tối thiểu xét sau ưu đãi; tổng giảm không vượt tạm tính.
 */
function voucher_apply_to_summary(array $cart, array $summary): array
{
    $summary['promo_discount'] = (float)$summary['discount'];
    $summary['vouchers'] = [];
    $summary['voucher_gifts'] = []; // quà tặng thêm vào đơn (nước / topping), khóa theo món ('d14' = nước id 14, 't3' = topping id 3)
    $summary['voucher_extras'] = []; // dòng thông tin: voucher tặng thêm, quà nhận tại quán
    $codes = voucher_session_codes();
    if ($codes === []) {
        return $summary;
    }

    $member = function_exists('hym_current_member') ? hym_current_member() : null;
    $memberId = $member ? (int)$member['id'] : 0;
    $subtotal = (int)round(cart_subtotal($cart));
    $promo = (int)round($summary['promo_discount']);
    $room = max(0, $subtotal - $promo);
    $applied = [];
    $total = 0;
    foreach ($codes as $code) {
        $check = voucher_validate($code, $memberId, $subtotal, $promo, $cart);
        $entry = [
            'code' => $code,
            'ok' => $check['ok'],
            'error' => $check['error'],
            'discount' => 0,
            'stackable' => (int)($check['voucher']['stackable'] ?? 1),
        ];
        if ($entry['ok']) {
            $stackError = voucher_stack_error($check['voucher'], $applied);
            if ($stackError !== '') {
                $entry['ok'] = false;
                $entry['error'] = $stackError;
            }
        }
        if ($entry['ok']) {
            // Mua X tặng Y: tiền giảm ghi vào đúng các ly được miễn phí.
            $preferred = $check['voucher']['type'] === 'buy_x_get_y' ? voucher_buy_x_breakdown($check['voucher'], $cart)['lines'] : [];
            $amount = voucher_spread_discount($cart, $summary, max(0, min((int)$check['discount'], $room - $total)), $preferred);
            $gifts = $check['gifts'];
            $pending = $check['pending'];
            $extras = $check['extras'];
            if ($amount <= 0 && $gifts === [] && $pending === [] && $extras === []) {
                $entry['ok'] = false;
                $entry['error'] = 'voucher_no_room';
            } else {
                $entry['discount'] = $amount;
                $entry['gifts'] = $gifts;
                // Quà khách còn phải chọn (mode = choose): chặn đặt đơn cho tới khi chọn xong (voucher_summary_error).
                $entry['pending'] = $pending;
                $applied[] = $entry;
                $total += $amount;
                // Quà tặng thêm vào đơn: cộng dồn theo món (hai mã cùng tặng một món thì gộp số lượng).
                foreach ($gifts as $gift) {
                    $giftKey = $gift['key'];
                    if (isset($summary['voucher_gifts'][$giftKey])) {
                        $summary['voucher_gifts'][$giftKey]['qty'] += $gift['qty'];
                    } else {
                        $summary['voucher_gifts'][$giftKey] = $gift;
                    }
                }
                // Voucher tặng thêm / quà nhận tại quán: chỉ để hiện dòng thông tin ở giỏ hàng.
                foreach ($extras as $extra) {
                    $summary['voucher_extras'][] = ['kind' => $extra['kind'], 'text' => $extra['text']];
                }
            }
        }
        $summary['vouchers'][] = $entry;
    }
    $summary['discount'] = $summary['promo_discount'] + $total;
    return $summary;
}

/** Mã đầu tiên đang áp mà không dùng được nữa (hết lượt, hết hạn, chưa đủ đơn tối thiểu, không dùng chung...). */
function voucher_summary_error(array $summary): string
{
    foreach ($summary['vouchers'] ?? [] as $entry) {
        if (empty($entry['ok'])) {
            return (string)$entry['error'];
        }
    }
    // Mã có quà "Khách chọn" mà khách chưa chọn xong.
    foreach ($summary['vouchers'] ?? [] as $entry) {
        if (!empty($entry['pending'])) {
            return 'voucher_gift_pick';
        }
    }
    return '';
}

/** Có mã đang áp mà không dùng được: chặn đặt đơn để khách xem lại. */
function voucher_summary_blocked(array $summary): bool
{
    return voucher_summary_error($summary) !== '';
}

/** Các dòng mã giảm giá ở phần tổng tiền (giỏ hàng, checkout): nhãn + mã dạng chip bên trái, số tiền hoặc huy hiệu bên phải. */
function voucher_summary_lines(array $summary): string
{
    $rows = '';
    $line = function (string $label, string $value, string $kind) {
        return '<div class="vs-line"><span class="vs-label">' . $label . '</span><strong class="vs-val ' . $kind . '">' . $value . '</strong></div>';
    };
    foreach ($summary['vouchers'] ?? [] as $entry) {
        if (empty($entry['ok'])) {
            continue;
        }
        $label = 'Mã giảm giá <em class="vs-chip">' . e($entry['code']) . '</em>';
        // Mã chỉ tặng quà: không có số tiền trừ (quà hiện ở dòng riêng bên dưới).
        if ((int)$entry['discount'] > 0) {
            $rows .= $line($label, '-' . e(currency()) . money($entry['discount']), 'is-minus');
        } else {
            $rows .= $line($label, 'Tặng quà', 'is-badge');
        }
    }
    foreach ($summary['voucher_gifts'] ?? [] as $gift) {
        $rows .= $line('🎁 ' . e($gift['name']) . ' <em class="vs-qty">× ' . (int)$gift['qty'] . '</em>', 'Miễn phí', 'is-badge');
    }
    foreach ($summary['voucher_extras'] ?? [] as $extra) {
        $icon = $extra['kind'] === 'voucher' ? '🎟️' : '🎁';
        $rows .= $line($icon . ' ' . e($extra['text']), $extra['kind'] === 'voucher' ? 'Sau khi đặt đơn' : 'Miễn phí', 'is-badge');
    }
    if ($rows === '') {
        return '';
    }
    $css = <<<'CSS'
<style>
.cart-summary.detailed > div { display: flex; align-items: center; justify-content: space-between; gap: 16px; width: 100%; box-sizing: border-box; }
.cart-summary.detailed > div > span { flex: 1 1 auto; min-width: 0; text-align: left; }
.cart-summary.detailed > div > strong { flex: none; margin-left: auto; text-align: right; white-space: nowrap; }
.cart-summary .vs-line { display: flex; align-items: center; justify-content: space-between; gap: 12px; }
.cart-summary .vs-label { min-width: 0; font-size: 14px; color: #5b6277; line-height: 1.4; }
.cart-summary .vs-chip { display: inline-block; margin-left: 4px; padding: 2px 8px; border-radius: 999px; background: #fff3e6; color: #c9692a; font-style: normal; font-size: 12px; font-weight: 700; letter-spacing: .3px; }
.cart-summary .vs-qty { font-style: normal; font-weight: 700; color: #1f2430; }
.cart-summary .vs-val { flex: none; font-size: 20px; font-weight: 700; white-space: nowrap; }
.cart-summary .vs-val.is-minus { color: #b42318; }
.cart-summary .vs-val.is-badge { color: #1a7f45; font-size: 20px; }
</style>
CSS;
    return $css . $rows;
}

/** Lấy voucher đang chạy kèm cột is_started / is_live (voucher_check cần). $where là điều kiện thêm. */
function voucher_running_rows(string $join, string $where, array $args): array
{
    $sql = "SELECT v.*, (v.start_at <= NOW()) AS is_started, (v.end_at IS NULL OR v.end_at > NOW()) AS is_live
            FROM vouchers v $join
            WHERE v.status = 'running' AND v.start_at <= NOW() AND (v.end_at IS NULL OR v.end_at > NOW()) AND $where
            ORDER BY v.end_at IS NULL, v.end_at ASC, v.id DESC
            LIMIT 50";
    $st = db()->prepare($sql);
    $st->execute($args);
    // Loại chưa có logic áp dụng thì không đưa cho khách chọn.
    return array_values(array_filter($st->fetchAll(), fn($v) => voucher_supported($v)));
}

/**
 * Danh sách mã cho khách chọn ở giỏ hàng.
 *   wallet  mã được tặng riêng cho khách (voucher_assignments còn hạn)
 *   system  mọi mã chung đang chạy, trừ audience = assigned
 * Mỗi mã kèm 'check' (kết quả voucher_check với giỏ hiện tại) để hiện dùng được / lý do chưa dùng được.
 * $applied: các mã đang áp (summary['vouchers'] đã dùng được), để làm mờ mã không dùng chung được.
 */
function voucher_cart_lists(int $memberId, int $subtotal, int $promoDiscount, array $applied = []): array
{
    if (!voucher_enabled() || !voucher_tables_ready()) {
        return ['wallet' => [], 'system' => []];
    }
    $wallet = [];
    if ($memberId > 0) {
        // Mã "khách được tặng" phát tự động: khách vừa khớp điều kiện thì nhận ngay vào ví trước khi hiện danh sách.
        voucher_grant_auto($memberId);
        $join = 'JOIN voucher_assignments a ON a.voucher_id = v.id';
        $where = "a.member_id = ? AND a.status = 'granted'";
        $wallet = voucher_running_rows($join, $where, [$memberId]);
    }
    $system = voucher_running_rows('', "v.audience IN ('all','login')", []);
    $attach = function (array $rows) use ($memberId, $subtotal, $promoDiscount, $applied) {
        foreach ($rows as &$row) {
            $check = voucher_check($row, $memberId, $subtotal, 0, $promoDiscount);
            $stackError = voucher_stack_error($row, $applied);
            // Mã đang dùng luôn hiện "Đang dùng"; mã khác chỉ báo lỗi song song khi các điều kiện còn lại đã đạt.
            if ($stackError === 'voucher_already_applied' || ($check['ok'] && $stackError !== '')) {
                $check['ok'] = false;
                $check['error'] = $stackError;
            }
            $row['check'] = $check;
        }
        return $rows;
    };
    return ['wallet' => $attach($wallet), 'system' => $attach($system)];
}

/** Mô tả ngắn của mã cho khách: "Giảm 10%, tối đa 20.000₫". */
function voucher_public_label(array $v): string
{
    if ($v['type'] === 'percent') {
        $text = 'Giảm ' . (int)$v['value'] . '%';
        if ($v['max_discount'] !== null) {
            $text .= ', tối đa ' . currency() . money($v['max_discount']);
        }
        return $text;
    }
    if ($v['type'] === 'fixed') {
        return 'Giảm ' . currency() . money($v['value']);
    }
    if ($v['type'] === 'buy_x_get_y') {
        return 'Mua ' . voucher_buy_x_terms($v)[0] . ' tặng ' . voucher_reward_text($v);
    }
    if ($v['type'] === 'gift') {
        return 'Tặng ' . voucher_reward_text($v);
    }
    $types = voucher_types();
    return $types[$v['type']]['label'] ?? $v['type'];
}

/** Mua X tặng Y: [X, Y] (Y = tổng số ly "Miễn phí ly giá thấp nhất" mỗi lần). */
function voucher_buy_x_terms(array $v): array
{
    $breakdown = voucher_buy_x_breakdown($v, []);
    return [$breakdown['buy'], voucher_reward_summary($v)['cups']];
}

/**
 * Tóm tắt quà của mã: ['text' => mô tả, 'cups' => số ly nước tặng, 'others' => còn quà không phải ly nước].
 * Khách chọn quà: "1 trong: A, B". Quà nhận tại quán / voucher tặng thêm tính vào 'others'.
 */
function voucher_reward_summary(array $v): array
{
    $parts = [];
    $cups = 0;
    $others = false;
    $freePer = voucher_buy_x_breakdown($v, [])['free_per'];
    if ($freePer > 0) {
        $parts[] = $freePer . ' ly giá thấp nhất';
        $cups += $freePer;
    }
    foreach (voucher_gift_rewards($v) as $reward) {
        $names = implode(', ', array_column($reward['items'], 'name'));
        $parts[] = $reward['mode'] === 'choose' ? $reward['qty'] . ' trong: ' . $names : $names;
        if ($reward['kind'] === 'gift_drink') {
            $cups += $reward['mode'] === 'choose' ? $reward['qty'] : count($reward['items']);
        } else {
            $others = true;
        }
    }
    foreach (voucher_extra_rewards($v) as $extra) {
        $parts[] = $extra['kind'] === 'voucher' ? 'mã ' . $extra['target']['code'] : $extra['config']['title'];
        $others = true;
    }
    return ['text' => $parts === [] ? 'quà' : implode(' + ', $parts), 'cups' => $cups, 'others' => $others];
}

/** Mô tả quà của mã cho khách: "1 ly giá thấp nhất + Trà Sữa Trân Châu". */
function voucher_reward_text(array $v): string
{
    return voucher_reward_summary($v)['text'];
}

/** Chữ lớn ở cuống thẻ: "20%", "50K" hoặc "Mua 4". */
function voucher_public_stub(array $v): string
{
    if ($v['type'] === 'percent') {
        return (int)$v['value'] . '%';
    }
    if ($v['type'] === 'buy_x_get_y') {
        return 'Mua ' . voucher_buy_x_terms($v)[0];
    }
    if ($v['type'] === 'gift') {
        return 'Quà';
    }
    $value = (int)$v['value'];
    if ($value >= 1000 && $value % 1000 === 0) {
        return ($value / 1000) . 'K';
    }
    return money($value);
}

/** Chữ nhỏ dưới mức giảm ở cuống thẻ: "Giảm giá" hoặc "Tặng 1 ly". */
function voucher_public_stub_caption(array $v): string
{
    if ($v['type'] === 'buy_x_get_y') {
        $summary = voucher_reward_summary($v);
        // Có quà không phải ly nước (topping, quà nhận tại quán, voucher) thì ghi chung là "Tặng quà".
        return $summary['others'] || $summary['cups'] === 0 ? 'Tặng quà' : 'Tặng ' . $summary['cups'] . ' ly';
    }
    if ($v['type'] === 'gift') {
        return 'Tặng kèm';
    }
    return 'Giảm giá';
}

/** Tiêu đề thẻ mã: [nhãn nhỏ góc trái, chữ đứng trước, chữ lớn màu cam]. */
function voucher_public_headline(array $v): array
{
    if ($v['type'] === 'buy_x_get_y') {
        return ['Mua X tặng Y', 'Mua ' . voucher_buy_x_terms($v)[0], preg_replace('/ ly$/u', '', voucher_public_stub_caption($v))];
    }
    if ($v['type'] === 'gift') {
        return ['Tặng quà', 'Tặng', 'Quà kèm đơn'];
    }
    if ($v['type'] === 'percent') {
        return ['Ưu đãi đơn hàng', 'Giảm', (int)$v['value'] . '%'];
    }
    return ['Ưu đãi đơn hàng', 'Giảm', money((int)$v['value']) . currency()];
}
/** Dòng phụ dưới tiêu đề: giảm tối đa + đơn tối thiểu (Mua X tặng Y: cách tặng). */
function voucher_public_subtitle(array $v): string
{
    $parts = [];
    if ($v['type'] === 'buy_x_get_y') {
        $parts[] = 'Mua ' . voucher_buy_x_terms($v)[0] . ' ly tặng ' . voucher_reward_text($v);
    }
    if ($v['type'] === 'gift') {
        $parts[] = 'Tặng ' . voucher_reward_text($v);
    }
    if ($v['type'] === 'percent' && $v['max_discount'] !== null) {
        $parts[] = 'Tối đa ' . currency() . money($v['max_discount']);
    }
    $parts[] = (int)$v['min_order'] > 0 ? 'Đơn từ ' . currency() . money($v['min_order']) : 'Áp dụng mọi đơn hàng';
    return implode(' · ', $parts);
}

/** Giờ trong DB → giờ của shop, định dạng $format. Trả '' nếu lỗi. */
function voucher_public_time($value, string $format = 'd/m · H:i'): string
{
    try {
        $time = new DateTime((string)$value, new DateTimeZone('Asia/Ho_Chi_Minh'));
        $time->setTimezone(new DateTimeZone(date_default_timezone_get()));
        return $time->format($format);
    } catch (Throwable $error) {
        return '';
    }
}

/** Danh sách điều kiện đầy đủ (bấm "Điều kiện" trên thẻ). */
function voucher_public_conditions(array $v): array
{
    $audiences = [
        'all' => 'Tất cả khách hàng, không cần đăng nhập',
        'login' => 'Thành viên đã đăng nhập',
        'assigned' => 'Chỉ khách được tặng mã',
    ];
    $lines = [];
    $lines[] = (int)$v['min_order'] > 0 ? 'Đơn hàng từ ' . currency() . money($v['min_order']) . ' (sau ưu đãi)' : 'Không yêu cầu đơn tối thiểu';
    if ($v['type'] === 'percent') {
        $lines[] = $v['max_discount'] !== null ? 'Giảm tối đa ' . currency() . money($v['max_discount']) : 'Không giới hạn số tiền giảm';
    }
    if ($v['type'] === 'buy_x_get_y') {
        $breakdown = voucher_buy_x_breakdown($v, []);
        $group = $breakdown['buy'] + $breakdown['free_per'];
        $lines[] = 'Cứ ' . $breakdown['buy'] . ' ly trả tiền được tặng ' . voucher_reward_text($v) . ' (cần ' . $group . ' ly trong giỏ, mua nhiều được tặng nhiều)';
        $lines[] = 'Chỉ tính ly nước, không tính topping lẻ và ly trong combo';
    }
    if ($v['type'] === 'gift') {
        $lines[] = 'Được tặng ' . voucher_reward_text($v) . ' khi đơn đạt mức tối thiểu';
    }
    $lines[] = 'Đối tượng: ' . ($audiences[$v['audience']] ?? $v['audience']);
    if ($v['audience'] !== 'all') {
        $lines[] = 'Mỗi khách dùng ' . (int)$v['per_user_limit'] . ' lần';
    }
    if ($v['total_quota'] !== null) {
        $lines[] = 'Còn ' . max(0, (int)$v['total_quota'] - (int)$v['used_count']) . ' lượt';
    }
    $lines[] = (int)($v['stackable'] ?? 1) ? 'Dùng chung được với mã khác' : 'Không dùng chung với mã khác';
    $lines[] = $v['end_at'] === null
        ? 'Hiệu lực: từ ' . voucher_public_time($v['start_at'], 'd/m/Y H:i') . ', không giới hạn thời gian'
        : 'Hiệu lực: ' . voucher_public_time($v['start_at'], 'd/m/Y H:i') . ' – ' . voucher_public_time($v['end_at'], 'd/m/Y H:i');
    return $lines;
}

/** Lý do mã chưa dùng được, viết theo kiểu gợi ý cho khách. */
function voucher_public_hint(array $v, array $check, int $subtotal, int $promoDiscount): string
{
    if ($check['error'] === 'voucher_min_order') {
        $need = (int)$v['min_order'] - max(0, $subtotal - $promoDiscount);
        return 'Mua thêm ' . currency() . money(max(0, $need)) . ' để dùng';
    }
    if ($check['error'] === 'voucher_login_required') {
        return 'Cần đăng nhập thành viên';
    }
    if ($check['error'] === 'voucher_buy_more' && (int)($check['need_qty'] ?? 0) > 0) {
        return 'Mua thêm ' . (int)$check['need_qty'] . ' ly để dùng';
    }
    if ($check['error'] === 'voucher_already_applied') {
        return 'Đang dùng';
    }
    return rtrim(voucher_error_text((string)$check['error']), '.');
}

/** Hộp mã ưu đãi trong khối "Ưu đãi" của giỏ hàng: nhập mã hoặc chọn từ Ví ưu đãi / Hệ thống. Trả '' khi voucher tắt. */
function voucher_cart_box(array $summary): string
{
    if (!voucher_enabled() || !voucher_tables_ready()) {
        return '';
    }
    $entries = $summary['vouchers'] ?? [];
    $applied = array_values(array_filter($entries, fn($entry) => !empty($entry['ok'])));
    $maxCodes = voucher_max_per_order();
    $canAdd = count($entries) < $maxCodes;
    $action = base_url('actions/apply_voucher.php');
    $member = function_exists('hym_current_member') ? hym_current_member() : null;
    $memberId = $member ? (int)$member['id'] : 0;
    $subtotal = (int)round(cart_subtotal($_SESSION['cart'] ?? []));
    $promo = (int)round((float)($summary['promo_discount'] ?? 0));
    $lists = $canAdd ? voucher_cart_lists($memberId, $subtotal, $promo, $applied) : ['wallet' => [], 'system' => []];
    $loginUrl = base_url('member/index.php');

    // Icon nét mảnh cho thẻ mã.
    $svg = function (string $path, int $size): string {
        return '<svg width="' . $size . '" height="' . $size . '" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="' . $path . '" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>';
    };
    $ticketPath = 'M4 6h16v4a2 2 0 0 0 0 4v4H4v-4a2 2 0 0 0 0-4V6Z M14 6v2 M14 11v2 M14 16v2';
    $clockPath = 'M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18Z M12 7v5l3 2';

    // Một danh sách thẻ mã ("Ưu đãi dành cho bạn"). $prefix giữ id ô điều kiện không trùng giữa Ví và Hệ thống.
    $renderList = function (array $rows, string $empty, string $title, string $prefix) use ($subtotal, $promo, $svg, $ticketPath, $clockPath) {
        $html = '<div class="vb-panel-head">';
        $html .= '<strong>' . $svg($ticketPath, 18) . ' ' . e($title) . '</strong>';
        $html .= '<span>' . count($rows) . ' ưu đãi</span>';
        $html .= '</div>';
        if (!$rows) {
            return $html . '<p class="vb-empty">' . e($empty) . '</p>';
        }
        foreach ($rows as $v) {
            $ok = $v['check']['ok'];
            $condId = 'vb-cond-' . $prefix . '-' . (int)$v['id'];
            [$label, $lead, $big] = voucher_public_headline($v);
            $html .= '<div class="vb-card' . ($ok ? '' : ' is-off') . '">';
            $html .= '<div class="vb-head">';
            $html .= '<span class="vb-label">' . $svg($ticketPath, 16) . ' ' . e($label) . '</span>';
            $html .= '<button type="button" class="vb-cond-btn" aria-expanded="false" aria-controls="' . e($condId) . '" data-vb-cond>Điều kiện ›</button>';
            $html .= '</div>';
            $html .= '<div class="vb-main">';
            $html .= '<div class="vb-info">';
            $html .= '<div class="vb-big' . (in_array($v['type'], ['buy_x_get_y', 'gift'], true) ? ' is-text' : '') . '"><span>' . e($lead) . '</span><strong>' . e($big) . '</strong></div>';
            foreach (explode(' · ', voucher_public_subtitle($v)) as $i => $part) {
                if ($i === 0 && $v['type'] === 'buy_x_get_y') {
                    continue;
                }
                $html .= '<p class="vb-sub">' . e($part) . '</p>';
            }
            $html .= '</div>';
            if ($ok) {
                $html .= '<button class="vb-use" type="submit" name="pick_code" value="' . e($v['code']) . '" formnovalidate>Áp dụng</button>';
            } else {
                $html .= '<button class="vb-use" type="button" disabled>Áp dụng</button>';
            }
            $html .= '</div>';
            if (!$ok) {
                $html .= '<span class="vb-why">' . e(voucher_public_hint($v, $v['check'], $subtotal, $promo)) . '</span>';
            }
            $html .= '<ul class="vb-cond" id="' . e($condId) . '" hidden>';
            foreach (voucher_public_conditions($v) as $line) {
                $html .= '<li>' . e($line) . '</li>';
            }
            $html .= '</ul>';
            $html .= '<div class="vb-foot">';
            $html .= '<div class="vb-foot-row"><strong class="vb-code">' . e($v['code']) . '</strong>';
            $html .= '<span class="vb-meta">' . $svg($clockPath, 14) . ' ' . e($v['end_at'] === null ? 'Không giới hạn' : voucher_public_time($v['end_at'], 'd/m · H:i')) . '</span></div>';
            if (!(int)($v['stackable'] ?? 1)) {
                $html .= '<div class="vb-note">' . $svg('M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18Z M12 11v5 M12 8h.01', 14) . ' Không dùng chung mã khác</div>';
            }
            $html .= '</div>';
            $html .= '</div>';
        }
        return $html;
    };

    ob_start(); ?>
    <?php /* VOUCHER-TEMP: nằm trong khối "Ưu đãi" (promotion_selector), ngoài form radio vì form không lồng nhau được */ ?>
    <style>
        .voucher-box { margin-top: 16px; padding-top: 14px; border-top: 1px solid #eceef2; }
        .voucher-box h3 { margin: 0 0 10px; font-size: 17px; }
        .vb-input { display: flex; align-items: center; gap: 10px; border: 1px solid #d9dce3; border-radius: 12px; padding: 0 14px; min-height: 48px; background: #fff; }
        .vb-input svg { flex: none; color: #b3261e; }
        .vb-input input { flex: 1; min-width: 0; border: 0; outline: 0; background: transparent; font-size: 15px; padding: 12px 0; }
        .vb-actions { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; margin-top: 10px; }
        .vb-tab { display: inline-flex; align-items: center; gap: 6px; border: 1px solid #e1e3e8; background: #f6f7f9; border-radius: 10px; padding: 8px 12px; font: inherit; cursor: pointer; color: inherit; }
        .vb-tab svg { color: #b3261e; }
        .vb-tab[aria-expanded="true"] { border-color: #b3261e; background: #fff5f4; }
        .vb-apply { margin-left: auto; }
        /* Khung danh sách "Ưu đãi dành cho bạn" */
        .vb-panel { margin-top: 12px; display: grid; gap: 12px; max-height: 460px; overflow: auto; padding: 14px; border: 1px solid #eceef2; border-radius: 16px; background: #fff; }
        .vb-panel[hidden] { display: none; }
        .vb-panel-head { display: flex; align-items: center; justify-content: space-between; gap: 8px; }
        .vb-panel-head strong { display: inline-flex; align-items: center; gap: 8px; font-size: 16px; }
        .vb-panel-head strong svg { color: #c62832; }
        .vb-panel-head span { color: #6b7288; font-size: 13px; }

        /* Thẻ mã: thẻ trắng bo góc, vạch đứt có hai vết khuyết hai bên */
        .vb-panel { background: #f4f5f7; border-color: #eceef2; }
        .vb-card { --vb-bg: #f4f5f7; position: relative; background: #fff; border-radius: 14px; box-shadow: 0 1px 3px rgba(20, 24, 40, .06); overflow: hidden; }
        .vb-head { display: flex; align-items: center; justify-content: space-between; gap: 8px; padding: 12px 16px 0; }
        .vb-label { display: inline-flex; align-items: center; gap: 6px; font-size: 13px; font-weight: 600; color: #c9692a; }
        .vb-label svg { flex: none; }
        .vb-main { display: flex; align-items: center; justify-content: space-between; gap: 12px; padding: 8px 16px 14px; }
        .vb-info { flex: 1; min-width: 0; }
        .vb-big { display: flex; align-items: baseline; flex-wrap: wrap; gap: 8px; line-height: 1.1; }
        .vb-big span { font-size: 16px; font-weight: 600; color: #1f2430; }
        .vb-big strong { font-size: 34px; font-weight: 800; color: #c9692a; letter-spacing: -.5px; }
        .vb-big.is-text { flex-wrap: nowrap; }
        .vb-big.is-text strong { font-size: 22px; letter-spacing: 0; white-space: nowrap; }
        .vb-sub { margin: 4px 0 0; font-size: 13px; color: #5b6277; }
        .vb-use { flex: none; border: 0; border-radius: 12px; padding: 12px 18px; background: #b3262d; color: #fff; font: inherit; font-size: 14px; font-weight: 700; cursor: pointer; box-shadow: 0 6px 14px -8px rgba(179, 38, 45, .8); }
        .vb-use:hover:not(:disabled) { background: #9c2026; }
        .vb-use:focus-visible { outline: 2px solid #b3262d; outline-offset: 2px; }
        .vb-use:disabled { background: #d0d5dd; box-shadow: none; cursor: not-allowed; }
        .vb-cond-btn { border: 0; background: none; padding: 2px 0; color: #4a5068; font: inherit; font-size: 13px; cursor: pointer; }
        .vb-cond-btn:hover { color: #1f2430; }
        .vb-cond { margin: 0 16px 12px; padding: 8px 10px 8px 26px; background: #f7f8fa; border-radius: 8px; font-size: 13px; color: #3d4560; display: grid; gap: 3px; }
        .vb-cond[hidden] { display: none; }
        .vb-why { display: block; padding: 0 16px 10px; font-size: 13px; color: #c62832; font-weight: 600; }
        .vb-foot { position: relative; display: grid; gap: 6px; padding: 12px 16px 12px; border-top: 1.5px dashed #dfe2e8; }
        .vb-foot::before, .vb-foot::after { content: ""; position: absolute; top: -8px; width: 16px; height: 16px; border-radius: 50%; background: var(--vb-bg); }
        .vb-foot::before { left: -8px; }
        .vb-foot::after { right: -8px; }
        .vb-foot-row { display: flex; align-items: center; justify-content: space-between; gap: 8px; }
        .vb-code { font-size: 12px; letter-spacing: .3px; color: #1f2430; overflow-wrap: anywhere; }
        .vb-meta { display: inline-flex; align-items: center; gap: 5px; font-size: 12px; color: #6b7288; white-space: nowrap; }
        .vb-note { display: inline-flex; align-items: center; gap: 5px; font-size: 12px; color: #6b7288; }
        .vb-meta svg, .vb-note svg { flex: none; }
        .vb-card.is-off .vb-big strong, .vb-card.is-off .vb-label { color: #9aa0b0; }
        .vb-card.is-off .vb-big span, .vb-card.is-off .vb-sub { color: #8a90a2; }
        .vb-empty { margin: 0; color: #6b7288; }
        @media (max-width: 420px) {
            .vb-big strong { font-size: 28px; }
            .vb-use { padding: 10px 14px; }
        }
        .vb-applied { display: grid; gap: 14px; padding: 6px 8px 0 0; margin-bottom: 12px; }
        .vb-active { position: relative; display: flex; flex-wrap: nowrap; align-items: center; justify-content: space-between; gap: 8px; border: 1px solid #f0d2cf; background: #fff8f7; border-radius: 10px; padding: 8px 12px; }
        .vb-active.is-off { border-color: #dcdfe5; background: #f7f8fa; }
        .vb-active p { margin: 0; flex: 1; min-width: 0; overflow-wrap: anywhere; }
        .vb-remove { position: absolute; top: -11px; right: -9px; display: inline-flex; align-items: center; justify-content: center; width: 3vh; height: 3vh; padding: 0; border: 2px solid #fff; border-radius: 50%; background: #e5322d; color: #fff; cursor: pointer; box-shadow: 0 3px 8px -2px rgba(179, 38, 45, .55); transition: transform .15s ease, background .15s ease; }
        /* Thắng luật chung ".front-body .container :is(button, .btn) { min-height: 44px }" của app.css. */
        .front-body .container button.vb-remove { min-height: 0; min-width: 0; white-space: nowrap; }
        .vb-remove svg { width: 12px; height: 12px; }
        .vb-remove:hover { background: #c4231e; transform: scale(1.1); }
        .vb-remove:active { transform: scale(.94); }
        .vb-remove:focus-visible { outline: 2px solid #b3261e; outline-offset: 2px; }
        @media (max-width: 480px) { .vb-apply { margin-left: 0; width: 100%; } }
    </style>
    <div class="voucher-box">
        <h3>Mã ưu đãi</h3>
        <?php if ($entries): ?>
            <form method="post" action="<?= e($action) ?>" class="vb-applied">
                <?= csrf_field() ?><input type="hidden" name="action" value="remove">
                <?php foreach ($entries as $entry): ?>
                    <div class="vb-active<?= $entry['ok'] ? '' : ' is-off' ?>">
                        <p>
                            Đang dùng mã <strong><?= e($entry['code']) ?></strong>
                            <?php if ($entry['ok'] && (int)$entry['discount'] > 0): ?>
                                · giảm <strong><?= e(currency()) ?><?= money($entry['discount']) ?></strong>
                            <?php elseif ($entry['ok']): ?>
                                · <?= empty($entry['pending']) ? 'tặng quà' : '<span class="promotion-help">hãy chọn quà bên dưới</span>' ?>
                            <?php else: ?>
                                · <span class="promotion-help"><?= e(voucher_error_text((string)$entry['error'])) ?></span>
                            <?php endif; ?>
                        </p>
                        <button class="vb-remove" type="submit" name="remove_code" value="<?= e($entry['code']) ?>" title="Bỏ mã" aria-label="Bỏ mã <?= e($entry['code']) ?>"><svg width="16" height="16" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M6 6l12 12M18 6L6 18" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round"/></svg></button>
                    </div>
                <?php endforeach; ?>
            </form>
            <?php foreach ($entries as $entry): ?>
                <?= voucher_gift_picker_html($entry, $action) ?>
            <?php endforeach; ?>
        <?php endif; ?>
        <?php if ($canAdd): ?>
            <form method="post" action="<?= e($action) ?>" data-voucher-box>
                <?= csrf_field() ?><input type="hidden" name="action" value="apply">
                <label class="vb-input">
                    <svg width="20" height="20" viewBox="0 0 24 24" aria-hidden="true"><path d="M3 12V4h8l10 10-8 8L3 12Z M7.5 8.5h.01" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>
                    <input name="voucher_code" maxlength="50" autocomplete="off" spellcheck="false" placeholder="Nhập mã ưu đãi" aria-label="Mã ưu đãi">
                </label>
                <div class="vb-actions">
                    <button type="button" class="vb-tab" aria-expanded="false" aria-controls="vb-wallet" data-vb-tab>
                        <svg width="18" height="18" viewBox="0 0 24 24" aria-hidden="true"><path d="M3 7h15a3 3 0 0 1 3 3v7a3 3 0 0 1-3 3H6a3 3 0 0 1-3-3V7Zm0 0 12-3v3M16 13.5h.01" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>
                        Ví ưu đãi<?= $memberId > 0 ? ' (' . count($lists['wallet']) . ')' : '' ?>
                    </button>
                    <button type="button" class="vb-tab" aria-expanded="false" aria-controls="vb-system" data-vb-tab>
                        <svg width="18" height="18" viewBox="0 0 24 24" aria-hidden="true"><path d="m12 3 9 5-9 5-9-5 9-5Zm-9 9 9 5 9-5M3 16l9 5 9-5" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>
                        Hệ thống (<?= count($lists['system']) ?>)
                    </button>
                    <button class="btn primary vb-apply" type="submit">Áp dụng</button>
                </div>
                <div class="vb-panel" id="vb-wallet" hidden>
                    <?php if ($memberId > 0): ?>
                        <?= $renderList($lists['wallet'], 'Ví của bạn chưa có mã ưu đãi.', 'Ví ưu đãi của bạn', 'wallet') ?>
                    <?php else: ?>
                        <p class="vb-empty">Đăng nhập để xem ví ưu đãi của bạn. <a href="<?= e($loginUrl) ?>">Đăng nhập</a></p>
                    <?php endif; ?>
                </div>
                <div class="vb-panel" id="vb-system" hidden>
                    <?= $renderList($lists['system'], 'Hiện chưa có mã ưu đãi nào.', 'Ưu đãi dành cho bạn', 'system') ?>
                </div>
            </form>
            <script>
                (function () {
                    var box = document.currentScript.parentElement.querySelector('[data-voucher-box]');
                    if (!box) return;
                    var tabs = box.querySelectorAll('[data-vb-tab]');
                    tabs.forEach(function (tab) {
                        tab.addEventListener('click', function () {
                            var open = tab.getAttribute('aria-expanded') !== 'true';
                            // Mở một danh sách thì đóng danh sách còn lại.
                            tabs.forEach(function (other) {
                                other.setAttribute('aria-expanded', 'false');
                                document.getElementById(other.getAttribute('aria-controls')).hidden = true;
                            });
                            tab.setAttribute('aria-expanded', open ? 'true' : 'false');
                            document.getElementById(tab.getAttribute('aria-controls')).hidden = !open;
                        });
                    });
                    // Nút "Điều kiện" trên thẻ: mở / đóng danh sách điều kiện của thẻ đó.
                    box.addEventListener('click', function (event) {
                        var button = event.target.closest('[data-vb-cond]');
                        if (!button) return;
                        var list = document.getElementById(button.getAttribute('aria-controls'));
                        var open = button.getAttribute('aria-expanded') !== 'true';
                        button.setAttribute('aria-expanded', open ? 'true' : 'false');
                        button.textContent = open ? 'Ẩn điều kiện ‹' : 'Điều kiện ›';
                        list.hidden = !open;
                    });
                })();
            </script>
        <?php endif; ?>
        <p class="promotion-help">Mã ưu đãi dùng cùng lúc với ưu đãi bên trên. <?php if ($maxCodes > 1): ?>Mỗi đơn dùng tối đa <?= $maxCodes ?> mã nếu các mã cho phép dùng chung.<?php else: ?>Mỗi đơn dùng 1 mã.<?php endif; ?></p>
    </div>
    <?php
    return ob_get_clean();
}
