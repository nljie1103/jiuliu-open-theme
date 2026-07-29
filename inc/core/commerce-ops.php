<?php
/** Coupons, shipment states and after-sales workflow. */

defined('ABSPATH') || exit;

function jl_get_coupon(string $code,bool $for_update=false): ?array
{
    global $wpdb;$table=jl_db_table('coupons');$lock=$for_update?' FOR UPDATE':'';$row=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE code=%s LIMIT 1{$lock}",strtoupper(trim($code))),ARRAY_A);return is_array($row)?$row:null;
}

function jl_validate_coupon(string $code,int $user_id,float $subtotal,bool $for_update=false): array|WP_Error
{
    if(!jl_value_enabled(jl_get_theme_value('shop_coupons',true)))return new WP_Error('jl_coupon_disabled','优惠券功能已关闭。');
    $coupon=jl_get_coupon($code,$for_update);if(!$coupon||!$coupon['enabled'])return new WP_Error('jl_coupon_invalid','优惠券不存在或已停用。');$now=time();
    if($coupon['starts_at']&&strtotime($coupon['starts_at'].' UTC')>$now)return new WP_Error('jl_coupon_not_started','优惠券尚未生效。');
    if($coupon['expires_at']&&strtotime($coupon['expires_at'].' UTC')<$now)return new WP_Error('jl_coupon_expired','优惠券已过期。');
    if($subtotal<(float)$coupon['minimum'])return new WP_Error('jl_coupon_minimum','订单金额未达到优惠券门槛。');
    global $wpdb;$usage=jl_db_table('coupon_usages');
    if((int)$coupon['usage_limit']>0&&(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$usage} WHERE coupon_id=%d",$coupon['id']))>=(int)$coupon['usage_limit'])return new WP_Error('jl_coupon_exhausted','优惠券已领完。');
    if((int)$coupon['per_user_limit']>0&&(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$usage} WHERE coupon_id=%d AND user_id=%d",$coupon['id'],$user_id))>=(int)$coupon['per_user_limit'])return new WP_Error('jl_coupon_user_limit','你已达到该优惠券使用上限。');
    $discount=$coupon['type']==='percent'?$subtotal*((float)$coupon['value']/100):(float)$coupon['value'];$discount=min($subtotal,max(0,$discount));return ['coupon'=>$coupon,'discount'=>jl_money($discount)];
}

function jl_record_coupon_usage(array $coupon,int $user_id,int $order_id,string $discount): true|WP_Error
{
    global $wpdb;$ok=$wpdb->insert(jl_db_table('coupon_usages'),['coupon_id'=>(int)$coupon['id'],'user_id'=>$user_id,'order_id'=>$order_id,'discount'=>$discount,'created_at'=>jl_now_mysql()],['%d','%d','%d','%s','%s']);return $ok?true:new WP_Error('jl_coupon_race','优惠券使用记录写入失败，可能已超过限额。');
}

function jl_create_coupon(array $data): array|WP_Error
{
    if(!current_user_can('manage_options'))return new WP_Error('jl_coupon_forbidden','没有优惠券管理权限。');global $wpdb;$code=strtoupper(preg_replace('/[^A-Z0-9_-]/i','',(string)($data['code']??'')));if(strlen($code)<3)return new WP_Error('jl_coupon_code','优惠码至少 3 位。');
    $normalize_date=static function(mixed $value):?string{$value=trim(sanitize_text_field((string)$value));if($value==='')return null;$timestamp=strtotime(str_replace('T',' ',$value).' UTC');return $timestamp?gmdate('Y-m-d H:i:s',$timestamp):null;};
    $row=['code'=>$code,'type'=>in_array($data['type']??'fixed',['fixed','percent'],true)?$data['type']:'fixed','value'=>jl_money(max(0,(float)($data['value']??0))),'minimum'=>jl_money(max(0,(float)($data['minimum']??0))),'usage_limit'=>max(0,(int)($data['usage_limit']??0)),'per_user_limit'=>max(0,(int)($data['per_user_limit']??1)),'starts_at'=>$normalize_date($data['starts_at']??''),'expires_at'=>$normalize_date($data['expires_at']??''),'enabled'=>!empty($data['enabled'])?1:0,'created_at'=>jl_now_mysql()];
    $ok=$wpdb->insert(jl_db_table('coupons'),$row,['%s','%s','%s','%s','%d','%d','%s','%s','%d','%s']);if(!$ok)return new WP_Error('jl_coupon_create','优惠券创建失败，优惠码可能重复。');$row['id']=(int)$wpdb->insert_id;return $row;
}

function jl_create_after_sale(int $order_id,int $user_id,string $type,string $reason,array $items=[]): array|WP_Error
{
    if(!jl_value_enabled(jl_get_theme_value('shop_after_sale',true)))return new WP_Error('jl_after_sale_disabled','售后功能已关闭。');$order=jl_get_order($order_id);if(!$order||(int)$order['user_id']!==$user_id)return new WP_Error('jl_order_not_found','订单不存在。');if(!in_array($order['status'],['paid','completed'],true))return new WP_Error('jl_after_sale_status','当前订单状态不支持售后。');
    $window=max(0,(int)jl_get_theme_value('refund_window_days',7));$base=$order['paid_at']?:$order['created_at'];if($window>0&&$base&&strtotime($base.' UTC')<time()-$window*DAY_IN_SECONDS)return new WP_Error('jl_after_sale_expired','订单已超过售后申请期限。');
    $type=in_array($type,['refund','exchange','repair'],true)?$type:'refund';global $wpdb;$ok=$wpdb->insert(jl_db_table('after_sales'),['order_id'=>$order_id,'user_id'=>$user_id,'type'=>$type,'status'=>'requested','reason'=>sanitize_textarea_field($reason),'items'=>jl_json_encode($items),'created_at'=>jl_now_mysql()],['%d','%d','%s','%s','%s','%s','%s']);if(!$ok)return new WP_Error('jl_after_sale_create','售后申请提交失败。');$id=(int)$wpdb->insert_id;do_action('jl_after_sale_requested',$id,$order);return ['id'=>$id,'status'=>'requested'];
}

function jl_update_shipping(int $order_id,string $company,string $tracking_no): array|WP_Error
{
    if(!jl_value_enabled(jl_get_theme_value('shop_shipping',true)))return new WP_Error('jl_shipping_disabled','物流功能已关闭。');
    if(!current_user_can('manage_options'))return new WP_Error('jl_shipping_forbidden','没有发货权限。');$order=jl_get_order($order_id);if(!$order||!in_array($order['status'],['paid','completed'],true))return new WP_Error('jl_shipping_order','订单当前不能发货。');global $wpdb;$extra=(array)$order['extra'];$extra['shipping_status']='shipped';$extra['shipping_company']=jl_clean_text($company,80);$extra['tracking_no']=jl_clean_text($tracking_no,120);$extra['shipped_at']=jl_now_mysql();$wpdb->update(jl_db_table('orders'),['extra'=>jl_json_encode($extra)],['id'=>$order_id],['%s'],['%d']);jl_add_notification((int)$order['user_id'],'order_shipped','订单已发货',$company.' '.$tracking_no,'order',$order_id);do_action('jl_order_shipped',$order_id,$extra);return jl_get_order($order_id)?:$order;
}


function jl_get_user_after_sales(int $user_id, int $limit = 50): array
{
    global $wpdb;
    $limit = max(1, min(100, $limit));
    $rows = $wpdb->get_results($wpdb->prepare(
        'SELECT * FROM ' . jl_db_table('after_sales') . ' WHERE user_id=%d ORDER BY id DESC LIMIT %d',
        $user_id,
        $limit
    ), ARRAY_A);
    if (!is_array($rows)) return [];
    foreach ($rows as &$row) $row['items'] = jl_json_decode((string) ($row['items'] ?? ''));
    unset($row);
    return $rows;
}

function jl_process_after_sale(int $after_sale_id, string $decision, string $admin_note = ''): array|WP_Error
{
    if (!current_user_can('manage_options')) return new WP_Error('jl_after_sale_forbidden', '没有售后处理权限。');
    if (!in_array($decision, ['approve','reject','complete'], true)) return new WP_Error('jl_after_sale_decision', '售后处理决定无效。');
    global $wpdb;
    return jl_db_transaction(static function () use ($wpdb, $after_sale_id, $decision, $admin_note) {
        $table = jl_db_table('after_sales');
        $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE id=%d FOR UPDATE", $after_sale_id), ARRAY_A);
        if (!is_array($row)) return new WP_Error('jl_after_sale_missing', '售后申请不存在。');
        $allowed = [
            'requested'=>['approve','reject'],
            'approved'=>['complete','reject'],
            'rejected'=>[],
            'completed'=>[],
        ];
        if (!in_array($decision, $allowed[$row['status']] ?? [], true)) return new WP_Error('jl_after_sale_state', '当前售后状态不能执行该操作。');
        $next = ['approve'=>'approved','reject'=>'rejected','complete'=>'completed'][$decision];
        $updated = $wpdb->update($table, [
            'status'=>$next,
            'admin_note'=>sanitize_textarea_field($admin_note),
            'processed_at'=>jl_now_mysql(),
        ], ['id'=>$after_sale_id,'status'=>$row['status']], ['%s','%s','%s'], ['%d','%s']);
        if ($updated !== 1) return new WP_Error('jl_after_sale_race', '售后状态已变化，请刷新后重试。');
        jl_add_notification((int)$row['user_id'], 'after_sale_' . $next, '售后申请状态更新', '售后单 #' . $after_sale_id . ' 已变更为 ' . $next . '。', 'after_sale', $after_sale_id, get_current_user_id());
        do_action('jl_after_sale_processed', $after_sale_id, $next, $row);
        $new = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE id=%d", $after_sale_id), ARRAY_A);
        return is_array($new) ? $new : $row;
    });
}

add_action('wp_ajax_jl_request_after_sale', static function (): void {
    jl_verify_ajax_nonce();
    jl_require_login_json();
    $result = jl_create_after_sale(
        (int) ($_POST['order_id'] ?? 0),
        get_current_user_id(),
        sanitize_key((string) ($_POST['type'] ?? 'refund')),
        sanitize_textarea_field((string) wp_unslash($_POST['reason'] ?? ''))
    );
    jl_send_result($result, '售后申请已提交。');
});


add_action('jl_order_status_changed', static function(array $old, array $new, string $status): void {
    if ($status !== 'closed' || empty($old['extra']['coupon_id'])) return;
    global $wpdb;
    $wpdb->delete(jl_db_table('coupon_usages'), [
        'coupon_id'=>(int)$old['extra']['coupon_id'],
        'order_id'=>(int)$old['id'],
    ], ['%d','%d']);
}, 20, 3);
