<?php

/**
 * Giao diện quản lý phân quyền, nhúng vào admin/accounts.php.
 * Mỗi hàm hrp_view_* in ra HTML. Văn bản lấy từ hrp_t() (lib/permission_i18n.php).
 * Giao diện chỉ là lớp trình bày: mọi thao tác ghi đi qua lib/permission_manage.php, ở đó có kiểm tra quyền thật.
 */
if (!function_exists('db') || !function_exists('hrp_t')) {
    http_response_code(404);
    exit;
}

/** Địa chỉ trang tài khoản kèm tham số (bỏ tham số rỗng). */
function hrp_url(array $query = []): string
{
    $query = array_filter($query, fn($value): bool => $value !== null && $value !== '' && $value !== 0);
    $url = base_url('admin/accounts.php');
    return $query === [] ? $url : $url . '?' . http_build_query($query);
}

/** Trường ẩn để sau khi lưu quay lại đúng tab, guard và chức vụ đang xem. */
function hrp_return_fields(string $tab, string $guard, int $roleId = 0): string
{
    return '<input type="hidden" name="r_tab" value="' . e($tab) . '">'
        . '<input type="hidden" name="r_guard" value="' . e($guard) . '">'
        . '<input type="hidden" name="r_role" value="' . (int)$roleId . '">';
}

/** Thanh ba tab. */
function hrp_view_tabs(string $tab): void
{
    $tabs = [
        'roles' => 'tab_roles',
        'catalog' => 'tab_catalog',
        'accounts' => 'tab_accounts',
    ];
?>
    <nav class="hrp-tabs" aria-label="<?= e(hrp_t('tabs_label')) ?>">
        <?php foreach ($tabs as $key => $label): ?>
            <a href="<?= e(hrp_url(['tab' => $key === 'accounts' ? '' : $key])) ?>"
                class="<?= $tab === $key ? 'is-active' : '' ?>"
                <?= $tab === $key ? 'aria-current="page"' : '' ?>><?= e(hrp_t($label)) ?></a>
        <?php endforeach; ?>
    </nav>
<?php
}

/** Nút chuyển guard (Admin / Partner). */
function hrp_view_guard_switch(string $tab, string $guard, int $roleId = 0): void
{
?>
    <div class="hrp-guards" role="tablist">
        <?php foreach (hrp_guards() as $item): ?>
            <a href="<?= e(hrp_url(['tab' => $tab, 'guard' => $item])) ?>"
                class="<?= $item === $guard ? 'is-active' : '' ?>"><?= e(hrp_t('guard_' . $item)) ?></a>
        <?php endforeach; ?>
    </div>
<?php
}

// ---------------------------------------------------------------------------
// Tab "Chức vụ & phân quyền"
// ---------------------------------------------------------------------------

/** Biểu mẫu "Tạo chức vụ mới" luôn hiện ở cuối danh sách chức vụ (nút Tạo bị khóa cho tới khi nhập tên). */
function hrp_view_role_add(string $guard): void
{
    ?>
    <div class="hrp-role-add">
        <form method="post" class="hrp-role-new" autocomplete="off" data-hrp-role-new>
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="role_create">
            <?= hrp_return_fields('roles', $guard) ?>
            <label for="hrp-role-new-name"><?= e(hrp_t('role_new_title')) ?></label>
            <input id="hrp-role-new-name" name="name" maxlength="120" required data-hrp-role-new-name
                   placeholder="<?= e(hrp_t('role_new_placeholder')) ?>">
            <div class="hrp-role-new-actions">
                <button class="btn hrp-btn-cancel" type="button" data-hrp-role-new-cancel><?= e(hrp_t('perm_cancel')) ?></button>
                <button class="btn hrp-btn-primary" type="submit" data-hrp-role-new-submit disabled><?= e(hrp_t('role_new_save')) ?></button>
            </div>
        </form>
    </div>
    <?php
}

function hrp_view_roles(string $guard, int $roleId): void
{
    $roles = hrp_roles($guard);
    $selected = null;
    foreach ($roles as $role) {
        if ((int)$role['id'] === $roleId) {
            $selected = $role;
        }
    }
    if ($selected === null && $roles !== []) {
        $selected = $roles[0];
    }

    $tree = hrp_permission_tree($guard);
?>
    <section class="hrp-section">
        <header class="hrp-head">
            <div>
                <h2><?= e(hrp_t('roles_title')) ?></h2>
                <p class="muted"><?= e(hrp_t('roles_intro')) ?></p>
            </div>
        </header>

        <?php hrp_view_tabs('roles'); ?>

        <div class="hrp-toolbar">
            <?php hrp_view_guard_switch('roles', $guard); ?>
            <span class="muted"><?= e(hrp_t('perm_features', count($tree))) ?></span>
        </div>

        <?php if ($guard !== 'admin'): ?>
            <p class="hrp-note"><?= e(hrp_t('partner_note')) ?></p>
        <?php endif; ?>

        <?php if ($selected === null): ?>
            <p class="muted"><?= e(hrp_t('no_roles')) ?></p>
            <?php hrp_view_role_add($guard); ?>
        <?php else: ?>
            <div class="hrp-layout">
                <aside class="hrp-role-list" aria-label="<?= e(hrp_t('roles_list')) ?>">
                    <h3><?= e(hrp_t('roles_list')) ?></h3>
                    <div class="hrp-role-items">
                        <?php foreach ($roles as $role): ?>
                            <a href="<?= e(hrp_url(['tab' => 'roles', 'guard' => $guard, 'role' => (int)$role['id']])) ?>"
                                class="hrp-role-item <?= (int)$role['id'] === (int)$selected['id'] ? 'is-active' : '' ?>"
                                <?= (int)$role['id'] === (int)$selected['id'] ? 'aria-current="true" data-hrp-role-current' : '' ?>>
                                <strong><?= e(hrp_role_display($role['code'], $role['name'], (int)$role['is_system'])) ?></strong>
                                <small>
                                    <?= (int)$role['is_system'] === 1 ? e(hrp_t('role_system')) : e(hrp_t('role_accounts', (int)$role['accounts'])) ?>
                                </small>
                            </a>
                        <?php endforeach; ?>
                    </div>
                    <p class="hrp-role-total"><?= e(hrp_t('roles_total', count($roles))) ?></p>
                    <?php hrp_view_role_add($guard); ?>
                </aside>
                <?php hrp_view_role_panel($guard, $selected, $tree); ?>
            </div>
        <?php endif; ?>
    </section>
<?php
}

/** Khung bên phải: tên chức vụ, đổi tên, xóa, và bảng quyền có công tắc (truy cập) + ô tick (thao tác). */
function hrp_view_role_panel(string $guard, array $role, array $tree): void
{
    $roleId = (int)$role['id'];
    $isOwner = $role['code'] === HRP_OWNER_ROLE;
    $granted = array_flip(hrp_role_permission_codes($guard, $roleId));
?>
    <div class="hrp-panel">
        <div class="hrp-panel-head">
            <div>
                <h3><?= e(hrp_role_display($role['code'], $role['name'], (int)$role['is_system'])) ?></h3>
            </div>
            <?php if (!$isOwner): ?>
                <div class="hrp-panel-tools">
                    <details class="hrp-add hrp-rename">
                        <summary class="btn hrp-btn-secondary"><?= e(hrp_t('role_rename')) ?></summary>
                        <form method="post" class="hrp-inline-form" autocomplete="off">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="role_rename">
                            <input type="hidden" name="role_id" value="<?= $roleId ?>">
                            <?= hrp_return_fields('roles', $guard, $roleId) ?>
                            <label><?= e(hrp_t('role_name')) ?>
                                <input name="name" maxlength="120" required value="<?= e($role['name']) ?>">
                            </label>
                            <button class="btn hrp-btn-primary" type="submit"><?= e(hrp_t('perm_save_catalog')) ?></button>
                        </form>
                    </details>
                    <?php if ((int)$role['is_system'] === 0): ?>
                        <form method="post" class="hrp-danger" data-hrp-confirm="<?= e(hrp_t('role_delete_confirm', $role['name'])) ?>">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="role_delete">
                            <input type="hidden" name="role_id" value="<?= $roleId ?>">
                            <?= hrp_return_fields('roles', $guard) ?>
                            <button type="submit" <?= (int)$role['accounts'] > 0 ? 'disabled title="' . e(hrp_t('role_in_use')) . '"' : '' ?>>
                                <?= e(hrp_t('role_delete')) ?>
                            </button>
                        </form>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </div>

        <?php if ($isOwner): ?>
            <p class="hrp-note"><?= e(hrp_t('role_locked_note')) ?></p>
        <?php else: ?>
            <form method="post" class="hrp-perm-form" data-hrp-form>
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="role_permissions">
                <input type="hidden" name="role_id" value="<?= $roleId ?>">
                <?= hrp_return_fields('roles', $guard, $roleId) ?>

                <div class="hrp-perm-tools">
                    <input type="search" class="hrp-search" data-hrp-search
                        placeholder="<?= e(hrp_t('perm_search')) ?>" aria-label="<?= e(hrp_t('perm_search')) ?>">
                </div>

                <div class="hrp-table" role="table">
                    <?php hrp_view_permission_tree($tree, $granted); ?>
                </div>

                <div class="hrp-save-bar">
                    <span class="hrp-dirty" data-hrp-dirty hidden><?= e(hrp_t('perm_unsaved')) ?></span>
                    <div class="hrp-save-buttons">
                        <button class="btn hrp-btn-cancel" type="button" data-hrp-cancel disabled><?= e(hrp_t('perm_cancel')) ?></button>
                        <button class="btn hrp-btn-primary" type="submit"><?= e(hrp_t('perm_save')) ?></button>
                    </div>
                </div>
            </form>
        <?php endif; ?>
    </div>
    <?php
}

/** Bảng quyền: mỗi page một dòng có công tắc "Truy cập"; action lồng bên trong, mở bằng nút ở cột "Thao tác". */
function hrp_view_permission_tree(array $tree, array $granted): void
{
    if ($tree === []) {
        echo '<p class="muted">' . e(hrp_t('no_permissions')) . '</p>';
        return;
    }

    foreach ($tree as $page):
        $pageOn = isset($granted[$page['code']]);
        $actionOn = 0;
        foreach ($page['actions'] as $action) {
            if (isset($granted[$action['code']])) {
                $actionOn++;
            }
        }
        $hasActions = $page['actions'] !== [];
        $isOpen = $hasActions && $pageOn;
        $search = mb_strtolower(hrp_label($page) . ' ' . $page['code'] . ' ' . (string)$page['route_path'], 'UTF-8');
    ?>
        <div class="hrp-page <?= $pageOn ? '' : 'is-off' ?>" data-hrp-page data-search="<?= e($search) ?>">
            <div class="hrp-trow">
                <span class="hrp-trow-name"><?= e(hrp_label($page)) ?></span>
                <label class="hrp-switch" title="<?= e((string)$page['route_path']) ?>">
                    <input type="checkbox" name="perm[]" value="<?= e($page['code']) ?>" data-hrp-page-box
                        aria-label="<?= e(hrp_label($page)) ?>" <?= $pageOn ? 'checked' : '' ?>>
                    <span class="hrp-switch-ui" aria-hidden="true"></span>
                </label>
                <span class="hrp-trow-actions">
                    <?php if ($hasActions): ?>
                        <button type="button" class="hrp-expander" data-hrp-toggle aria-expanded="<?= $isOpen ? 'true' : 'false' ?>">
                            <span data-hrp-count data-total="<?= count($page['actions']) ?>"><?= $actionOn ?>/<?= count($page['actions']) ?></span>
                            <span class="hrp-chevron" aria-hidden="true"></span>
                        </button>
                    <?php endif; ?>
                </span>
            </div>
            <?php if ($hasActions): ?>
                <div class="hrp-actions" data-hrp-actions <?= $isOpen ? '' : 'hidden' ?>>
                    <?php foreach ($page['actions'] as $action): ?>
                        <label class="hrp-action-row">
                            <span class="hrp-corner" aria-hidden="true"></span>
                            <input type="checkbox" name="perm[]" value="<?= e($action['code']) ?>" data-hrp-action-box
                                <?= isset($granted[$action['code']]) ? 'checked' : '' ?>>
                            <span><?= e(hrp_label($action)) ?></span>
                        </label>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    <?php
    endforeach;
}

// ---------------------------------------------------------------------------
// Tab "Danh mục quyền"
// Mỗi chức năng (page) có quyền xem trang và danh sách quyền thao tác (action). Mặc định chỉ có quyền xem.
// Quyền thao tác do admin tự tạo bằng nút Cấu hình, mở hộp thoại để đặt tên, mã quyền và chọn phần tử cần kiểm soát.
// ---------------------------------------------------------------------------

/** Mã quyền thao tác mà backend đang kiểm tra, theo page cha: [mã page => [mã action => khóa văn bản của tên gợi ý]]. */
const HRP_BACKEND_ACTIONS = [
    'order.view' => [
        'order.status' => 'backend_order_status',
        'order.payment' => 'backend_order_payment',
        'order.dispatch' => 'backend_order_dispatch',
        'order.voucher_handover' => 'backend_order_voucher',
        'order.resend_email' => 'backend_order_email',
        'order.export' => 'backend_order_export',
    ],
    'category.manage' => [
        'category.edit' => 'backend_category_edit',
    ],
    'profile.manage' => [
        'profile.edit' => 'backend_profile_edit',
    ],
    'topping.manage' => [
        'topping.edit' => 'backend_topping_edit',
    ],
    'banner.manage' => [
        'banner.edit' => 'backend_banner_edit',
    ],
    'store.manage' => [
        'store.edit' => 'backend_store_edit',
    ],
    'payment_account.manage' => [
        'payment_account.edit' => 'backend_payment_account_edit',
    ],
    'member.settings' => [
        'member_settings.edit' => 'backend_member_settings_edit',
    ],
    'settings.manage' => [
        'settings.edit' => 'backend_settings_edit',
    ],
    'game.manage' => [
        'game.edit' => 'backend_game_edit',
    ],
    'voucher.manage' => [
        'voucher.edit' => 'backend_voucher_edit',
    ],
    'product.manage' => [
        'product.edit' => 'backend_product_edit',
    ],
    'combo.manage' => [
        'combo.duplicate' => 'backend_combo_duplicate',
        'combo.edit' => 'backend_combo_edit',
        'combo.delete' => 'backend_combo_delete',
    ],
    'member.view' => [
        'member.export' => 'backend_member_export',
        'member.manage' => 'backend_member_manage',
    ],
];

/**
 * Các route cụ thể có thể mở để chọn phần tử: mẫu không có dấu * giữ nguyên, mẫu có * (ví dụ admin/product*.php)
 * được mở rộng thành các tệp thật trong admin/ hoặc mobile-admin/ khớp mẫu (ví dụ admin/products.php, admin/product_edit.php).
 * Mẫu có dấu * ở thư mục (không phải tên tệp) không được mở rộng.
 *
 * @return string[]
 */
function hrp_picker_candidates(?string $routePath): array
{
    $candidates = [];
    foreach (hrp_route_patterns($routePath) as $pattern) {
        if (!str_contains($pattern, '*')) {
            $candidates[$pattern] = true;
            continue;
        }
        if (!hrp_pattern_valid($pattern) || !preg_match('#^(admin|mobile-admin)/[^/]*\.php$#D', $pattern, $m)) {
            continue;
        }
        $files = glob(__DIR__ . '/../' . $m[1] . '/*.php') ?: [];
        // Trang danh sách trước, trang thêm/sửa (*_edit.php) sau, để ô chọn trang điền sẵn trang chính.
        usort($files, function (string $a, string $b): int {
            $aEdit = str_ends_with(basename($a, '.php'), '_edit') ? 1 : 0;
            $bEdit = str_ends_with(basename($b, '.php'), '_edit') ? 1 : 0;
            return [$aEdit, basename($a)] <=> [$bEdit, basename($b)];
        });
        foreach ($files as $file) {
            $route = $m[1] . '/' . basename($file);
            if (preg_match(hrp_pattern_regex($pattern), $route)) {
                $candidates[$route] = true;
            }
        }
    }
    return array_slice(array_keys($candidates), 0, 20);
}

/**
 * Các trang thật có thể mở để chọn phần tử (công cụ tracking-picker): [route => địa chỉ kèm ?tracking_picker=1].
 * Lấy các mẫu route cụ thể (không có dấu *) nằm trong admin/ hoặc mobile-admin/, có tệp thật, và không phải
 * trang đăng nhập, đăng xuất hay điểm cuối dữ liệu (api_*, push_subscription). Trang chi tiết đơn cần mã đơn nên dùng đơn mới nhất.
 * Địa chỉ luôn dựng từ dữ liệu danh mục và kiểm tra tệp tồn tại, không nhận đường dẫn từ người dùng.
 */
function hrp_picker_targets(?string $routePath): array
{
    $targets = [];
    foreach (hrp_picker_candidates($routePath) as $pattern) {
        if (str_contains($pattern, '*') || !hrp_pattern_valid($pattern)) {
            continue;
        }
        if (!preg_match('#^(admin|mobile-admin)/[a-z0-9_.\-]+\.php$#D', $pattern)) {
            continue;
        }
        if (in_array($pattern, HRP_PUBLIC_ROUTES, true) || in_array($pattern, HRP_EXEMPT_ROUTES, true)) {
            continue;
        }
        $name = basename($pattern);
        if (str_starts_with($name, 'api_') || $name === 'push_subscription.php') {
            continue;
        }
        if (!is_file(__DIR__ . '/../' . $pattern)) {
            continue;
        }

        $query = ['tracking_picker' => '1'];
        if ($name === 'order.php') {
            $orderId = function_exists('latest_order_id') ? latest_order_id() : 0;
            if ($orderId > 0) {
                $query = ['id' => $orderId] + $query;
            }
        }
        $targets[$pattern] = base_url($pattern) . '?' . http_build_query($query);
    }
    return $targets;
}

/** Địa chỉ của trang đầu tiên có thể mở để chọn phần tử, hoặc chuỗi rỗng nếu không có. */
function hrp_picker_url(?string $routePath): string
{
    $targets = hrp_picker_targets($routePath);
    return $targets === [] ? '' : (string)reset($targets);
}

function hrp_view_catalog(string $guard, int $pageId = 0): void
{
    $tree = hrp_permission_tree($guard);
    $actionTotal = 0;
    $existing = [];
    $selected = null;
    foreach ($tree as $page) {
        $actionTotal += count($page['actions']);
        $existing[$page['code']] = true;
        if ((int)$page['id'] === $pageId) {
            $selected = $page;
        }
        foreach ($page['actions'] as $action) {
            $existing[$action['code']] = true;
        }
    }
    if ($selected === null && $tree !== []) {
        $selected = $tree[0];
    }
    ?>
    <section class="hrp-section" data-hrp-catalog>
        <header class="hrp-head">
            <div>
                <h2><?= e(hrp_t('catalog_title')) ?></h2>
            </div>
        </header>

        <?php hrp_view_tabs('catalog'); ?>

        <div class="hrp-toolbar">
            <?php hrp_view_guard_switch('catalog', $guard); ?>
            <span class="muted"><?= e(hrp_t('perm_stats', count($tree), count($tree) + $actionTotal)) ?></span>
        </div>

        <div class="hrp-layout">
            <aside class="hrp-role-list" aria-label="<?= e(hrp_t('catalog_list')) ?>">
                <h3><?= e(hrp_t('catalog_list')) ?></h3>
                <div class="hrp-role-search">
                    <input type="search" class="hrp-search" data-hrp-search
                        placeholder="<?= e(hrp_t('perm_search_catalog')) ?>" aria-label="<?= e(hrp_t('perm_search_catalog')) ?>">
                </div>
                <div class="hrp-role-items">
                    <?php foreach ($tree as $page): ?>
                        <?php
                        $isCurrent = $selected !== null && (int)$page['id'] === (int)$selected['id'];
                        $search = hrp_label($page) . ' ' . $page['code'] . ' ' . (string)$page['route_path'];
                        foreach ($page['actions'] as $action) {
                            $search .= ' ' . hrp_label($action) . ' ' . $action['code'];
                        }
                        $search = mb_strtolower($search, 'UTF-8');
                        ?>
                        <a href="<?= e(hrp_url(['tab' => 'catalog', 'guard' => $guard === 'admin' ? '' : $guard, 'role' => (int)$page['id']])) ?>"
                           class="hrp-role-item <?= $isCurrent ? 'is-active' : '' ?>" data-hrp-page data-search="<?= e($search) ?>"
                           <?= $isCurrent ? 'aria-current="true"' : '' ?>>
                            <strong><?= e(hrp_label($page)) ?></strong>
                            <small><?= e(hrp_t('perm_action_count', count($page['actions']))) ?></small>
                        </a>
                    <?php endforeach; ?>
                </div>
                <p class="hrp-role-total"><?= e(hrp_t('catalog_total', count($tree))) ?></p>
                <div class="hrp-role-add">
                    <button type="button" class="btn hrp-btn-secondary" data-hrp-open="hrp-dlg-new-page">+ <?= e(hrp_t('catalog_add_function')) ?></button>
                </div>
            </aside>

            <div class="hrp-panel">
                <?php if ($selected === null): ?>
                    <p class="muted hrp-empty"><?= e(hrp_t('no_permissions')) ?></p>
                <?php else: ?>
                    <div class="hrp-panel-head">
                        <div>
                            <h3><?= e(hrp_label($selected)) ?></h3>
                            <small class="muted hrp-route"><?= e($selected['code']) ?> · <?= $selected['route_path'] !== null ? e(implode(', ', hrp_route_patterns($selected['route_path']))) : e(hrp_t('perm_no_route')) ?></small>
                        </div>
                        <div class="hrp-panel-tools">
                            <button type="button" class="btn hrp-btn-secondary" data-hrp-open="hrp-dlg-<?= (int)$selected['id'] ?>"><?= e(hrp_t('catalog_edit_function')) ?></button>
                        </div>
                    </div>

                    <div class="hrp-rows">
                        <div class="hrp-row hrp-row-view">
                            <span class="hrp-radio" aria-hidden="true"></span>
                            <span class="hrp-row-main">
                                <strong><?= e(hrp_t('perm_view_row')) ?></strong>
                                <small><?= e($selected['code']) ?></small>
                            </span>
                        </div>

                        <?php foreach ($selected['actions'] as $action): ?>
                            <div class="hrp-row hrp-row-action">
                                <span class="hrp-branch" aria-hidden="true">&#8627;</span>
                                <span class="hrp-row-main">
                                    <strong><?= e(hrp_label($action)) ?></strong>
                                    <small><?= e($action['code']) ?></small>
                                    <?php if ($action['selectors'] === []): ?>
                                        <small class="hrp-status is-empty">&#9675; <?= e(hrp_t('perm_none_selected')) ?></small>
                                    <?php else: ?>
                                        <small class="hrp-status is-set">&#9679; <?= e(hrp_t('perm_selector_count', count($action['selectors']))) ?></small>
                                    <?php endif; ?>
                                </span>
                                <button type="button" class="btn hrp-config" data-hrp-open="hrp-dlg-<?= (int)$action['id'] ?>">
                                    &#9881; <?= e(hrp_t('perm_configure')) ?>
                                </button>
                            </div>
                        <?php endforeach; ?>
                    </div>

                    <div class="hrp-panel-foot">
                        <button type="button" class="btn hrp-btn-secondary hrp-add-action" data-hrp-open="hrp-dlg-new-<?= (int)$selected['id'] ?>">
                            + <?= e(hrp_t('perm_add_action')) ?>
                        </button>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <?php
        // Các hộp thoại: một cho thêm chức năng; với chức năng đang chọn: một để sửa, một để thêm thao tác, mỗi thao tác một để cấu hình.
        hrp_dialog_page($guard, null);
        if ($selected !== null) {
            hrp_dialog_page($guard, $selected);
            hrp_dialog_action($guard, $selected, null, $existing);
            foreach ($selected['actions'] as $action) {
                hrp_dialog_action($guard, $selected, $action, $existing);
            }
        }
        ?>
    </section>
<?php
}

/** Hộp thoại thêm hoặc sửa một quyền xem (page). $page null là thêm mới. */
function hrp_dialog_page(string $guard, ?array $page): void
{
    $isNew = $page === null;
    $dialogId = $isNew ? 'hrp-dlg-new-page' : 'hrp-dlg-' . (int)$page['id'];
    $routes = $isNew ? '' : implode("\n", hrp_route_patterns($page['route_path']));
?>
    <dialog class="hrp-dialog" id="<?= e($dialogId) ?>" aria-labelledby="<?= e($dialogId) ?>-title">
        <form method="post" class="hrp-dialog-form" autocomplete="off">
            <?= csrf_field() ?>
            <input type="hidden" name="id" value="<?= $isNew ? 0 : (int)$page['id'] ?>">
            <input type="hidden" name="type" value="page">
            <input type="hidden" name="parent_code" value="">
            <?= hrp_return_fields('catalog', $guard, $isNew ? 0 : (int)$page['id']) ?>

            <div class="hrp-dialog-head">
                <h3 id="<?= e($dialogId) ?>-title"><?= e(hrp_t($isNew ? 'perm_new_page_title' : 'perm_edit_page_title')) ?></h3>
                <button type="button" class="hrp-x" data-hrp-close aria-label="<?= e(hrp_t('perm_close')) ?>">&times;</button>
            </div>

            <div class="hrp-dialog-body">
                <label><?= e(hrp_t('perm_name_vi')) ?> *
                    <input name="name_vi" maxlength="160" required value="<?= e($page['name_vi'] ?? '') ?>">
                </label>
                <?php if (!$isNew): ?>
                    <label><?= e(hrp_t('perm_code')) ?>
                        <input name="code" value="<?= e($page['code'] ?? '') ?>" readonly>
                    </label>
                <?php endif; ?>
                <label><?= e(hrp_t('perm_route')) ?>
                    <textarea name="route_path" rows="3" placeholder="admin/orders.php&#10;admin/order*.php"><?= e($routes) ?></textarea>
                    <small><?= e(hrp_t('perm_route_help')) ?></small>
                </label>
                <details class="hrp-adv">
                    <summary><?= e(hrp_t('perm_advanced')) ?></summary>
                    <label><?= e(hrp_t('perm_name_en')) ?>
                        <input name="name_en" maxlength="160" value="<?= e($page['name_en'] ?? '') ?>">
                    </label>
                    <label><?= e(hrp_t('perm_name_zh')) ?>
                        <input name="name_zh" maxlength="160" value="<?= e($page['name_zh'] ?? '') ?>">
                    </label>
                    <label><?= e(hrp_t('perm_sort')) ?>
                        <input name="sort_order" type="number" min="0" max="100000" value="<?= (int)($page['sort_order'] ?? 0) ?>">
                    </label>
                </details>
            </div>

            <div class="hrp-dialog-foot">
                <button class="btn hrp-btn-primary" type="submit" name="action" value="catalog_save"><?= e(hrp_t('perm_save_config')) ?></button>
                <button class="btn hrp-btn-cancel" type="button" data-hrp-close><?= e(hrp_t('perm_cancel')) ?></button>
                <?php if (!$isNew): ?>
                    <button class="hrp-danger-btn" type="submit" name="action" value="catalog_delete" formnovalidate
                        data-hrp-confirm-click="<?= e(hrp_t('perm_delete_confirm', hrp_label($page))) ?>"><?= e(hrp_t('perm_delete')) ?></button>
                <?php endif; ?>
            </div>
        </form>
    </dialog>
<?php
}

/**
 * Hộp thoại "Cấu hình quyền thao tác". $action null là thêm quyền thao tác mới cho $page.
 * $existing là các mã quyền đã có (để chỉ gợi ý mã backend chưa được khai báo).
 */
function hrp_dialog_action(string $guard, array $page, ?array $action, array $existing): void
{
    $isNew = $action === null;
    $dialogId = $isNew ? 'hrp-dlg-new-' . (int)$page['id'] : 'hrp-dlg-' . (int)$action['id'];
    $targets = hrp_picker_targets($page['route_path']);
    if ($targets === [] && !$isNew) {
        $targets = hrp_picker_targets($action['route_path']);
    }
    // Gợi ý đường dẫn (kèm ?id=... cho trang chi tiết đơn) và các mẫu route mà đường dẫn nhập vào phải thuộc về.
    $pickerSuggestions = [];
    foreach ($targets as $route => $url) {
        $query = [];
        parse_str((string)parse_url($url, PHP_URL_QUERY), $query);
        unset($query['tracking_picker']);
        $pickerSuggestions[] = $route . ($query ? '?' . http_build_query($query) : '');
    }
    $pickerPatterns = array_values(array_unique(array_merge(
        hrp_route_patterns($page['route_path']),
        $isNew ? [] : hrp_route_patterns($action['route_path'])
    )));
    $selectors = $isNew ? '' : implode("\n", $action['selectors']);
    $routes = $isNew ? '' : implode("\n", hrp_route_patterns($action['route_path']));
    $suggestions = [];
    foreach (HRP_BACKEND_ACTIONS[$page['code']] ?? [] as $code => $nameKey) {
        if (!isset($existing[$code])) {
            $suggestions[$code] = hrp_t($nameKey);
        }
    }
?>
    <dialog class="hrp-dialog" id="<?= e($dialogId) ?>" aria-labelledby="<?= e($dialogId) ?>-title">
        <form method="post" class="hrp-dialog-form" autocomplete="off">
            <?= csrf_field() ?>
            <input type="hidden" name="id" value="<?= $isNew ? 0 : (int)$action['id'] ?>">
            <input type="hidden" name="type" value="action">
            <input type="hidden" name="parent_code" value="<?= e($page['code']) ?>">
            <?= hrp_return_fields('catalog', $guard, (int)$page['id']) ?>

            <div class="hrp-dialog-head">
                <h3 id="<?= e($dialogId) ?>-title"><?= e(hrp_t($isNew ? 'perm_new_action_title' : 'perm_config_title')) ?></h3>
                <button type="button" class="hrp-x" data-hrp-close aria-label="<?= e(hrp_t('perm_close')) ?>">&times;</button>
            </div>

            <div class="hrp-dialog-body">
                <label><?= e(hrp_t('perm_belongs')) ?>
                    <input value="<?= e(hrp_label($page)) ?>" readonly tabindex="-1">
                </label>
                <label><?= e(hrp_t('perm_action_name')) ?> *
                    <input name="name_vi" maxlength="160" required data-hrp-name value="<?= e($action['name_vi'] ?? '') ?>">
                </label>
                <?php if ($isNew): ?>
                    <label><?= e(hrp_t('perm_backend_link')) ?>
                        <select name="code" data-hrp-code>
                            <option value=""><?= e(hrp_t('perm_backend_none')) ?></option>
                            <?php foreach ($suggestions as $code => $label): ?>
                                <option value="<?= e($code) ?>" data-hrp-fill-name="<?= e($label) ?>"><?= e($label) ?> (<?= e($code) ?>)</option>
                            <?php endforeach; ?>
                        </select>
                        <small><?= e(hrp_t('perm_backend_link_help')) ?></small>
                    </label>
                <?php else: ?>
                    <label><?= e(hrp_t('perm_action_code')) ?>
                        <input name="code" data-hrp-code value="<?= e($action['code'] ?? '') ?>" readonly>
                    </label>
                <?php endif; ?>

                <div class="hrp-field">
                    <span class="hrp-field-label"><?= e(hrp_t('perm_elements')) ?></span>
                    <div class="hrp-elements" data-hrp-selectors data-picker-base="<?= e(base_url('')) ?>"
                        data-picker-patterns="<?= e(json_encode($pickerPatterns, JSON_UNESCAPED_UNICODE)) ?>"
                        data-msg-route="<?= e(hrp_t('perm_pick_route_invalid', implode(', ', $pickerPatterns))) ?>"
                        data-msg-invalid="<?= e(hrp_t('perm_selector_invalid')) ?>"
                        data-msg-dup="<?= e(hrp_t('perm_selector_dup')) ?>"
                        data-msg-added="<?= e(hrp_t('perm_selector_added')) ?>"
                        data-msg-hint="<?= e(hrp_t('perm_pick_hint')) ?>"
                        data-msg-remove="<?= e(hrp_t('perm_selector_remove')) ?>">
                        <textarea name="selectors" hidden data-hrp-selector-value><?= e($selectors) ?></textarea>
                        <ul class="hrp-el-list" data-hrp-el-list></ul>
                        <div class="hrp-el-empty" data-hrp-el-empty>
                            <span aria-hidden="true">&#8982;</span>
                            <span><?= e(hrp_t('perm_none_selected')) ?></span>
                        </div>
                        <label class="hrp-pick-route"><?= e(hrp_t('perm_pick_route')) ?>
                            <input type="text" maxlength="200" autocomplete="off" spellcheck="false"
                                data-hrp-picker-path list="<?= e($dialogId) ?>-routes"
                                value="<?= e((string)($pickerSuggestions[0] ?? '')) ?>"
                                placeholder="<?= e(hrp_t('perm_pick_route_placeholder')) ?>">
                            <datalist id="<?= e($dialogId) ?>-routes">
                                <?php foreach ($pickerSuggestions as $suggestion): ?>
                                    <option value="<?= e($suggestion) ?>"></option>
                                <?php endforeach; ?>
                            </datalist>
                        </label>
                        <button type="button" class="hrp-pick" data-hrp-pick>
                            &#8982; <?= e(hrp_t('perm_pick_web')) ?>
                        </button>
                        <button type="button" class="hrp-link" data-hrp-manual-toggle>+ <?= e(hrp_t('perm_add_manual')) ?></button>
                        <div class="hrp-manual" data-hrp-manual hidden>
                            <input type="text" maxlength="255" data-hrp-manual-input placeholder="<?= e(hrp_t('perm_manual_placeholder')) ?>">
                            <button type="button" class="btn" data-hrp-manual-add><?= e(hrp_t('perm_selector_add')) ?></button>
                        </div>
                        <small class="hrp-msg" role="status" data-hrp-msg></small>
                    </div>
                    <small class="hrp-help"><?= e(hrp_t('perm_elements_help')) ?></small>
                </div>

                <details class="hrp-adv">
                    <summary><?= e(hrp_t('perm_advanced')) ?></summary>
                    <label><?= e(hrp_t('perm_action_route')) ?>
                        <textarea name="route_path" rows="2" placeholder="admin/payment_export.php"><?= e($routes) ?></textarea>
                        <small><?= e(hrp_t('perm_action_route_help')) ?></small>
                    </label>
                    <label><?= e(hrp_t('perm_name_en')) ?>
                        <input name="name_en" maxlength="160" value="<?= e($action['name_en'] ?? '') ?>">
                    </label>
                    <label><?= e(hrp_t('perm_name_zh')) ?>
                        <input name="name_zh" maxlength="160" value="<?= e($action['name_zh'] ?? '') ?>">
                    </label>
                    <label><?= e(hrp_t('perm_sort')) ?>
                        <input name="sort_order" type="number" min="0" max="100000" value="<?= (int)($action['sort_order'] ?? 0) ?>">
                    </label>
                </details>
            </div>

            <div class="hrp-dialog-foot">
                <button class="btn hrp-btn-primary" type="submit" name="action" value="catalog_save"><?= e(hrp_t('perm_save_config')) ?></button>
                <button class="btn hrp-btn-cancel" type="button" data-hrp-close><?= e(hrp_t('perm_cancel')) ?></button>
                <?php if (!$isNew): ?>
                    <button class="hrp-danger-btn" type="submit" name="action" value="catalog_delete" formnovalidate
                        data-hrp-confirm-click="<?= e(hrp_t('perm_delete_confirm', hrp_label($action))) ?>"><?= e(hrp_t('perm_delete')) ?></button>
                <?php endif; ?>
            </div>
        </form>
    </dialog>
<?php
}

// ---------------------------------------------------------------------------
// Tab "Tài khoản": quyền riêng của từng tài khoản
// ---------------------------------------------------------------------------

/** Mã các quyền mà chức vụ của tài khoản đang cấp (để hiển thị gợi ý bên cạnh ô chọn quyền riêng). */
function hrp_account_role_grants(int $accountId): array
{
    $st = db()->prepare(
        "SELECT p.code
         FROM account_roles ar
         JOIN role_permissions rp ON rp.guard = ar.guard AND rp.role_id = ar.role_id
         JOIN permissions p ON p.guard = rp.guard AND p.id = rp.permission_id
         WHERE ar.guard = 'admin' AND ar.account_id = ?"
    );
    $st->execute([$accountId]);
    return array_flip($st->fetchAll(PDO::FETCH_COLUMN));
}

/** Khối "Quyền riêng" trong form sửa tài khoản: mỗi quyền chọn Theo chức vụ / Cấp thêm / Thu hồi. */
function hrp_view_account_overrides(array $account, string $tab = ''): void
{
    if (!haa_rbac_ready()) {
        return;
    }
    $accountId = (int)$account['id'];
    $roleCode = hrp_account_role_code('admin', $accountId);
?>
    <details class="hrp-override">
        <summary><?= e(hrp_t('override_title')) ?></summary>
        <?php if ($roleCode === HRP_OWNER_ROLE): ?>
            <p class="hrp-note"><?= e(hrp_t('override_owner')) ?></p>
        <?php else:
            $tree = hrp_permission_tree('admin');
            $fromRole = hrp_account_role_grants($accountId);
            $overrides = hrp_account_overrides('admin', $accountId);
        ?>
            <form method="post" class="hrp-override-form">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="account_overrides">
                <input type="hidden" name="id" value="<?= $accountId ?>">
                <?= hrp_return_fields($tab, 'admin') ?>
                <p class="muted"><?= e(hrp_t('override_help')) ?></p>
                <?php foreach ($tree as $page):
                    $rows = array_merge([$page], $page['actions']);
                    foreach ($rows as $index => $permission):
                        $code = $permission['code'];
                        $current = !isset($overrides[$code]) ? 'inherit' : ($overrides[$code] === 1 ? 'allow' : 'deny');
                ?>
                        <label class="hrp-override-row <?= $index > 0 ? 'is-action' : '' ?>">
                            <span>
                                <?= e(hrp_label($permission)) ?>
                                <small class="<?= isset($fromRole[$code]) ? 'is-yes' : 'is-no' ?>">
                                    <?= e(hrp_t(isset($fromRole[$code]) ? 'override_role_has' : 'override_role_not')) ?>
                                </small>
                            </span>
                            <select name="ov[<?= e($code) ?>]">
                                <?php foreach (['inherit', 'allow', 'deny'] as $choice): ?>
                                    <option value="<?= $choice ?>" <?= $current === $choice ? 'selected' : '' ?>><?= e(hrp_t('override_' . $choice)) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                <?php endforeach;
                endforeach; ?>
                <button class="btn primary" type="submit"><?= e(hrp_t('override_save')) ?></button>
            </form>
        <?php endif; ?>
    </details>
<?php
}

// ---------------------------------------------------------------------------
// Điều phối thao tác POST của trang tài khoản
// ---------------------------------------------------------------------------

/** Guard trong biểu mẫu: chỉ nhận guard đã biết, mặc định admin. */
function hrp_post_guard(array $post): string
{
    $guard = $post['r_guard'] ?? 'admin';
    return is_string($guard) && hrp_guard_known($guard) ? $guard : 'admin';
}

/**
 * Xử lý một thao tác phân quyền. Trả về [khóa thông báo, tham số thêm cho địa chỉ chuyển hướng].
 * Mọi kiểm tra quyền và dữ liệu nằm trong lib/permission_manage.php, hàm này chỉ chuyển dữ liệu biểu mẫu sang các hàm đó.
 * Ném HrpError nếu thất bại.
 */
function hrp_handle_post(string $action, array $post, int $actorId): array
{
    $guard = hrp_post_guard($post);
    $roleId = (int)($post['role_id'] ?? 0);

    switch ($action) {
        case 'role_create':
            $newId = hrp_role_create($guard, $actorId, $post['name'] ?? '');
            return ['role_created', ['role' => $newId]];

        case 'role_rename':
            hrp_role_rename($guard, $actorId, $roleId, $post['name'] ?? '');
            return ['role_saved', ['role' => $roleId]];

        case 'role_delete':
            hrp_role_delete($guard, $actorId, $roleId);
            return ['role_deleted', []];

        case 'role_permissions':
            $codes = isset($post['perm']) && is_array($post['perm']) ? array_values($post['perm']) : [];
            hrp_role_set_permissions($guard, $actorId, $roleId, $codes);
            return ['perms_saved', ['role' => $roleId]];

        case 'catalog_save':
            hrp_permission_save($guard, $actorId, $post);
            return ['catalog_saved', []];

        case 'catalog_delete':
            hrp_permission_delete($guard, $actorId, (int)($post['id'] ?? 0));
            return ['catalog_deleted', []];

        case 'ui_mode_save':
            hrp_ui_mode_save($actorId, $post['mode'] ?? null);
            return ['ui_mode_saved', []];

        case 'account_overrides':
            $choices = isset($post['ov']) && is_array($post['ov']) ? $post['ov'] : [];
            hrp_account_set_overrides($actorId, (int)($post['id'] ?? 0), $choices);
            return ['overrides_saved', []];
    }

    throw new HrpError('invalid');
}

/** Địa chỉ chuyển hướng sau khi lưu: quay lại đúng tab, guard và chức vụ đang xem. */
function hrp_return_url(array $post, array $extra = []): string
{
    $tab = $post['r_tab'] ?? '';
    $tab = is_string($tab) && in_array($tab, ['roles', 'catalog'], true) ? $tab : '';

    $query = ['tab' => $tab];
    if ($tab !== '') {
        $query['guard'] = hrp_post_guard($post) === 'admin' ? '' : hrp_post_guard($post);
        $query['role'] = (int)($post['r_role'] ?? 0);
    }
    return hrp_url(array_merge($query, $extra));
}

/** Tùy chọn chức vụ cho ô chọn trong form tài khoản: [mã => tên hiển thị]. Chức vụ hệ thống dùng tên đa ngôn ngữ có sẵn. */
function hrp_account_role_options(): array
{
    if (!haa_rbac_ready()) {
        return [
            'owner' => haa_t('owner'),
            'admin' => haa_t('admin'),
            'operator' => haa_t('operator'),
        ];
    }

    $options = [];
    foreach (hrp_roles('admin') as $role) {
        $options[$role['code']] = hrp_role_display($role['code'], $role['name'], (int)$role['is_system']);
    }
    return $options;
}

/** Tên chức vụ để hiển thị: chức vụ hệ thống lấy theo ngôn ngữ, chức vụ tự tạo lấy tên đã nhập. */
function hrp_role_display(string $code, string $name, int $isSystem): string
{
    if ($isSystem === 1 && in_array($code, ['owner', 'admin', 'operator'], true)) {
        return haa_t($code);
    }
    return $name;
}
