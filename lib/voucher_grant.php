<?php

/**
 * VOUCHER-TEMP: phát mã "Chỉ khách được tặng" (audience = assigned) theo điều kiện tài khoản.
 * Bảng: voucher_grant_fields (danh mục điều kiện), voucher_grant_rules (điều kiện của từng mã),
 *       vouchers.grant_match / grant_mode. Xem lib/voucher_schema.sql.
 * Mã phát ra dùng chung thời gian hiệu lực của mã (start_at / end_at), không có hạn riêng từng khách.
 *
 * Danh mục điều kiện:
 *   DB (voucher_grant_fields)  grant_field_key, tên theo ngôn ngữ, đơn vị, loại ô nhập
 *   Code (voucher_grant_logic) cách tính SQL theo grant_field_key
 *   Khóa có trong DB mà code chưa có cách tính: "Chưa có logic", không chọn được khi tạo mã.
 *
 * Cấu hình của một mã (voucher_grant_config):
 *   match         all = khớp tất cả điều kiện, any = khớp một trong
 *   rules         [['field' => dòng voucher_grant_fields, 'op' => ..., 'value' => ...], ...]
 *   mode          once = chỉ phát lúc lưu mã; auto = phát lúc lưu + tự phát cho tài khoản khớp về sau
 *
 * An toàn SQL: câu SQL của điều kiện viết sẵn trong code; DB không chứa tên bảng / cột nào để ghép.
 * Mọi giá trị admin nhập đi qua tham số PDO.
 */

const VOUCHER_GRANT_MAX_RULES = 10;

/** Phần FROM chung khi lọc tài khoản (bí danh m dùng trong voucher_grant_logic). */
const VOUCHER_GRANT_FROM = 'FROM members m';

/**
 * Cách tính của từng điều kiện, theo grant_field_key.
 *   sql    biểu thức trên bảng members (m). Với loại bool là biểu thức đúng / sai.
 *          Dấu ? trong biểu thức là thời điểm bắt đầu của mã (UTC).
 *   start  true nếu biểu thức dùng thời điểm bắt đầu của mã
 * Loại ô nhập (number, bool, ...) lấy từ cột kind trong DB.
 */
function voucher_grant_logic(): array
{
    $doneOrders = "FROM orders o WHERE o.member_id = m.id AND o.status = 'done'";
    return [
        'birthday_month' => ['sql' => 'm.birthday'],
        'birthday_this_month' => ['sql' => 'MONTH(m.birthday) = MONTH(CURDATE())'],
        'new_since_start' => ['sql' => 'm.created_at >= ?', 'start' => true],
        'account_age_days' => ['sql' => 'TIMESTAMPDIFF(DAY, m.created_at, NOW())'],
        'phone_verified_at' => ['sql' => 'm.phone_verified_at IS NOT NULL'],
        'phone' => ['sql' => 'm.phone'],
        'points_balance' => ['sql' => 'm.points_balance'],
        'zalo_linked' => ['sql' => 'EXISTS (SELECT 1 FROM member_zalo_links z WHERE z.member_id = m.id)'],
        'zalo_since_start' => ['sql' => 'EXISTS (SELECT 1 FROM member_zalo_links z WHERE z.member_id = m.id AND z.created_at >= ?)', 'start' => true],
        'order_count' => ['sql' => "(SELECT COUNT(*) $doneOrders)"],
        'order_total' => ['sql' => "(SELECT COALESCE(SUM(o.total_amount), 0) $doneOrders)"],
        'days_since_order' => ['sql' => "COALESCE(TIMESTAMPDIFF(DAY, (SELECT MAX(o.created_at) $doneOrders), NOW()), 99999)"],
    ];
}

/** Toán tử cho từng loại ô nhập. */
function voucher_grant_ops(): array
{
    return [
        'number' => ['gte' => atr('từ'), 'lte' => atr('tối đa'), 'eq' => atr('bằng')],
        'month' => ['eq' => atr('là')],
        'bool' => ['is' => atr('là')],
        'text' => ['eq' => atr('là'), 'contains' => atr('có chứa')],
        'list' => ['in' => atr('thuộc')],
        'date' => ['within_days' => atr('trong N ngày gần đây'), 'older_days' => atr('cách đây hơn N ngày'), 'month_eq' => atr('tháng là')],
    ];
}

/** Tên ngắn của loại ô nhập (bảng danh mục điều kiện). */
function voucher_grant_kind_labels(): array
{
    return [
        'number' => atr('Số'),
        'month' => atr('Tháng'),
        'bool' => atr('Đúng / Không đúng'),
        'text' => atr('Chữ'),
        'list' => atr('Danh sách giá trị'),
        'date' => atr('Ngày'),
    ];
}

/** Chữ hiển thị của đơn vị (cột unit). Tạm tiếng Việt, sau này chuyển sang bản dịch. */
function voucher_grant_unit_labels(): array
{
    return [
        'none' => '',
        'day' => atr('ngày'),
        'point' => atr('điểm'),
        'order' => atr('đơn'),
        'currency' => currency(),
    ];
}

/** Chữ đơn vị của một điều kiện. */
function voucher_grant_unit_text(array $field): string
{
    return voucher_grant_unit_labels()[$field['unit'] ?? 'none'] ?? '';
}

/** Tên điều kiện theo ngôn ngữ đang dùng, trống thì lấy tiếng Việt. */
function voucher_grant_label(array $field): string
{
    $lang = function_exists('current_lang') ? current_lang() : 'vi';
    $label = trim((string)($field['label_' . $lang] ?? ''));
    return $label !== '' ? $label : atr((string)$field['label_vi']);
}

/** Đã chạy migration danh mục điều kiện theo khóa chữ chưa. */
function voucher_grant_ready(): bool
{
    static $ready = null;
    if ($ready === null) {
        $sql = "SELECT COUNT(*) FROM information_schema.COLUMNS
                WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'voucher_grant_rules' AND COLUMN_NAME = 'grant_field_key'";
        $ready = (int)db()->query($sql)->fetchColumn() === 1;
    }
    return $ready;
}

/**
 * Danh mục điều kiện, khóa theo grant_field_key, xếp theo tên.
 * Kèm 'used_count' = số mã đang dùng, 'has_logic' = code đã có cách tính.
 * $readyOnly = true: chỉ điều kiện đã có cách tính (ô chọn trong form tạo mã).
 */
function voucher_grant_fields(bool $readyOnly = true): array
{
    if (!voucher_grant_ready()) {
        return [];
    }
    // Chưa có cột status (DB cũ chưa nâng cấp) thì coi mọi điều kiện là active để trang vẫn chạy như cũ.
    $statusSql = voucher_catalog_ready()
        ? 'f.status, f.admin_id, f.updated_at, (SELECT a.username FROM admins a WHERE a.id = f.admin_id) AS admin_name'
        : "'active' AS status, NULL AS admin_id, NULL AS updated_at, NULL AS admin_name";
    $sql = 'SELECT f.grant_field_key, f.label_vi, f.label_en, f.label_zh, f.unit, f.kind, ' . $statusSql . ',
                   (SELECT COUNT(DISTINCT r.voucher_id) FROM voucher_grant_rules r WHERE r.grant_field_key = f.grant_field_key) AS used_count
            FROM voucher_grant_fields f
            ORDER BY f.label_vi';
    $logic = voucher_grant_logic();
    $fields = [];
    foreach (db()->query($sql)->fetchAll() as $row) {
        $row['has_logic'] = isset($logic[$row['grant_field_key']]);
        // Chỉ chọn được khi code đã có cách tính VÀ IT đã bật.
        if ($readyOnly && (!$row['has_logic'] || $row['status'] !== 'active')) {
            continue;
        }
        $fields[$row['grant_field_key']] = $row;
    }
    return $fields;
}

/** Các giá trị đang có của điều kiện loại chữ (gợi ý trong ô nhập), tối đa 50. */
function voucher_grant_choices(array $field): array
{
    $logic = voucher_grant_logic()[$field['grant_field_key']] ?? null;
    if ($field['kind'] !== 'text' || !$logic || !empty($logic['start'])) {
        return [];
    }
    try {
        // Biểu thức viết sẵn trong voucher_grant_logic, không lấy từ DB.
        $expr = $logic['sql'];
        $sql = "SELECT DISTINCT $expr AS v " . VOUCHER_GRANT_FROM . " WHERE $expr IS NOT NULL AND $expr <> '' ORDER BY v LIMIT 50";
        return db()->query($sql)->fetchAll(PDO::FETCH_COLUMN);
    } catch (Throwable $error) {
        return [];
    }
}

/** Tách danh sách giá trị khách nhập (dấu phẩy, chấm phẩy, xuống dòng), bỏ trống và trùng. */
function voucher_grant_value_list(string $value): array
{
    $items = [];
    foreach (preg_split('/[\r\n,;]+/', $value) as $part) {
        $item = trim($part);
        if ($item !== '' && mb_strlen($item) <= 120) {
            $items[$item] = true;
        }
    }
    return array_keys($items);
}

/** Kiểm tra giá trị của một dòng điều kiện theo loại ô + toán tử. Trả giá trị đã chuẩn hóa. */
function voucher_grant_clean_value(string $kind, string $op, string $value): string
{
    $fail = fn() => throw new InvalidArgumentException('voucher_admin_grant_rule');
    $value = trim($value);
    $isMonth = $kind === 'month' || ($kind === 'date' && $op === 'month_eq');
    if ($isMonth) {
        if (!preg_match('/^\d{1,2}$/', $value) || (int)$value < 1 || (int)$value > 12) {
            $fail();
        }
        return (string)(int)$value;
    }
    if ($kind === 'number' || $kind === 'date') {
        if (!preg_match('/^\d{1,12}$/', $value)) {
            $fail();
        }
        return $value;
    }
    if ($kind === 'bool') {
        if (!in_array($value, ['1', '0'], true)) {
            $fail();
        }
        return $value;
    }
    if ($kind === 'text') {
        if ($value === '' || mb_strlen($value) > 120) {
            $fail();
        }
        return $value;
    }
    $items = voucher_grant_value_list($value);
    if ($items === [] || count($items) > 500) {
        $fail();
    }
    return implode("\n", $items);
}

/**
 * Đọc khối điều kiện từ form tạo mã (grant_match, grant_rules[i][field|op|value], grant_mode).
 * field = grant_field_key. Chỉ nhận điều kiện đã có cách tính. Ném InvalidArgumentException nếu sai.
 */
function voucher_grant_parse(array $post): array
{
    $fields = voucher_grant_fields(true);
    $ops = voucher_grant_ops();
    $rows = is_array($post['grant_rules'] ?? null) ? array_values($post['grant_rules']) : [];
    if (count($rows) > VOUCHER_GRANT_MAX_RULES) {
        throw new InvalidArgumentException('voucher_admin_grant_rule');
    }
    $rules = [];
    foreach ($rows as $row) {
        if (!is_array($row)) {
            throw new InvalidArgumentException('voucher_admin_grant_rule');
        }
        $field = $fields[(string)($row['field'] ?? '')] ?? null;
        $op = (string)($row['op'] ?? '');
        if (!$field || !isset($ops[$field['kind']][$op])) {
            throw new InvalidArgumentException('voucher_admin_grant_rule');
        }
        $value = voucher_grant_clean_value($field['kind'], $op, (string)($row['value'] ?? ''));
        $rules[] = ['field' => $field, 'op' => $op, 'value' => $value];
    }

    return [
        'match' => ($post['grant_match'] ?? 'all') === 'any' ? 'any' : 'all',
        'rules' => $rules,
        'mode' => ($post['grant_mode'] ?? 'auto') === 'once' ? 'once' : 'auto',
    ];
}

/** Biểu thức SQL của điều kiện kiểu "Có / Không" từ một biểu thức đúng/sai. */
function voucher_grant_flag_sql(string $sql, string $value): string
{
    // COALESCE: giá trị NULL (vd chưa có ngày sinh) tính là không khớp.
    return 'COALESCE((' . $sql . '), 0) = ' . ($value === '1' ? '1' : '0');
}

/** Biểu thức SQL cho một dòng điều kiện (trên m = members). Trả [sql, args]. */
function voucher_grant_rule_sql(array $rule, string $startUtc): array
{
    $field = $rule['field'];
    $op = (string)$rule['op'];
    $value = (string)$rule['value'];
    $logic = voucher_grant_logic()[(string)($field['grant_field_key'] ?? '')] ?? null;
    if (!$logic) {
        throw new InvalidArgumentException('voucher_admin_grant_rule');
    }
    $expr = $logic['sql'];
    $exprArgs = !empty($logic['start']) ? [$startUtc] : [];
    $compare = ['gte' => '>=', 'lte' => '<=', 'eq' => '='];

    switch ($field['kind']) {
        case 'number':
            if (!isset($compare[$op])) {
                break;
            }
            return ["$expr {$compare[$op]} ?", array_merge($exprArgs, [(float)$value])];
        case 'month':
            return ["MONTH($expr) = ?", array_merge($exprArgs, [(int)$value])];
        case 'bool':
            return [voucher_grant_flag_sql($expr, $value), $exprArgs];
        case 'text':
            if ($op === 'contains') {
                return ["$expr LIKE ?", array_merge($exprArgs, ['%' . addcslashes($value, '%_\\') . '%'])];
            }
            return ["$expr = ?", array_merge($exprArgs, [$value])];
        case 'list':
            $items = explode("\n", $value);
            return ["$expr IN (" . implode(',', array_fill(0, count($items), '?')) . ')', array_merge($exprArgs, $items)];
        case 'date':
            if ($op === 'month_eq') {
                return ["MONTH($expr) = ?", array_merge($exprArgs, [(int)$value])];
            }
            if ($op === 'within_days') {
                return ["$expr >= DATE_SUB(NOW(), INTERVAL ? DAY)", array_merge($exprArgs, [(int)$value])];
            }
            return ["$expr < DATE_SUB(NOW(), INTERVAL ? DAY)", array_merge($exprArgs, [(int)$value])];
    }
    throw new InvalidArgumentException('voucher_admin_grant_rule');
}

/** Điều kiện WHERE cho cả cấu hình. Không có điều kiện nào = mọi tài khoản. */
function voucher_grant_where(array $config, string $startUtc): array
{
    $parts = [];
    $args = [];
    foreach ($config['rules'] ?? [] as $rule) {
        [$sql, $ruleArgs] = voucher_grant_rule_sql($rule, $startUtc);
        $parts[] = '(' . $sql . ')';
        $args = array_merge($args, $ruleArgs);
    }
    if ($parts === []) {
        return ['1 = 1', []];
    }
    $glue = ($config['match'] ?? 'all') === 'any' ? ' OR ' : ' AND ';
    return ['(' . implode($glue, $parts) . ')', $args];
}

/** Số tài khoản đang khớp điều kiện (xem trước trong form admin). */
function voucher_grant_count(array $config, string $startUtc): int
{
    [$where, $args] = voucher_grant_where($config, $startUtc);
    $st = db()->prepare('SELECT COUNT(*) ' . VOUCHER_GRANT_FROM . " WHERE $where");
    $st->execute($args);
    return (int)$st->fetchColumn();
}

/** Lưu các dòng điều kiện của mã vào voucher_grant_rules (thay toàn bộ dòng cũ). */
function voucher_grant_save_rules(int $voucherId, array $config): void
{
    $pdo = db();
    $pdo->prepare('DELETE FROM voucher_grant_rules WHERE voucher_id = ?')->execute([$voucherId]);
    $insert = $pdo->prepare('INSERT INTO voucher_grant_rules (voucher_id, grant_field_key, grant_fields_kind_op, grant_fields_kind_value) VALUES (?, ?, ?, ?)');
    $seen = [];
    foreach ($config['rules'] as $rule) {
        $key = (string)$rule['field']['grant_field_key'];
        $sig = $key . '|' . $rule['op'] . '|' . mb_substr((string)$rule['value'], 0, 191);
        if (isset($seen[$sig])) {
            continue;
        }
        $seen[$sig] = true;
        $insert->execute([$voucherId, $key, $rule['op'], $rule['value']]);
    }
}

/** Cấu hình phát mã của voucher (đọc vouchers.grant_* + voucher_grant_rules), null nếu không phải mã phát theo điều kiện. */
function voucher_grant_config(array $voucher): ?array
{
    if (($voucher['audience'] ?? '') !== 'assigned' || empty($voucher['grant_mode']) || !voucher_grant_ready()) {
        return null;
    }
    $sql = 'SELECT r.grant_fields_kind_op AS op, r.grant_fields_kind_value AS value, f.*
            FROM voucher_grant_rules r JOIN voucher_grant_fields f ON f.grant_field_key = r.grant_field_key
            WHERE r.voucher_id = ? ORDER BY r.id';
    $st = db()->prepare($sql);
    $st->execute([(int)$voucher['id']]);
    $rules = [];
    foreach ($st->fetchAll() as $row) {
        $op = $row['op'];
        $value = $row['value'];
        unset($row['op'], $row['value']);
        $rules[] = ['field' => $row, 'op' => $op, 'value' => $value];
    }
    return [
        'match' => $voucher['grant_match'] === 'any' ? 'any' : 'all',
        'rules' => $rules,
        'mode' => $voucher['grant_mode'] === 'once' ? 'once' : 'auto',
    ];
}

/**
 * Phát mã cho mọi tài khoản đang khớp ($memberId > 0: chỉ tài khoản đó). Trả số tài khoản được phát mới.
 * Hạn của mã trong ví là vouchers.end_at (NULL = không giới hạn; voucher_assignments không có hạn riêng).
 */
function voucher_grant_bulk(int $voucherId, array $config, string $startUtc, int $memberId = 0): int
{
    [$where, $args] = voucher_grant_where($config, $startUtc);
    $only = '';
    if ($memberId > 0) {
        $only = ' AND m.id = ?';
        $args[] = $memberId;
    }
    $sql = "INSERT IGNORE INTO voucher_assignments (voucher_id, member_id, source)
            SELECT ?, m.id, 'rule' " . VOUCHER_GRANT_FROM . " WHERE $where$only";
    $st = db()->prepare($sql);
    $st->execute(array_merge([$voucherId], $args));
    return $st->rowCount();
}

/**
 * Phát tự động cho một tài khoản: các mã đang chạy có grant_mode = auto mà tài khoản khớp và chưa nhận.
 * Gọi khi khách đăng nhập mở giỏ hàng (voucher_cart_lists). Chạy tối đa một lần mỗi request. Trả số mã vừa phát.
 * Mã có điều kiện chưa có cách tính thì bỏ qua (ghi log), các mã khác vẫn phát.
 */
function voucher_grant_auto(int $memberId): int
{
    static $done = [];
    if ($memberId <= 0 || isset($done[$memberId]) || !voucher_enabled() || !voucher_tables_ready() || !voucher_grant_ready()) {
        return 0;
    }
    $done[$memberId] = true;
    try {
        $sql = "SELECT v.*
                FROM vouchers v
                LEFT JOIN voucher_assignments a ON a.voucher_id = v.id AND a.member_id = ?
                WHERE v.audience = 'assigned' AND v.grant_mode = 'auto' AND a.id IS NULL
                  AND v.status = 'running' AND v.start_at <= NOW() AND (v.end_at IS NULL OR v.end_at > NOW())
                LIMIT 20";
        $st = db()->prepare($sql);
        $st->execute([$memberId]);
        $vouchers = $st->fetchAll();
    } catch (Throwable $error) {
        error_log('voucher_grant_auto: ' . $error->getMessage());
        return 0;
    }
    $granted = 0;
    foreach ($vouchers as $voucher) {
        try {
            $config = voucher_grant_config($voucher);
            if ($config) {
                $granted += voucher_grant_bulk((int)$voucher['id'], $config, (string)$voucher['start_at'], $memberId);
            }
        } catch (Throwable $error) {
            // Phát mã lỗi không được làm hỏng giỏ hàng.
            error_log('voucher_grant_auto #' . (int)$voucher['id'] . ': ' . $error->getMessage());
        }
    }
    return $granted;
}

/** Mô tả ngắn cấu hình cho danh sách mã admin: "Số đơn đã mua từ 2 đơn và Đã liên kết Zalo · Tự động". */
function voucher_grant_summary(array $config): string
{
    $ops = voucher_grant_ops();
    $parts = [];
    foreach ($config['rules'] ?? [] as $rule) {
        $field = $rule['field'];
        $kind = $field['kind'];
        $label = voucher_grant_label($field);
        if ($kind === 'bool') {
            $parts[] = $label . ($rule['value'] === '1' ? '' : ' (' . atr('không đúng') . ')');
        } elseif ($kind === 'list') {
            $parts[] = $label . ' (' . atr('%s giá trị', count(explode("\n", (string)$rule['value']))) . ')';
        } else {
            $unitText = voucher_grant_unit_text($field);
            $unit = $unitText !== '' ? ' ' . $unitText : '';
            $parts[] = $label . ' ' . ($ops[$kind][$rule['op']] ?? $rule['op']) . ' ' . $rule['value'] . $unit;
        }
    }
    $text = $parts === [] ? atr('Mọi tài khoản') : implode(($config['match'] ?? 'all') === 'any' ? ' ' . atr('hoặc') . ' ' : ' ' . atr('và') . ' ', $parts);
    return $text . ' · ' . (($config['mode'] ?? 'auto') === 'once' ? atr('Phát một lần') : atr('Tự động'));
}

/* ------------------------------------------------------------------
 * Quản lý danh mục điều kiện (trang admin): sửa tên + đơn vị, đổi trạng thái pending/active. Không xóa.
 * Thêm điều kiện mới: viết cách tính trong voucher_grant_logic() rồi INSERT vào voucher_grant_fields (migration).
 * ------------------------------------------------------------------ */

/** Sửa tên (vi bắt buộc, en / zh tùy chọn) và đơn vị của một điều kiện. Trả grant_field_key. */
function voucher_grant_field_update(array $post): string
{
    $key = (string)($post['grant_field_key'] ?? '');
    $labelVi = trim((string)($post['label_vi'] ?? ''));
    $labelEn = trim((string)($post['label_en'] ?? ''));
    $labelZh = trim((string)($post['label_zh'] ?? ''));
    $unit = (string)($post['unit'] ?? 'none');
    if ($labelVi === '' || mb_strlen($labelVi) > 120 || mb_strlen($labelEn) > 120 || mb_strlen($labelZh) > 120) {
        throw new InvalidArgumentException('voucher_admin_field_label');
    }
    if (!array_key_exists($unit, voucher_grant_unit_labels())) {
        throw new InvalidArgumentException('voucher_admin_field_unit');
    }
    $pdo = db();
    $check = $pdo->prepare('SELECT COUNT(*) FROM voucher_grant_fields WHERE grant_field_key = ?');
    $check->execute([$key]);
    if ((int)$check->fetchColumn() === 0) {
        throw new InvalidArgumentException('voucher_admin_field_missing');
    }
    if (!voucher_catalog_ready()) {
        throw new InvalidArgumentException('voucher_admin_catalog_migrate');
    }
    $st = $pdo->prepare('UPDATE voucher_grant_fields SET label_vi = ?, label_en = ?, label_zh = ?, unit = ?, admin_id = ? WHERE grant_field_key = ?');
    $st->execute([$labelVi, $labelEn === '' ? null : $labelEn, $labelZh === '' ? null : $labelZh, $unit, voucher_current_admin_id(), $key]);
    voucher_catalog_log('grant_field', $key, 'edit');
    return $key;
}

/**
 * Đổi trạng thái điều kiện phát mã (IT làm sau khi viết code).
 *   active: chỉ khi voucher_grant_logic() đã có cách tính cho khóa này.
 *   pending: chỉ khi chưa mã nào dùng điều kiện này.
 * Trả tên điều kiện. Ghi nhật ký.
 */
function voucher_grant_field_set_status(string $key, string $status): string
{
    if (!in_array($status, ['pending', 'active'], true)) {
        throw new InvalidArgumentException('voucher_admin_field_status');
    }
    if (!voucher_catalog_ready()) {
        throw new InvalidArgumentException('voucher_admin_catalog_migrate');
    }
    return voucher_in_transaction(function () use ($key, $status) {
        $pdo = db();
        $st = $pdo->prepare('SELECT label_vi, status FROM voucher_grant_fields WHERE grant_field_key = ? FOR UPDATE');
        $st->execute([$key]);
        $row = $st->fetch();
        if (!$row) {
            throw new InvalidArgumentException('voucher_admin_field_missing');
        }
        if ($row['status'] === $status) {
            return (string)$row['label_vi'];
        }
        if ($status === 'active' && !isset(voucher_grant_logic()[$key])) {
            throw new InvalidArgumentException('voucher_admin_field_no_logic');
        }
        if ($status === 'pending') {
            $st = $pdo->prepare('SELECT COUNT(*) FROM voucher_grant_rules WHERE grant_field_key = ?');
            $st->execute([$key]);
            if ((int)$st->fetchColumn() > 0) {
                throw new InvalidArgumentException('voucher_admin_field_used');
            }
        }
        $pdo->prepare('UPDATE voucher_grant_fields SET status = ?, admin_id = ? WHERE grant_field_key = ?')->execute([$status, voucher_current_admin_id(), $key]);
        voucher_catalog_log('grant_field', $key, 'status', (string)$row['status'], $status);
        return (string)$row['label_vi'];
    });
}
