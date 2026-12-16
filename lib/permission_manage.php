<?php
/**
 * Ghi dữ liệu phân quyền: chức vụ, quyền của chức vụ, quyền riêng của tài khoản, danh mục quyền.
 * Mọi hàm ghi đều:
 *   - kiểm tra người thao tác ($actorId là tài khoản admin) có quyền quản lý tương ứng,
 *   - chỉ cho owner thao tác trên guard khác 'admin',
 *   - chạy trong transaction (dùng lại transaction đang mở nếu có) và xóa cache quyền sau khi ghi,
 *   - ném HrpError với mã lỗi, giao diện đổi mã đó thành thông báo qua hrp_t().
 * Việc kiểm tra bảo vệ owner và chống tự nâng quyền dùng các hàm hrp_assert_* trong permissions.php.
 */
if (!function_exists('db') || !function_exists('hrp_can')) {
    http_response_code(404);
    exit;
}

// ---------------------------------------------------------------------------
// Nền tảng dùng chung
// ---------------------------------------------------------------------------

/** Chạy $fn trong transaction. Dùng lại transaction đang mở (ví dụ haa_change). Luôn xóa cache quyền sau khi xong. */
function hrp_tx(callable $fn): mixed
{
    $pdo = db();
    $own = !$pdo->inTransaction();
    if ($own) {
        $pdo->beginTransaction();
    }

    try {
        $result = $fn();
        if ($own) {
            $pdo->commit();
        }
        hrp_reset_cache();
        return $result;
    } catch (Throwable $e) {
        if ($own && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        hrp_reset_cache();
        throw $e;
    }
}

/**
 * Người thao tác (tài khoản admin) có được quản lý guard này với quyền $permission không.
 * Guard khác 'admin' (ví dụ partner) chỉ owner của guard admin được quản lý.
 */
function hrp_require_manager(string $guard, int $actorId, string $permission): void
{
    if (!hrp_guard_known($guard)) {
        throw new HrpError('invalid');
    }
    if ($guard !== 'admin') {
        if (!hrp_is_owner('admin', $actorId)) {
            throw new HrpError('forbidden');
        }
        return;
    }
    if (!hrp_can('admin', $actorId, $permission)) {
        throw new HrpError('forbidden');
    }
}

/** Làm sạch một chuỗi nhập: phải là UTF-8 hợp lệ, không ký tự điều khiển, không quá $max ký tự. */
function hrp_clean_text(mixed $value, int $max, bool $required, string $errorKey = 'invalid'): string
{
    if (!is_string($value) || !preg_match('//u', $value) || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $value)) {
        throw new HrpError($errorKey);
    }
    $value = trim($value);
    if ($required && $value === '') {
        throw new HrpError($errorKey);
    }
    if (mb_strlen($value, 'UTF-8') > $max) {
        throw new HrpError($errorKey);
    }
    return $value;
}

/** Tạo mã dạng chữ thường, số và dấu gạch dưới từ tên (bỏ dấu tiếng Việt). */
function hrp_slug(string $name): string
{
    $name = mb_strtolower($name, 'UTF-8');
    if (function_exists('transliterator_transliterate')) {
        $converted = transliterator_transliterate('Any-Latin; Latin-ASCII', $name);
        if (is_string($converted)) {
            $name = $converted;
        }
    }
    $name = strtr($name, [
        'à' => 'a', 'á' => 'a', 'ả' => 'a', 'ã' => 'a', 'ạ' => 'a', 'ă' => 'a', 'ằ' => 'a', 'ắ' => 'a', 'ẳ' => 'a', 'ẵ' => 'a', 'ặ' => 'a',
        'â' => 'a', 'ầ' => 'a', 'ấ' => 'a', 'ẩ' => 'a', 'ẫ' => 'a', 'ậ' => 'a', 'đ' => 'd',
        'è' => 'e', 'é' => 'e', 'ẻ' => 'e', 'ẽ' => 'e', 'ẹ' => 'e', 'ê' => 'e', 'ề' => 'e', 'ế' => 'e', 'ể' => 'e', 'ễ' => 'e', 'ệ' => 'e',
        'ì' => 'i', 'í' => 'i', 'ỉ' => 'i', 'ĩ' => 'i', 'ị' => 'i',
        'ò' => 'o', 'ó' => 'o', 'ỏ' => 'o', 'õ' => 'o', 'ọ' => 'o', 'ô' => 'o', 'ồ' => 'o', 'ố' => 'o', 'ổ' => 'o', 'ỗ' => 'o', 'ộ' => 'o',
        'ơ' => 'o', 'ờ' => 'o', 'ớ' => 'o', 'ở' => 'o', 'ỡ' => 'o', 'ợ' => 'o',
        'ù' => 'u', 'ú' => 'u', 'ủ' => 'u', 'ũ' => 'u', 'ụ' => 'u', 'ư' => 'u', 'ừ' => 'u', 'ứ' => 'u', 'ử' => 'u', 'ữ' => 'u', 'ự' => 'u',
        'ỳ' => 'y', 'ý' => 'y', 'ỷ' => 'y', 'ỹ' => 'y', 'ỵ' => 'y',
    ]);
    $slug = trim((string)preg_replace('/[^a-z0-9]+/', '_', $name), '_');
    if ($slug === '') {
        $slug = 'role';
    }
    if (!ctype_alpha($slug[0])) {
        $slug = 'r_' . $slug;
    }
    return substr($slug, 0, 40);
}

// ---------------------------------------------------------------------------
// Chức vụ
// ---------------------------------------------------------------------------

/** Tạo chức vụ mới (không phải chức vụ hệ thống). Mã tự sinh từ tên, trùng thì thêm hậu tố _2, _3... Trả về id. */
function hrp_role_create(string $guard, int $actorId, mixed $name): int
{
    hrp_require_manager($guard, $actorId, 'role.manage');
    $name = hrp_clean_text($name, 120, true, 'name_required');

    return (int)hrp_tx(function () use ($guard, $name): int {
        $base = hrp_slug($name);
        $code = $base;
        for ($i = 2; hrp_role_exists($guard, $code); $i++) {
            if ($i > 99) {
                throw new HrpError('duplicate');
            }
            $suffix = '_' . $i;
            $code = substr($base, 0, 40 - strlen($suffix)) . $suffix;
        }

        try {
            $st = db()->prepare('INSERT INTO roles (guard, code, name, is_system) VALUES (?, ?, ?, 0)');
            $st->execute([$guard, $code, $name]);
        } catch (PDOException $e) {
            throw new HrpError('duplicate');
        }
        return (int)db()->lastInsertId();
    });
}

/** Đổi tên chức vụ. Mã chức vụ không đổi. */
function hrp_role_rename(string $guard, int $actorId, int $roleId, mixed $name): void
{
    hrp_require_manager($guard, $actorId, 'role.manage');
    $name = hrp_clean_text($name, 120, true, 'name_required');

    hrp_tx(function () use ($guard, $actorId, $roleId, $name): void {
        hrp_role_row($guard, $roleId);
        if ($guard === 'admin') {
            hrp_assert_can_edit_role($guard, $actorId, $roleId);
        }
        $st = db()->prepare('UPDATE roles SET name = ? WHERE guard = ? AND id = ?');
        $st->execute([$name, $guard, $roleId]);
    });
}

/** Xóa chức vụ. Không xóa chức vụ hệ thống, không xóa chức vụ đang có tài khoản. */
function hrp_role_delete(string $guard, int $actorId, int $roleId): void
{
    hrp_require_manager($guard, $actorId, 'role.manage');

    hrp_tx(function () use ($guard, $actorId, $roleId): void {
        $st = db()->prepare('SELECT id, code, is_system FROM roles WHERE guard = ? AND id = ? FOR UPDATE');
        $st->execute([$guard, $roleId]);
        $role = $st->fetch();
        if (!$role) {
            throw new HrpError('invalid');
        }
        if ((int)$role['is_system'] === 1 || $role['code'] === HRP_OWNER_ROLE) {
            throw new HrpError('role_locked');
        }
        if ($guard === 'admin') {
            hrp_assert_can_edit_role($guard, $actorId, $roleId);
        }

        $used = db()->prepare('SELECT COUNT(*) FROM account_roles WHERE guard = ? AND role_id = ?');
        $used->execute([$guard, $roleId]);
        if ((int)$used->fetchColumn() > 0) {
            throw new HrpError('role_in_use');
        }

        $delete = db()->prepare('DELETE FROM roles WHERE guard = ? AND id = ?');
        $delete->execute([$guard, $roleId]);
    });
}

/**
 * Đặt toàn bộ quyền của một chức vụ theo danh sách mã quyền.
 *   - Chức vụ owner luôn có toàn quyền nên không sửa được.
 *   - Action được chọn mà page cha chưa được chọn thì tự thêm page cha.
 *   - Người không phải owner chỉ cấp được quyền mình đang có, và quyền họ không có trong chức vụ được giữ nguyên.
 */
function hrp_role_set_permissions(string $guard, int $actorId, int $roleId, array $codes): void
{
    hrp_require_manager($guard, $actorId, 'role.manage');

    hrp_tx(function () use ($guard, $actorId, $roleId, $codes): void {
        $st = db()->prepare('SELECT id, code FROM roles WHERE guard = ? AND id = ? FOR UPDATE');
        $st->execute([$guard, $roleId]);
        $role = $st->fetch();
        if (!$role) {
            throw new HrpError('invalid');
        }
        if ($role['code'] === HRP_OWNER_ROLE) {
            throw new HrpError('role_locked');
        }
        if ($guard === 'admin') {
            hrp_assert_can_edit_role($guard, $actorId, $roleId);
        }

        $catalog = db()->prepare('SELECT id, code, type, parent_id FROM permissions WHERE guard = ?');
        $catalog->execute([$guard]);
        $byCode = [];
        $byId = [];
        foreach ($catalog->fetchAll() as $row) {
            $byCode[$row['code']] = $row;
            $byId[(int)$row['id']] = $row;
        }

        $wanted = [];
        foreach ($codes as $code) {
            if (!is_string($code) || !isset($byCode[$code])) {
                throw new HrpError('invalid');
            }
            $wanted[$code] = true;
            if ($byCode[$code]['type'] === 'action') {
                $parent = $byId[(int)$byCode[$code]['parent_id']] ?? null;
                if ($parent) {
                    $wanted[$parent['code']] = true;
                }
            }
        }

        $isOwnerActor = ($guard !== 'admin') || hrp_is_owner('admin', $actorId);
        if (!$isOwnerActor) {
            foreach (array_keys($wanted) as $code) {
                hrp_assert_can_grant($guard, $actorId, $code);
            }
            // Quyền đang có trong chức vụ mà người thao tác không có thì không được tước đi.
            foreach (hrp_role_permission_codes($guard, $roleId) as $existing) {
                if (!hrp_can($guard, $actorId, $existing)) {
                    $wanted[$existing] = true;
                }
            }
        }

        $clear = db()->prepare('DELETE FROM role_permissions WHERE guard = ? AND role_id = ?');
        $clear->execute([$guard, $roleId]);

        $insert = db()->prepare('INSERT INTO role_permissions (guard, role_id, permission_id) VALUES (?, ?, ?)');
        foreach (array_keys($wanted) as $code) {
            $insert->execute([$guard, $roleId, (int)$byCode[$code]['id']]);
        }
    });
}

// ---------------------------------------------------------------------------
// Gán chức vụ và quyền riêng cho tài khoản
// ---------------------------------------------------------------------------

/**
 * Gán chức vụ (theo mã) cho tài khoản admin. Gọi trong transaction của haa_change khi tạo hoặc sửa tài khoản.
 * Chỉ owner mới gán được chức vụ owner, và chỉ gán được chức vụ không chứa quyền mà người gán không có.
 */
function hrp_set_account_role(string $guard, int $actorId, int $accountId, string $roleCode): void
{
    hrp_tx(function () use ($guard, $actorId, $accountId, $roleCode): void {
        $st = db()->prepare('SELECT id FROM roles WHERE guard = ? AND code = ?');
        $st->execute([$guard, $roleCode]);
        $roleId = $st->fetchColumn();
        if ($roleId === false) {
            throw new HrpError('invalid');
        }
        hrp_assert_can_assign_role($guard, $actorId, (int)$roleId);

        $save = db()->prepare(
            'INSERT INTO account_roles (guard, account_id, role_id) VALUES (?, ?, ?)
             ON DUPLICATE KEY UPDATE role_id = VALUES(role_id)'
        );
        $save->execute([$guard, $accountId, (int)$roleId]);
    });
}

/** Xóa chức vụ và quyền riêng của một tài khoản (gọi khi xóa tài khoản, cùng transaction). */
function hrp_clear_account(string $guard, int $accountId): void
{
    hrp_tx(function () use ($guard, $accountId): void {
        foreach (['account_roles', 'account_permissions'] as $table) {
            $st = db()->prepare("DELETE FROM $table WHERE guard = ? AND account_id = ?");
            $st->execute([$guard, $accountId]);
        }
    });
}

/** Quyền riêng của tài khoản: mảng [mã quyền => 1 (cấp thêm) hoặc 0 (thu hồi)]. */
function hrp_account_overrides(string $guard, int $accountId): array
{
    $st = db()->prepare(
        'SELECT p.code, ap.allow
         FROM account_permissions ap
         JOIN permissions p ON p.guard = ap.guard AND p.id = ap.permission_id
         WHERE ap.guard = ? AND ap.account_id = ?'
    );
    $st->execute([$guard, $accountId]);

    $map = [];
    foreach ($st->fetchAll() as $row) {
        $map[$row['code']] = (int)$row['allow'];
    }
    return $map;
}

/**
 * Đặt toàn bộ quyền riêng của một tài khoản admin. $choices là [mã quyền => 'allow' | 'deny'],
 * quyền không có trong mảng (hoặc 'inherit') nghĩa là theo chức vụ.
 * Không đặt quyền riêng cho owner (owner bỏ qua RBAC nên vô nghĩa). Người không phải owner chỉ cấp thêm được quyền mình có.
 */
function hrp_account_set_overrides(int $actorId, int $accountId, array $choices): void
{
    hrp_require_manager('admin', $actorId, 'account.manage');
    $guard = 'admin';

    hrp_tx(function () use ($guard, $actorId, $accountId, $choices): void {
        if (!hrp_account_exists($guard, $accountId)) {
            throw new HrpError('missing');
        }
        if (hrp_is_owner($guard, $accountId)) {
            throw new HrpError('role_locked');
        }

        $catalog = db()->prepare('SELECT id, code FROM permissions WHERE guard = ?');
        $catalog->execute([$guard]);
        $ids = [];
        foreach ($catalog->fetchAll() as $row) {
            $ids[$row['code']] = (int)$row['id'];
        }

        $final = [];
        foreach ($choices as $code => $choice) {
            if ($choice === 'inherit' || $choice === '') {
                continue;
            }
            if (!is_string($code) || !isset($ids[$code]) || !in_array($choice, ['allow', 'deny'], true)) {
                throw new HrpError('invalid');
            }
            if ($choice === 'allow') {
                hrp_assert_can_grant($guard, $actorId, $code);
            }
            $final[$code] = ($choice === 'allow') ? 1 : 0;
        }

        // Người không phải owner không được xóa quyền cấp thêm mà chính họ không có thể cấp.
        if (!hrp_is_owner($guard, $actorId)) {
            foreach (hrp_account_overrides($guard, $accountId) as $code => $allow) {
                if ($allow === 1 && !isset($final[$code]) && !hrp_can($guard, $actorId, $code)) {
                    $final[$code] = 1;
                }
            }
        }

        $clear = db()->prepare('DELETE FROM account_permissions WHERE guard = ? AND account_id = ?');
        $clear->execute([$guard, $accountId]);

        $insert = db()->prepare(
            'INSERT INTO account_permissions (guard, account_id, permission_id, allow) VALUES (?, ?, ?, ?)'
        );
        foreach ($final as $code => $allow) {
            $insert->execute([$guard, $accountId, $ids[$code], $allow]);
        }
    });
}

// ---------------------------------------------------------------------------
// Danh mục quyền
// ---------------------------------------------------------------------------

/** Tách chuỗi nhập (mỗi dòng hoặc mỗi dấu phẩy một mục) thành danh sách. */
function hrp_split_lines(mixed $text): array
{
    if (is_array($text)) {
        $text = implode("\n", array_map('strval', $text));
    }
    if (!is_string($text)) {
        return [];
    }
    $items = [];
    foreach (preg_split('/[\r\n]+/', $text) as $line) {
        // Dòng trống (ô nhập để trống hoặc xuống dòng thừa) bị bỏ qua.
        if (trim($line) !== '') {
            $items[] = $line;
        }
    }
    return $items;
}

/**
 * Chuẩn hóa ô nhập route thành chuỗi lưu vào route_path (các mẫu cách nhau bằng dấu phẩy), hoặc null nếu để trống.
 * Mỗi mẫu phải hợp lệ (hrp_pattern_valid) và không trùng nhau.
 */
function hrp_route_input(mixed $text): ?string
{
    $patterns = [];
    foreach (hrp_split_lines($text) as $line) {
        foreach (hrp_route_patterns($line) as $pattern) {
            if (!hrp_pattern_valid($pattern)) {
                throw new HrpError('route_invalid');
            }
            if (in_array($pattern, $patterns, true)) {
                throw new HrpError('route_invalid');
            }
            $patterns[] = $pattern;
        }
    }
    return $patterns === [] ? null : implode(',', $patterns);
}

/** Bỏ dấu tiếng Việt, chỉ giữ a-z, 0-9 và gạch dưới để làm phần tên trong mã quyền. */
function hrp_code_slug(string $text): string
{
    $text = mb_strtolower($text, 'UTF-8');
    $text = strtr($text, ['đ' => 'd']);
    if (class_exists('Normalizer')) {
        $text = (string)Normalizer::normalize($text, Normalizer::FORM_D);
        $text = (string)preg_replace('/\p{Mn}+/u', '', $text);
    }
    $text = trim((string)preg_replace('/[^a-z0-9]+/', '_', $text), '_');
    if ($text === '' || !ctype_alpha($text[0])) {
        $text = 'p' . $text;
    }
    return substr($text, 0, 30);
}

/**
 * Phần "hành động của nút" trong mã quyền thao tác: lấy giá trị của selector có dạng nút gửi biểu mẫu
 * (ví dụ button[name="action"][value="status"] cho "status"). Không có selector nào như vậy thì dùng tên quyền.
 */
function hrp_code_action_part(array $selectors, string $name): string
{
    foreach ($selectors as $selector) {
        $key = hrp_selector_key((string)$selector);
        if ($key !== null && $key !== '*') {
            $value = explode('=', $key, 2)[1];
            if ($value !== '') {
                return hrp_code_slug($value);
            }
        }
    }
    return hrp_code_slug($name);
}

/**
 * Tự sinh mã quyền chưa dùng: page có dạng <tên>.view, action có dạng <khu vực của page cha>.<hành động của nút>
 * (ví dụ order.status cho nút action=status trong chức năng order.view). Trùng mã thì thêm hậu tố số.
 */
function hrp_generate_code(string $guard, string $type, string $parentCode, string $name, array $selectors = []): string
{
    $slug = $type === 'action' ? hrp_code_action_part($selectors, $name) : hrp_code_slug($name);
    if ($type === 'action') {
        $area = explode('.', $parentCode)[0];
        $area = preg_match('/^[a-z][a-z0-9_]*$/', $area) ? $area : 'perm';
        $base = $area . '.' . $slug;
    } else {
        $base = $slug . '.view';
    }
    $exists = db()->prepare('SELECT 1 FROM permissions WHERE guard = ? AND code = ?');
    $code = $base;
    for ($i = 2; $i < 1000; $i++) {
        $exists->execute([$guard, $code]);
        if (!$exists->fetchColumn()) {
            return $code;
        }
        $code = $base . '_' . $i;
    }
    throw new HrpError('duplicate');
}

/**
 * Thêm hoặc sửa một quyền trong danh mục. $input có: id (0 là thêm mới), code, type, parent_code,
 * name_vi, name_en, name_zh, route_path, selectors (mỗi dòng một selector), sort_order.
 * Khi sửa chỉ đổi được tên, route, selector, thứ tự. Mã, loại và quyền cha giữ nguyên để không làm hỏng quyền đã gán.
 * Từ chối nếu mẫu route mới xung đột với mẫu của quyền khác. Trả về id.
 */
function hrp_permission_save(string $guard, int $actorId, array $input): int
{
    hrp_require_manager($guard, $actorId, 'role.manage');

    $id = (int)($input['id'] ?? 0);
    $nameVi = hrp_clean_text($input['name_vi'] ?? '', 160, true, 'name_required');
    $nameEn = hrp_clean_text($input['name_en'] ?? '', 160, false);
    $nameZh = hrp_clean_text($input['name_zh'] ?? '', 160, false);
    $route = hrp_route_input($input['route_path'] ?? '');
    $selectors = hrp_selectors_encode(hrp_split_lines($input['selectors'] ?? ''));
    $sort = (int)($input['sort_order'] ?? 0);
    if ($sort < 0 || $sort > 100000) {
        throw new HrpError('invalid');
    }

    return (int)hrp_tx(function () use ($guard, $id, $input, $nameVi, $nameEn, $nameZh, $route, $selectors, $sort): int {
        if ($id > 0) {
            $st = db()->prepare('SELECT id, code FROM permissions WHERE guard = ? AND id = ? FOR UPDATE');
            $st->execute([$guard, $id]);
            $current = $st->fetch();
            if (!$current) {
                throw new HrpError('invalid');
            }
            $code = (string)$current['code'];
        } else {
            $code = trim((string)($input['code'] ?? ''));
            if ($code === '') {
                $code = hrp_generate_code($guard, (string)($input['type'] ?? ''), (string)($input['parent_code'] ?? ''), $nameVi, hrp_split_lines($input['selectors'] ?? ''));
            }
            if (!preg_match('/^[a-z][a-z0-9_]*(\.[a-z][a-z0-9_]*)+$/D', $code)) {
                throw new HrpError('code_invalid');
            }
        }

        // Mẫu route mới không được xung đột với mẫu của quyền khác.
        if ($route !== null) {
            $entries = array_values(array_filter(
                hrp_route_entries($guard),
                fn(array $entry): bool => $entry['code'] !== $code
            ));
            foreach (hrp_route_patterns($route) as $pattern) {
                $entries[] = ['code' => $code, 'pattern' => $pattern];
            }
            foreach (hrp_catalog_conflicts($entries) as $conflict) {
                if ($conflict['a_code'] === $code || $conflict['b_code'] === $code) {
                    throw new HrpError('route_conflict');
                }
            }
        }

        if ($id > 0) {
            $update = db()->prepare(
                'UPDATE permissions
                 SET name_vi = ?, name_en = ?, name_zh = ?, route_path = ?, element_selector = ?, sort_order = ?
                 WHERE guard = ? AND id = ?'
            );
            $update->execute([$nameVi, $nameEn, $nameZh, $route, $selectors, $sort, $guard, $id]);
            return $id;
        }

        $type = $input['type'] ?? '';
        if (!in_array($type, ['page', 'action'], true)) {
            throw new HrpError('invalid');
        }

        $parentId = null;
        if ($type === 'action') {
            $parentCode = hrp_clean_text($input['parent_code'] ?? '', 60, true, 'parent_required');
            $parent = db()->prepare("SELECT id FROM permissions WHERE guard = ? AND code = ? AND type = 'page'");
            $parent->execute([$guard, $parentCode]);
            $parentId = $parent->fetchColumn();
            if ($parentId === false) {
                throw new HrpError('parent_required');
            }
            $parentId = (int)$parentId;
        }

        try {
            $insert = db()->prepare(
                'INSERT INTO permissions
                    (guard, code, name_vi, name_en, name_zh, type, parent_id, route_path, element_selector, sort_order)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $insert->execute([$guard, $code, $nameVi, $nameEn, $nameZh, $type, $parentId, $route, $selectors, $sort]);
        } catch (PDOException $e) {
            throw new HrpError('duplicate');
        }
        return (int)db()->lastInsertId();
    });
}

/** Xóa một quyền khỏi danh mục. Page còn action con thì phải xóa action trước. Các dòng gán quyền tự xóa theo. */
function hrp_permission_delete(string $guard, int $actorId, int $permissionId): void
{
    hrp_require_manager($guard, $actorId, 'role.manage');

    hrp_tx(function () use ($guard, $permissionId): void {
        $st = db()->prepare('SELECT id, type FROM permissions WHERE guard = ? AND id = ? FOR UPDATE');
        $st->execute([$guard, $permissionId]);
        $permission = $st->fetch();
        if (!$permission) {
            throw new HrpError('invalid');
        }

        if ($permission['type'] === 'page') {
            $children = db()->prepare('SELECT COUNT(*) FROM permissions WHERE guard = ? AND parent_id = ?');
            $children->execute([$guard, $permissionId]);
            if ((int)$children->fetchColumn() > 0) {
                throw new HrpError('has_children');
            }
        }

        $delete = db()->prepare('DELETE FROM permissions WHERE guard = ? AND id = ?');
        $delete->execute([$guard, $permissionId]);
    });
}

// ---------------------------------------------------------------------------
// Xuất và nhập danh mục quyền bằng file JSON
// ---------------------------------------------------------------------------

const HRP_CATALOG_FORMAT = 'hrp-permission-catalog';
const HRP_CATALOG_VERSION = 1;
const HRP_CATALOG_MAX_BYTES = 1000000;
const HRP_CATALOG_MAX_ENTRIES = 500;

/**
 * Cấu trúc danh mục quyền của một guard dưới dạng mảng để mã hóa JSON.
 * Mỗi chức năng (page) có danh sách quyền thao tác (actions) lồng bên trong; chỉ chứa dữ liệu cấu hình,
 * không có id nội bộ, không có chức vụ hay tài khoản.
 */
function hrp_catalog_export(string $guard): array
{
    $entry = function (array $row): array {
        return [
            'code' => $row['code'],
            'name_vi' => $row['name_vi'],
            'name_en' => $row['name_en'],
            'name_zh' => $row['name_zh'],
            'route_path' => $row['route_path'],
            'selectors' => $row['selectors'],
            'sort_order' => (int)$row['sort_order'],
        ];
    };

    $pages = [];
    foreach (hrp_permission_tree($guard) as $page) {
        $item = $entry($page);
        $item['actions'] = array_map($entry, $page['actions']);
        $pages[] = $item;
    }

    return [
        'format' => HRP_CATALOG_FORMAT,
        'version' => HRP_CATALOG_VERSION,
        'guard' => $guard,
        'exported_at' => date('c'),
        'pages' => $pages,
    ];
}

/** Chi tiết dòng bị lỗi khi nhập (mã quyền), để giao diện báo rõ. Gọi không tham số để đọc. */
function hrp_import_detail(?string $set = null): string
{
    static $detail = '';
    if ($set !== null) {
        $detail = $set;
    }
    return $detail;
}

/**
 * Chuyển một mục trong file JSON thành dữ liệu cho hrp_permission_save. Sai kiểu dữ liệu thì ném HrpError('import_invalid').
 */
function hrp_import_entry(mixed $item, string $type, ?string $parentCode): array
{
    if (!is_array($item) || array_is_list($item)) {
        throw new HrpError('import_invalid');
    }
    $code = $item['code'] ?? null;
    if (!is_string($code) || $code === '') {
        throw new HrpError('import_invalid');
    }
    hrp_import_detail($code);

    foreach (['name_vi', 'name_en', 'name_zh'] as $field) {
        if (isset($item[$field]) && !is_string($item[$field])) {
            throw new HrpError('import_invalid');
        }
    }
    $route = $item['route_path'] ?? null;
    if ($route !== null && !is_string($route)) {
        throw new HrpError('import_invalid');
    }
    $selectors = $item['selectors'] ?? [];
    if (!is_array($selectors) || !array_is_list($selectors)) {
        throw new HrpError('import_invalid');
    }
    foreach ($selectors as $selector) {
        if (!is_string($selector)) {
            throw new HrpError('import_invalid');
        }
    }
    $sort = $item['sort_order'] ?? 0;
    if (!is_int($sort)) {
        throw new HrpError('import_invalid');
    }

    return [
        'code' => $code,
        'type' => $type,
        'parent_code' => $parentCode,
        'name_vi' => $item['name_vi'] ?? '',
        'name_en' => $item['name_en'] ?? '',
        'name_zh' => $item['name_zh'] ?? '',
        'route_path' => $route ?? '',
        'selectors' => implode("\n", $selectors),
        'sort_order' => $sort,
    ];
}

/**
 * Nhập danh mục quyền từ nội dung file JSON do hrp_catalog_export tạo ra. Trả về ['created' => n, 'updated' => n].
 * Quy tắc:
 *   - Theo mã quyền: chưa có thì thêm, đã có thì cập nhật tên, đường dẫn, selector, thứ tự. Không xóa gì (quyền không có trong file giữ nguyên).
 *   - Mã đã có nhưng khác loại (page với action) thì từ chối cả file. Quyền cha của quyền đã có không đổi.
 *   - Tất cả hoặc không gì cả: một mục lỗi thì không mục nào được lưu (hrp_import_detail cho biết mã bị lỗi).
 *   - Mỗi mục đi qua hrp_permission_save nên áp dụng đủ kiểm tra: quyền quản lý, đường dẫn hợp lệ và không xung đột, selector hợp lệ.
 * Lỗi: import_big, import_invalid, import_guard, import_type, hoặc lỗi của hrp_permission_save.
 */
function hrp_catalog_import(string $guard, int $actorId, mixed $json): array
{
    hrp_require_manager($guard, $actorId, 'role.manage');
    hrp_import_detail('');

    if (!is_string($json) || $json === '') {
        throw new HrpError('import_invalid');
    }
    if (strlen($json) > HRP_CATALOG_MAX_BYTES) {
        throw new HrpError('import_big');
    }
    $data = json_decode($json, true, 16);
    if (!is_array($data) || ($data['format'] ?? null) !== HRP_CATALOG_FORMAT || ($data['version'] ?? null) !== HRP_CATALOG_VERSION) {
        throw new HrpError('import_invalid');
    }
    if (($data['guard'] ?? null) !== $guard) {
        throw new HrpError('import_guard');
    }
    $pages = $data['pages'] ?? null;
    if (!is_array($pages) || !array_is_list($pages)) {
        throw new HrpError('import_invalid');
    }

    // Dựng toàn bộ danh sách việc cần làm trước khi ghi, để dữ liệu sai bị từ chối sớm.
    $jobs = [];
    foreach ($pages as $page) {
        $jobs[] = hrp_import_entry($page, 'page', null);
        $actions = is_array($page) ? ($page['actions'] ?? []) : [];
        if (!is_array($actions) || !array_is_list($actions)) {
            throw new HrpError('import_invalid');
        }
        foreach ($actions as $action) {
            $jobs[] = hrp_import_entry($action, 'action', (string)$page['code']);
        }
    }
    if (count($jobs) > HRP_CATALOG_MAX_ENTRIES) {
        throw new HrpError('import_big');
    }
    $seen = [];
    foreach ($jobs as $job) {
        if (isset($seen[$job['code']])) {
            hrp_import_detail($job['code']);
            throw new HrpError('import_invalid');
        }
        $seen[$job['code']] = true;
    }

    return hrp_tx(function () use ($guard, $actorId, $jobs): array {
        $find = db()->prepare('SELECT id, type FROM permissions WHERE guard = ? AND code = ? FOR UPDATE');
        $created = 0;
        $updated = 0;

        foreach ($jobs as $job) {
            hrp_import_detail($job['code']);
            $find->execute([$guard, $job['code']]);
            $row = $find->fetch();
            if ($row && $row['type'] !== $job['type']) {
                throw new HrpError('import_type');
            }

            $input = $job;
            $input['id'] = $row ? (int)$row['id'] : 0;
            hrp_permission_save($guard, $actorId, $input);
            $row ? $updated++ : $created++;
        }
        hrp_import_detail('');
        return ['created' => $created, 'updated' => $updated];
    });
}

// ---------------------------------------------------------------------------
// Cách xử lý phần tử bị khóa trên giao diện
// ---------------------------------------------------------------------------

/** Lưu cách xử lý phần tử mà tài khoản không có quyền: 'disable' (làm xám, không cho bấm) hoặc 'hide' (ẩn). Cần quyền quản lý chức vụ và quyền. */
function hrp_ui_mode_save(int $actorId, mixed $mode): void
{
    hrp_require_manager('admin', $actorId, 'role.manage');
    if (!is_string($mode) || !in_array($mode, ['disable', 'hide'], true)) {
        throw new HrpError('invalid');
    }
    set_setting('permission_ui_mode', $mode);
}
