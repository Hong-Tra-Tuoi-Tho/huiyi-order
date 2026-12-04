<?php
require_once __DIR__.'/admin_accounts.php';
require_once __DIR__.'/partner.php';
function admin_logged_in(): bool { return haa_current()!==null; }
function admin_is_operator(): bool {return (haa_current()['role']??'')==='operator';}
function haa_order_route_allowed(string $path): bool {
 if(!preg_match('~(?:^|/)(admin|mobile-admin)/([^/]+)$~',$path,$m))return true;
 return in_array($m[2],['index.php','order.php','api_new_orders.php','push_subscription.php','login.php','logout.php'],true);
}
/**
 * Quyền thao tác "bao trùm" do admin tự tạo trong danh mục: có quyền bao trùm (đã khai báo và được cấp) thì có luôn các
 * quyền thao tác chi tiết mà máy chủ kiểm tra. Ví dụ order.edit (Thao tác chỉnh sửa đơn hàng) bao gồm mọi thao tác ghi trên đơn.
 */
const HAA_IMPLIED_PERMISSIONS=[
 'order.edit'=>['order.status','order.payment','order.dispatch','order.voucher_handover','order.resend_email'],
];
/** Tài khoản có một quyền bao trùm (HAA_IMPLIED_PERMISSIONS) làm cho quyền chi tiết này được phép không. */
function haa_implied_granted(int $accountId,string $permission): bool {
 foreach(HAA_IMPLIED_PERMISSIONS as $umbrella=>$implied){
  if(in_array($permission,$implied,true)&&hrp_permission_defined('admin',$umbrella)&&hrp_can('admin',$accountId,$umbrella))return true;
 }
 return false;
}
/**
 * Tài khoản admin hiện tại có quyền này không.
 * Chuỗi quyền: tài khoản -> chức vụ (account_roles) -> quyền của chức vụ (role_permissions), cộng quyền riêng (account_permissions).
 * Quyền thao tác (ví dụ order.export, order.status) mặc định chưa có trong danh mục, admin tự tạo khi cần.
 * Đã khai báo trong danh mục thì RBAC quyết định (owner luôn được).
 * Chưa khai báo thì giữ cách cũ: chỉ các CHỨC VỤ HỆ THỐNG nằm trong $legacyRoles được dùng, chức vụ tự tạo thì không
 * (chức vụ tự tạo chỉ có những gì được cấp rõ ràng).
 * Chưa có bảng phân quyền hoặc tài khoản chưa có chức vụ thì xét theo cột admins.role cũ.
 */
function admin_can(string $permission, array $legacyRoles=['owner','admin']): bool {
 $me=haa_current();
 if($me===null)return false;
 if(haa_rbac_ready()&&hrp_account('admin',(int)$me['id'])['valid']){
  if(haa_implied_granted((int)$me['id'],$permission))return true;
  if(hrp_permission_defined('admin',$permission))return hrp_can('admin',(int)$me['id'],$permission);
  $info=hrp_account_role_info('admin',(int)$me['id']);
  return $info!==null&&(int)$info['is_system']===1&&in_array($info['code'],$legacyRoles,true);
 }
 return in_array($me['role']??'',$legacyRoles,true);
}
/**
 * Chặn ở máy chủ theo cấu hình trong danh mục quyền (không có bảng viết tay): request POST khớp phần tử của một quyền thao tác
 * mà tài khoản không có thì trả 403. Chi tiết quy tắc ở hrp_action_gate (lib/permission_ui.php).
 * Quyền xem trang đã được haa_enforce_route duyệt trước đó.
 */
function haa_enforce_action(string $route): void {
 hrp_action_gate($route);
}
/** Từ chối thao tác: trả 403 kèm thông báo và dừng. */
function haa_action_denied(): never {
 http_response_code(403);
 header('Cache-Control: private, no-store');
 echo e(hrp_t('err_action_denied_any'));
 exit;
}
/** Từ chối truy cập: trả 403 và dừng. */
function haa_route_denied(): never {
 http_response_code(403);
 header('Cache-Control: private, no-store');
 echo e(haa_rbac_ready()?hrp_t('route_denied'):haa_t('order_only'));
 exit;
}
/**
 * Chặn trang trong admin/ và mobile-admin/ theo phân quyền (hrp_route_decision):
 * tài khoản -> chức vụ -> quyền của chức vụ -> route. Route không có quyền nào khớp bị từ chối trừ owner.
 * Trang đầu (admin/index.php) mà chức vụ không có quyền thì chuyển sang mục đầu tiên được phép, tránh ngõ cụt sau khi đăng nhập.
 * Chưa có bảng phân quyền hoặc tài khoản chưa gán chức vụ nào thì lùi về cách cũ (operator chỉ vào trang đơn hàng).
 */
function haa_enforce_route(): void {
 $path=(string)($_SERVER['SCRIPT_NAME']??'');
 if(!preg_match('~(?:^|/)(admin|mobile-admin)/([^/]+)$~',$path,$m))return;
 $current=haa_current();
 if($current===null)return;
 if(haa_rbac_ready()){
  $decision=hrp_route_decision('admin',(int)$current['id'],$m[1].'/'.$m[2]);
  if($decision['allow']){haa_enforce_action($m[1].'/'.$m[2]);return;}
  if($decision['reason']!=='invalid_account'){
   if($m[1]==='admin'&&$m[2]==='index.php'){
    require_once __DIR__.'/admin_shell.php';
    $first=has_first_allowed_url();
    if($first!==null)redirect($first);
   }
   haa_route_denied();
  }
 }
 if(admin_is_operator()&&!haa_order_route_allowed($path))haa_route_denied();
}
function require_admin(): void {
 if(!admin_logged_in()){$id=basename($_SERVER['SCRIPT_NAME']??'')==='order.php'?max(0,(int)($_GET['id']??0)):0;redirect(base_url('admin/login.php'.($id?'?return_order='.$id:'')));}
 haa_enforce_route();
}
