<?php
require __DIR__ . '/lib/bootstrap.php';
require __DIR__ . '/lib/layout.php';
require_once __DIR__ . '/lib/promotion_views.php';
require_once __DIR__ . '/lib/cart_lines.php';
hcgs_guard_cart();
// Giỏ trong session có thể đã cũ: bỏ món ngừng bán và cập nhật giá trước khi tính ưu đãi.
require_once __DIR__ . '/lib/customer_checkout.php';
cart_sync_catalog();

// Ưu đãi được chọn sẵn phải được lưu trước khi tính tiền.
promotion_cart_autoselect($_SESSION['cart'] ?? []);
if (!promotion_cart_choice()['valid']) {
  clear_coupon();
  $_SESSION['coupon_error'] = pt('selection_changed');
}
$cart = $_SESSION['cart'] ?? [];
// Vòng quay mở được ngay ở giỏ: đủ số ly thì dựng sẵn popup, nút "Chơi ngay" lưu ưu đãi rồi mở.
$wheelReady = false;
$wheel = null;
if ($cart && ($_GET['tab'] ?? '') !== 'group' && wheel_game_enabled() && !(function_exists('voucher_exclusive_codes') && voucher_exclusive_codes() !== [])) {
  require_once __DIR__ . '/lib/mini_game_spin.php';
  try {
    hms_schema();
    $wheelDrinks = promotion_game_qty($cart);
    $wheelChances = game_chances_for_drink_qty($wheelDrinks);
    $wheelReady = $wheelChances > 0 && count(hms_pickable_segments()) >= 2;
    if ($wheelReady) {
      $wheelMember = hym_current_member();
      hms_guest_token(true);
      $wheelSession = hms_find_session($wheelMember ? (int)$wheelMember['id'] : null, hms_guest_token(), '');
      $wheelResults = hms_plays($wheelSession, $wheelChances);
      $wheel = [
        'group' => '',
        'qty' => $wheelDrinks,
        'chances' => $wheelChances,
        'results' => $wheelResults,
        'remaining' => max(0, $wheelChances - count($wheelResults)),
      ];
    }
  } catch (Throwable $e) {
    error_log('[cart] wheel unavailable: ' . $e->getMessage());
    $wheelReady = false;
    $wheel = null;
  }
}
front_header(t('cart'));
$comboState = hcc_state($cart);
$coupon = cart_coupon_summary();
$couponMsg = $_SESSION['coupon_message'] ?? '';
$couponErr = $_SESSION['coupon_error'] ?? '';
$gameFlash = $_SESSION['hcgs_flash'] ?? '';
unset($_SESSION['coupon_message'], $_SESSION['coupon_error'], $_SESSION['hcgs_flash']);
// Groups this device joined, same list as group/ "Nhóm của tôi".
$myRooms = [];
try {
  $device = hyg_device();
  if ($device !== '') $myRooms = hyg_all('SELECT r.public_id,r.title,r.status,r.expires_at FROM group_rooms r JOIN group_members m ON m.room_id=r.id WHERE m.device_hash=? ORDER BY r.id DESC LIMIT 20', [$device]);
} catch (Throwable $e) {
  $myRooms = [];
}
// Chỉ giữ các đơn nhóm đang chọn món hoặc chờ gửi đơn.
$activeRooms = [];
foreach ($myRooms as $room) {
  if (in_array($room['status'], ['open', 'locked'], true) && strtotime($room['expires_at']) > time()) {
    $activeRooms[] = $room;
  }
}
// Trang giỏ chia 2 tab: giỏ cá nhân (mặc định) và giỏ nhóm (?tab=group).
$cartTab = ($_GET['tab'] ?? '') === 'group' ? 'group' : 'personal';
?>
<?php if ($gameFlash): ?><div class="alert danger" role="alert"><?= e($gameFlash) ?></div><?php endif; ?>
<?= cart_notice_html() ?>
<!-- <div class="section-head">
  <div><span class="eyebrow"><?= e(t('your_order')) ?></span>
    <h1><?= e(t('cart')) ?></h1>
  </div>
</div> -->
<nav class="cart-tabs" aria-label="<?= e(t('cart')) ?>">
  <a class="cart-tab<?= $cartTab === 'personal' ? ' is-active' : '' ?>" href="<?= e(base_url('cart.php')) ?>" <?= $cartTab === 'personal' ? ' aria-current="page"' : '' ?>><?= e(t('cart_tab_personal')) ?></a>
  <a class="cart-tab<?= $cartTab === 'group' ? ' is-active' : '' ?>" href="<?= e(base_url('cart.php?tab=group')) ?>" <?= $cartTab === 'group' ? ' aria-current="page"' : '' ?>>
    <?= e(t('cart_tab_group')) ?>
    <?php if ($activeRooms): ?><span class="cart-tab-count"><?= count($activeRooms) ?></span><?php endif; ?>
  </a>
</nav>
<?php if ($cartTab === 'group'): ?>
  <?php
  // Already inside a group order (still choosing drinks, or closed and waiting to be sent): starting another one is locked.
  $inGroupOrder = hyg_has_live_group();
  ?>
  <section class="hyg-entry<?= $inGroupOrder ? ' is-locked' : '' ?>">
    <div><strong><?= e(gt('share_cart')) ?></strong>
      <p><?= e(gt('copy_hint')) ?></p>
    </div>
    <?php if ($inGroupOrder): ?>
      <button type="button" class="btn primary" disabled aria-disabled="true"><?= e(gt('create')) ?></button>
    <?php else: ?>
      <a class="btn primary" href="<?= e(hym_login_gate_url('group')) ?>"><?= e(gt('create')) ?></a>
    <?php endif; ?>
  </section>
  <section class="hyg-card">
    <h2><?= e(gt('my_groups')) ?></h2>
    <?php if (!$activeRooms): ?><p class="hyg-muted"><?= e(gt('no_groups')) ?></p><?php endif; ?>
    <div class="hyg-room-list">
      <?php foreach ($activeRooms as $room):
        $s = $room['status'];
        // A locked group that is ready to send (this device is the host, every payment confirmed) opens the
        // "send order" form directly. checkout.php shows an error page for a group that is not ready, so any
        // other group keeps the room page, which explains what is still missing.
        $roomUrl = hyg_room_url($room['public_id']);
        $readyToSend = false;
        if ($s === 'locked') {
          try {
            hyg_checkout((string) $room['public_id']);
            $roomUrl = base_url('checkout.php?group=' . rawurlencode((string) $room['public_id']));
            $readyToSend = true;
          } catch (Throwable $notReady) {
            // Not the host, payments unconfirmed, empty room… (or any lookup error): keep the room page.
          }
        }
      ?>
        <a class="hyg-room-link<?= $readyToSend ? ' is-ready' : '' ?>" href="<?= e($roomUrl) ?>">
          <strong><?= e($room['title']) ?></strong>
          <span class="hyg-room-meta">
            <span class="hyg-status is-<?= e($s) ?>"><?= e(gt($s)) ?></span>
            <span class="hyg-room-cta"><?= e(gt($readyToSend ? 'room_cta_send' : 'room_cta_open')) ?> ›</span>
          </span>
        </a>
      <?php endforeach; ?>
    </div>
  </section>
<?php elseif (!$cart): ?>
  <div class="empty">
    <h2><?= e(t('cart_empty')) ?></h2>
    <p><?= e(t('cart_empty_desc')) ?></p><a class="btn primary" href="<?= e(base_url('index.php')) ?>"><?= e(t('return_menu')) ?></a>
  </div>
<?php else: ?>
  <?php // Màn hình lớn chia 2 cột: món, ưu đãi, mã giảm giá bên trái; tóm tắt tiền bên phải. ?>
  <div class="cart-columns">
  <div class="cart-column">
  <form method="post" action="<?= e(base_url('actions/update_cart.php')) ?>" data-cart-qty-form data-saved-message="<?= e(t('cart_updated')) ?>">
    <?= csrf_field() ?>
    <?= cart_lines_view($cart, $comboState, promotion_game_qty($cart)) ?>
    <?php // Số lượng tự lưu bằng assets/js/cart-auto-update.js; nút này chỉ còn cho trình duyệt tắt JavaScript. 
    ?>
    <noscript>
      <div class="cart-actions"><button class="btn" type="submit"><?= e(t('update_cart')) ?></button></div>
      <style>
        .cart-line.is-extra {
          display: grid !important
        }

        .cart-lines-more {
          display: none !important
        }
      </style>
    </noscript>
  </form>

  <?php if ($couponMsg): ?><div class="alert success" role="status" data-coupon-flash><?= e($couponMsg) ?></div><?php endif; ?>
  <?php if ($couponErr): ?><div class="alert danger" role="alert" data-coupon-flash><?= e($couponErr) ?></div><?php endif; ?>
  <?= promotion_selector(promotion_cart_choice($cart), ['open_game' => $wheelReady]) ?>
  <?php if (promotion_cart_mode() === 'reward' && (float)$coupon['discount'] <= 0): ?><p class="promotion-help" role="status"><?= e(pt('reward_no_discount')) ?></p><?php endif; ?>

  <?php $combosReady = hcc_all_complete($cart); ?>
  <?php if (!$combosReady): ?><p class="alert danger" role="status"><?= e(hcc_t('need_drinks')) ?></p><?php endif; ?>
  </div>
  <?php
  // Thanh tổng tiền dính đáy: đơn giá, giảm giá (bấm để xem chi tiết) và nút đặt hàng kèm số ly.
  $barSubtotal = cart_subtotal();
  $barTotal = cart_total();
  $barDiscount = max(0, $barSubtotal - $barTotal);
  $barCups = promotion_game_qty($cart);
  $promoDiscount = (float)($coupon['promo_discount'] ?? $coupon['discount']); /* VOUCHER-TEMP: tách dòng ưu đãi và dòng mã giảm giá */
  $voucherLines = function_exists('voucher_summary_lines') ? voucher_summary_lines($coupon) : '';
  $barHasGift = !empty($coupon['voucher_gifts']) || !empty($coupon['voucher_extras']);

  // Quà đã quay từ vòng quay: tính giống trang đặt hàng, ở đây chỉ để hiển thị, chưa ghi gì.
  $wheelPrizes = [];
  $wheelItems = [];
  $wheelChoices = '';
  if ($wheelReady && promotion_cart_mode() === 'draw' && $promoDiscount <= 0) {
    try {
      $wheelQuote = hms_quote(
        $wheelMember ? (int)$wheelMember['id'] : null,
        hms_guest_token(),
        '',
        $cart,
        (int)round($barSubtotal),
        (int)round($barTotal)
      );
      $wheelPrizes = $wheelQuote['prizes'];
      $barTotal = max(0, $barTotal - $wheelQuote['discount']);
      $barDiscount = max(0, $barSubtotal - $barTotal);
      $wheelItems = hms_gift_items($wheelQuote, false);
      $wheelChoices = hms_choices_html($wheelQuote);
      if ($wheelItems || $wheelChoices !== '') {
        $barHasGift = true;
      }
      foreach ($wheelPrizes as $prize) {
        if ($prize['gifts']) {
          $barHasGift = true;
        }
      }
    } catch (Throwable $e) {
      error_log('[cart] wheel quote unavailable: ' . $e->getMessage());
    }
  }
  ?>
  <aside class="cart-column cart-aside">
  <div class="cart-bar">
    <h2 class="cart-bar-title"><?= e(t('cart_bar_summary')) ?></h2>
    <div class="cart-bar-row">
      <span><?= e(t('cart_bar_subtotal')) ?>:</span>
      <strong><?= e(currency()) ?><?= money($barSubtotal) ?></strong>
    </div>
    <details class="cart-bar-discount">
      <summary class="cart-bar-row">
        <span><?= e(t('cart_bar_discount')) ?>:</span>
        <strong class="cart-bar-pill"><?= $barDiscount > 0 ? '-' : '' ?><?= e(currency()) ?><?= money($barDiscount) ?><?= $barHasGift ? ' 🎁' : '' ?> <i aria-hidden="true">›</i></strong>
      </summary>
      <div class="cart-bar-detail">
        <?php if ($promoDiscount > 0): ?>
          <div class="vs-line"><span class="vs-label"><?= e(t('coupon_discount')) ?><?php if ($coupon['code']): ?> · <?= e($coupon['code']) ?><?php endif; ?></span><strong class="vs-val is-minus">-<?= e(currency()) ?><?= money($promoDiscount) ?></strong></div>
        <?php endif; ?>
        <?= $voucherLines ?>
        <?php foreach ($wheelPrizes as $prize): ?>
          <?php if ($prize['discount'] > 0): ?>
            <div class="vs-line">
              <span class="vs-label">🎡 <?= e($prize['name']) ?></span>
              <strong class="vs-val is-minus">-<?= e(currency()) ?><?= money($prize['discount']) ?></strong>
            </div>
          <?php endif; ?>
          <?php foreach ($prize['gifts'] as $gift): ?>
            <div class="vs-line">
              <span class="vs-label">🎁 <?= e($gift['title']) ?> <em class="vs-qty">× <?= (int)$gift['qty'] ?></em></span>
              <strong class="vs-val is-badge"><?= e(currency()) ?>0</strong>
            </div>
          <?php endforeach; ?>
        <?php endforeach; ?>
        <?php foreach ($wheelItems as $item): ?>
          <div class="vs-line">
            <span class="vs-label">🎁 <?= e($item['name']) ?> <em class="vs-qty">× <?= (int)$item['qty'] ?></em></span>
            <strong class="vs-val is-badge"><?= e(currency()) ?>0</strong>
          </div>
        <?php endforeach; ?>
        <?= $wheelChoices ?>
        <?php if ($promoDiscount <= 0 && $voucherLines === '' && !$wheelPrizes): ?><p><?= e(t('cart_bar_no_discount')) ?></p><?php endif; ?>
      </div>
    </details>
    <?php // Máy tính: dòng tổng riêng. Điện thoại: tổng nằm trên nút. ?>
    <div class="cart-bar-row cart-bar-sum">
      <span><?= e(t('cart_bar_total')) ?>:</span>
      <strong><?= e(currency()) ?><?= money($barTotal) ?></strong>
    </div>
    <button class="cart-bar-pay" type="submit" form="cart-promotion-selector" name="continue_to_checkout" value="1" <?= $combosReady ? '' : 'disabled aria-disabled="true"' ?>>
      <span><?= e(t('cart_bar_pay')) ?><?php if ($barCups > 0): ?> - <?= $barCups ?> <?= e(t('cart_bar_cups')) ?><?php endif; ?></span>
      <span class="cart-bar-total"><?= e(currency()) ?><?= money($barTotal) ?> <i aria-hidden="true">→</i></span>
    </button>
  </div>
  </aside>
  </div>
<?php endif; ?>

<?php if ($wheel): ?>
  <dialog id="minigameModal" class="wheel-dialog" tabindex="-1">
    <?php require __DIR__ . '/minigame/wheel.php'; ?>
  </dialog>
<?php endif; ?>

<?php // Nạp sẵn cả khi chưa đủ ly: giỏ tự cập nhật không chạy lại thẻ <script> nằm trong phần được thay. 
?>
<?php if (wheel_game_enabled()): ?>
  <script src="<?= e(base_url('minigame/assets/wheel.js?v=10')) ?>" defer></script>
  <script src="<?= e(base_url('assets/js/cart-wheel.js?v=4')) ?>" defer></script>
  <script src="<?= e(base_url('assets/js/wheel-gift-pick.js?v=1')) ?>" defer></script>
<?php endif; ?>

<script src="<?= e(base_url('assets/js/cart-auto-update.js?v=5.1')) ?>" defer></script>

<!-- Footer website -->
<?php front_footer(); ?>