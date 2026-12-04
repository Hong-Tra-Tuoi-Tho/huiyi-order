<?php
/**
 * Phân quyền theo chức vụ (RBAC) dùng chung cho nhiều loại tài khoản (guard).
 * Cấu trúc bảng nằm ở lib/permission_schema.sql: roles, permissions, role_permissions, account_roles, account_permissions.
 *
 * Giai đoạn này CHƯA nối vào việc chặn trang thật và chưa ẩn phần tử giao diện. File chỉ cung cấp:
 *   1. Nạp cấu trúc và danh mục quyền (hrp_schema).
 *   2. Chuẩn hóa và so khớp route với quyền (hrp_normalize_route, hrp_resolve_route, hrp_route_decision).
 *   3. Tính quyền hiệu lực của tài khoản (hrp_can).
 *   4. Hàm bảo vệ quyền owner và chống tự nâng quyền (hrp_assert_*).
 *
 * Nguyên tắc:
 *   - Glob chỉ để tìm ra route cần quyền nào, không dùng để cấp quyền.
 *   - Ưu tiên: khớp chính xác, glob cụ thể hơn, glob tổng quát hơn, từ chối. Không lùi sang glob tổng quát hơn khi mẫu tốt nhất đã khớp.
 *   - Action chỉ hiệu lực khi page cha hiệu lực. Quyền riêng của tài khoản ưu tiên hơn quyền của chức vụ.
 *   - Owner bỏ qua kiểm tra RBAC của đúng guard của mình, nhưng không bỏ qua việc tài khoản phải tồn tại, guard, hay phạm vi dữ liệu.
 *   - element_selector là mảng JSON các CSS selector, chỉ là gợi ý giao diện (hrp_selectors_decode / hrp_selectors_encode).
 *     Nơi xử lý phía server vẫn phải kiểm tra mã quyền bằng hrp_can().
 */
if (!function_exists('db')) {
    http_response_code(404);
    exit;
}

const HRP_TABLES = [
    'roles',
    'permissions',
    'role_permissions',
    'account_roles',
    'account_permissions',
];

/** Mã chức vụ được bỏ qua kiểm tra RBAC trong guard của nó. */
const HRP_OWNER_ROLE = 'owner';

/** Route công khai: ai cũng vào được, không cần đăng nhập. */
const HRP_PUBLIC_ROUTES = [
    'admin/login.php',
    'mobile-admin/login.php',
    'partner/login.php',
];

/** Route được miễn kiểm tra RBAC. Việc đăng xuất vẫn do cơ chế session hiện có xử lý. */
const HRP_EXEMPT_ROUTES = [
    'admin/logout.php',
    'mobile-admin/logout.php',
    'partner/logout.php',
];

/**
 * Route mặc định của các trang hệ thống tự kiểm tra quyền thao tác ở bên trong, tính theo page: [guard => [mẫu route => mã page]].
 * CHỈ dùng khi danh mục quyền (permissions.route_path) không có mẫu nào khớp, mẫu trong danh mục luôn thắng.
 * Nhờ vậy các trang này không bị từ chối nhầm khi danh mục chưa khai báo quyền thao tác tương ứng
 * (mặc định danh mục chỉ có quyền xem), và không phụ thuộc vào việc admin đã sửa route của page hay chưa.
 *   admin/payment_export.php: tự kiểm tra admin_can('order.export') nên ở mức route chỉ cần có quyền xem đơn hàng.
 *   mobile-admin/*.php: màn nhận đơn trên điện thoại, cùng quyền xem đơn hàng.
 */
const HRP_BUILTIN_ROUTES = [
    'admin' => [
        'admin/payment_export.php' => 'order.view',
        'mobile-admin/*.php' => 'order.view',
    ],
];

/**
 * Thư mục route thuộc về từng guard. Owner của guard này không được vào route của guard khác dù bypass RBAC.
 * Thêm guard mới thì thêm một dòng ở đây (và một nhánh trong hrp_account_exists()).
 */
const HRP_GUARD_PREFIXES = [
    'admin' => ['admin/', 'mobile-admin/'],
    'partner' => ['partner/'],
];

class HrpError extends RuntimeException
{
}

// ---------------------------------------------------------------------------
// 1. Nạp cấu trúc
// ---------------------------------------------------------------------------

/**
 * Tự tạo bảng và cập nhật danh mục quyền khi ứng dụng chạy (giống voucher_schema()).
 * Chạy lib/permission_schema.sql khi nội dung file thay đổi so với lần trước (so bằng mã băm lưu trong bảng settings).
 * File toàn câu CREATE TABLE IF NOT EXISTS / INSERT ... ON DUPLICATE KEY UPDATE permissions.id = permissions.id / INSERT IGNORE nên chạy lại không hại gì:
 * chỉ thêm quyền hoặc chức vụ còn thiếu, không ghi đè những gì admin đã cấu hình.
 * Bình thường chỉ tốn một câu SELECT. Lỗi chỉ ghi log, không làm sập trang.
 * Dùng hrp_tables_ready() để biết bảng đã sẵn sàng hay chưa.
 */
function hrp_schema(): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;

    try {
        // Câu migrate cuối file SQL đọc admins.role, nên cột này phải có trước.
        if (function_exists('haa_schema')) {
            haa_schema();
        }

        $file = __DIR__ . '/permission_schema.sql';
        $hash = (string)md5_file($file);

        $stored = db()->prepare('SELECT setting_value FROM settings WHERE setting_key = ?');
        $stored->execute(['permission_schema_hash']);

        if ($stored->fetchColumn() === $hash) {
            try {
                // Bảng đã nạp: chỉ bổ sung dòng còn thiếu (admin mới tạo bằng code cũ, hoặc lần migrate trước bị lỗi giữa chừng).
                hrp_backfill_admin_roles();
                return;
            } catch (Throwable $e) {
                // Thiếu bảng (bị xóa tay): rơi xuống nạp lại bên dưới.
            }
        }

        $sql = (string)file_get_contents($file);
        // Bỏ chú thích "-- ..." (cả cuối dòng) rồi tách từng câu lệnh theo dấu ;
        $sql = preg_replace('/--[^\r\n]*/', '', $sql);

        foreach (explode(';', $sql) as $statement) {
            $statement = trim($statement);
            if ($statement === '') {
                continue;
            }
            db()->exec($statement);
        }

        $save = db()->prepare(
            'INSERT INTO settings (setting_key, setting_value) VALUES (?, ?)
             ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)'
        );
        $save->execute(['permission_schema_hash', $hash]);

        hrp_reset_cache();
        hrp_tables_ready(true);
        hrp_log_catalog_conflicts();
    } catch (Throwable $e) {
        error_log('hrp_schema: ' . $e->getMessage());
    }
}

/**
 * Đủ 5 bảng phân quyền chưa. Kết quả được nhớ trong một lần chạy.
 * $refresh = true để kiểm tra lại.
 */
function hrp_tables_ready(bool $refresh = false): bool
{
    static $ready = null;
    if ($ready === null || $refresh) {
        $in = "'" . implode("','", HRP_TABLES) . "'";
        $have = (int)db()->query(
            "SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ($in)"
        )->fetchColumn();
        $ready = ($have === count(HRP_TABLES));
    }
    return $ready;
}

/**
 * Gán chức vụ cho các tài khoản admin chưa có dòng trong account_roles, dựa theo cột admins.role cũ.
 * Tài khoản đã có chức vụ thì không bị đổi. Tài khoản có admins.role không khớp chức vụ nào thì bỏ qua.
 * Bình thường chỉ tốn một câu SELECT, chỉ INSERT khi thật sự có tài khoản thiếu.
 */
function hrp_backfill_admin_roles(): void
{
    $missing = db()->query(
        "SELECT 1
         FROM admins a
         JOIN roles r ON r.guard = 'admin' AND r.code = a.role
         LEFT JOIN account_roles ar ON ar.guard = 'admin' AND ar.account_id = a.id
         WHERE ar.account_id IS NULL
         LIMIT 1"
    )->fetchColumn();

    if ($missing === false) {
        return;
    }

    db()->exec(
        "INSERT IGNORE INTO account_roles (guard, account_id, role_id)
         SELECT 'admin', a.id, r.id
         FROM admins a
         JOIN roles r ON r.guard = 'admin' AND r.code = a.role"
    );
}

/** Ghi log các cặp mẫu route xung đột trong danh mục quyền hiện có. */
function hrp_log_catalog_conflicts(): void
{
    $guards = db()->query('SELECT DISTINCT guard FROM permissions')->fetchAll(PDO::FETCH_COLUMN);
    foreach ($guards as $guard) {
        foreach (hrp_catalog_conflicts(hrp_route_entries((string)$guard)) as $conflict) {
            error_log(sprintf(
                'hrp: xung dot route guard=%s: %s (%s) va %s (%s)',
                $guard,
                $conflict['a_code'],
                $conflict['a_pattern'],
                $conflict['b_code'],
                $conflict['b_pattern']
            ));
        }
    }
}

// ---------------------------------------------------------------------------
// 2. Route: chuẩn hóa và so khớp
// ---------------------------------------------------------------------------

/**
 * Chuẩn hóa đường dẫn để so khớp. Trả null nếu đường dẫn không hợp lệ (người gọi phải từ chối).
 *   - Bỏ query string và fragment, giải mã phần trăm đúng một lần (còn dấu % sau đó là mã hóa hai lần, từ chối).
 *   - Đổi \ thành /, bỏ // thừa và đoạn ".", xử lý "..", từ chối nếu thoát ra ngoài thư mục gốc.
 *   - Từ chối ký tự điều khiển. Viết thường toàn bộ.
 * Đường dẫn tính từ thư mục gốc của ứng dụng, ví dụ admin/products.php.
 */
function hrp_normalize_route(mixed $path): ?string
{
    if (!is_string($path) || $path === '') {
        return null;
    }

    $cut = strcspn($path, '?#');
    $path = substr($path, 0, $cut);

    $path = rawurldecode($path);
    if (str_contains($path, '%')) {
        return null;
    }
    if (preg_match('/[\x00-\x1F\x7F]/', $path)) {
        return null;
    }

    $path = str_replace('\\', '/', $path);

    $parts = [];
    foreach (explode('/', $path) as $segment) {
        if ($segment === '' || $segment === '.') {
            continue;
        }
        if ($segment === '..') {
            if ($parts === []) {
                return null;
            }
            array_pop($parts);
            continue;
        }
        $parts[] = $segment;
    }

    if ($parts === []) {
        return null;
    }
    return strtolower(implode('/', $parts));
}

/** Tách cột route_path thành danh sách mẫu (cách nhau bằng dấu phẩy), bỏ mẫu rỗng. */
function hrp_route_patterns(?string $routePath): array
{
    if ($routePath === null) {
        return [];
    }
    $patterns = [];
    foreach (explode(',', $routePath) as $pattern) {
        $pattern = strtolower(trim($pattern));
        if ($pattern !== '') {
            $patterns[] = $pattern;
        }
    }
    return $patterns;
}

/**
 * Mẫu hợp lệ: chữ thường, số, _ . - / và *. Không bắt đầu bằng /, không có //, không có **, không có đoạn "." hay "..".
 * Chỉ hỗ trợ ký tự * (khớp mọi ký tự trừ dấu /). Ký tự ? không được hỗ trợ.
 */
function hrp_pattern_valid(string $pattern): bool
{
    if ($pattern === '' || strlen($pattern) > 190) {
        return false;
    }
    if (!preg_match('#^[a-z0-9_.\-/*]+$#D', $pattern)) {
        return false;
    }
    if ($pattern[0] === '/' || str_contains($pattern, '//') || str_contains($pattern, '**')) {
        return false;
    }
    foreach (explode('/', $pattern) as $segment) {
        if ($segment === '.' || $segment === '..') {
            return false;
        }
    }
    return true;
}

/** Biểu thức chính quy tương đương mẫu: * chỉ khớp [^/]*. */
function hrp_pattern_regex(string $pattern): string
{
    $parts = array_map(
        fn(string $part): string => preg_quote($part, '#'),
        explode('*', $pattern)
    );
    return '#^' . implode('[^/]*', $parts) . '$#D';
}

/**
 * Độ ưu tiên của mẫu: khớp chính xác (không có *) cao nhất, còn lại là độ dài chuỗi cố định đứng trước * đầu tiên.
 */
function hrp_pattern_rank(string $pattern): int
{
    $star = strpos($pattern, '*');
    return $star === false ? PHP_INT_MAX : $star;
}

/**
 * Hai mẫu có thể cùng khớp ít nhất một đường dẫn không (giao của hai glob khác rỗng).
 * Dùng để phát hiện xung đột khi hai mẫu cùng độ ưu tiên.
 */
function hrp_pattern_overlap(string $a, string $b): bool
{
    $la = strlen($a);
    $lb = strlen($b);
    $memo = [];

    $walk = function (int $i, int $j) use (&$walk, &$memo, $a, $b, $la, $lb): bool {
        $key = $i . ':' . $j;
        if (isset($memo[$key])) {
            return $memo[$key];
        }
        if ($i === $la && $j === $lb) {
            return $memo[$key] = true;
        }

        $ca = $i < $la ? $a[$i] : null;
        $cb = $j < $lb ? $b[$j] : null;
        $result = false;

        // Dấu * ở mẫu a: khớp rỗng, hoặc nuốt một ký tự (khác /) của mẫu b.
        if ($ca === '*') {
            if ($walk($i + 1, $j)) {
                $result = true;
            } elseif ($cb !== null && $cb !== '/' && $walk($i, $j + 1)) {
                $result = true;
            }
        }
        // Dấu * ở mẫu b: đối xứng.
        if (!$result && $cb === '*') {
            if ($walk($i, $j + 1)) {
                $result = true;
            } elseif ($ca !== null && $ca !== '/' && $walk($i + 1, $j)) {
                $result = true;
            }
        }
        // Hai ký tự thường giống nhau.
        if (!$result && $ca !== null && $cb !== null && $ca !== '*' && $cb !== '*' && $ca === $cb) {
            $result = $walk($i + 1, $j + 1);
        }

        return $memo[$key] = $result;
    };

    return $walk(0, 0);
}

/**
 * Danh sách (mã quyền, mẫu route) của một guard, lấy từ cột permissions.route_path.
 * Mẫu không hợp lệ bị bỏ qua và ghi log, nghĩa là route đó sẽ bị từ chối (an toàn).
 */
function hrp_route_entries(string $guard): array
{
    $rows = db()->prepare('SELECT code, route_path FROM permissions WHERE guard = ? AND route_path IS NOT NULL');
    $rows->execute([$guard]);

    $entries = [];
    foreach ($rows->fetchAll() as $row) {
        foreach (hrp_route_patterns((string)$row['route_path']) as $pattern) {
            if (!hrp_pattern_valid($pattern)) {
                error_log('hrp: mau route khong hop le, bo qua: ' . $row['code'] . ' ' . $pattern);
                continue;
            }
            $entries[] = ['code' => (string)$row['code'], 'pattern' => $pattern];
        }
    }
    return $entries;
}

/**
 * Tìm các cặp mẫu của hai quyền KHÁC NHAU có cùng độ ưu tiên và có thể cùng khớp một đường dẫn.
 * Mẫu cùng quyền thì không tính. Mẫu khác độ ưu tiên thì không xung đột vì luôn có bên thắng.
 */
function hrp_catalog_conflicts(array $entries): array
{
    $conflicts = [];
    $count = count($entries);

    for ($i = 0; $i < $count; $i++) {
        for ($j = $i + 1; $j < $count; $j++) {
            $a = $entries[$i];
            $b = $entries[$j];
            if ($a['code'] === $b['code']) {
                continue;
            }
            if (hrp_pattern_rank($a['pattern']) !== hrp_pattern_rank($b['pattern'])) {
                continue;
            }
            if (hrp_pattern_overlap($a['pattern'], $b['pattern'])) {
                $conflicts[] = [
                    'a_code' => $a['code'],
                    'a_pattern' => $a['pattern'],
                    'b_code' => $b['code'],
                    'b_pattern' => $b['pattern'],
                ];
            }
        }
    }
    return $conflicts;
}

/**
 * Chọn quyền cho một đường dẫn đã chuẩn hóa. Chỉ lấy MỘT mẫu tốt nhất, không lùi sang mẫu tổng quát hơn.
 * Trả ['status' => 'matched', 'permission' => mã, 'pattern' => mẫu]
 *   hoặc ['status' => 'none'] khi không có mẫu nào khớp
 *   hoặc ['status' => 'conflict', 'candidates' => [...]] khi nhiều quyền khác nhau cùng thắng ở cùng độ ưu tiên.
 */
function hrp_pick_route(array $entries, string $path): array
{
    $bestRank = -1;
    $best = [];

    foreach ($entries as $entry) {
        if (!preg_match(hrp_pattern_regex($entry['pattern']), $path)) {
            continue;
        }
        $rank = hrp_pattern_rank($entry['pattern']);
        if ($rank > $bestRank) {
            $bestRank = $rank;
            $best = [$entry];
        } elseif ($rank === $bestRank) {
            $best[] = $entry;
        }
    }

    if ($best === []) {
        return ['status' => 'none'];
    }

    $codes = array_values(array_unique(array_column($best, 'code')));
    if (count($codes) > 1) {
        return ['status' => 'conflict', 'candidates' => $codes];
    }
    return ['status' => 'matched', 'permission' => $codes[0], 'pattern' => $best[0]['pattern']];
}

/** Tìm quyền cho một đường dẫn (chưa chuẩn hóa) của một guard. */
function hrp_resolve_route(string $guard, mixed $path): array
{
    $normalized = hrp_normalize_route($path);
    if ($normalized === null) {
        return ['status' => 'invalid'];
    }
    $routes = hrp_cache('routes:' . $guard, fn(): array => hrp_route_entries($guard));
    return hrp_pick_route_with_builtin($guard, $routes, $normalized);
}

/** Chọn quyền cho route: ưu tiên danh mục, nếu không có mẫu nào khớp thì thử bảng route mặc định (HRP_BUILTIN_ROUTES). */
function hrp_pick_route_with_builtin(string $guard, array $routes, string $normalized): array
{
    $picked = hrp_pick_route($routes, $normalized);
    if ($picked['status'] !== 'none') {
        return $picked;
    }

    $builtin = [];
    foreach (HRP_BUILTIN_ROUTES[$guard] ?? [] as $pattern => $code) {
        $builtin[] = ['code' => $code, 'pattern' => $pattern];
    }
    return hrp_pick_route($builtin, $normalized);
}

/** Đường dẫn đã chuẩn hóa có nằm trong thư mục của guard này không. Guard lạ thì không. */
function hrp_route_in_guard(string $guard, string $normalizedPath): bool
{
    foreach (HRP_GUARD_PREFIXES[$guard] ?? [] as $prefix) {
        if (str_starts_with($normalizedPath, $prefix)) {
            return true;
        }
    }
    return false;
}

/**
 * Quyết định cho một yêu cầu vào route. Trả ['allow' => bool, 'reason' => ..., 'permission' => mã hoặc null].
 * reason: bad_route, public, exempt, wrong_guard, invalid_account, owner_bypass, no_route, conflict, granted, denied.
 * Từ chối là mặc định: route không có mẫu nào khớp bị chặn với mọi chức vụ trừ owner.
 */
function hrp_route_decision(string $guard, int $accountId, mixed $path): array
{
    $normalized = hrp_normalize_route($path);
    if ($normalized === null) {
        return ['allow' => false, 'reason' => 'bad_route', 'permission' => null];
    }
    if (in_array($normalized, HRP_PUBLIC_ROUTES, true)) {
        return ['allow' => true, 'reason' => 'public', 'permission' => null];
    }
    if (in_array($normalized, HRP_EXEMPT_ROUTES, true)) {
        return ['allow' => true, 'reason' => 'exempt', 'permission' => null];
    }

    if (!hrp_route_in_guard($guard, $normalized)) {
        return ['allow' => false, 'reason' => 'wrong_guard', 'permission' => null];
    }

    $account = hrp_account($guard, $accountId);
    if (!$account['valid']) {
        return ['allow' => false, 'reason' => 'invalid_account', 'permission' => null];
    }
    if ($account['owner']) {
        return ['allow' => true, 'reason' => 'owner_bypass', 'permission' => null];
    }

    $routes = hrp_cache('routes:' . $guard, fn(): array => hrp_route_entries($guard));
    $picked = hrp_pick_route_with_builtin($guard, $routes, $normalized);

    if ($picked['status'] === 'none') {
        return ['allow' => false, 'reason' => 'no_route', 'permission' => null];
    }
    if ($picked['status'] === 'conflict') {
        return ['allow' => false, 'reason' => 'conflict', 'permission' => null];
    }

    $granted = isset($account['permissions'][$picked['permission']]);
    return [
        'allow' => $granted,
        'reason' => $granted ? 'granted' : 'denied',
        'permission' => $picked['permission'],
    ];
}

// ---------------------------------------------------------------------------
// 3. Quyền hiệu lực của tài khoản
// ---------------------------------------------------------------------------

/**
 * Nhớ kết quả trong một lần chạy. Gọi hrp_reset_cache() sau khi ghi vào các bảng phân quyền.
 * $key = null và $load = null để xóa toàn bộ.
 */
function hrp_cache(?string $key = null, ?callable $load = null): mixed
{
    static $cache = [];
    if ($key === null) {
        $cache = [];
        return null;
    }
    if (!array_key_exists($key, $cache)) {
        $cache[$key] = $load();
    }
    return $cache[$key];
}

function hrp_reset_cache(): void
{
    hrp_cache();
}

/**
 * Tài khoản có tồn tại trong guard của nó không (không kiểm tra mật khẩu hay session, việc đó thuộc phần đăng nhập).
 * Thêm guard mới thì thêm một nhánh ở đây. Guard lạ luôn bị từ chối.
 */
function hrp_account_exists(string $guard, int $accountId): bool
{
    if ($accountId < 1) {
        return false;
    }
    try {
        if ($guard === 'admin') {
            $st = db()->prepare('SELECT 1 FROM admins WHERE id = ?');
            $st->execute([$accountId]);
            return $st->fetchColumn() !== false;
        }
        if ($guard === 'partner') {
            $st = db()->prepare("SELECT 1 FROM partners WHERE id = ? AND status = 'active'");
            $st->execute([$accountId]);
            return $st->fetchColumn() !== false;
        }
    } catch (Throwable $e) {
        return false;
    }
    return false;
}

/**
 * Hồ sơ phân quyền của một tài khoản trong một guard:
 *   valid        tài khoản tồn tại và có chức vụ trong đúng guard
 *   owner        chức vụ là owner (bỏ qua kiểm tra RBAC trong guard này)
 *   role         ['id' => ..., 'code' => ...] hoặc null
 *   permissions  mảng [mã quyền => true] của các quyền ĐANG CÓ HIỆU LỰC
 *
 * Cách tính (không phải owner):
 *   1. Quyền của chức vụ.
 *   2. Quyền riêng của tài khoản ưu tiên hơn: allow=1 cấp thêm, allow=0 thu hồi.
 *   3. Action chỉ có hiệu lực khi page cha có hiệu lực. Cấu hình của action vẫn nằm nguyên trong DB.
 * Tài khoản không có chức vụ thì không có quyền nào.
 */
function hrp_account(string $guard, int $accountId): array
{
    return hrp_cache('account:' . $guard . ':' . $accountId, function () use ($guard, $accountId): array {
        $none = ['valid' => false, 'owner' => false, 'role' => null, 'permissions' => []];

        if (!hrp_account_exists($guard, $accountId)) {
            return $none;
        }

        $st = db()->prepare(
            'SELECT r.id, r.code
             FROM account_roles ar
             JOIN roles r ON r.guard = ar.guard AND r.id = ar.role_id
             WHERE ar.guard = ? AND ar.account_id = ?'
        );
        $st->execute([$guard, $accountId]);
        $role = $st->fetch();
        if (!$role) {
            return $none;
        }

        $catalog = db()->prepare('SELECT id, code, type, parent_id FROM permissions WHERE guard = ?');
        $catalog->execute([$guard]);
        $permissions = $catalog->fetchAll();

        if ($role['code'] === HRP_OWNER_ROLE) {
            $all = [];
            foreach ($permissions as $permission) {
                $all[$permission['code']] = true;
            }
            return ['valid' => true, 'owner' => true, 'role' => $role, 'permissions' => $all];
        }

        $fromRole = db()->prepare('SELECT permission_id FROM role_permissions WHERE guard = ? AND role_id = ?');
        $fromRole->execute([$guard, $role['id']]);
        $own = [];
        foreach ($fromRole->fetchAll(PDO::FETCH_COLUMN) as $permissionId) {
            $own[(int)$permissionId] = true;
        }

        $overrides = db()->prepare('SELECT permission_id, allow FROM account_permissions WHERE guard = ? AND account_id = ?');
        $overrides->execute([$guard, $accountId]);
        foreach ($overrides->fetchAll() as $override) {
            $own[(int)$override['permission_id']] = ((int)$override['allow'] === 1);
        }

        $effective = [];
        foreach ($permissions as $permission) {
            $id = (int)$permission['id'];
            if (empty($own[$id])) {
                continue;
            }
            if ($permission['type'] === 'action') {
                $parentId = (int)$permission['parent_id'];
                if (empty($own[$parentId])) {
                    continue;
                }
            }
            $effective[$permission['code']] = true;
        }

        return ['valid' => true, 'owner' => false, 'role' => $role, 'permissions' => $effective];
    });
}

/** Mã quyền này đã được khai báo trong danh mục của guard chưa (cả page lẫn action). */
function hrp_permission_defined(string $guard, string $code): bool
{
    $codes = hrp_cache('defined:' . $guard, function () use ($guard): array {
        $st = db()->prepare('SELECT code FROM permissions WHERE guard = ?');
        $st->execute([$guard]);
        return array_flip($st->fetchAll(PDO::FETCH_COLUMN));
    });
    return isset($codes[$code]);
}

/** Tài khoản có quyền này trong guard này không. Mã quyền không tồn tại trong guard thì luôn false. */
function hrp_can(string $guard, int $accountId, string $code): bool
{
    $account = hrp_account($guard, $accountId);
    return $account['valid'] && isset($account['permissions'][$code]);
}

/** Tài khoản là owner của guard này không (tài khoản còn tồn tại và giữ chức vụ owner). */
function hrp_is_owner(string $guard, int $accountId): bool
{
    return hrp_account($guard, $accountId)['owner'];
}

// ---------------------------------------------------------------------------
// element_selector: mảng JSON các CSS selector. Chỉ là gợi ý giao diện, không phải cơ chế bảo mật.
// ---------------------------------------------------------------------------

/**
 * Giải mã cột element_selector thành danh sách selector. NULL, mảng rỗng hoặc dữ liệu hỏng trả về mảng rỗng.
 * Phần tử không phải chuỗi hoặc rỗng bị bỏ qua.
 */
function hrp_selectors_decode(?string $json): array
{
    if ($json === null || $json === '') {
        return [];
    }
    $data = json_decode($json, true);
    if (!is_array($data) || !array_is_list($data)) {
        return [];
    }

    $selectors = [];
    foreach ($data as $item) {
        if (is_string($item) && $item !== '') {
            $selectors[] = $item;
        }
    }
    return $selectors;
}

/**
 * Mã hóa danh sách selector để ghi vào cột element_selector. Cùng quy tắc với CHECK trong DB:
 * mỗi phần tử là chuỗi không rỗng, tối đa 255 ký tự, không trùng nhau, không có ký tự điều khiển.
 * Khoảng trắng hai đầu được cắt. Danh sách rỗng trả null (không kiểm soát phần tử nào).
 * Dữ liệu sai thì ném HrpError('invalid').
 */
function hrp_selectors_encode(array $selectors): ?string
{
    $clean = [];
    foreach ($selectors as $selector) {
        if (!is_string($selector)) {
            throw new HrpError('invalid');
        }
        $selector = trim($selector);
        if ($selector === '' || mb_strlen($selector, 'UTF-8') > 255 || preg_match('/[\x00-\x1F\x7F]/', $selector)) {
            throw new HrpError('invalid');
        }
        if (in_array($selector, $clean, true)) {
            throw new HrpError('invalid');
        }
        $clean[] = $selector;
    }

    if ($clean === []) {
        return null;
    }
    return json_encode($clean, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
}

// ---------------------------------------------------------------------------
// 4. Bảo vệ quyền owner và chống tự nâng quyền
// Giao diện và code ghi sau này phải gọi các hàm này TRƯỚC khi ghi vào account_roles, role_permissions, account_permissions.
// ---------------------------------------------------------------------------

/** Chức vụ của guard theo id. Không thấy hoặc khác guard thì ném lỗi. */
function hrp_role_row(string $guard, int $roleId): array
{
    $st = db()->prepare('SELECT id, code, is_system FROM roles WHERE guard = ? AND id = ?');
    $st->execute([$guard, $roleId]);
    $role = $st->fetch();
    if (!$role) {
        throw new HrpError('invalid');
    }
    return $role;
}

/**
 * Được gán chức vụ này cho tài khoản khác không.
 *   - Chức vụ owner chỉ owner mới gán được.
 *   - Người không phải owner không được gán chức vụ chứa quyền mà chính họ không có (chống tự nâng quyền).
 */
function hrp_assert_can_assign_role(string $guard, int $actorId, int $roleId): void
{
    $actor = hrp_account($guard, $actorId);
    if (!$actor['valid']) {
        throw new HrpError('forbidden');
    }

    $role = hrp_role_row($guard, $roleId);
    if ($actor['owner']) {
        return;
    }
    if ($role['code'] === HRP_OWNER_ROLE) {
        throw new HrpError('forbidden');
    }

    $st = db()->prepare(
        'SELECT p.code
         FROM role_permissions rp
         JOIN permissions p ON p.guard = rp.guard AND p.id = rp.permission_id
         WHERE rp.guard = ? AND rp.role_id = ?'
    );
    $st->execute([$guard, $roleId]);
    foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $code) {
        if (!isset($actor['permissions'][$code])) {
            throw new HrpError('forbidden');
        }
    }
}

/** Được sửa danh sách quyền hoặc xóa chức vụ này không. Chức vụ owner chỉ owner mới sửa được. */
function hrp_assert_can_edit_role(string $guard, int $actorId, int $roleId): void
{
    $actor = hrp_account($guard, $actorId);
    if (!$actor['valid']) {
        throw new HrpError('forbidden');
    }

    $role = hrp_role_row($guard, $roleId);
    if ($role['code'] === HRP_OWNER_ROLE && !$actor['owner']) {
        throw new HrpError('forbidden');
    }
}

/** Được cấp quyền này (cho chức vụ hoặc cho tài khoản) không. Người không phải owner chỉ cấp được quyền mà chính mình đang có hiệu lực. */
function hrp_assert_can_grant(string $guard, int $actorId, string $code): void
{
    $actor = hrp_account($guard, $actorId);
    if (!$actor['valid']) {
        throw new HrpError('forbidden');
    }
    if ($actor['owner']) {
        return;
    }
    if (!isset($actor['permissions'][$code])) {
        throw new HrpError('forbidden');
    }
}

// ---------------------------------------------------------------------------
// 5. Đọc dữ liệu cho giao diện quản lý
// ---------------------------------------------------------------------------

/** Danh sách guard có thể quản lý. */
function hrp_guards(): array
{
    return array_keys(HRP_GUARD_PREFIXES);
}

function hrp_guard_known(string $guard): bool
{
    return isset(HRP_GUARD_PREFIXES[$guard]);
}

/** Chức vụ có tồn tại trong guard này không (tìm theo mã). */
function hrp_role_exists(string $guard, string $code): bool
{
    $st = db()->prepare('SELECT 1 FROM roles WHERE guard = ? AND code = ?');
    $st->execute([$guard, $code]);
    return $st->fetchColumn() !== false;
}

/** Mã chức vụ hiện tại của tài khoản trong guard, hoặc null nếu chưa có. */
function hrp_account_role_code(string $guard, int $accountId): ?string
{
    $st = db()->prepare(
        'SELECT r.code
         FROM account_roles ar
         JOIN roles r ON r.guard = ar.guard AND r.id = ar.role_id
         WHERE ar.guard = ? AND ar.account_id = ?'
    );
    $st->execute([$guard, $accountId]);
    $code = $st->fetchColumn();
    return $code === false ? null : (string)$code;
}

/**
 * Chức vụ của một guard kèm số tài khoản đang dùng và số quyền đã gán.
 * Thứ tự: owner trước, rồi chức vụ hệ thống, rồi chức vụ tự tạo theo tên.
 */
function hrp_roles(string $guard): array
{
    $st = db()->prepare(
        "SELECT r.id, r.code, r.name, r.is_system,
                (SELECT COUNT(*) FROM account_roles ar WHERE ar.guard = r.guard AND ar.role_id = r.id) AS accounts,
                (SELECT COUNT(*) FROM role_permissions rp WHERE rp.role_id = r.id) AS permissions
         FROM roles r
         WHERE r.guard = ?
         ORDER BY (r.code = 'owner') DESC, r.is_system DESC, r.name"
    );
    $st->execute([$guard]);
    return $st->fetchAll();
}

/** Một chức vụ theo id (cùng guard), hoặc null. */
function hrp_role_get(string $guard, int $roleId): ?array
{
    foreach (hrp_roles($guard) as $role) {
        if ((int)$role['id'] === $roleId) {
            return $role;
        }
    }
    return null;
}

/** Mã các quyền đã gán cho một chức vụ. */
function hrp_role_permission_codes(string $guard, int $roleId): array
{
    $st = db()->prepare(
        'SELECT p.code
         FROM role_permissions rp
         JOIN permissions p ON p.guard = rp.guard AND p.id = rp.permission_id
         WHERE rp.guard = ? AND rp.role_id = ?'
    );
    $st->execute([$guard, $roleId]);
    return $st->fetchAll(PDO::FETCH_COLUMN);
}

/**
 * Cây quyền của một guard: mỗi phần tử là một page, kèm mảng 'actions'.
 * Mỗi quyền có thêm 'selectors' (mảng đã giải mã từ element_selector).
 */
function hrp_permission_tree(string $guard): array
{
    $st = db()->prepare(
        'SELECT id, code, name_vi, name_en, name_zh, type, parent_id, route_path, element_selector, sort_order
         FROM permissions
         WHERE guard = ?
         ORDER BY sort_order, id'
    );
    $st->execute([$guard]);

    $pages = [];
    $actions = [];
    foreach ($st->fetchAll() as $row) {
        $row['id'] = (int)$row['id'];
        $row['sort_order'] = (int)$row['sort_order'];
        $row['selectors'] = hrp_selectors_decode($row['element_selector']);
        if ($row['type'] === 'page') {
            $row['actions'] = [];
            $pages[$row['id']] = $row;
        } else {
            $actions[] = $row;
        }
    }
    foreach ($actions as $action) {
        $parentId = (int)$action['parent_id'];
        if (isset($pages[$parentId])) {
            $pages[$parentId]['actions'][] = $action;
        }
    }
    return array_values($pages);
}

/** Tên quyền theo ngôn ngữ hiện tại, thiếu thì lùi về tiếng Việt rồi mã quyền. */
function hrp_label(array $permission): string
{
    $lang = function_exists('current_lang') ? current_lang() : 'vi';
    $key = $lang === 'en' ? 'name_en' : ($lang === 'zh' ? 'name_zh' : 'name_vi');
    foreach ([$key, 'name_vi'] as $field) {
        $name = trim((string)($permission[$field] ?? ''));
        if ($name !== '') {
            return $name;
        }
    }
    return (string)$permission['code'];
}

/** Chức vụ của một tài khoản: ['code' => ..., 'name' => ..., 'is_system' => ...] hoặc null nếu chưa có. */
function hrp_account_role_info(string $guard, int $accountId): ?array
{
    $st = db()->prepare(
        'SELECT r.code, r.name, r.is_system
         FROM account_roles ar
         JOIN roles r ON r.guard = ar.guard AND r.id = ar.role_id
         WHERE ar.guard = ? AND ar.account_id = ?'
    );
    $st->execute([$guard, $accountId]);
    $row = $st->fetch();
    return $row ?: null;
}

// Văn bản thông báo (hrp_t) cần có cả khi trang bị từ chối ở bước chặn route, trước khi giao diện quản lý được nạp.
require_once __DIR__ . '/permission_i18n.php';

// Khóa phần tử trên giao diện theo quyền thao tác (làm xám hoặc ẩn các nút người dùng không có quyền).
require_once __DIR__ . '/permission_ui.php';
