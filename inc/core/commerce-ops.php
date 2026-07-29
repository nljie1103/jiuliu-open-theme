<?php
/**
 * Coupons, shipping, partial refunds, exchanges, repairs, and after-sale
 * conversations. All money/inventory mutations run inside InnoDB
 * transactions and are keyed for idempotency.
 */

defined('ABSPATH') || exit;

function jl_get_coupon(string $code, bool $for_update = false): ?array
{
    global $wpdb;
    $lock = $for_update ? ' FOR UPDATE' : '';
    $row = $wpdb->get_row($wpdb->prepare(
        'SELECT * FROM ' . jl_db_table('coupons') . " WHERE code=%s LIMIT 1{$lock}",
        strtoupper(trim($code))
    ), ARRAY_A);
    return is_array($row) ? $row : null;
}

function jl_validate_coupon(string $code, int $user_id, float $subtotal, bool $for_update = false): array|WP_Error
{
    if (!jl_value_enabled(jl_get_theme_value('shop_coupons', true))) return new WP_Error('jl_coupon_disabled', '优惠券功能已关闭。');
    $coupon = jl_get_coupon($code, $for_update);
    if (!$coupon || !$coupon['enabled']) return new WP_Error('jl_coupon_invalid', '优惠券不存在或已停用。');
    $now = time();
    if ($coupon['starts_at'] && strtotime($coupon['starts_at'] . ' UTC') > $now) return new WP_Error('jl_coupon_not_started', '优惠券尚未生效。');
    if ($coupon['expires_at'] && strtotime($coupon['expires_at'] . ' UTC') < $now) return new WP_Error('jl_coupon_expired', '优惠券已过期。');
    if ($subtotal < (float) $coupon['minimum']) return new WP_Error('jl_coupon_minimum', '订单金额未达到优惠券门槛。');
    global $wpdb;
    $usage = jl_db_table('coupon_usages');
    if ((int)$coupon['usage_limit'] > 0 && (int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$usage} WHERE coupon_id=%d", $coupon['id'])) >= (int)$coupon['usage_limit']) return new WP_Error('jl_coupon_exhausted', '优惠券已领完。');
    if ((int)$coupon['per_user_limit'] > 0 && (int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$usage} WHERE coupon_id=%d AND user_id=%d", $coupon['id'], $user_id)) >= (int)$coupon['per_user_limit']) return new WP_Error('jl_coupon_user_limit', '你已达到该优惠券使用上限。');
    $discount = $coupon['type'] === 'percent' ? $subtotal * ((float)$coupon['value'] / 100) : (float)$coupon['value'];
    return ['coupon'=>$coupon,'discount'=>jl_money(min($subtotal, max(0, $discount)))];
}

function jl_record_coupon_usage(array $coupon, int $user_id, int $order_id, string $discount): true|WP_Error
{
    global $wpdb;
    $ok = $wpdb->insert(jl_db_table('coupon_usages'), [
        'coupon_id'=>(int)$coupon['id'],'user_id'=>$user_id,'order_id'=>$order_id,'discount'=>$discount,'created_at'=>jl_now_mysql(),
    ], ['%d','%d','%d','%s','%s']);
    return $ok ? true : new WP_Error('jl_coupon_race', '优惠券使用记录写入失败，可能已超过限额。');
}

function jl_create_coupon(array $data): array|WP_Error
{
    if (!current_user_can('manage_options')) return new WP_Error('jl_coupon_forbidden', '没有优惠券管理权限。');
    global $wpdb;
    $code = strtoupper(preg_replace('/[^A-Z0-9_-]/i', '', (string)($data['code'] ?? '')));
    if (strlen($code) < 3) return new WP_Error('jl_coupon_code', '优惠码至少 3 位。');
    $normalize = static function(mixed $value): ?string {
        $value = trim(sanitize_text_field((string)$value));
        if ($value === '') return null;
        $ts = strtotime(str_replace('T', ' ', $value) . ' UTC');
        return $ts ? gmdate('Y-m-d H:i:s', $ts) : null;
    };
    $row = [
        'code'=>$code,
        'type'=>in_array($data['type'] ?? 'fixed', ['fixed','percent'], true) ? $data['type'] : 'fixed',
        'value'=>jl_money(max(0, (float)($data['value'] ?? 0))),
        'minimum'=>jl_money(max(0, (float)($data['minimum'] ?? 0))),
        'usage_limit'=>max(0, (int)($data['usage_limit'] ?? 0)),
        'per_user_limit'=>max(0, (int)($data['per_user_limit'] ?? 1)),
        'starts_at'=>$normalize($data['starts_at'] ?? ''),
        'expires_at'=>$normalize($data['expires_at'] ?? ''),
        'enabled'=>!empty($data['enabled']) ? 1 : 0,
        'created_at'=>jl_now_mysql(),
    ];
    $ok = $wpdb->insert(jl_db_table('coupons'), $row, ['%s','%s','%s','%s','%d','%d','%s','%s','%d','%s']);
    if (!$ok) return new WP_Error('jl_coupon_create', '优惠券创建失败，优惠码可能重复。');
    $row['id'] = (int)$wpdb->insert_id;
    return $row;
}

function jl_get_after_sale(int $after_sale_id, bool $for_update = false): ?array
{
    global $wpdb;
    $lock = $for_update ? ' FOR UPDATE' : '';
    $row = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . jl_db_table('after_sales') . " WHERE id=%d LIMIT 1{$lock}", $after_sale_id), ARRAY_A);
    if (!is_array($row)) return null;
    $row['items'] = jl_json_decode((string)($row['items'] ?? ''));
    $row['evidence_ids'] = array_values(array_filter(array_map('intval', jl_json_decode((string)($row['evidence_ids'] ?? '')))));
    return $row;
}

function jl_get_after_sale_allocations(int $after_sale_id): array
{
    global $wpdb;
    $rows = $wpdb->get_results($wpdb->prepare(
        'SELECT * FROM ' . jl_db_table('refund_allocations') . ' WHERE after_sale_id=%d ORDER BY id ASC',
        $after_sale_id
    ), ARRAY_A);
    return is_array($rows) ? $rows : [];
}

function jl_after_sale_reserved_quantities(int $order_id, int $exclude_after_sale_id = 0): array
{
    global $wpdb;
    $sql = 'SELECT ra.order_item_id,SUM(ra.quantity) qty FROM ' . jl_db_table('refund_allocations') . ' ra INNER JOIN ' . jl_db_table('after_sales') . " a ON a.id=ra.after_sale_id WHERE ra.order_id=%d AND a.status NOT IN ('rejected','cancelled')";
    $args = [$order_id];
    if ($exclude_after_sale_id > 0) { $sql .= ' AND a.id<>%d'; $args[] = $exclude_after_sale_id; }
    $sql .= ' GROUP BY ra.order_item_id';
    $rows = $wpdb->get_results($wpdb->prepare($sql, ...$args), ARRAY_A);
    $result = [];
    foreach ((array)$rows as $row) $result[(int)$row['order_item_id']] = (int)$row['qty'];
    return $result;
}

/** @return array{allocations:array<int,array>,amount:string,points:int,full:bool}|WP_Error */
function jl_normalize_after_sale_items(array $order, array $requested): array|WP_Error
{
    $items = jl_get_order_items((int)$order['id']);
    if (!$items) return new WP_Error('jl_after_sale_items', '订单没有可售后明细。');
    $requested_map = [];
    foreach ($requested as $key=>$value) {
        if (is_array($value)) { $id = (int)($value['order_item_id'] ?? $key); $qty = (int)($value['quantity'] ?? 0); }
        else { $id = (int)$key; $qty = (int)$value; }
        if ($id > 0 && $qty > 0) $requested_map[$id] = $qty;
    }
    if (!$requested_map) foreach ($items as $item) $requested_map[(int)$item['id']] = (int)$item['quantity'];
    $reserved = jl_after_sale_reserved_quantities((int)$order['id']);
    $gross_all = array_sum(array_map(static fn(array $i): float => (float)$i['total'], $items));
    $points_all = array_sum(array_map(static fn(array $i): int => max(0,(int)$i['points_price']) * max(0,(int)$i['quantity']), $items));
    $gross_selected = 0.0; $points_selected = 0; $allocations = []; $all_quantity = 0; $selected_quantity = 0;
    foreach ($items as $item) {
        $item_id = (int)$item['id']; $ordered = (int)$item['quantity']; $all_quantity += $ordered;
        $qty = max(0, (int)($requested_map[$item_id] ?? 0));
        if ($qty === 0) continue;
        $available = max(0, $ordered - (int)($reserved[$item_id] ?? 0));
        if ($qty > $available) return new WP_Error('jl_after_sale_quantity', '申请数量超过可售后数量：' . $item['title']);
        $selected_quantity += $qty;
        $line_money = ((float)$item['total'] / max(1, $ordered)) * $qty;
        $line_points = (int)round(((int)$item['points_price']) * $qty);
        $gross_selected += $line_money; $points_selected += $line_points;
        $allocations[] = [
            'order_item_id'=>$item_id,'object_id'=>(int)$item['object_id'],'item_type'=>(string)$item['item_type'],
            'title'=>(string)$item['title'],'quantity'=>$qty,'ordered_quantity'=>$ordered,
            'amount'=>jl_money($line_money),'points_amount'=>$line_points,'extra'=>(array)$item['extra'],
        ];
    }
    if (!$allocations) return new WP_Error('jl_after_sale_items', '请选择至少一个售后商品。');
    $full = $selected_quantity === $all_quantity && count($allocations) === count($items);
    $amount = $full ? (float)$order['total'] : ((float)$order['total'] * ($gross_selected / max(0.01, $gross_all)));
    $points = $full ? (int)$order['points_total'] : ($points_all > 0 ? (int)round((int)$order['points_total'] * ($points_selected / $points_all)) : 0);
    return ['allocations'=>$allocations,'amount'=>jl_money(min((float)$order['total'],max(0,$amount))),'points'=>max(0,$points),'full'=>$full];
}

function jl_create_after_sale(int $order_id, int $user_id, string $type, string $reason, array $items = [], array $evidence_ids = []): array|WP_Error
{
    if (!jl_value_enabled(jl_get_theme_value('shop_after_sale', true))) return new WP_Error('jl_after_sale_disabled', '售后功能已关闭。');
    $type = in_array($type, ['refund','exchange','repair'], true) ? $type : 'refund';
    $reason = sanitize_textarea_field($reason);
    if ($reason === '') return new WP_Error('jl_after_sale_reason', '请填写售后原因。');
    if (function_exists('jl_validate_after_sale_evidence_ids')) {
        $validated_evidence = jl_validate_after_sale_evidence_ids($evidence_ids, $user_id);
        if (is_wp_error($validated_evidence)) return $validated_evidence;
        $evidence_ids = $validated_evidence;
    }
    global $wpdb;
    return jl_db_transaction(static function() use ($wpdb,$order_id,$user_id,$type,$reason,$items,$evidence_ids) {
        $order = jl_get_order($order_id, true);
        if (!$order || (int)$order['user_id'] !== $user_id) return new WP_Error('jl_order_not_found', '订单不存在。');
        if (!in_array($order['status'], ['paid','completed'], true)) return new WP_Error('jl_after_sale_status', '当前订单状态不支持售后。');
        $window = max(0, (int)jl_get_theme_value('refund_window_days', 7));
        $base = $order['paid_at'] ?: $order['created_at'];
        if ($window > 0 && $base && strtotime($base . ' UTC') < time() - $window * DAY_IN_SECONDS) return new WP_Error('jl_after_sale_expired', '订单已超过售后申请期限。');
        $normalized = jl_normalize_after_sale_items($order, $items);
        if (is_wp_error($normalized)) return $normalized;
        if (in_array($type, ['exchange','repair'], true)) {
            foreach ($normalized['allocations'] as $allocation) if ($allocation['item_type'] !== 'product') return new WP_Error('jl_after_sale_physical_only', '换货或维修仅支持商品订单。');
        }
        $evidence = array_values(array_unique(array_filter(array_map('intval',$evidence_ids))));
        $now = jl_now_mysql();
        $ok = $wpdb->insert(jl_db_table('after_sales'), [
            'order_id'=>$order_id,'user_id'=>$user_id,'type'=>$type,'status'=>'requested','reason'=>$reason,
            'items'=>jl_json_encode($normalized['allocations']),'evidence_ids'=>jl_json_encode($evidence),
            'requested_amount'=>$normalized['amount'],'approved_amount'=>'0.00','resolution'=>'','created_at'=>$now,'updated_at'=>$now,
        ], ['%d','%d','%s','%s','%s','%s','%s','%s','%s','%s','%s','%s']);
        if (!$ok) return new WP_Error('jl_after_sale_create', '售后申请提交失败。');
        $id = (int)$wpdb->insert_id;
        foreach ($normalized['allocations'] as $allocation) {
            $wpdb->insert(jl_db_table('refund_allocations'), [
                'after_sale_id'=>$id,'order_id'=>$order_id,'order_item_id'=>$allocation['order_item_id'],
                'quantity'=>$allocation['quantity'],'amount'=>$allocation['amount'],'points_amount'=>$allocation['points_amount'],
                'status'=>'requested','created_at'=>$now,'updated_at'=>$now,
            ], ['%d','%d','%d','%d','%s','%d','%s','%s','%s']);
        }
        jl_add_after_sale_message($id,$user_id,$reason,$evidence,'user',false);
        do_action('jl_after_sale_requested',$id,$order,$normalized);
        return jl_get_after_sale($id) ?: ['id'=>$id,'status'=>'requested'];
    });
}

function jl_user_can_view_after_sale(array $sale, int $user_id): bool
{
    return $user_id > 0 && ((int)$sale['user_id'] === $user_id || user_can($user_id,'manage_options'));
}

function jl_add_after_sale_message(int $after_sale_id, int $user_id, string $message, array $attachment_ids = [], string $visibility = 'both', bool $notify = true): array|WP_Error
{
    $sale = jl_get_after_sale($after_sale_id);
    if (!$sale || !jl_user_can_view_after_sale($sale,$user_id)) return new WP_Error('jl_after_sale_forbidden', '无权访问该售后单。');
    $message = sanitize_textarea_field($message);
    if (function_exists('jl_validate_after_sale_evidence_ids')) {
        $validated_attachments = jl_validate_after_sale_evidence_ids($attachment_ids, $user_id);
        if (is_wp_error($validated_attachments)) return $validated_attachments;
        $attachments = $validated_attachments;
    } else {
        $attachments = array_slice(array_values(array_unique(array_filter(array_map('intval',$attachment_ids), static fn(int $id):bool => get_post_type($id)==='attachment'))),0,12);
    }
    if ($message === '' && !$attachments) return new WP_Error('jl_after_sale_message_empty', '消息内容不能为空。');
    $visibility = in_array($visibility,['both','admin'],true) ? $visibility : 'both';
    global $wpdb;
    $ok = $wpdb->insert(jl_db_table('after_sale_messages'), [
        'after_sale_id'=>$after_sale_id,'user_id'=>$user_id,'visibility'=>$visibility,'message'=>$message,
        'attachment_ids'=>jl_json_encode($attachments),'created_at'=>jl_now_mysql(),
    ], ['%d','%d','%s','%s','%s','%s']);
    if (!$ok) return new WP_Error('jl_after_sale_message_failed','售后消息发送失败。');
    $row = ['id'=>(int)$wpdb->insert_id,'after_sale_id'=>$after_sale_id,'user_id'=>$user_id,'message'=>$message,'attachment_ids'=>$attachments,'created_at'=>jl_now_mysql()];
    if ($notify) {
        $target = (int)$sale['user_id'] === $user_id ? 0 : (int)$sale['user_id'];
        if ($target > 0) jl_add_notification($target,'after_sale_message','售后单有新回复','售后单 #' . $after_sale_id . ' 收到新消息。','after_sale',$after_sale_id,$user_id);
    }
    do_action('jl_after_sale_message_added',$after_sale_id,$row);
    return $row;
}

function jl_get_after_sale_messages(int $after_sale_id, int $viewer_id): array
{
    $sale = jl_get_after_sale($after_sale_id);
    if (!$sale || !jl_user_can_view_after_sale($sale,$viewer_id)) return [];
    global $wpdb;
    $where = user_can($viewer_id,'manage_options') ? '' : " AND visibility='both'";
    $rows = $wpdb->get_results($wpdb->prepare('SELECT * FROM ' . jl_db_table('after_sale_messages') . " WHERE after_sale_id=%d{$where} ORDER BY id ASC",$after_sale_id),ARRAY_A);
    foreach ((array)$rows as &$row) $row['attachment_ids'] = jl_json_decode((string)($row['attachment_ids'] ?? ''));
    unset($row);
    return is_array($rows) ? $rows : [];
}

function jl_add_shipping_event(int $order_id, int $after_sale_id, string $direction, string $company, string $tracking_no, int $actor_id, string $note = ''): array|WP_Error
{
    $direction = in_array($direction,['outbound','return','replacement','repair_out','repair_return'],true) ? $direction : 'outbound';
    $company = jl_clean_text($company,80); $tracking_no = jl_clean_text($tracking_no,120);
    if ($tracking_no === '') return new WP_Error('jl_shipping_tracking','物流单号不能为空。');
    global $wpdb;
    $ok = $wpdb->insert(jl_db_table('shipping_events'), [
        'order_id'=>$order_id,'after_sale_id'=>$after_sale_id,'direction'=>$direction,'company'=>$company,
        'tracking_no'=>$tracking_no,'status'=>'shipped','note'=>sanitize_textarea_field($note),'actor_id'=>$actor_id,
        'created_at'=>jl_now_mysql(),'updated_at'=>jl_now_mysql(),
    ], ['%d','%d','%s','%s','%s','%s','%s','%d','%s','%s']);
    return $ok ? ['id'=>(int)$wpdb->insert_id,'direction'=>$direction,'company'=>$company,'tracking_no'=>$tracking_no] : new WP_Error('jl_shipping_event_failed','物流记录保存失败。');
}

function jl_get_shipping_events(int $order_id, int $after_sale_id = 0): array
{
    global $wpdb;
    $sql = 'SELECT * FROM ' . jl_db_table('shipping_events') . ' WHERE order_id=%d'; $args=[$order_id];
    if ($after_sale_id > 0) { $sql .= ' AND after_sale_id=%d'; $args[]=$after_sale_id; }
    $sql .= ' ORDER BY id ASC';
    $rows = $wpdb->get_results($wpdb->prepare($sql,...$args),ARRAY_A);
    return is_array($rows) ? $rows : [];
}

function jl_update_shipping(int $order_id, string $company, string $tracking_no): array|WP_Error
{
    if (!jl_value_enabled(jl_get_theme_value('shop_shipping', true))) return new WP_Error('jl_shipping_disabled','物流功能已关闭。');
    if (!current_user_can('manage_options')) return new WP_Error('jl_shipping_forbidden','没有发货权限。');
    $order = jl_get_order($order_id);
    if (!$order || !in_array($order['status'],['paid','completed'],true)) return new WP_Error('jl_shipping_order','订单当前不能发货。');
    $event = jl_add_shipping_event($order_id,0,'outbound',$company,$tracking_no,get_current_user_id());
    if (is_wp_error($event)) return $event;
    global $wpdb; $extra=(array)$order['extra'];
    $extra['shipping_status']='shipped'; $extra['shipping_company']=$event['company']; $extra['tracking_no']=$event['tracking_no']; $extra['shipped_at']=jl_now_mysql();
    $wpdb->update(jl_db_table('orders'),['extra'=>jl_json_encode($extra)],['id'=>$order_id],['%s'],['%d']);
    jl_add_notification((int)$order['user_id'],'order_shipped','订单已发货',$event['company'].' '.$event['tracking_no'],'order',$order_id);
    do_action('jl_order_shipped',$order_id,$extra);
    return jl_get_order($order_id) ?: $order;
}

function jl_submit_return_shipping(int $after_sale_id, int $user_id, string $company, string $tracking_no): array|WP_Error
{
    global $wpdb;
    return jl_db_transaction(static function() use ($wpdb,$after_sale_id,$user_id,$company,$tracking_no) {
        $sale = jl_get_after_sale($after_sale_id,true);
        if (!$sale || (int)$sale['user_id'] !== $user_id) return new WP_Error('jl_after_sale_forbidden','无权操作该售后单。');
        if (!in_array($sale['status'],['approved','awaiting_return'],true)) return new WP_Error('jl_after_sale_state','当前状态不能填写退货物流。');
        $event = jl_add_shipping_event((int)$sale['order_id'],$after_sale_id,'return',$company,$tracking_no,$user_id);
        if (is_wp_error($event)) return $event;
        $wpdb->update(jl_db_table('after_sales'),[
            'status'=>'return_shipped','return_company'=>$event['company'],'return_tracking'=>$event['tracking_no'],'updated_at'=>jl_now_mysql(),
        ],['id'=>$after_sale_id],['%s','%s','%s','%s'],['%d']);
        jl_add_after_sale_message($after_sale_id,$user_id,'已寄回商品：'.$event['company'].' '.$event['tracking_no'],[],'both',false);
        do_action('jl_after_sale_return_shipped',$after_sale_id,$event);
        return jl_get_after_sale($after_sale_id) ?: $sale;
    });
}

function jl_restore_order_item_quantity(array $item, int $quantity): void
{
    if ((string)$item['item_type'] !== 'product' || $quantity <= 0) return;
    $variant_id = (int)($item['extra']['variant_id'] ?? 0);
    if ($variant_id > 0) jl_restore_variant_inventory($variant_id,$quantity);
    else {
        global $wpdb; $table=jl_db_table('inventory'); $row=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE product_id=%d FOR UPDATE",(int)$item['object_id']),ARRAY_A);
        if (is_array($row)) { $restore=min($quantity,(int)$row['sold']); if($restore>0)$wpdb->query($wpdb->prepare("UPDATE {$table} SET sold=sold-%d,version=version+1,updated_at=%s WHERE product_id=%d",$restore,jl_now_mysql(),(int)$item['object_id'])); }
    }
}

function jl_execute_after_sale_refund(int $after_sale_id, string $admin_note = ''): array|WP_Error
{
    global $wpdb;
    return jl_db_transaction(static function() use ($wpdb,$after_sale_id,$admin_note) {
        $sale = jl_get_after_sale($after_sale_id,true);
        if (!$sale) return new WP_Error('jl_after_sale_missing','售后申请不存在。');
        if (!in_array($sale['status'],['approved','returned','refund_processing'],true)) return new WP_Error('jl_after_sale_state','当前售后状态不能退款。');
        $order = jl_get_order((int)$sale['order_id'],true);
        if (!$order || !in_array($order['status'],['paid','completed','refunding'],true)) return new WP_Error('jl_not_refundable','订单当前不能退款。');
        $allocations = jl_get_after_sale_allocations($after_sale_id);
        $amount = jl_money($sale['requested_amount']); $points = array_sum(array_map(static fn(array $a):int=>(int)$a['points_amount'],$allocations));
        if ($order['pay_method'] === 'balance') {
            $credit = jl_adjust_account((int)$order['user_id'],'balance',$amount,'partial_refund',$after_sale_id,'after-sale:balance:'.$after_sale_id,'售后退款 '.$order['order_no']);
            if (is_wp_error($credit)) return $credit;
        } elseif ($order['pay_method'] === 'points') {
            $credit = jl_adjust_account((int)$order['user_id'],'points',$points,'partial_refund',$after_sale_id,'after-sale:points:'.$after_sale_id,'售后积分退款 '.$order['order_no']);
            if (is_wp_error($credit)) return $credit;
        } else {
            $external = apply_filters('jl_external_partial_refund',new WP_Error('jl_gateway_partial_refund_missing','支付渠道尚未配置部分退款。'),$order,$sale,$amount);
            if (is_wp_error($external)) return $external;
        }
        $items_by_id=[]; foreach(jl_get_order_items((int)$order['id']) as $item)$items_by_id[(int)$item['id']]=$item;
        foreach ($allocations as $allocation) {
            $item=$items_by_id[(int)$allocation['order_item_id']]??null;
            if($item)jl_restore_order_item_quantity($item,(int)$allocation['quantity']);
        }
        $wpdb->update(jl_db_table('refund_allocations'),['status'=>'refunded','updated_at'=>jl_now_mysql()],['after_sale_id'=>$after_sale_id],['%s','%s'],['%d']);
        $wpdb->update(jl_db_table('after_sales'),[
            'status'=>'completed','approved_amount'=>$amount,'resolution'=>'refund','admin_note'=>sanitize_textarea_field($admin_note),
            'processed_at'=>jl_now_mysql(),'updated_at'=>jl_now_mysql(),
        ],['id'=>$after_sale_id],['%s','%s','%s','%s','%s','%s'],['%d']);
        $sum = (float)$wpdb->get_var($wpdb->prepare("SELECT COALESCE(SUM(approved_amount),0) FROM ".jl_db_table('after_sales')." WHERE order_id=%d AND status='completed' AND resolution='refund'",(int)$order['id']));
        $extra=(array)$order['extra']; $extra['refunded_amount']=jl_money($sum); $extra['partially_refunded']=$sum+0.001<(float)$order['total'];
        $wpdb->update(jl_db_table('orders'),['extra'=>jl_json_encode($extra)],['id'=>(int)$order['id']],['%s'],['%d']);
        if ($sum+0.001 >= (float)$order['total']) {
            jl_revoke_order_entitlements((int)$order['id']);
            if ($order['status'] !== 'refunding') { $t=jl_transition_order((int)$order['id'],'refunding'); if(is_wp_error($t))return $t; }
            $t=jl_transition_order((int)$order['id'],'refunded',['refunded_at'=>jl_now_mysql()]); if(is_wp_error($t))return $t;
        }
        jl_add_notification((int)$order['user_id'],'after_sale_refunded','售后退款已完成','已退款 '.$amount.'，售后单 #'.$after_sale_id.'。','after_sale',$after_sale_id,get_current_user_id());
        jl_add_after_sale_message($after_sale_id,get_current_user_id(),'退款已完成：'.$amount,[],'both',false);
        do_action('jl_after_sale_refunded',$after_sale_id,$order,$amount);
        return jl_get_after_sale($after_sale_id) ?: $sale;
    });
}

function jl_create_replacement_order(int $after_sale_id, string $company = '', string $tracking_no = ''): array|WP_Error
{
    global $wpdb;
    return jl_db_transaction(static function() use ($wpdb,$after_sale_id,$company,$tracking_no) {
        $sale=jl_get_after_sale($after_sale_id,true);
        if(!$sale||!in_array($sale['status'],['approved','returned','replacement_processing'],true))return new WP_Error('jl_after_sale_state','当前售后状态不能补发。');
        $source=jl_get_order((int)$sale['order_id'],true); if(!$source)return new WP_Error('jl_order_not_found','原订单不存在。');
        $by_id=[];foreach(jl_get_order_items((int)$source['id']) as $item)$by_id[(int)$item['id']]=$item;
        $allocations=jl_get_after_sale_allocations($after_sale_id);$rows=[];
        foreach($allocations as $allocation){$item=$by_id[(int)$allocation['order_item_id']]??null;if(!$item||$item['item_type']!=='product')continue;$variant=(int)($item['extra']['variant_id']??0);$reserve=$variant>0?jl_reserve_variant_inventory($variant,(int)$item['object_id'],(int)$allocation['quantity']):jl_reserve_inventory((int)$item['object_id'],(int)$allocation['quantity']);if(is_wp_error($reserve))return $reserve;$rows[]=[$item,$allocation];}
        if(!$rows)return new WP_Error('jl_replacement_items','没有可补发商品。');
        $order_no=jl_order_no();$now=jl_now_mysql();
        $wpdb->insert(jl_db_table('orders'),[
            'order_no'=>$order_no,'user_id'=>(int)$source['user_id'],'order_type'=>'replacement','status'=>'pending','currency'=>(string)$source['currency'],
            'subtotal'=>'0.00','discount'=>'0.00','total'=>'0.00','points_total'=>0,'subject'=>'售后补发 #'.$after_sale_id,
            'object_type'=>'replacement','object_id'=>$after_sale_id,'extra'=>jl_json_encode(['source_order_id'=>(int)$source['id'],'after_sale_id'=>$after_sale_id]),
            'created_at'=>$now,'expires_at'=>gmdate('Y-m-d H:i:s',time()+DAY_IN_SECONDS),
        ],['%s','%d','%s','%s','%s','%s','%s','%s','%d','%s','%s','%d','%s','%s','%s']);
        $replacement_id=(int)$wpdb->insert_id;
        foreach($rows as [$item,$allocation])$wpdb->insert(jl_db_table('order_items'),[
            'order_id'=>$replacement_id,'item_type'=>'product','object_id'=>(int)$item['object_id'],'title'=>(string)$item['title'],
            'quantity'=>(int)$allocation['quantity'],'unit_price'=>'0.00','points_price'=>0,'total'=>'0.00','extra'=>jl_json_encode(array_merge((array)$item['extra'],['replacement_for_item'=>(int)$item['id']])),
        ],['%d','%s','%d','%s','%d','%s','%d','%s','%s']);
        $paid=jl_mark_order_paid_locked($replacement_id,'replacement','after-sale-'.$after_sale_id);if(is_wp_error($paid))return $paid;
        $wpdb->update(jl_db_table('refund_allocations'),['status'=>'replaced','updated_at'=>jl_now_mysql()],['after_sale_id'=>$after_sale_id],['%s','%s'],['%d']);
        $status=$tracking_no!==''?'replacement_shipped':'replacement_processing';
        $wpdb->update(jl_db_table('after_sales'),['status'=>$status,'replacement_order_id'=>$replacement_id,'resolution'=>'replacement','updated_at'=>jl_now_mysql()],['id'=>$after_sale_id],['%s','%d','%s','%s'],['%d']);
        if($tracking_no!=='')jl_add_shipping_event($replacement_id,$after_sale_id,'replacement',$company,$tracking_no,get_current_user_id());
        jl_add_notification((int)$source['user_id'],'after_sale_replacement','售后商品已补发','补发订单 '.$order_no.($tracking_no!==''?'，物流 '.$company.' '.$tracking_no:''),'after_sale',$after_sale_id,get_current_user_id());
        jl_add_after_sale_message($after_sale_id,get_current_user_id(),'已创建补发订单 '.$order_no.($tracking_no!==''?'，物流 '.$company.' '.$tracking_no:''),[],'both',false);
        do_action('jl_after_sale_replacement_created',$after_sale_id,$paid);
        return $paid;
    });
}

function jl_get_user_after_sales(int $user_id, int $limit = 50): array
{
    global $wpdb; $limit=max(1,min(100,$limit));
    $rows=$wpdb->get_results($wpdb->prepare('SELECT * FROM '.jl_db_table('after_sales').' WHERE user_id=%d ORDER BY id DESC LIMIT %d',$user_id,$limit),ARRAY_A);
    foreach((array)$rows as &$row){$row['items']=jl_json_decode((string)($row['items']??''));$row['evidence_ids']=jl_json_decode((string)($row['evidence_ids']??''));}unset($row);
    return is_array($rows)?$rows:[];
}

function jl_process_after_sale(int $after_sale_id, string $decision, string $admin_note = ''): array|WP_Error
{
    if(!current_user_can('manage_options'))return new WP_Error('jl_after_sale_forbidden','没有售后处理权限。');
    if($decision==='refund')return jl_execute_after_sale_refund($after_sale_id,$admin_note);
    if($decision==='replace')return jl_create_replacement_order($after_sale_id);
    $map=[
        'requested'=>['approve'=>'approved','reject'=>'rejected'],
        'approved'=>['await_return'=>'awaiting_return','complete'=>'completed','reject'=>'rejected'],
        'awaiting_return'=>['reject'=>'rejected'],
        'return_shipped'=>['receive_return'=>'returned','reject'=>'rejected'],
        'returned'=>['complete'=>'completed'],
        'replacement_processing'=>['complete'=>'completed'],
        'replacement_shipped'=>['complete'=>'completed'],
    ];
    global $wpdb;
    return jl_db_transaction(static function() use($wpdb,$after_sale_id,$decision,$admin_note,$map){
        $sale=jl_get_after_sale($after_sale_id,true);if(!$sale)return new WP_Error('jl_after_sale_missing','售后申请不存在。');
        $next=$map[$sale['status']][$decision]??'';if($next==='')return new WP_Error('jl_after_sale_state','当前售后状态不能执行该操作。');
        $resolution=$next==='completed'?(string)($sale['resolution']?:$sale['type']):(string)$sale['resolution'];
        $updated=$wpdb->update(jl_db_table('after_sales'),[
            'status'=>$next,'resolution'=>$resolution,'admin_note'=>sanitize_textarea_field($admin_note),'processed_at'=>in_array($next,['completed','rejected'],true)?jl_now_mysql():null,'updated_at'=>jl_now_mysql(),
        ],['id'=>$after_sale_id,'status'=>$sale['status']],['%s','%s','%s','%s','%s'],['%d','%s']);
        if($updated!==1)return new WP_Error('jl_after_sale_race','售后状态已变化，请刷新后重试。');
        if($next==='rejected')$wpdb->update(jl_db_table('refund_allocations'),['status'=>'rejected','updated_at'=>jl_now_mysql()],['after_sale_id'=>$after_sale_id],['%s','%s'],['%d']);
        jl_add_notification((int)$sale['user_id'],'after_sale_'.$next,'售后状态更新','售后单 #'.$after_sale_id.' 已变更为 '.$next.'。','after_sale',$after_sale_id,get_current_user_id());
        jl_add_after_sale_message($after_sale_id,get_current_user_id(),$admin_note!==''?$admin_note:'售后状态已更新为 '.$next,[],'both',false);
        do_action('jl_after_sale_processed',$after_sale_id,$next,$sale);
        return jl_get_after_sale($after_sale_id)?:$sale;
    });
}

add_action('wp_ajax_jl_request_after_sale', static function():void {
    jl_verify_ajax_nonce();jl_require_login_json();
    $result=jl_create_after_sale((int)($_POST['order_id']??0),get_current_user_id(),sanitize_key((string)($_POST['type']??'refund')),sanitize_textarea_field((string)wp_unslash($_POST['reason']??'')),(array)($_POST['items']??[]),(array)($_POST['evidence_ids']??[]));
    jl_send_result($result,'售后申请已提交。');
});
add_action('wp_ajax_jl_after_sale_message',static function():void{jl_verify_ajax_nonce();jl_require_login_json();jl_send_result(jl_add_after_sale_message((int)($_POST['after_sale_id']??0),get_current_user_id(),sanitize_textarea_field((string)wp_unslash($_POST['message']??'')),(array)($_POST['attachment_ids']??[])),'消息已发送。');});
add_action('wp_ajax_jl_after_sale_return',static function():void{jl_verify_ajax_nonce();jl_require_login_json();jl_send_result(jl_submit_return_shipping((int)($_POST['after_sale_id']??0),get_current_user_id(),(string)($_POST['company']??''),(string)($_POST['tracking_no']??'')),'退货物流已提交。');});

add_action('jl_order_status_changed',static function(array $old,array $new,string $status):void{if($status!=='closed'||empty($old['extra']['coupon_id']))return;global $wpdb;$wpdb->delete(jl_db_table('coupon_usages'),['coupon_id'=>(int)$old['extra']['coupon_id'],'order_id'=>(int)$old['id']],['%d','%d']);},20,3);
