<?php
require __DIR__ . '/../lib/bootstrap.php';
require __DIR__ . '/../lib/layout.php';
require_owner();
require_once __DIR__ . '/../lib/permission_i18n.php';
require_once __DIR__ . '/../lib/permission_manage.php';
require_once __DIR__ . '/../lib/permission_views.php';
header('Cache-Control: private, no-store, max-age=0');
header('X-Robots-Tag: noindex, nofollow');
$error = '';
$message = (string)($_SESSION['admin_account_flash'] ?? '');
unset($_SESSION['admin_account_flash']);

// Tải danh mục quyền về dạng file JSON (chỉ người có quyền quản lý chức vụ và quyền).
if ($_SERVER['REQUEST_METHOD'] === 'GET' && ($_GET['export'] ?? '') === '1' && haa_rbac_ready() && (($_GET['tab'] ?? '') === 'catalog')) {
    $exportGuard = (is_string($_GET['guard'] ?? null) && hrp_guard_known($_GET['guard'])) ? $_GET['guard'] : 'admin';
    try {
        hrp_require_manager($exportGuard, (int)(haa_current()['id'] ?? 0), 'role.manage');
    } catch (HrpError $e) {
        http_response_code(403);
        exit(e(hrp_error_text($e->getMessage())));
    }
    header('Content-Type: application/json; charset=utf-8');
    header('Content-Disposition: attachment; filename="permission-catalog-' . $exportGuard . '-' . date('Ymd-His') . '.json"');
    echo json_encode(hrp_catalog_export($exportGuard), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    exit;
}

// Phân quyền theo chức vụ: tab đang xem (roles, catalog hoặc mặc định là danh sách tài khoản).
$rbac = haa_rbac_ready();
$tab = ($rbac && is_string($_GET['tab'] ?? null) && in_array($_GET['tab'], ['roles', 'catalog'], true)) ? $_GET['tab'] : 'accounts';
$guard = (is_string($_GET['guard'] ?? null) && hrp_guard_known($_GET['guard'])) ? $_GET['guard'] : 'admin';
$roleId = (int)($_GET['role'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    try {
        $action = is_string($_POST['action'] ?? null) ? $_POST['action'] : '';
        $extra = [];
        if (in_array($action, ['create', 'update', 'delete'], true)) {
            haa_change($action, $_POST);
            if (!admin_logged_in()) redirect(base_url('admin/login.php'));
            $flash = 'saved';
        } else {
            if (!$rbac) throw new HrpError('forbidden');
            [$flash, $extra] = hrp_handle_post($action, $_POST, (int)(haa_current()['id'] ?? 0));
        }
        $_SESSION['admin_account_flash'] = $flash;
        header('Location: ' . hrp_return_url($_POST, $extra), true, 303);
        exit;
    } catch (HaaAccountError $e) {
        $error = haa_t($e->getMessage());
        http_response_code($e->getMessage() === 'forbidden' ? 403 : 409);
    } catch (HrpError $e) {
        $error = hrp_error_text($e->getMessage());
        if (hrp_import_detail() !== '') $error .= ' (' . hrp_import_detail() . ')';
        http_response_code($e->getMessage() === 'forbidden' ? 403 : 409);
    }
}

// Tên chức vụ lấy từ account_roles khi đã có bảng phân quyền, nếu chưa thì dùng cột role cũ.
if ($rbac) {
    $rows = haa_query('SELECT a.id,a.username,a.display_name,a.role,a.auth_version,a.created_at,COALESCE(r.code,a.role) AS role_code,COALESCE(r.name,a.role) AS role_name,COALESCE(r.is_system,1) AS role_system FROM admins a LEFT JOIN account_roles ar ON ar.guard="admin" AND ar.account_id=a.id LEFT JOIN roles r ON r.guard=ar.guard AND r.id=ar.role_id ORDER BY (COALESCE(r.code,a.role)="owner") DESC,a.id')->fetchAll();
} else {
    $rows = haa_query('SELECT id,username,display_name,role,auth_version,created_at,role AS role_code,role AS role_name,1 AS role_system FROM admins ORDER BY role="owner" DESC,id')->fetchAll();
}
$roleOptions = hrp_account_role_options();
$roleName = fn(array $r): string => hrp_role_display((string)$r['role_code'], (string)$r['role_name'], (int)$r['role_system']);
$me = haa_current();
$audit = haa_query('SELECT actor_id,target_id,action,created_at FROM admin_account_audit ORDER BY id DESC LIMIT 8')->fetchAll();
function haa_account_form(?array $row = null): void
{
    $new = $row === null;
    $id = (int)($row['id'] ?? 0);
?><form method="post" class="admin-account-form" autocomplete="off"><?= csrf_field() ?><input type="hidden" name="action" value="<?= $new ? 'create' : 'update' ?>"><?php if (!$new): ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="revision" value="<?= (int)$row['auth_version'] ?>"><?php endif; ?>
        <label><?= e(haa_t('name')) ?><input name="display_name" maxlength="120" value="<?= e($row['display_name'] ?? '') ?>"></label><label><?= e(haa_t('username')) ?><input name="username" minlength="3" maxlength="80" required autocomplete="off" pattern="[A-Za-z0-9][A-Za-z0-9_.@\-]{2,79}" value="<?= e($row['username'] ?? '') ?>"><small><?= e(haa_t('username_help')) ?></small></label>
        <label><?= e(haa_t('role')) ?><select name="role"><?php foreach (hrp_account_role_options() as $role => $roleLabel): ?><option value="<?= e($role) ?>" <?= ($row['role_code'] ?? 'admin') === $role ? ' selected' : '' ?>><?= e($roleLabel) ?></option><?php endforeach; ?></select></label>
        <label><?= e(haa_t('password')) ?><input name="password" type="password" minlength="8" autocomplete="new-password" <?= $new ? ' required' : '' ?>><small><?= e($new ? haa_t('password_help') : haa_t('leave_blank')) ?></small></label><label><?= e(haa_t('confirm')) ?><input name="password_confirm" type="password" autocomplete="new-password" <?= $new ? ' required' : '' ?>></label>
        <div class="full"><button class="btn primary" type="submit"><?= e(haa_t($new ? 'create' : 'save')) ?></button></div>
    </form><?php
        }
        admin_header(haa_t('accounts'));
            ?>
<link rel="stylesheet" href="<?= e(base_url('assets/css/admin-permissions.css?v=23')) ?>">
<?php if ($rbac && $tab === 'accounts') hrp_view_tabs($tab); ?>
<?php if ($error): ?><div class="alert danger" role="alert"><?= e($error) ?></div><?php endif; ?><?php if ($message): ?><div class="alert" role="status"><?= e(preg_match('/^(\w+):(\d+):(\d+)$/', $message, $mm) ? hrp_t($mm[1], (int)$mm[2], (int)$mm[3]) : hrp_t($message)) ?></div><?php endif; ?>
<?php if ($tab === 'roles'): hrp_view_roles($guard, $roleId);
elseif ($tab === 'catalog'): hrp_view_catalog($guard, $roleId);
else: ?>
    <p class="admin-account-intro"><?= e(haa_t('intro')) ?></p>
    <div class="admin-account-stats">
        <div class="admin-account-stat"><span><?= e(haa_t('total')) ?></span><strong><?= count($rows) ?></strong></div><?php foreach ($roleOptions as $roleCode => $roleLabel): ?><div class="admin-account-stat"><span><?= e($roleLabel) ?></span><strong><?= count(array_filter($rows, fn($r) => $r['role_code'] === $roleCode)) ?></strong></div><?php endforeach; ?>
    </div>
    <div class="admin-account-tools"><input type="search" class="admin-account-search" aria-label="<?= e(haa_t('search')) ?>" placeholder="<?= e(haa_t('search')) ?>" data-admin-account-search>
        <details>
            <summary class="btn primary">+ <?= e(haa_t('create')) ?></summary>
            <div class="card"><?php haa_account_form(); ?></div>
        </details>
    </div>
    <div class="admin-account-list"><?php foreach ($rows as $row): $name = trim($row['display_name']) ?: $row['username'];
                                        preg_match('/^./u', $name, $initial); ?><article class="admin-account-card" data-admin-account-card data-search="<?= e($name . ' ' . $row['username'] . ' ' . $roleName($row)) ?>">
                <div class="admin-account-card-head"><span class="admin-avatar"><?= e($initial[0] ?? 'H') ?></span>
                    <div class="admin-account-card-meta"><strong><?= e($name) ?><?php if ((int)$row['id'] === $me['id']): ?><span class="admin-account-self"><?= e(haa_t('self')) ?></span><?php endif; ?></strong><span class="admin-account-role"><?= e($roleName($row)) ?></span><small><?= e($row['username']) ?></small><small><?= e(haa_t('created') . ' · ' . $row['created_at']) ?></small></div>
                </div>
                <details>
                    <summary><?= e(haa_t('edit')) ?></summary><?php haa_account_form($row); ?><form method="post" class="admin-account-delete" data-admin-delete="<?= e(haa_t('delete_question') . ' ' . $row['username']) ?>"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$row['id'] ?>"><input type="hidden" name="revision" value="<?= (int)$row['auth_version'] ?>"><button type="submit"><?= e(haa_t('delete')) ?></button></form><?php hrp_view_account_overrides($row); ?>
                </details>
            </article><?php endforeach; ?></div>
    <p class="admin-account-guard"><?= e(haa_t('owner_guard')) ?></p>
    <?php if ($audit): ?><section class="admin-account-audit">
            <h2><?= e(haa_t('audit')) ?></h2>
            <ul><?php foreach ($audit as $event): ?><li><?= e($event['created_at'] . ' · #' . $event['actor_id'] . ' → #' . $event['target_id'] . ' · ' . haa_t(['create' => 'create', 'update' => 'edit', 'delete' => 'delete'][$event['action']] ?? 'action')) ?></li><?php endforeach; ?></ul>
        </section><?php endif; ?>
<?php endif; ?>
<?php if ($rbac): ?><script src="<?= e(base_url('assets/js/admin-permissions.js?v=8')) ?>" defer></script><?php endif; ?>
<?php admin_footer(); ?>