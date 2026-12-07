<?php

/** Labels for dashboard controls, charts and exports. Tracking rule names are user data. */
function dash_t(string $key, array $vars = []): string
{
    static $messages = [
        'page_title' => ['vi' => 'Thống kê truy cập', 'en' => 'Traffic analytics', 'zh' => '網站流量統計'],
        'picker_missing' => ['vi' => 'Không tìm thấy trang nào ứng với URL này trên website.', 'en' => 'No page on this site matches this URL.', 'zh' => '本站找不到符合此網址的頁面。'],
        'config_saved' => ['vi' => 'Đã lưu cấu hình tracking.', 'en' => 'Tracking settings saved.', 'zh' => '已儲存追蹤設定。'],
        'json_upload_error' => ['vi' => 'Chưa chọn file JSON hoặc tải file lên thất bại.', 'en' => 'Select a JSON file and try uploading it again.', 'zh' => '請選擇 JSON 檔並重新上傳。'],
        'json_size_error' => ['vi' => 'File JSON quá lớn (tối đa 1MB).', 'en' => 'The JSON file is too large (1 MB maximum).', 'zh' => 'JSON 檔過大，上限為 1 MB。'],
        'json_invalid' => ['vi' => 'File không phải JSON hợp lệ.', 'en' => 'This file contains invalid JSON.', 'zh' => '檔案中的 JSON 格式無效。'],
        'imported' => ['vi' => 'Đã nhập cấu hình từ file JSON và ghi đè cấu hình cũ ({count} thao tác).', 'en' => 'JSON settings imported. The previous settings were replaced with {count} actions.', 'zh' => '已匯入 JSON 設定並覆寫原設定，共 {count} 個動作。'],
        'import_error' => ['vi' => 'Nhập cấu hình thất bại: {error}', 'en' => 'Settings import failed: {error}', 'zh' => '匯入設定失敗：{error}'],
        'new_funnel' => ['vi' => 'Phễu mới', 'en' => 'New funnel', 'zh' => '新漏斗'],
        'funnel_saved' => ['vi' => 'Đã lưu phễu.', 'en' => 'Funnel saved.', 'zh' => '已儲存漏斗。'],
        'funnel_added' => ['vi' => 'Đã thêm phễu mới, chọn các bước rồi bấm Lưu phễu.', 'en' => 'Funnel added. Choose its steps and select Save funnel.', 'zh' => '已新增漏斗。請選擇步驟，再按「儲存漏斗」。'],
        'funnel_deleted' => ['vi' => 'Đã xóa phễu.', 'en' => 'Funnel deleted.', 'zh' => '已刪除漏斗。'],
        'data_error' => ['vi' => 'Chưa đọc được dữ liệu tracking.', 'en' => 'Could not load tracking data.', 'zh' => '無法讀取追蹤資料。'],
        'view_event' => ['vi' => 'Xem trang', 'en' => 'Page view', 'zh' => '頁面瀏覽'],
        'click_event' => ['vi' => 'Bấm nút', 'en' => 'Button click', 'zh' => '按鈕點擊'],
        'type' => ['vi' => 'Loại', 'en' => 'Type', 'zh' => '類型'],
        'page_feature' => ['vi' => 'Trang / chức năng', 'en' => 'Page / feature', 'zh' => '頁面／功能'],
        'count' => ['vi' => 'Lượt', 'en' => 'Count', 'zh' => '次數'],
        'detail' => ['vi' => 'Chi tiết theo trang / chức năng', 'en' => 'Details by page or feature', 'zh' => '各頁面與功能明細'],
        'range' => ['vi' => 'Từ ngày {from} đến ngày {to} (giờ Việt Nam)', 'en' => '{from} to {to} (Vietnam time)', 'zh' => '{from} 至 {to}（越南時間）'],
        'exported_rows' => ['vi' => 'Xuất lúc {time} · {count} dòng', 'en' => 'Exported at {time} · {count} rows', 'zh' => '匯出時間：{time}，共 {count} 筆'],
        'page_visit' => ['vi' => 'Truy cập trang', 'en' => 'Page visit', 'zh' => '瀏覽頁面'],
        'element_click' => ['vi' => 'Nhấn phần tử', 'en' => 'Element click', 'zh' => '點擊元素'],
        'game_event' => ['vi' => 'Sự kiện nghiệp vụ (chơi mini-game)', 'en' => 'Business event (play mini-game)', 'zh' => '業務事件（玩小遊戲）'],
        'order_event' => ['vi' => 'Sự kiện nghiệp vụ (đặt hàng thành công)', 'en' => 'Business event (order placed)', 'zh' => '業務事件（訂單成立）'],
        'default_seconds' => ['vi' => 'Mặc định ({n} giây)', 'en' => 'Default ({n} s)', 'zh' => '預設（{n} 秒）'],
        'dedupe_off' => ['vi' => 'Không chống trùng', 'en' => 'Record every event', 'zh' => '每次都記錄'],
        'seconds' => ['vi' => '{n} giây', 'en' => '{n} s', 'zh' => '{n} 秒'],
        'on' => ['vi' => 'Đang bật', 'en' => 'Enabled', 'zh' => '已啟用'],
        'off' => ['vi' => 'Đã tắt', 'en' => 'Disabled', 'zh' => '已停用'],
        'action_label' => ['vi' => 'Hành vi', 'en' => 'Action', 'zh' => '行為'],
        'event_type' => ['vi' => 'Loại sự kiện', 'en' => 'Event type', 'zh' => '事件類型'],
        'element' => ['vi' => 'Phần tử', 'en' => 'Element', 'zh' => '元素'],
        'dedupe' => ['vi' => 'Chống trùng', 'en' => 'Duplicate suppression', 'zh' => '重複事件排除'],
        'status' => ['vi' => 'Trạng thái', 'en' => 'Status', 'zh' => '狀態'],
        'settings' => ['vi' => 'Cấu hình ghi log', 'en' => 'Tracking settings', 'zh' => '追蹤設定'],
        'exported_actions' => ['vi' => 'Xuất lúc {time} (giờ Việt Nam) · {count} thao tác', 'en' => 'Exported at {time} (Vietnam time) · {count} actions', 'zh' => '匯出時間：{time}（越南時間），共 {count} 個動作'],
        'exported_settings' => ['vi' => 'Ghi log {status} · giữ log thô {days} ngày · chống trùng chung {seconds} giây', 'en' => 'Tracking: {status} · raw log retention: {days} days · default duplicate window: {seconds} s', 'zh' => '追蹤狀態：{status}；原始紀錄保留 {days} 天；預設排除重複事件期間為 {seconds} 秒'],
        'chart_clicks_views' => ['vi' => 'Số lần bấm / lượt xem', 'en' => 'Clicks / views', 'zh' => '點擊／瀏覽次數'],
        'chart_devices' => ['vi' => 'Số thiết bị', 'en' => 'Devices', 'zh' => '裝置數'],
        'views_unit' => ['vi' => 'lượt xem', 'en' => 'views', 'zh' => '次瀏覽'],
        'clicks_unit' => ['vi' => 'lần bấm', 'en' => 'clicks', 'zh' => '次點擊'],
        'events_unit' => ['vi' => 'lượt', 'en' => 'events', 'zh' => '次事件'],
        'chart_tooltip' => ['vi' => '{label}: {bar} {unit}, {events} đơn đi qua bước, {devices} thiết bị', 'en' => '{label}: {bar} {unit}, {events} orders reached this step, {devices} devices', 'zh' => '{label}：{bar} {unit}，{events} 筆訂單到達此步驟，{devices} 台裝置'],
        'device_count' => ['vi' => '{n} thiết bị', 'en' => '{n} devices', 'zh' => '{n} 台裝置'],
        'order_count' => ['vi' => '{n} đơn đi qua', 'en' => '{n} orders reached this step', 'zh' => '{n} 筆訂單到達'],
        'exit_rate' => ['vi' => 'Tỷ lệ thoát (theo đơn)', 'en' => 'Drop-off rate (orders)', 'zh' => '流失率（依訂單）'],
        'tracking_off' => ['vi' => 'Tracking đang TẮT (enabled = false trong cấu hình). Web không ghi thêm log.', 'en' => 'Tracking is disabled. The site is no longer recording events.', 'zh' => '追蹤已停用，網站已停止記錄新事件。'],
        'from' => ['vi' => 'Từ ngày', 'en' => 'From', 'zh' => '起始日期'],
        'to' => ['vi' => 'Đến ngày', 'en' => 'To', 'zh' => '結束日期'],
        'view' => ['vi' => 'Xem', 'en' => 'View', 'zh' => '查看'],
        'retention_hint' => ['vi' => 'Giờ Việt Nam. Log thô giữ {days} ngày.', 'en' => 'Vietnam time. Raw logs are kept for {days} days.', 'zh' => '使用越南時間。原始紀錄保留 {days} 天。'],
        'live' => ['vi' => '● Trực tiếp', 'en' => '● Live', 'zh' => '● 即時'],
        'logging_off' => ['vi' => 'Đang tắt', 'en' => 'Disabled', 'zh' => '已停用'],
        'page_views' => ['vi' => 'Số lượt xem trang', 'en' => 'Page views', 'zh' => '頁面瀏覽次數'],
        'button_clicks' => ['vi' => 'Số lượt bấm nút', 'en' => 'Button clicks', 'zh' => '按鈕點擊次數'],
        'distinct_devices' => ['vi' => 'Số thiết bị khác nhau', 'en' => 'Distinct devices', 'zh' => '不重複裝置數'],
        'signed_in' => ['vi' => 'Số tài khoản đăng nhập', 'en' => 'Signed-in accounts', 'zh' => '登入帳號數'],
        'move_up' => ['vi' => 'Lên', 'en' => 'Move up', 'zh' => '上移'],
        'remove_step' => ['vi' => 'Xóa bước', 'en' => 'Remove step', 'zh' => '移除步驟'],
        'remove' => ['vi' => 'Xóa', 'en' => 'Remove', 'zh' => '移除'],
        'prev_funnel' => ['vi' => 'Phễu trước', 'en' => 'Previous funnel', 'zh' => '上一個漏斗'],
        'next_funnel' => ['vi' => 'Phễu sau', 'en' => 'Next funnel', 'zh' => '下一個漏斗'],
        'edit_funnel' => ['vi' => 'Sửa phễu', 'en' => 'Edit funnel', 'zh' => '編輯漏斗'],
        'empty_funnel' => ['vi' => 'Phễu này chưa có bước nào. Bấm "Sửa phễu" để chọn các bước.', 'en' => 'This funnel has no steps. Select “Edit funnel” to add them.', 'zh' => '此漏斗尚無步驟。請按「編輯漏斗」以選擇步驟。'],
        'funnel_name' => ['vi' => 'Tên phễu', 'en' => 'Funnel name', 'zh' => '漏斗名稱'],
        'choose_steps' => ['vi' => 'Bước (chọn thao tác, theo thứ tự khách đi qua)', 'en' => 'Steps (choose actions in the order customers take them)', 'zh' => '步驟（依顧客完成順序選擇動作）'],
        'add_step' => ['vi' => '+ Thêm bước', 'en' => '+ Add step', 'zh' => '＋ 新增步驟'],
        'save_funnel' => ['vi' => 'Lưu phễu', 'en' => 'Save funnel', 'zh' => '儲存漏斗'],
        'confirm_delete_funnel' => ['vi' => 'Xóa phễu này?', 'en' => 'Delete this funnel?', 'zh' => '要刪除此漏斗嗎？'],
        'delete_funnel' => ['vi' => 'Xóa phễu', 'en' => 'Delete funnel', 'zh' => '刪除漏斗'],
        'add_funnel' => ['vi' => '+ Thêm phễu', 'en' => '+ Add funnel', 'zh' => '＋ 新增漏斗'],
        'funnel_help' => ['vi' => 'Mỗi lượt là một hành trình đi đúng thứ tự các bước (bấm lặp lại cùng một bước hoặc nhảy cóc không tính thêm), nên số lượt luôn giảm dần qua các bước; tỷ lệ thoát tính theo số lượt này. Đường là số thiết bị khác nhau đã đi tới bước. Thao tác mới thêm ở phần cấu hình bên dưới cần lưu trước thì mới chọn được ở đây.', 'en' => 'Each journey counts once when its steps are completed in order. Repeated or skipped steps add no journeys. The drop-off rate uses these counts. The line shows the distinct devices that reached each step. Save new actions in tracking settings before adding them to a funnel.', 'zh' => '顧客依序完成步驟即計為一次歷程，重複點擊或跳過步驟不會增加次數。流失率依這些次數計算，折線顯示到達各步驟的不重複裝置數。新增追蹤動作後，請先儲存設定，再將動作加入漏斗。'],
        'export_excel' => ['vi' => 'Xuất Excel', 'en' => 'Export Excel', 'zh' => '匯出 Excel'],
        'no_rules' => ['vi' => 'Chưa khai báo thao tác nào.', 'en' => 'No actions configured yet.', 'zh' => '尚未設定追蹤動作。'],
        'daily' => ['vi' => 'Theo từng ngày', 'en' => 'Daily totals', 'zh' => '每日統計'],
        'date' => ['vi' => 'Ngày', 'en' => 'Date', 'zh' => '日期'],
        'daily_views' => ['vi' => 'Lượt xem trang', 'en' => 'Page views', 'zh' => '瀏覽次數'],
        'daily_clicks' => ['vi' => 'Lượt bấm nút', 'en' => 'Button clicks', 'zh' => '按鈕點擊次數'],
        'no_data' => ['vi' => 'Chưa có dữ liệu.', 'en' => 'No data yet.', 'zh' => '尚無資料。'],
        'updated' => ['vi' => 'cập nhật {time}', 'en' => 'updated at {time}', 'zh' => '更新於 {time}'],
        'retrying' => ['vi' => 'mất kết nối, đang thử lại', 'en' => 'connection lost, retrying', 'zh' => '連線中斷，正在重試'],
        'paused' => ['vi' => 'tạm dừng (tab đang ẩn)', 'en' => 'paused while the tab is hidden', 'zh' => '分頁在背景，更新已暫停'],
        'business_event' => ['vi' => 'Sự kiện nghiệp vụ', 'en' => 'Business event', 'zh' => '業務事件'],
        'default_all' => ['vi' => 'Mặc định (không chống trùng)', 'en' => 'Default (record every event)', 'zh' => '預設（每次都記錄）'],
        'unnamed' => ['vi' => 'Chưa đặt tên', 'en' => 'Untitled', 'zh' => '尚未命名'],
        'toggle_action' => ['vi' => 'Bật / tắt thao tác', 'en' => 'Enable or disable action', 'zh' => '啟用或停用動作'],
        'edit_action' => ['vi' => 'Sửa thao tác', 'en' => 'Edit action', 'zh' => '編輯動作'],
        'description' => ['vi' => 'Mô tả (hành vi)', 'en' => 'Description (action)', 'zh' => '動作說明'],
        'action_example' => ['vi' => 'Thêm nước vào giỏ', 'en' => 'Add a drink to the cart', 'zh' => '將飲品加入購物車'],
        'click_option' => ['vi' => 'Nhấn vào phần tử', 'en' => 'Click an element', 'zh' => '點擊元素'],
        'game_option' => ['vi' => 'Chơi mini-game (tự đếm lượt lật thẻ đầu)', 'en' => 'Play mini-game (counts the first card flip)', 'zh' => '玩小遊戲（於首次翻牌時計數）'],
        'order_option' => ['vi' => 'Đặt hàng thành công (server ghi)', 'en' => 'Order placed (recorded by server)', 'zh' => '訂單成立（由伺服器記錄）'],
        'selectors_hint' => ['vi' => 'Phần tử cần theo dõi (mỗi dòng một phần tử, bấm vào phần tử nào cũng tính 1 lượt)', 'en' => 'Elements to track (one per line; a click on any of them counts as one event)', 'zh' => '追蹤元素（每行一個，點擊任一元素都算一次事件）'],
        'no_element' => ['vi' => 'Chưa chọn phần tử', 'en' => 'No element selected', 'zh' => '尚未選擇元素'],
        'pick' => ['vi' => 'Chọn trên web', 'en' => 'Pick on site', 'zh' => '前往網站選取'],
        'use_default' => ['vi' => 'Theo cài đặt chung', 'en' => 'Use general settings', 'zh' => '依一般設定'],
        'always_record' => ['vi' => 'Không chống trùng (ghi mọi lần)', 'en' => 'Record every event', 'zh' => '每次都記錄'],
        'custom_window' => ['vi' => 'Theo số giây riêng', 'en' => 'Use a custom interval', 'zh' => '使用自訂秒數'],
        'window_seconds' => ['vi' => 'Số giây chống trùng', 'en' => 'Duplicate suppression window (seconds)', 'zh' => '排除重複事件的秒數'],
        'remove_action' => ['vi' => 'Xóa thao tác', 'en' => 'Delete action', 'zh' => '刪除動作'],
        'done' => ['vi' => 'Xong', 'en' => 'Done', 'zh' => '完成'],
        'config_intro' => ['vi' => 'Quản lý hành vi và dữ liệu khách hàng', 'en' => 'Manage customer activity tracking', 'zh' => '管理顧客行為追蹤'],
        'active' => ['vi' => 'Đang hoạt động', 'en' => 'Active', 'zh' => '運作中'],
        'close' => ['vi' => 'Đóng', 'en' => 'Close', 'zh' => '關閉'],
        'tracked_actions' => ['vi' => 'Thao tác ghi log', 'en' => 'Tracked actions', 'zh' => '追蹤動作'],
        'general' => ['vi' => 'Cấu hình chung', 'en' => 'General settings', 'zh' => '一般設定'],
        'total_rules' => ['vi' => 'Tổng cấu hình', 'en' => 'Total rules', 'zh' => '規則總數'],
        'enabled_rules' => ['vi' => 'Đang kích hoạt', 'en' => 'Enabled', 'zh' => '已啟用'],
        'search' => ['vi' => 'Tìm theo tên hoặc URL...', 'en' => 'Search by name or URL…', 'zh' => '依名稱或網址搜尋…'],
        'filter_type' => ['vi' => 'Lọc theo loại sự kiện', 'en' => 'Filter by event type', 'zh' => '依事件類型篩選'],
        'all_events' => ['vi' => 'Tất cả sự kiện', 'en' => 'All events', 'zh' => '所有事件'],
        'add_action' => ['vi' => '＋ Thêm thao tác', 'en' => '＋ Add action', 'zh' => '＋ 新增動作'],
        'import_json' => ['vi' => 'Nhập JSON', 'en' => 'Import JSON', 'zh' => '匯入 JSON'],
        'export_config' => ['vi' => 'Xuất cấu hình ▾', 'en' => 'Export settings ▾', 'zh' => '匯出設定 ▾'],
        'action_url' => ['vi' => 'Hành vi / URL', 'en' => 'Action / URL', 'zh' => '行為／網址'],
        'enable' => ['vi' => 'Bật', 'en' => 'Enable', 'zh' => '啟用'],
        'no_match' => ['vi' => 'Không có thao tác phù hợp.', 'en' => 'No matching actions.', 'zh' => '沒有符合條件的動作。'],
        'enable_logging' => ['vi' => 'Bật ghi log', 'en' => 'Enable tracking', 'zh' => '啟用追蹤'],
        'days_to_keep' => ['vi' => 'Giữ log thô (ngày)', 'en' => 'Raw log retention (days)', 'zh' => '原始紀錄保留天數'],
        'event_limit' => ['vi' => 'Tối đa event mỗi thiết bị mỗi phút', 'en' => 'Maximum events per device per minute', 'zh' => '每台裝置每分鐘事件上限'],
        'global_window' => ['vi' => 'Thời gian chống trùng chung (giây, 0 = tắt)', 'en' => 'Default duplicate window (seconds, 0 = off)', 'zh' => '預設排除重複事件的期間（秒，0 為停用）'],
        'exit_threshold' => ['vi' => 'Cảnh báo tỷ lệ thoát từ (%, 0 = tắt)', 'en' => 'Drop-off alert threshold (%, 0 = off)', 'zh' => '流失率警示門檻（%，0 為停用）'],
        'refresh_interval' => ['vi' => 'Tự cập nhật dashboard mỗi (giây, 0 = tắt)', 'en' => 'Refresh dashboard every (seconds, 0 = off)', 'zh' => '統計頁自動更新間隔（秒，0 為停用）'],
        'save_settings' => ['vi' => 'Lưu cấu hình', 'en' => 'Save settings', 'zh' => '儲存設定'],
        'confirm_import' => ['vi' => 'Nhập file "{file}" sẽ GHI ĐÈ toàn bộ cấu hình ghi log hiện tại (thao tác, phễu, cài đặt chung). Tiếp tục?', 'en' => 'Importing “{file}” will replace all tracking settings, including actions, funnels and general settings. Continue?', 'zh' => '匯入「{file}」會覆寫所有追蹤設定，包括動作、漏斗和一般設定。要繼續嗎？'],
        'confirm_action' => ['vi' => 'Xóa thao tác này?', 'en' => 'Delete this action?', 'zh' => '要刪除此動作嗎？'],
        'enter_url' => ['vi' => 'Hãy nhập URL của trang trước.', 'en' => 'Enter the page URL first.', 'zh' => '請先輸入頁面網址。'],
        'picked' => ['vi' => 'Đã thêm {element} (tổng {count} phần tử, bấm vào phần tử nào cũng tính 1 lượt).', 'en' => 'Added {element} ({count} elements total; clicking any counts as one event).', 'zh' => '已加入{element}（共 {count} 個元素，點擊任一元素都算一次事件）。'],
        'click_label' => ['vi' => 'Bấm {name}', 'en' => 'Click {name}', 'zh' => '點擊{name}'],
    ];
    $message = $messages[$key][current_lang()] ?? $messages[$key]['vi'] ?? $key;
    $values = [];
    foreach ($vars as $name => $value) {
        $values['{' . $name . '}'] = (string)$value;
    }
    return strtr($message, $values);
}

/** A translated literal for use in an inline script. */
function dash_js(string $key): string
{
    return json_encode(dash_t($key), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE);
}

function dash_number(float $value, int $decimals = 0): string
{
    $vietnamese = current_lang() === 'vi';
    return number_format($value, $decimals, $vietnamese ? ',' : '.', $vietnamese ? '.' : ',');
}

function dash_short(int $value): string
{
    $units = [
        'vi' => [1000000 => ' Tr', 1000 => ' N'],
        'en' => [1000000 => 'M', 1000 => 'K'],
        'zh' => [100000000 => '億', 10000 => '萬'],
    ];
    foreach ($units[current_lang()] ?? $units['vi'] as $divisor => $unit) {
        if ($value >= $divisor) {
            $scaled = round($value / $divisor, 1);
            return dash_number($scaled, $scaled == (int)$scaled ? 0 : 1) . $unit;
        }
    }
    return dash_number($value);
}

function dash_display_date(string $date): string
{
    $format = ['vi' => 'd/m/Y', 'en' => 'M j, Y', 'zh' => 'Y/m/d'][current_lang()] ?? 'd/m/Y';
    return gmdate($format, strtotime($date . ' UTC'));
}
