<?php
// Lưu món quà vòng quay khách vừa chọn (giỏ hàng, trang đặt hàng). Chỉ ghi vào session của khách;
// món có nằm trong danh sách của mã hay không được kiểm lại ở hms_quote() và lúc đặt đơn.
require __DIR__ . '/../lib/bootstrap.php';
require_once __DIR__ . '/../lib/mini_game_spin.php';
header('Cache-Control: no-store, private');
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    exit;
}
verify_csrf();
hms_picks_save($_POST['wheel_picks'] ?? null);
http_response_code(204);
