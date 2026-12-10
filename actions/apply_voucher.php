<?php
// VOUCHER-TEMP: khách thêm / bỏ mã giảm giá ở giỏ hàng. Mã lưu ở session riêng, dùng cùng lúc với ưu đãi.
// Một đơn tối đa voucher_max_per_order() mã (admin nhập); luật dùng chung xem voucher_stack_error().
require __DIR__ . '/../lib/bootstrap.php';
require_once __DIR__ . '/../lib/promotion_views.php';
if ($_SERVER['REQUEST_METHOD'] !== 'POST') exit;
verify_csrf();

// Đơn nhóm gửi thêm group_id: mã lưu theo phòng, chỉ trưởng nhóm áp / bỏ khi phòng còn đang chọn món.
$groupId = (string)($_POST['group_id'] ?? '');
$cart = $_SESSION['cart'] ?? [];
$backUrl = base_url('cart.php');
if ($groupId !== '') {
    try {
        $groupId = hyg_code($groupId);
        $room = hyg_room($groupId);
        hyg_require_host($room);
        hcgs_guard_group($groupId);
        hyg_open($room);
        $cart = hyg_cart($room, false);
    } catch (GroupOrderError $e) {
        $_SESSION['hyg_message'] = gt($e->getMessage());
        redirect(base_url('group/'));
    }
    $backUrl = hyg_room_url($groupId);
    $GLOBALS['voucher_scope'] = $groupId;
} else {
    hcgs_guard_cart();
}
/** Tính lại giỏ đang xét (giỏ cá nhân hoặc giỏ của phòng nhóm). */
$summarize = function () use ($groupId, &$cart): array {
    return $groupId !== '' ? hyg_coupon(hyg_room($groupId), $cart, false) : cart_coupon_summary($cart);
};

$codes = voucher_session_codes();

if (($_POST['action'] ?? 'apply') === 'remove') {
    // Bấm "Bỏ mã" ở một mã thì gửi remove_code; không có thì bỏ hết.
    $removeCode = voucher_normalize_code($_POST['remove_code'] ?? '');
    if ($removeCode === '') {
        voucher_clear_session();
    } else {
        voucher_session_set_codes(array_filter($codes, fn($code) => $code !== $removeCode));
        voucher_picks_clear($removeCode);
    }
    $_SESSION['coupon_message'] = 'Đã bỏ mã giảm giá.';
    redirect($backUrl);
}

// Khách chọn quà tặng của mã (phần thưởng cách "Khách chọn"): kiểm lại ở server, chỉ nhận món nằm trong danh sách của mã.
if (($_POST['action'] ?? '') === 'pick_gift') {
    $pickFor = voucher_normalize_code($_POST['pick_for'] ?? '');
    $voucher = $pickFor !== '' && in_array($pickFor, $codes, true) ? voucher_find($pickFor) : null;
    $picks = is_array($_POST['picks'] ?? null) ? $_POST['picks'] : [];
    if ($voucher && voucher_gift_picks_save($voucher, $picks, $cart)) {
        $_SESSION['coupon_message'] = 'Đã chọn quà tặng của mã ' . $pickFor . '.';
    } else {
        $_SESSION['coupon_error'] = 'Lựa chọn quà chưa hợp lệ, hãy chọn lại.';
    }
    redirect($backUrl);
}

// Bấm "Dùng" ở Ví ưu đãi / Hệ thống gửi pick_code; bấm "Áp dụng" gửi mã khách gõ.
$code = (string)($_POST['pick_code'] ?? '');
if ($code === '') {
    $code = (string)($_POST['voucher_code'] ?? '');
}
$code = voucher_normalize_code($code);
if ($code === '') {
    $_SESSION['coupon_error'] = voucher_error_text('voucher_invalid');
    redirect($backUrl);
}
if (in_array($code, $codes, true)) {
    $_SESSION['coupon_error'] = voucher_error_text('voucher_already_applied');
    redirect($backUrl);
}

// Thêm thử mã vào cuối danh sách rồi tính lại giỏ: cùng một chỗ kiểm tra điều kiện, dùng chung và tiền giảm.
voucher_session_set_codes(array_merge($codes, [$code]));
$summary = $summarize();
$entry = null;
foreach ($summary['vouchers'] as $row) {
    if ($row['code'] === $code) {
        $entry = $row;
    }
}
if ($entry === null || !$entry['ok']) {
    voucher_session_set_codes($codes);
    $_SESSION['coupon_error'] = voucher_error_text($entry['error'] ?? 'voucher_stack_limit');
    redirect($backUrl);
}

if ((int)$entry['discount'] > 0) {
    $_SESSION['coupon_message'] = 'Đã áp dụng mã ' . $code . ': giảm ' . currency() . money($entry['discount']) . '.';
} else {
    $_SESSION['coupon_message'] = 'Đã áp dụng mã ' . $code . '.' . (!empty($entry['pending']) ? ' Hãy chọn quà tặng bên dưới.' : ' Bạn được tặng quà kèm đơn hàng.');
}
redirect($backUrl);
