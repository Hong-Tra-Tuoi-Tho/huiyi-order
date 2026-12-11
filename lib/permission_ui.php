<?php
/**
 * Khóa phần tử trên giao diện theo quyền thao tác (element_selector).
 *
 * Với tài khoản KHÔNG có một quyền thao tác, các phần tử mà quyền đó kiểm soát (danh sách selector trong cột
 * permissions.element_selector) bị làm xám và không cho bấm, hoặc bị ẩn đi, tùy cài đặt permission_ui_mode.
 * Chỉ áp dụng trên các trang của chức năng chứa quyền thao tác đó, để selector không đụng nhầm phần tử ở trang khác.
 *
 * Máy chủ chặn POST theo cùng cấu hình này (hrp_action_gate); selector không có khóa yêu cầu thì chỉ khóa ở giao diện.
 */
if (!function_exists('db')) {
    http_response_code(404);
    exit;
}

/**
 * Cách xử lý phần tử bị khóa: luôn 'disable' (làm xám, không cho bấm), không ẩn đi để người dùng không tưởng là lỗi.
 * Cài đặt permission_ui_mode cũ ('hide') không còn được dùng.
 */
function hrp_ui_mode(): string
{
    return 'disable';
}

/** Route (đã chuẩn hóa) có khớp một trong các mẫu trong chuỗi route_path không. */
function hrp_route_matches(?string $routePath, string $route): bool
{
    foreach (hrp_route_patterns($routePath) as $pattern) {
        if (hrp_pattern_valid($pattern) && preg_match(hrp_pattern_regex($pattern), $route)) {
            return true;
        }
    }
    return false;
}

/** Route hiện tại có thuộc page này theo bảng route mặc định (HRP_BUILTIN_ROUTES) không. */
function hrp_builtin_route_belongs(string $guard, string $pageCode, string $route): bool
{
    foreach (HRP_BUILTIN_ROUTES[$guard] ?? [] as $pattern => $code) {
        if ($code === $pageCode && preg_match(hrp_pattern_regex($pattern), $route)) {
            return true;
        }
    }
    return false;
}

/**
 * Khóa theo cấu hình trong danh mục quyền (không có bảng viết tay trong code):
 * mỗi quyền thao tác (action) kiểm soát các phần tử trong element_selector, có hiệu lực ở trang của quyền cha hoặc ở route_path của chính nó.
 *
 * Selector được hiểu thêm một lớp ý nghĩa cho máy chủ (xem hrp_selector_key):
 *   button[name="x"][value="y"] hoặc form:has(input[name="x"][value="y"])  ->  POST có x=y
 *   form[method="post"] (ví dụ #admin-main form[method="post"])           ->  mọi POST lên trang
 * Các phần tử cùng một khóa (cùng x=y) thuộc về tập quyền gộp từ mọi selector có khóa đó, và chỉ cần CÓ MỘT quyền trong tập là được dùng.
 * Selector khác (ví dụ a[href^="..."], class) chỉ khóa ở giao diện.
 */

/** Khóa yêu cầu của một selector: "*" (mọi POST), "tên=giá trị", hoặc null nếu máy chủ không nhận ra được. */
function hrp_selector_key(string $selector): ?string
{
    $name = null;
    $value = null;
    if (preg_match('/\[name=["\x27]([A-Za-z0-9_\-]+)["\x27]\]\s*\[value=["\x27]([^"\x27]*)["\x27]\]/', $selector, $m)) {
        [, $name, $value] = $m;
    } elseif (preg_match('/\[value=["\x27]([^"\x27]*)["\x27]\]\s*\[name=["\x27]([A-Za-z0-9_\-]+)["\x27]\]/', $selector, $m)) {
        [, $value, $name] = $m;
    }
    if ($name !== null) {
        return $name . '=' . $value;
    }
    if (preg_match('/form\[method=["\']?post["\']?\]/i', $selector) && stripos($selector, ':has(') === false) {
        return '*';
    }
    return null;
}

/**
 * Các quyền thao tác đang kiểm soát route này: ['keys' => [khóa => [mã quyền,...]], 'selectors' => [selector => [mã quyền,...]]].
 * 'selectors' chứa mọi selector (để giao diện khóa), kèm tập quyền theo khóa nếu selector có khóa.
 */
function hrp_governing_rules(string $route): array
{
    $keys = [];
    $selectors = [];
    foreach (hrp_permission_tree('admin') as $page) {
        $onPage = hrp_route_matches($page['route_path'], $route)
            || hrp_builtin_route_belongs('admin', $page['code'], $route);

        foreach ($page['actions'] as $action) {
            if ($action['selectors'] === [] || !($onPage || hrp_route_matches($action['route_path'], $route))) {
                continue;
            }
            foreach ($action['selectors'] as $selector) {
                $key = hrp_selector_key($selector);
                if ($key !== null) {
                    $keys[$key][$action['code']] = true;
                }
                $selectors[$selector][$action['code']] = true;
            }
        }
    }
    return ['keys' => $keys, 'selectors' => $selectors];
}

/** Tài khoản đang đăng nhập có ít nhất một quyền trong tập không. */
function hrp_holds_any(array $codes): bool
{
    foreach (array_keys($codes) as $code) {
        if (admin_can((string)$code, [])) {
            return true;
        }
    }
    return false;
}

/**
 * Chặn ở máy chủ: request POST khớp khóa của một quyền thao tác mà tài khoản không có (kể cả quyền cùng khóa khác) thì 403.
 * Gọi từ haa_enforce_action sau khi quyền xem trang đã được duyệt.
 */
function hrp_action_gate(string $route): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        return;
    }
    $rules = hrp_governing_rules($route);
    foreach ($rules['keys'] as $key => $codes) {
        if ($key !== '*') {
            [$name, $value] = explode('=', $key, 2);
            if (!isset($_POST[$name]) || !is_string($_POST[$name]) || $_POST[$name] !== $value) {
                continue;
            }
        }
        if (!hrp_holds_any($codes)) {
            haa_action_denied();
        }
    }
}

/**
 * Danh sách selector cần khóa trên trang hiện tại cho tài khoản admin đang đăng nhập, hoặc null nếu không có gì để khóa.
 * Trả về ['mode' => 'disable', 'selectors' => [...], 'message' => '...'].
 * Chủ sở hữu (bỏ qua RBAC) và tài khoản chưa có chức vụ thì không khóa gì ở đây.
 */
function hrp_ui_lock_payload(?string $scriptName = null): ?array
{
    if (!function_exists('haa_rbac_ready') || !haa_rbac_ready()) {
        return null;
    }
    $me = haa_current();
    if ($me === null) {
        return null;
    }
    $account = hrp_account('admin', (int)$me['id']);
    if (!$account['valid'] || $account['owner']) {
        return null;
    }

    $path = $scriptName ?? (string)($_SERVER['SCRIPT_NAME'] ?? '');
    if (!preg_match('~(?:^|/)(admin|mobile-admin)/([^/]+)$~', $path, $m)) {
        return null;
    }
    $route = strtolower($m[1] . '/' . $m[2]);

    $rules = hrp_governing_rules($route);
    $selectors = [];
    foreach ($rules['selectors'] as $selector => $codes) {
        $key = hrp_selector_key($selector);
        $set = $key !== null ? $rules['keys'][$key] : $codes;
        if (!hrp_holds_any($set)) {
            $selectors[] = $selector;
        }
    }
    if ($selectors === []) {
        return null;
    }

    return [
        'mode' => hrp_ui_mode(),
        'selectors' => $selectors,
        'message' => hrp_t('lock_message'),
    ];
}

/** In cấu hình và script khóa phần tử ở chân trang admin. Không in gì khi không có phần tử nào cần khóa. */
function hrp_ui_lock_render(): void
{
    $payload = hrp_ui_lock_payload();
    if ($payload === null) {
        return;
    }

    // JSON_HEX_*: tránh selector chứa </script> hoặc dấu nháy làm vỡ thẻ script.
    $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
    echo '<script>window.HRP_LOCK=' . $json . ';</script>';
    echo '<script src="' . e(base_url('assets/js/admin-permission-lock.js?v=1')) . '" defer></script>';
}
