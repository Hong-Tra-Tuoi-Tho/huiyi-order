<?php
require __DIR__ . '/../lib/bootstrap.php';
require __DIR__ . '/../lib/layout.php';
require_once __DIR__ . '/../lib/mini_game_spin.php';
require_once __DIR__ . '/../lib/voucher_admin.php';
require_admin();
hms_schema();

/** Toàn bộ dữ liệu trang cần để vẽ: cài đặt, các ô, voucher mẫu chọn được. */
function hms_admin_state(): array
{
    $settings = hms_setting_rows();
    $segments = array_map(static fn(array $row): array => [
        'id' => (int)$row['id'],
        'name_vi' => $row['label_vi'],
        'name_en' => (string)$row['label_en'],
        'name_zh' => (string)$row['label_zh'],
        'image' => (string)$row['icon_image'],
        'percent' => (int)$row['percent'],
        'lucky' => (int)$row['is_lucky_miss'] === 1,
        'voucher_id' => $row['voucher_id'] === null ? null : (int)$row['voucher_id'],
        'active' => (int)$row['active'] === 1,
    ], hms_segments());
    $types = voucher_types();
    $vouchers = array_map(static function (array $row) use ($types): array {
        $type = $types[$row['type']]['label'] ?? $row['type'];
        $summary = voucher_admin_summary($row, voucher_rewards_of((int)$row['id']));
        return ['id' => (int)$row['id'], 'code' => $row['code'], 'label' => $row['code'] . ' · ' . $type . ' · ' . $summary];
    }, hms_voucher_templates());
    return [
        'settings' => [
            'enabled' => $settings['mini_game_enabled'] === '1',
            'flip_enabled' => flip_game_enabled(),
            'drinks_per_chance' => (int)$settings['mini_game_drinks_per_chance'],
            'background' => $settings['mini_game_background'],
        ],
        'segments' => $segments,
        'vouchers' => $vouchers,
    ];
}

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    verify_csrf();
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, private');
    $action = is_string($_POST['action'] ?? null) ? $_POST['action'] : '';
    $errors = [
        'vouchers_disabled' => atr('Tính năng mã giảm giá đang tắt nên khách trúng mã cũng không dùng được. Bật ở trang Mã giảm giá trước.'),
        'needs_two_segments' => atr('Cần ít nhất 2 ô đang bật.'),
        'percent_total_invalid' => atr('Tổng tỉ lệ các ô đang bật phải đúng 100%.'),
        'prize_segment_needs_voucher' => atr('Mỗi ô có quà phải gắn voucher.'),
        'lucky_segment_has_voucher' => atr('Ô không có quà thì không gắn voucher.'),
        'invalid_voucher_template' => atr('Voucher phải là voucher mẫu hợp lệ.'),
        'invalid_drinks_per_chance' => atr('Số ly cho 1 lượt chơi phải từ 1 đến 100.'),
        'invalid_background' => atr('Ảnh nền không hợp lệ.'),
        'background_required' => atr('Vui lòng chọn ảnh nền.'),
        'invalid_percent' => atr('Tỉ lệ phải là số nguyên từ 0 đến 100.'),
        'name_vi_required' => atr('Vui lòng nhập tên ô tiếng Việt.'),
        'name_en_required' => atr('Vui lòng nhập tên ô tiếng Anh.'),
        'name_zh_required' => atr('Vui lòng nhập tên ô tiếng Trung.'),
        'segment_not_found' => atr('Không tìm thấy ô này.'),
        'game_media_size' => $action === 'upload_background' ? atr('Ảnh nền quá lớn (tối đa 2MB).') : atr('Ảnh quá lớn (tối đa 100KB).'),
        'game_media_type' => atr('Ảnh không hợp lệ (chỉ nhận jpg, png, webp).'),
        'game_media_dimensions' => atr('Mỗi cạnh ảnh không được vượt quá 4096 pixel.'),
        'game_media_upload' => atr('Ảnh chưa tải lên xong, hãy chọn lại.'),
    ];
    try {
        if ($action === 'save_settings') {
            hms_save_settings($_POST);
            $message = atr('Đã lưu cài đặt mini-game');
        } elseif ($action === 'upload_background') {
            $file = is_array($_FILES['background_image'] ?? null) ? $_FILES['background_image'] : ['error' => UPLOAD_ERR_NO_FILE];
            hms_save_background($file);
            $message = atr('Đã lưu ảnh nền');
        } elseif ($action === 'save_segment') {
            $file = is_array($_FILES['image'] ?? null) ? $_FILES['image'] : ['error' => UPLOAD_ERR_NO_FILE];
            $message = ($_POST['id'] ?? '0') === '0' ? atr('Đã thêm ô mới') : atr('Đã cập nhật ô');
            hms_save_segment($_POST, $file);
        } elseif ($action === 'set_percent') {
            hms_set_percent($_POST);
            $message = atr('Đã lưu tỉ lệ');
        } elseif ($action === 'set_active') {
            hms_set_active($_POST);
            $message = atr('Đã cập nhật trạng thái ô');
        } else {
            hms_fail('invalid_configuration');
        }
        $reply = ['ok' => true, 'message' => $message, 'state' => hms_admin_state()];
    } catch (MiniGameSpinException | InvalidArgumentException $exception) {
        http_response_code(422);
        $reply = ['ok' => false, 'message' => $errors[$exception->getMessage()] ?? atr('Dữ liệu không hợp lệ.')];
    } catch (Throwable $exception) {
        error_log('[mini-game-admin] ' . get_class($exception) . ': ' . $exception->getMessage());
        http_response_code(500);
        $reply = ['ok' => false, 'message' => atr('Có lỗi xảy ra, vui lòng thử lại.')];
    }
    echo json_encode($reply, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    exit;
}

$boot = [
    'state' => hms_admin_state(),
    'csrf' => csrf_token(),
    'url' => base_url('admin/mini-game.php'),
    'base' => rtrim(base_url(''), '/') . '/',
    'presets' => hms_background_presets(),
    'lang' => current_lang(),
];
admin_header(atr('Vòng quay may mắn'));
?>
<link rel="stylesheet" href="<?= e(base_url('assets/css/admin-permissions.css?v=23')) ?>">
<link rel="stylesheet" href="<?= e(base_url('assets/css/mini-game-admin.css?v=2')) ?>">

<div class="hms" data-hms>
    <p class="hms-toast" data-hms-toast role="status" hidden></p>
    <nav class="hms-tabs" role="tablist">
        <button type="button" role="tab" data-hms-tab="config" aria-selected="true"><?= e(atr('Cấu hình Mini Game')) ?></button>
        <button type="button" role="tab" data-hms-tab="test" aria-selected="false"><?= e(atr('Kiểm tra')) ?></button>
    </nav>

    <div data-hms-panel="config">
        <section class="hms-card">
            <header class="hms-card-head">
                <h2><?= e(atr('Cài đặt chung')) ?></h2>
                <label class="hms-switch-label"><span data-hms-status></span>
                    <input type="checkbox" class="hms-switch" data-hms-enabled aria-label="<?= e(atr('Trạng thái mini-game')) ?>">
                </label>
            </header>
            <div class="hms-grid">
                <div>
                    <h3><?= e(atr('Điều kiện lượt chơi')) ?></h3>
                    <span class="hms-suffix"><input type="number" min="1" max="100" step="1" data-hms-drinks aria-label="<?= e(atr('Số ly cho 1 lượt chơi')) ?>"><em><?= e(atr('ly / lượt')) ?></em></span>
                    <p class="hms-hint" data-hms-drinks-hint></p>
                </div>
                <div>
                    <h3><?= e(atr('Nền trang chơi')) ?></h3>
                    <div class="hms-swatches" data-hms-swatches></div>
                    <input type="file" accept="image/jpeg,image/png,image/webp" data-hms-bg-file hidden>
                    <p class="hms-hint"><?= e(atr('Chọn màu, hoặc bấm + để tải ảnh từ máy (JPG, PNG, WebP · tối đa 2MB · nên dùng 1200 × 1560).')) ?></p>
                </div>
            </div>
        </section>

        <section class="hms-card">
            <header class="hms-card-head">
                <h2><?= e(atr('Các ô thẻ trên vòng quay')) ?></h2>
                <button type="button" class="btn hrp-btn-secondary" data-hms-add><?= e(atr('+ Thêm ô')) ?></button>
            </header>
            <p class="hms-locked" data-hms-locked hidden><?= e(atr('Mini-game đang bật nên chưa sửa được các ô. Hãy tắt mini-game, sửa xong rồi bật lại.')) ?></p>
            <p class="hms-hint"><?= sprintf(e(atr('Quà cấu hình ở voucher mẫu: vào %s, chọn "Chỉ khách được tặng" và không thêm điều kiện nào.')), '<a href="vouchers.php">' . e(atr('Mã giảm giá')) . '</a>') ?></p>
            <div class="table-wrap">
                <table class="hms-table">
                    <thead><tr><th><?= e(atr('Hình ảnh')) ?></th><th><?= e(atr('Tên ô')) ?></th><th><?= e(atr('Tỉ lệ trúng')) ?></th><th>Voucher</th><th><?= e(atr('Thao tác')) ?></th></tr></thead>
                    <tbody data-hms-rows></tbody>
                </table>
            </div>
            <div class="hms-total" data-hms-total>
                <strong data-hms-total-text></strong>
                <span class="hms-bar"><i data-hms-bar></i></span>
                <span class="hms-chip" data-hms-chip></span>
            </div>
        </section>
    </div>

    <div data-hms-panel="test" hidden>
        <div class="hms-test-actions">
            <button type="button" class="btn hrp-btn-cancel" data-hms-shuffle><?= e(atr('Xáo vị trí')) ?></button>
            <button type="button" class="btn hrp-btn-secondary" data-hms-simulate><?= e(atr('Mô phỏng 1000 lần')) ?></button>
        </div>
        <p class="hms-locked" data-hms-test-alert></p>
        <div class="hms-test">
            <div class="hms-board" data-hms-board>
                <div class="hms-ring" data-hms-ring>
                    <button type="button" class="hms-spin" data-hms-spin><?= e(atr('QUAY')) ?></button>
                </div>
                <p class="hms-notice" data-hms-notice aria-live="polite"></p>
            </div>
            <div>
                <section class="hms-card">
                    <header class="hms-card-head">
                        <h2><?= e(atr('Lịch sử quay thử')) ?></h2>
                        <button type="button" class="btn hrp-btn-cancel" data-hms-clear><?= e(atr('Xóa lịch sử')) ?></button>
                    </header>
                    <p class="hms-hint"><?= e(atr('Lưu trên trình duyệt này, tối đa 50 lần.')) ?></p>
                    <ol class="hms-history" data-hms-history></ol>
                </section>
                <section class="hms-card" data-hms-sim hidden>
                    <h2><?= e(atr('Kết quả mô phỏng 1000 lần')) ?></h2>
                    <table class="hms-table">
                        <thead><tr><th><?= e(atr('Ô')) ?></th><th><?= e(atr('Kỳ vọng')) ?></th><th><?= e(atr('Thực tế')) ?></th><th><?= e(atr('Chênh')) ?></th></tr></thead>
                        <tbody data-hms-sim-rows></tbody>
                    </table>
                </section>
            </div>
        </div>
    </div>

    <dialog class="hms-dialog" data-hms-dialog>
        <form data-hms-form>
            <h2 data-hms-dialog-title></h2>
            <input type="hidden" name="id">
            <fieldset>
                <legend><?= e(atr('Tên phần thưởng')) ?></legend>
                <label>VI<input name="name_vi" maxlength="120" required placeholder="<?= e(atr('Tên tiếng Việt')) ?>"></label>
                <label>EN<input name="name_en" maxlength="120" required placeholder="<?= e(atr('Tên tiếng Anh')) ?>"></label>
                <label>繁中<input name="name_zh" maxlength="120" required placeholder="<?= e(atr('Tên tiếng Trung phồn thể')) ?>"></label>
            </fieldset>
            <fieldset>
                <legend><?= e(atr('Hình ảnh')) ?></legend>
                <img data-hms-image-preview alt="" hidden>
                <input type="file" name="image" accept="image/jpeg,image/png,image/webp">
                <button type="button" class="btn hrp-btn-cancel" data-hms-image-remove hidden><?= e(atr('Bỏ ảnh')) ?></button>
                <small><?= e(atr('JPG, PNG, WebP · Dung lượng tối đa 100KB')) ?></small>
            </fieldset>
            <fieldset>
                <legend><?= e(atr('Cấu hình phần thưởng')) ?></legend>
                <label class="hms-check"><?= e(atr('Ô không có quà (Chúc bạn may mắn lần sau)')) ?><input type="checkbox" class="hms-switch" data-hms-lucky></label>
                <label data-hms-voucher-field><?= e(atr('Voucher cấp khi trúng')) ?><select name="voucher_id"></select></label>
                <label><?= e(atr('Tỉ lệ trúng (%)')) ?><input type="number" name="percent" min="0" max="100" step="1" required></label>
            </fieldset>
            <p class="hms-error" data-hms-form-error role="alert" hidden></p>
            <footer>
                <button type="button" class="btn hrp-btn-cancel" data-hms-cancel><?= e(atr('Hủy')) ?></button>
                <button type="submit" class="btn hrp-btn-primary" data-hms-save><?= e(atr('Lưu')) ?></button>
            </footer>
        </form>
    </dialog>
</div>

<script type="application/json" id="hms-boot"><?= json_encode($boot, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_THROW_ON_ERROR) ?></script>
<?= atr_script() ?>
<script defer src="<?= e(base_url('assets/js/mini-game-admin.js?v=6')) ?>"></script>
<?php admin_footer(); ?>
