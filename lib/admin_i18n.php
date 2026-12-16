<?php
/**
 * Dịch chữ giao diện của trang admin (vi / en / zh phồn thể).
 * Khóa là chính câu tiếng Việt: atr('Lưu'). Giá trị chèn vào dùng %s, ví dụ atr('Đã tạo mã #%s.', $id).
 * Thiếu bản dịch thì trả về tiếng Việt. Từ điển nằm trong lib/admin_i18n/*.php, mỗi dòng: 'tiếng Việt' => ['English', '繁中'].
 */

/** Từ điển của ngôn ngữ đang chọn: [tiếng Việt => bản dịch]. Tiếng Việt thì rỗng. */
function atr_map(): array
{
    static $cache = [];
    $lang = function_exists('current_lang') ? current_lang() : 'vi';
    if (!isset($cache[$lang])) {
        $cache[$lang] = [];
        $column = ['en' => 0, 'zh' => 1][$lang] ?? null;
        if ($column !== null) {
            foreach (glob(__DIR__ . '/admin_i18n/*.php') as $file) {
                foreach (require $file as $vi => $translations) {
                    $cache[$lang][$vi] = $translations[$column];
                }
            }
        }
    }
    return $cache[$lang];
}

function atr(string $vi, string|int|float ...$args): string
{
    $text = atr_map()[$vi] ?? $vi;
    return $args === [] ? $text : vsprintf($text, array_map('strval', $args));
}

/** Đưa từ điển sang JavaScript: window.tr(câu tiếng Việt, ...giá trị). In ra trước các script dùng đến tr(). */
function atr_script(): string
{
    $flags = JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_FORCE_OBJECT;
    return '<script>(function () {'
        . 'var map = ' . json_encode(atr_map(), $flags) . ';'
        . 'window.tr = function (text) {'
        . 'var args = arguments, index = 1;'
        . 'return (map[text] || text).replace(/%s/g, function (token) { return index < args.length ? args[index++] : token; });'
        . '};'
        . '})();</script>';
}
