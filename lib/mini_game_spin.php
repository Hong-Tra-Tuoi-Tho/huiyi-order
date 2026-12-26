<?php
require_once __DIR__ . '/game_media.php';

class MiniGameSpinException extends RuntimeException
{
    public int $httpStatus;

    public function __construct(string $message, int $httpStatus = 400)
    {
        parent::__construct($message);
        $this->httpStatus = $httpStatus;
    }
}

function hms_fail(string $message, int $status = 400): never
{
    throw new MiniGameSpinException($message, $status);
}

function hms_schema(): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $pdo = db();
    // Tên cột theo bảng của hệ mới. DB đã có bảng này từ bản trước thì chỉ thêm cột voucher_id còn thiếu.
    $pdo->exec("CREATE TABLE IF NOT EXISTS game_wheel_segments (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        label_vi VARCHAR(120) NOT NULL,
        label_en VARCHAR(120) NULL,
        label_zh VARCHAR(120) NULL,
        color VARCHAR(16) NOT NULL DEFAULT '#FFFFFF',
        icon_key VARCHAR(40) NULL,
        icon_image VARCHAR(255) NULL,
        percent TINYINT UNSIGNED NOT NULL DEFAULT 0,
        is_lucky_miss TINYINT(1) NOT NULL DEFAULT 0,
        active TINYINT(1) NOT NULL DEFAULT 1,
        created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        KEY idx_wheel_segment_active (active)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $hasVoucher = $pdo->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'game_wheel_segments' AND COLUMN_NAME = 'voucher_id'")->fetchColumn();
    if ((int)$hasVoucher === 0) {
        $pdo->exec('ALTER TABLE game_wheel_segments
            ADD COLUMN voucher_id BIGINT UNSIGNED NULL AFTER is_lucky_miss,
            ADD KEY idx_wheel_voucher (voucher_id),
            ADD CONSTRAINT fk_wheel_voucher FOREIGN KEY (voucher_id) REFERENCES vouchers(id) ON DELETE RESTRICT ON UPDATE RESTRICT');
    }
    foreach ([
        'mini_game_enabled' => '0',
        'mini_game_drinks_per_chance' => '2',
        'mini_game_background' => 'linear-gradient(135deg, #ffecd2, #fcb69f)',
    ] as $key => $value) {
        $pdo->prepare('INSERT IGNORE INTO settings(setting_key,setting_value) VALUES(?,?)')->execute([$key, $value]);
    }
    $columns = $pdo->query("SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'game_plays'")->fetchAll(PDO::FETCH_COLUMN);
    if (!in_array('segment_id', $columns, true)) {
        $pdo->exec('ALTER TABLE game_plays ADD COLUMN segment_id BIGINT UNSIGNED NULL AFTER wallet_token');
    }
    if (!in_array('voucher_id', $columns, true)) {
        $pdo->exec('ALTER TABLE game_plays ADD COLUMN voucher_id BIGINT UNSIGNED NULL AFTER segment_id');
    }
    $indexes = $pdo->query("SELECT INDEX_NAME FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'game_plays'")->fetchAll(PDO::FETCH_COLUMN);
    if (!in_array('idx_game_play_segment', $indexes, true)) {
        $pdo->exec('ALTER TABLE game_plays ADD KEY idx_game_play_segment (segment_id)');
    }
    if (!in_array('idx_game_play_voucher', $indexes, true)) {
        $pdo->exec('ALTER TABLE game_plays ADD KEY idx_game_play_voucher (voucher_id)');
    }
    $done = true;
}

function hms_setting_rows(): array
{
    $keys = ['mini_game_enabled', 'mini_game_drinks_per_chance', 'mini_game_background'];
    $marks = implode(',', array_fill(0, count($keys), '?'));
    $st = db()->prepare("SELECT setting_key, setting_value FROM settings WHERE setting_key IN ($marks)");
    $st->execute($keys);
    $rows = array_fill_keys($keys, '');
    foreach ($st->fetchAll() as $row) {
        $rows[$row['setting_key']] = (string)$row['setting_value'];
    }
    return $rows;
}

function hms_segments(): array
{
    return db()->query('SELECT * FROM game_wheel_segments ORDER BY id')->fetchAll();
}

function hms_percent_basis(string $value): int
{
    if (!preg_match('/\A(?:100(?:\.0{1,2})?|(?:0|[1-9][0-9]?)(?:\.[0-9]{1,2})?)\z/D', $value)) {
        hms_fail('invalid_configuration');
    }
    [$whole, $fraction] = array_pad(explode('.', $value, 2), 2, '');
    return (int)$whole * 100 + (int)str_pad($fraction, 2, '0');
}

function hms_text_value(mixed $value, int $maximum): string
{
    if (!is_string($value)) {
        hms_fail('invalid_configuration');
    }
    $value = trim($value);
    if (preg_match('//u', $value) !== 1 || preg_match('/[\x00-\x1F\x7F]/u', $value) || mb_strlen($value, 'UTF-8') > $maximum) {
        hms_fail('invalid_configuration');
    }
    return $value;
}

/** Bốn nền chọn nhanh của trang chơi. */
function hms_background_presets(): array
{
    return [
        'linear-gradient(135deg, #ffecd2, #fcb69f)',
        'linear-gradient(135deg, #a1c4fd, #c2e9fb)',
        'linear-gradient(135deg, #d4fc79, #96e6a1)',
        '#2b1d1d',
    ];
}

/** Nền hợp lệ: nền chọn nhanh, mã màu, đường dẫn trong uploads/ hoặc URL ảnh http(s). */
function hms_background_valid(string $value): bool
{
    return in_array($value, hms_background_presets(), true)
        || preg_match('/\A#[0-9a-fA-F]{6}\z/D', $value) === 1
        || preg_match('~\Auploads/(?!.*\.\.)[A-Za-z0-9_./-]+\.(?:jpe?g|png|webp)\z~D', $value) === 1
        || preg_match('~\Ahttps?://[^\s"\'()<>\\\\]+\z~D', $value) === 1;
}

/** Điều kiện SQL của voucher mẫu gắn được vào ô vòng quay. */
function hms_template_where(): string
{
    return "parent_id IS NULL AND type IN ('fixed','percent','gift','buy_x_get_y')
            AND audience = 'assigned' AND total_quota IS NULL AND grant_match IS NULL AND grant_mode IS NULL";
}

function hms_template(int $voucherId, bool $lock = false): ?array
{
    $sql = 'SELECT * FROM vouchers WHERE id = ? AND ' . hms_template_where();
    if ($lock) {
        $sql .= ' FOR UPDATE';
    }
    $st = db()->prepare($sql);
    $st->execute([$voucherId]);
    $row = $st->fetch();
    // voucher_supported(): loại và mọi phần thưởng của mẫu đã có cách trao, tránh khách trúng mã không dùng được.
    return $row && voucher_supported($row) ? $row : null;
}

function hms_voucher_templates(): array
{
    $rows = db()->query('SELECT * FROM vouchers WHERE ' . hms_template_where() . ' ORDER BY id DESC')->fetchAll();
    return array_values(array_filter($rows, 'voucher_supported'));
}

function hms_validate_active_segments(array $segments): void
{
    $active = array_values(array_filter($segments, static fn(array $segment): bool => (int)$segment['active'] === 1));
    if (count($active) < 2) {
        hms_fail('needs_two_segments');
    }
    $total = 0;
    foreach ($active as $segment) {
        $total += hms_percent_basis((string)$segment['percent']);
        if ((int)$segment['is_lucky_miss'] === 1) {
            if ($segment['voucher_id'] !== null && $segment['voucher_id'] !== '') {
                hms_fail('lucky_segment_has_voucher');
            }
        } elseif (empty($segment['voucher_id'])) {
            hms_fail('prize_segment_needs_voucher');
        } elseif (!hms_template((int)$segment['voucher_id'])) {
            hms_fail('invalid_voucher_template');
        }
    }
    if ($total !== 10000) {
        hms_fail('percent_total_invalid');
    }
}

function hms_clear_settings_cache(): void
{
    foreach (['mini_game_enabled', 'mini_game_drinks_per_chance', 'mini_game_background'] as $key) {
        unset($GLOBALS['__drink_order_setting_cache'][$key]);
    }
}

function hms_int_input(mixed $value, int $minimum, int $maximum, string $error): int
{
    if (!is_string($value) || !preg_match('/\A(?:0|[1-9][0-9]{0,9})\z/D', $value)) {
        hms_fail($error);
    }
    $number = (int)$value;
    if ($number < $minimum || $number > $maximum) {
        hms_fail($error);
    }
    return $number;
}

function hms_flag_input(mixed $value): int
{
    if ($value !== '0' && $value !== '1') {
        hms_fail('invalid_configuration');
    }
    return (int)$value;
}

function hms_segment_locked(int $id): array
{
    $st = db()->prepare('SELECT * FROM game_wheel_segments WHERE id = ? FOR UPDATE');
    $st->execute([$id]);
    $row = $st->fetch();
    if (!$row) {
        hms_fail('segment_not_found', 404);
    }
    return $row;
}

/**
 * Chạy một thay đổi cấu hình trong transaction. Sau thay đổi mà game đang bật thì cả vòng quay phải hợp lệ,
 * không thì hoàn tác. Khóa dòng mini_game_enabled để hai người sửa cùng lúc không làm lệch tổng tỉ lệ.
 */
function hms_mutate(callable $change): void
{
    $pdo = db();
    $created = [];
    $pdo->beginTransaction();
    try {
        $lock = $pdo->prepare("SELECT setting_value FROM settings WHERE setting_key = 'mini_game_enabled' FOR UPDATE");
        $lock->execute();
        $lock->fetchAll();
        $change($created);
        if (hms_setting_rows()['mini_game_enabled'] === '1') {
            hms_validate_active_segments(hms_segments());
        }
        $pdo->commit();
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        hms_clear_settings_cache();
        hgr_media_cleanup($created);
        throw $error;
    }
}

function hms_save_settings(array $input): void
{
    $enabled = hms_flag_input($input['enabled'] ?? null);
    $drinks = hms_int_input($input['drinks_per_chance'] ?? null, 1, 100, 'invalid_drinks_per_chance');
    // Không gửi nền thì giữ nền đang dùng (ảnh nền được lưu riêng bằng hms_save_background).
    $background = null;
    if (isset($input['background'])) {
        $background = hms_text_value($input['background'], 500);
        if (!hms_background_valid($background)) {
            hms_fail('invalid_background');
        }
    }
    // Tắt công tắc voucher thì khách trúng mã cũng không dùng được.
    if ($enabled === 1 && !voucher_enabled()) {
        hms_fail('vouchers_disabled');
    }
    hms_mutate(static function () use ($enabled, $drinks, $background): void {
        set_setting('mini_game_enabled', (string)$enabled);
        if ($enabled === 1) {
            set_setting('minigame_enabled', '0');
        }
        set_setting('mini_game_drinks_per_chance', (string)$drinks);
        if ($background !== null) {
            set_setting('mini_game_background', $background);
        }
    });
}

/** Ảnh nền tải lên từ máy admin. */
function hms_save_background(array $file): void
{
    $upload = hgr_media_inspect_upload($file, 2 * 1024 * 1024);
    if ($upload === null) {
        hms_fail('background_required');
    }
    hms_mutate(static function (array &$created) use ($upload): void {
        set_setting('mini_game_background', hgr_media_store($upload, $created));
    });
}

/** Thêm (id = 0) hoặc sửa một ô, kèm ảnh nếu có chọn ảnh mới. */
function hms_save_segment(array $input, array $file): void
{
    $id = hms_int_input($input['id'] ?? '0', 0, PHP_INT_MAX, 'invalid_configuration');
    $names = [];
    foreach (['vi', 'en', 'zh'] as $lang) {
        $names[$lang] = hms_text_value($input['name_' . $lang] ?? '', 120);
        if ($names[$lang] === '') {
            hms_fail('name_' . $lang . '_required');
        }
    }
    $percent = hms_int_input($input['percent'] ?? null, 0, 100, 'invalid_percent');
    $lucky = hms_flag_input($input['is_lucky_miss'] ?? null);
    $voucherId = null;
    if ($lucky === 0) {
        $voucherId = hms_int_input($input['voucher_id'] ?? null, 1, PHP_INT_MAX, 'prize_segment_needs_voucher');
    }
    $removeImage = ($input['remove_image'] ?? '') === '1';
    $upload = hgr_media_inspect_upload($file, 100 * 1024);

    hms_mutate(static function (array &$created) use ($id, $names, $percent, $lucky, $voucherId, $removeImage, $upload): void {
        $old = $id > 0 ? hms_segment_locked($id) : null;
        if ($voucherId !== null && !hms_template($voucherId)) {
            hms_fail('invalid_voucher_template');
        }
        $image = $removeImage ? '' : (string)($old['icon_image'] ?? '');
        if ($upload !== null) {
            $image = hgr_media_store($upload, $created);
        }
        $values = [$names['vi'], $names['en'], $names['zh'], $image === '' ? null : $image, $percent, $lucky, $voucherId];
        if ($old) {
            db()->prepare('UPDATE game_wheel_segments SET label_vi=?,label_en=?,label_zh=?,icon_image=?,percent=?,is_lucky_miss=?,voucher_id=? WHERE id=?')
                ->execute(array_merge($values, [$id]));
            return;
        }
        db()->prepare('INSERT INTO game_wheel_segments(label_vi,label_en,label_zh,icon_image,percent,is_lucky_miss,voucher_id) VALUES(?,?,?,?,?,?,?)')
            ->execute($values);
    });
}

function hms_set_percent(array $input): void
{
    $id = hms_int_input($input['id'] ?? null, 1, PHP_INT_MAX, 'invalid_configuration');
    $percent = hms_int_input($input['percent'] ?? null, 0, 100, 'invalid_percent');
    hms_mutate(static function () use ($id, $percent): void {
        hms_segment_locked($id);
        db()->prepare('UPDATE game_wheel_segments SET percent = ? WHERE id = ?')->execute([$percent, $id]);
    });
}

function hms_set_active(array $input): void
{
    $id = hms_int_input($input['id'] ?? null, 1, PHP_INT_MAX, 'invalid_configuration');
    $active = hms_flag_input($input['active'] ?? null);
    hms_mutate(static function () use ($id, $active): void {
        hms_segment_locked($id);
        db()->prepare('UPDATE game_wheel_segments SET active = ? WHERE id = ?')->execute([$active, $id]);
    });
}

function hms_child_code(array $template): string
{
    if (!db()->inTransaction()) {
        throw new RuntimeException('mini_game_child_requires_transaction');
    }
    $parentId = (int)$template['id'];
    $st = db()->prepare('SELECT COUNT(*) FROM vouchers WHERE parent_id = ?');
    $st->execute([$parentId]);
    $sequence = (int)$st->fetchColumn() + 1;
    do {
        $code = (string)$template['code'] . '-' . $sequence;
        if (strlen($code) > 50) {
            hms_fail('template_code_too_long', 500);
        }
        $st = db()->prepare('SELECT id FROM vouchers WHERE code = ?');
        $st->execute([$code]);
        $exists = $st->fetchColumn() !== false;
        $sequence++;
    } while ($exists);
    return $code;
}

function hms_issue_child_locked(int $templateId, ?int $memberId, string $walletToken): array
{
    if (!db()->inTransaction()) {
        throw new RuntimeException('mini_game_child_requires_transaction');
    }
    $template = hms_prize_template($templateId, true);
    if (!$template) {
        hms_fail('invalid_voucher_template', 500);
    }
    if ($memberId === null || $memberId < 1) {
        $st = db()->prepare('SELECT wallet_token FROM game_wallets WHERE wallet_token = ? FOR UPDATE');
        $st->execute([$walletToken]);
        if ($st->fetchColumn() === false) {
            hms_fail('invalid_wallet', 403);
        }
    }
    $code = hms_child_code($template);
    $sql = "INSERT INTO vouchers (parent_id,code,type,description_vi,description_en,description_zh,value,max_discount,buy_qty,min_order,total_quota,used_count,per_user_limit,audience,stackable,grant_match,grant_mode,start_at,end_at,status)
            VALUES (?,?,?,?,?,?,?,?,?,?,1,0,1,'assigned',?,NULL,NULL,NOW(),NULL,'running')";
    db()->prepare($sql)->execute([
        $templateId,
        $code,
        $template['type'],
        $template['description_vi'],
        $template['description_en'],
        $template['description_zh'],
        $template['value'],
        $template['max_discount'],
        $template['buy_qty'],
        $template['min_order'],
        $template['stackable'],
    ]);
    // Lấy id ngay sau INSERT: câu lệnh khác chen vào thì lastInsertId() trả 0.
    $childId = (int)db()->lastInsertId();
    // Cấu hình "Giảm theo món" của mã mẫu chép sang mã con.
    db()->prepare('UPDATE vouchers c JOIN vouchers p ON p.id = c.parent_id
        SET c.product_ids = p.product_ids, c.auto_apply = p.auto_apply, c.with_promo = p.with_promo
        WHERE c.id = ?')->execute([$childId]);
    $st = db()->prepare('SELECT kind, qty, config FROM voucher_rewards WHERE voucher_id = ? ORDER BY id');
    $st->execute([$templateId]);
    $insertReward = db()->prepare('INSERT INTO voucher_rewards(voucher_id,kind,qty,config) VALUES(?,?,?,?)');
    foreach ($st->fetchAll() as $reward) {
        $insertReward->execute([$childId, $reward['kind'], $reward['qty'], $reward['config']]);
    }
    db()->prepare('INSERT INTO voucher_assignments(voucher_id,member_id,source,status,wallet_token) VALUES(?,?,\'game\',\'granted\',?)')
        ->execute([$childId, $memberId, $memberId === null ? $walletToken : null]);
    return ['id' => $childId, 'code' => $code];
}

/** Ô quay được: đang bật và có tỉ lệ > 0. */
function hms_pickable_segments(): array
{
    return db()->query('SELECT * FROM game_wheel_segments WHERE active = 1 AND percent > 0 ORDER BY id')->fetchAll();
}

/** Chọn ô theo trọng số percent. */
function hms_pick_segment(array $segments): array
{
    $total = array_sum(array_map(static fn(array $segment): int => (int)$segment['percent'], $segments));
    $roll = random_int(1, max(1, $total));
    foreach ($segments as $segment) {
        $roll -= (int)$segment['percent'];
        if ($roll <= 0) {
            return $segment;
        }
    }
    throw new RuntimeException('mini_game_segment_selection_failed');
}

/**
 * Voucher mẫu của quà đã trúng. Không xét trạng thái loại voucher trong danh mục (giống hệ mới):
 * khách đã trúng thì vẫn được nhận, quà tặng do cửa hàng xác nhận.
 */
function hms_prize_template(int $voucherId, bool $lock = false): ?array
{
    $sql = 'SELECT * FROM vouchers WHERE id = ? AND ' . hms_template_where();
    if ($lock) {
        $sql .= ' FOR UPDATE';
    }
    $st = db()->prepare($sql);
    $st->execute([$voucherId]);
    return $st->fetch() ?: null;
}

/*
 * Phiên quay ở trang thanh toán (giống hệ mới, xem .md/minigame-spin.md):
 *   - Server chọn ô trúng và giữ kết quả theo phiên tới khi đặt đơn, tối đa HMS_SESSION_TTL kể từ lượt quay cuối; không khóa giỏ.
 *   - Hết giờ mà chưa đặt đơn: phiên cũ bị bỏ qua, khách quay lại từ đầu.
 *   - Số lượt = floor(số ly / số ly mỗi lượt). Đổi giỏ không cập nhật phiên, chỉ lấy N lượt đầu.
 *   - Quay chỉ ghi voucher MẪU vào game_plays; mã riêng được cấp và dùng ngay lúc đặt đơn.
 */

// Không dùng 'open': hcgs_sweep() (lật thẻ) tự cho hết hạn mọi phiên 'open' quá 15 phút.
const HMS_SESSION_OPEN = 'web_open';
const HMS_GUEST_COOKIE = 'wheel_wallet';
// Thời gian giữ lượt đã quay và quà trúng (giây), tính từ lượt quay cuối.
const HMS_SESSION_TTL = 1800;

/** Thông báo khi quà hết hạn đúng lúc khách bấm gửi đơn. */
function hms_expired_text(): string
{
    $texts = [
        'vi' => 'Quà Mini-game đã quá 30 phút nên không còn nữa. Vui lòng quay lại rồi gửi đơn.',
        'en' => 'Your Mini-game prizes are older than 30 minutes and have expired. Please spin again, then place the order.',
        'zh' => '小遊戲獎品已超過 30 分鐘失效，請重新抽獎後再送出訂單。',
    ];
    return $texts[current_lang()] ?? $texts['vi'];
}

/**
 * Mã ví của khách vãng lai, giữ trong cookie để tải lại trang hay đăng nhập sau đó vẫn nhận ra phiên đã quay.
 * Giữ thêm một bản trong session: hai request đầu tiên gửi cùng lúc (chưa có cookie) phải dùng chung một ví.
 */
function hms_guest_token(bool $create = false): string
{
    $valid = static fn(string $value): bool => preg_match('/\A[a-f0-9]{32}\z/D', $value) === 1;
    $token = (string)($_COOKIE[HMS_GUEST_COOKIE] ?? '');
    if ($valid($token)) {
        return $token;
    }
    $token = (string)($_SESSION[HMS_GUEST_COOKIE] ?? '');
    if (!$create || headers_sent()) {
        return $valid($token) ? $token : '';
    }
    if (!$valid($token)) {
        $token = bin2hex(random_bytes(16));
    }
    $_SESSION[HMS_GUEST_COOKIE] = $token;
    setcookie(HMS_GUEST_COOKIE, $token, [
        'expires' => time() + 31536000,
        'path' => '/',
        'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    $_COOKIE[HMS_GUEST_COOKIE] = $token;
    return $token;
}

/** Chủ phiên: khách đăng nhập theo tài khoản, khách vãng lai theo mã ví. */
function hms_owner(?int $memberId, string $guestToken): string
{
    return $memberId ? 'member-' . $memberId : $guestToken;
}

function hms_open_session(string $owner, string $groupId, bool $lock): ?array
{
    // Phiên quá hạn coi như không có: lượt và quà cũ không còn được tính.
    $sql = 'SELECT * FROM checkout_game_sessions WHERE wallet_token = ? AND group_public_id <=> ? AND status = ?'
        . ' AND last_seen_at > NOW() - INTERVAL ' . HMS_SESSION_TTL . ' SECOND'
        . ' ORDER BY created_at LIMIT 1';
    if ($lock) {
        $sql .= ' FOR UPDATE';
    }
    $st = db()->prepare($sql);
    $st->execute([$owner, $groupId !== '' ? $groupId : null, HMS_SESSION_OPEN]);
    return $st->fetch() ?: null;
}

/** Phiên đang mở của khách. Quay xong mới đăng nhập thì phiên của ví chuyển sang tài khoản, không cho quay thêm. */
function hms_find_session(?int $memberId, string $guestToken, string $groupId, bool $lock = false): ?array
{
    $owner = hms_owner($memberId, $guestToken);
    if ($owner === '') {
        return null;
    }
    $session = hms_open_session($owner, $groupId, $lock);
    if ($session || !$memberId || $guestToken === '') {
        return $session;
    }
    $session = hms_open_session($guestToken, $groupId, $lock);
    if (!$session) {
        return null;
    }
    db()->prepare('INSERT IGNORE INTO game_wallets(wallet_token) VALUES(?)')->execute([$owner]);
    db()->prepare('UPDATE checkout_game_sessions SET wallet_token = ? WHERE id = ?')->execute([$owner, $session['id']]);
    $session['wallet_token'] = $owner;
    return $session;
}

/** Các lượt đã quay của phiên (tối đa $limit lượt đầu), kèm ô trúng. Lấy cả ô đã tắt để kết quả cũ vẫn hiện. */
function hms_plays(?array $session, int $limit): array
{
    $ids = array_slice(array_map('intval', hcgs_list($session['play_ids'] ?? null)), 0, max(0, $limit));
    if (!$ids) {
        return [];
    }
    $marks = implode(',', array_fill(0, count($ids), '?'));
    $st = db()->prepare("SELECT p.id AS play_id, p.voucher_id AS template_id, s.id, s.label_vi, s.label_en, s.label_zh, s.icon_image, s.is_lucky_miss
        FROM game_plays p JOIN game_wheel_segments s ON s.id = p.segment_id
        WHERE p.id IN ($marks) ORDER BY p.id");
    $st->execute($ids);
    return $st->fetchAll();
}

/** Quay 1 lượt. $drinkQty do server đếm từ giỏ; lúc đặt đơn đếm lại từ đơn thật. */
function hms_spin(?int $memberId, string $guestToken, string $groupId, int $drinkQty): array
{
    $owner = hms_owner($memberId, $guestToken);
    if ($owner === '') {
        hms_fail('no_wallet', 403);
    }
    $pdo = db();
    if ($pdo->inTransaction()) {
        throw new RuntimeException('mini_game_spin_inside_transaction');
    }
    // Khóa theo chủ phiên: hai tab cùng bấm QUAY không được dùng chung một lượt.
    $lockName = 'mgspin:' . $owner;
    $st = $pdo->prepare('SELECT GET_LOCK(?, 5)');
    $st->execute([$lockName]);
    if ((int)$st->fetchColumn() !== 1) {
        hms_fail('busy', 409);
    }
    try {
        $pdo->beginTransaction();
        $enabled = $pdo->query("SELECT setting_value FROM settings WHERE setting_key = 'mini_game_enabled' FOR UPDATE")->fetchColumn();
        if ($enabled !== '1') {
            hms_fail('game_disabled', 422);
        }
        $segments = hms_pickable_segments();
        if (count($segments) < 2) {
            hms_fail('game_disabled', 422);
        }
        $chances = game_chances_for_drink_qty($drinkQty);
        $session = hms_find_session($memberId, $guestToken, $groupId, true);
        $playIds = array_map('intval', hcgs_list($session['play_ids'] ?? null));
        if (count($playIds) >= $chances) {
            hms_fail('no_chances', 409);
        }
        // game_plays.wallet_token có khóa ngoại tới game_wallets: ví phải tồn tại trước.
        $pdo->prepare('INSERT IGNORE INTO game_wallets(wallet_token) VALUES(?)')->execute([$owner]);
        if (!$session) {
            $session = ['id' => bin2hex(random_bytes(16))];
            $pdo->prepare("INSERT INTO checkout_game_sessions(id,wallet_token,coupon_codes,play_ids,status,group_public_id,created_at,last_seen_at) VALUES(?,?,'[]','[]',?,?,NOW(),NOW())")
                ->execute([$session['id'], $owner, HMS_SESSION_OPEN, $groupId !== '' ? $groupId : null]);
        }
        $segment = hms_pick_segment($segments);
        $pdo->prepare('INSERT INTO game_plays(wallet_token,segment_id,voucher_id) VALUES(?,?,?)')
            ->execute([$owner, (int)$segment['id'], (int)$segment['is_lucky_miss'] === 1 ? null : (int)$segment['voucher_id']]);
        $playIds[] = (int)$pdo->lastInsertId();
        $pdo->prepare('UPDATE checkout_game_sessions SET drink_qty=?,granted_chances=?,played_chances=?,play_ids=?,last_seen_at=NOW() WHERE id=?')
            ->execute([$drinkQty, $chances, count($playIds), json_encode($playIds), $session['id']]);
        $pdo->commit();
        return ['segment_id' => (int)$segment['id'], 'balance' => $chances - count($playIds)];
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $error;
    } finally {
        $pdo->prepare('SELECT RELEASE_LOCK(?)')->execute([$lockName]);
    }
}

/** Tên quà của mã loại Tặng quà: tiêu đề admin nhập, không có thì tên món, cuối cùng là mô tả hoặc mã. */
function hms_gift_title(array $voucher, array $reward): string
{
    $config = json_decode((string)($reward['config'] ?? ''), true) ?: [];
    $title = trim((string)($config['title'] ?? ''));
    // "Khách chọn" thì liệt kê để chọn một, "cố định" thì khách nhận đủ các món.
    $separator = ($config['mode'] ?? 'fixed') === 'choose' ? ' / ' : ' + ';
    if ($title !== '') {
        return $title;
    }
    $sources = ['gift_drink' => ['products', 'product_ids'], 'gift_topping' => ['toppings', 'topping_ids']];
    if (isset($sources[$reward['kind']])) {
        [$table, $key] = $sources[$reward['kind']];
        $ids = array_values(array_map('intval', (array)($config[$key] ?? [])));
        if ($ids) {
            $marks = implode(',', array_fill(0, count($ids), '?'));
            $st = db()->prepare("SELECT * FROM $table WHERE active = 1 AND id IN ($marks)");
            $st->execute($ids);
            $names = array_map('localized_name', $st->fetchAll());
            if ($names) {
                return implode($separator, $names);
            }
        }
    }
    $description = trim((string)($voucher['description_vi'] ?? ''));
    return $description !== '' ? $description : (string)$voucher['code'];
}

/* ---- Quà "Khách tự chọn": khách chọn món ở giỏ hàng / trang đặt hàng, lưu ở session theo lượt quay ---- */

/** Khóa của một phần quà cần chọn: mỗi lượt trúng được chọn riêng. */
function hms_pick_field(int $playId, int $rewardId): string
{
    return $playId . '-' . $rewardId;
}

/** Lưu lựa chọn khách gửi lên: [khóa phần quà => [khóa món, ...]]. Món lạ bị loại khi đọc lại ở hms_quote(). */
function hms_picks_save(mixed $input): void
{
    if (!is_array($input)) {
        return;
    }
    $saved = is_array($_SESSION['wheel_picks'] ?? null) ? $_SESSION['wheel_picks'] : [];
    foreach (array_slice($input, 0, 100, true) as $field => $keys) {
        if (preg_match('/\A\d{1,20}-\d{1,20}\z/D', (string)$field) !== 1 || !is_array($keys)) {
            continue;
        }
        $clean = [];
        foreach (array_slice($keys, 0, 100) as $key) {
            $clean[] = is_string($key) && preg_match('/\A[dt]\d{1,10}\z/D', $key) === 1 ? $key : '';
        }
        unset($saved[$field]);
        $saved[$field] = $clean;
    }
    // Chỉ giữ các lựa chọn gần nhất để session không phình ra.
    $_SESSION['wheel_picks'] = array_slice($saved, -100, null, true);
}

function hms_pick_text(string $key, array $values = []): string
{
    $texts = [
        'vi' => ['title' => 'Chọn quà Mini Game', 'help' => 'Bạn được chọn {n} phần trong danh sách.', 'gift_topping' => 'Chọn topping', 'gift_drink' => 'Chọn món', 'required' => 'Vui lòng chọn quà Mini Game bạn đã trúng trước khi gửi đơn.'],
        'en' => ['title' => 'Choose your Mini Game gift', 'help' => 'You can choose {n} item(s) from the list.', 'gift_topping' => 'Choose a topping', 'gift_drink' => 'Choose a drink', 'required' => 'Please choose the Mini Game gift you won before placing the order.'],
        'zh' => ['title' => '選擇小遊戲獎品', 'help' => '您可從清單中選擇 {n} 份。', 'gift_topping' => '選擇配料', 'gift_drink' => '選擇飲品', 'required' => '送出訂單前，請先選擇您抽中的小遊戲獎品。'],
    ];
    $text = ($texts[current_lang()] ?? $texts['vi'])[$key] ?? $key;
    foreach ($values as $name => $value) {
        $text = str_replace('{' . $name . '}', (string)$value, $text);
    }
    return $text;
}

/** Các phần quà khách được chọn của mọi lượt trúng (kể cả phần đã chọn xong). */
function hms_choices(array $quote): array
{
    return array_merge([], ...array_map(static fn(array $prize): array => $prize['choices'] ?? [], $quote['prizes']));
}

/** Còn phần quà nào khách chưa chọn đủ không. */
function hms_choices_pending(array $quote): bool
{
    foreach (hms_choices($quote) as $choice) {
        if (!$choice['done']) {
            return true;
        }
    }
    return false;
}

/** Ô chọn quà. $formId: gửi kèm form đặt hàng và bắt buộc chọn; để trống thì chỉ lưu khi khách đổi (giỏ hàng). */
function hms_choices_html(array $quote, string $formId = ''): string
{
    $choices = hms_choices($quote);
    if (!$choices) {
        return '';
    }
    $attributes = $formId !== '' ? ' form="' . e($formId) . '" required' : '';
    $html = '<div class="wheel-pick" data-wheel-pick="' . e(base_url('actions/wheel_gift_pick.php')) . '" data-csrf="' . e(csrf_token()) . '">';
    $html .= '<strong class="wheel-pick-title">🎁 ' . e(hms_pick_text('title')) . '</strong>';
    foreach ($choices as $choice) {
        $html .= '<div class="wheel-pick-prize"><b>' . e($choice['name']) . '</b>';
        $html .= '<small>' . e(hms_pick_text('help', ['n' => $choice['need']])) . '</small>';
        for ($i = 0; $i < $choice['need']; $i++) {
            $label = hms_pick_text($choice['kind']) . ($choice['need'] > 1 ? ' ' . ($i + 1) : '');
            $html .= '<select name="wheel_picks[' . e($choice['field']) . '][]" aria-label="' . e($choice['name'] . ' – ' . $label) . '"' . $attributes . '>';
            $html .= '<option value="">— ' . e($label) . ' —</option>';
            foreach ($choice['items'] as $item) {
                $selected = ($choice['selected'][$i] ?? '') === $item['key'] ? ' selected' : '';
                $html .= '<option value="' . e($item['key']) . '"' . $selected . '>' . e($item['name']) . '</option>';
            }
            $html .= '</select>';
        }
        $html .= '</div>';
    }
    return $html . '</div>';
}

/**
 * Quà đã trúng áp được vào đơn này, chưa ghi gì xuống DB.
 * $payable là số còn phải trả sau ưu đãi và mã giảm giá: tổng quà không giảm quá số này.
 */
function hms_quote(?int $memberId, string $guestToken, string $groupId, array $cart, int $subtotal, int $payable, bool $lock = false): array
{
    $quote = ['discount' => 0, 'prizes' => [], 'session' => null];
    if (!wheel_game_enabled()) {
        return $quote;
    }
    $session = hms_find_session($memberId, $guestToken, $groupId, $lock);
    if (!$session) {
        return $quote;
    }
    $quote['session'] = $session;
    $remaining = max(0, $payable);
    foreach (hms_plays($session, game_chances_for_drink_qty(promotion_game_qty($cart))) as $play) {
        if ($play['template_id'] === null) {
            continue;
        }
        // Admin sửa mẫu thành không hợp lệ hoặc đơn chưa đạt tối thiểu thì bỏ phần quà đó, không chặn đặt đơn.
        $template = hms_prize_template((int)$play['template_id']);
        if (!$template || $subtotal < (int)$template['min_order']) {
            continue;
        }
        // Mỗi lần trúng chỉ nhận một phần quà, giỏ nhiều ly cũng không nhân thêm.
        // Mua X tặng Y vẫn cần đủ số ly của mã, chưa đủ thì bỏ phần quà đó.
        $buyX = $template['type'] === 'buy_x_get_y' ? voucher_buy_x_breakdown($template, $cart, 1) : null;
        $times = $buyX ? $buyX['times'] : 1;
        if ($times <= 0) {
            continue;
        }
        $discount = $buyX ? min($buyX['discount'], $subtotal) : voucher_calc_discount($template, $subtotal, $cart);
        $discount = min($discount, $remaining);
        $lines = $buyX['lines'] ?? [];
        // Tặng nước / topping cố định: thành dòng 0đ trong đơn (items), giống quà của mã giảm giá.
        // Phần thưởng còn lại không trừ thẳng vào tiền được thành phiếu chờ cửa hàng xác nhận (gifts).
        // Tặng nước / topping "Khách tự chọn": khách chọn đủ thì cũng thành dòng 0đ (choices).
        $items = [];
        $gifts = [];
        $choices = [];
        $rewards = in_array($template['type'], ['gift', 'buy_x_get_y'], true) ? voucher_rewards_of((int)$template['id']) : [];
        foreach ($rewards as $index => $reward) {
            if ($reward['kind'] === 'cheapest_free') {
                continue;
            }
            $config = json_decode((string)($reward['config'] ?? ''), true) ?: [];
            $isItemGift = in_array($reward['kind'], ['gift_drink', 'gift_topping'], true);
            $fixedItems = $isItemGift && ($config['mode'] ?? 'fixed') !== 'choose';
            if ($isItemGift) {
                $isDrink = $reward['kind'] === 'gift_drink';
                $ids = (array)($config[$isDrink ? 'product_ids' : 'topping_ids'] ?? []);
                $loaded = voucher_gift_load_items($isDrink, $ids);
                if ($fixedItems) {
                    foreach ($loaded as $item) {
                        $items[] = $item + ['qty' => $times];
                    }
                } elseif ($loaded) {
                    $need = max(1, (int)$reward['qty']) * $times;
                    $field = hms_pick_field((int)$play['play_id'], (int)$reward['id']);
                    $picks = $_SESSION['wheel_picks'][$field] ?? [];
                    // Chỉ có một món để chọn thì khách khỏi phải chọn.
                    $picks = count($loaded) === 1 ? array_fill(0, $need, $loaded[0]['key']) : (is_array($picks) ? array_values($picks) : []);
                    $done = voucher_picks_valid(['items' => $loaded], $picks, $need);
                    $counts = $done ? array_count_values($picks) : [];
                    foreach ($loaded as $item) {
                        if (isset($counts[$item['key']])) {
                            $items[] = $item + ['qty' => $counts[$item['key']], 'chosen' => true];
                        }
                    }
                    $choices[] = [
                        'field' => $field,
                        'kind' => $reward['kind'],
                        'need' => $need,
                        'items' => $loaded,
                        'selected' => $picks,
                        'done' => $done,
                        'name' => hms_segment_name($play),
                    ];
                }
                // Món đã ngừng bán hết thì vẫn ghi phiếu để cửa hàng xử lý, không làm mất quà.
                if ($loaded) {
                    continue;
                }
            }
            $gifts[] = [
                'index' => $index,
                'kind' => $reward['kind'],
                'qty' => $fixedItems ? $times : max(1, (int)$reward['qty']) * $times,
                'title' => hms_gift_title($template, $reward),
            ];
        }
        $remaining -= $discount;
        $quote['discount'] += $discount;
        $quote['prizes'][] = ['template_id' => (int)$template['id'], 'discount' => $discount, 'lines' => $lines, 'items' => $items, 'choices' => $choices, 'gifts' => $gifts, 'name' => hms_segment_name($play)];
    }
    return $quote;
}

/** Tên ô theo ngôn ngữ hiện tại, thiếu thì tiếng Việt. */
function hms_segment_name(array $segment): string
{
    $name = (string)($segment['label_' . current_lang()] ?? '');
    return $name !== '' ? $name : (string)$segment['label_vi'];
}

/** Ly / topping tặng kèm đơn của mọi lượt trúng, gộp theo món. $withChosen = false: bỏ món khách tự chọn (đã hiện ở ô chọn quà). */
function hms_gift_items(array $quote, bool $withChosen = true): array
{
    $items = [];
    foreach ($quote['prizes'] as $prize) {
        foreach ($prize['items'] as $item) {
            if (!$withChosen && !empty($item['chosen'])) {
                continue;
            }
            $key = $item['key'];
            if (isset($items[$key])) {
                $items[$key]['qty'] += $item['qty'];
            } else {
                $items[$key] = $item;
            }
        }
    }
    return array_values($items);
}

/** Ghi chú trên đơn để cửa hàng biết có quà cần xác nhận. */
function hms_gift_note(array $quote): string
{
    $gifts = [];
    foreach ($quote['prizes'] as $prize) {
        foreach ($prize['gifts'] as $gift) {
            $gifts[] = $gift['qty'] . ' x ' . $gift['title'];
        }
    }
    return $gifts ? '[Mini game] quà chờ cửa hàng xác nhận: ' . implode('; ', $gifts) : '';
}

/** Trong transaction tạo đơn: cấp mã riêng cho từng phần quà rồi đánh dấu đã dùng cho đơn này. */
function hms_redeem_locked(array $quote, int $orderId, int $subtotal, ?int $memberId, string $guestToken): void
{
    $pdo = db();
    if (!$pdo->inTransaction()) {
        throw new RuntimeException('mini_game_redeem_requires_transaction');
    }
    if (!$quote['prizes']) {
        return;
    }
    $wallet = $memberId ? '' : $guestToken;
    if ($wallet !== '') {
        $pdo->prepare('INSERT IGNORE INTO game_wallets(wallet_token) VALUES(?)')->execute([$wallet]);
    }
    foreach ($quote['prizes'] as $prize) {
        $child = hms_issue_child_locked($prize['template_id'], $memberId, $wallet);
        $voucher = voucher_find_by_id((int)$child['id']);
        $pdo->prepare('UPDATE vouchers SET used_count = used_count + 1 WHERE id = ?')->execute([$child['id']]);
        $pdo->prepare("INSERT INTO voucher_uses (voucher_id, voucher_code, member_id, order_id, order_amount, discount_amount, status, used_at, voucher_snapshot) VALUES (?, ?, ?, ?, ?, ?, 'redeemed', NOW(), ?)")
            ->execute([$child['id'], $child['code'], $memberId, $orderId, $subtotal, $prize['discount'], voucher_snapshot_json($voucher)]);
        $pdo->prepare("UPDATE voucher_assignments SET status = 'used', used_at = NOW() WHERE voucher_id = ?")->execute([$child['id']]);
        if (!$prize['gifts']) {
            continue;
        }
        // Phần thưởng của mã con cùng thứ tự với mẫu; dùng id của mã con để hai lượt trúng cùng một mẫu không trùng khóa.
        $grant = $pdo->prepare("INSERT INTO voucher_reward_grants (voucher_id, voucher_code, reward_id, member_id, order_id, kind, qty, snapshot, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'pending')");
        $childRewards = voucher_rewards_of((int)$child['id']);
        foreach ($prize['gifts'] as $gift) {
            $grant->execute([$child['id'], $child['code'], $childRewards[$gift['index']]['id'], $memberId, $orderId, $gift['kind'], $gift['qty'], json_encode(['title' => $gift['title']], JSON_UNESCAPED_UNICODE)]);
        }
    }
}

/** Trong transaction tạo đơn: đóng phiên, lượt quay vượt số ly thật của đơn bị bỏ. */
function hms_complete_locked(?array $session, int $orderId, int $drinkQty): void
{
    if (!$session) {
        return;
    }
    $chances = game_chances_for_drink_qty($drinkQty);
    $playIds = array_slice(hcgs_list($session['play_ids']), 0, $chances);
    db()->prepare("UPDATE checkout_game_sessions SET status='completed',order_id=?,drink_qty=?,granted_chances=?,played_chances=?,play_ids=?,last_seen_at=NOW() WHERE id=?")
        ->execute([$orderId, $drinkQty, $chances, count($playIds), json_encode($playIds), $session['id']]);
    db()->prepare('UPDATE orders SET game_award_processed=1,game_chances_awarded=? WHERE id=?')->execute([count($playIds), $orderId]);
}
