<?php
// VOUCHER-TEMP: trang quản trị mã giảm giá. Logic nằm ở lib/voucher.php và lib/voucher_admin.php.
require __DIR__ . '/../lib/bootstrap.php';
require __DIR__ . '/../lib/layout.php';
require_once __DIR__ . '/../lib/voucher.php';
require_once __DIR__ . '/../lib/voucher_admin.php';
require_admin();
header('Cache-Control: no-store, private');

$error = '';
$message = '';
$old = [];
$fieldFormOld = [];
$typedefFormOld = [];
$ready = voucher_tables_ready();

if ($ready && $_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';
    try {
        if ($action === 'grant_preview') {
            // Form gọi ngầm khi sửa điều kiện: trả số tài khoản đang khớp (JSON). Điều kiện chưa hợp lệ thì count = null.
            header('Content-Type: application/json; charset=utf-8');
            try {
                $start = voucher_admin_to_utc($_POST['start_at'] ?? '', 'voucher_admin_time');
                echo json_encode(['count' => voucher_grant_count(voucher_grant_parse($_POST), $start)]);
            } catch (InvalidArgumentException $exception) {
                echo json_encode(['count' => null, 'error' => voucher_admin_error_text($exception->getMessage())], JSON_UNESCAPED_UNICODE);
            }
            exit;
        } elseif ($action === 'uses_list') {
            // Popup "Đã dùng / Tổng": các lần dùng của một mã (JSON). Dữ liệu chỉ tải khi bấm.
            header('Content-Type: application/json; charset=utf-8');
            $uses = voucher_admin_uses((int)($_POST['voucher_id'] ?? 0));
            if ($uses === null) {
                http_response_code(404);
                echo json_encode(['error' => atr('Không tìm thấy mã này, có thể đã bị xóa.')], JSON_UNESCAPED_UNICODE);
                exit;
            }
            foreach ($uses['rows'] as $index => $row) {
                $uses['rows'][$index]['order_url'] = base_url('admin/order.php?id=' . $row['order_id']);
            }
            echo json_encode($uses, JSON_UNESCAPED_UNICODE);
            exit;
        } elseif ($action === 'create') {
            $old = $_POST;
            $id = voucher_admin_create($_POST);
            $flash = atr('Đã tạo mã #%s.', $id);
            if (($_POST['audience'] ?? '') === 'assigned') {
                $st = db()->prepare('SELECT COUNT(*) FROM voucher_assignments WHERE voucher_id = ?');
                $st->execute([$id]);
                $flash .= ' ' . atr('Đã phát cho %s tài khoản.', (int)$st->fetchColumn());
            }
            $_SESSION['voucher_admin_flash'] = $flash;
            redirect(base_url('admin/vouchers.php'));
        } elseif ($action === 'typedef_save') {
            $typedefFormOld = $_POST;
            $typeKey = voucher_admin_type_save($_POST);
            $_SESSION['voucher_admin_flash'] = ($_POST['typedef_original'] ?? '') !== '' ? atr('Đã lưu loại voucher.') : atr('Đã thêm loại voucher "%s".', $typeKey);
            redirect(base_url('admin/vouchers.php#v-typedefs'));
        } elseif ($action === 'typedef_status') {
            $newStatus = (string)($_POST['status'] ?? '');
            $label = voucher_admin_type_set_status((string)($_POST['type_key'] ?? ''), $newStatus);
            $_SESSION['voucher_admin_flash'] = atr('Loại voucher "%s": ', $label) . ($newStatus === 'active' ? atr('đã bật (Hoạt động).') : atr('đã chuyển về Chờ IT.'));
            redirect(base_url('admin/vouchers.php#v-typedefs'));
        } elseif ($action === 'field_save') {
            $fieldFormOld = $_POST;
            voucher_grant_field_update($_POST);
            $_SESSION['voucher_admin_flash'] = atr('Đã lưu điều kiện.');
            redirect(base_url('admin/vouchers.php#v-fields'));
        } elseif ($action === 'field_status') {
            $newStatus = (string)($_POST['status'] ?? '');
            $label = voucher_grant_field_set_status((string)($_POST['grant_field_key'] ?? ''), $newStatus);
            $_SESSION['voucher_admin_flash'] = atr('Điều kiện "%s": ', $label) . ($newStatus === 'active' ? atr('đã bật (Hoạt động).') : atr('đã chuyển về Chờ IT.'));
            redirect(base_url('admin/vouchers.php#v-fields'));
        } elseif ($action === 'delete') {
            $deleted = voucher_admin_delete((int)($_POST['id'] ?? 0));
            $_SESSION['voucher_admin_flash'] = atr('Đã xóa mã %s.', $deleted);
            redirect(base_url('admin/vouchers.php'));
        } elseif ($action === 'toggle') {
            $id = (int)($_POST['id'] ?? 0);
            $status = voucher_admin_toggle($id);
            $_SESSION['voucher_admin_flash'] = $status === 'running' ? atr('Đã bật mã.') : atr('Đã tạm dừng mã.');
            redirect(base_url('admin/vouchers.php'));
        } elseif ($action === 'switch') {
            set_setting('voucher_enabled', ($_POST['enabled'] ?? '') === '1' ? '1' : '0');
            $_SESSION['voucher_admin_flash'] = atr('Đã cập nhật công tắc voucher.');
            redirect(base_url('admin/vouchers.php'));
        } elseif ($action === 'max_per_order') {
            $max = voucher_admin_set_max_per_order($_POST['max_per_order'] ?? '');
            $_SESSION['voucher_admin_flash'] = atr('Đã lưu: mỗi đơn dùng tối đa %s mã.', $max);
            redirect(base_url('admin/vouchers.php'));
        } else {
            throw new InvalidArgumentException('invalid_action');
        }
    } catch (InvalidArgumentException $exception) {
        $error = voucher_admin_error_text($exception->getMessage());
    } catch (Throwable $exception) {
        // Lỗi DB / lỗi bất ngờ: ghi log và báo ngay trên trang (trang chỉ admin xem) thay vì trắng trang 500.
        error_log('admin/vouchers.php: ' . $exception->getMessage());
        $error = atr('Lỗi hệ thống khi lưu') . ': ' . $exception->getMessage();
    }
}

$flash = $_SESSION['voucher_admin_flash'] ?? '';
unset($_SESSION['voucher_admin_flash']);
if (is_string($flash) && $flash !== '') {
    $message = $flash;
}

$vouchers = $ready ? voucher_admin_list() : [];
$voucherChildren = $ready ? voucher_admin_children_by_parent(array_column($vouchers, 'id')) : [];
$enabled = voucher_enabled();

// Giá trị mặc định của form: bắt đầu bây giờ, kết thúc sau 30 ngày (giờ của shop).
$now = new DateTimeImmutable('now', new DateTimeZone(date_default_timezone_get()));
$defaultStart = $old['start_at'] ?? $now->format('Y-m-d\TH:i');
$defaultEnd = $old['end_at'] ?? $now->modify('+30 days')->format('Y-m-d\TH:i');
$val = fn(string $key, string $default = '') => e(is_string($old[$key] ?? null) ? $old[$key] : $default);

$statusLabels = ['running' => atr('Đang chạy'), 'paused' => atr('Tạm dừng')];
$types = voucher_types();
$rewardKinds = voucher_reward_kinds();
// Nhãn và đơn vị của ô "giá trị" theo loại voucher (chỉ dùng cho giao diện).
$typeUi = [
    'percent' => ['label' => atr('Phần trăm giảm'), 'unit' => '%'],
    'fixed' => ['label' => atr('Giá trị'), 'unit' => currency()],
    'discount_item' => ['label' => atr('Số tiền giảm mỗi ly'), 'unit' => currency()],
    'combo_price' => ['label' => atr('Giá cố định cho cả nhóm'), 'unit' => currency()],
    'freeship' => ['label' => atr('Giá trị'), 'unit' => currency()],
];
$offsetMinutes = (int)((new DateTimeImmutable('now'))->getOffset() / 60);
$offsetHours = intdiv(abs($offsetMinutes), 60);
$offsetRest = abs($offsetMinutes) % 60;
$timezoneLabel = date_default_timezone_get() . ' (UTC' . ($offsetMinutes < 0 ? '-' : '+') . $offsetHours . ($offsetRest ? ':' . str_pad((string)$offsetRest, 2, '0', STR_PAD_LEFT) : '') . ')';
// Thông tin chỉ dùng cho giao diện thẻ phần thưởng: biểu tượng, đơn vị, mô tả ngắn theo loại.
$rewardUiMeta = [
    'cheapest_free' => ['icon' => '🏷️', 'unit' => atr('ly'), 'title' => atr('Miễn phí ly giá thấp nhất'), 'note' => atr('Cứ X ly trả tiền thì ly giá thấp nhất tiếp theo được miễn phí (vd Mua 4 tặng 1: 5 ly trả tiền 4 ly). Chỉ tính ly nước, miễn giá ly gốc.')],
    'gift_drink' => ['icon' => '🥤', 'unit' => atr('ly'), 'title' => atr('Tặng nước'), 'note' => atr('Món quà được thêm vào đơn với giá 0đ. "Cố định món đã chọn": tặng đúng món đã chọn. "Khách tự chọn": khách chọn món trong danh sách ngay ở giỏ hàng.')],
    'gift_topping' => ['icon' => '🧋', 'unit' => 'topping', 'title' => atr('Tặng topping'), 'note' => atr('Topping được thêm vào đơn với giá 0đ, cùng hai cách tặng như "Tặng nước".')],
    'game_chance' => ['icon' => '🎮', 'unit' => atr('lượt'), 'title' => atr('Tặng lượt chơi mini-game'), 'note' => atr('Cộng lượt chơi mini-game vào ví của khách.')],
    'pickup_gift' => ['icon' => '🎁', 'unit' => atr('phần quà'), 'title' => atr('Quà nhận tại quán'), 'note' => atr('Khách đến quán nhận quà. Quà hiện ở trang đơn hàng; nhân viên bấm "Đã phát quà" ở trang chi tiết đơn của admin.')],
    'voucher' => ['icon' => '🎟️', 'unit' => 'voucher', 'title' => atr('Tặng voucher khác'), 'note' => atr('Sau khi đặt đơn, voucher này được tặng vào Ví ưu đãi của khách (khách phải đăng nhập). Hủy đơn thì thu hồi nếu chưa dùng.')],
];
$rewardUi = [];
foreach ($rewardKinds as $key => $meta) {
    $rewardUi[$key] = array_merge($rewardUiMeta[$key] ?? ['icon' => '🎁', 'unit' => '', 'title' => $meta['label'], 'note' => ''], ['ready' => $meta['ready']]);
}
// Ô chọn "Loại voucher": chỉ loại đã active (IT đã bật), gom theo nhóm, giữ thứ tự.
$typeGroups = [];
foreach (voucher_types() as $key => $meta) {
    if ($meta['status'] !== 'active' && !$meta['creatable']) {
        continue;
    }
    $typeGroups[$meta['group_label']][$key] = $meta;
}
// Nhật ký thay đổi loại voucher / điều kiện phát mã (20 dòng gần nhất).
$catalogLog = [];
if ($ready && voucher_catalog_ready()) {
    $catalogLog = db()->query('SELECT l.*, (SELECT a.username FROM admins a WHERE a.id = l.admin_id) AS admin_name
                               FROM voucher_catalog_log l ORDER BY l.id DESC LIMIT 200')->fetchAll();
}
// Vẽ nhật ký của một danh mục ('type' hoặc 'grant_field') ở cuối tab tương ứng, tối đa 20 dòng.
$renderCatalogLog = function (string $catalog) use ($catalogLog): void {
    $rows = array_slice(array_values(array_filter($catalogLog, fn($row) => $row['catalog'] === $catalog)), 0, 20);
    if ($rows === []) {
        return;
    }
    $actionText = ['create' => atr('Đề xuất mới'), 'edit' => atr('Sửa tên / mô tả'), 'status' => atr('Đổi trạng thái')];
    $statusText = ['pending' => atr('Chờ IT'), 'active' => atr('Hoạt động')];
    echo '<section class="panel"><h2>' . e(atr('Nhật ký thay đổi')) . '</h2><div class="table-wrap"><table><thead><tr>'
        . '<th>' . e(atr('Lúc')) . '</th><th>' . e(atr('Mã')) . '</th><th>' . e(atr('Việc')) . '</th><th>Admin</th></tr></thead><tbody>';
    foreach ($rows as $row) {
        $what = $actionText[$row['action']] ?? (string)$row['action'];
        if ($row['action'] === 'status') {
            $what .= ': ' . ($statusText[$row['old_status']] ?? '') . ' → ' . ($statusText[$row['new_status']] ?? '');
        }
        $who = (string)($row['admin_name'] ?? '') !== '' ? (string)$row['admin_name'] : '—';
        echo '<tr><td>' . e((string)$row['created_at']) . '</td><td><code>' . e((string)$row['item_key']) . '</code></td>'
            . '<td>' . e($what) . '</td><td>' . e($who) . '</td></tr>';
    }
    echo '</tbody></table></div></section>';
};
// Tab mở sẵn: lưu form loại hoặc điều kiện bị lỗi thì mở đúng tab đó (JS đọc thêm #hash sau khi chuyển trang).
$activeTab = $typedefFormOld !== [] ? 'types' : ($fieldFormOld !== [] ? 'fields' : 'list');
$typedefOld = $typedefFormOld;
$options = $ready ? voucher_admin_options() : ['products' => [], 'categories' => [], 'toppings' => [], 'vouchers' => []];
$rewardsByVoucher = $ready ? voucher_admin_rewards_by_voucher(array_column($vouchers, 'id')) : [];
$oldRewards = is_array($old['rewards'] ?? null) ? array_values($old['rewards']) : [];
// Dữ liệu cho khối điều kiện "Tài khoản được nhận mã" (JS dựng dòng điều kiện từ đây).
$grantReady = $ready && voucher_grant_ready();
$grantFieldsAll = $grantReady ? voucher_grant_fields(false) : [];
$grantUi = [
    'fields' => [],
    'ops' => voucher_grant_ops(),
    'max' => VOUCHER_GRANT_MAX_RULES,
    'old' => is_array($old['grant_rules'] ?? null) ? array_values($old['grant_rules']) : [],
];
foreach ($grantFieldsAll as $key => $field) {
    // Điều kiện chưa có cách tính trong code thì không cho chọn.
    if (!$field['has_logic']) {
        continue;
    }
    $grantUi['fields'][$key] = [
        'label' => voucher_grant_label($field),
        'kind' => $field['kind'],
        'unit' => voucher_grant_unit_text($field),
        'choices' => voucher_grant_choices($field),
    ];
}
$fieldOld = $fieldFormOld ?? [];

// Dấu * đỏ cho ô bắt buộc (ô nhập đã có thuộc tính required, trình đọc màn hình tự báo "bắt buộc").
$req = '<span class="v-req" aria-hidden="true">*</span>';

// Icon nét mảnh (SVG nội tuyến, màu theo currentColor) dùng trong form tạo mã.
$icon = function (string $name, int $size = 18): string {
    $paths = [
        'ticket' => 'M4 6h16v4a2 2 0 0 0 0 4v4H4v-4a2 2 0 0 0 0-4V6Z M14 6v2 M14 11v2 M14 16v2',
        'tag' => 'M3 12V4h8l10 10-8 8L3 12Z M7.5 8.5h.01',
        'wand' => 'M4 20 15 9 M14 4v2 M14 12v2 M10 8h2 M18 8h2 M17 5l1-1 M10 5 9 4',
        'percent' => 'M19 5 5 19 M7 9a2 2 0 1 0 0-4 2 2 0 0 0 0 4Z M17 19a2 2 0 1 0 0-4 2 2 0 0 0 0 4Z',
        'calendar' => 'M4 6h16v14H4z M4 10h16 M8 3v4 M16 3v4',
        'clock' => 'M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18Z M12 7v5l3 2',
        'globe' => 'M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18Z M3 12h18 M12 3c2.5 2.5 3.5 5.5 3.5 9s-1 6.5-3.5 9c-2.5-2.5-3.5-5.5-3.5-9s1-6.5 3.5-9Z',
        'sliders' => 'M4 6h9 M17 6h3 M4 12h3 M11 12h9 M4 18h11 M19 18h1 M15 4v4 M9 10v4 M17 16v4',
        'cart' => 'M3 4h2l2.4 11h10.2L20 8H6.2 M9 20h.01 M17 20h.01',
        'infinity' => 'M7 9a3 3 0 1 0 0 6c3 0 7-6 10-6a3 3 0 1 1 0 6c-3 0-7-6-10-6Z',
        'users' => 'M9 11a3 3 0 1 0 0-6 3 3 0 0 0 0 6Z M3 20a6 6 0 0 1 12 0 M16 5a3 3 0 0 1 0 6 M18 14a5 5 0 0 1 3 6',
        'user' => 'M12 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8Z M4 21a8 8 0 0 1 16 0',
        'layers' => 'm12 3 9 5-9 5-9-5 9-5Z M3 13l9 5 9-5',
        'info' => 'M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18Z M12 11v5 M12 8h.01',
        'power' => 'M12 3v8 M6.3 6.3a8 8 0 1 0 11.4 0',
        'file' => 'M14 3H6v18h12V7l-4-4Z M14 3v4h4 M9 14h6 M9 17h4',
        'plus' => 'M12 5v14 M5 12h14',
        'x' => 'M6 6l12 12 M18 6 6 18',
        'trash' => 'M4 7h16 M9 7V4h6v3 M6 7l1 13h10l1-13 M10 11v6 M14 11v6',
    ];
    $d = $paths[$name] ?? '';
    return '<svg class="v-svg" width="' . $size . '" height="' . $size . '" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="' . $d . '" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>';
};

admin_header(atr('Mã giảm giá'));
?>
<?php if ($message !== ''): ?><div class="alert" role="status"><?= e($message) ?></div><?php endif; ?>
<?php if ($error !== ''): ?><div class="alert danger" role="alert"><?= e($error) ?></div><?php endif; ?>

<?php if (!$ready): ?>
    <div class="alert danger" role="alert">
        <?= e(atr('Chưa tạo được bảng voucher (ứng dụng tự tạo khi chạy). Xem log lỗi PHP dòng')) ?> <code>voucher_schema</code>: thường do tài khoản DB thiếu quyền CREATE hoặc chưa có bảng members/orders.
    </div>
<?php else: ?>

    <section class="panel">
        <h2><?= e(atr('Công tắc voucher')) ?></h2>
        <p class="field-hint"><?= e(atr('Tắt thì toàn bộ mã không có tác dụng ở giỏ hàng và checkout. Đơn cũ không bị ảnh hưởng.')) ?></p>
        <?php /* Công tắc gạt: gạt là gửi form ngay. Bỏ chọn thì không gửi "enabled" → server lưu 0. */ ?>
        <form method="post" class="v-enable-form">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="switch">
            <label class="v-switch">
                <input type="checkbox" role="switch" name="enabled" value="1" id="v-enabled" aria-labelledby="v-enabled-label" <?= $enabled ? 'checked' : '' ?> onchange="this.form.requestSubmit ? this.form.requestSubmit() : this.form.submit()">
                <span class="v-switch-track" aria-hidden="true"></span>
            </label>
            <span id="v-enabled-label"><?= e(atr('Voucher đang')) ?> <strong><?= e($enabled ? atr('BẬT') : atr('TẮT')) ?></strong></span>
            <noscript><button class="btn" type="submit"><?= e(atr('Lưu')) ?></button></noscript>
        </form>

        <form method="post" class="v-max-form">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="max_per_order">
            <label class="v-f" for="v-max-per-order">
                <span class="v-label"><?= e(atr('Số mã tối đa mỗi đơn')) ?><?= $req ?></span>
                <input name="max_per_order" id="v-max-per-order" type="number" min="1" max="<?= VOUCHER_MAX_PER_ORDER_LIMIT ?>" step="1" value="<?= voucher_max_per_order() ?>" required>
            </label>
            <button class="btn" type="submit"><?= e(atr('Lưu')) ?></button>
            <small class="field-hint"><?= e(atr('Khách dùng được nhiều mã cùng lúc khi các mã đều bật "Áp dụng song song". Đặt 1 thì mỗi đơn chỉ dùng 1 mã.')) ?></small>
        </form>
    </section>

    <?php /* Form tạo mã nằm trong hộp thoại; bấm "+ Tạo mã giảm giá" ở Danh sách mã để mở. Lỗi khi lưu thì tự mở lại kèm dữ liệu cũ. */ ?>
    <dialog class="v-modal" id="v-modal" aria-labelledby="v-modal-title" data-open="<?= $old !== [] ? '1' : '0' ?>">
        <form method="post" class="v-form" id="v-form">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="create">

            <header class="v-modal-head">
                <span class="v-modal-icon"><?= $icon('ticket', 22) ?></span>
                <div>
                    <h2 id="v-modal-title"><?= e(atr('Tạo mã giảm giá')) ?></h2>
                    <p><?= e(atr('Thiết lập và quản lý ưu đãi')) ?></p>
                </div>
                <button type="button" class="v-icon-btn" data-v-close aria-label="<?= e(atr('Đóng')) ?>"><?= $icon('x') ?></button>
            </header>

            <?php if ($old !== [] && $error !== ''): ?>
                <div class="alert danger" role="alert"><?= e($error) ?></div>
            <?php endif; ?>

            <div class="v-code-line">
                <div class="v-f">
                    <label class="v-label" for="v-code"><?= e(atr('Mã voucher')) ?><?= $req ?></label>
                    <span class="v-code-row">
                        <span class="v-icon-field">
                            <?= $icon('tag') ?>
                            <input name="code" id="v-code" value="<?= $val('code') ?>" required minlength="3" maxlength="50" pattern="[A-Za-z0-9_\-]{3,50}" placeholder="<?= e(atr('VD: HONGTRA10')) ?>" autocomplete="off">
                        </span>
                        <button type="button" class="btn v-gen-btn" id="v-code-gen" title="<?= e(atr('Tạo mã ngẫu nhiên')) ?>"><?= $icon('wand', 16) ?> <?= e(atr('Tạo mã')) ?></button>
                    </span>
                </div>
                <div class="v-activate">
                    <label class="v-switch">
                        <input type="checkbox" role="switch" name="status" value="running" aria-labelledby="v-activate-label" <?= ($old['status'] ?? '') === 'running' ? 'checked' : '' ?>>
                        <span class="v-switch-track" aria-hidden="true"></span>
                    </label>
                    <span id="v-activate-label"><?= e(atr('Kích hoạt ngay')) ?></span>
                </div>
            </div>

            <div class="v-card">
                <div class="v-card-title"><?= $icon('file') ?> <?= e(atr('Mô tả mã (không bắt buộc)')) ?></div>
                <div class="v-descriptions">
                    <?php foreach (['vi' => atr('Tiếng Việt'), 'en' => atr('Tiếng Anh'), 'zh' => atr('Tiếng Trung (phồn thể)')] as $descriptionLang => $descriptionLabel): ?>
                        <label class="v-f">
                            <?= e($descriptionLabel) ?>
                            <textarea name="description_<?= $descriptionLang ?>" rows="3" maxlength="500"><?= $val('description_' . $descriptionLang) ?></textarea>
                        </label>
                    <?php endforeach; ?>
                </div>
            </div>

            <div class="v-cols">
                <!-- Cột trái: thông tin ưu đãi + thời gian hiệu lực -->
                <div class="v-card">
                    <div class="v-card-title"><?= $icon('ticket') ?> <?= e(atr('Thông tin ưu đãi')) ?></div>

                    <div class="v-type-row">
                        <div class="v-f">
                            <label class="v-label" for="v-type"><?= e(atr('Loại voucher')) ?><?= $req ?></label>
                            <span class="v-icon-field">
                                <?= $icon('percent') ?>
                                <select name="type" id="v-type">
                                    <?php foreach ($typeGroups as $groupLabel => $groupTypes): ?>
                                        <optgroup label="<?= e($groupLabel) ?>">
                                            <?php foreach ($groupTypes as $key => $meta): ?>
                                                <option value="<?= e($key) ?>"
                                                    data-value-label="<?= e($typeUi[$key]['label'] ?? atr('Giá trị')) ?>"
                                                    data-unit="<?= e($typeUi[$key]['unit'] ?? '') ?>"
                                                    data-ready="<?= $meta['ready'] ? '1' : '0' ?>"
                                                    <?= ($old['type'] ?? 'percent') === $key ? 'selected' : '' ?>>
                                                    <?= e($meta['label']) ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </optgroup>
                                    <?php endforeach; ?>
                                </select>
                            </span>
                        </div>

                        <label class="v-f" data-types="buy_x_get_y"><span class="v-label-text"><?= e(atr('Số lượng món (X)')) ?><?= $req ?></span>
                            <span class="v-input-unit">
                                <input name="config_buy_qty" type="number" min="1" step="1" value="<?= $val('config_buy_qty', '4') ?>">
                                <em><?= e(atr('ly')) ?></em>
                            </span>
                        </label>
                    </div>

                    <div class="v-pair">
                        <label class="v-f" data-types="percent fixed discount_item combo_price freeship">
                            <span class="v-label-text"><span id="v-value-label"><?= e(atr('Giá trị')) ?></span><?= $req ?></span>
                            <span class="v-input-unit">
                                <input name="value" id="v-value" type="number" min="1" step="1" value="<?= $val('value') ?>" required>
                                <em id="v-value-unit"></em>
                            </span>
                        </label>

                        <label class="v-f" data-types="percent discount_item"><?= e(atr('Giảm tối đa')) ?>
                            <span class="v-input-unit">
                                <input name="max_discount" type="number" min="1" step="1" value="<?= $val('max_discount') ?>" placeholder="<?= e(atr('Không giới hạn')) ?>">
                                <em><?= e(currency()) ?></em>
                            </span>
                        </label>

                        <label class="v-f" data-types="combo_price"><span class="v-label-text"><?= e(atr('Số món trong nhóm')) ?><?= $req ?></span>
                            <span class="v-input-unit">
                                <input name="config_qty" type="number" min="1" step="1" value="<?= $val('config_qty', '2') ?>">
                                <em><?= e(atr('món')) ?></em>
                            </span>
                        </label>
                    </div>

                    <div class="v-warn" id="v-warn" role="note" hidden><?= e(atr('⚠ Chưa được hỗ trợ tại checkout')) ?></div>

                    <div class="v-item" data-types="discount_item">
                        <label class="v-f"><span class="v-label-text"><?= e(atr('Món áp dụng')) ?><?= $req ?></span>
                            <select name="item_product_ids[]" multiple size="6" data-placeholder="<?= e(atr('Tìm và chọn món...')) ?>">
                                <?php foreach ($options['products'] as $p): ?>
                                    <option value="<?= (int)$p['id'] ?>" <?= in_array((string)$p['id'], (array)($old['item_product_ids'] ?? []), true) ? 'selected' : '' ?>><?= e($p['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                        <label class="v-check">
                            <input type="checkbox" name="auto_apply" value="1" <?= ($old === [] || !empty($old['auto_apply'])) ? 'checked' : '' ?>>
                            <?= e(atr('Tự động áp dụng khi giỏ có món này')) ?>
                        </label>
                        <label class="v-check">
                            <input type="checkbox" name="with_promo" value="1" <?= ($old === [] || !empty($old['with_promo'])) ? 'checked' : '' ?>>
                            <?= e(atr('Dùng chung với khuyến mãi khác (Mua 4 tặng 1, mini-game)')) ?>
                        </label>
                        <p class="field-hint"><?= e(atr('Chỉ giảm trên giá ly, không giảm topping và ly trong combo. Chưa áp dụng cho đơn nhóm.')) ?></p>
                    </div>

                    <label class="v-f" data-types="combo_price"><?= e(atr('Món áp dụng')) ?>
                        <select name="product_ids[]" multiple size="6" data-placeholder="<?= e(atr('Tìm và chọn món...')) ?>">
                            <?php foreach ($options['products'] as $p): ?>
                                <option value="<?= (int)$p['id'] ?>" <?= in_array((string)$p['id'], (array)($old['product_ids'] ?? []), true) ? 'selected' : '' ?>><?= e($p['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>

                    <label class="v-f" data-types="combo_price"><?= e(atr('Danh mục áp dụng')) ?>
                        <select name="category_ids[]" multiple size="5" data-placeholder="<?= e(atr('Tìm và chọn danh mục...')) ?>">
                            <?php foreach ($options['categories'] as $c): ?>
                                <option value="<?= (int)$c['id'] ?>" <?= in_array((string)$c['id'], (array)($old['category_ids'] ?? []), true) ? 'selected' : '' ?>><?= e($c['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>

                    <p class="field-hint" data-types="combo_price"><?= e(atr('Đồng giá: để trống món và danh mục nghĩa là áp dụng cho mọi đồ uống. Giảm theo món / danh mục thì bắt buộc chọn.')) ?></p>

                    <hr class="v-divider">

                    <div class="v-card-title"><?= $icon('calendar') ?> <?= e(atr('Thời gian hiệu lực')) ?></div>
                    <label class="v-f"><span class="v-label-text"><?= e(atr('Bắt đầu')) ?><?= $req ?></span>
                        <span class="v-icon-field">
                            <?= $icon('calendar', 16) ?>
                            <input name="start_at" id="v-start" type="datetime-local" value="<?= e($defaultStart) ?>" required>
                        </span>
                    </label>
                    <label class="v-f"><span class="v-label-text"><?= e(atr('Kết thúc')) ?><?= $req ?></span>
                        <span class="v-icon-field">
                            <?= $icon('calendar', 16) ?>
                            <input name="end_at" id="v-end" type="datetime-local" value="<?= e($defaultEnd) ?>" required<?= !empty($old['no_end']) ? ' disabled' : '' ?>>
                        </span>
                    </label>
                    <label class="v-check"><input type="checkbox" name="no_end" id="v-no-end" value="1"<?= !empty($old['no_end']) ? ' checked' : '' ?>> <?= e(atr('Không giới hạn thời gian (chạy cho tới khi Tạm dừng hoặc xóa)')) ?></label>
                    <div class="v-quick" role="group" aria-label="<?= e(atr('Chọn nhanh thời hạn')) ?>">
                        <span class="v-muted-icon" title="<?= e(atr('Thời hạn nhanh')) ?>"><?= $icon('clock', 16) ?></span>
                        <?php foreach ([7, 30, 90] as $days): ?>
                            <button type="button" class="v-chip<?= $old === [] && $days === 30 ? ' is-active' : '' ?>" data-days="<?= $days ?>"><?= $days ?> <?= e(atr('ngày')) ?></button>
                        <?php endforeach; ?>
                    </div>
                    <p class="v-tz"><?= $icon('globe', 16) ?> <?= e($timezoneLabel) ?></p>
                </div>

                <!-- Cột phải: điều kiện sử dụng + kết hợp mã khác -->
                <div class="v-card">
                    <div class="v-card-title"><?= $icon('sliders') ?> <?= e(atr('Điều kiện sử dụng')) ?></div>

                    <div class="v-f">
                        <label class="v-label" for="v-min-preset"><?= e(atr('Đơn hàng tối thiểu')) ?></label>
                        <span class="v-icon-field">
                            <?= $icon('cart') ?>
                            <select id="v-min-preset">
                                <option value="0"><?= e(atr('Không yêu cầu')) ?></option>
                                <?php foreach ([30000, 50000, 100000, 150000, 200000] as $preset): ?>
                                    <option value="<?= $preset ?>"><?= number_format($preset) . ' ' . e(currency()) ?></option>
                                <?php endforeach; ?>
                                <option value="custom"><?= e(atr('Tùy chọn...')) ?></option>
                            </select>
                        </span>
                        <span class="v-input-unit" id="v-min-custom" hidden>
                            <input name="min_order" id="v-min-order" type="number" min="0" step="1" value="<?= $val('min_order', '0') ?>" aria-label="<?= e(atr('Đơn hàng tối thiểu')) ?>">
                            <em><?= e(currency()) ?></em>
                        </span>
                    </div>

                    <div class="v-f">
                        <label class="v-label" for="v-quota-mode"><?= e(atr('Tổng lượt sử dụng')) ?><span class="v-req" id="v-quota-req" aria-hidden="true" hidden>*</span></label>
                        <span class="v-icon-field">
                            <?= $icon('infinity') ?>
                            <select id="v-quota-mode">
                                <option value="unlimited" <?= ($old['total_quota'] ?? '') === '' ? 'selected' : '' ?>><?= e(atr('Không giới hạn')) ?></option>
                                <option value="limited" <?= ($old['total_quota'] ?? '') !== '' ? 'selected' : '' ?>><?= e(atr('Giới hạn số lượt')) ?></option>
                            </select>
                        </span>
                        <span class="v-input-unit" id="v-quota-box" hidden>
                            <input name="total_quota" id="v-quota" type="number" min="1" step="1" value="<?= $val('total_quota') ?>" aria-label="<?= e(atr('Tổng số lượt sử dụng')) ?>">
                            <em><?= e(atr('lượt')) ?></em>
                        </span>
                    </div>

                    <div class="v-f">
                        <label class="v-label" for="v-audience"><?= e(atr('Đối tượng áp dụng')) ?></label>
                        <span class="v-icon-field">
                            <?= $icon('users') ?>
                            <select name="audience" id="v-audience">
                                <option value="all" <?= ($old['audience'] ?? 'all') === 'all' ? 'selected' : '' ?>><?= e(atr('Tất cả khách hàng')) ?></option>
                                <option value="login" <?= ($old['audience'] ?? '') === 'login' ? 'selected' : '' ?>><?= e(atr('Thành viên đăng nhập')) ?></option>
                                <option value="assigned" <?= ($old['audience'] ?? '') === 'assigned' ? 'selected' : '' ?>><?= e(atr('Chỉ khách được tặng')) ?></option>
                            </select>
                        </span>
                    </div>

                    <?php /* Chỉ hiện khi Đối tượng = "Chỉ khách được tặng". Dòng điều kiện do JS dựng từ $grantUi (lib/voucher_grant.php). */ ?>
                    <div class="v-grant" id="v-grant" hidden>
                        <strong class="v-grant-title"><?= $icon('users', 16) ?> <?= e(atr('Tài khoản được nhận mã')) ?></strong>
                        <div class="v-grant-match" role="radiogroup" aria-label="<?= e(atr('Cách khớp điều kiện')) ?>">
                            <span><?= e(atr('Khớp')) ?></span>
                            <label><input type="radio" name="grant_match" value="all" <?= ($old['grant_match'] ?? 'all') !== 'any' ? 'checked' : '' ?>> <?= e(atr('Tất cả điều kiện')) ?></label>
                            <label><input type="radio" name="grant_match" value="any" <?= ($old['grant_match'] ?? '') === 'any' ? 'checked' : '' ?>> <?= e(atr('Một trong các điều kiện')) ?></label>
                        </div>
                        <div class="v-grant-rules" id="v-grant-rules"></div>
                        <button type="button" class="v-grant-add" id="v-grant-add"><?= e(atr('+ Thêm điều kiện')) ?></button>
                        <p class="v-grant-count" id="v-grant-count" aria-live="polite"></p>
                        <label class="v-f"><?= e(atr('Phát mã')) ?>
                            <select name="grant_mode" id="v-grant-mode">
                                <option value="auto" <?= ($old['grant_mode'] ?? 'auto') !== 'once' ? 'selected' : '' ?>><?= e(atr('Tự động — phát cả cho tài khoản khớp về sau')) ?></option>
                                <option value="once" <?= ($old['grant_mode'] ?? '') === 'once' ? 'selected' : '' ?>><?= e(atr('Một lần — chỉ phát cho tài khoản đang khớp lúc lưu')) ?></option>
                            </select>
                        </label>
                    </div>
                    <template id="v-grant-row">
                        <div class="v-grant-row">
                            <select data-g="field" aria-label="<?= e(atr('Điều kiện')) ?>">
                                <?php foreach ($grantUi['fields'] as $key => $field): ?>
                                    <option value="<?= e($key) ?>"><?= e($field['label']) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <select data-g="op" aria-label="<?= e(atr('So sánh')) ?>"></select>
                            <span class="v-grant-value" data-g="value"></span>
                            <button type="button" class="v-grant-remove" data-g="remove" aria-label="<?= e(atr('Xóa điều kiện')) ?>"><?= $icon('x', 16) ?></button>                        </div>
                    </template>

                    <div class="v-f">
                        <label class="v-label" for="v-per-user"><?= e(atr('Số lượt mỗi khách')) ?></label>
                        <span class="v-icon-field">
                            <?= $icon('user') ?>
                            <input name="per_user_limit" id="v-per-user" type="number" min="1" step="1" value="<?= $val('per_user_limit', '1') ?>" placeholder="<?= e(atr('Không giới hạn')) ?>">
                        </span>
                    </div>

                    <hr class="v-divider">

                    <div class="v-combine">
                        <span class="v-muted-icon"><?= $icon('layers') ?></span>
                        <div class="v-combine-text">
                            <strong id="v-stackable-label"><?= e(atr('Kết hợp mã khác')) ?></strong>
                            <span><?= e(atr('Tối đa %s mã / đơn', voucher_max_per_order())) ?> · <a href="#v-max-per-order" data-v-goto-max><?= e(atr('Đổi')) ?></a></span>
                        </div>
                        <label class="v-switch">
                            <input type="checkbox" role="switch" name="stackable" id="v-stackable" value="1" aria-labelledby="v-stackable-label" <?= ($old === [] || !empty($old['stackable'])) ? 'checked' : '' ?>>
                            <span class="v-switch-track" aria-hidden="true"></span>
                        </label>
                    </div>
                    <p class="v-note"><?= $icon('info', 14) ?> <?= e(atr('Khi tắt, voucher không được dùng chung với mã khác.')) ?></p>
                </div>
            </div>

            <fieldset data-types="gift buy_x_get_y" id="v-rewards" class="v-rewards">
                <legend><?= e(atr('Phần thưởng')) ?><?= $req ?></legend>
                <p class="field-hint"><?= e(atr('Mua X tặng Y: nhận thưởng mỗi khi đủ X ly (20 ly với X = 10 thì nhận 2 lần). Riêng "Miễn phí ly giá thấp nhất": ly tặng nằm trong giỏ nên cần X + số ly tặng (Mua 4 tặng 1 cần 5 ly). Tặng quà: nhận 1 lần khi đơn đạt mức tối thiểu. Có thể thêm tối đa 5 phần thưởng. Chưa dùng được: "Tặng lượt chơi mini-game" (mã có phần thưởng này sẽ không áp được ở giỏ hàng).')) ?></p>
                <div id="v-reward-list"></div>
                <p class="v-r-empty" id="v-reward-empty" hidden><?= e(atr('Chưa có phần thưởng nào. Bấm "Thêm phần thưởng" bên dưới.')) ?></p>
                <div class="v-r-footer">
                    <button class="btn" type="button" id="v-reward-add"><?= e(atr('+ Thêm phần thưởng')) ?></button>
                    <span class="v-r-count" id="v-reward-count"></span>
                </div>
            </fieldset>

            <template id="v-reward-template">
                <div class="v-reward">
                    <div class="v-r-head">
                        <span class="v-r-icon" data-role="icon" aria-hidden="true"></span>
                        <div class="v-r-title">
                            <strong data-role="title"><?= e(atr('Phần thưởng')) ?></strong>
                            <span data-role="subtitle"></span>
                        </div>
                        <div class="v-r-actions">
                            <button type="button" data-role="up" title="<?= e(atr('Chuyển lên')) ?>" aria-label="<?= e(atr('Chuyển phần thưởng lên')) ?>">↑</button>
                            <button type="button" data-role="down" title="<?= e(atr('Chuyển xuống')) ?>" aria-label="<?= e(atr('Chuyển phần thưởng xuống')) ?>">↓</button>
                            <button type="button" data-role="copy" title="<?= e(atr('Nhân bản')) ?>" aria-label="<?= e(atr('Nhân bản phần thưởng')) ?>">⧉</button>
                            <button type="button" data-role="remove" class="is-danger" title="<?= e(atr('Xóa phần thưởng')) ?>" aria-label="<?= e(atr('Xóa phần thưởng')) ?>">🗑</button>
                        </div>
                    </div>

                    <div class="v-r-body">
                        <div class="v-r-grid">
                            <div class="v-r-field">
                                <label class="v-r-label"><?= e(atr('Loại phần thưởng')) ?>
                                    <select name="rewards[__i__][kind]" data-role="kind">
                                        <?php foreach ($rewardKinds as $key => $meta): ?>
                                            <option value="<?= e($key) ?>"><?= e($meta['label']) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </label>
                                <span class="v-r-badge" data-role="badge" hidden><?= e(atr('⚠ Chưa áp dụng ở checkout')) ?></span>
                            </div>

                            <div class="v-r-field">
                                <span class="v-r-label"><?= e(atr('Số lượng mỗi lần')) ?></span>
                                <div class="v-r-stepper">
                                    <button type="button" data-role="dec" aria-label="<?= e(atr('Giảm số lượng')) ?>">−</button>
                                    <input name="rewards[__i__][qty]" type="number" min="1" max="99" step="1" value="1" aria-label="<?= e(atr('Số lượng mỗi lần')) ?>">
                                    <button type="button" data-role="inc" aria-label="<?= e(atr('Tăng số lượng')) ?>">+</button>
                                    <span class="v-r-unit" data-role="unit"></span>
                                </div>
                            </div>
                        </div>

                        <p class="v-r-note" data-role="note"></p>

                        <div class="v-r-grid">
                            <div class="v-r-field" data-kinds="gift_drink gift_topping">
                                <label class="v-r-label"><?= e(atr('Cách tặng')) ?>
                                    <select name="rewards[__i__][mode]">
                                        <option value="fixed"><?= e(atr('Cố định món đã chọn')) ?></option>
                                        <option value="choose"><?= e(atr('Khách tự chọn')) ?></option>
                                    </select>
                                </label>
                            </div>

                            <div class="v-r-field" data-kinds="gift_drink">
                                <span class="v-r-label"><?= e(atr('Món tặng')) ?> <span class="v-r-hint" data-role="pick-hint"></span></span>
                                <select name="rewards[__i__][product_ids][]" multiple size="5" data-placeholder="<?= e(atr('Tìm và chọn món...')) ?>">
                                    <?php foreach ($options['products'] as $p): ?>
                                        <option value="<?= (int)$p['id'] ?>"><?= e($p['name']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="v-r-field" data-kinds="gift_topping">
                                <span class="v-r-label"><?= e(atr('Topping tặng')) ?> <span class="v-r-hint" data-role="pick-hint"></span></span>
                                <select name="rewards[__i__][topping_ids][]" multiple size="5" data-placeholder="<?= e(atr('Tìm và chọn topping...')) ?>">
                                    <?php foreach ($options['toppings'] as $t): ?>
                                        <option value="<?= (int)$t['id'] ?>"><?= e($t['name']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>

                        <div class="v-r-grid" data-kinds="pickup_gift">
                            <label class="v-r-field v-r-wide"><?= e(atr('Tên quà')) ?>
                                <input name="rewards[__i__][title]" maxlength="120" placeholder="<?= e(atr('VD: Phiếu mua hàng Bách Hóa Xanh')) ?>">
                            </label>
                            <label class="v-r-field v-r-wide"><?= e(atr('Ghi chú cho khách / nhân viên')) ?>
                                <input name="rewards[__i__][note]" maxlength="255" placeholder="<?= e(atr('VD: Nhận tại quầy, xuất trình đơn hàng')) ?>">
                            </label>
                            <label class="v-r-field"><?= e(atr('Mã đối tác (nếu có)')) ?>
                                <input name="rewards[__i__][partner_code]" maxlength="80" autocomplete="off">
                            </label>
                            <label class="v-r-field v-r-check">
                                <input type="checkbox" name="rewards[__i__][show_code]" value="1"> <?= e(atr('Hiện mã này cho khách thấy')) ?>
                            </label>
                        </div>

                        <div class="v-r-grid" data-kinds="voucher">
                            <label class="v-r-field v-r-wide"><?= e(atr('Voucher được tặng (dùng theo thời gian hiệu lực của voucher đó)')) ?>
                                <select name="rewards[__i__][voucher_id]">
                                    <?php foreach ($options['vouchers'] as $other): ?>
                                        <option value="<?= (int)$other['id'] ?>"><?= e($other['code']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </label>
                        </div>
                    </div>
                </div>
            </template>

            <footer class="v-modal-foot">
                <button type="button" class="btn" data-v-close><?= e(atr('Hủy')) ?></button>
                <button class="btn primary v-submit v-cta" type="submit"><span class="v-cta-icon"><?= $icon('plus', 14) ?></span> <?= e(atr('Tạo mã giảm giá')) ?></button>
            </footer>
        </form>
    </dialog>

    <?php /* Popup các lần dùng của một mã: bấm vào ô "Đã dùng / Tổng" trong Danh sách mã. Dữ liệu tải khi bấm (action uses_list). */ ?>
    <dialog class="v-modal v-uses-modal" id="v-uses-modal" aria-labelledby="v-uses-title">
        <div class="v-uses">
            <form id="v-uses-form" hidden><?= csrf_field() ?></form>
            <header class="v-modal-head">
                <span class="v-modal-icon"><?= $icon('ticket', 22) ?></span>
                <div>
                    <h2 id="v-uses-title"><?= e(atr('Các lần dùng mã')) ?></h2>
                    <p id="v-uses-sub"></p>
                </div>
                <button type="button" class="v-icon-btn" data-v-uses-close aria-label="<?= e(atr('Đóng')) ?>"><?= $icon('x') ?></button>
            </header>
            <p class="field-hint v-uses-state" id="v-uses-state" role="status"></p>
            <div class="table-wrap" id="v-uses-wrap" hidden>
                <table>
                    <thead>
                        <tr>
                            <th><?= e(atr('Giờ dùng')) ?></th>
                            <th><?= e(atr('Đơn hàng')) ?></th>
                            <th><?= e(atr('Khách')) ?></th>
                            <th><?= e(atr('Giảm')) ?></th>
                            <th><?= e(atr('Trạng thái')) ?></th>
                        </tr>
                    </thead>
                    <tbody id="v-uses-rows"></tbody>
                </table>
            </div>
            <footer class="v-modal-foot">
                <button type="button" class="btn" data-v-uses-close><?= e(atr('Đóng')) ?></button>
            </footer>
        </div>
    </dialog>

    <?php /* Ba tab: Danh sách mã | Loại voucher | Danh mục điều kiện nhận mã. JS chuyển tab, nhớ qua #hash. */ ?>
    <nav class="v-tabs" role="tablist" aria-label="<?= e(atr('Quản lý voucher')) ?>">
        <button type="button" role="tab" class="v-tab" id="v-tabbtn-list" data-v-tab="list" aria-controls="v-tab-list" aria-selected="<?= $activeTab === 'list' ? 'true' : 'false' ?>"><?= e(atr('1. Danh sách mã')) ?></button>
        <button type="button" role="tab" class="v-tab" id="v-tabbtn-types" data-v-tab="types" aria-controls="v-tab-types" aria-selected="<?= $activeTab === 'types' ? 'true' : 'false' ?>"><?= e(atr('2. Loại voucher')) ?></button>
        <button type="button" role="tab" class="v-tab" id="v-tabbtn-fields" data-v-tab="fields" aria-controls="v-tab-fields" aria-selected="<?= $activeTab === 'fields' ? 'true' : 'false' ?>"><?= e(atr('3. Danh mục điều kiện nhận mã')) ?></button>
    </nav>

    <div class="v-tabpanel" id="v-tab-list" role="tabpanel" aria-labelledby="v-tabbtn-list"<?= $activeTab === 'list' ? '' : ' hidden' ?>>
    <section class="panel" id="v-list">
        <div class="v-list-head">
            <h2><?= e(atr('Danh sách mã')) ?></h2>
            <button type="button" class="btn primary v-cta" data-v-open><span class="v-cta-icon"><?= $icon('plus', 14) ?></span> <?= e(atr('Tạo mã giảm giá')) ?></button>
        </div>
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th><?= e(atr('Mã')) ?></th>
                        <th><?= e(atr('Giảm')) ?></th>
                        <th><?= e(atr('Đơn tối thiểu')) ?></th>
                        <th><?= e(atr('Đã dùng / Tổng')) ?></th>
                        <th><?= e(atr('Mỗi khách')) ?></th>
                        <th><?= e(atr('Đối tượng')) ?></th>
                        <th>Song song</th>
                        <th><?= e(atr('Hiệu lực')) ?></th>
                        <th><?= e(atr('Trạng thái')) ?></th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!$vouchers): ?>
                        <tr><td colspan="10"><?= e(atr('Chưa có mã nào.')) ?></td></tr>
                    <?php endif; ?>
                    <?php foreach ($vouchers as $v): ?>
                        <?php
                        if ((int)$v['is_ended']) {
                            $label = atr('Đã hết hạn');
                        } elseif ($v['status'] === 'running' && (int)$v['is_waiting']) {
                            $label = atr('Chờ đến giờ');
                        } else {
                            $label = $statusLabels[$v['status']] ?? $v['status'];
                        }
                        ?>
                        <tr>
                            <td><code><?= e($v['code']) ?></code>
                                <?php if (!empty($voucherChildren[(int)$v['id']])): ?>
                                    <details class="v-child-codes">
                                        <summary><?= e(atr('%s mã con', count($voucherChildren[(int)$v['id']]))) ?></summary>
                                        <ul><?php foreach ($voucherChildren[(int)$v['id']] as $child): ?>
                                            <li><code><?= e($child['code']) ?></code> · <?= e($statusLabels[$child['status']] ?? $child['status']) ?> · <?= (int)$child['used_count'] ?>/<?= $child['total_quota'] === null ? '∞' : (int)$child['total_quota'] ?></li>
                                        <?php endforeach; ?></ul>
                                    </details>
                                <?php endif; ?>
                            </td>
                            <td>
                                <strong><?= e($types[$v['type']]['label'] ?? $v['type']) ?></strong><br>
                                <?= e(voucher_admin_summary($v, $rewardsByVoucher[(int)$v['id']] ?? [])) ?>
                            </td>
                            <td><?= number_format((int)$v['min_order']) ?></td>
                            <td>
                                <button type="button" class="v-uses-btn" data-v-uses="<?= (int)$v['id'] ?>" data-code="<?= e($v['code']) ?>" aria-label="<?= e(atr('Xem các lần dùng mã %s', $v['code'])) ?>" title="<?= e(atr('Xem chi tiết các lần dùng')) ?>">
                                    <?= (int)$v['used_count'] ?> / <?= $v['total_quota'] === null ? '∞' : (int)$v['total_quota'] ?>
                                </button>
                            </td>
                            <td><?= $v['audience'] === 'all' ? '∞' : (int)$v['per_user_limit'] ?></td>
                            <td>
                                <?= ['all' => atr('Tất cả'), 'login' => atr('Thành viên'), 'assigned' => atr('Khách được tặng')][$v['audience']] ?? e($v['audience']) ?>
                                <?php if ($v['audience'] === 'assigned'): ?>
                                    (<?= (int)$v['assigned_count'] ?>)
                                    <?php $grantConfig = voucher_grant_config($v); ?>
                                    <?php if ($grantConfig): ?><br><small class="field-hint"><?= e(voucher_grant_summary($grantConfig)) ?></small><?php endif; ?>
                                <?php endif; ?>
                            </td>
                            <td><?= (int)($v['stackable'] ?? 1) ? atr('Có') : atr('Không') ?></td>
                            <td><?= e(voucher_admin_from_utc($v['start_at'])) ?><br><?= $v['end_at'] === null ? atr('Không giới hạn') : e(voucher_admin_from_utc($v['end_at'])) ?></td>
                            <td><?= e($label) ?></td>
                            <td>
                                <div class="v-row-actions">
                                    <form method="post">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="toggle">
                                        <input type="hidden" name="id" value="<?= (int)$v['id'] ?>">
                                        <button class="btn" type="submit"><?= $v['status'] === 'running' ? atr('Tạm dừng') : atr('Bật') ?></button>
                                    </form>
                                    <?php $canDelete = $v['status'] !== 'running' || (int)$v['is_ended']; ?>
                                    <?php /* Chỉ xóa được khi Tạm dừng / đã hết hạn và chưa có mã con. */ ?>
                                    <form method="post" data-v-delete="<?= e($v['code']) ?>" data-v-assigned="<?= (int)$v['assigned_unused_count'] ?>" data-v-orders="<?= (int)$v['order_use_count'] ?>">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="id" value="<?= (int)$v['id'] ?>">
                                        <button class="btn v-delete-btn" type="submit"
                                            <?= $canDelete ? 'title="' . e(atr('Xóa mã %s', $v['code'])) . '"' : 'disabled title="' . e(atr('Mã đang chạy và còn hạn. Hãy bấm Tạm dừng trước khi xóa.')) . '"' ?>
                                            aria-label="<?= e(atr('Xóa mã %s', $v['code'])) ?>"><?= $icon('trash', 16) ?></button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>
    </div><?php /* hết tab Danh sách mã */ ?>

    <div class="v-tabpanel" id="v-tab-types" role="tabpanel" aria-labelledby="v-tabbtn-types"<?= $activeTab === 'types' ? '' : ' hidden' ?>>
    <?php /* Loại voucher (bảng voucher_type): MKT đề xuất (Chờ IT), IT viết code rồi bật Hoạt động. Không xóa. */ ?>
    <section class="panel" id="v-typedefs">
        <h2><?= e(atr('Loại voucher')) ?></h2>
        <p class="field-hint"><?= e(atr('MKT thêm loại mới ở form bên dưới (trạng thái')) ?> <strong><?= e(atr('Chờ IT')) ?></strong><?= e(atr('). IT viết cách tính trong code rồi bấm')) ?> <strong><?= e(atr('Bật')) ?></strong><?= e(atr('; chỉ loại')) ?> <strong><?= e(atr('Hoạt động')) ?></strong> <?= e(atr('mới có trong ô "Loại voucher" khi tạo mã. Không có chức năng xóa. Mọi thay đổi được ghi nhật ký.')) ?></p>
        <?php if (!voucher_type_table_ready()): ?>
            <div class="alert danger" role="alert"><?= e(atr('Chưa có bảng loại voucher. Xem log lỗi PHP dòng')) ?> <code>voucher_schema</code>.</div>
        <?php else: ?>
            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th><?= e(atr('Tên loại')) ?></th>
                            <th><?= e(atr('Mã loại')) ?></th>
                            <th><?= e(atr('Nhóm')) ?></th>
                            <th><?= e(atr('Trạng thái')) ?></th>
                            <th><?= e(atr('Mã đang dùng')) ?></th>
                            <th><?= e(atr('Sửa bởi')) ?></th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($types as $key => $meta): ?>
                            <tr>
                                <td>
                                    <strong><?= e($meta['label']) ?></strong>
                                    <?php if ($meta['description'] !== ''): ?><br><small class="field-hint"><?= e($meta['description']) ?></small><?php endif; ?>
                                </td>
                                <td><code><?= e($key) ?></code></td>
                                <td><?= e($meta['group_label']) ?></td>
                                <td>
                                    <?php if ($meta['status'] === 'active'): ?>
                                        <span class="v-status-active"><?= e(atr('Hoạt động')) ?></span>
                                    <?php else: ?>
                                        <span class="v-not-ready"><?= e(atr('Chờ IT')) ?></span>
                                        <?php if ($meta['has_logic']): ?><br><small class="field-hint"><?= e(atr('Code đã có, bấm Bật')) ?></small><?php endif; ?>
                                    <?php endif; ?>
                                </td>
                                <td><?= (int)$meta['used_count'] ?></td>
                                <td>
                                    <?= e((string)($meta['admin_name'] ?? '')) !== '' ? e((string)$meta['admin_name']) : '—' ?>
                                    <?php if (!empty($meta['updated_at'])): ?><br><small class="field-hint"><?= e((string)$meta['updated_at']) ?></small><?php endif; ?>
                                </td>
                                <td>
                                    <div class="v-row-actions">
                                        <button type="button" class="btn" data-v-typedef-edit='<?= e(json_encode(['key' => $key, 'label_vi' => $meta['label_vi'], 'label_en' => $meta['label_en'], 'label_zh' => $meta['label_zh'], 'group' => $meta['group_key'], 'description' => $meta['description']], JSON_UNESCAPED_UNICODE)) ?>'><?= e(atr('Sửa')) ?></button>
                                        <form method="post">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="typedef_status">
                                            <input type="hidden" name="type_key" value="<?= e($key) ?>">
                                            <?php if ($meta['status'] === 'active'): ?>
                                                <input type="hidden" name="status" value="pending">
                                                <button class="btn" type="submit"
                                                    <?= (int)$meta['used_count'] > 0 ? 'disabled title="' . e(atr('Đang có mã dùng loại này, không chuyển về Chờ IT được.')) . '"' : 'title="' . e(atr('Chuyển về Chờ IT')) . '"' ?>><?= e(atr('Tắt')) ?></button>
                                            <?php else: ?>
                                                <input type="hidden" name="status" value="active">
                                                <button class="btn primary" type="submit"
                                                    <?= $meta['has_logic'] ? 'title="' . e(atr('Bật loại này')) . '"' : 'disabled title="' . e(atr('Code chưa có cách tính cho loại này.')) . '"' ?>><?= e(atr('Bật')) ?></button>
                                            <?php endif; ?>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <form method="post" class="v-field-form" id="v-typedef-form">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="typedef_save">
                <input type="hidden" name="typedef_original" id="v-typedef-original" value="<?= e((string)($typedefOld['typedef_original'] ?? '')) ?>">
                <h3 id="v-typedef-title"><?= e(atr('Thêm loại voucher')) ?></h3>
                <div class="v-field-grid">
                    <label class="v-f" data-v-typedef-new><span class="v-label-text"><?= e(atr('Mã loại')) ?><?= $req ?></span>
                        <input name="typedef_key" id="v-typedef-key" maxlength="32" pattern="[a-z][a-z0-9_]{1,31}" value="<?= e((string)($typedefOld['typedef_key'] ?? '')) ?>" placeholder="VD: birthday_drink" autocomplete="off">
                    </label>
                    <p class="v-field-source-fixed" id="v-typedef-key-fixed" hidden></p>
                    <label class="v-f"><span class="v-label-text"><?= e(atr('Tên loại (Tiếng Việt)')) ?><?= $req ?></span>
                        <input name="typedef_label_vi" id="v-typedef-label-vi" maxlength="120" required value="<?= e((string)($typedefOld['typedef_label_vi'] ?? '')) ?>" placeholder="<?= e(atr('VD: Tặng nước sinh nhật')) ?>">
                    </label>
                    <label class="v-f"><?= e(atr('Tên loại (English)')) ?>
                        <input name="typedef_label_en" id="v-typedef-label-en" maxlength="120" value="<?= e((string)($typedefOld['typedef_label_en'] ?? '')) ?>" placeholder="<?= e(atr('Để trống thì hiện tiếng Việt')) ?>">
                    </label>
                    <label class="v-f"><?= e(atr('Tên loại (中文)')) ?>
                        <input name="typedef_label_zh" id="v-typedef-label-zh" maxlength="120" value="<?= e((string)($typedefOld['typedef_label_zh'] ?? '')) ?>" placeholder="<?= e(atr('Để trống thì hiện tiếng Việt')) ?>">
                    </label>
                    <label class="v-f"><span class="v-label-text"><?= e(atr('Nhóm')) ?><?= $req ?></span>
                        <select name="typedef_group" id="v-typedef-group" required>
                            <?php foreach (voucher_type_groups() as $groupKey => $groupNames): ?>
                                <option value="<?= e($groupKey) ?>"<?= (string)($typedefOld['typedef_group'] ?? '') === $groupKey ? ' selected' : '' ?>><?= e(voucher_type_group_label($groupKey)) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <label class="v-f v-field-wide"><?= e(atr('Mô tả')) ?>
                        <input name="typedef_description" id="v-typedef-description" maxlength="255" value="<?= e((string)($typedefOld['typedef_description'] ?? '')) ?>">
                    </label>
                </div>
                <div class="v-row-actions">
                    <button class="btn primary" type="submit" id="v-typedef-submit"><?= e(atr('Thêm loại voucher')) ?></button>
                    <button class="btn" type="button" id="v-typedef-cancel" hidden><?= e(atr('Hủy sửa')) ?></button>
                </div>
                <small class="field-hint"><?= e(atr('Mã loại không đổi được sau khi tạo. Loại mới chưa có cách tính tiền cho tới khi lập trình viên viết logic cho mã loại đó.')) ?></small>
            </form>
        <?php endif; ?>
    </section>

    <?php $renderCatalogLog('type'); ?>
    </div><?php /* hết tab Loại voucher */ ?>

    <div class="v-tabpanel" id="v-tab-fields" role="tabpanel" aria-labelledby="v-tabbtn-fields"<?= $activeTab === 'fields' ? '' : ' hidden' ?>>
    <?php /* Danh mục điều kiện nhận mã (bảng voucher_grant_fields): sửa tên + đơn vị, đổi trạng thái Chờ IT / Hoạt động. Không xóa. */ ?>
    <section class="panel" id="v-fields">
        <h2><?= e(atr('Danh mục điều kiện nhận mã')) ?></h2>
        <p class="field-hint"><?= e(atr('Các điều kiện hiện trong ô chọn khi tạo mã "Chỉ khách được tặng". Điều kiện mới do IT thêm cùng code (trạng thái')) ?> <strong><?= e(atr('Chờ IT')) ?></strong><?= e(atr('); viết xong cách tính trong code thì bấm')) ?> <strong><?= e(atr('Bật')) ?></strong><?= e(atr('. Chỉ điều kiện')) ?> <strong><?= e(atr('Hoạt động')) ?></strong> <?= e(atr('mới chọn được. Không có chức năng xóa.')) ?></p>
        <?php if (!$grantReady): ?>
            <div class="alert danger" role="alert"><?= e(atr('Chưa có bảng điều kiện. Xem log lỗi PHP dòng')) ?> <code>voucher_schema</code>.</div>
        <?php else: ?>
            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th><?= e(atr('Mã điều kiện')) ?></th>
                            <th><?= e(atr('Tên điều kiện')) ?></th>
                            <th><?= e(atr('Kiểu ô nhập')) ?></th>
                            <th><?= e(atr('Mã đang dùng')) ?></th>
                            <th><?= e(atr('Trạng thái')) ?></th>
                            <th><?= e(atr('Sửa bởi')) ?></th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php $kindLabels = voucher_grant_kind_labels(); ?>
                        <?php foreach ($grantFieldsAll as $key => $field): ?>
                            <?php $unitText = voucher_grant_unit_text($field); ?>
                            <tr class="<?= $field['has_logic'] ? '' : 'v-field-off' ?>">
                                <td><code><?= e($key) ?></code></td>
                                <td>
                                    <strong><?= e(voucher_grant_label($field)) ?></strong><?= $unitText !== '' ? ' <small class="field-hint">(' . e($unitText) . ')</small>' : '' ?>
                                </td>
                                <td><?= e($kindLabels[$field['kind']] ?? $field['kind']) ?></td>
                                <td><?= (int)$field['used_count'] ?></td>
                                <td>
                                    <?php if ($field['status'] === 'active'): ?>
                                        <span class="v-status-active"><?= e(atr('Hoạt động')) ?></span>
                                    <?php else: ?>
                                        <span class="v-not-ready"><?= e(atr('Chờ IT')) ?></span>
                                        <?php if ($field['has_logic']): ?><br><small class="field-hint"><?= e(atr('Code đã có, bấm Bật')) ?></small><?php endif; ?>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?= (string)($field['admin_name'] ?? '') !== '' ? e((string)$field['admin_name']) : '—' ?>
                                    <?php if (!empty($field['updated_at'])): ?><br><small class="field-hint"><?= e((string)$field['updated_at']) ?></small><?php endif; ?>
                                </td>
                                <td>
                                    <div class="v-row-actions">
                                        <button type="button" class="btn" data-v-field-edit='<?= e(json_encode(['key' => $key, 'label_vi' => $field['label_vi'], 'label_en' => (string)$field['label_en'], 'label_zh' => (string)$field['label_zh'], 'unit' => $field['unit']], JSON_UNESCAPED_UNICODE)) ?>'><?= e(atr('Sửa')) ?></button>
                                        <form method="post">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="field_status">
                                            <input type="hidden" name="grant_field_key" value="<?= e($key) ?>">
                                            <?php if ($field['status'] === 'active'): ?>
                                                <input type="hidden" name="status" value="pending">
                                                <button class="btn" type="submit"
                                                    <?= (int)$field['used_count'] > 0 ? 'disabled title="' . e(atr('Đang được mã dùng, không chuyển về Chờ IT được.')) . '"' : 'title="' . e(atr('Chuyển về Chờ IT')) . '"' ?>><?= e(atr('Tắt')) ?></button>
                                            <?php else: ?>
                                                <input type="hidden" name="status" value="active">
                                                <button class="btn primary" type="submit"
                                                    <?= $field['has_logic'] ? 'title="' . e(atr('Bật điều kiện này')) . '"' : 'disabled title="' . e(atr('Code chưa có cách tính cho điều kiện này.')) . '"' ?>><?= e(atr('Bật')) ?></button>
                                            <?php endif; ?>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <?php /* Form sửa: chỉ hiện khi bấm "Sửa" trên một dòng. Mã điều kiện và kiểu ô nhập không đổi được. */ ?>
            <form method="post" class="v-field-form" id="v-field-form" hidden>
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="field_save">
                <input type="hidden" name="grant_field_key" id="v-field-key" value="<?= e((string)($fieldOld['grant_field_key'] ?? '')) ?>">
                <h3 id="v-field-form-title"><?= e(atr('Sửa điều kiện')) ?></h3>
                <div class="v-field-grid">
                    <p class="v-field-source-fixed" id="v-field-key-fixed"></p>
                    <label class="v-f"><span class="v-label-text"><?= e(atr('Tên tiếng Việt')) ?><?= $req ?></span>
                        <input name="label_vi" id="v-field-label-vi" maxlength="120" required value="<?= e((string)($fieldOld['label_vi'] ?? '')) ?>">
                    </label>
                    <label class="v-f"><?= e(atr('Tên tiếng Anh')) ?>
                        <input name="label_en" id="v-field-label-en" maxlength="120" value="<?= e((string)($fieldOld['label_en'] ?? '')) ?>" placeholder="<?= e(atr('Trống thì dùng tên tiếng Việt')) ?>">
                    </label>
                    <label class="v-f"><?= e(atr('Tên tiếng Trung')) ?>
                        <input name="label_zh" id="v-field-label-zh" maxlength="120" value="<?= e((string)($fieldOld['label_zh'] ?? '')) ?>" placeholder="<?= e(atr('Trống thì dùng tên tiếng Việt')) ?>">
                    </label>
                    <label class="v-f"><?= e(atr('Đơn vị')) ?>
                        <select name="unit" id="v-field-unit">
                            <?php foreach (voucher_grant_unit_labels() as $unitKey => $unitText): ?>
                                <option value="<?= e($unitKey) ?>" <?= ($fieldOld['unit'] ?? '') === $unitKey ? 'selected' : '' ?>><?= e($unitKey === 'none' ? atr('Không có') : $unitText) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                </div>
                <div class="v-row-actions">
                    <button class="btn primary" type="submit"><?= e(atr('Lưu thay đổi')) ?></button>
                    <button class="btn" type="button" id="v-field-cancel"><?= e(atr('Hủy')) ?></button>
                </div>
                <small class="field-hint"><?= e(atr('Mã điều kiện và kiểu ô nhập không đổi được ở đây để các mã đang dùng không bị đổi nghĩa. Thêm điều kiện mới: lập trình viên viết cách tính trong')) ?> <code>voucher_grant_logic()</code> <?= e(atr('rồi thêm dòng vào bảng')) ?> <code>voucher_grant_fields</code> <?= e(atr('(trạng thái Chờ IT), sau đó bấm Bật.')) ?></small>
            </form>
        <?php endif; ?>
    </section>

    <?php $renderCatalogLog('grant_field'); ?>
    </div><?php /* hết tab Danh mục điều kiện nhận mã */ ?>

<?php endif; ?>
<style>
    .v-ac { position: relative; border: 1px solid #ccc; border-radius: 6px; padding: 4px; background: #fff; }
    .v-ac-chips { display: flex; flex-wrap: wrap; gap: 4px; }
    .v-ac-chip { display: inline-flex; align-items: center; gap: 4px; background: #e3f7ec; color: #14683f; border: 1px solid #b8e6cd; border-radius: 14px; padding: 3px 10px; font-size: 13px; font-weight: 600; }
    .v-ac-chevron { position: absolute; right: 12px; bottom: 10px; color: #8a90a2; pointer-events: none; font-size: 12px; }
    .v-ac { cursor: text; }
    .v-ac-chip button { border: 0; background: none; cursor: pointer; font-size: 14px; line-height: 1; padding: 0; }
    .v-ac input[type="text"] { border: 0; outline: 0; width: 100%; min-width: 140px; padding: 4px; box-shadow: none; }
    .v-ac-list { position: absolute; left: 0; right: 0; top: 100%; z-index: 20; margin: 2px 0 0; padding: 0; list-style: none; background: #fff; border: 1px solid #ccc; border-radius: 6px; max-height: 220px; overflow-y: auto; display: none; }
    .v-ac-list li { padding: 6px 10px; cursor: pointer; }
    .v-ac-list li:hover, .v-ac-list li.is-active { background: #eef2ff; }
    .v-ac-list li.is-empty { color: #888; cursor: default; }
    .v-ac-list li.is-selected { background: #fdecec; font-weight: 600; }
    .v-ac-list li.is-selected::after { content: "✓"; float: right; color: #c62832; }

    /* Form tạo mã dạng thẻ */
    .v-form { display: grid; gap: 16px; }
    .v-card { background: #fff; border: 1px solid #e3e6ee; border-radius: 12px; padding: 16px; display: grid; gap: 14px; align-content: start; min-width: 0; }
    .v-card-title { display: flex; align-items: center; gap: 8px; font-weight: 700; font-size: 15px; color: #24272c; }
    .v-card-title .v-svg, .v-modal-icon { color: #c62832; }
    .v-cols { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); gap: 14px; align-items: start; }
    .v-pair { display: grid; grid-template-columns: repeat(auto-fit, minmax(140px, 1fr)); gap: 12px; align-items: start; }
    .v-item { display: grid; gap: 10px; }
    .v-divider { border: 0; border-top: 1px solid #eceef2; margin: 4px 0; }

    /* Hộp thoại */
    .v-modal { width: min(880px, calc(100vw - 32px)); max-height: calc(100vh - 32px); padding: 0; border: 0; border-radius: 16px; box-shadow: 0 24px 60px rgba(16, 24, 40, .25); background: #fff; color: #24272c; }
    .v-modal::backdrop { background: rgba(16, 24, 40, .45); }
    /* Ẩn thanh cuộn của hộp thoại, vẫn cuộn được bằng chuột / vuốt khi nội dung dài hơn màn hình. */
    .v-modal { overflow-y: auto; scrollbar-width: none; -ms-overflow-style: none; }
    .v-modal::-webkit-scrollbar { display: none; }
    .v-modal .v-form { padding: 20px 24px 0; }
    .v-modal-head { display: flex; align-items: center; gap: 12px; padding-bottom: 16px; border-bottom: 1px solid #eceef2; }
    .v-modal-head h2 { margin: 0; font-size: 18px; }
    .v-modal-head p { margin: 2px 0 0; color: #6b7288; font-size: 13px; }
    .v-modal-head > div { flex: 1; min-width: 0; }
    .v-modal-icon { display: inline-flex; align-items: center; justify-content: center; width: 44px; height: 44px; border-radius: 12px; background: #fdecec; flex: none; }
    .v-icon-btn { border: 0; background: none; padding: 6px; border-radius: 8px; cursor: pointer; color: #6b7288; display: inline-flex; }
    .v-icon-btn:hover { background: #f2f4f7; }
    .v-modal-foot { position: sticky; bottom: 0; display: flex; justify-content: flex-end; gap: 10px; padding: 16px 0 20px; margin-top: 4px; border-top: 1px solid #eceef2; background: #fff; }
    .v-uses-btn { border: 0; background: none; padding: 4px 8px; margin: -4px -8px; border-radius: 8px; font: inherit; color: inherit; cursor: pointer; text-decoration: underline dotted #98a2b3; text-underline-offset: 4px; white-space: nowrap; }
    .v-uses-btn:hover { background: #f2f4f7; text-decoration-style: solid; }
    .v-uses-btn:focus-visible { outline: 2px solid #c62832; outline-offset: 2px; }
    .v-uses-modal .v-uses { padding: 20px 24px 0; }
    .v-uses-state { margin: 14px 0; }
    .v-uses-state:empty { display: none; }
    .v-uses-state.is-error { color: #c62832; }
    #v-uses-wrap { margin-top: 14px; }
    .v-use-refunded td { color: #98a2b3; }
    .v-use-tag { display: inline-block; padding: 2px 8px; border-radius: 999px; font-size: 12px; background: #e7f6ec; color: #067647; white-space: nowrap; }
    .v-use-refunded .v-use-tag { background: #f2f4f7; color: #667085; }
    .v-list-head { display: flex; align-items: center; justify-content: space-between; gap: 12px; flex-wrap: wrap; margin-bottom: 20px; }
    .v-list-head h2 { margin: 0; }
    .v-row-actions { display: flex; align-items: center; gap: 6px; }
    .v-row-actions form { margin: 0; }
    .admin-shell .admin-container .btn.v-delete-btn { min-width: 44px; padding: 8px 10px; color: #c62832; border-color: #f0c5c8; background: #fff; }
    .admin-shell .admin-container .btn.v-delete-btn:hover:not(:disabled) { background: #fdecec; border-color: #c62832; }
    .admin-shell .admin-container .btn.v-delete-btn:disabled { color: #b0b6c3; border-color: #e4e7ec; cursor: not-allowed; }
    .v-list-head .btn, .v-submit, .v-gen-btn { display: inline-flex; align-items: center; gap: 6px; }

    /* Ô có icon bên trái */
    .v-icon-field { position: relative; display: block; min-width: 0; }
    .v-icon-field > .v-svg { position: absolute; left: 12px; top: 50%; transform: translateY(-50%); color: #6b7288; pointer-events: none; }
    /* !important: quy tắc chung của admin-ui.css (:is(input:not(...)...)) có độ ưu tiên cao hơn, sẽ đè mất khoảng đệm cho icon. */
    .admin-shell .admin-container .v-icon-field > :is(input, select) { padding-left: 40px !important; width: 100%; }
    .v-code-row .v-icon-field { flex: 1; }
    .v-gen-btn { color: #c62832; border-color: #f0c5c8; background: #fff; }
    .v-muted-icon { color: #6b7288; display: inline-flex; }
    .v-quick .v-chip.is-active { border-color: #c62832; color: #c62832; background: #fdecec; }
    .v-tz { display: flex; align-items: center; gap: 6px; }

    /* Khối "Tài khoản được nhận mã" (Đối tượng = Chỉ khách được tặng) */
    .v-grant { display: grid; gap: 10px; padding: 12px; border-radius: 12px; background: #f7f8fa; border: 1px solid #eceef2; }
    .v-grant[hidden] { display: none; }
    .v-grant-title { display: inline-flex; align-items: center; gap: 6px; font-size: 14px; color: #24272c; }
    .v-grant-title .v-svg { color: #c62832; }
    .v-grant-match { display: flex; flex-wrap: wrap; align-items: center; gap: 6px 14px; font-size: 13px; color: #5b6277; }
    .v-grant-match label { display: inline-flex; align-items: center; gap: 6px; cursor: pointer; }
    .v-grant-match input { accent-color: #c62832; margin: 0; }
    .v-grant-rules { display: grid; gap: 8px; }
    .v-grant-row { display: grid; grid-template-columns: minmax(0, 1.4fr) minmax(76px, .6fr) minmax(0, 1fr) auto; gap: 6px; align-items: center; padding: 8px; background: #fff; border: 1px solid #e3e6ee; border-radius: 10px; }
    /* Ô so sánh bị ẩn: tên điều kiện chiếm luôn chỗ của nó. */
    .v-grant-row.is-single-op { grid-template-columns: minmax(0, 2fr) minmax(0, 1fr) auto; }
    .v-grant-row [data-g="op"][hidden] { display: none; }
    .admin-shell .admin-container .v-grant-row :is(select, input, textarea) { min-height: 38px; padding: 6px 8px; font-size: 13px; border-radius: 8px; width: 100%; margin: 0; }
    .admin-shell .admin-container .v-grant-row textarea { min-height: 60px; resize: vertical; }
    .v-grant-value { display: flex; align-items: center; gap: 6px; min-width: 0; }
    .v-grant-value em { font-style: normal; color: #6b7288; font-size: 12px; flex: none; }
    .v-grant-remove { border: 0; background: none; color: #8a90a2; padding: 6px; border-radius: 8px; cursor: pointer; display: inline-flex; }
    .v-grant-remove:hover { background: #fdecec; color: #c62832; }
    .v-grant-hint { grid-column: 1 / -1; color: #6b7288; font-size: 12px; }
    .v-grant-hint:empty { display: none; }
    .v-grant-add { justify-self: start; border: 1px dashed #c62832; background: #fff; color: #c62832; border-radius: 8px; padding: 6px 12px; font: inherit; font-size: 13px; font-weight: 600; cursor: pointer; }
    .v-grant-add:disabled { opacity: .45; cursor: not-allowed; }
    .v-grant-count { margin: 0; font-size: 13px; font-weight: 600; color: #24272c; }
    .v-grant-count.is-error { color: #c62832; }
    @media (max-width: 520px) {
        .v-grant-row { grid-template-columns: minmax(0, 1fr) minmax(70px, auto); }
        .v-grant-value { grid-column: 1 / 2; }
    }

    /* Danh mục điều kiện nhận mã */
    #v-fields .table-wrap { margin-top: 12px; }
    .v-field-off td { color: #98a2b3; }
    .v-tabs { display: flex; gap: 4px; flex-wrap: wrap; margin: 18px 0 12px; border-bottom: 1px solid #e3e6ee; }
    .v-tab { border: 0; background: none; padding: 10px 16px; font: inherit; font-weight: 600; color: #667085; cursor: pointer; border-bottom: 3px solid transparent; margin-bottom: -1px; }
    .v-tab:hover { color: #1d2433; }
    .v-tab[aria-selected="true"] { color: #b3182c; border-bottom-color: #b3182c; }
    .v-tab:focus-visible { outline: 2px solid #b3182c; outline-offset: -2px; border-radius: 6px; }
    .v-tabpanel[hidden] { display: none; }
    .v-status-active { display: inline-block; padding: 2px 10px; border-radius: 12px; background: #e3f7ec; color: #14683f; font-size: 12px; font-weight: 600; }
    .v-field-form { margin-top: 18px; padding: 16px; border: 1px solid #e3e6ee; border-radius: 12px; display: grid; gap: 12px; background: #fafbfc; }
    .v-field-form[hidden] { display: none; }
    .v-field-form h3 { margin: 0; font-size: 16px; }
    .v-field-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 12px; align-items: start; }
    .v-field-wide { grid-column: 1 / -1; }
    .v-field-source-fixed { grid-column: 1 / -1; margin: 0; padding: 10px 12px; border-radius: 10px; background: #eef1f8; color: #3d4560; font-size: 14px; }
    .v-field-source-fixed[hidden] { display: none; }
    .v-f[hidden] { display: none; }
    #v-typedefs .table-wrap { margin-top: 12px; }
    .v-not-ready { color: #8a5a00; background: #fff6e0; border: 1px solid #f3d9a0; border-radius: 999px; padding: 1px 8px; font-size: 12px; white-space: nowrap; }

    /* Kết hợp mã khác: công tắc gạt */
    .v-combine { display: flex; align-items: center; gap: 10px; }
    .v-combine-text { flex: 1; display: grid; gap: 2px; min-width: 0; }
    .v-combine-text span { color: #6b7288; font-size: 13px; }
    .v-switch { position: relative; display: inline-flex; flex: none; cursor: pointer; }
    .admin-body .v-switch input { position: absolute; inset: 0; width: 100%; height: 100%; margin: 0; opacity: 0; cursor: pointer; }
    .v-switch-track { width: 44px; height: 24px; border-radius: 999px; background: #d0d5dd; position: relative; transition: background .15s; }
    .v-switch-track::after { content: ""; position: absolute; top: 3px; left: 3px; width: 18px; height: 18px; border-radius: 50%; background: #fff; box-shadow: 0 1px 2px rgba(16, 24, 40, .2); transition: transform .15s; }
    .v-switch input:checked + .v-switch-track { background: #c62832; }
    .v-switch input:checked + .v-switch-track::after { transform: translateX(20px); }
    .v-switch input:focus-visible + .v-switch-track { box-shadow: 0 0 0 3px rgba(198, 40, 50, .2); }
    .v-note { display: flex; align-items: flex-start; gap: 6px; margin: 0; color: #6b7288; font-size: 13px; }
    .v-note .v-svg { flex: none; margin-top: 2px; }

    /* Mã voucher + công tắc "Kích hoạt ngay" cùng một hàng; công tắc cao bằng ô nhập */
    .v-code-line { display: flex; align-items: flex-end; gap: 16px; }
    .v-code-line > .v-f { flex: 1; }
    .v-activate { display: flex; flex: none; align-items: center; gap: 8px; min-height: 46px; font-weight: 600; font-size: 14px; }
    /* Ô chọn loại + ô "Số lượng món (X)" cùng một hàng */
    .v-type-row { display: flex; align-items: flex-end; gap: 12px; }
    .v-type-row > div.v-f { flex: 1; }
    .v-type-row > label.v-f { flex: none; width: 160px; }
    .v-descriptions { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 12px; }
    .v-f textarea { width: 100%; box-sizing: border-box; margin: 0; border-radius: 10px; resize: vertical; }

    @media (max-width: 760px) {
        .v-cols { grid-template-columns: minmax(0, 1fr); }
        .v-modal .v-form { padding: 16px 16px 0; }
        .v-code-line { flex-wrap: wrap; }
        .v-code-line > .v-f { flex-basis: 100%; }
        .v-descriptions { grid-template-columns: minmax(0, 1fr); }
    }
    .v-f { display: flex; flex-direction: column; gap: 8px; min-width: 0; color: #5b6277; font-weight: 600; font-size: 14px; }
    .v-label { color: #5b6277; font-weight: 600; font-size: 14px; }
    .v-f input:not([type="checkbox"]), .v-f select { min-height: 46px; border-radius: 10px; margin: 0; width: 100%; box-sizing: border-box; }
    .v-f input:disabled { background: #f0f2f7; color: #8a90a2; }
    .v-code-row { display: flex; gap: 8px; }
    .v-code-row input { flex: 1; font-weight: 700; letter-spacing: .5px; text-transform: uppercase; }
    .v-code-row .btn { white-space: nowrap; }
    /* Ô nhập một dòng, đơn vị nằm bên phải trong cùng ô (cao bằng các ô khác). */
    .v-input-unit { display: flex; flex-direction: row; align-items: center; gap: 8px; border: 1px solid #cfd4e0; border-radius: 10px; padding: 0 14px; min-height: 46px; box-sizing: border-box; background: #fff; }
    .v-input-unit[hidden] { display: none; }
    .v-input-unit input { flex: 1; min-width: 0; border: 0 !important; outline: 0; padding: 0 !important; min-height: 0 !important; height: 100%; box-shadow: none !important; background: transparent !important; font-size: 15px; }
    .v-input-unit em { flex: none; font-style: normal; color: #6b7288; font-weight: 400; font-size: 14px; }
    /* Bỏ viền hồng (admin-ui.css) và viền xanh khi bấm / rê chuột vào ô nhập. */
    .admin-shell .admin-container .v-f :is(input, select, textarea):is(:hover, :focus, :focus-visible) {
        outline: none;
        box-shadow: none;
        border-color: #d0d5dd;
    }
    .admin-shell .admin-container .v-input-unit input:is(:hover, :focus, :focus-visible) {
        outline: none;
        border-color: transparent;
    }
    .v-check { display: inline-flex; align-items: center; gap: 8px; font-weight: 400; color: #5b6277; cursor: pointer; }
    .v-check input { accent-color: #d7263d; width: 16px; height: 16px; min-height: 0; }
    .v-enable-form { display: flex; align-items: center; gap: 12px; }
    /* Dấu * đỏ của ô bắt buộc; .v-label-text giữ chữ nhãn + dấu * trên cùng một dòng trong cột .v-f */
    .v-req { color: #d92d20; font-weight: 700; margin-left: 3px; }
    .v-req[hidden] { display: none; }
    .v-label-text { display: inline; }

    /* Nút chính "Tạo mã giảm giá" (mở hộp thoại + gửi form). Tiền tố .admin-shell .admin-container để thắng kiểu .btn chung. */
    .admin-shell .admin-container .btn.primary.v-cta {
        display: inline-flex;
        align-items: center;
        gap: 8px;
        min-height: 44px;
        padding: 10px 18px 10px 12px;
        border: 0;
        border-radius: 12px;
        background: linear-gradient(180deg, #e0353f 0%, #c62832 100%);
        color: #fff;
        font-weight: 700;
        font-size: 15px;
        letter-spacing: .1px;
        box-shadow: 0 1px 2px rgba(16, 24, 40, .08), 0 6px 16px -6px rgba(198, 40, 50, .55);
        transition: transform .12s ease, box-shadow .12s ease, filter .12s ease;
        cursor: pointer;
    }
    .admin-shell .admin-container .btn.primary.v-cta:hover {
        filter: brightness(1.05);
        transform: translateY(-1px);
        box-shadow: 0 2px 4px rgba(16, 24, 40, .08), 0 10px 22px -8px rgba(198, 40, 50, .6);
    }
    .admin-shell .admin-container .btn.primary.v-cta:active {
        transform: translateY(0);
        box-shadow: 0 1px 2px rgba(16, 24, 40, .1);
    }
    .admin-shell .admin-container .btn.primary.v-cta:focus-visible {
        outline: none;
        box-shadow: 0 0 0 3px #fff, 0 0 0 5px rgba(198, 40, 50, .45);
    }
    .v-cta-icon {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 22px;
        height: 22px;
        border-radius: 7px;
        background: rgba(255, 255, 255, .2);
    }
    @media (prefers-reduced-motion: reduce) {
        .admin-shell .admin-container .btn.primary.v-cta { transition: none; }
        .admin-shell .admin-container .btn.primary.v-cta:hover { transform: none; }
    }
    .v-max-form { display: flex; flex-wrap: wrap; align-items: flex-end; gap: 10px; margin-top: 16px; padding-top: 14px; border-top: 1px solid #eceef2; }
    .v-max-form .v-f { width: 180px; }
    .v-max-form .field-hint { flex-basis: 100%; margin: 0; }
    .v-warn { background: #fff6e0; border: 1px solid #f3d9a0; color: #8a5a00; border-radius: 10px; padding: 12px 16px; font-size: 14px; }
    .v-warn[hidden] { display: none; }
    .v-quick { display: flex; align-items: center; flex-wrap: wrap; gap: 8px; }
    .v-chip { border: 1px solid #cfd4e0; background: #fff; border-radius: 999px; padding: 6px 14px; cursor: pointer; font-size: 13px; }
    .v-chip:hover { background: #eef1f8; }
    .v-tz { margin: 0; color: #6b7288; font-size: 14px; }
    .v-submit { min-height: 48px; font-size: 16px; }

    /* Thẻ phần thưởng */
    .v-rewards { border: 1px solid #e3e6ee; border-radius: 12px; padding: 12px 16px 16px; }
    .v-reward { border: 1px solid #e3e6ee; border-radius: 12px; margin: 12px 0; background: #fff; overflow: visible; }
    .v-r-head { display: flex; align-items: center; gap: 12px; padding: 12px 16px; background: #f4f6fb; border-bottom: 1px solid #e3e6ee; border-radius: 12px 12px 0 0; }
    .v-r-icon { display: inline-flex; align-items: center; justify-content: center; width: 40px; height: 40px; border-radius: 10px; background: #e3f7ec; border: 1px solid #b8e6cd; font-size: 20px; flex: none; }
    .v-r-title { display: flex; flex-direction: column; flex: 1; min-width: 0; }
    .v-r-title strong { font-size: 16px; }
    .v-r-title span { color: #6b7288; font-size: 13px; }
    .v-r-actions { display: flex; gap: 6px; }
    .v-r-actions button { width: 34px; height: 34px; border: 1px solid #dfe3ee; background: #fff; border-radius: 8px; cursor: pointer; font-size: 15px; line-height: 1; padding: 0; }
    .v-r-actions button:hover:not(:disabled) { background: #eef1f8; }
    .v-r-actions button:disabled { opacity: .35; cursor: default; }
    .v-r-actions .is-danger:hover { background: #fdecec; border-color: #f2b8b8; }
    .v-r-body { padding: 16px; }
    .v-r-grid { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); gap: 16px; align-items: start; margin-bottom: 12px; }
    .v-r-field { display: flex; flex-direction: column; gap: 6px; min-width: 0; }
    .v-r-wide { grid-column: 1 / -1; }
    .v-r-label { font-weight: 600; display: block; }
    .v-r-hint { font-weight: 400; color: #6b7288; }
    .v-r-help { color: #6b7288; font-size: 13px; }
    .v-r-note { margin: 0 0 12px; color: #6b7288; font-size: 13px; }
    .v-r-badge { align-self: flex-start; background: #fff6e0; border: 1px solid #f3d9a0; color: #8a5a00; border-radius: 999px; padding: 2px 10px; font-size: 12px; font-weight: 600; }
    .v-r-badge[hidden] { display: none; }
    .v-r-check { flex-direction: row; align-items: center; gap: 8px; align-self: end; }
    .v-r-stepper { display: flex; align-items: center; gap: 8px; }
    .v-r-stepper input { width: 90px; text-align: center; margin: 0; }
    .v-r-stepper button { width: 40px; height: 40px; border: 1px solid #dfe3ee; background: #fff; border-radius: 10px; cursor: pointer; font-size: 18px; line-height: 1; padding: 0; }
    .v-r-stepper button:hover { background: #eef1f8; }
    .v-r-unit { color: #6b7288; }
    .v-r-footer { display: flex; align-items: center; gap: 12px; margin-top: 8px; }
    .v-r-count { color: #6b7288; font-size: 13px; }
    .v-r-empty { color: #6b7288; margin: 8px 0; }
    @media (max-width: 640px) {
        .v-r-grid { grid-template-columns: minmax(0, 1fr); }
        .v-r-head { flex-wrap: wrap; }
    }
</style>
<?= atr_script() ?>
<script>
    // Ô chọn nhiều có gợi ý (autocomplete): gõ để tìm, bấm để thêm, hiện thành thẻ, bấm × để bỏ.
    // Giữ nguyên thẻ <select multiple> ở dưới (ẩn đi) để form vẫn gửi dữ liệu như cũ.
    window.vAutocomplete = function (select) {
        if (!select || select.dataset.acReady) return;
        select.dataset.acReady = '1';
        select.style.display = 'none';

        var box = document.createElement('div');
        box.className = 'v-ac';
        var chips = document.createElement('div');
        chips.className = 'v-ac-chips';
        var input = document.createElement('input');
        input.type = 'text';
        input.placeholder = select.dataset.placeholder || tr('Gõ để tìm...');
        input.autocomplete = 'off';
        var list = document.createElement('ul');
        list.className = 'v-ac-list';
        box.appendChild(chips);
        box.appendChild(input);
        box.appendChild(list);
        var chevron = document.createElement('span');
        chevron.className = 'v-ac-chevron';
        chevron.setAttribute('aria-hidden', 'true');
        chevron.textContent = '▾';
        box.appendChild(chevron);
        box.addEventListener('click', function () { input.focus(); });
        select.parentNode.insertBefore(box, select.nextSibling);

        var active = -1;
        function selectedOptions() {
            return Array.prototype.filter.call(select.options, function (option) { return option.selected; });
        }
        function plain(text) {
            return text.normalize('NFD').replace(/[̀-ͯ]/g, '').replace(/đ/g, 'd').replace(/Đ/g, 'd').toLowerCase();
        }
        function renderChips() {
            chips.innerHTML = '';
            Array.prototype.forEach.call(select.options, function (option) {
                if (!option.selected) return;
                var chip = document.createElement('span');
                chip.className = 'v-ac-chip';
                chip.appendChild(document.createTextNode(option.text));
                var remove = document.createElement('button');
                remove.type = 'button';
                remove.setAttribute('aria-label', tr('Bỏ %s', option.text));
                remove.textContent = '×';
                remove.addEventListener('click', function () { option.selected = false; renderChips(); renderList(); });
                chip.appendChild(remove);
                chips.appendChild(chip);
            });
            // Báo cho trang biết lựa chọn đã đổi (thẻ phần thưởng dùng để cập nhật gợi ý "đã chọn N").
            select.dispatchEvent(new CustomEvent('ac-change'));
        }
        function matches() {
            var query = plain(input.value.trim());
            return Array.prototype.filter.call(select.options, function (option) {
                return query === '' || plain(option.text).indexOf(query) !== -1;
            });
        }
        function renderList() {
            var found = matches();
            var scrollTop = list.scrollTop;
            list.innerHTML = '';
            active = found.length ? Math.min(Math.max(active, 0), found.length - 1) : -1;
            if (!found.length) {
                var empty = document.createElement('li');
                empty.className = 'is-empty';
                empty.textContent = tr('Không có kết quả');
                list.appendChild(empty);
            }
            found.forEach(function (option, index) {
                var item = document.createElement('li');
                item.textContent = option.text;
                if (index === active) item.classList.add('is-active');
                if (option.selected) item.classList.add('is-selected');
                item.setAttribute('aria-selected', option.selected ? 'true' : 'false');
                item.addEventListener('mousedown', function (event) { event.preventDefault(); pick(option); });
                list.appendChild(item);
            });
            list.dataset.count = String(found.length);
            list._options = found;
            list.scrollTop = scrollTop;
        }
        function pick(option) {
            option.selected = !option.selected;
            renderChips();
            renderList();
            input.focus();
        }
        function open() { renderList(); list.style.display = 'block'; }
        function close() { list.style.display = 'none'; }
        function highlight(next) {
            var items = list.querySelectorAll('li:not(.is-empty)');
            if (!items.length) return;
            active = (next + items.length) % items.length;
            items.forEach(function (item, index) { item.classList.toggle('is-active', index === active); });
        }

        input.addEventListener('focus', open);
        input.addEventListener('input', open);
        input.addEventListener('blur', close);
        input.addEventListener('keydown', function (event) {
            if (event.key === 'ArrowDown') { event.preventDefault(); highlight(active + 1); }
            else if (event.key === 'ArrowUp') { event.preventDefault(); highlight(active - 1); }
            else if (event.key === 'Enter') {
                event.preventDefault(); // không gửi form khi Enter trong ô tìm
                if (list._options && list._options[active]) pick(list._options[active]);
            } else if (event.key === 'Escape') { close(); }
            else if (event.key === 'Backspace' && input.value === '') {
                var selected = Array.prototype.filter.call(select.options, function (option) { return option.selected; });
                if (selected.length) { selected[selected.length - 1].selected = false; renderChips(); renderList(); }
            }
        });
        renderChips();
    };
    document.querySelectorAll('select[multiple]').forEach(window.vAutocomplete);

    // Đổi nhãn "Giá trị" và ẩn/hiện các ô cấu hình theo loại voucher đang chọn.
    (function () {
        var select = document.getElementById('v-type');
        if (!select) return;
        var valueLabel = document.getElementById('v-value-label');
        var blocks = document.querySelectorAll('[data-types]');
        function refresh() {
            var type = select.value;
            valueLabel.textContent = select.options[select.selectedIndex].getAttribute('data-value-label') || tr('Giá trị');
            blocks.forEach(function (block) {
                var show = block.getAttribute('data-types').split(' ').indexOf(type) !== -1;
                block.style.display = show ? '' : 'none';
                block.querySelectorAll('input, select').forEach(function (field) { field.disabled = !show; });
            });
        }
        select.addEventListener('change', refresh);
        refresh();
    })();

    // Form tạo mã: tạo mã ngẫu nhiên, đơn vị theo loại, cảnh báo checkout, số lượt, đơn tối thiểu, thời hạn nhanh, xem trước.
    (function () {
        var form = document.getElementById('v-form');
        if (!form) return;
        var typeSelect = document.getElementById('v-type');
        var codeInput = document.getElementById('v-code');
        var currency = <?= json_encode(currency(), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;

        // 1. Tạo mã ngẫu nhiên (bỏ các ký tự dễ nhầm: 0/O, 1/I/L).
        document.getElementById('v-code-gen').addEventListener('click', function () {
            var alphabet = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';
            var bytes = new Uint8Array(6);
            (window.crypto || window.msCrypto).getRandomValues(bytes);
            var code = 'HT';
            bytes.forEach(function (byte) { code += alphabet.charAt(byte % alphabet.length); });
            codeInput.value = code;
            codeInput.dispatchEvent(new Event('input', { bubbles: true }));
        });

        // 2. Đơn vị của ô giá trị + cảnh báo loại chưa hỗ trợ ở checkout.
        function applyType() {
            var option = typeSelect.options[typeSelect.selectedIndex];
            document.getElementById('v-value-unit').textContent = option.getAttribute('data-unit') || '';
            document.getElementById('v-warn').hidden = option.getAttribute('data-ready') === '1';
        }
        typeSelect.addEventListener('change', applyType);
        applyType();

        // 3. Tổng lượt sử dụng: "Không giới hạn" thì ẩn + khóa ô số (không gửi lên); "Giới hạn số lượt" thì hiện ô số.
        var quota = document.getElementById('v-quota');
        var quotaMode = document.getElementById('v-quota-mode');
        var quotaBox = document.getElementById('v-quota-box');
        var quotaAudience = document.getElementById('v-audience');
        function applyQuota() {
            var assigned = quotaAudience && quotaAudience.value === 'assigned';
            if (assigned) {
                quotaMode.value = 'unlimited';
            }
            quotaMode.disabled = assigned;
            var limited = !assigned && quotaMode.value === 'limited';
            quotaBox.hidden = !limited;
            quota.disabled = !limited;
            quota.required = limited;
            document.getElementById('v-quota-req').hidden = !limited;
            if (!limited) {
                quota.value = '';
            }
        }
        quotaMode.addEventListener('change', function () {
            applyQuota();
            if (quotaMode.value === 'limited') {
                quota.focus();
            }
        });
        if (quotaAudience) {
            quotaAudience.addEventListener('change', applyQuota);
        }
        applyQuota();

        // 4. Đơn tối thiểu: chọn mức có sẵn hoặc "Tùy chọn...".
        var preset = document.getElementById('v-min-preset');
        var minOrder = document.getElementById('v-min-order');
        var minBox = document.getElementById('v-min-custom');
        function syncPresetFromValue() {
            var found = Array.prototype.some.call(preset.options, function (o) { return o.value === String(minOrder.value || '0'); });
            preset.value = found ? String(minOrder.value || '0') : 'custom';
            minBox.hidden = preset.value !== 'custom';
        }
        preset.addEventListener('change', function () {
            if (preset.value === 'custom') { minBox.hidden = false; minOrder.focus(); }
            else { minBox.hidden = true; minOrder.value = preset.value; }
            render();
        });
        syncPresetFromValue();

        // 5. Thời hạn nhanh: kết thúc = bắt đầu + N ngày.
        function formatLocal(date) {
            function two(n) { return (n < 10 ? '0' : '') + n; }
            return date.getFullYear() + '-' + two(date.getMonth() + 1) + '-' + two(date.getDate()) + 'T' + two(date.getHours()) + ':' + two(date.getMinutes());
        }
        var start = document.getElementById('v-start');
        var end = document.getElementById('v-end');
        var chips = document.querySelectorAll('.v-chip[data-days]');
        function markChip(active) {
            chips.forEach(function (chip) {
                chip.classList.toggle('is-active', chip === active);
            });
        }
        chips.forEach(function (chip) {
            chip.addEventListener('click', function () {
                var base = start.value ? new Date(start.value) : new Date();
                if (isNaN(base.getTime())) base = new Date();
                base.setDate(base.getDate() + parseInt(chip.getAttribute('data-days'), 10));
                end.value = formatLocal(base);
                markChip(chip);
                render();
            });
        });
        // Tự sửa ngày thì bỏ đánh dấu chip.
        start.addEventListener('input', function () { markChip(null); });
        end.addEventListener('input', function () { markChip(null); });

        // Ô tick "Không giới hạn thời gian": khóa ô kết thúc (không gửi lên → server lưu NULL) và các nút chọn nhanh.
        var noEnd = document.getElementById('v-no-end');
        function syncNoEnd() {
            end.disabled = noEnd.checked;
            chips.forEach(function (chip) { chip.disabled = noEnd.checked; });
            if (noEnd.checked) markChip(null);
        }
        noEnd.addEventListener('change', function () { syncNoEnd(); render(); });
        syncNoEnd();

        // 6. Đối tượng "Tất cả" không đếm lượt mỗi khách: khóa ô (không gửi lên, server lưu mặc định 1 và bỏ qua),
        //    hiện "Không giới hạn"; đổi sang đối tượng khác thì trả lại số đã nhập.
        var audience = document.getElementById('v-audience');
        var perUser = document.getElementById('v-per-user');
        var savedPerUser = perUser.value || '1';
        function render() {
            var everyone = audience.value === 'all';
            if (everyone && !perUser.disabled) {
                savedPerUser = perUser.value || '1';
                perUser.value = '';
                perUser.disabled = true;
            } else if (!everyone && perUser.disabled) {
                perUser.disabled = false;
                perUser.value = savedPerUser;
            }        }
        form.addEventListener('input', render);

        // 7. Hộp thoại: nút "+ Tạo mã giảm giá" mở, × / Hủy đóng. Lưu lỗi thì trang tải lại và tự mở kèm dữ liệu cũ.
        var modal = document.getElementById('v-modal');
        document.querySelectorAll('[data-v-open]').forEach(function (button) {
            button.addEventListener('click', function () { modal.showModal(); });
        });
        modal.querySelectorAll('[data-v-close]').forEach(function (button) {
            button.addEventListener('click', function () { modal.close(); });
        });
        if (modal.dataset.open === '1') {
            modal.showModal();
        }

        // Link "Đổi" ở "Kết hợp mã khác": đóng hộp thoại, cuộn tới ô "Số mã tối đa mỗi đơn" và chọn sẵn số để gõ đè.
        var gotoMax = form.querySelector('[data-v-goto-max]');
        var maxInput = document.getElementById('v-max-per-order');
        if (gotoMax && maxInput) {
            gotoMax.addEventListener('click', function (event) {
                event.preventDefault();
                modal.close();
                maxInput.scrollIntoView({ behavior: 'smooth', block: 'center' });
                maxInput.focus({ preventScroll: true });
                maxInput.select();
            });
        }
        form.addEventListener('change', render);
        render();
    })();

    // Nút xóa mã: hỏi lại trước khi xóa (xóa hẳn, không hoàn tác được).
    document.querySelectorAll('form[data-v-delete]').forEach(function (form) {
        form.addEventListener('submit', function (event) {
            var message = tr('Xóa hẳn mã %s? Không hoàn tác được.', form.getAttribute('data-v-delete'));
            var assigned = parseInt(form.getAttribute('data-v-assigned') || '0', 10);
            var orders = parseInt(form.getAttribute('data-v-orders') || '0', 10);
            if (assigned > 0) {
                message += '\n⚠ ' + tr('%s khách đang có mã này trong ví mà CHƯA dùng, họ sẽ mất mã.', assigned);
            }
            if (orders > 0) {
                message += '\n' + tr('Mã đã dùng ở %s lượt (đơn / quà). Lịch sử các đơn đó vẫn được giữ nguyên.', orders);
            }
            if (!window.confirm(message)) {
                event.preventDefault();
            }
        });
    });

    // Khối "Tài khoản được nhận mã": hiện khi Đối tượng = Chỉ khách được tặng; thêm / xóa dòng điều kiện; đếm tài khoản khớp.
    (function () {
        var form = document.getElementById('v-form');
        var box = document.getElementById('v-grant');
        var list = document.getElementById('v-grant-rules');
        var template = document.getElementById('v-grant-row');
        var addButton = document.getElementById('v-grant-add');
        var countEl = document.getElementById('v-grant-count');
        var audience = document.getElementById('v-audience');
        if (!form || !box || !list || !template || !audience) return;
        var ui = <?= json_encode($grantUi, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;
        var previewUrl = <?= json_encode(base_url('admin/vouchers.php'), JSON_HEX_TAG | JSON_HEX_AMP) ?>;
        var timer = null;
        var requestId = 0;

        function rows() {
            return Array.prototype.slice.call(list.querySelectorAll('.v-grant-row'));
        }
        function part(row, name) {
            return row.querySelector('[data-g="' + name + '"]');
        }

        // Ô nhập giá trị theo loại ô của điều kiện (kiểu "date" tùy toán tử: số ngày hoặc tháng).
        function buildValue(row, meta, op, value) {
            var kind = meta.kind;
            var unit = meta.unit;
            var wrap = part(row, 'value');
            wrap.innerHTML = '';
            var field;
            if (kind === 'month' || (kind === 'date' && op === 'month_eq')) {
                field = document.createElement('select');
                for (var month = 1; month <= 12; month++) {
                    field.add(new Option(tr('Tháng %s', month), String(month)));
                }
                field.value = value || String(new Date().getMonth() + 1);
                unit = '';
            } else if (kind === 'number' || kind === 'date') {
                field = document.createElement('input');
                field.type = 'number';
                field.min = '0';
                field.step = '1';
                field.required = true;
                field.value = value || '';
                if (kind === 'date') unit = tr('ngày');
            } else if (kind === 'bool') {
                field = document.createElement('select');
                field.add(new Option(tr('Đúng'), '1'));
                field.add(new Option(tr('Không đúng'), '0'));
                field.value = value === '0' ? '0' : '1';
            } else if (kind === 'list') {
                field = document.createElement('textarea');
                field.placeholder = tr('Mỗi dòng một giá trị (hoặc cách nhau bằng dấu phẩy)');
                field.required = true;
                field.value = value || '';
            } else if (kind === 'text' && meta.choices && meta.choices.length && op === 'eq') {
                // Cột chữ có giá trị sẵn trong DB (vd tên hạng): chọn từ danh sách.
                field = document.createElement('select');
                meta.choices.forEach(function (choice) { field.add(new Option(choice, choice)); });
                if (value) field.value = value;
            } else {
                field = document.createElement('input');
                field.type = 'text';
                field.maxLength = 120;
                field.required = true;
                field.value = value || '';
            }
            field.setAttribute('data-g', 'input');
            field.setAttribute('aria-label', tr('Giá trị'));
            wrap.appendChild(field);
            if (unit) {
                var em = document.createElement('em');
                em.textContent = unit;
                wrap.appendChild(em);
            }
        }

        // Đổi loại điều kiện: dựng lại toán tử, ô giá trị, gợi ý.
        function applyField(row, op, value) {
            var key = part(row, 'field').value;
            var meta = ui.fields[key];
            var opSelect = part(row, 'op');
            opSelect.innerHTML = '';
            Object.keys(ui.ops[meta.kind]).forEach(function (code) {
                opSelect.add(new Option(ui.ops[meta.kind][code], code));
            });
            if (op && ui.ops[meta.kind][op]) opSelect.value = op;
            // Chỉ có một cách so sánh (Có/Không, tháng, danh sách): ẩn ô so sánh, tên điều kiện được rộng hơn.
            var single = opSelect.options.length === 1;
            opSelect.hidden = single;
            row.classList.toggle('is-single-op', single);
            buildValue(row, meta, opSelect.value, value);
        }

        // Đặt lại name theo thứ tự dòng: grant_rules[i][field|op|value].
        function renumber() {
            rows().forEach(function (row, index) {
                part(row, 'field').name = 'grant_rules[' + index + '][field]';
                part(row, 'op').name = 'grant_rules[' + index + '][op]';
                part(row, 'input').name = 'grant_rules[' + index + '][value]';
            });
            addButton.disabled = rows().length >= ui.max;
        }

        function addRow(data) {
            var row = template.content.firstElementChild.cloneNode(true);
            list.appendChild(row);
            if (data && ui.fields[data.field]) part(row, 'field').value = data.field;
            applyField(row, data && data.op, data && data.value);
            part(row, 'field').addEventListener('change', function () {
                applyField(row);
                renumber();
                refreshCount();
            });
            // Đổi toán tử có thể đổi ô giá trị (vd ngày: "trong N ngày" ↔ "tháng là").
            part(row, 'op').addEventListener('change', function () {
                buildValue(row, ui.fields[part(row, 'field').value], part(row, 'op').value);
                renumber();
                refreshCount();
            });
            part(row, 'remove').addEventListener('click', function () {
                row.remove();
                renumber();
                refreshCount();
            });
            renumber();
        }

        // Đếm tài khoản khớp: gửi ngầm cả form với action = grant_preview (chờ 300ms sau lần sửa cuối).
        function refreshCount() {
            if (box.hidden) return;
            clearTimeout(timer);
            if (rows().length === 0) {
                requestId++;
                countEl.classList.remove('is-error');
                countEl.textContent = tr('Mã không phát cho tài khoản nào.');
                return;
            }
            timer = setTimeout(function () {
                var data = new FormData(form);
                data.set('action', 'grant_preview');
                var mine = ++requestId;
                countEl.classList.remove('is-error');
                countEl.textContent = tr('Đang đếm tài khoản khớp…');
                fetch(previewUrl, { method: 'POST', body: data, credentials: 'same-origin' })
                    .then(function (response) { return response.json(); })
                    .then(function (result) {
                        if (mine !== requestId) return;
                        if (result.count === null) {
                            countEl.classList.add('is-error');
                            countEl.textContent = result.error || tr('Điều kiện chưa hợp lệ.');
                            return;
                        }
                        countEl.textContent = '👥 ' + tr('Hiện có %s tài khoản khớp', result.count.toLocaleString('vi-VN'));
                    })
                    .catch(function () {
                        if (mine !== requestId) return;
                        countEl.classList.add('is-error');
                        countEl.textContent = tr('Không đếm được, thử lại sau.');
                    });
            }, 300);
        }

        // Chỉ hiện khi Đối tượng = Chỉ khách được tặng; ẩn thì khóa các ô để không gửi lên.
        function applyAudience() {
            var show = audience.value === 'assigned';
            box.hidden = !show;
            box.querySelectorAll('input, select, textarea').forEach(function (field) { field.disabled = !show; });
            if (show) refreshCount();
        }

        addButton.addEventListener('click', function () {
            addRow(null);
            refreshCount();
            var last = rows()[rows().length - 1];
            if (last) part(last, 'field').focus();
        });
        audience.addEventListener('change', applyAudience);
        box.addEventListener('input', refreshCount);
        box.addEventListener('change', refreshCount);
        // Ngày bắt đầu ảnh hưởng điều kiện "sau khi mã bắt đầu".
        document.getElementById('v-start').addEventListener('change', refreshCount);

        if (Object.keys(ui.fields).length === 0) {
            // Danh mục trống / đã ẩn hết: không thêm được dòng điều kiện (không phát cho tài khoản nào).
            addButton.disabled = true;
            addButton.title = tr('Chưa có điều kiện nào đang hiện trong Danh mục điều kiện nhận mã.');
        } else {
            ui.old.forEach(function (data) {
                if (ui.fields[data.field]) addRow(data);
            });
        }
        applyAudience();
    })();

    // Tab: Danh sách mã | Loại voucher | Danh mục điều kiện. Đổi tab thì cập nhật #hash để tải lại vẫn giữ tab.
    (function () {
        var tabs = Array.prototype.slice.call(document.querySelectorAll('[data-v-tab]'));
        if (!tabs.length) return;
        var hashOf = { list: '#v-list', types: '#v-typedefs', fields: '#v-fields' };
        function show(name) {
            tabs.forEach(function (button) {
                var on = button.getAttribute('data-v-tab') === name;
                button.setAttribute('aria-selected', on ? 'true' : 'false');
                button.tabIndex = on ? 0 : -1;
                var panel = document.getElementById('v-tab-' + button.getAttribute('data-v-tab'));
                if (panel) panel.hidden = !on;
            });
        }
        function fromHash() {
            var hash = window.location.hash;
            return Object.keys(hashOf).find(function (name) { return hashOf[name] === hash; }) || null;
        }
        tabs.forEach(function (button, index) {
            button.addEventListener('click', function () {
                var name = button.getAttribute('data-v-tab');
                show(name);
                if (window.history && history.replaceState) history.replaceState(null, '', hashOf[name]);
            });
            // Phím mũi tên trái / phải đổi tab.
            button.addEventListener('keydown', function (event) {
                if (event.key !== 'ArrowRight' && event.key !== 'ArrowLeft') return;
                var next = tabs[(index + (event.key === 'ArrowRight' ? 1 : tabs.length - 1)) % tabs.length];
                next.click();
                next.focus();
            });
        });
        var initial = fromHash();
        if (initial) show(initial);
        else show(tabs.filter(function (b) { return b.getAttribute('aria-selected') === 'true'; })[0].getAttribute('data-v-tab'));
        window.addEventListener('hashchange', function () {
            var name = fromHash();
            if (name) show(name);
        });
    })();

    // Loại voucher: nút Sửa đổ dữ liệu vào form (mã loại khóa lại), Hủy sửa.
    (function () {
        var form = document.getElementById('v-typedef-form');
        if (!form) return;
        var original = document.getElementById('v-typedef-original');
        var keyBlock = form.querySelector('[data-v-typedef-new]');
        var keyInput = document.getElementById('v-typedef-key');
        var keyFixed = document.getElementById('v-typedef-key-fixed');
        var cancel = document.getElementById('v-typedef-cancel');

        function setMode(data) {
            var editing = !!data;
            original.value = editing ? data.key : '';
            document.getElementById('v-typedef-title').textContent = editing ? tr('Sửa loại voucher') : tr('Thêm loại voucher');
            document.getElementById('v-typedef-submit').textContent = editing ? tr('Lưu thay đổi') : tr('Thêm loại voucher');
            cancel.hidden = !editing;
            keyBlock.hidden = editing;
            keyInput.disabled = editing;
            keyInput.required = !editing;
            keyFixed.hidden = !editing;
            keyFixed.textContent = editing ? tr('Mã loại: %s', data.key) : '';
            if (editing) {
                document.getElementById('v-typedef-label-vi').value = data.label_vi;
                document.getElementById('v-typedef-label-en').value = data.label_en;
                document.getElementById('v-typedef-label-zh').value = data.label_zh;
                document.getElementById('v-typedef-group').value = data.group;
                document.getElementById('v-typedef-description').value = data.description;
            }
        }

        document.querySelectorAll('[data-v-typedef-edit]').forEach(function (button) {
            button.addEventListener('click', function () {
                setMode(JSON.parse(button.getAttribute('data-v-typedef-edit')));
                form.scrollIntoView({ behavior: 'smooth', block: 'center' });
                document.getElementById('v-typedef-label-vi').focus({ preventScroll: true });
            });
        });
        cancel.addEventListener('click', function () {
            setMode(null);
            form.reset();
        });
        setMode(null);
        keyInput.required = true;
        // Lưu bị lỗi khi đang sửa: mở lại chế độ sửa với dữ liệu vừa nhập.
        var pending = <?= json_encode((string)($typedefOld['typedef_original'] ?? ''), JSON_HEX_TAG | JSON_HEX_AMP) ?>;
        if (pending !== '') {
            var editButton = Array.prototype.find.call(document.querySelectorAll('[data-v-typedef-edit]'), function (button) {
                return JSON.parse(button.getAttribute('data-v-typedef-edit')).key === pending;
            });
            if (editButton) {
                var typed = {
                    label_vi: document.getElementById('v-typedef-label-vi').value,
                    label_en: document.getElementById('v-typedef-label-en').value,
                    label_zh: document.getElementById('v-typedef-label-zh').value,
                    group: document.getElementById('v-typedef-group').value
                };
                setMode(JSON.parse(editButton.getAttribute('data-v-typedef-edit')));
                document.getElementById('v-typedef-label-vi').value = typed.label_vi;
                document.getElementById('v-typedef-label-en').value = typed.label_en;
                document.getElementById('v-typedef-label-zh').value = typed.label_zh;
                document.getElementById('v-typedef-group').value = typed.group;
            }
        }
    })();

    // Danh mục điều kiện: nút Sửa mở form và đổ dữ liệu, Hủy đóng form, hỏi lại trước khi xóa.
    (function () {
        var form = document.getElementById('v-field-form');
        if (!form) return;
        var keyInput = document.getElementById('v-field-key');
        var keyFixed = document.getElementById('v-field-key-fixed');
        var cancel = document.getElementById('v-field-cancel');

        // data = null: đóng form. keepValues = true: giữ chữ đang có trong ô (lưu bị lỗi).
        function openEdit(data, keepValues) {
            form.hidden = !data;
            keyInput.value = data ? data.key : '';
            keyFixed.textContent = data ? tr('Mã điều kiện: %s', data.key) : '';
            if (data && !keepValues) {
                document.getElementById('v-field-label-vi').value = data.label_vi;
                document.getElementById('v-field-label-en').value = data.label_en;
                document.getElementById('v-field-label-zh').value = data.label_zh;
                document.getElementById('v-field-unit').value = data.unit;
            }
        }

        document.querySelectorAll('[data-v-field-edit]').forEach(function (button) {
            button.addEventListener('click', function () {
                openEdit(JSON.parse(button.getAttribute('data-v-field-edit')), false);
                form.scrollIntoView({ behavior: 'smooth', block: 'center' });
                document.getElementById('v-field-label-vi').focus({ preventScroll: true });
            });
        });
        cancel.addEventListener('click', function () {
            openEdit(null, false);
        });
        // Lưu bị lỗi khi đang sửa: mở lại form, giữ chữ admin vừa nhập.
        if (keyInput.value !== '') {
            var editButton = Array.prototype.find.call(document.querySelectorAll('[data-v-field-edit]'), function (button) {
                return JSON.parse(button.getAttribute('data-v-field-edit')).key === keyInput.value;
            });
            if (editButton) {
                openEdit(JSON.parse(editButton.getAttribute('data-v-field-edit')), true);
            }
        }
    })();

    // Danh sách phần thưởng dạng thẻ: thêm, xóa, nhân bản, đổi thứ tự; ẩn hiện ô theo loại phần thưởng.
    (function () {
        var list = document.getElementById('v-reward-list');
        var template = document.getElementById('v-reward-template');
        var addButton = document.getElementById('v-reward-add');
        var countEl = document.getElementById('v-reward-count');
        var emptyEl = document.getElementById('v-reward-empty');
        if (!list || !template || !addButton) return;
        var MAX = 5;
        var counter = 0;
        var kinds = <?= json_encode($rewardUi, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;
        var oldRewards = <?= json_encode($oldRewards, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;

        function rows() { return Array.prototype.slice.call(list.querySelectorAll('.v-reward')); }
        function pad(number) { return (number < 10 ? '0' : '') + number; }
        function part(row, role) { return row.querySelector('[data-role="' + role + '"]'); }
        // Số lượng tặng mỗi lần của thẻ (tối thiểu 1).
        function quantity(row) {
            var value = parseInt(row.querySelector('input[name$="[qty]"]').value, 10);
            return value > 0 ? value : 1;
        }

        // Cập nhật tiêu đề, biểu tượng, đơn vị, ghi chú và gợi ý theo loại + cách tặng đang chọn.
        function updateHead(row) {
            var kind = part(row, 'kind').value;
            var meta = kinds[kind] || {};
            var modeSelect = row.querySelector('select[name$="[mode]"]');
            var mode = modeSelect ? modeSelect.value : 'fixed';
            var isGift = kind === 'gift_drink' || kind === 'gift_topping';

            part(row, 'icon').textContent = meta.icon || '🎁';
            var subtitle = meta.title || '';
            if (isGift) subtitle = (kind === 'gift_topping' ? tr('Tặng topping') : tr('Tặng món')) + (mode === 'fixed' ? ' ' + tr('cố định') : ' - ' + tr('khách chọn'));
            part(row, 'subtitle').textContent = subtitle;
            part(row, 'unit').textContent = meta.unit || '';
            part(row, 'badge').hidden = !!meta.ready;

            var note = part(row, 'note');
            note.textContent = meta.note || '';
            note.style.display = meta.note ? '' : 'none';

            var qty = quantity(row);
            row.querySelectorAll('select[multiple]').forEach(function (picker) {
                var hint = picker.closest('.v-r-field').querySelector('[data-role="pick-hint"]');
                if (!hint) return;
                var chosen = Array.prototype.filter.call(picker.options, function (option) { return option.selected; }).length;
                hint.textContent = '· ' + (mode === 'fixed' ? tr('Chọn đúng %s món (đã chọn %s)', qty, chosen) : tr('Chọn ít nhất %s món (đã chọn %s)', qty, chosen));
            });
        }

        // Ẩn/hiện các ô theo loại phần thưởng; ô bị ẩn thì tắt để không gửi lên server.
        function applyKind(row) {
            var kind = part(row, 'kind').value;
            row.querySelectorAll('[data-kinds]').forEach(function (block) {
                var show = block.getAttribute('data-kinds').split(' ').indexOf(kind) !== -1;
                block.style.display = show ? '' : 'none';
                block.querySelectorAll('input, select').forEach(function (field) { field.disabled = !show; });
            });
            updateHead(row);
        }

        // Chọn món không bị giới hạn (như hệ mới): số món được kiểm tra khi lưu.
        function applyMode(row) {
            updateHead(row);
        }

        function renumber() {
            var all = rows();
            all.forEach(function (row, index) {
                part(row, 'title').textContent = tr('Phần thưởng %s', pad(index + 1));
                part(row, 'up').disabled = index === 0;
                part(row, 'down').disabled = index === all.length - 1;
            });
            countEl.textContent = tr('Đã thêm %s/%s', all.length, MAX);
            addButton.disabled = all.length >= MAX;
            emptyEl.hidden = all.length > 0;
        }

        // Đọc giá trị các ô của một thẻ để nhân bản.
        function collectValues(row) {
            var values = {};
            row.querySelectorAll('[name]').forEach(function (field) {
                var match = field.name.match(/^rewards\[\d+\]\[(\w+)\](\[\])?$/);
                if (!match) return;
                if (field.type === 'checkbox') values[match[1]] = field.checked;
                else if (field.multiple) values[match[1]] = Array.prototype.filter.call(field.options, function (o) { return o.selected; }).map(function (o) { return o.value; });
                else values[match[1]] = field.value;
            });
            return values;
        }

        function fillValues(row, values) {
            Object.keys(values).forEach(function (name) {
                var value = values[name];
                row.querySelectorAll('[name$="[' + name + ']"], [name$="[' + name + '][]"]').forEach(function (field) {
                    if (field.type === 'checkbox') { field.checked = !!value; }
                    else if (field.multiple && Array.isArray(value)) {
                        Array.prototype.forEach.call(field.options, function (option) { option.selected = value.indexOf(option.value) !== -1; });
                    } else { field.value = value; }
                });
            });
        }

        function addRow(values, afterRow) {
            if (rows().length >= MAX) return;
            var wrapper = document.createElement('div');
            wrapper.innerHTML = template.innerHTML.split('__i__').join(String(counter++));
            var row = wrapper.firstElementChild;
            list.insertBefore(row, afterRow ? afterRow.nextSibling : null);
            if (values) fillValues(row, values);

            row.querySelectorAll('select[multiple]').forEach(window.vAutocomplete);
            row.querySelectorAll('select[multiple]').forEach(function (picker) {
                picker.addEventListener('ac-change', function () { updateHead(row); });
            });
            part(row, 'kind').addEventListener('change', function () { applyKind(row); });
            var modeSelect = row.querySelector('select[name$="[mode]"]');
            if (modeSelect) modeSelect.addEventListener('change', function () { applyMode(row); });

            var qty = row.querySelector('input[name$="[qty]"]');
            function step(delta) {
                var next = (parseInt(qty.value, 10) || 1) + delta;
                qty.value = String(Math.min(99, Math.max(1, next)));
                applyMode(row); // đổi số lượng thì đổi luôn số món được chọn
            }
            qty.addEventListener('input', function () { applyMode(row); });
            part(row, 'dec').addEventListener('click', function () { step(-1); });
            part(row, 'inc').addEventListener('click', function () { step(1); });

            part(row, 'remove').addEventListener('click', function () { row.remove(); renumber(); });
            part(row, 'copy').addEventListener('click', function () { addRow(collectValues(row), row); });
            part(row, 'up').addEventListener('click', function () {
                if (row.previousElementSibling) list.insertBefore(row, row.previousElementSibling);
                renumber();
            });
            part(row, 'down').addEventListener('click', function () {
                if (row.nextElementSibling) list.insertBefore(row.nextElementSibling, row);
                renumber();
            });

            applyMode(row);
            applyKind(row);
            renumber();
        }

        addButton.addEventListener('click', function () { addRow(null, null); });        if (oldRewards.length) { oldRewards.forEach(function (values) { addRow(values, null); }); } else { addRow(null, null); }
    })();

    // Popup các lần dùng mã: bấm ô "Đã dùng / Tổng" thì tải danh sách (action uses_list) rồi hiện trong hộp thoại.
    (function () {
        var dialog = document.getElementById('v-uses-modal');
        var form = document.getElementById('v-uses-form');
        if (!dialog || !form) return;
        var sub = document.getElementById('v-uses-sub');
        var state = document.getElementById('v-uses-state');
        var wrap = document.getElementById('v-uses-wrap');
        var body = document.getElementById('v-uses-rows');
        var url = <?= json_encode(base_url('admin/vouchers.php'), JSON_HEX_TAG | JSON_HEX_AMP) ?>;
        var currency = <?= json_encode(currency(), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;
        var requestId = 0;

        function setState(text, isError) {
            state.textContent = text;
            state.classList.toggle('is-error', !!isError);
        }

        function cell(text) {
            var td = document.createElement('td');
            td.textContent = text;
            return td;
        }

        function render(result) {
            body.innerHTML = '';
            var total = result.redeemed + result.refunded;
            sub.textContent = result.code + ' · ' + tr('%s lượt dùng', result.redeemed) + (result.refunded ? ' (' + tr('%s đã hoàn', result.refunded) + ')' : '');
            if (total === 0) {
                wrap.hidden = true;
                setState(tr('Chưa có lượt dùng nào.'), false);
                return;
            }
            result.rows.forEach(function (row) {
                var tr = document.createElement('tr');
                if (row.status === 'refunded') tr.className = 'v-use-refunded';
                tr.appendChild(cell(row.used_at));
                var orderCell = document.createElement('td');
                var link = document.createElement('a');
                link.href = row.order_url;
                link.textContent = row.order_no;
                orderCell.appendChild(link);
                tr.appendChild(orderCell);
                tr.appendChild(cell(row.customer + (row.phone ? ' · ' + row.phone : '')));
                tr.appendChild(cell(row.discount > 0 ? row.discount.toLocaleString('vi-VN') + currency : tr('Tặng quà')));
                var statusCell = document.createElement('td');
                var tag = document.createElement('span');
                tag.className = 'v-use-tag';
                tag.textContent = row.status === 'refunded' ? tr('Đã hoàn') : tr('Đã dùng');
                statusCell.appendChild(tag);
                tr.appendChild(statusCell);
                body.appendChild(tr);
            });
            wrap.hidden = false;
            setState(result.more ? tr('Hiển thị %s lần gần nhất trong %s lần.', result.rows.length, total) : '', false);
        }

        document.querySelectorAll('[data-v-uses]').forEach(function (button) {
            button.addEventListener('click', function () {
                var mine = ++requestId;
                sub.textContent = button.getAttribute('data-code');
                wrap.hidden = true;
                body.innerHTML = '';
                setState(tr('Đang tải…'), false);
                dialog.showModal();
                var data = new FormData(form);
                data.set('action', 'uses_list');
                data.set('voucher_id', button.getAttribute('data-v-uses'));
                fetch(url, { method: 'POST', body: data, credentials: 'same-origin' })
                    .then(function (response) { return response.json(); })
                    .then(function (result) {
                        if (mine !== requestId) return;
                        if (result.error) {
                            setState(result.error, true);
                            return;
                        }
                        render(result);
                    })
                    .catch(function () {
                        if (mine !== requestId) return;
                        setState(tr('Không tải được, thử lại sau.'), true);
                    });
            });
        });
        dialog.querySelectorAll('[data-v-uses-close]').forEach(function (button) {
            button.addEventListener('click', function () { dialog.close(); });
        });
    })();
</script>
<?php admin_footer(); ?>
