<?php
// Vòng quay trong popup ở trang thanh toán. Cần $wheel (số lượt, kết quả đã quay, mã nhóm) do checkout.php tính.
// Chỉ vẽ giao diện: ô trúng do actions/mini_game_spin.php quyết định ở server.
require_once __DIR__ . '/../lib/mini_game_spin.php';

$lang = current_lang();
$texts = [
    'vi' => [
        'title' => 'Quay thẻ may mắn',
        'unit' => 'lượt',
        'close' => 'Đóng',
        'spin' => 'QUAY',
        'spinning' => 'Đang quay...',
        'miss' => 'Chúc bạn may mắn lần sau!',
        'win' => 'Chúc mừng! Bạn trúng {name}',
        'won' => 'Quà đã quay trong đơn này',
        'error' => 'Chưa quay được, vui lòng tải lại trang.',
    ],
    'en' => [
        'title' => 'Lucky spin',
        'unit' => 'left',
        'close' => 'Close',
        'spin' => 'SPIN',
        'spinning' => 'Spinning...',
        'miss' => 'Better luck next time!',
        'win' => 'Congratulations! You won {name}',
        'won' => 'Spins in this order',
        'error' => 'Unable to spin. Please reload the page.',
    ],
    'zh' => [
        'title' => '幸運轉盤',
        'unit' => '次',
        'close' => '關閉',
        'spin' => '開始',
        'spinning' => '轉動中...',
        'miss' => '銘謝惠顧，下次好運！',
        'win' => '恭喜！您抽中 {name}',
        'won' => '本訂單的抽獎結果',
        'error' => '暫時無法抽獎，請重新整理頁面。',
    ],
];
$text = $texts[$lang] ?? $texts['vi'];

// Ô đang bật và có tỉ lệ > 0: ô 0% không bao giờ trúng nên không vẽ.
$wheelSegments = [];
foreach (hms_segments() as $row) {
    if ((int)$row['active'] !== 1 || (int)$row['percent'] <= 0) {
        continue;
    }
    $name = (string)($row['label_' . $lang] ?? '');
    if ($name === '') {
        $name = (string)$row['label_vi'];
    }
    $wheelSegments[] = [
        'id' => (int)$row['id'],
        'name' => $name,
        'image' => (string)$row['icon_image'] !== '' ? base_url((string)$row['icon_image']) : '',
        'lucky' => (int)$row['is_lucky_miss'] === 1,
    ];
}

$background = hms_setting_rows()['mini_game_background'];
if (!hms_background_valid($background)) {
    $background = hms_background_presets()[0];
}
if (str_starts_with($background, 'uploads/')) {
    $background = 'url("' . base_url($background) . '") center / cover';
} elseif (preg_match('~\Ahttps?://~', $background)) {
    $background = 'url("' . $background . '") center / cover';
}

$wheelData = [
    'api' => base_url('actions/mini_game_spin.php'),
    'csrf' => csrf_token(),
    'segments' => $wheelSegments,
    'balance' => $wheel['remaining'],
    'group' => $wheel['group'],
    'text' => $text,
];
?>
<link rel="stylesheet" href="<?= e(base_url('minigame/assets/wheel.css?v=20')) ?>">
<header class="wheel-dialog-header">
        <span class="wheel-dialog-icon" aria-hidden="true">
            <svg viewBox="0 0 24 24">
                <path d="M4 9h16v11H4zM3 6h18v3H3zM12 6v14M12 6c-1-3-5-4-5-1.5S10 6 12 6zm0 0c1-3 5-4 5-1.5S14 6 12 6z"/>
            </svg>
        </span>
        <h2><?= e($text['title']) ?></h2>
        <button type="button" class="wheel-dialog-close" aria-label="<?= e($text['close']) ?>" onclick="closeMinigameModal()">✕</button>
    </header>
<div class="wheel-game" data-wheel style="background: <?= e($background) ?>">
    <div class="wheel-won" data-wheel-won <?= $wheel['results'] ? '' : 'hidden' ?>>
        <!-- Quà mới nhất đứng đầu để nhìn vào là thấy ngay -->
        <ul aria-label="<?= e($text['won']) ?>">
            <?php foreach (array_reverse($wheel['results']) as $result): ?>
                <?php $prizeName = hms_segment_name($result); ?>
                <li title="<?= e($prizeName) ?>">
                    <?php if ((string)$result['icon_image'] !== ''): ?>
                        <img src="<?= e(base_url((string)$result['icon_image'])) ?>" alt="<?= e($prizeName) ?>">
                    <?php else: ?>
                        <b role="img" aria-label="<?= e($prizeName) ?>"><?= (int)$result['is_lucky_miss'] === 1 ? '🍀' : '🎁' ?></b>
                    <?php endif; ?>
                </li>
            <?php endforeach; ?>
        </ul>
        <!-- Từ quà thứ 3: dấu + đè lên ảnh cuối hàng, bấm mở popup xem tất cả (CSS tự hiện nút) -->
        <button type="button" class="wheel-more" data-wheel-more aria-label="<?= e($text['won']) ?>">+</button>
    </div>

    <div class="wheel-ring" data-wheel-ring>
        <button type="button" class="wheel-spin" data-wheel-spin disabled>
            <span><?= e($text['spin']) ?></span>
            <!-- Số lượt còn lại nằm ngay trong nút -->
            <small class="wheel-count">
                <strong data-wheel-balance><?= (int)$wheel['remaining'] ?></strong>
                <?= e($text['unit']) ?>
            </small>
        </button>
    </div>

    <p class="wheel-notice" data-wheel-notice role="status" aria-live="polite"></p>

    <!-- Popup toàn bộ quà đã quay, chạm vào bất kỳ đâu ngoài bảng quà để đóng -->
    <div class="wheel-all" data-wheel-all role="dialog" aria-label="<?= e($text['won']) ?>" hidden>
        <div class="wheel-all-box">
            <button type="button" class="wheel-all-close" aria-label="<?= e($text['close']) ?>">✕</button>
            <ul></ul>
        </div>
    </div>

    <!-- Popup ảnh ô vừa quay trúng, tự đóng sau 3 giây -->
    <div class="wheel-popup" data-wheel-popup role="alertdialog" hidden>
        <div data-wheel-popup-art></div>
        <strong data-wheel-popup-title></strong>
    </div>

    <script type="application/json" data-wheel-data><?= json_encode($wheelData, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_THROW_ON_ERROR) ?></script>
</div>
<script defer src="<?= e(base_url('minigame/assets/wheel.js?v=10')) ?>"></script>
