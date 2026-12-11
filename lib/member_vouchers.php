<?php
/** Tab "Mã voucher" ở trang tài khoản thành viên: mã của khách và ưu đãi chung đang chạy. */

/** Mã còn lượt cho khách này không (không xét giỏ hàng). */
function hym_voucher_has_use_left(array $voucher, int $memberId): bool
{
    if ($voucher['total_quota'] !== null && (int)$voucher['used_count'] >= (int)$voucher['total_quota']) {
        return false;
    }
    if ($voucher['audience'] === 'all') {
        return true;
    }
    return voucher_member_use_count((int)$voucher['id'], $memberId) < (int)$voucher['per_user_limit'];
}

/**
 * Trả ['wallet' => mã được tặng, 'system' => ưu đãi chung, 'subtotal', 'promo', 'has_cart'].
 * Mỗi mã kèm 'check' theo giỏ hiện tại (xem voucher_cart_lists).
 */
function hym_voucher_data(int $memberId): array
{
    $cart = $_SESSION['cart'] ?? [];
    $summary = cart_coupon_summary($cart);
    $subtotal = (int)round(cart_subtotal($cart));
    $promo = (int)round((float)($summary['promo_discount'] ?? 0));
    $applied = array_values(array_filter($summary['vouchers'] ?? [], fn($entry) => !empty($entry['ok'])));

    $lists = voucher_cart_lists($memberId, $subtotal, $promo, $applied);
    $usable = fn(array $voucher) => hym_voucher_has_use_left($voucher, $memberId);
    $wallet = array_values(array_filter($lists['wallet'], $usable));
    $walletIds = array_column($wallet, 'id');
    $system = array_values(array_filter(
        $lists['system'],
        fn(array $voucher) => $usable($voucher) && !in_array($voucher['id'], $walletIds, true)
    ));

    return [
        'wallet' => $wallet,
        'system' => $system,
        'subtotal' => $subtotal,
        'promo' => $promo,
        'has_cart' => $cart !== [],
    ];
}

/** Một thẻ mã. Giỏ trống thì dẫn khách đi đặt món, có giỏ thì áp mã luôn. */
function hym_voucher_card(array $voucher, array $data): string
{
    [, $lead, $big] = voucher_public_headline($voucher);
    $expiry = $voucher['end_at'] === null
        ? mt('member_voucher_no_expiry')
        : mt('member_voucher_expiry', ['date' => voucher_public_time($voucher['end_at'], 'd/m/Y H:i')]);

    ob_start(); ?>
    <article class="hym-voucher">
      <div class="hym-voucher-stub">
        <strong><?= e(voucher_public_stub($voucher)) ?></strong>
        <span><?= e(voucher_public_stub_caption($voucher)) ?></span>
      </div>
      <div class="hym-voucher-body">
        <h3><?= e($lead . ' ' . $big) ?></h3>
        <p class="hym-voucher-sub"><?= e(voucher_public_subtitle($voucher)) ?></p>
        <p class="hym-voucher-meta"><code><?= e($voucher['code']) ?></code><span><?= e($expiry) ?></span></p>
        <details class="hym-voucher-cond">
          <summary><?= e(mt('member_voucher_terms')) ?></summary>
          <ul>
            <?php foreach (voucher_public_conditions($voucher) as $line): ?>
              <li><?= e($line) ?></li>
            <?php endforeach; ?>
          </ul>
        </details>
        <?php if (!$data['has_cart']): ?>
          <a class="hym-voucher-use" href="<?= e(base_url('index.php')) ?>"><?= e(mt('member_voucher_order_now')) ?></a>
        <?php elseif ($voucher['check']['ok']): ?>
          <form method="post" action="<?= e(base_url('actions/apply_voucher.php')) ?>">
            <?= csrf_field() ?>
            <button class="hym-voucher-use" type="submit" name="pick_code" value="<?= e($voucher['code']) ?>"><?= e(mt('member_reward_use')) ?></button>
          </form>
        <?php else: ?>
          <p class="hym-voucher-why"><?= e(voucher_public_hint($voucher, $voucher['check'], $data['subtotal'], $data['promo'])) ?></p>
        <?php endif; ?>
      </div>
    </article>
    <?php return (string)ob_get_clean();
}
