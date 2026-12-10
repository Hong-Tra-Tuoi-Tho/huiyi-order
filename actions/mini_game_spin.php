<?php
require __DIR__ . '/../lib/bootstrap.php';
require_once __DIR__ . '/../lib/promotion_views.php';
require_once __DIR__ . '/../lib/mini_game_spin.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');
try {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        hms_fail('method_not_allowed', 405);
    }
    $raw = file_get_contents('php://input', false, null, 0, 16385);
    if ($raw === false || strlen($raw) > 16384) {
        hms_fail('invalid_request');
    }
    $data = json_decode($raw, true, 16);
    if (!is_array($data)) {
        hms_fail('invalid_request');
    }
    $expected = $_SESSION['_csrf'] ?? null;
    $given = $data['csrf'] ?? null;
    if (!is_string($expected) || $expected === '' || !is_string($given) || !hash_equals($expected, $given)) {
        hms_fail('csrf_expired', 419);
    }
    hms_schema();

    // Số ly đếm từ giỏ ở server, không nhận từ trình duyệt.
    $group = $data['group'] ?? '';
    if ($group !== '') {
        $groupId = hyg_code($group);
        $room = hyg_room($groupId);
        hyg_require_host($room);
        if ($room['status'] === 'open') {
            // Quay ngay ở phòng nhóm khi còn đang chọn món, như quay ở giỏ cá nhân.
            hyg_open($room);
            $cart = hyg_cart($room, false);
            $choice = promotion_room_choice($room, $cart);
            $summary = hyg_coupon($room, $cart, false);
        } else {
            $checkout = hyg_checkout($groupId);
            if ($checkout['already']) {
                hms_fail('no_chances', 409);
            }
            $cart = $checkout['cart'];
            $choice = promotion_room_choice($checkout['room'], $cart);
            $summary = $checkout['coupon'];
        }
    } else {
        $groupId = '';
        $cart = $_SESSION['cart'] ?? [];
        $choice = promotion_cart_choice($cart);
        $summary = cart_coupon_summary($cart);
    }
    if ($choice['mode'] !== 'draw' || (float)($summary['promo_discount'] ?? $summary['discount']) > 0) {
        hms_fail('promotion_not_selected', 409);
    }

    $member = hym_current_member();
    $result = hms_spin($member ? (int)$member['id'] : null, hms_guest_token(true), $groupId, promotion_game_qty($cart));
    echo json_encode(['ok' => true] + $result, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
} catch (MiniGameSpinException $exception) {
    http_response_code($exception->httpStatus);
    echo json_encode(['ok' => false, 'error' => $exception->getMessage()], JSON_UNESCAPED_UNICODE);
} catch (Throwable $exception) {
    error_log('[mini-game-spin] Request failed: ' . get_class($exception) . ': ' . $exception->getMessage());
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'unavailable']);
}
