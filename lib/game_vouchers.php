<?php
/**
 * Mã thưởng mini-game lưu trong các bảng voucher (thay cho bảng customer_coupons và game_coupon_details cũ).
 *
 * Mỗi lần khách trúng thưởng tạo 3 dòng, cùng một transaction với lúc trúng:
 *   vouchers             1 dòng type = game_coupon, code GAME-xxxx, value = số tiền, total_quota = 1, end_at = hạn dùng (NULL = không hạn)
 *   voucher_rewards      1 dòng kind = game_prize, config = reward_json (chỉ có với thưởng trúng từ bảng ghép hình; mã cũ fixed_drink không có)
 *   voucher_assignments  1 dòng member_id = NULL, wallet_token = token ví game, source = game, status = granted
 * Dùng mã: voucher_assignments.status = used + 1 dòng voucher_uses + vouchers.used_count + 1 (hgv_use).
 *
 * Loại game_coupon không có logic trong voucher_type_logic(), nên khách không nhập được mã này ở ô "Mã giảm giá" của voucher;
 * mã chỉ áp qua luồng coupon của mini-game (coupon_record() trong lib/helpers.php). Trang quản lý mã voucher cũng không liệt kê loại này.
 */

/**
 * Phần SELECT ... FROM ... JOIN dùng chung, trả cột giống bảng customer_coupons cũ để code gọi ít phải đổi:
 *   id (id voucher), code, coupon_type (game_reward khi có phần thưởng, ngược lại fixed_drink), amount, reward_json, expires_at,
 *   wallet_token, used_order_id (NULL = chưa dùng), used_at, created_at.
 * Ghép thêm điều kiện bằng WHERE ở phía gọi.
 */
function hgv_select_sql(): string
{
    return "SELECT v.id, v.code, IF(r.id IS NULL, 'fixed_drink', 'game_reward') AS coupon_type, v.value AS amount,
                   r.config AS reward_json, v.end_at AS expires_at, a.wallet_token,
                   IF(a.status = 'used', u.order_id, NULL) AS used_order_id, a.used_at, a.created_at
            FROM voucher_assignments a
            JOIN vouchers v ON v.id = a.voucher_id AND v.type = 'game_coupon'
            LEFT JOIN voucher_rewards r ON r.voucher_id = v.id AND r.kind = 'game_prize'
            LEFT JOIN voucher_uses u ON u.voucher_id = v.id AND u.status = 'redeemed' ";
}

/** Mã này đã có trong bảng vouchers chưa (dùng để sinh mã không trùng). */
function hgv_code_exists(string $code): bool
{
    $st = db()->prepare('SELECT COUNT(*) FROM vouchers WHERE code = ?');
    $st->execute([$code]);
    return (int)$st->fetchColumn() > 0;
}

/**
 * Tạo mã thưởng cho ví game $token.
 *   $expiresAt  'Y-m-d H:i:s' giờ Việt Nam, hoặc null nếu không hết hạn
 *   $reward     reward_json của thưởng trúng, hoặc null với mã giảm tiền cũ (fixed_drink)
 * Phải gọi trong transaction của nơi gọi. Trả id voucher vừa tạo.
 */
function hgv_issue(string $token, string $code, int $amount, ?string $expiresAt, ?array $reward): int
{
    $pdo = db();
    $sql = "INSERT INTO vouchers (code, type, value, min_order, total_quota, per_user_limit, audience, stackable, start_at, end_at, status)
            VALUES (?, 'game_coupon', ?, 0, 1, 1, 'assigned', 0, NOW(), ?, 'running')";
    $pdo->prepare($sql)->execute([$code, max(1, $amount), $expiresAt]);
    $voucherId = (int)$pdo->lastInsertId();
    if ($reward !== null) {
        $json = json_encode($reward, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        $pdo->prepare("INSERT INTO voucher_rewards (voucher_id, kind, qty, config) VALUES (?, 'game_prize', 1, ?)")->execute([$voucherId, $json]);
    }
    $pdo->prepare("INSERT INTO voucher_assignments (voucher_id, member_id, source, wallet_token) VALUES (?, NULL, 'game', ?)")->execute([$voucherId, $token]);
    return $voucherId;
}

/**
 * Đánh dấu mã đã dùng cho đơn $orderId. Trả false nếu mã không thuộc ví $token, đã dùng hoặc đã hết hạn.
 * Ghi voucher_uses theo số liệu của đơn (khách thành viên lấy từ orders.member_id).
 */
function hgv_use(string $code, string $token, int $orderId): bool
{
    $pdo = db();
    $sql = "UPDATE voucher_assignments a
            JOIN vouchers v ON v.id = a.voucher_id AND v.type = 'game_coupon'
            SET a.status = 'used', a.used_at = NOW()
            WHERE v.code = ? AND a.wallet_token = ? AND a.status = 'granted' AND (v.end_at IS NULL OR v.end_at > NOW())";
    $st = $pdo->prepare($sql);
    $st->execute([$code, $token]);
    if ($st->rowCount() !== 1) {
        return false;
    }
    $st = $pdo->prepare('SELECT id, code FROM vouchers WHERE code = ?');
    $st->execute([$code]);
    $voucher = $st->fetch();
    $st = $pdo->prepare('SELECT member_id, subtotal_amount, discount_amount FROM orders WHERE id = ?');
    $st->execute([$orderId]);
    $order = $st->fetch();
    if (!$voucher || !$order) {
        return false;
    }
    $subtotal = max(0, (int)round((float)$order['subtotal_amount']));
    $discount = min($subtotal, max(0, (int)round((float)$order['discount_amount'])));
    $snapshot = json_encode(['v' => 1, 'code' => $voucher['code'], 'type' => 'game_coupon', 'source' => 'game'], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    $pdo->prepare("INSERT INTO voucher_uses (voucher_id, voucher_code, member_id, order_id, order_amount, discount_amount, status, used_at, voucher_snapshot)
                   VALUES (?, ?, ?, ?, ?, ?, 'redeemed', NOW(), ?)")
        ->execute([(int)$voucher['id'], $voucher['code'], $order['member_id'] !== null ? (int)$order['member_id'] : null, $orderId, $subtotal, $discount, $snapshot]);
    $pdo->prepare('UPDATE vouchers SET used_count = used_count + 1 WHERE id = ?')->execute([(int)$voucher['id']]);
    return true;
}
