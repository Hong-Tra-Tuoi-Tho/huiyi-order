<?php

/** Shared customer copy and views. Selection and award ownership are validated by the server. */
function pt(string $key, array $vars = []): string
{
  static $texts = [
    'zh' => [
      'title' => '優惠與小遊戲',
      'buy_more' => '加購',
      'play_now' => '立即玩',
      'draw_row' => '購買{cups}杯飲料可玩1次小遊戲',
      'choose_one' => '每筆訂單僅選一種優惠。使用優惠券不會取得本次抽獎機會。',
      'none' => '不使用優惠',
      'none_hint' => '本次不折抵金額，也不累積抽獎機會。',
      'buy4get1' => '買4送1',
      'buy4get1_hint' => '每滿5杯飲品，折抵1杯飲品本體，不含加料。',
      'draw' => '買{cups}抽獎',
      'draw_hint' => '單筆訂單每滿{cups}杯飲品可獲1次抽獎機會：{cups}杯1次、{cups2}杯2次，完成訂單後發放。杯數不跨單累計，不折抵本次金額。',
      'reward' => '獎項序號',
      'reward_hint' => '使用已取得的獎項序號，依券面條件折抵，不累積本次抽獎機會。',
      'reward_no_discount' => '尚未符合券面商品、杯數或金額條件，請調整購物車；獎項券會保留。',
      'reward_code' => '獎項序號',
      'reward_code_hint' => '選擇「獎項序號」時，請填寫或選取可用序號。',
      'reward_code_placeholder' => '輸入獎項序號',
      'apply' => '套用優惠',
      'selected' => '已選擇',
      'selection_saved' => '已更新本次優惠。',
      'selection_changed' => '本次優惠已變更，請返回購物車重新確認。',
      'selection_unavailable' => '此優惠目前無法使用，請重新選擇。',
      'no_draw' => '本次不累積抽獎機會。',
      'draw_ready' => '完成此訂單可獲 {chances} 次抽獎機會。',
      'draw_progress' => '目前 {qty} / {cups} 杯飲品。',
      'host_discount_note' => '團主需有自己的訂購或墊付款，才能使用買4送1或獎項序號；仍可選買10抽獎。',
      'buy4_unavailable' => '目前未提供買4送1優惠。',
      'buy4_need_qty' => '需滿 {min} 杯飲品才可使用（目前 {qty} 杯）。',
      'draw_unavailable' => '目前未提供買{cups}抽獎優惠。',
      'frozen' => '已截止收單，本次優惠與付款金額已固定。',
      'member_saved' => '抽獎機會與獎項券會保存在你的會員帳號。',
      'guest_saved' => '抽獎機會與獎項券保存在目前的瀏覽器。登入會員後可在會員頁查看與使用。',
      'view_member_rewards' => '查看會員獎項券',
    ],
    'vi' => [
      'title' => 'Ưu đãi & Mini Game',
      'buy_more' => 'Mua thêm',
      'play_now' => 'Chơi ngay',
      'draw_row' => 'Mua {cups} ly nước được 1 lượt chơi Mini-game',
      'choose_one' => 'Mỗi đơn chỉ chọn một ưu đãi. Dùng mã ưu đãi sẽ không nhận lượt rút thưởng cho đơn này.',
      'none' => 'Không dùng ưu đãi',
      'none_hint' => 'Không giảm giá và không tích lượt rút thưởng cho đơn này.',
      'buy4get1' => 'Mua 4 tặng 1',
      'buy4get1_hint' => 'Cứ đủ 5 ly đồ uống, giảm giá 1 ly đồ uống, không gồm topping.',
      'draw' => 'Mua {cups} nhận lượt rút thưởng',
      'draw_hint' => 'Mỗi {cups} ly trong cùng một đơn nhận 1 lượt rút thưởng: {cups} ly được 1 lượt, {cups2} ly được 2 lượt. Áp dụng trực tiếp cho đơn hiện tại.',
      'reward' => 'Mã phần thưởng',
      'reward_hint' => 'Dùng mã phần thưởng theo điều kiện trên phiếu; không tích lượt rút thưởng cho đơn này.',
      'reward_no_discount' => 'Đơn chưa đủ món, số ly hoặc tiền theo điều kiện phiếu. Hãy điều chỉnh giỏ hàng; mã phần thưởng vẫn được giữ.',
      'reward_code' => 'Mã phần thưởng',
      'reward_code_hint' => 'Khi chọn “Mã phần thưởng”, hãy nhập hoặc chọn mã còn dùng được.',
      'reward_code_placeholder' => 'Nhập mã phần thưởng',
      'apply' => 'Áp dụng ưu đãi',
      'selected' => 'Đã chọn',
      'selection_saved' => 'Đã cập nhật ưu đãi cho đơn này.',
      'selection_changed' => 'Ưu đãi đã thay đổi. Hãy quay lại giỏ hàng để kiểm tra.',
      'selection_unavailable' => 'Ưu đãi này hiện không dùng được. Hãy chọn lại.',
      'no_draw' => 'Không tích lượt rút thưởng cho đơn này.',
      'draw_ready' => 'Hoàn tất đơn này để nhận {chances} lượt rút thưởng.',
      'draw_progress' => 'Hiện có {qty} / {cups} ly đồ uống.',
      'host_discount_note' => 'Trưởng nhóm cần có món hoặc khoản trả hộ để dùng Mua 4 tặng 1 hay mã phần thưởng; vẫn có thể chọn Mua {cups} nhận lượt rút thưởng.',
      'buy4_unavailable' => 'Hiện chưa có ưu đãi Mua 4 tặng 1.',
      'buy4_need_qty' => 'Cần ít nhất {min} ly đồ uống để áp dụng (hiện có {qty} ly).',
      'draw_unavailable' => 'Hiện chưa có ưu đãi Mua {cups} nhận lượt rút thưởng.',
      'frozen' => 'Đã chốt món. Ưu đãi và số tiền phải trả của đơn này đã được cố định.',
      'member_saved' => 'Lượt rút thưởng và mã phần thưởng được lưu trong tài khoản thành viên của bạn.',
      'guest_saved' => 'Lượt rút thưởng và mã phần thưởng được lưu trong trình duyệt này. Đăng nhập để xem và dùng tại trang thành viên.',
      'view_member_rewards' => 'Xem mã phần thưởng của thành viên',
    ],
    'en' => [
      'title' => 'Promotions & Mini Game',
      'buy_more' => 'Add drinks',
      'play_now' => 'Play now',
      'draw_row' => 'Buy {cups} drinks to get 1 Mini-game turn',
      'choose_one' => 'Choose one offer per order. Using a coupon does not earn a draw chance for this order.',
      'none' => 'No offer',
      'none_hint' => 'No discount or draw chance for this order.',
      'buy4get1' => 'Buy 4 get 1',
      'buy4get1_hint' => 'For every 5 drinks, receive a discount for 1 drink, excluding toppings.',
      'draw' => 'Buy {cups} for a prize draw',
      'draw_hint' => 'Earn 1 draw chance for every {cups} drinks in a single completed order: {cups} drinks earn 1 chance, {cups2} earn 2. Cups do not carry over between orders; no discount on this order.',
      'reward' => 'Prize code',
      'reward_hint' => 'Use a prize code according to its terms. This order will not earn a draw chance.',
      'reward_no_discount' => 'The required items, drink count or amount have not been met. Adjust your cart; your prize coupon will be kept.',
      'reward_code' => 'Prize code',
      'reward_code_hint' => 'When choosing “Prize code”, enter or select an available code.',
      'reward_code_placeholder' => 'Enter a prize code',
      'apply' => 'Apply offer',
      'selected' => 'Selected',
      'selection_saved' => 'Your offer selection has been updated.',
      'selection_changed' => 'The offer changed. Return to your cart and check it again.',
      'selection_unavailable' => 'This offer is currently unavailable. Please choose another.',
      'no_draw' => 'This order does not earn a draw chance.',
      'draw_ready' => 'Complete this order to earn {chances} draw chances.',
      'draw_progress' => 'Currently {qty} / {cups} drinks.',
      'host_discount_note' => 'The host needs their own items or payments for members to use Buy 4 get 1 or a prize code. Buy {cups} for a prize draw is still available.',
      'buy4_unavailable' => 'Buy 4 get 1 is currently unavailable.',
      'buy4_need_qty' => 'Needs at least {min} drinks to apply (currently {qty}).',
      'draw_unavailable' => 'Buy {cups} for a prize draw is currently unavailable.',
      'frozen' => 'Ordering is closed. This offer and the payment amounts are fixed.',
      'member_saved' => 'Draw chances and prize coupons are saved in your member account.',
      'guest_saved' => 'Draw chances and prize coupons are saved in this browser. Sign in to view and use them on your member page.',
      'view_member_rewards' => 'View member prize coupons',
    ],
  ];
  $lang = function_exists('current_lang') ? current_lang() : 'vi';
  $text = $texts[$lang][$key] ?? $texts['en'][$key] ?? $key;
  // Số ly cho 1 lượt chơi đổi theo game đang bật.
  $cups = function_exists('game_cups_per_chance') ? game_cups_per_chance() : 10;
  $vars += ['cups' => $cups, 'cups2' => $cups * 2];
  foreach ($vars as $name => $value) $text = str_replace('{' . $name . '}', (string)$value, $text);
  return $text;
}
/** Ưu đãi thực sự được chọn: bỏ lựa chọn chưa đủ ly, chưa chọn gì thì chọn theo mốc (Mini-game trước, rồi Mua 4 tặng 1). */
function promotion_effective_mode(string $mode, int $qty, bool $hostDiscount = true): string
{
  $buy4 = coupon_enabled() && coupon_code() !== '' && $qty >= promotion_buy4_min_qty();
  $draw = minigame_enabled() && $qty >= game_cups_per_chance();
  if (($mode === 'draw' && $draw) || ($mode === 'buy4get1' && $buy4 && $hostDiscount)) {
    return $mode;
  }
  if ($hostDiscount && $draw) {
    return 'draw';
  }
  if ($hostDiscount && $buy4) {
    return 'buy4get1';
  }
  return 'none';
}
/** Lưu ưu đãi được chọn sẵn vào phiên, để tổng tiền ở giỏ khớp với dòng đang sáng. */
function promotion_cart_autoselect(array $cart): void
{
  $saved = promotion_cart_mode();
  // Mã độc quyền đang chạy thì không tự chọn ưu đãi, giữ nguyên lựa chọn đã lưu.
  if (function_exists('voucher_exclusive_codes') && voucher_exclusive_codes($cart) !== []) {
    return;
  }
  if (!$cart || $saved === 'reward') {
    return;
  }
  // Ưu đãi do hệ thống tự chọn thì chọn lại theo số ly mới; khách tự chọn thì giữ nguyên.
  $auto = !empty($_SESSION['promotion_auto']) || !isset($_SESSION['promotion_mode']);
  $mode = promotion_effective_mode($auto ? 'none' : $saved, promotion_game_qty($cart));
  $_SESSION['promotion_auto'] = $auto || $mode !== $saved;
  $_SESSION['promotion_mode'] = $mode;
  if ($mode === 'buy4get1') {
    $_SESSION['coupon_code'] = coupon_code();
  } else {
    unset($_SESSION['coupon_code']);
  }
}
/** One form explicitly selects one offer; reward codes are ignored for other modes. */
function promotion_selector(array $choice, array $options = []): string
{
  $group = (string)($options['group_public'] ?? '');
  $hostDiscount = $options['host_discount_available'] ?? true;
  // Whether admin offers "buy 4 get 1" at all; the 5-drink minimum is checked below as $buy4.
  $buy4Offered = coupon_enabled() && coupon_code() !== '';
  $draw = minigame_enabled();
  $coupons = available_game_coupons();
  $mode = (string)($choice['mode'] ?? 'none');
  if (!in_array($mode, ['none', 'buy4get1', 'draw', 'reward'], true)) $mode = 'none';
  if ((!$hostDiscount && in_array($mode, ['buy4get1', 'reward'], true)) || (!$buy4Offered && $mode === 'buy4get1') || (!$draw && $mode === 'draw')) $mode = 'none';
  $prefix = $group !== '' ? 'group-promotion' : 'cart-promotion';
  // close-test-Hai | Tạm ẩn "Mã phần thưởng": ưu đãi đã lưu kiểu này hiển thị như "Không dùng ưu đãi"
  if ($mode === 'reward') $mode = 'none';
  $code = $mode === 'reward' ? strtoupper((string)($choice['code'] ?? '')) : '';
  if ($code !== '' && !coupon_record($code)) $code = '';
  ob_start(); ?>

  <?php
  // Các biến đầu vào
  $totalQuantity =  $choice['eligible_qty'] ?? 0; // Số ly nước khách mua
  $hasVoucher    = !empty($voucherCode); // Kiểm tra xem khách có đang dùng Voucher không

  // 1. Kiểm tra các mốc số lượng ly
  // "Mua 4 tặng 1" giảm 1 ly cho mỗi đủ 5 ly, nên chỉ cho chọn từ 5 ly trở lên (và khi admin đang bật ưu đãi).
  $buy4MinQty = promotion_buy4_min_qty();
  $buy4  = $buy4Offered && $totalQuantity >= $buy4MinQty;
  $buy10 = $totalQuantity >= game_cups_per_chance();

  // Đơn nhóm có combo: chỉ còn ưu đãi "Mua 10 nhận lượt rút thưởng", tự chọn khi đủ 10 ly; các ưu đãi khác ẩn.
  $comboOnly = !empty($options['combo_only']);
  if ($comboOnly) {
    $mode = ($draw && $buy10) ? 'draw' : 'none';
  }

  // Giỏ cá nhân có mã không dùng chung khuyến mãi: khóa mọi dòng ưu đãi.
  $exclusive = $group === '' && function_exists('voucher_exclusive_codes') ? voucher_exclusive_codes() : [];

  if ($exclusive !== []) {
    $mode = 'none';
  } elseif (!$comboOnly) {
    $mode = promotion_effective_mode($mode, (int)$totalQuantity, (bool)$hostDiscount);
  }
  ?>

  <?php
  // Mỗi ưu đãi đang bật là một dòng: ảnh, tên, thanh tiến độ số ly và nút chọn.
  $rows = [];
  if (!$comboOnly && $buy4Offered) {
    $rows['buy4get1'] = ['label' => pt('buy4get1'), 'need' => $buy4MinQty, 'disabled' => !$buy4 || !$hostDiscount];
  }
  if ($comboOnly || $draw) {
    $rows['draw'] = ['label' => pt('draw_row'), 'need' => game_cups_per_chance(), 'disabled' => !$draw || !$buy10];
  }
  if ($exclusive !== []) {
    foreach ($rows as $value => $row) {
      $rows[$value]['disabled'] = true;
    }
  }
  ?>

  <section class="promotion-panel">
    <div class="promotion-head">
      <svg width="22" height="22" viewBox="0 0 24 24" aria-hidden="true"><path d="M3 12V4h8l10 10-8 8L3 12Z M7.5 8.5h.01" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" /></svg>
      <h2><?= e(pt('title')) ?></h2>
      <?php if ($group === ''): ?>
        <a class="promotion-buy-more" href="<?= e(base_url('index.php')) ?>">
          <span aria-hidden="true">+</span> <?= e(pt('buy_more')) ?>
        </a>
      <?php endif; ?>
    </div>
    <form id="<?= e($prefix) ?>-selector" class="promotion-selector" data-promotion-selector<?= $group !== '' ? ' data-promotion-group' : '' ?> method="post" action="<?= e(base_url($group !== '' ? 'group/action.php' : 'actions/apply_coupon.php')) ?>">
      <?= csrf_field() ?><input type="hidden" name="action" value="<?= $group !== '' ? 'coupon' : 'apply' ?>">
      <?php if ($group !== ''): ?><input type="hidden" name="room_id" value="<?= e($group) ?>"><input type="hidden" name="revision" value="<?= (int)($options['revision'] ?? 0) ?>"><?php endif; ?>

      <fieldset class="promotion-options">
        <legend class="sr-only"><?= e(pt('title')) ?></legend>

        <?php // Radio ẩn này được chọn khi chưa ưu đãi nào đủ điều kiện. ?>
        <input class="sr-only" type="radio" name="promotion_mode" value="none" aria-label="<?= e(pt('none')) ?>" <?= isset($rows[$mode]) ? '' : 'checked' ?>>

        <?php foreach ($rows as $value => $row): ?>
          <?php
          $have = min((int)$totalQuantity, $row['need']);
          $times = intdiv((int)$totalQuantity, $row['need']);
          // Radio được ẩn bằng CSS: bấm khung là chọn. Ở giỏ, dòng vòng quay có thêm nút "Chơi ngay" để mở popup.
          // Đơn nhóm: chỉ có nút khi phòng đã dựng sẵn vòng quay (options['group_play']).
          $playButton = $value === 'draw'
            && ($group === '' || !empty($options['group_play']))
            && function_exists('wheel_game_enabled')
            && wheel_game_enabled();
          ?>
          <label class="promotion-option<?= $row['disabled'] ? ' is-disabled' : '' ?>" for="<?= $prefix ?>-<?= $value ?>"<?= $value === 'draw' && !empty($options['open_game']) ? ' data-open-game' : '' ?>>
            <span class="promotion-icon" aria-hidden="true">
              <?php if ($value === 'buy4get1'): ?>
                <img src="<?= e(base_url('assets/icons/order-icon-192.png')) ?>" alt="">
              <?php else: ?>
                🎡
              <?php endif; ?>
            </span>
            <span class="promotion-body">
              <span class="promotion-label"><?= e($row['label']) ?></span>
              <span class="promotion-progress">
                <span class="promotion-track">
                  <?php for ($tick = 1; $row['need'] <= 20 && $tick < $row['need']; $tick++): ?>
                    <i style="left: <?= round($tick * 100 / $row['need'], 3) ?>%"></i>
                  <?php endfor; ?>
                  <b style="width: <?= round($have * 100 / $row['need'], 3) ?>%"></b>
                </span>
                <span class="promotion-count">
                  <?= $have ?>/<?= (int)$row['need'] ?>
                  <?php if ($times > 1): ?><strong>×<?= $times ?></strong><?php endif; ?>
                </span>
              </span>
            </span>
            <input
              id="<?= $prefix ?>-<?= $value ?>"
              type="radio"
              name="promotion_mode"
              value="<?= $value ?>"
              <?= $mode === $value ? 'checked' : '' ?>
              <?= $row['disabled'] ? 'disabled' : '' ?>>
            <?php if ($playButton): ?>
              <button type="button" class="promotion-play" <?= $row['disabled'] ? 'disabled' : '' ?>><?= e(pt('play_now')) ?></button>
            <?php endif; ?>
          </label>
        <?php endforeach; ?>
      </fieldset>

      <?php if ($exclusive !== []): ?><p class="promotion-help" role="status"><?= e(voucher_error_text('voucher_exclusive_active') . ' (' . implode(', ', $exclusive) . ')') ?></p><?php endif; ?>
      <?php if (!$hostDiscount): ?><p class="promotion-help"><?= e(pt('host_discount_note')) ?></p><?php endif; ?>
      <?php // close-test-Hai | Bỏ nút "Áp dụng ưu đãi" ở đơn nhóm: chỉ chọn radio, nút "Chốt món" gửi kèm lựa chọn
      /*
      <?php if ($group !== ''): ?><button class="btn primary block" type="submit" data-promotion-apply><?= e(pt('apply')) ?></button><?php endif; ?>
      */ ?>
    </form>
    <?php if ($group === '' && function_exists('voucher_cart_box')) echo voucher_cart_box(cart_coupon_summary()); /* VOUCHER-TEMP: mã giảm giá riêng, dùng cùng lúc với ưu đãi */ ?>
    <?php
    // Đơn nhóm: cùng hộp mã giảm giá, tính theo giỏ của phòng và lưu mã theo phòng.
    if ($group !== '' && isset($options['voucher_summary']) && function_exists('voucher_cart_box')) {
      echo voucher_in_scope($group, fn() => voucher_cart_box($options['voucher_summary'], $options['cart'], $group));
    }
    ?>
  </section>


<?php return ob_get_clean();
}
/** This view never consults current offer settings, so frozen orders remain faithful. */
function promotion_summary(array $choice): string
{
  $mode = (string)($choice['mode'] ?? 'none');
  if (!in_array($mode, ['none', 'buy4get1', 'draw', 'reward'], true)) $mode = 'none';
  $showRewardCode = $mode === 'reward' && !empty($choice['code']) && coupon_record((string)$choice['code']);
  ob_start(); ?>
<?php /* TẠM TẮT khối "Ưu đãi cho đơn này"
  <section class="promotion-summary" aria-label="<?= e(pt('title')) ?>">
    <h3><?= e(pt('title')) ?></h3><strong><?= e(pt($mode)) ?></strong>
    <?php if ($showRewardCode): ?><code><?= e($choice['code']) ?></code><?php endif; ?>
    <?php if (isset($choice['valid']) && !$choice['valid']): ?><p class="promotion-help"><?= e(pt('selection_unavailable')) ?></p><?php endif; ?>
    <?php if ($mode === 'draw'): ?><p class="promotion-help"><?= e(pt((int)($choice['expected_chances'] ?? 0) > 0 ? 'draw_ready' : 'draw_progress', ['chances' => (int)($choice['expected_chances'] ?? 0), 'qty' => (int)($choice['eligible_qty'] ?? 0)])) ?></p><?php else: ?><p class="promotion-help"><?= e(pt('no_draw')) ?></p><?php endif; ?>
  </section>
*/ ?>
<?php return ob_get_clean();
}
