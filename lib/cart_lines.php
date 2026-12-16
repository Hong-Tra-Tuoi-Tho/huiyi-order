<?php
// Thẻ "Danh sách món" của giỏ cá nhân (cart.php).
// Dòng món cùng kiểu với phòng nhóm: ảnh | tên, tùy chọn xổ xuống, giá | số lượng + xóa.
// Ô số lượng và nút Xóa nằm trong form [data-cart-qty-form] của cart.php.

/** Số dòng hiện sẵn, còn lại ẩn sau nút "Xem thêm". */
const CART_LINES_VISIBLE = 3;

/** Giỏ trong session không lưu ảnh của món lẻ nên tra lại theo id. */
function cart_line_images(array $cart, string $table, string $idKey): array
{
    $ids = [];
    foreach ($cart as $row) {
        if (!empty($row[$idKey])) {
            $ids[(int)$row[$idKey]] = true;
        }
    }
    if (!$ids) {
        return [];
    }

    $table = $table === 'toppings' ? 'toppings' : 'products';
    $marks = implode(',', array_fill(0, count($ids), '?'));
    $statement = db()->prepare("SELECT id,image FROM {$table} WHERE id IN ({$marks})");
    $statement->execute(array_keys($ids));

    $images = [];
    foreach ($statement->fetchAll() as $item) {
        $images[(int)$item['id']] = (string)($item['image'] ?? '');
    }
    return $images;
}

function cart_line_toppings(array $row): string
{
    $names = array_map(
        fn($topping) => $topping['display_name'] ?? $topping['name'] ?? '',
        $row['toppings'] ?? []
    );
    return implode('、', $names);
}

function cart_lines_view(array $cart, array $comboState, int $cups): string
{
    $productImages = cart_line_images($cart, 'products', 'product_id');
    $toppingImages = cart_line_images($cart, 'toppings', 'standalone_topping_id');

    $position = 0;
    $hidden = 0;
    $lines = '';

    foreach ($cart as $key => $row) {
        // Ly nước của combo hiện bên trong dòng combo.
        if (!empty($row['combo_drink'])) {
            continue;
        }

        $isCombo = !empty($row['is_combo']);
        $state = $isCombo ? ($comboState[(string)$key] ?? null) : null;
        // Combo còn thiếu nước thì mở sẵn và không giấu, để khách thấy nút "Chọn nước".
        $needsDrinks = $state !== null && !$state['complete'];

        $extra = $position >= CART_LINES_VISIBLE && !$needsDrinks;
        $position++;
        if ($extra) {
            $hidden++;
        }

        if ($isCombo) {
            $image = (string)($row['image'] ?? '');
            $summary = $state
                ? hgc_t('progress', ['picked' => $state['picked'], 'total' => $state['total_cups']])
                : '';
            $qty = 1;
            $total = $row['unit_price'];
        } else {
            $image = !empty($row['standalone_topping_id'])
                ? ($toppingImages[(int)$row['standalone_topping_id']] ?? '')
                : ($productImages[(int)($row['product_id'] ?? 0)] ?? '');

            $options = array_values(array_filter([
                !empty($row['cup_size']) ? 'Size ' . $row['cup_size'] : '',
                trim((string)($row['ice'] ?? '')),
                trim((string)($row['sugar'] ?? '')),
                !empty($row['toppings']) ? t('toppings') . '：' . cart_line_toppings($row) : '',
            ]));
            $summary = implode(' • ', $options);
            $qty = (int)$row['qty'];
            $total = $row['unit_price'] * $row['qty'];
        }

        ob_start();
        ?>
        <li class="cart-line cart-item<?= $extra ? ' is-extra' : '' ?>">
          <span class="hyg-item-thumb">
            <?php if ($image !== ''): ?><img src="<?= e(base_url('uploads/' . $image)) ?>" alt="" loading="lazy"><?php endif; ?>
          </span>

          <div class="hyg-item-info">
            <strong class="hyg-item-name">
              <?php if ($isCombo): ?><span class="hyg-combo-badge"><?= e(hcc_t('combo_label')) ?></span> <?php endif; ?>
              <?= e($row['name']) ?>
            </strong>
            <?php if ($isCombo && $state): ?>
              <?php // Nước đã chọn gom vào danh sách xổ xuống để dòng combo gọn như món lẻ. ?>
              <details class="cart-combo-opts" data-cart-line="<?= e($key) ?>">
                <summary class="cart-combo-progress<?= $needsDrinks ? ' cart-combo-need' : '' ?>">
                  <span><?= e($summary) ?></span>
                  <svg width="14" height="14" viewBox="0 0 24 24" aria-hidden="true"><path d="m6 9 6 6 6-6" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/></svg>
                </summary>
                <?php foreach ($state['drinks'] as $drink): ?>
                  <p class="cart-combo-drink">
                    <?= e($drink['name']) ?> × <?= (int)$drink['qty'] ?>
                    <small><?= e(implode(' · ', array_filter([$drink['cup_size'] ?? '', $drink['ice'] ?? '', $drink['sugar'] ?? '']))) ?></small>
                    <?php if (!empty($drink['toppings'])): ?>
                      <small><?= e(t('toppings')) ?>：<?= e(cart_line_toppings($drink)) ?> (+<?= e(currency()) ?><?= money($drink['unit_price']) ?>)</small>
                    <?php endif; ?>
                  </p>
                <?php endforeach; ?>
              </details>
              <?php // Còn thiếu nước thì nút "Chọn nước" nổi bật, đủ rồi thì chỉ là liên kết "Đổi nước". ?>
              <a class="<?= $needsDrinks ? 'cart-combo-pick' : 'hyg-item-edit' ?>" href="<?= e(base_url('combo.php?key=' . rawurlencode((string)$key))) ?>"><?= e(hcc_t($state['picked'] > 0 ? 'change_drinks' : 'pick_drinks')) ?></a>
            <?php elseif ($options): ?>
              <?php // data-cart-line: giỏ tự cập nhật xong thì danh sách đang mở vẫn mở. ?>
              <details class="hyg-item-opts" data-cart-line="<?= e($key) ?>">
                <summary>
                  <span><?= e($summary) ?></span>
                  <svg width="14" height="14" viewBox="0 0 24 24" aria-hidden="true"><path d="m6 9 6 6 6-6" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/></svg>
                </summary>
                <ul>
                  <?php foreach ($options as $option): ?><li><?= e($option) ?></li><?php endforeach; ?>
                </ul>
              </details>
            <?php endif; ?>
            <b class="hyg-item-price"><?= e(currency()) ?><?= money($total) ?></b>
          </div>

          <div class="hyg-item-side">
            <?php if ($isCombo): ?>
              <span class="hyg-item-qty">× <?= $qty ?></span>
            <?php else: ?>
              <div class="hyg-stepper">
                <button type="button" class="hyg-stepper-btn" data-qty-step="-1" aria-label="<?= e(t('quantity')) ?> −1"<?= $qty <= 1 ? ' disabled' : '' ?>>−</button>
                <input class="hyg-stepper-value" aria-label="<?= e(t('quantity')) ?>" type="number" name="qty[<?= e($key) ?>]" min="0" max="<?= order_qty_max() ?>" value="<?= $qty ?>">
                <button type="button" class="hyg-stepper-btn" data-qty-step="1" aria-label="<?= e(t('quantity')) ?> +1"<?= $qty >= order_qty_max() ? ' disabled' : '' ?>>+</button>
              </div>
            <?php endif; ?>
            <button class="hyg-item-trash" type="submit" name="remove_key" value="<?= e($key) ?>" aria-label="<?= e($isCombo ? hcc_t('remove_combo') : t('remove')) ?> <?= e($row['name']) ?>">
              <svg width="20" height="20" viewBox="0 0 24 24" aria-hidden="true"><path d="M4 7h16M9 7V4h6v3m-8 0 1 13h8l1-13M10 11v5m4-5v5" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>
            </button>
          </div>
        </li>
        <?php
        $lines .= ob_get_clean();
    }

    ob_start();
    ?>
    <section class="cart-lines" data-cart-lines>
      <header class="cart-lines-head">
        <svg width="20" height="20" viewBox="0 0 24 24" aria-hidden="true"><path d="M5 8h14l-1 12H6L5 8Zm4 3V7a3 3 0 0 1 6 0v4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>
        <h2><?= e(t('cart_items_title')) ?></h2>
        <?php if ($cups > 0): ?><span class="cart-lines-count"><?= $cups ?> <?= e(t('cart_bar_cups')) ?></span><?php endif; ?>
      </header>
      <ul><?= $lines ?></ul>
      <?php if ($hidden > 0): ?>
        <button type="button" class="cart-lines-more" data-cart-more aria-expanded="false" data-more="<?= e(t('cart_show_more', ['count' => $hidden])) ?>" data-less="<?= e(t('cart_show_less')) ?>">
          <span><?= e(t('cart_show_more', ['count' => $hidden])) ?></span>
          <svg width="14" height="14" viewBox="0 0 24 24" aria-hidden="true"><path d="m6 9 6 6 6-6" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/></svg>
        </button>
      <?php endif; ?>
    </section>
    <?php
    return ob_get_clean();
}
