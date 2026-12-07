<?php

/** Display only the built-in label in the selected language. Custom labels stay as entered. */
function htk_rule_display_label(array $rule): string
{
    static $originalLabels;
    static $labels = [
        'v_menu' => ['en' => 'View drink menu', 'zh' => '瀏覽飲料菜單'],
        'v_cart' => ['en' => 'View cart', 'zh' => '查看購物車'],
        'v_checkout' => ['en' => 'View checkout', 'zh' => '查看結帳頁'],
        'v_minigame' => ['en' => 'View mini-game', 'zh' => '查看小遊戲'],
        'c_add' => ['en' => 'Add drink to cart', 'zh' => '將飲料加入購物車'],
        'c_cart' => ['en' => 'Proceed to checkout', 'zh' => '前往結帳'],
        'c_send' => ['en' => 'Submit order', 'zh' => '送出訂單'],
        'play_minigame' => ['en' => 'Play mini-game', 'zh' => '玩小遊戲'],
        'order_success' => ['en' => 'Order placed', 'zh' => '訂單成立'],
    ];
    $originalLabels ??= array_column(htk_default_rules(), 'label', 'code');
    $code = $rule['code'];
    $label = $rule['label'];
    if (($originalLabels[$code] ?? null) !== $label) return $label;
    return $labels[$code][current_lang()] ?? $label;
}

function htk_funnel_display_name(array $funnel): string
{
    $name = $funnel['name'];
    if ($funnel['id'] !== 'f_order') return $name;
    static $names = [
        'Đặt hàng' => ['en' => 'Ordering', 'zh' => '訂餐流程'],
        'Phễu mặc định' => ['en' => 'Default funnel', 'zh' => '預設漏斗'],
    ];
    return $names[$name][current_lang()] ?? $name;
}

function htk_validation_message(string $key, array $values = []): string
{
    static $messages = [
        'invalid' => ['vi' => 'Cấu hình không hợp lệ.', 'en' => 'The configuration is invalid.', 'zh' => '設定格式無效。'],
        'days' => ['vi' => 'Số ngày giữ log phải từ 1 đến 3650.', 'en' => 'Keep logs for 1 to 3650 days.', 'zh' => '紀錄保留天數須為 1 至 3650 天。'],
        'rate' => ['vi' => 'Giới hạn event mỗi phút phải từ 1 đến 10000.', 'en' => 'The event limit must be between 1 and 10000 per minute.', 'zh' => '每分鐘事件數上限須為 1 至 10000。'],
        'dedupe' => ['vi' => 'Số giây chống ghi lặp phải từ 0 đến 86400.', 'en' => 'The deduplication interval must be between 0 and 86400 seconds.', 'zh' => '重複事件排除間隔須為 0 至 86400 秒。'],
        'exit' => ['vi' => 'Ngưỡng cảnh báo tỷ lệ thoát phải từ 0 đến 100.', 'en' => 'The drop-off warning threshold must be between 0 and 100 percent.', 'zh' => '流失率警示門檻須為 0% 至 100%。'],
        'refresh' => ['vi' => 'Chu kỳ tự cập nhật phải là 0 (tắt) hoặc từ 5 đến 3600 giây.', 'en' => 'Set automatic refresh to 0 (off) or 5 to 3600 seconds.', 'zh' => '自動更新間隔須為 0（關閉）或 5 至 3600 秒。'],
        'rules' => ['vi' => 'Thiếu danh sách thao tác.', 'en' => 'The list of tracking events is missing.', 'zh' => '缺少追蹤事件清單。'],
        'label' => ['vi' => 'Mỗi thao tác cần có mô tả (tối đa 100 ký tự).', 'en' => 'Each event needs a description of up to 100 characters.', 'zh' => '每個事件都須填寫說明，上限為 100 個字元。'],
        'rule_invalid' => ['vi' => 'Thao tác {name} không hợp lệ.', 'en' => 'Event {name} is invalid.', 'zh' => '事件 {name} 無效。'],
        'rule_dedupe' => ['vi' => 'Thao tác {name}: thời gian chống trùng phải từ 0 đến 86400 giây.', 'en' => 'The deduplication interval for {name} must be between 0 and 86400 seconds.', 'zh' => '事件 {name} 的重複排除間隔須為 0 至 86400 秒。'],
        'rule_url' => ['vi' => 'Thao tác {name}: URL không hợp lệ.', 'en' => 'The URL for {name} is invalid.', 'zh' => '事件 {name} 的網址無效。'],
        'rule_element' => ['vi' => 'Thao tác {name}: chưa chọn phần tử (hoặc danh sách phần tử dài quá 1000 ký tự).', 'en' => 'Choose an element for {name} and keep the selector list within 1000 characters.', 'zh' => '請為事件 {name} 選擇元素，選取器清單上限為 1000 個字元。'],
        'rule_order' => ['vi' => 'Chỉ cần một thao tác "Đặt hàng thành công".', 'en' => 'Only one “Order placed” event is allowed.', 'zh' => '只能設定一個「訂單成立」事件。'],
        'rule_game' => ['vi' => 'Trang {url} đã có thao tác "Chơi mini-game", mỗi trang chỉ cần một dòng.', 'en' => 'Page {url} already has a mini-game event. Keep one per page.', 'zh' => '頁面 {url} 已有小遊戲事件，每頁只能設定一個。'],
        'rule_view' => ['vi' => 'Trang {url} đã có thao tác xem trang khác, mỗi trang chỉ cần một dòng.', 'en' => 'Page {url} already has a page-view event. Keep one per page.', 'zh' => '頁面 {url} 已有瀏覽事件，每頁只能設定一個。'],
        'rule_step' => ['vi' => 'Bước phễu trỏ tới thao tác không tồn tại.', 'en' => 'A funnel step refers to an event that does not exist.', 'zh' => '漏斗步驟指定的事件不存在。'],
    ];
    return strtr($messages[$key][current_lang()] ?? $messages[$key]['vi'], $values);
}
