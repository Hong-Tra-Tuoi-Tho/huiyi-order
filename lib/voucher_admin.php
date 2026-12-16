<?php

/**
 * VOUCHER-TEMP: phần quản trị voucher (tạo mã, bật/tắt, danh sách).
 * Dùng cùng lib/voucher.php. Trang hiển thị: admin/vouchers.php.
 */

/** Đổi giá trị ô datetime-local (giờ của shop) sang chuỗi để lưu DB (cùng giờ VN). Ném lỗi nếu sai định dạng. */
function voucher_admin_to_utc($value, string $errorCode): string
{
    if (!is_string($value) || !preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/D', $value)) {
        throw new InvalidArgumentException($errorCode);
    }
    $local = DateTimeImmutable::createFromFormat('Y-m-d\TH:i', $value, new DateTimeZone(date_default_timezone_get()));
    if (!$local) {
        throw new InvalidArgumentException($errorCode);
    }
    return $local->setTimezone(new DateTimeZone('Asia/Ho_Chi_Minh'))->format('Y-m-d H:i:s');
}

/** Đổi chuỗi trong DB sang giờ của shop để hiển thị. */
function voucher_admin_from_utc($value, string $format = 'Y-m-d H:i'): string
{
    if (!is_string($value) || $value === '') {
        return '';
    }
    try {
        $utc = new DateTimeImmutable($value, new DateTimeZone('Asia/Ho_Chi_Minh'));
        return $utc->setTimezone(new DateTimeZone(date_default_timezone_get()))->format($format);
    } catch (Throwable $e) {
        return '';
    }
}

/** Đọc số nguyên không âm từ ô nhập. Ô trống trả null. */
function voucher_admin_int($value, string $errorCode): ?int
{
    if (!is_string($value)) {
        throw new InvalidArgumentException($errorCode);
    }
    $value = trim($value);
    if ($value === '') {
        return null;
    }
    if (!preg_match('/^\d{1,12}$/D', $value)) {
        throw new InvalidArgumentException($errorCode);
    }
    return (int)$value;
}

/** Đọc danh sách id từ ô chọn nhiều (name="x[]"). Chỉ giữ số nguyên dương, bỏ trùng. */
function voucher_admin_ids($value): array
{
    if (!is_array($value)) {
        return [];
    }
    $ids = [];
    foreach ($value as $item) {
        if (is_string($item) && preg_match('/^\d{1,10}$/D', $item) && (int)$item > 0) {
            $ids[(int)$item] = (int)$item;
        }
    }
    return array_values($ids);
}

/** Lọc id còn tồn tại trong bảng, tránh lưu id lạ do người dùng tự gửi. */
function voucher_admin_existing_ids(string $table, array $ids): array
{
    if (!in_array($table, ['products', 'categories', 'toppings'], true) || !$ids) {
        return [];
    }
    $marks = implode(',', array_fill(0, count($ids), '?'));
    $st = db()->prepare("SELECT id FROM `$table` WHERE id IN ($marks)");
    $st->execute($ids);
    return array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));
}

/**
 * Dựng cột buy_qty theo loại voucher: Mua X tặng Y cần X (số nguyên >= 1), loại khác trả null.
 * Loại cần thông số khác (giảm theo món / danh mục, đồng giá, freeship) chưa có chỗ lưu nên chưa tạo được.
 */
function voucher_admin_buy_qty(string $type, array $post): ?int
{
    $keys = voucher_types()[$type]['config'] ?? [];
    if (array_diff($keys, ['buy_qty']) !== []) {
        throw new InvalidArgumentException('voucher_admin_type_needs_config');
    }
    if (!in_array('buy_qty', $keys, true)) {
        return null;
    }
    $buy = voucher_admin_int($post['config_buy_qty'] ?? '', 'voucher_admin_buy_qty');
    if ($buy === null || $buy < 1) {
        throw new InvalidArgumentException('voucher_admin_buy_qty');
    }
    return $buy;
}

/** Danh sách món / danh mục / topping đang bán để đổ vào ô chọn của form. */
function voucher_admin_options(): array
{
    $pdo = db();
    return [
        'products' => $pdo->query('SELECT id, COALESCE(NULLIF(name_vi, \'\'), name) AS name FROM products WHERE active = 1 ORDER BY sort_order, id')->fetchAll(),
        'categories' => $pdo->query('SELECT id, COALESCE(NULLIF(name_vi, \'\'), name) AS name FROM categories WHERE active = 1 ORDER BY sort_order, id')->fetchAll(),
        'toppings' => $pdo->query('SELECT id, COALESCE(NULLIF(name_vi, \'\'), name) AS name FROM toppings WHERE active = 1 ORDER BY sort_order, id')->fetchAll(),
        'vouchers' => $pdo->query("SELECT id, code FROM vouchers WHERE type <> 'game_coupon' ORDER BY id DESC LIMIT 200")->fetchAll(),
    ];
}

/**
 * Đọc và kiểm tra các phần thưởng từ form (rewards[i][kind], rewards[i][qty], ...).
 * Trả mảng [['kind'=>, 'qty'=>int, 'config'=>array], ...]. Ném InvalidArgumentException nếu sai.
 */
function voucher_admin_rewards(array $post): array
{
    $rows = $post['rewards'] ?? [];
    if (!is_array($rows)) {
        throw new InvalidArgumentException('voucher_admin_reward');
    }
    $rewards = [];
    foreach ($rows as $row) {
        if (!is_array($row)) {
            continue;
        }
        $kind = $row['kind'] ?? '';
        if (!is_string($kind) || $kind === '') {
            continue; // dòng trống trong form
        }
        if (!isset(voucher_reward_kinds()[$kind])) {
            throw new InvalidArgumentException('voucher_admin_reward');
        }
        $qty = voucher_admin_int($row['qty'] ?? '', 'voucher_admin_reward_qty');
        if ($qty === null || $qty < 1 || $qty > 99) {
            throw new InvalidArgumentException('voucher_admin_reward_qty');
        }
        $rewards[] = ['kind' => $kind, 'qty' => $qty, 'config' => voucher_admin_reward_config($kind, $row, $qty)];
    }
    if (count($rewards) > 5) {
        throw new InvalidArgumentException('voucher_admin_reward_many');
    }
    return $rewards;
}

/** Món / topping tặng phải đang bán (như hệ mới). */
function voucher_admin_check_gift_active(string $table, array $ids): void
{
    $marks = implode(',', array_fill(0, count($ids), '?'));
    $sql = $table === 'toppings'
        ? "SELECT COUNT(*) FROM toppings WHERE active = 1 AND id IN ($marks)"
        : "SELECT COUNT(*) FROM products WHERE active = 1 AND id IN ($marks)";
    $st = db()->prepare($sql);
    $st->execute($ids);
    if ((int)$st->fetchColumn() !== count($ids)) {
        throw new InvalidArgumentException('voucher_admin_gift_inactive');
    }
}

/** Kiểm tra số món đã chọn so với số lượng tặng. */
function voucher_admin_check_gift_count(string $mode, int $chosen, int $qty): void
{
    if ($mode === 'fixed' && $chosen !== $qty) {
        throw new InvalidArgumentException('voucher_admin_fixed_count');
    }
    if ($mode === 'choose' && $chosen < $qty) {
        throw new InvalidArgumentException('voucher_admin_choose_count');
    }
}

/**
 * Cấu hình thêm (cột config) của một phần thưởng theo kind.
 * Số món được chọn phụ thuộc số lượng ($qty):
 *   fixed  (cố định)  phải chọn đúng $qty món
 *   choose (khách chọn) phải có ít nhất $qty món để khách chọn
 */
function voucher_admin_reward_config(string $kind, array $row, int $qty = 1): array
{
    $mode = $row['mode'] ?? 'fixed';
    if (!in_array($mode, ['fixed', 'choose'], true)) {
        throw new InvalidArgumentException('voucher_admin_gift_mode');
    }

    if ($kind === 'gift_drink') {
        $ids = voucher_admin_ids($row['product_ids'] ?? []);
        if (!$ids) {
            throw new InvalidArgumentException('voucher_admin_need_product');
        }
        voucher_admin_check_gift_active('products', $ids);
        voucher_admin_check_gift_count($mode, count($ids), $qty);
        return ['mode' => $mode, 'product_ids' => $ids];
    }

    if ($kind === 'gift_topping') {
        $ids = voucher_admin_ids($row['topping_ids'] ?? []);
        if (!$ids) {
            throw new InvalidArgumentException('voucher_admin_need_topping');
        }
        voucher_admin_check_gift_active('toppings', $ids);
        voucher_admin_check_gift_count($mode, count($ids), $qty);
        return ['mode' => $mode, 'topping_ids' => $ids];
    }

    if ($kind === 'pickup_gift') {
        $title = trim((string)($row['title'] ?? ''));
        $note = trim((string)($row['note'] ?? ''));
        $partnerCode = trim((string)($row['partner_code'] ?? ''));
        if ($title === '' || mb_strlen($title) > 120 || mb_strlen($note) > 255 || strlen($partnerCode) > 80) {
            throw new InvalidArgumentException('voucher_admin_pickup');
        }
        return [
            'title' => $title,
            'note' => $note,
            'partner_code' => $partnerCode,
            'show_code' => !empty($row['show_code']),
        ];
    }

    if ($kind === 'voucher') {
        $voucherId = voucher_admin_int($row['voucher_id'] ?? '', 'voucher_admin_reward_voucher');
        $exists = false;
        if ($voucherId !== null && $voucherId > 0) {
            $st = db()->prepare('SELECT COUNT(*) FROM vouchers WHERE id = ?');
            $st->execute([$voucherId]);
            $exists = (int)$st->fetchColumn() > 0;
        }
        if (!$exists) {
            throw new InvalidArgumentException('voucher_admin_reward_voucher');
        }
        // Voucher được tặng dùng theo thời gian hiệu lực của chính nó (không có hạn riêng sau khi nhận).
        return ['voucher_id' => $voucherId];
    }

    return []; // cheapest_free, game_chance không cần cấu hình thêm
}

/** Các phần thưởng của nhiều voucher, gom theo voucher_id. */
function voucher_admin_rewards_by_voucher(array $voucherIds): array
{
    $voucherIds = array_values(array_filter(array_map('intval', $voucherIds)));
    if (!$voucherIds) {
        return [];
    }
    $marks = implode(',', array_fill(0, count($voucherIds), '?'));
    $st = db()->prepare("SELECT * FROM voucher_rewards WHERE voucher_id IN ($marks) ORDER BY voucher_id, id");
    $st->execute($voucherIds);
    $grouped = [];
    foreach ($st->fetchAll() as $row) {
        $grouped[(int)$row['voucher_id']][] = $row;
    }
    return $grouped;
}

/** Tóm tắt một phần thưởng để hiện trong danh sách. */
function voucher_admin_reward_summary(array $r): string
{
    $config = is_string($r['config'] ?? null) ? (json_decode($r['config'], true) ?: []) : [];
    $qty = (int)$r['qty'];
    $how = ($config['mode'] ?? '') === 'choose' ? atr('khách chọn') : atr('cố định');
    switch ($r['kind']) {
        case 'cheapest_free':
            return atr('%s ly giá thấp nhất miễn phí', $qty);
        case 'gift_drink':
            return atr('Tặng %s ly (%s)', $qty, $how);
        case 'gift_topping':
            return atr('Tặng %s topping (%s)', $qty, $how);
        case 'game_chance':
            return atr('Tặng %s lượt chơi', $qty);
        case 'pickup_gift':
            return $qty . ' x ' . ($config['title'] ?? atr('Quà nhận tại quán')) . ' (' . atr('nhận tại quán') . ')';
        case 'voucher':
            return atr('Tặng %s voucher #%s', $qty, $config['voucher_id'] ?? '?');
    }
    return '';
}

/** Tóm tắt cách giảm của một voucher để hiện trong danh sách. $rewards: các dòng voucher_rewards của voucher này. */
function voucher_admin_summary(array $v, array $rewards = []): string
{
    $value = (int)$v['value'];
    switch ($v['type']) {
        case 'percent':
            return $value . '%' . ($v['max_discount'] !== null ? ' (' . atr('tối đa %s', number_format((int)$v['max_discount'])) . ')' : '');
        case 'fixed':
            return number_format($value);
        case 'discount_item':
            $text = atr('Giảm %s mỗi ly', number_format($value)) . ': ' . voucher_item_names($v);
            if (!empty($v['auto_apply'])) {
                $text .= ' · ' . atr('Tự động áp dụng');
            }
            if (!(int)($v['with_promo'] ?? 1)) {
                $text .= ' · ' . atr('Không chung khuyến mãi');
            }
            return $text;
        case 'combo_price':
            return atr('? món đồng giá %s', number_format($value));
        case 'buy_x_get_y':
            return atr('Mua %s tặng: ', $v['buy_qty'] ?? '?') . implode('; ', array_map('voucher_admin_reward_summary', $rewards));
        case 'gift':
            return atr('Tặng: ') . implode('; ', array_map('voucher_admin_reward_summary', $rewards));
        case 'freeship':
            return atr('Giảm ship tối đa %s', number_format($value));
    }
    return '';
}

/** Tạo voucher mới từ dữ liệu form. Trả id voucher. Ném InvalidArgumentException(mã lỗi) nếu dữ liệu sai. */
function voucher_admin_create(array $post): int
{
    $code = voucher_normalize_code($post['code'] ?? '');
    if ($code === '') {
        throw new InvalidArgumentException('voucher_admin_code');
    }

    $type = $post['type'] ?? '';
    if (!is_string($type) || !isset(voucher_types()[$type]) || (voucher_types()[$type]['status'] !== 'active' && !voucher_types()[$type]['creatable'])) {
        throw new InvalidArgumentException('voucher_admin_type');
    }
    $percentLike = in_array($type, ['percent', 'discount_item'], true);

    // Loại có phần thưởng (gift, buy_x_get_y) không dùng value; lưu 1 để thỏa ràng buộc value > 0.
    $hasRewards = !empty(voucher_types()[$type]['rewards']);
    if ($hasRewards) {
        $value = 1;
    } else {
        $value = voucher_admin_int($post['value'] ?? '', 'voucher_admin_value');
    }
    if ($value === null || $value <= 0 || ($type === 'percent' && $value > 100)) {
        throw new InvalidArgumentException('voucher_admin_value');
    }

    $rewards = $hasRewards ? voucher_admin_rewards($post) : [];
    if ($hasRewards && !$rewards) {
        throw new InvalidArgumentException('voucher_admin_need_reward');
    }

    $maxDiscount = voucher_admin_int($post['max_discount'] ?? '', 'voucher_admin_max');
    if (!$percentLike) {
        $maxDiscount = null;
    }
    if ($maxDiscount !== null && $maxDiscount <= 0) {
        throw new InvalidArgumentException('voucher_admin_max');
    }

    $minOrder = voucher_admin_int($post['min_order'] ?? '', 'voucher_admin_min_order') ?? 0;

    $audience = $post['audience'] ?? 'all';
    if (!in_array($audience, ['all', 'login', 'assigned'], true)) {
        throw new InvalidArgumentException('voucher_admin_audience');
    }

    $totalQuota = $audience === 'assigned' ? null : voucher_admin_int($post['total_quota'] ?? '', 'voucher_admin_quota');
    if ($totalQuota !== null && $totalQuota <= 0) {
        throw new InvalidArgumentException('voucher_admin_quota');
    }

    $perUser = voucher_admin_int($post['per_user_limit'] ?? '', 'voucher_admin_per_user') ?? 1;
    if ($perUser < 1) {
        throw new InvalidArgumentException('voucher_admin_per_user');
    }

    // Ô tick "Áp dụng song song với mã khác": bỏ tick thì không gửi lên → 0.
    $stackable = !empty($post['stackable']) ? 1 : 0;

    $startAt = voucher_admin_to_utc($post['start_at'] ?? '', 'voucher_admin_time');
    // Ô tick "Không giới hạn thời gian": end_at lưu NULL (mã chạy mãi cho tới khi Tạm dừng hoặc xóa).
    $endAt = !empty($post['no_end']) ? null : voucher_admin_to_utc($post['end_at'] ?? '', 'voucher_admin_time');
    if ($endAt !== null && $startAt >= $endAt) {
        throw new InvalidArgumentException('voucher_admin_time_order');
    }

    // "Chỉ khách được tặng": không có dòng điều kiện thì mã không phát cho tài khoản nào.
    $grantRows = is_array($post['grant_rules'] ?? null) ? array_values($post['grant_rules']) : [];
    $grant = $audience === 'assigned' && $grantRows && voucher_grant_ready() ? voucher_grant_parse($post) : null;

    $status = ($post['status'] ?? 'paused') === 'running' ? 'running' : 'paused';

    $buyQty = voucher_admin_buy_qty($type, $post);

    // Giảm theo món: danh sách món + hai công tắc. Loại khác giữ mặc định.
    $productIds = null;
    $autoApply = 0;
    $withPromo = 1;
    if ($type === 'discount_item') {
        $ids = voucher_admin_existing_ids('products', voucher_admin_ids($post['item_product_ids'] ?? []));
        if ($ids === []) {
            throw new InvalidArgumentException('voucher_admin_need_item');
        }
        $productIds = json_encode($ids);
        $autoApply = !empty($post['auto_apply']) ? 1 : 0;
        $withPromo = !empty($post['with_promo']) ? 1 : 0;
    }
    $itemConfig = [$productIds, $autoApply, $withPromo];

    // Mô tả mã vi / en / zh: không bắt buộc, để trống lưu NULL.
    $descriptions = [];
    foreach (['vi', 'en', 'zh'] as $descriptionLang) {
        $description = $post['description_' . $descriptionLang] ?? '';
        $description = is_string($description) ? trim(str_replace("\r\n", "\n", $description)) : '';
        if (mb_strlen($description, 'UTF-8') > 500) {
            throw new InvalidArgumentException('voucher_admin_description');
        }
        $descriptions[] = $description === '' ? null : $description;
    }

    $sql = 'INSERT INTO vouchers (code, type, value, max_discount, buy_qty, min_order, total_quota, per_user_limit, audience, stackable, start_at, end_at, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)';
    try {
        // Voucher, phần thưởng, điều kiện phát và đợt phát mã đầu tiên ghi cùng một transaction.
        return voucher_in_transaction(function () use ($sql, $code, $type, $value, $maxDiscount, $buyQty, $minOrder, $totalQuota, $perUser, $audience, $stackable, $grant, $startAt, $endAt, $status, $rewards, $descriptions, $itemConfig) {
            $pdo = db();
            $pdo->prepare($sql)->execute([$code, $type, $value, $maxDiscount, $buyQty, $minOrder, $totalQuota, $perUser, $audience, $stackable, $startAt, $endAt, $status]);
            $voucherId = (int)$pdo->lastInsertId();
            $pdo->prepare('UPDATE vouchers SET description_vi = ?, description_en = ?, description_zh = ? WHERE id = ?')
                ->execute([...$descriptions, $voucherId]);
            $pdo->prepare('UPDATE vouchers SET product_ids = ?, auto_apply = ?, with_promo = ? WHERE id = ?')
                ->execute([...$itemConfig, $voucherId]);
            $insert = $pdo->prepare('INSERT INTO voucher_rewards (voucher_id, kind, qty, config) VALUES (?, ?, ?, ?)');
            foreach ($rewards as $reward) {
                $json = $reward['config'] === [] ? null : json_encode($reward['config'], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
                $insert->execute([$voucherId, $reward['kind'], $reward['qty'], $json]);
            }
            // Lưu điều kiện vào voucher_grant_rules, rồi phát cho các tài khoản đang khớp.
            if ($grant !== null) {
                $st = $pdo->prepare('UPDATE vouchers SET grant_match = ?, grant_mode = ? WHERE id = ?');
                $st->execute([$grant['match'], $grant['mode'], $voucherId]);
                voucher_grant_save_rules($voucherId, $grant);
                voucher_grant_bulk($voucherId, $grant, $startAt);
            }
            return $voucherId;
        });
    } catch (PDOException $e) {
        if ($e->getCode() === '23000' && str_contains($e->getMessage(), 'uq_voucher_code')) {
            throw new InvalidArgumentException('voucher_admin_code_exists');
        }
        throw $e;
    }
}

/** Đổi trạng thái voucher: paused → running, running → paused. Trả trạng thái mới. */
function voucher_admin_toggle(int $id): string
{
    $st = db()->prepare("UPDATE vouchers SET status = IF(status = 'running', 'paused', 'running') WHERE id = ?");
    $st->execute([$id]);
    $st = db()->prepare('SELECT status FROM vouchers WHERE id = ?');
    $st->execute([$id]);
    return (string)$st->fetchColumn();
}

/**
 * Xóa hẳn voucher (kể cả mã đã dùng trong đơn): lịch sử dùng mã tự đủ nghĩa nhờ voucher_code + voucher_snapshot
 * ở voucher_uses / voucher_reward_grants (không còn khóa ngoại tới vouchers), nên hóa đơn không bị ảnh hưởng.
 * Điều kiện: mã đang Tạm dừng hoặc đã hết hạn (đang Chạy và còn hạn thì ném 'voucher_admin_delete_running'), và không mã nào khác
 * đang tặng mã này làm phần thưởng (ném 'voucher_admin_delete_referenced:<mã>').
 * Xóa kèm mã trong ví khách (voucher_assignments); phần thưởng và điều kiện phát tự xóa theo (ON DELETE CASCADE).
 * Trả mã voucher đã xóa.
 */
function voucher_admin_delete(int $id): string
{
    return voucher_in_transaction(function () use ($id) {
        $pdo = db();
        $st = $pdo->prepare('SELECT code, status, parent_id, (end_at IS NOT NULL AND end_at <= NOW()) AS is_ended FROM vouchers WHERE id = ? FOR UPDATE');
        $st->execute([$id]);
        $row = $st->fetch();
        if (!$row) {
            throw new InvalidArgumentException('voucher_admin_delete_missing');
        }
        if ($row['parent_id'] !== null) {
            throw new InvalidArgumentException('voucher_admin_delete_child');
        }
        $st = $pdo->prepare('SELECT code FROM vouchers WHERE parent_id = ? ORDER BY id LIMIT 1');
        $st->execute([$id]);
        $child = $st->fetchColumn();
        if ($child !== false) {
            throw new InvalidArgumentException('voucher_admin_delete_has_children:' . $child);
        }
        $hasWheelColumn = (int)$pdo->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'game_wheel_segments' AND COLUMN_NAME = 'voucher_id'")->fetchColumn() > 0;
        if ($hasWheelColumn) {
            $st = $pdo->prepare('SELECT id FROM game_wheel_segments WHERE voucher_id = ? LIMIT 1');
            $st->execute([$id]);
            if ($st->fetchColumn() !== false) {
                throw new InvalidArgumentException('voucher_admin_delete_wheel_sample');
            }
        }
        // Đang chạy và còn hạn thì phải Tạm dừng trước; mã đã hết hạn (end_at đã qua) xóa thẳng được dù status còn running.
        if ($row['status'] === 'running' && !(int)$row['is_ended']) {
            throw new InvalidArgumentException('voucher_admin_delete_running');
        }
        // Mã khác đang tặng mã này làm phần thưởng (kind = voucher): xóa sẽ làm quà đó trỏ vào chỗ không còn.
        $st = $pdo->prepare("SELECT v.code FROM voucher_rewards r JOIN vouchers v ON v.id = r.voucher_id
                             WHERE r.kind = 'voucher' AND r.voucher_id <> ? AND CAST(JSON_UNQUOTE(JSON_EXTRACT(r.config, '$.voucher_id')) AS UNSIGNED) = ?
                             ORDER BY v.id LIMIT 1");
        $st->execute([$id, $id]);
        $referrer = $st->fetchColumn();
        if ($referrer !== false) {
            throw new InvalidArgumentException('voucher_admin_delete_referenced:' . $referrer);
        }
        $pdo->prepare('DELETE FROM voucher_assignments WHERE voucher_id = ?')->execute([$id]);
        $pdo->prepare('DELETE FROM vouchers WHERE id = ?')->execute([$id]);
        return (string)$row['code'];
    });
}

/**
 * Thêm hoặc sửa một loại voucher (bảng voucher_type).
 *   Sửa (type_original có giá trị): đổi tên (vi/en/zh), nhóm, mô tả; khóa type_key giữ nguyên.
 *   Thêm: type_key mới (chữ thường, số, gạch dưới). Khóa chưa có logic trong code thì vẫn thêm được,
 *         nhưng mã loại đó không dùng được ở giỏ hàng cho tới khi viết logic (voucher_type_logic).
 * Trả type_key. Ném InvalidArgumentException('voucher_admin_typedef_...') nếu sai.
 */
function voucher_admin_type_save(array $post): string
{
    $labelVi = trim((string)($post['typedef_label_vi'] ?? ''));
    $labelEn = trim((string)($post['typedef_label_en'] ?? ''));
    $labelZh = trim((string)($post['typedef_label_zh'] ?? ''));
    $group = (string)($post['typedef_group'] ?? '');
    $description = trim((string)($post['typedef_description'] ?? ''));
    if ($labelVi === '' || mb_strlen($labelVi) > 120 || mb_strlen($labelEn) > 120 || mb_strlen($labelZh) > 120
        || !isset(voucher_type_groups()[$group]) || mb_strlen($description) > 255) {
        throw new InvalidArgumentException('voucher_admin_typedef_label');
    }
    if (!voucher_catalog_ready()) {
        throw new InvalidArgumentException('voucher_admin_catalog_migrate');
    }
    $pdo = db();
    $original = (string)($post['typedef_original'] ?? '');
    // Loại hệ thống game_coupon (mã thưởng mini-game) không cho admin sửa hay tạo trùng khóa.
    if ($original === 'game_coupon' || (string)($post['typedef_key'] ?? '') === 'game_coupon') {
        throw new InvalidArgumentException('voucher_admin_typedef_missing');
    }

    if ($original !== '') {
        $check = $pdo->prepare('SELECT COUNT(*) FROM voucher_type WHERE type_key = ?');
        $check->execute([$original]);
        if ((int)$check->fetchColumn() === 0) {
            throw new InvalidArgumentException('voucher_admin_typedef_missing');
        }
        $st = $pdo->prepare('UPDATE voucher_type SET label_vi = ?, label_en = ?, label_zh = ?, group_key = ?, description = ?, admin_id = ? WHERE type_key = ?');
        $st->execute([$labelVi, $labelEn, $labelZh, $group, $description, voucher_current_admin_id(), $original]);
        voucher_catalog_log('type', $original, 'edit');
        voucher_types_reset();
        return $original;
    }

    $key = strtolower(trim((string)($post['typedef_key'] ?? '')));
    if (!preg_match('/^[a-z][a-z0-9_]{1,31}$/', $key)) {
        throw new InvalidArgumentException('voucher_admin_typedef_key');
    }
    try {
        // Loại mới luôn là pending: IT viết code xong mới bật active.
        $sql = "INSERT INTO voucher_type (type_key, label_vi, label_en, label_zh, group_key, description, status, admin_id) VALUES (?, ?, ?, ?, ?, ?, 'pending', ?)";
        $pdo->prepare($sql)->execute([$key, $labelVi, $labelEn, $labelZh, $group, $description, voucher_current_admin_id()]);
    } catch (PDOException $e) {
        if ($e->getCode() === '23000') {
            throw new InvalidArgumentException('voucher_admin_typedef_exists');
        }
        throw $e;
    }
    voucher_catalog_log('type', $key, 'create', null, 'pending');
    voucher_types_reset();
    return $key;
}

/**
 * Đổi trạng thái loại voucher (IT làm sau khi viết code).
 *   active: chỉ khi code đã có logic cho loại này (voucher_type_logic), tránh bật loại chưa chạy được.
 *   pending: chỉ khi chưa có mã nào dùng loại này.
 * Trả tên loại. Ghi nhật ký.
 */
function voucher_admin_type_set_status(string $key, string $status): string
{
    // game_coupon là loại hệ thống: tắt đi thì mọi mã thưởng mini-game đang có sẽ không còn nhận đúng loại.
    if ($key === 'game_coupon') {
        throw new InvalidArgumentException('voucher_admin_typedef_status');
    }
    if (!in_array($status, ['pending', 'active'], true)) {
        throw new InvalidArgumentException('voucher_admin_typedef_status');
    }
    if (!voucher_catalog_ready()) {
        throw new InvalidArgumentException('voucher_admin_catalog_migrate');
    }
    return voucher_in_transaction(function () use ($key, $status) {
        $pdo = db();
        $st = $pdo->prepare('SELECT label_vi, status FROM voucher_type WHERE type_key = ? FOR UPDATE');
        $st->execute([$key]);
        $row = $st->fetch();
        if (!$row) {
            throw new InvalidArgumentException('voucher_admin_typedef_missing');
        }
        if ($row['status'] === $status) {
            return (string)$row['label_vi'];
        }
        if ($status === 'active' && empty(voucher_type_logic()[$key]['ready'])) {
            throw new InvalidArgumentException('voucher_admin_typedef_no_logic');
        }
        if ($status === 'pending') {
            $st = $pdo->prepare('SELECT COUNT(*) FROM vouchers WHERE type = ?');
            $st->execute([$key]);
            if ((int)$st->fetchColumn() > 0) {
                throw new InvalidArgumentException('voucher_admin_typedef_used');
            }
        }
        $pdo->prepare('UPDATE voucher_type SET status = ?, admin_id = ? WHERE type_key = ?')->execute([$status, voucher_current_admin_id(), $key]);
        voucher_catalog_log('type', $key, 'status', (string)$row['status'], $status);
        voucher_types_reset();
        return (string)$row['label_vi'];
    });
}

/** Lưu số mã tối đa mỗi đơn (1..VOUCHER_MAX_PER_ORDER_LIMIT). Trả số đã lưu. */
function voucher_admin_set_max_per_order($value): int
{
    $max = voucher_admin_int($value, 'voucher_admin_max_per_order');
    if ($max === null || $max < 1 || $max > VOUCHER_MAX_PER_ORDER_LIMIT) {
        throw new InvalidArgumentException('voucher_admin_max_per_order');
    }
    set_setting('voucher_max_per_order', (string)$max);
    return $max;
}

/** Danh sách voucher mới nhất trước, kèm cờ đã hết hạn / chưa tới giờ. */
function voucher_admin_list(int $limit = 200): array
{
    $limit = max(1, $limit);
    $sql = "SELECT v.*, (v.end_at IS NOT NULL AND v.end_at <= NOW()) AS is_ended, (v.start_at > NOW()) AS is_waiting,
                   (SELECT COUNT(*) FROM voucher_assignments a WHERE a.voucher_id = v.id) AS assigned_count,
                   (SELECT COUNT(*) FROM voucher_assignments a WHERE a.voucher_id = v.id AND a.status = 'granted') AS assigned_unused_count,
                   (SELECT COUNT(*) FROM voucher_uses u WHERE u.voucher_id = v.id)
                     + (SELECT COUNT(*) FROM voucher_reward_grants g WHERE g.voucher_id = v.id) AS order_use_count
            FROM vouchers v WHERE v.type <> 'game_coupon' AND v.parent_id IS NULL ORDER BY v.id DESC LIMIT $limit";
    return db()->query($sql)->fetchAll();
}

/** Mã con được mở từ dòng voucher cha trong danh sách quản trị. */
function voucher_admin_children_by_parent(array $parentIds): array
{
    $parentIds = array_values(array_unique(array_filter(array_map('intval', $parentIds), static fn(int $id): bool => $id > 0)));
    if (!$parentIds) {
        return [];
    }
    $marks = implode(',', array_fill(0, count($parentIds), '?'));
    $st = db()->prepare("SELECT id, parent_id, code, status, used_count, total_quota, created_at
                        FROM vouchers WHERE parent_id IN ($marks) ORDER BY parent_id, id");
    $st->execute($parentIds);
    $grouped = [];
    foreach ($st->fetchAll() as $row) {
        $grouped[(int)$row['parent_id']][] = $row;
    }
    return $grouped;
}

/**
 * Các lần dùng của một mã (popup ở cột "Đã dùng / Tổng"), mới nhất trước.
 * Trả ['code', 'redeemed' => số lượt đang tính, 'refunded' => số lượt đã hoàn, 'rows' => [...], 'more' => còn nữa không].
 * Mỗi dòng: order_id, order_no, customer, phone, discount, status (redeemed | refunded), used_at (giờ cửa hàng).
 * Trả null nếu không có mã này.
 */
function voucher_admin_uses(int $voucherId, int $limit = 100): ?array
{
    $limit = max(1, min(500, $limit));
    $pdo = db();
    $st = $pdo->prepare('SELECT code FROM vouchers WHERE id = ?');
    $st->execute([$voucherId]);
    $code = $st->fetchColumn();
    if ($code === false) {
        return null;
    }
    $st = $pdo->prepare('SELECT status, COUNT(*) FROM voucher_uses WHERE voucher_id = ? GROUP BY status');
    $st->execute([$voucherId]);
    $counts = $st->fetchAll(PDO::FETCH_KEY_PAIR);
    $sql = "SELECT u.order_id, o.order_no, COALESCE(NULLIF(m.display_name, ''), o.customer_name) AS customer, o.phone,
                   u.discount_amount, u.status, u.used_at
            FROM voucher_uses u
            JOIN orders o ON o.id = u.order_id
            LEFT JOIN members m ON m.id = u.member_id
            WHERE u.voucher_id = ?
            ORDER BY u.id DESC
            LIMIT $limit";
    $st = $pdo->prepare($sql);
    $st->execute([$voucherId]);
    $rows = [];
    foreach ($st->fetchAll() as $row) {
        $rows[] = [
            'order_id' => (int)$row['order_id'],
            'order_no' => (string)$row['order_no'],
            'customer' => (string)$row['customer'],
            'phone' => (string)$row['phone'],
            'discount' => (int)$row['discount_amount'],
            'status' => (string)$row['status'],
            'used_at' => $row['used_at'] === null ? '' : voucher_public_time($row['used_at'], 'd/m/Y H:i'),
        ];
    }
    $redeemed = (int)($counts['redeemed'] ?? 0);
    $refunded = (int)($counts['refunded'] ?? 0);
    return ['code' => (string)$code, 'redeemed' => $redeemed, 'refunded' => $refunded, 'rows' => $rows, 'more' => $redeemed + $refunded > count($rows)];
}

/** Câu thông báo lỗi tiếng Việt cho mã lỗi của trang admin. */
function voucher_admin_error_text(string $code): string
{
    // Mã lỗi kèm tham số: voucher_admin_delete_referenced:<mã đang tặng mã này>.
    if (strncmp($code, 'voucher_admin_delete_referenced:', 32) === 0) {
        return atr('Mã này đang được mã "%s" tặng kèm làm phần thưởng nên không xóa được. Hãy gỡ phần thưởng đó (hoặc xóa mã kia) trước.', substr($code, 32));
    }
    if (strncmp($code, 'voucher_admin_delete_has_children:', 34) === 0) {
        return atr('Voucher mẫu đang có mã con %s nên không thể xóa.', substr($code, 34));
    }
    $messages = [
        'voucher_admin_code' => atr('Mã chỉ gồm chữ A-Z, số, dấu gạch ngang hoặc gạch dưới, dài 3 đến 50 ký tự.'),
        'voucher_admin_code_exists' => atr('Mã này đã tồn tại, hãy chọn mã khác.'),
        'voucher_admin_gift_inactive' => atr('Có món hoặc topping tặng đã ngừng bán, hãy bỏ chọn món đó.'),
        'voucher_admin_description' => atr('Mô tả mã dài tối đa 500 ký tự mỗi ngôn ngữ.'),
        'voucher_admin_type' => atr('Loại giảm giá không hợp lệ.'),
        'voucher_admin_value' => atr('Giá trị giảm phải là số dương (giảm theo % thì từ 1 đến 100).'),
        'voucher_admin_max' => atr('Mức giảm tối đa phải là số dương.'),
        'voucher_admin_min_order' => atr('Đơn tối thiểu phải là số nguyên không âm.'),
        'voucher_admin_quota' => atr('Tổng số lượt phải là số dương, hoặc để trống nếu không giới hạn.'),
        'voucher_admin_per_user' => atr('Số lượt mỗi khách phải từ 1 trở lên.'),
        'voucher_admin_delete_running' => atr('Mã đang chạy và còn hạn nên không xóa được. Hãy bấm "Tạm dừng" trước rồi mới xóa.'),
        'voucher_admin_delete_missing' => atr('Không tìm thấy mã cần xóa, có thể mã đã bị xóa trước đó.'),
        'voucher_admin_delete_child' => atr('Mã con được phát từ mini-game không thể xóa riêng.'),
        'voucher_admin_delete_wheel_sample' => atr('Voucher này đang được gắn với ô vòng quay nên không thể xóa.'),
        'voucher_admin_typedef_label' => atr('Loại voucher cần có tên tiếng Việt (tối đa 120 ký tự, tên tiếng Anh và tiếng Trung không bắt buộc) và một nhóm hợp lệ.'),
        'voucher_admin_typedef_key' => atr('Mã loại chỉ gồm chữ thường a-z, số và dấu gạch dưới, bắt đầu bằng chữ, dài 2 đến 32 ký tự.'),
        'voucher_admin_typedef_exists' => atr('Mã loại này đã có.'),
        'voucher_admin_typedef_missing' => atr('Không tìm thấy loại voucher, có thể đã bị xóa.'),
        'voucher_admin_typedef_used' => atr('Loại này đang có mã giảm giá dùng nên không chuyển về "Chờ IT" được.'),
        'voucher_admin_typedef_no_logic' => atr('Code chưa có cách tính cho mã này nên chưa bật được. IT cần viết logic trong lib/voucher.php (voucher_type_logic) trước.'),
        'voucher_admin_typedef_status' => atr('Trạng thái không hợp lệ.'),
        'voucher_admin_catalog_migrate' => atr('Bảng loại voucher chưa có cột trạng thái nên chưa đổi được trạng thái.'),
        'voucher_admin_field_label' => atr('Điều kiện cần có tên tiếng Việt; mỗi tên tối đa 120 ký tự.'),
        'voucher_admin_field_unit' => atr('Đơn vị không hợp lệ.'),
        'voucher_admin_field_missing' => atr('Không tìm thấy điều kiện, có thể đã bị xóa.'),
        'voucher_admin_field_used' => atr('Điều kiện này đang được mã giảm giá dùng nên không chuyển về "Chờ IT" được.'),
        'voucher_admin_field_no_logic' => atr('Code chưa có cách tính cho điều kiện này nên chưa bật được. IT cần viết logic trong lib/voucher_grant.php (voucher_grant_logic) trước.'),
        'voucher_admin_field_status' => atr('Trạng thái không hợp lệ.'),
        'voucher_admin_grant_rule' => atr('Điều kiện nhận mã chưa hợp lệ: kiểm tra lại từng dòng điều kiện (tối đa %s dòng).', VOUCHER_GRANT_MAX_RULES),
        'voucher_admin_max_per_order' => atr('Số mã tối đa mỗi đơn phải từ 1 đến %s.', VOUCHER_MAX_PER_ORDER_LIMIT),
        'voucher_admin_fixed_count' => atr('Cách tặng "Cố định": số món đã chọn phải đúng bằng số lượng tặng. Muốn có nhiều món hơn để khách tự chọn thì dùng "Khách chọn".'),
        'voucher_admin_choose_count' => atr('Cách tặng "Khách chọn": cần chọn ít nhất bằng số lượng tặng để khách có món mà chọn.'),
        'voucher_admin_need_reward' =>atr('Hãy thêm ít nhất một phần thưởng.'),
        'voucher_admin_reward' => atr('Phần thưởng không hợp lệ.'),
        'voucher_admin_reward_qty' => atr('Số lượng của phần thưởng phải từ 1 trở lên.'),
        'voucher_admin_reward_many' => atr('Mỗi voucher tối đa 5 phần thưởng.'),
        'voucher_admin_reward_voucher' => atr('Hãy chọn một voucher có sẵn để tặng.'),
        'voucher_admin_pickup' => atr('Quà nhận tại quán cần có tên (tối đa 120 ký tự), ghi chú tối đa 255 ký tự, mã đối tác tối đa 80 ký tự.'),
        'voucher_admin_gift_mode' =>atr('Hãy chọn cách tặng: cố định hoặc để khách chọn.'),
        'voucher_admin_need_item' => atr('Hãy chọn ít nhất một món nước được giảm.'),
        'voucher_admin_need_product' => atr('Hãy chọn ít nhất một món nước để tặng.'),
        'voucher_admin_need_topping' => atr('Hãy chọn ít nhất một topping để tặng.'),
        'voucher_admin_need_scope' => atr('Hãy chọn ít nhất một món hoặc một danh mục để áp dụng.'),
        'voucher_admin_qty' => atr('Số món trong nhóm phải từ 1 trở lên.'),
        'voucher_admin_type_needs_config' => atr('Loại này cần thông số riêng (món / danh mục, số ly, km) mà hệ thống chưa lưu được nên chưa tạo mã được.'),
        'voucher_admin_buy_qty' => atr('Số món cần mua (X) phải từ 1 trở lên.'),
        'voucher_admin_max_ship' => atr('Mức giảm ship tối đa phải là số dương, hoặc để trống nếu miễn toàn bộ.'),
        'voucher_admin_audience' =>atr('Đối tượng áp dụng không hợp lệ.'),
        'voucher_admin_time' => atr('Thời gian bắt đầu hoặc kết thúc không hợp lệ.'),
        'voucher_admin_time_order' => atr('Thời gian kết thúc phải sau thời gian bắt đầu.'),
    ];
    return $messages[$code] ?? atr('Không lưu được, vui lòng thử lại.');
}
