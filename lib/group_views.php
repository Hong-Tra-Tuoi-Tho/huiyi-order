<?php
require_once __DIR__ . '/order_detail_view.php';
require_once __DIR__ . '/promotion_views.php';
require_once __DIR__ . '/game_entry.php';
require_once __DIR__ . '/group_payment_views.php';

/** Host-only share panel; the QR encodes the join invitation, never an owner URL. */
function hyg_render_share(array $r): string
{
  if (!hyg_host($r) || $r['status'] !== 'open') return '';
  $expires = strtotime($r['expires_at']);
  if ($expires === false || $expires <= time()) return '';
  $token = (string)($r['invite_token'] ?? '');
  if (!preg_match('/^[a-f0-9]{64}$/D', $token)) return '';
  $link = base_url('group/?invite=' . $token);
  ob_start(); ?>
  <section class="hyg-share hyg-card" data-group-share data-expires="<?= $expires ?>">
    <div class="hyg-share-head">
      <h2><?= e(gt('share_cart')) ?> - <?= e($r['title']) ?></h2>
      <p><?= e(gt('qr_hint')) ?></p>
    </div>
    <div class="hyg-share-layout">
      <figure class="hyg-qr-panel" aria-label="<?= e(gt('qr_title')) ?>">
        <div class="hyg-qr-frame"><img class="hyg-qr-image" data-qr-image width="224" height="224" alt="<?= e(gt('qr_alt')) ?>" hidden>
          <p data-qr-status role="status"><?= e(gt('qr_loading')) ?></p>
        </div>
        <figcaption><?= e(gt('qr_title')) ?></figcaption>
      </figure>
      <div class="hyg-share-main">
        <label for="hyg-invite"><?= e(gt('share_link')) ?></label>
        <input id="hyg-invite" value="<?= e($link) ?>" readonly autocomplete="off" spellcheck="false" aria-label="<?= e(gt('share_link')) ?>">
        <div class="hyg-share-actions">
          <button class="btn primary" type="button" data-share-url="<?= e($link) ?>" data-group-share-button data-share-title="<?= e(gt('share_text', ['title' => $r['title']])) ?>"><?= e(gt('share_group')) ?></button>
          <button class="btn" type="button" data-copy-url="<?= e($link) ?>"><?= e(gt('copy')) ?></button>
          <a class="btn hyg-qr-download" data-qr-download data-filename="huiyitea-group-<?= e(substr($r['public_id'], 0, 12)) ?>.png" aria-disabled="true" tabindex="-1"><?= e(gt('qr_download')) ?></a>
        </div>
        <p class="hyg-share-deadline"><?= e(gt('expires')) ?> <strong><?= e(date('m/d H:i T', $expires)) ?></strong> · <?= e(gt('expiry_short')) ?></p>
        <p class="hyg-qr-save-hint" data-qr-save-hint hidden><?= e(gt('qr_save_hint')) ?></p>
        <p class="hyg-share-feedback" data-share-feedback role="status" aria-live="polite"></p>
        <noscript>
          <p class="hyg-muted"><?= e(gt('qr_no_js')) ?></p>
        </noscript>
        <details class="hyg-link-options">
          <summary><?= e(gt('rotate')) ?></summary>
          <p class="hyg-muted"><?= e(gt('rotate_hint')) ?></p>
          <form method="post" action="<?= e(base_url('group/action.php')) ?>" data-confirm="<?= e(gt('rotate_confirm')) ?>"><?= csrf_field() ?><input type="hidden" name="room_id" value="<?= e($r['public_id']) ?>"><input type="hidden" name="action" value="rotate"><button type="submit" class="hyg-text-btn"><?= e(gt('rotate')) ?></button></form>
        </details>
      </div>
    </div>
  </section>
<?php return ob_get_clean();
}
function hyg_action_fields(array $r, string $action): string
{
  return csrf_field() . '<input type="hidden" name="room_id" value="' . e($r['public_id']) . '"><input type="hidden" name="action" value="' . e($action) . '"><input type="hidden" name="revision" value="' . (int)$r['revision'] . '">';
}
function hyg_payment_action_fields(array $r, string $action, int $memberId = 0, ?float $paymentAmount = null): string
{
  return hyg_action_fields($r, $action) . '<input type="hidden" name="quote_signature" value="' . e($r['lock_signature'] ?? '') . '">' . ($memberId > 0 ? '<input type="hidden" name="member_id" value="' . $memberId . '">' : '') . ($paymentAmount !== null ? '<input type="hidden" name="payment_amount" value="' . e((string)hyg_money($paymentAmount)) . '">' : '');
}
/** Store transfer information appears in the payer's expanded card. */
function hyg_render_member_banks(array $accounts): string
{
  ob_start(); ?>

  <!-- close-test-Hai | Ẩn thẻ ngân hàng trụ sở, khách hàng sẽ chuyển khoản trực tiếp cho cửa hàng-->

  <!-- <div class="hyg-bank-accounts"><strong><?= e(t('transfer_payment_info')) ?></strong>
    <?php if (!$accounts): ?><p class="hyg-muted"><?= e(t('transfer_payment_later')) ?></p><?php endif; ?>
    <?php foreach ($accounts as $bank): ?><article class="hyg-bank-account">
        <?php if (!empty($bank['qr_image'])): ?><img loading="lazy" src="<?= e(base_url('uploads/' . $bank['qr_image'])) ?>" alt="<?= e(t('transfer_qr_alt')) ?>" width="160" height="160"><?php endif; ?>
        <div><strong><?= e($bank['bank_name']) ?></strong>
          <dl>
            <dt><?= e(t('account_number')) ?></dt>
            <dd><?= e($bank['account_number']) ?></dd>
            <dt><?= e(t('account_name')) ?></dt>
            <dd><?= e($bank['account_name']) ?></dd>
          </dl>
        </div>
      </article><?php endforeach; ?>
  </div> -->
<?php return ob_get_clean();
}
/**
 * Group order guide: 1 Tạo nhóm → 2 Chia sẻ giỏ hàng → 3 Chọn đồ uống → 4 Chọn ưu đãi & chốt đơn → 5 Gửi đơn hàng.
 * Steps before $current are marked done; $current is highlighted.
 */
function hyg_render_steps(int $current): string
{
  $steps = ['guide_step_create', 'guide_step_share', 'guide_step_drinks', 'guide_step_offer', 'guide_step_send'];
  ob_start(); ?>
  <ol class="hyg-steps" aria-label="<?= e(gt('guide_title')) ?>">
    <?php foreach ($steps as $index => $key): ?>
      <?php
      $number = $index + 1;
      $state = $number < $current ? ' is-done' : ($number === $current ? ' is-current' : '');
      ?>
      <li class="hyg-step<?= $state ?>" <?= $number === $current ? ' aria-current="step"' : '' ?>>
        <span class="hyg-step-no"><?= $number ?></span>
        <span class="hyg-step-label"><?= e(gt($key)) ?></span>
      </li>
    <?php endforeach; ?>
  </ol>
<?php
  return (string) ob_get_clean();
}

/**
 * Room page step: 2 (share the cart) until the group has at least one drink, then 3 (choose drinks);
 * 5 (send the order) once the order has been submitted.
 */
function hyg_room_step(array $r): int
{
  if (($r['status'] ?? '') === 'submitted') {
    return 5;
  }

  $drinks = 0;
  foreach (hyg_cart($r, false) as $row) {
    // Same count as the room summary: drink lines only, standalone toppings excluded.
    if (!empty($row['product_id'])) {
      $drinks += (int) $row['qty'];
    }
  }
  return $drinks >= 1 ? 3 : 2;
}

/**
 * Vòng quay của phòng nhóm đối với trưởng nhóm, tính giống giỏ cá nhân (chỉ để hiển thị, chưa ghi gì).
 * Trả ['ready' => bool, 'wheel' => dữ liệu cho minigame/wheel.php hoặc null, 'quote' => hms_quote()].
 */
function hyg_room_wheel(array $r, array $cart, array $promotion, array $coupon, array $payment): array
{
  $result = ['ready' => false, 'wheel' => null, 'quote' => ['discount' => 0, 'prizes' => []]];
  if (!wheel_game_enabled() || !hyg_host($r) || !empty($r['order_id']) || !in_array($r['status'], ['open', 'locked'], true)) {
    return $result;
  }
  try {
    require_once __DIR__ . '/mini_game_spin.php';
    if (count(hms_pickable_segments()) < 2) {
      return $result;
    }
    $member = hym_current_member();
    $memberId = $member ? (int)$member['id'] : null;
    $qty = promotion_game_qty($cart);
    $chances = game_chances_for_drink_qty($qty);
    $session = hms_find_session($memberId, hms_guest_token(), (string)$r['public_id']);
    $played = hms_plays($session, $chances);
    $result['ready'] = $chances > 0;
    $result['wheel'] = [
      'group' => (string)$r['public_id'],
      'qty' => $qty,
      'chances' => $chances,
      'results' => $played,
      'remaining' => max(0, $chances - count($played)),
    ];
    if ($chances > 0 && $promotion['mode'] === 'draw' && (float)($coupon['promo_discount'] ?? $coupon['discount']) <= 0) {
      $result['quote'] = hms_quote(
        $memberId,
        hms_guest_token(),
        (string)$r['public_id'],
        $cart,
        (int)round((float)$payment['subtotal']),
        (int)round((float)$payment['total'])
      );
    }
  } catch (Throwable $e) {
    error_log('[group] wheel unavailable: ' . $e->getMessage());
  }
  return $result;
}

function hyg_render_room(array $r): string
{
  $m = hyg_member($r);
  $host = hyg_host($r);
  $paymentMembers = hyg_all('SELECT * FROM group_members WHERE room_id=? ORDER BY id', [$r['id']]);
  $expired = ($r['status'] === 'open' && strtotime($r['expires_at']) <= time()) || ($r['status'] === 'locked' && !hyg_room_payment_active($r, $paymentMembers));
  $open = $r['status'] === 'open' && !$expired;
  $status = $expired ? 'expired' : $r['status'];
  $members = hyg_all('SELECT m.id,m.nickname,EXISTS(SELECT 1 FROM group_items i WHERE i.room_id=m.room_id AND i.member_id=m.id) AS ready FROM group_members m WHERE m.room_id=? ORDER BY m.id', [$r['id']]);
  $cart = hyg_cart($r, false);
  $coupon = hyg_coupon($r, $cart, false);
  $payment = hyg_payment_summary($r, $cart, $coupon);
  $subtotal = $payment['subtotal'];
  $split = $payment['mode'] === 'split';
  $banks = active_bank_accounts();
  $drinks = 0;
  $portions = 0;
  $hasInvalid = false;
  $approval = (int)($payment['protocol_version'] ?? 1) >= 2;
  // Chỉ tiền của thành viên khác mới khóa việc mở lại; phần tự xác nhận của trưởng nhóm thì không.
  $hasReports = hyg_room_has_payment_work(hyg_members_without_host($r, $paymentMembers));
  $allConfirmed = !empty($payment['all_confirmed']);
  $hostCollect = ($payment['collection_mode'] ?? 'store') === 'host';
  $promotion = promotion_room_choice($r, $cart);
  // Nhóm combo (lib/group_combo.php): trạng thái chọn nước của từng combo trong giỏ.
  // Đơn nhóm gộp: combo và nước lẻ cùng một giỏ; có combo thì chốt món theo luật combo.
  $comboState = hgc_state($cart);
  $comboCount = count($comboState);
  $hasCombo = $comboCount > 0;
  $comboReady = $hasCombo && hgc_lock_ready($cart);
  if ($r['status'] === 'submitted') $members = array_values(array_map(fn($person) => ['id' => (int)$person['id'], 'nickname' => $person['nickname'], 'ready' => false], $payment['members']));
  foreach ($cart as $row) {
    if (!empty($row['is_combo'])) {
      // Dòng combo không tính là ly nước hay phần topping.
    } elseif (!empty($row['product_id'])) $drinks += (int)$row['qty'];
    else $portions += (int)$row['qty'];
    if (!empty($row['_invalid'])) $hasInvalid = true;
  }
  $ready = count(array_filter($members, fn($x) => !empty($x['ready'])));
  $order = $r['order_id'] ? hyg_one('SELECT * FROM orders WHERE id=?', [$r['order_id']]) : null;
  ob_start(); ?>
  <div id="hyg-room-live" data-revision="<?= e($r['revision']) ?>" data-state="<?= e($status) ?>">
    <!-- <div class="hyg-room-state">
      <span class="hyg-status hyg-<?= e($status) ?>"><?= e(gt($status)) ?></span><?php if ($open): ?><span><?= e(gt('ready_count', ['ready' => $ready, 'total' => count($members)])) ?></span><?php endif; ?><?php if (in_array($r['status'], ['open', 'locked'], true)): ?><small><?= e(gt($r['status'] === 'locked' ? 'payment_deadline' : 'expires')) ?> <?= e(date('m/d H:i T', strtotime(($r['status'] === 'locked' ? ($r['payment_expires_at'] ?? $r['expires_at']) : $r['expires_at'])))) ?></small><?php endif; ?>
    </div> -->
    <?php if ($order): ?><section class="hyg-card hyg-sent">
        <h2><?= e(gt('submitted')) ?></h2><strong><?= e($order['order_no']) ?></strong>
        <p><?= e(t(status_label_key($order['status']))) ?></p>
        <p><?= e(gt('sent_note')) ?></p>
        <?= order_detail_render($order) ?>
      </section><?php endif; ?>
    <?php if ($order && $host): ?><?= hge_render(hge_order_state($order)) ?><?php endif; ?>
    <?php if ($hostCollect): ?><div class="alert info"><?= e(htp('collected_hint')) ?></div><?php endif; ?>
    <?php if ($order && $host && function_exists('htp_render_customer')): ?><?= htp_render_customer($order) ?><?php endif; ?>
    <?php if ($status === 'expired'): ?><div class="alert danger"><?= e(gt('room_expired')) ?> <a class="hyg-text-btn" href="<?= e(base_url('group/')) ?>"><?= e(gt('create')) ?></a></div><?php endif; ?>
    <?php if ($r['status'] === 'locked' && $hasReports): ?><p class="alert info"><?= e(gt('payment_recovery')) ?></p><?php endif; ?>
    <?php if ($status === 'locked'): ?><div class="alert info"><?= e(gt(!empty($payment['legacy']) ? 'settlement_unavailable' : ($split ? 'waiting_split' : 'waiting'))) ?></div><?php endif; ?>
    <?php
    // Quà vòng quay: dùng cho khối ưu đãi ở cột trái và tổng tiền ở cột phải.
    $roomWheel = hyg_room_wheel($r, $cart, $promotion, $coupon, $payment);
    $wheelPrizes = $roomWheel['quote']['prizes'];
    $wheelItems = $wheelPrizes ? hms_gift_items($roomWheel['quote']) : [];
    ?>
    <div class="hyg-room-grid">

      <!-- Group left -->
      <div class="hyg-members">
        <?php foreach ($members as $person): $own = (int)$person['id'] === (int)$m['id'];
          $rows = array_filter($cart, fn($x) => (int)$x['group_member_id'] === (int)$person['id']);
          $memberPayment = hyg_member_payment($payment, (int)$person['id']);
          $isHost = !empty($memberPayment['is_host']);
          $payable = (float)$memberPayment['due'];
          $covered = (float)($memberPayment['covered_amount'] ?? 0);
          $payerId = (int)($memberPayment['payer_member_id'] ?? $person['id']);
          $payerDue = (float)($payment['members'][$payerId]['due'] ?? $payable);
          $hasPayment = ($payable > 0 || $covered > 0) && $payerDue > 0;
          $coveredPayer = $covered > 0 && $payerId !== (int)$person['id'];
          $paid = $hasPayment && $memberPayment['status'] === 'paid';
          $requested = $hasPayment && $memberPayment['status'] === 'requested';
          $paymentLabel = !$hasPayment ? 'payment_none' : ($paid ? 'payment_paid' : ($requested ? 'payment_requested' : ($coveredPayer ? 'payment_await_host' : 'payment_pending')));
          $canRequest = $own && !empty($memberPayment['can_request']);
          $canConfirm = $host && !empty($memberPayment['can_confirm']);
          $canRemove = $host && !empty($memberPayment['can_remove']);
          $changed = !empty($memberPayment['amount_changed']); ?>
          <?php $newPayment = (float)($memberPayment['outstanding'] ?? $payable);
          $retainedFunds = (float)($memberPayment['net_received'] ?? 0); ?>

          <!-- close-test-Hai | Đóng mở Dialog tắt  Đổi thẻ detail => div || đổi sumary => <div> -->
          <div class="hyg-person hyg-card" data-member-id="<?= (int)$person['id'] ?>"> <!-- <detail></detail> -->
            <div class="hyg-person-head"><strong><?= e($person['nickname']) ?> <!-- <summary></summary> -->
              </strong>
              <span class="hyg-person-status">
                <span class="hyg-ready <?= $open && !empty($person['ready']) ? 'is-ready' : '' ?>">
                  <!-- <?= e(gt($open ? (!empty($person['ready']) ? 'ready_label' : 'selecting') : $status)) ?> -->
                </span><?php if (!$payment['legacy']): ?>
                  <span class="hyg-payment-status <?= $paid ? 'is-paid' : ($requested ? 'is-requested' : '') ?>"><?= e($hostCollect && $paid ? htp($isHost || $coveredPayer ? 'funds_ready' : 'collected') : gt($paymentLabel)) ?></span><?php endif; ?>
              </span>
            </div>


            <div class="hyg-person-body">
              <?php if ($own || $isHost): ?><p class="hyg-person-identity"><?php if ($own): ?><span class="hyg-you"><?= e(gt('you')) ?></span><?php endif; ?><?php if ($isHost): ?><span><?= e(gt('host')) ?></span><?php endif; ?></p><?php endif; ?>
              <?php if (!$rows): ?><p class="hyg-muted"><?= e(gt('empty_person')) ?></p><?php endif; ?>

              <!-- Danh sách sản phẩm đã đặt -->
              <?php
              // Gom ly nước ngay dưới combo của chúng; món lẻ giữ thứ tự cũ.
              $comboKids = [];
              foreach ($rows as $key => $row) {
                if (($row['_selection']['kind'] ?? '') === 'combo_drink') $comboKids[(int)($row['_selection']['combo_item'] ?? 0)][$key] = $row;
              }
              $comboIdsHere = [];
              foreach ($rows as $row) if (!empty($row['is_combo'])) $comboIdsHere[(int)$row['_item_id']] = true;
              $grouped = [];
              foreach ($rows as $key => $row) {
                $kind = $row['_selection']['kind'] ?? '';
                if ($kind === 'combo_drink' && isset($comboIdsHere[(int)($row['_selection']['combo_item'] ?? 0)])) continue;
                $grouped[$key] = $row;
                if (!empty($row['is_combo'])) {
                  foreach ($comboKids[(int)$row['_item_id']] ?? [] as $kidKey => $kid) $grouped[$kidKey] = $kid;
                }
              }
              // Ly nước mà combo cha không nằm trong danh sách người này (combo của chủ nhóm) vẫn hiện ở chỗ cũ.
              foreach ($rows as $key => $row) if (!isset($grouped[$key])) $grouped[$key] = $row;
              $rows = $grouped;
              ?>
              <?php foreach ($rows as $key => $row): $editable = $open && ($own || $host);
                $invalid = !empty($row['_invalid']); ?>
                <?php
                $kind = $row['_selection']['kind'] ?? '';
                $isComboRow = !empty($row['is_combo']);
                $isChild = $kind === 'combo_drink';
                $name = (string)($row['name'] ?? '');
                $image = (string)($row['image'] ?? '');
                $qty = (int)($row['qty'] ?? 0);
                $canStep = $editable && !$invalid && !$isComboRow && !$isChild;
                $editUrl = '';
                if ($editable && $own && !$isComboRow && !$isChild) {
                  $path = !empty($row['product_id']) ? 'product.php?id=' . $row['product_id'] : 'topping.php?id=' . ($row['standalone_topping_id'] ?? 0);
                  $editUrl = base_url($path . '&group=' . $r['public_id'] . '&edit=' . $row['_item_id']);
                }
                $options = array_values(array_filter([
                  !empty($row['cup_size']) ? 'Size ' . $row['cup_size'] : '',
                  $row['ice'] ?? '',
                  $row['sugar'] ?? '',
                ]));
                $toppingNames = implode('、', array_map(fn($x) => $x['display_name'] ?? $x['name'], $row['toppings'] ?? []));
                if ($toppingNames !== '') $options[] = t('toppings') . ' · ' . $toppingNames;
                ?>
                <article class="hyg-item <?= $invalid ? 'is-invalid' : '' ?><?= $isChild ? ' is-combo-child' : '' ?>" data-item-id="<?= (int)$row['_item_id'] ?>">
                  <?php /* Món sửa được: bấm ảnh mở popup sửa chi tiết (group-order.js); href chỉ dùng khi tắt JavaScript. */ ?>
                  <<?= $editUrl !== '' ? 'a href="' . e($editUrl) . '" data-item-popup="' . e($name) . '" data-popup-close="' . e(gt('back_room')) . '" aria-label="' . e(gt('edit') . ' ' . $name) . '"' : 'span' ?> class="hyg-item-thumb">
                    <?php if ($image !== ''): ?><img src="<?= e(base_url('uploads/' . $image)) ?>" alt="" loading="lazy"><?php endif; ?>
                  </<?= $editUrl !== '' ? 'a' : 'span' ?>>

                  <div class="hyg-item-info">
                    <strong class="hyg-item-name"><?php if ($isComboRow): ?><span class="hyg-combo-badge"><?= e(hgc_t('badge')) ?></span> <?php endif; ?><?= e($name) ?></strong>
                    <?php if ($isComboRow): ?>
                      <?php $comboInfo = $comboState[(int)$row['_item_id']] ?? null; ?>
                      <?php if ($comboInfo): ?><p class="hyg-options hyg-combo-progress<?= $comboInfo['complete'] ? ' is-complete' : '' ?>"><?= e(hgc_t('progress', ['picked' => $comboInfo['picked'], 'total' => $comboInfo['total_cups']])) ?></p><?php endif; ?>
                    <?php elseif ($options): ?>
                      <details class="hyg-item-opts">
                        <summary>
                          <span><?= e(implode(' • ', $options)) ?></span>
                          <svg width="14" height="14" viewBox="0 0 24 24" aria-hidden="true"><path d="m6 9 6 6 6-6" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/></svg>
                        </summary>
                        <ul>
                          <?php foreach ($options as $option): ?><li><?= e($option) ?></li><?php endforeach; ?>
                        </ul>
                      </details>
                    <?php endif; ?>
                    <?php if ($isChild): ?>
                      <?php $parentCombo = $comboState[(int)($row['_selection']['combo_item'] ?? 0)] ?? null; ?>
                      <p class="hyg-options hyg-combo-of"><?= e(hgc_t('combo_of', ['name' => $parentCombo['name'] ?? '', 'group' => $row['combo_group_name'] ?? ''])) ?></p>
                    <?php endif; ?>
                    <?php if ($invalid): ?><p class="hyg-item-error"><?= e(gt($row['_invalid'])) ?></p><?php endif; ?>
                    <?php /* Nước thuộc combo: chỉ liệt kê, không hiện giá 0đ và không có nút xóa (xóa qua dòng combo). */ ?>
                    <?php if (!$isChild): ?><b class="hyg-item-price"><?= e(currency()) ?><?= money(($row['unit_price'] ?? 0) * $qty) ?></b><?php endif; ?>
                    <?php if ($editUrl !== '' && $invalid): ?><a class="hyg-item-edit" href="<?= e($editUrl) ?>" data-item-popup="<?= e($name) ?>" data-popup-close="<?= e(gt('back_room')) ?>"><?= e(gt('edit')) ?></a><?php endif; ?>
                  </div>

                  <div class="hyg-item-side">
                    <?php if ($canStep): ?>
                      <form method="post" action="<?= e(base_url('group/action.php')) ?>" class="hyg-stepper"><?= hyg_action_fields($r, 'quantity') ?><input type="hidden" name="item_id" value="<?= $row['_item_id'] ?>"><input type="hidden" name="item_version" value="<?= $row['_item_version'] ?>">
                        <button type="submit" class="hyg-stepper-btn" name="qty" value="<?= $qty - 1 ?>" aria-label="<?= e(t('quantity')) ?> −1"<?= $qty <= 1 ? ' disabled' : '' ?>>−</button>
                        <span class="hyg-stepper-value"><?= $qty ?></span>
                        <button type="submit" class="hyg-stepper-btn" name="qty" value="<?= $qty + 1 ?>" aria-label="<?= e(t('quantity')) ?> +1"<?= $qty >= order_qty_max() ? ' disabled' : '' ?>>+</button>
                      </form>
                    <?php else: ?>
                      <span class="hyg-item-qty">× <?= $qty ?></span>
                    <?php endif; ?>

                    <?php if ($editable && !$isChild): ?>
                      <form method="post" action="<?= e(base_url('group/action.php')) ?>" data-confirm="<?= e(gt('remove_confirm')) ?>"><?= hyg_action_fields($r, 'remove') ?><input type="hidden" name="item_id" value="<?= $row['_item_id'] ?>"><input type="hidden" name="item_version" value="<?= $row['_item_version'] ?>">
                        <button type="submit" class="hyg-item-trash" aria-label="<?= e(gt('remove')) ?> <?= e($name) ?>">
                          <svg width="20" height="20" viewBox="0 0 24 24" aria-hidden="true"><path d="M4 7h16M9 7V4h6v3m-8 0 1 13h8l1-13M10 11v5m4-5v5" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>
                        </button>
                      </form>
                    <?php endif; ?>
                  </div>
                </article>
              <?php endforeach; ?>


              <?php /* Phòng còn mở thì ẩn khối thanh toán; chỉ giữ lại nếu đã có tiền thu (cần nút hoàn tiền). */ ?>
              <?php if (!$payment['legacy'] && (!$open || $retainedFunds > 0) && ($hasPayment || $isHost || $rows || $retainedFunds > 0)): ?><section class="hyg-member-payment" aria-label="<?= e(gt('payment_summary')) ?>">
                  <?php if ($isHost): ?><div class="hyg-totals-line"><span><?= e(gt('member_own_due')) ?></span><b><?= e(currency()) ?><?= money($payment['host_subtotal']) ?></b></div>
                    <div class="hyg-totals-line"><span><?= e(gt('host_advances')) ?></span><b><?= e(currency()) ?><?= money($payment['host_advance']) ?></b></div><?php if ($payment['host_discount'] > 0): ?><div class="hyg-totals-line"><span><?= e(gt('host_discount')) ?></span><b>−<?= e(currency()) ?><?= money($payment['host_discount']) ?></b></div><?php endif; ?><div class="hyg-person-total"><strong><?= e($hostCollect ? htp('contribution') : gt('host_due')) ?></strong><b><?= e(currency()) ?><?= money($payable) ?></b></div>
                  <?php elseif ($covered > 0): ?><p class="hyg-muted"><?= e(gt('covered_by_host', ['amount' => currency() . money($covered)])) ?></p>
                    <div class="hyg-person-total"><strong><?= e(gt('member_due')) ?></strong><b><?= e(currency()) ?><?= money($payable) ?></b></div>
                  <?php else: ?><div class="hyg-person-total"><strong><?= e(gt('member_due')) ?></strong><b><?= e(currency()) ?><?= money($payable) ?></b></div><?php endif; ?>
                  <?php if ($own && $open && ($split || $isHost)): ?>

                    <?php /* TODO: Tạm ẩn ô chọn "Phương thức thanh toán" (Chuyển khoản / Tiền mặt / Trưởng nhóm ứng trước) ở phần của mỗi người.
                    <form class="hyg-payment-form" method="post" action="<?= e(base_url('group/action.php')) ?>">
                      <?= hyg_action_fields($r, 'payment_method') ?>

                      <label><?= e(gt('payment_method')) ?>
                        <select name="payment_method" onchange="this.form.requestSubmit()">
                          <option value="bank_transfer" <?= $memberPayment['method'] === 'bank_transfer' ? 'selected' : '' ?>><?= e(gt('payment_transfer')) ?></option>
                          <option value="cash" <?= $memberPayment['method'] === 'cash' ? 'selected' : '' ?>><?= e(gt('payment_cash')) ?></option>
                          <?php if (!$isHost): ?>
                            <option value="host_advance" <?= $memberPayment['method'] === 'host_advance' ? 'selected' : '' ?>><?= e(gt('payment_host_advance')) ?></option>
                          <?php endif; ?>
                        </select>
                      </label>
                    </form>
                    */ ?>

                  <?php else: ?><p class="hyg-payment-method"><?= e(gt('payment_method')) ?>：<strong><?= e(gt(['bank_transfer' => 'payment_transfer', 'cash' => 'payment_cash', 'host_advance' => 'payment_host_advance'][$memberPayment['method']] ?? 'payment_transfer')) ?></strong></p><?php endif; ?>
                  <?php if ($changed && $approval && $hasPayment): ?><p class="hyg-payment-amount-changed" role="status"><?= e(gt($coveredPayer ? 'payment_covered_amount_changed_hint' : ($isHost ? 'payment_host_amount_changed_hint' : 'payment_amount_changed_hint'), ['amount' => currency() . money($payable)])) ?></p><?php endif; ?>
                  <?php if ($own && $hasPayment && $open): ?><p class="hyg-muted"><?= e(gt('payment_locked_hint')) ?></p><?php endif; ?>
                  <?php if (!$hasPayment): ?><p class="hyg-muted"><?= e(gt('payment_none')) ?></p><?php endif; ?>
                  <?php if (($own || $host) && ($canRequest || $canConfirm)): ?><p class="alert info hyg-payment-increment"><strong><?= e(gt('payment_increment_label')) ?>：<?= e(currency()) ?><?= money($newPayment) ?></strong><?php if ($retainedFunds > 0): ?><br><?= e(gt($newPayment > 0 ? 'payment_increment_only' : 'payment_increment_zero', ['net' => currency() . money($retainedFunds), 'amount' => currency() . money($newPayment)])) ?><?php endif; ?></p><?php endif; ?>
                  <?php if ($own && $newPayment > 0 && ($canRequest || $canConfirm)): ?>
                    <?php if ($hostCollect && $isHost): ?><p class="hyg-muted"><?= e(htp('host_contribution')) ?></p>
                    <?php else: ?>
                      <?php if (!$isHost): ?><p class="hyg-muted"><?= e($hostCollect ? htp($memberPayment['method'] === 'cash' ? 'cash_host' : 'pay_host') : gt($memberPayment['method'] === 'cash' ? 'payment_cash_hint' : 'payment_transfer_hint')) ?></p><?php endif; ?>
                      <?php if ($memberPayment['method'] === 'bank_transfer'): ?><?php if ($hostCollect): $hostAccount = htp_group_account($r);
                                                                                    if ($hostAccount) echo htp_render_account($hostAccount);
                                                                                    else echo '<p>' . e(htp('missing')) . '</p>';
                                                                                  else: ?><?= hyg_render_member_banks($banks) ?><?php endif; ?>

                      <!-- close-test-Hai | Ẩn thông tin chuyển khoảng do khách hàng đã chuyển trực tiếp cho cửa hàng-->
                      <!-- <p class="hyg-payment-reference">
                        <?= e(gt('payment_reference_unique', ['reference' => hyg_payment_reference($r, (int)$person['id'])])) ?>
                      </p> -->
                    <?php endif; ?>



                  <?php endif; ?>
                <?php endif; ?>

                <?php if ($canRequest): ?><div class="hyg-payment-approval">
                    <form method="post" action="<?= e(base_url('group/action.php')) ?>" data-confirm="<?= e(gt('payment_report_increment_prompt', ['amount' => currency() . money($newPayment)])) ?>">
                      <?= hyg_payment_action_fields($r, 'payment_complete', (int)$person['id'], $newPayment) ?>
                      <button class="btn primary block" type="submit"><?= e(gt('payment_complete')) ?> · <?= e(currency()) ?><?= money($newPayment) ?>
                      </button>
                    </form>
                    <p class="hyg-muted"><?= e(gt('payment_self_report')) ?></p>
                  </div><?php endif; ?>
                <?php
                // TODO: Code cần tối ưu hoặc loại bỏ.
                // Khối "Xác nhận thanh toán" gần như không còn hiển thị ở luồng hiện tại:
                // - "Chốt món" đã tự xác nhận phần của chủ nhóm (group/action.php, nhánh lock_after).
                // - Chế độ chia tiền (split) / trưởng nhóm thu hộ đang bị tắt, nên thành viên luôn có due = 0.
                // Chỉ còn dùng cho nhóm cũ (split / thu hộ) hoặc khi tự xác nhận lúc chốt món bị lỗi.
                // Nếu loại bỏ: giữ lại action 'payment_confirm' ở server vì nhánh lock_after đang gọi nó.
                ?>
                <?php if ($canConfirm): ?>

                  <!-- Form submit Xác nhận đã thanh toán ... -->
                  <div class="hyg-payment-approval">
                    <p class="hyg-muted"><?= e(gt('payment_increment_review', ['amount' => currency() . money($newPayment), 'net' => currency() . money($retainedFunds)])) ?></p>
                    <form method="post" action="<?= e(base_url('group/action.php')) ?>" data-confirm="<?= e(gt('payment_confirm_increment_prompt', ['name' => $person['nickname'], 'amount' => currency() . money($newPayment)])) ?>">
                      <?= hyg_payment_action_fields($r, 'payment_confirm', (int)$person['id'], $newPayment) ?>
                      <button class="btn primary block" type="submit"><?= e($hostCollect && $own ? htp('contribution_confirm') : gt('payment_confirm')) ?> · <?= e(currency()) ?>
                        <?= money($newPayment) ?>
                      </button>
                    </form>
                  </div>


                <?php endif; ?>
                <?php if ($approval && $hasPayment && $requested && !$canRequest && !$canConfirm): ?><p class="hyg-muted"><?= e(gt('payment_requested_hint')) ?></p><?php endif; ?>
                <?php if ($approval && $hasPayment && $paid): ?><p class="hyg-muted"><?= e(gt('payment_confirmed_hint')) ?></p><?php endif; ?>
                <?php if ($covered > 0 && $approval): ?><p class="hyg-muted"><?= e(gt('payment_advance_hint')) ?></p><?php endif; ?>
                <?php if (!$approval && $status === 'submitted'): ?><p class="hyg-muted"><?= e(gt('payment_historical_hint')) ?></p><?php endif; ?>
                <?php if (in_array($memberPayment['status'], ['rejected', 'refunded'], true)): ?><p class="hyg-muted"><?= e(gt($memberPayment['status'] === 'rejected' ? 'payment_rejected' : 'payment_refunded_status')) ?></p><?php endif; ?>
                <?php if (isset($memberPayment['received_amount']) && ($memberPayment['received_amount'] > 0 || $memberPayment['refunded_amount'] > 0)): ?><dl class="hyg-settlement-totals">
                    <div>
                      <dt><?= e(gt('payment_received')) ?></dt>
                      <dd><?= e(currency()) ?><?= money($memberPayment['received_amount']) ?></dd>
                    </div>
                    <div>
                      <dt><?= e(gt('payment_refunded')) ?></dt>
                      <dd><?= e(currency()) ?><?= money($memberPayment['refunded_amount']) ?></dd>
                    </div>
                    <div>
                      <dt><?= e(gt('payment_net')) ?></dt>
                      <dd><?= e(currency()) ?><?= money($memberPayment['net_received']) ?></dd>
                    </div><?php if ($memberPayment['refund_due'] > 0): ?><div>
                        <dt><?= e(gt('payment_refund_due')) ?></dt>
                        <dd><?= e(currency()) ?><?= money($memberPayment['refund_due']) ?></dd>
                      </div><?php endif; ?>
                  </dl><?php endif; ?>
                <?php if ($host && !$isHost): ?><?= hyg_render_payment_controls($r, $memberPayment) ?><?php endif; ?>
                </section><?php endif; ?>
              <?php if ($canRemove): ?><div class="hyg-member-manage">
                  <form method="post" action="<?= e(base_url('group/action.php')) ?>" data-confirm="<?= e(gt('remove_member_confirm', ['name' => $person['nickname']])) ?>"><?= hyg_action_fields($r, 'remove_member') ?><input type="hidden" name="member_id" value="<?= (int)$person['id'] ?>"><button class="btn danger block" type="submit"><?= e(gt('remove_member')) ?></button></form>
                  <p class="hyg-muted"><?= e(gt('remove_member_hint')) ?></p>
                </div><?php endif; ?>
            </div>
          </div><?php endforeach; ?>

        <?php
        // Nút hủy nhóm: không hỏi lý do, lịch sử ghi sẵn "Hủy nhóm" (server vẫn bắt buộc có lý do).
        $cancelForm = '';
        if (in_array($r['status'], ['open', 'locked'], true) && $host) {
          ob_start();
          ?>
          <form action="<?= e(base_url('group/action.php')) ?>" method="post" class="hyg-cancel-form" data-confirm="<?= e(gt('cancel_confirm')) ?>">
            <?= hyg_payment_action_fields($r, 'cancel') ?>
            <input type="hidden" name="reason" value="<?= e(gt('cancel')) ?>">
            <button class="btn danger block" type="submit"><?= e(gt('cancel')) ?></button>
          </form>
          <?php
          $cancelForm = ob_get_clean();
        }
        ?>

        <?php if ($open && $host): ?>
          <?php // Mobile: ưu đãi, vòng quay và voucher nằm dưới danh sách món. Desktop: group-order.js chuyển sang cột tổng tiền. ?>
          <div data-offers-home>
            <div data-offers>
          <?= promotion_selector($promotion, [
            'group_public' => $r['public_id'],
            'revision' => $r['revision'],
            'host_discount_available' => $payment['host_obligation'] > 0,
            'combo_only' => $hasCombo,
            'voucher_summary' => $coupon,
            'cart' => $cart,
            'group_play' => $roomWheel['wheel'] !== null,
          ]) ?>

          <?php if (!$hasCombo && $drinks < hyg_min_lock_cups()): ?><small class="hyg-muted"><?= e(gt('min_cups')) ?></small><?php endif; ?>
          <!-- Nút hủy nhóm đứng ngay sau mã giảm giá -->
          <?= $cancelForm ?>
            </div>
          </div>
        <?php endif; ?>

        <?php if ($open): ?><div class="hyg-join-actions">
            <div class="hyg-bar-info">
              <p><?= e(gt('bar_ordered')) ?> <b><?= e(gt('bar_cups', ['n' => $drinks])) ?></b></p>
              <p><?= e(gt('bar_subtotal')) ?> <b><?= e(currency()) ?><?= money($subtotal) ?></b></p>
            </div>
            <div class="hyg-bar-picks">
              <?php if ($hasCombo): ?>
                <a class="hyg-bar-pick" href="<?= e(base_url('group/combo.php?id=' . $r['public_id'])) ?>"><svg width="22" height="22" viewBox="0 0 24 24" aria-hidden="true"><path d="M4 9h12v6a5 5 0 0 1-5 5H9a5 5 0 0 1-5-5V9Zm12 2h2a2.5 2.5 0 0 1 0 5h-2M8 3v3m4-3v3" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg><span><?= e(gt('bar_pick')) ?></span></a>
                <a class="hyg-bar-more" href="<?= e(base_url('index.php?group=' . $r['public_id'])) ?>"><?= e(gt('choose_outside_combo')) ?></a>
              <?php else: ?>
                <a class="hyg-bar-pick" href="<?= e(base_url('index.php?group=' . $r['public_id'])) ?>"><svg width="22" height="22" viewBox="0 0 24 24" aria-hidden="true"><path d="M4 9h12v6a5 5 0 0 1-5 5H9a5 5 0 0 1-5-5V9Zm12 2h2a2.5 2.5 0 0 1 0 5h-2M8 3v3m4-3v3" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg><span><?= e(gt('bar_pick')) ?></span></a>
              <?php endif; ?>
            </div>
            <?php if ($host): ?>
              <?php
              // Ly tính mini-game = ly đã chọn + số ly combo còn phải chọn (combo chưa chọn nước vẫn sẽ đủ total_cups ly).
              $gameCups = $drinks;
              foreach ($comboState as $comboRow) $gameCups += max(0, (int)$comboRow['total_cups'] - (int)$comboRow['picked']);
              ?>
              <!-- Button chốt món: gửi form ưu đãi ở cột tổng tiền qua thuộc tính form -->
              <button class="btn primary block" id="hyg-lock-btn" type="submit" form="group-promotion-selector" name="lock_after" value="1" <?= (minigame_enabled() && $gameCups >= intdiv(game_cups_per_chance() + 1, 2) && $gameCups < game_cups_per_chance()) ? hyg_lock_game_attrs((int)$gameCups, (string)$r['public_id']) : '' ?> <?= !$cart || $hasInvalid || ($hasCombo ? !$comboReady : $drinks < hyg_min_lock_cups()) ? 'disabled' : '' ?>>
                <svg width="22" height="22" viewBox="0 0 24 24" aria-hidden="true"><path d="M9 5H6a1 1 0 0 0-1 1v14a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1V6a1 1 0 0 0-1-1h-3M9 3.5h6v3H9v-3Zm0 10 2.2 2.2L15.5 11" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>
                <span><?= e(gt('bar_lock')) ?></span>
              </button>
              <?php // Gợi ý mua thêm cho đủ 10 ly chơi mini-game khi đang có 5-9 ly. ?>
              <?php if (minigame_enabled() && $gameCups >= intdiv(game_cups_per_chance() + 1, 2) && $gameCups < game_cups_per_chance()): ?>
                <p class="hyg-lock-upsell"><?= e(gt('lock_upsell', ['more' => game_cups_per_chance() - $gameCups, 'cups' => game_cups_per_chance()])) ?></p>
              <?php endif; ?>
            <?php endif; ?>
            <?php if ($host && $hasCombo && !$comboReady): ?><small class="hyg-muted hgc-lock-hint"><?= e(hgc_t('lock_hint')) ?></small><?php endif; ?>
          </div>
          <?php /* TODO: Tạm ẩn câu "Thêm món sẽ hiển thị “Đã chọn xong”; xóa hết món sẽ hiển thị “Chưa chọn món”."
          <p class="hyg-muted"><?= e(gt('automatic_ready_hint')) ?></p>
          */ ?>
        <?php endif; ?>
      </div>

      <!-- Group right -->
      <aside class="hyg-summary hyg-card">
        <?php /* Đã bỏ khối tổng tiền (tên quán, tổng dự kiến, số người/ly, tạm tính, cách thanh toán, trưởng nhóm trả). */ ?>
        <?php if ($approval && $payment['frozen']): ?><div class="hyg-payment-progress" role="status"><strong><?= e(gt('payment_confirmation_progress', ['confirmed' => (int)($payment['confirmed_payers'] ?? 0), 'required' => (int)($payment['required_payers'] ?? 0)])) ?></strong>
            <p class="hyg-muted"><?= e(gt(!$cart ? 'empty_room' : ($allConfirmed ? 'payments_all_confirmed' : 'payments_unconfirmed'))) ?></p>
          </div><?php endif; ?>
        <?= promotion_summary($promotion) ?>
        <?php if ($status === 'locked'): ?><p class="hyg-muted"><?= e(pt('frozen')) ?></p><?php endif; ?>

        <?php if ($open && $host): ?><div data-offers-desk></div><?php endif; ?>

        <?php if ($status === 'locked' && $host): ?><?php if (!$payment['legacy']): ?>
        <?php if (!empty($payment['can_checkout']) && $cart && !$hasInvalid): ?>
          <form action="<?= e(base_url('group/action.php')) ?>" method="post"><?= hyg_action_fields($r, 'checkout') ?>
            <button class="btn primary block" type="submit"><?= e(gt($split ? 'submit_group' : 'checkout')) ?></button>
          </form>
        <?php endif; ?>
      <?php endif; ?>
      <?php if (!$hasReports): ?>

        <!-- btn mở lại chọn món  -->
        <form action="<?= e(base_url('group/action.php')) ?>" method="post"><?= hyg_action_fields($r, 'reopen') ?>
          <button class="btn block" type="submit"><?= e(gt('reopen')) ?></button>
        </form><?php else: ?><p class="hyg-muted"><?= e(gt('payment_locked')) ?></p><?php endif; ?><?php endif; ?>

        <?php if ($r['status'] === 'locked' && $host): ?>

          <!-- closs-test-Hai | btn Gia Hạn thanh toán -->

          <!-- <form action="<?= e(base_url('group/action.php')) ?>" method="post" class="hyg-payment-form"><?= hyg_payment_action_fields($r, 'payment_extend') ?>
            <label><?= e(gt('payment_reason')) ?>
              <input name="reason" required minlength="3" maxlength="240">
            </label>
            <button class="btn block" type="submit"><?= e(gt('payment_extend')) ?></button>
          </form> -->
        <?php endif; ?>

        <?php // Nhóm đã khóa (không còn khối ưu đãi) thì nút hủy nằm ở cột này. ?>
        <?php if (!($open && $host)): ?><?= $cancelForm ?><?php endif; ?>
      </aside>
    </div>
    <?= hyg_render_payment_history(hyg_payment_events($r, $host ? null : (int)$m['id'])) ?>
  </div>
<?php return ob_get_clean();
}
// Match the original status vocabulary; do not change order state semantics.
function status_label_key(string $status): string
{
  return ['new' => 'new_order', 'accepted' => 'accepted', 'done' => 'completed', 'cancelled' => 'cancelled'][$status] ?? 'new_order';
}
