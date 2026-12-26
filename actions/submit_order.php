<?php
require __DIR__.'/../lib/bootstrap.php';
if($_SERVER['REQUEST_METHOD']!=='POST'){http_response_code(405);header('Allow: POST');exit;}
require_once __DIR__.'/../lib/promotion_views.php';
require_once __DIR__.'/../lib/customer_checkout.php';
require_once __DIR__.'/../lib/mini_game_spin.php';
header('Cache-Control: private, no-store, max-age=0');
function hcq_restore_existing(string $token,string $context,string $group): void {
    $request=hcq_lookup($token,$context);if(!$request)return;
    $saved=hcq_existing_order($token,$context);if(!$saved)return;
    if($context==='ordinary'&&$request['state']!=='saved'){
        $cart=$_SESSION['cart']??[];if($cart&&hash_equals($request['signature'],promotion_quote_signature($cart))){$_SESSION['cart']=[];clear_coupon();unset($_SESSION['promotion_mode']);voucher_clear_session();/* VOUCHER-TEMP */}
    }
    hcq_saved($token,$saved['order_no']);unset($_SESSION['checkout_drafts'][$context],$_SESSION['checkout_errors'][$context]);$_SESSION['last_order_no']=$saved['order_no'];
    header('Location: '.($group!==''?hyg_room_url($group):base_url('payment.php?order='.rawurlencode($saved['order_no']))),true,303);exit;
}
try{$groupId=!empty($_POST['group_id'])?hyg_code($_POST['group_id']):'';}catch(Throwable $e){hyg_error_page($e);}
$checkoutContext=hcq_context($groupId);$csrf=$_POST['csrf']??null;$expectedCsrf=$_SESSION['_csrf']??null;
if(!is_string($csrf)||!is_string($expectedCsrf)||$expectedCsrf===''||!hash_equals($expectedCsrf,$csrf))hcq_fail($checkoutContext,$groupId,t('csrf_expired'));
$postedToken=$_POST['checkout_token']??null;$checkoutRequest=hcq_lookup($postedToken,$checkoutContext);
if($postedToken!==null&&!$checkoutRequest)hcq_fail($checkoutContext,$groupId,htp('changed'));
if($checkoutRequest)try{hcq_restore_existing($postedToken,$checkoutContext,$groupId);}catch(Throwable $e){hcq_fail($checkoutContext,$groupId,htp_ux('unknown'));}
if(hcq_outcome($postedToken,$checkoutContext)){
    try{$saved=htp_customer_order($checkoutRequest['order_no']);hcq_saved($postedToken,$saved['order_no']);header('Location: '.base_url('payment.php?order='.rawurlencode($saved['order_no'])),true,303);exit;}catch(Throwable $e){hcq_fail($checkoutContext,$groupId,htp_ux('unknown'));}
}
$groupCheckout=null;
// Hết giờ Mini Game ngay lúc bấm gửi: giỏ đã bị xóa kèm thông báo, không được lưu đơn với giá khác giá khách đang thấy.
if($groupId===''&&hcgs_session_id()!==''){
    hcgs_current();
    if(empty($_SESSION['cart']))redirect(base_url('cart.php'));
}
$cart=$_SESSION['cart']??[]; if(!$groupId&&!$cart) redirect(base_url('index.php'));
if(!$groupId&&!hcc_all_complete($cart))redirect(base_url('cart.php'));
$draft=hcq_capture($checkoutContext,$_POST);$values=$draft['values'];
if($groupId===''&&$values['payment_method']==='split'){$_SESSION['checkout_drafts'][$checkoutContext]['errors']['payment_method']='incomplete_data';$draft['errors']['payment_method']='incomplete_data';}
if($draft['errors'])hcq_fail($checkoutContext,$groupId,htp_ux('draft_error'));
// Món ngừng bán hoặc đổi giá sau khi khách vào trang thanh toán: không tạo đơn, quay lại cho khách xem lại.
if($groupId===''&&cart_sync_catalog())redirect(base_url('checkout.php'));
$name=$values['customer_name'];$phone=$values['phone'];$address=$values['address'];$pay=$values['payment_method'];$invoice=(int)$values['invoice_required'];$orderNote=$values['order_note'];
$companyName=$values['invoice_company_name'];$taxId=$values['invoice_tax_id'];$companyAddress=$values['invoice_company_address'];$companyRepresentative=$values['invoice_company_representative'];$companyPhone=$values['invoice_company_phone'];$invoiceEmail=$values['invoice_email'];
if(!$invoice)$companyName=$taxId=$companyAddress=$companyRepresentative=$companyPhone=$invoiceEmail='';

// A locked group may already have earned eligibility before the activity is disabled.
$walletToken=customer_game_wallet_token(true);
$orderMember=hym_current_member();
$orderMemberId=$orderMember?(int)$orderMember['id']:null;
// Quà vòng quay hết hạn trong lúc khách ở trang đặt hàng: không lưu đơn với giá khác giá khách đang thấy.
$shownWheelSession=$_POST['wheel_session']??'';
if($shownWheelSession!==''&&wheel_game_enabled()){
    $wheelSessionNow=hms_find_session($orderMemberId,hms_guest_token(),$groupId);
    if(($wheelSessionNow['id']??'')!==$shownWheelSession){
        hcq_fail($checkoutContext,$groupId,hms_expired_text());
    }
}
// Món quà vòng quay khách chọn ở trang đặt hàng; thiếu thì đơn bị dừng ngay sau khi tính quà bên dưới.
if(wheel_game_enabled())hms_picks_save($_POST['wheel_picks']??null);
if($groupId===''){
    $given=$_POST['promotion_signature']??null;
    $choice=promotion_cart_choice($cart);
    if(!$choice['valid']||!is_string($given)||!hash_equals(promotion_quote_signature($cart),$given)){
        $_SESSION['coupon_error']=pt('selection_changed');header('Location: '.base_url('cart.php'),true,303);exit;
    }
    $quotedSummary=cart_coupon_summary($cart);
    if($choice['mode']==='reward'&&(float)($quotedSummary['promo_discount']??$quotedSummary['discount'])<=0){$_SESSION['coupon_error']=pt('reward_no_discount');header('Location: '.base_url('cart.php'),true,303);exit;}
    // VOUCHER-TEMP: mã đã áp nhưng không còn dùng được thì quay lại giỏ báo lỗi, không lặng lẽ bỏ mã.
    if(voucher_summary_blocked($quotedSummary)){$_SESSION['coupon_error']=voucher_error_text(voucher_summary_error($quotedSummary));header('Location: '.base_url('cart.php'),true,303);exit;}
}
if($groupId!==''){try{hyg_csrf();hyg_schema();}catch(Throwable $e){hyg_error_page($e);}}
$requestSignature=$groupId!==''?(is_string($_POST['group_signature']??null)?$_POST['group_signature']:''):promotion_quote_signature($cart);
$checkoutToken=hcq_unknown_token($checkoutContext)??($checkoutRequest?$postedToken:hcq_request($checkoutContext,$requestSignature));$commitStarted=false;$no='';
try{hcq_restore_existing($checkoutToken,$checkoutContext,$groupId);}catch(Throwable $e){hcq_fail($checkoutContext,$groupId,htp_ux('unknown'));}
// Old rendered forms may omit the token; their fallback must obey the same uncertain-outcome guard.
if($retry=hcq_outcome($checkoutToken,$checkoutContext)){
    try{$saved=htp_customer_order($retry['order_no']);hcq_saved($checkoutToken,$saved['order_no']);header('Location: '.base_url('payment.php?order='.rawurlencode($saved['order_no'])),true,303);exit;}catch(Throwable $e){hcq_fail($checkoutContext,$groupId,htp_ux('unknown'));}
}
if($checkoutRequest&&!hash_equals($checkoutRequest['signature'],$requestSignature))hcq_fail($checkoutContext,$groupId,htp('changed'));
// Resolve (or expire) the checkout Mini Game session before the order transaction opens.
$gameSessionId=hcgs_prize_row($groupId)?hcgs_session_id():'';
// Phiên vừa hết giờ giữa hai lần kiểm tra: cũng dừng lại.
if($groupId===''&&empty($_SESSION['cart']))redirect(base_url('cart.php'));
$no=order_no();hcq_saved($checkoutToken,$no,'unknown');
// Persist the reservation before SQL. A process crash must leave an unknown result, never an open retry.
if(session_status()!==PHP_SESSION_ACTIVE||!session_write_close())hcq_fail($checkoutContext,$groupId,htp_ux('unknown'));
if(!@session_start())hcq_fail($checkoutContext,$groupId,htp_ux('unknown'));
$reopenedRequest=hcq_lookup($checkoutToken,$checkoutContext);
if(!$reopenedRequest||($reopenedRequest['state']??'')!=='unknown'||($reopenedRequest['order_no']??'')!==$no||(int)($_SESSION['member_id']??0)!==(int)($orderMemberId??0))hcq_fail($checkoutContext,$groupId,htp_ux('unknown'));
$pdo=db();
// Bảng chi tiết combo của đơn (lib/order_combo.php): tạo ngoài transaction vì DDL tự commit; lỗi thì đơn vẫn lưu như cũ.
occ_schema();
// Cùng lý do: bảng và cột của vòng quay phải có sẵn trước transaction.
$wheelOn=wheel_game_enabled();
if($wheelOn)hms_schema();
try{
    $pdo->beginTransaction();
    if($groupId!==''){
        $groupCheckout=hyg_checkout($groupId,true);
        if($groupCheckout['already']){$existing=hyg_one('SELECT order_no FROM orders WHERE id=?',[$groupCheckout['room']['order_id']]);$pdo->commit();if($existing)hcq_saved($checkoutToken,$existing['order_no']);header('Location: '.hyg_room_url($groupId),true,303);exit;}
        // Payment reports/approvals change the revision; removing a member changes the signed quote.
        if(!is_string($_POST['group_signature']??null)||!hash_equals((string)$groupCheckout['room']['lock_signature'],$_POST['group_signature']))hyg_fail('checkout_change');
        $cart=$groupCheckout['cart'];$coupon=$groupCheckout['coupon'];
        $choice=promotion_room_choice($groupCheckout['room'],$cart);
        $groupPayment=hyg_payment_summary($groupCheckout['room'],$cart,$coupon);
        $expectedPay=htp_group_order_method($groupPayment);
        // The customer picks transfer or cash on the checkout page; only a split-payment group keeps the method fixed by its quote.
        $payAllowed=$expectedPay==='split'?$pay===$expectedPay:in_array($pay,['transfer','cash'],true);
        if(!$payAllowed)hyg_fail('checkout_change');
    }else{
        $choice=promotion_cart_choice($cart);
        promotion_validate_choice($choice['mode'],$choice['code']);$coupon=cart_coupon_summary($cart);
        if($choice['mode']==='reward'&&(float)($coupon['promo_discount']??$coupon['discount'])<=0)throw new RuntimeException('coupon_no_discount');
        if(voucher_summary_blocked($coupon))throw new RuntimeException('coupon_changed'); // VOUCHER-TEMP
    }
    $subtotal=cart_subtotal($cart);$discount=(float)$coupon['discount'];$total=max(0,$subtotal-$discount);$couponCode=$coupon['valid']?$coupon['code']:'';
    $eligibleDrinkQty=promotion_game_qty($cart);
    // VOUCHER-TEMP: lượt rút thưởng chỉ xét ưu đãi (promo_discount), mã giảm giá không làm mất lượt.
    // Vòng quay đã chơi xong trước khi đặt đơn nên đơn không được cộng lượt sau đó.
    $expectedGameChances=!$wheelOn&&$choice['mode']==='draw'&&$couponCode===''&&(float)($coupon['promo_discount']??$discount)<=0?game_saved_chance_count($eligibleDrinkQty,(int)$choice['expected_chances']):0;
    // Money prizes won in this checkout session are summed, taken off this order and spent with it.
    $gameCash=hcgs_cash_discount($cart,$coupon,hcgs_row($gameSessionId));
    if($gameCash['discount']>0){
        $discount+=$gameCash['discount'];$total=max(0,$subtotal-$discount);
        foreach($gameCash['line_discounts'] as $k=>$v)$coupon['line_discounts'][$k]=($coupon['line_discounts'][$k]??0)+$v;
        $couponCode=implode(',',$gameCash['codes']);if(strlen($couponCode)>80)$couponCode=$gameCash['codes'][0].' +'.(count($gameCash['codes'])-1);
    }
    // Quà vòng quay: chỉ khi khách đang chọn ưu đãi mini-game, số lượt đếm lại từ giỏ của đơn thật.
    $wheelQuote=['discount'=>0,'prizes'=>[],'session'=>null];
    if($wheelOn&&$choice['mode']==='draw'&&(float)($coupon['promo_discount']??0)<=0){
        $wheelQuote=hms_quote($orderMemberId,hms_guest_token(),$groupId,$cart,(int)round($subtotal),(int)round($total),true);
        if(hms_choices_pending($wheelQuote))hms_fail('pick_required',422);
        foreach($wheelQuote['prizes'] as $prize)voucher_spread_discount($cart,$coupon,(int)$prize['discount'],$prize['lines']);
        $discount+=$wheelQuote['discount'];$total=max(0,$subtotal-$discount);
        $giftNote=hms_gift_note($wheelQuote);
        if($giftNote!=='')$orderNote=trim($orderNote."\n".$giftNote);
    }
    $st=$pdo->prepare('INSERT INTO orders(order_no,customer_name,phone,address,payment_method,invoice_required,invoice_company_name,invoice_tax_id,invoice_company_address,invoice_company_representative,invoice_company_phone,invoice_email,order_note,coupon_code,subtotal_amount,discount_amount,total_amount,game_wallet_token,group_room_id,group_title,member_id,promotion_mode,game_chances_expected,checkout_request_hash) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
    $st->execute([$no,$name,$phone,$address,$pay,$invoice?1:0,$companyName?:null,$taxId?:null,$companyAddress?:null,$companyRepresentative?:null,$companyPhone?:null,$invoiceEmail?:null,$orderNote?:null,$couponCode?:null,$subtotal,$discount,$total,!$wheelOn&&$choice['mode']==='draw'?($walletToken?:null):null,$groupCheckout['room']['id']??null,$groupCheckout['room']['title']??null,$orderMemberId,$choice['mode'],$expectedGameChances,hash('sha256',$checkoutToken)]);
    $oid=(int)$pdo->lastInsertId();
    // VOUCHER-TEMP: ghi dùng voucher cùng transaction tạo đơn; hết lượt / sai điều kiện / lỗi thì cả đơn rollback. Hủy đơn sẽ hoàn lại (order_workflow.php).
    // Đơn nhiều mã: ghi dùng từng mã theo thứ tự áp, mỗi mã chặn đúng số tiền giỏ hàng đã tính (cap).
    $voucherEntries=array_filter($coupon['vouchers']??[],fn($entry)=>!empty($entry['ok']));
    foreach($voucherEntries as $voucherEntry){
        $voucherUse=voucher_redeem(
            (string)$voucherEntry['code'],
            (int)$orderMemberId,
            $oid,
            (int)round($subtotal),
            (int)round($coupon['promo_discount']),
            (int)$voucherEntry['discount'],
            $cart
        );
        if((int)$voucherUse['discount']!==(int)$voucherEntry['discount']){
            throw new RuntimeException('coupon_changed');
        }
    }
    if($voucherEntries){
        // Voucher tặng thêm vào ví / quà nhận tại quán: ghi nhận cho đơn này (lib/voucher_rewards.php).
        voucher_grant_order_rewards($oid,$orderMemberId!==null?(int)$orderMemberId:null,$voucherEntries);
    }
    $st2=$pdo->prepare('INSERT INTO order_items(order_id,product_id,standalone_topping_id,product_name,cup_size,base_price,ice_choice,sugar_choice,toppings_text,unit_price,discount_amount,qty,line_total,group_member_name,group_member_id) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
    $itemIds=[];
    foreach($cart as $key=>$r){
        $tops=implode('、',array_map(fn($top)=>($top['display_name']??$top['name']).'(+'.currency().money($top['price']).')',$r['toppings']??[]));
        $lineDiscount=(float)($coupon['line_discounts'][(string)$key]??0); $lineOriginal=(float)$r['unit_price']*(int)$r['qty'];
        $productId=!empty($r['product_id'])?(int)$r['product_id']:null;
        $standaloneId=!empty($r['standalone_topping_id'])?(int)$r['standalone_topping_id']:null;
        $st2->execute([$oid,$productId,$standaloneId,$r['name'],$r['cup_size']??null,$r['base_price'],$r['ice']??'',$r['sugar']??'',$tops,$r['unit_price'],$lineDiscount,$r['qty'],max(0,$lineOriginal-$lineDiscount),$r['group_member_name']??null,$r['group_member_id']??null]);
        $itemIds[$key]=(int)$pdo->lastInsertId();
    }
    // VOUCHER-TEMP: quà tặng của mã giảm giá (Tặng nước) lưu thành dòng 0đ, giống quà Mini Game:
    // base_price = giá gốc, discount_amount = giá gốc × số lượng, line_total = 0. Không đổi tiền đơn.
    $voucherGiftSt=$pdo->prepare('INSERT INTO order_items(order_id,product_id,standalone_topping_id,product_name,cup_size,base_price,ice_choice,sugar_choice,toppings_text,unit_price,discount_amount,qty,line_total) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?)');
    // Ly / topping trúng từ vòng quay lưu cùng kiểu dòng 0đ này.
    $giftRows=array_merge(
        array_values($coupon['voucher_gifts']??[]),
        $wheelOn?hms_gift_items($wheelQuote):[]
    );
    foreach($giftRows as $voucherGift){
        // Quà nước: product_id; quà topping: standalone_topping_id (giống quà Mini Game).
        $voucherGiftSt->execute([
            $oid,
            $voucherGift['product_id']!==null?(int)$voucherGift['product_id']:null,
            $voucherGift['topping_id']!==null?(int)$voucherGift['topping_id']:null,
            '🎁 Quà tặng: '.$voucherGift['name'],
            null,
            $voucherGift['price'],
            '',
            '',
            '',
            0,
            $voucherGift['price']*$voucherGift['qty'],
            $voucherGift['qty'],
            0
        ]);
    }
    // Đơn có combo: ghi thêm chi tiết combo / nhóm món (order_items ở trên vẫn đủ dữ liệu như trước).
    occ_save($oid,$cart,$coupon,$itemIds);
    if(($coupon['source']??'')==='game' && $couponCode!==''){
        if(!mark_customer_coupon_used($couponCode,$oid)) throw new RuntimeException('Coupon already used.');
    }
    foreach($gameCash['codes'] as $gameCode)if(!mark_customer_coupon_used($gameCode,$oid))throw new RuntimeException('Coupon already used.');
    // Free drink/topping prizes are saved as 0đ gift lines, tagged with their coupon, and spent with this order.
    $giftSt=$pdo->prepare('INSERT INTO order_items(order_id,product_id,standalone_topping_id,product_name,cup_size,base_price,ice_choice,sugar_choice,toppings_text,unit_price,discount_amount,qty,line_total,game_reward_code) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
    foreach(hcgs_gift_rewards(hcgs_row($gameSessionId)) as $gift){
        $pick=$gift['item'];$tea=$gift['kind']==='tea';
        $giftSt->execute([$oid,$tea?$pick['id']:null,$tea?null:$pick['id'],'🎁 Quà Mini Game: '.$pick['name'],$pick['cup_size']?:null,$pick['price'],'','','',0,$pick['price']*$gift['qty'],$gift['qty'],0,$gift['code']]);
        $usedGifts[$gift['code']]=true;
    }
    // One coupon may hold several gift items; it is spent once.
    foreach(array_keys($usedGifts??[]) as $giftCode)if(!mark_customer_coupon_used($giftCode,$oid))throw new RuntimeException('Coupon already used.');
    if($wheelOn)hms_redeem_locked($wheelQuote,$oid,(int)round($subtotal),$orderMemberId,hms_guest_token());
    if($groupCheckout){
        hyg_finish($groupCheckout,$oid,$pay);
        // Members become children of the leader; the leader's parent earns points once the order is done (see member_referral.php).
        hym_group_referral_after_order((int)$groupCheckout['room']['id'],$oid);
    }
    htp_initialize_order($oid);
    // Chances already granted at checkout are kept by this order and never awarded twice.
    if($gameSessionId!=='')hcgs_complete_locked($gameSessionId,$oid);
    // Đóng phiên vòng quay ở mọi đơn (kể cả đơn chọn ưu đãi khác). Đặt sau phiên đếm giờ của đơn nhóm để số lượt ghi trên đơn không bị ghi đè.
    if($wheelOn)hms_complete_locked($wheelQuote['session']??hms_find_session($orderMemberId,hms_guest_token(),$groupId,true),$oid,$eligibleDrinkQty);
    // This server-generated reference also authorizes recovery if COMMIT loses its reply.
    if($orderMemberId===null)htp_remember_customer_order($no);
    $commitStarted=true;
    $pdo->commit();
}catch(Throwable $e){
    if($commitStarted&&$no!==''){
        if($orderMemberId===null)htp_remember_customer_order($no);
        hcq_saved($checkoutToken,$no,'unknown');
        try{if($pdo->inTransaction())$pdo->rollBack();}catch(Throwable $ignored){}
        hcq_fail($checkoutContext,$groupId,htp_ux('unknown'));
    }
    try{if($pdo->inTransaction()&&!$pdo->rollBack())throw new RuntimeException('rollback_failed');hcq_restore_existing($checkoutToken,$checkoutContext,$groupId);}catch(Throwable $ignored){hcq_fail($checkoutContext,$groupId,htp_ux('unknown'));}
    error_log('[checkout] order failed: '.get_class($e).': '.$e->getMessage().' @ '.basename($e->getFile()).':'.$e->getLine());
    hcq_saved($checkoutToken,'','open');
    if($e instanceof MiniGameSpinException&&$e->getMessage()==='pick_required')hcq_fail($checkoutContext,$groupId,hms_pick_text('required'));
    if($groupId!=='')hyg_error_page($e);hcq_fail($checkoutContext,$groupId,t('order_failed'));
}

// The order is committed. A notification failure must never turn it into a failed checkout.
hcq_saved($checkoutToken,$no);unset($_SESSION['checkout_drafts'][$checkoutContext],$_SESSION['checkout_errors'][$checkoutContext]);
foreach(hms_choices($wheelQuote) as $wheelChoice)unset($_SESSION['wheel_picks'][$wheelChoice['field']]);
if($gameSessionId!=='')unset($_SESSION[HCGS_KEY]);
if($groupId===''){$_SESSION['cart']=[]; clear_coupon();unset($_SESSION['promotion_mode']);voucher_clear_session();/* VOUCHER-TEMP */}
else voucher_in_scope($groupId,fn()=>voucher_clear_session());
// Tracking: đơn đã COMMIT thành công thì server tự ghi, web không gửi event này.
htk_server_event('order',$orderMemberId,$groupId);
$_SESSION['last_order_no']=$no;
$_SESSION['last_order_expected_game_chances']=$expectedGameChances;
$_SESSION['last_order_eligible_drinks']=$eligibleDrinkQty;
$_SESSION['last_order_promotion']=$choice;
if($groupId !== '') $_SESSION['hyg_order_success']=true;
try{$pushResult=send_new_order_push_notifications($oid,false);}catch(Throwable $e){error_log('[checkout] Notification enqueue unavailable for committed order '.$oid);}
header('Location: '.($groupId!==''?hyg_room_url($groupId):base_url('success.php')),true,303);
if(session_status()===PHP_SESSION_ACTIVE)session_write_close();
ignore_user_abort(true);
if(function_exists('fastcgi_finish_request'))fastcgi_finish_request();
// Locate the committed order after releasing the session; maps failure never fails checkout.
try{hds_recommend_order($oid);}catch(Throwable $e){error_log('[dispatch] Recommendation unavailable for order '.$oid);}
// Báo hệ mới (Laravel): tự giao cửa hàng gần nhất + bắn socket cho partner-web. Chạy sau khi đã có tọa độ.
hq_bridge_notify('order.created',$oid);
try{hqp_process_queue(20,9,$oid);}catch(Throwable $e){hqp_log('post_order_push_error',$e);}
try{$mailDetail='';send_order_notification_by_id($oid,$mailDetail);}catch(Throwable $e){hqp_log('post_order_mail_error',$e);}
exit;
