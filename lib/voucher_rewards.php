<?php

/**
 * VOUCHER-TEMP: phần thưởng dạng quà của voucher (Mua X tặng Y, Tặng quà). Dùng với lib/voucher.php.
 *
 * Phần thưởng (bảng voucher_rewards) được trao theo 3 cách:
 *   1. Món tặng thêm vào đơn (gift_drink, gift_topping): lưu thành dòng 0đ trong order_items.
 *        mode = fixed   tặng đúng các món admin đã chọn.
 *        mode = choose  khách chọn qty món trong danh sách (voucher_picks_*), chưa chọn xong thì chưa đặt đơn được.
 *   2. Tặng voucher khác vào ví khách (voucher): voucher_grant_order_rewards() sau khi đơn đã tạo.
 *   3. Quà nhận tại quán (pickup_gift): ghi vào voucher_reward_grants (status pending), nhân viên bấm "Đã phát" ở trang đơn.
 * Mọi quà đã trao ghi vào voucher_reward_grants; hủy đơn thì voucher_reward_grants_cancel() thu hồi.
 *
 * Số lần thưởng: Mua X tặng Y = số nhóm X ly trong giỏ; Tặng quà = 1 lần (voucher_reward_times).
 * Phần thưởng chưa làm: game_chance (lượt mini-game) vẫn bị chặn ở voucher_reward_ready().
 */

/** Số lần được thưởng với giỏ hiện tại. */
function voucher_reward_times(array $voucher, ?array $cart = null): int
{
    if ($voucher['type'] === 'buy_x_get_y') {
        return voucher_buy_x_breakdown($voucher, voucher_cart($cart))['times'];
    }
    return 1;
}

/** Đọc các món (đang bán) theo thứ tự admin chọn. Trả [['key','kind','id','product_id','topping_id','name','price'], ...]. */
function voucher_gift_load_items(bool $isDrink, array $ids): array
{
    $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
    if ($ids === []) {
        return [];
    }
    $table = $isDrink ? 'products' : 'toppings';
    $sql = "SELECT id, name_vi, name, price FROM $table WHERE active = 1 AND id IN (" . implode(',', array_fill(0, count($ids), '?')) . ')';
    $st = db()->prepare($sql);
    $st->execute($ids);
    $rows = [];
    foreach ($st->fetchAll() as $row) {
        $rows[(int)$row['id']] = $row;
    }
    $items = [];
    foreach ($ids as $id) {
        if (!isset($rows[$id])) {
            continue;
        }
        $items[] = [
            'key' => ($isDrink ? 'd' : 't') . $id,
            'kind' => $isDrink ? 'drink' : 'topping',
            'id' => $id,
            'product_id' => $isDrink ? $id : null,
            'topping_id' => $isDrink ? null : $id,
            'name' => (string)($rows[$id]['name_vi'] ?: $rows[$id]['name']),
            'price' => (int)round((float)$rows[$id]['price']),
        ];
    }
    return $items;
}

/**
 * Các phần thưởng dạng món của mã (Tặng nước, Tặng topping) kèm danh sách món đang bán.
 * Trả [['reward_id','kind','mode','qty','items'], ...]. Phần thưởng không còn món nào đang bán thì bỏ qua.
 */
function voucher_gift_rewards(array $voucher): array
{
    static $cache = [];
    $voucherId = (int)$voucher['id'];
    if (isset($cache[$voucherId])) {
        return $cache[$voucherId];
    }
    $result = [];
    foreach (voucher_rewards_of($voucherId) as $reward) {
        if (!in_array($reward['kind'], ['gift_drink', 'gift_topping'], true) || !voucher_reward_ready($reward)) {
            continue;
        }
        $config = json_decode((string)$reward['config'], true) ?: [];
        $isDrink = $reward['kind'] === 'gift_drink';
        $items = voucher_gift_load_items($isDrink, (array)($config[$isDrink ? 'product_ids' : 'topping_ids'] ?? []));
        if ($items === []) {
            continue;
        }
        $result[] = [
            'reward_id' => (int)$reward['id'],
            'kind' => $reward['kind'],
            'mode' => ($config['mode'] ?? 'fixed') === 'choose' ? 'choose' : 'fixed',
            'qty' => max(1, (int)$reward['qty']),
            'items' => $items,
        ];
    }
    return $cache[$voucherId] = $result;
}

/** Mọi món có thể là quà của mã (gộp các phần thưởng, bỏ trùng). */
function voucher_gift_items(array $voucher): array
{
    $items = [];
    foreach (voucher_gift_rewards($voucher) as $reward) {
        foreach ($reward['items'] as $item) {
            $items[$item['key']] = $item;
        }
    }
    return array_values($items);
}

/* ---- Khách chọn quà (mode = choose): lưu ở session, theo mã + phần thưởng ---- */

/** Các món khách đã chọn cho một phần thưởng (mảng khóa món như 'd14', 't3'). */
function voucher_picks_get(string $code, int $rewardId): array
{
    $picks = $_SESSION['voucher_picks'][$code][$rewardId] ?? [];
    return is_array($picks) ? array_values(array_map('strval', $picks)) : [];
}

function voucher_picks_set(string $code, int $rewardId, array $keys): void
{
    $_SESSION['voucher_picks'][$code][$rewardId] = array_values(array_map('strval', $keys));
}

/** Xóa lựa chọn của một mã (khi bỏ mã) hoặc của mọi mã (khi đặt đơn xong). */
function voucher_picks_clear(?string $code = null): void
{
    if ($code === null) {
        unset($_SESSION['voucher_picks']);
        return;
    }
    unset($_SESSION['voucher_picks'][$code]);
}

/** Lựa chọn hợp lệ: đủ $need món, mỗi món nằm trong danh sách của phần thưởng. */
function voucher_picks_valid(array $reward, array $picks, int $need): bool
{
    if (count($picks) !== $need) {
        return false;
    }
    $keys = array_column($reward['items'], 'key');
    foreach ($picks as $pick) {
        if (!in_array($pick, $keys, true)) {
            return false;
        }
    }
    return true;
}

/**
 * Quà tặng thêm vào đơn theo giỏ hiện tại (đã trừ phần khách chưa chọn).
 * Trả [['key','kind','id','product_id','topping_id','name','price','qty'], ...].
 */
function voucher_gift_lines(array $voucher, ?array $cart = null): array
{
    $times = voucher_reward_times($voucher, $cart);
    if ($times <= 0) {
        return [];
    }
    $lines = [];
    foreach (voucher_gift_rewards($voucher) as $reward) {
        if ($reward['mode'] === 'fixed') {
            foreach ($reward['items'] as $item) {
                $lines[] = $item + ['qty' => $times];
            }
            continue;
        }
        $picks = voucher_picks_get((string)$voucher['code'], $reward['reward_id']);
        if (!voucher_picks_valid($reward, $picks, $reward['qty'] * $times)) {
            continue;
        }
        $counts = array_count_values($picks);
        foreach ($reward['items'] as $item) {
            if (isset($counts[$item['key']])) {
                $lines[] = $item + ['qty' => $counts[$item['key']]];
            }
        }
    }
    return $lines;
}

/**
 * Các phần thưởng khách còn phải chọn quà (mode = choose, chưa chọn đủ).
 * Trả [['reward_id','kind','need','items','selected'], ...]; rỗng khi không còn gì phải chọn.
 */
function voucher_gift_pending(array $voucher, ?array $cart = null): array
{
    $times = voucher_reward_times($voucher, $cart);
    if ($times <= 0) {
        return [];
    }
    $pending = [];
    foreach (voucher_gift_rewards($voucher) as $reward) {
        if ($reward['mode'] !== 'choose') {
            continue;
        }
        $need = $reward['qty'] * $times;
        $picks = voucher_picks_get((string)$voucher['code'], $reward['reward_id']);
        if (!voucher_picks_valid($reward, $picks, $need)) {
            $pending[] = ['reward_id' => $reward['reward_id'], 'kind' => $reward['kind'], 'need' => $need, 'items' => $reward['items'], 'selected' => $picks];
        }
    }
    return $pending;
}

/** Ô chọn quà ở giỏ hàng cho một mã đang áp (entry của summary['vouchers'] có 'pending'). */
function voucher_gift_picker_html(array $entry, string $action, string $extraFields = ''): string
{
    if (empty($entry['pending'])) {
        return '';
    }
    $html = '<form method="post" action="' . e($action) . '" class="vb-pick">';
    $html .= csrf_field();
    $html .= $extraFields;
    $html .= '<input type="hidden" name="action" value="pick_gift">';
    $html .= '<input type="hidden" name="pick_for" value="' . e($entry['code']) . '">';
    $html .= '<strong>🎁 Chọn quà tặng của mã ' . e($entry['code']) . '</strong>';
    foreach ($entry['pending'] as $slot) {
        for ($i = 0; $i < $slot['need']; $i++) {
            $html .= '<select name="picks[' . (int)$slot['reward_id'] . '][]" required aria-label="Quà tặng ' . ($i + 1) . '">';
            $html .= '<option value="">— Chọn ' . ($slot['kind'] === 'gift_topping' ? 'topping' : 'món') . ' ' . ($slot['need'] > 1 ? ($i + 1) . ' ' : '') . '—</option>';
            foreach ($slot['items'] as $item) {
                $selected = ($slot['selected'][$i] ?? '') === $item['key'] ? ' selected' : '';
                $html .= '<option value="' . e($item['key']) . '"' . $selected . '>' . e($item['name']) . '</option>';
            }
            $html .= '</select>';
        }
    }
    $html .= '<button class="btn primary" type="submit">Xác nhận quà</button>';
    $html .= '</form>';
    return $html;
}

/**
 * Lưu lựa chọn quà khách vừa gửi. $picks = [reward_id => [khóa món, ...]] (đã kiểm theo phần thưởng đang chờ chọn).
 * Trả true nếu lưu được. Chỉ nhận phần thưởng đang chờ chọn của mã đó.
 */
function voucher_gift_picks_save(array $voucher, array $picks, ?array $cart = null): bool
{
    $pending = voucher_gift_pending($voucher, $cart);
    if ($pending === []) {
        return false;
    }
    foreach ($pending as $slot) {
        $given = $picks[$slot['reward_id']] ?? [];
        $given = is_array($given) ? array_values(array_map('strval', $given)) : [];
        $reward = ['items' => $slot['items']];
        if (!voucher_picks_valid($reward, $given, $slot['need'])) {
            return false;
        }
    }
    foreach ($pending as $slot) {
        voucher_picks_set((string)$voucher['code'], $slot['reward_id'], array_map('strval', $picks[$slot['reward_id']]));
    }
    return true;
}

/* ---- Voucher tặng thêm, quà nhận tại quán ---- */

/** Voucher theo id (không kèm cờ is_started / is_live). */
function voucher_find_by_id(int $id): ?array
{
    $st = db()->prepare('SELECT * FROM vouchers WHERE id = ?');
    $st->execute([$id]);
    return $st->fetch() ?: null;
}

/**
 * Các phần thưởng khác của mã: tặng voucher khác vào ví, quà nhận tại quán.
 * Trả [['reward_id','kind','text','qty','config','target'], ...]. Voucher được tặng không còn tồn tại thì bỏ qua.
 */
function voucher_extra_rewards(array $voucher): array
{
    $extras = [];
    foreach (voucher_rewards_of((int)$voucher['id']) as $reward) {
        $config = json_decode((string)$reward['config'], true) ?: [];
        if ($reward['kind'] === 'pickup_gift' && trim((string)($config['title'] ?? '')) !== '') {
            $extras[] = ['reward_id' => (int)$reward['id'], 'kind' => 'pickup_gift', 'text' => 'Quà nhận tại quán: ' . $config['title'], 'qty' => (int)$reward['qty'], 'config' => $config, 'target' => null];
        }
        if ($reward['kind'] === 'voucher') {
            $target = voucher_find_by_id((int)($config['voucher_id'] ?? 0));
            if ($target) {
                $extras[] = ['reward_id' => (int)$reward['id'], 'kind' => 'voucher', 'text' => 'Tặng thêm mã ' . $target['code'] . ' vào Ví ưu đãi', 'qty' => (int)$reward['qty'], 'config' => $config, 'target' => $target];
            }
        }
    }
    return $extras;
}

/** Mã này có phần thưởng "Tặng voucher khác" không (khách phải đăng nhập mới nhận được). */
function voucher_has_voucher_reward(array $voucher): bool
{
    foreach (voucher_extra_rewards($voucher) as $extra) {
        if ($extra['kind'] === 'voucher') {
            return true;
        }
    }
    return false;
}

/**
 * Trao các phần thưởng ngoài món cho đơn vừa tạo (gọi trong transaction đặt đơn, sau khi ghi dùng mã).
 * $entries: các mã đang áp đã dùng được (summary['vouchers']). Ghi voucher_reward_grants; gọi lại với cùng đơn là an toàn.
 */
function voucher_grant_order_rewards(int $orderId, ?int $memberId, array $entries): void
{
    $memberId = $memberId !== null && $memberId > 0 ? $memberId : null;
    $insert = db()->prepare("INSERT IGNORE INTO voucher_reward_grants (voucher_id, voucher_code, reward_id, member_id, order_id, kind, qty, snapshot, status, granted_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
    foreach ($entries as $entry) {
        if (empty($entry['ok'])) {
            continue;
        }
        $voucher = voucher_find((string)$entry['code']);
        if (!$voucher) {
            continue;
        }
        foreach (voucher_extra_rewards($voucher) as $extra) {
            if ($extra['kind'] === 'voucher') {
                if ($memberId === null) {
                    continue;
                }
                voucher_assign((int)$extra['target']['id'], $memberId, 'campaign');
                $snapshot = ['voucher_id' => (int)$extra['target']['id'], 'code' => $extra['target']['code']];
                $insert->execute([(int)$voucher['id'], $voucher['code'], $extra['reward_id'], $memberId, $orderId, 'voucher', $extra['qty'], json_encode($snapshot, JSON_UNESCAPED_UNICODE), 'granted', date('Y-m-d H:i:s')]);
                continue;
            }
            $snapshot = [
                'title' => (string)$extra['config']['title'],
                'note' => (string)($extra['config']['note'] ?? ''),
                'partner_code' => (string)($extra['config']['partner_code'] ?? ''),
                'show_code' => !empty($extra['config']['show_code']),
            ];
            $insert->execute([(int)$voucher['id'], $voucher['code'], $extra['reward_id'], $memberId, $orderId, 'pickup_gift', $extra['qty'], json_encode($snapshot, JSON_UNESCAPED_UNICODE), 'pending', null]);
        }
    }
}

/** Quà đã trao của đơn (trừ quà đã thu hồi). */
function voucher_order_grants(int $orderId): array
{
    if (!voucher_tables_ready()) {
        return [];
    }
    try {
        $st = db()->prepare("SELECT g.*, g.voucher_code AS code FROM voucher_reward_grants g WHERE g.order_id = ? AND g.status <> 'cancelled' ORDER BY g.id");
        $st->execute([$orderId]);
        return $st->fetchAll();
    } catch (Throwable $error) {
        return [];
    }
}

/**
 * Khối "Quà từ mã giảm giá" ở trang đơn: khách thấy quà nhận tại quán và voucher đã được tặng;
 * $admin = true thì nhân viên thấy thêm mã đối tác và nút "Đã phát".
 */
function voucher_order_rewards_html(int $orderId, bool $admin = false): string
{
    $grants = voucher_order_grants($orderId);
    if ($grants === []) {
        return '';
    }
    $html = '<section class="panel voucher-order-rewards"><h3>🎁 Quà từ mã giảm giá</h3><ul>';
    foreach ($grants as $grant) {
        $snap = json_decode((string)$grant['snapshot'], true) ?: [];
        if ($grant['kind'] === 'voucher') {
            $html .= '<li>🎟️ Đã tặng mã <strong>' . e($snap['code'] ?? '') . '</strong> vào Ví ưu đãi.</li>';
            continue;
        }
        $handed = $grant['status'] === 'handed_over';
        $html .= '<li><strong>' . e($snap['title'] ?? 'Quà nhận tại quán') . '</strong>';
        if (!empty($snap['note'])) {
            $html .= '<br><small>' . e($snap['note']) . '</small>';
        }
        if (!empty($snap['partner_code']) && ($admin || !empty($snap['show_code']))) {
            $html .= '<br><small>Mã: <code>' . e($snap['partner_code']) . '</code></small>';
        }
        $html .= '<br><small>' . ($handed ? '✓ Đã nhận quà' : 'Nhận tại quán, đưa đơn này cho nhân viên') . ' · mã ' . e($grant['code']) . '</small>';
        if ($admin && !$handed) {
            $html .= '<form method="post" class="inline-form">' . csrf_field();
            $html .= '<input type="hidden" name="action" value="voucher_handover">';
            $html .= '<input type="hidden" name="grant_id" value="' . (int)$grant['id'] . '">';
            $html .= '<button class="btn" type="submit">Đã phát quà</button></form>';
        }
        $html .= '</li>';
    }
    return $html . '</ul></section>';
}

/** Nhân viên xác nhận đã phát quà nhận tại quán. Ném InvalidArgumentException nếu không có quà đang chờ. */
function voucher_handover_grant(int $orderId, int $grantId, int $adminId): void
{
    $st = db()->prepare("UPDATE voucher_reward_grants SET status = 'handed_over', handed_at = NOW(), handed_by = ? WHERE id = ? AND order_id = ? AND kind = 'pickup_gift' AND status = 'pending'");
    $st->execute([$adminId, $grantId, $orderId]);
    if ($st->rowCount() !== 1) {
        throw new InvalidArgumentException('voucher_handover_missing');
    }
}

/** Hủy đơn: thu hồi quà chưa dùng (voucher đã tặng vào ví chưa dùng, quà nhận tại quán chưa phát). Quà đã phát giữ nguyên. */
function voucher_reward_grants_cancel(int $orderId): void
{
    $pdo = db();
    $st = $pdo->prepare("SELECT id, kind, member_id, snapshot, status FROM voucher_reward_grants WHERE order_id = ? AND status IN ('pending','granted') FOR UPDATE");
    $st->execute([$orderId]);
    foreach ($st->fetchAll() as $grant) {
        if ($grant['kind'] === 'voucher' && $grant['member_id']) {
            $snap = json_decode((string)$grant['snapshot'], true) ?: [];
            $pdo->prepare("UPDATE voucher_assignments SET status = 'revoked' WHERE voucher_id = ? AND member_id = ? AND status = 'granted'")
                ->execute([(int)($snap['voucher_id'] ?? 0), (int)$grant['member_id']]);
        }
        $pdo->prepare("UPDATE voucher_reward_grants SET status = 'cancelled' WHERE id = ?")->execute([(int)$grant['id']]);
    }
}
