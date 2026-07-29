<?php
/**
 * Orders, state transitions, payment methods, entitlements, and refunds.
 */

defined('ABSPATH') || exit;

function jl_order_allowed_transition(string $from, string $to): bool
{
    $map = [
        'pending' => ['paid', 'closed'],
        'paid' => ['refunding', 'refunded', 'completed'],
        'completed' => ['refunding', 'refunded'],
        'refunding' => ['refunded', 'paid', 'completed'],
        'closed' => [],
        'refunded' => [],
    ];
    return in_array($to, $map[$from] ?? [], true);
}

function jl_get_order(int|string $identifier, bool $for_update = false): array|null
{
    global $wpdb;
    $table = jl_db_table('orders');
    $lock = $for_update ? ' FOR UPDATE' : '';
    if (is_numeric($identifier)) {
        $sql = $wpdb->prepare("SELECT * FROM {$table} WHERE id=%d LIMIT 1{$lock}", (int) $identifier);
    } else {
        $sql = $wpdb->prepare("SELECT * FROM {$table} WHERE order_no=%s LIMIT 1{$lock}", (string) $identifier);
    }
    $row = $wpdb->get_row($sql, ARRAY_A);
    if (!is_array($row)) {
        return null;
    }
    $row['extra'] = jl_json_decode((string) ($row['extra'] ?? ''));
    return $row;
}

function jl_get_order_items(int $order_id): array
{
    global $wpdb;
    $table = jl_db_table('order_items');
    $rows = $wpdb->get_results($wpdb->prepare(
        "SELECT * FROM {$table} WHERE order_id=%d ORDER BY id ASC",
        $order_id
    ), ARRAY_A);
    if (!is_array($rows)) {
        return [];
    }
    foreach ($rows as &$row) {
        $row['extra'] = jl_json_decode((string) ($row['extra'] ?? ''));
    }
    unset($row);
    return $rows;
}

function jl_get_user_orders(int $user_id, int $limit = 30): array
{
    global $wpdb;
    $table = jl_db_table('orders');
    $limit = max(1, min(100, $limit));
    $rows = $wpdb->get_results($wpdb->prepare(
        "SELECT * FROM {$table} WHERE user_id=%d ORDER BY id DESC LIMIT %d",
        $user_id,
        $limit
    ), ARRAY_A);
    if (!is_array($rows)) return [];
    foreach ($rows as &$row) $row['extra'] = jl_json_decode((string) ($row['extra'] ?? ''));
    unset($row);
    return $rows;
}

function jl_resolve_object_price(string $object_type, int $object_id, int $user_id, array $item_extra = []): array|WP_Error
{
    if ($object_type === 'membership') {
        $plan = $object_id === 2 ? 'permanent' : 'annual';
        return [
            'title' => jl_membership_label($plan),
            'price' => jl_membership_plan_price($plan),
            'points' => 0,
            'extra' => ['plan' => $plan, 'days' => $plan === 'annual' ? 365 : 0],
        ];
    }

    if ($object_type === 'product' && !empty($item_extra['variant_id'])) {
        $variant = jl_variant_price((int) $item_extra['variant_id'], $user_id);
        if (!is_wp_error($variant)) return $variant;
        return $variant;
    }

    $post = get_post($object_id);
    if (!$post || !in_array($post->post_type, ['post', 'page', 'forum_post', 'shop_product'], true)) {
        return new WP_Error('jl_object_not_found', '内容或商品不存在。');
    }

    $membership = jl_get_membership($user_id);
    $normal = (float) jl_get_first_post_meta($object_id, ['_jl_price', 'zibpay_price', 'pay_price', 'shop_price', 'price'], 0);
    $annual = jl_get_first_post_meta($object_id, ['_jl_annual_price', 'vip_1_price', 'vip_price'], '');
    $permanent = jl_get_first_post_meta($object_id, ['_jl_permanent_price', 'vip_2_price'], '');
    $points = max(0, (int) jl_get_first_post_meta($object_id, ['_jl_points_price', 'points_price'], 0));

    $price = $normal;
    if ($membership['type'] === 'permanent' && $permanent !== '' && is_numeric($permanent)) {
        $price = (float) $permanent;
    } elseif ($membership['type'] === 'annual' && $annual !== '' && is_numeric($annual)) {
        $price = (float) $annual;
    }

    return [
        'title' => get_the_title($object_id),
        'price' => jl_money(max(0, $price)),
        'points' => $points,
        'extra' => ['post_type' => $post->post_type],
    ];
}

/**
 * @param array<int,array{object_type:string,object_id:int,quantity?:int,extra?:array}> $items
 */
function jl_create_order(int $user_id, string $order_type, array $items, array $extra = []): array|WP_Error
{
    if ($user_id <= 0 || !$items) {
        return new WP_Error('jl_invalid_order', '订单参数不完整。');
    }

    global $wpdb;
    $orders = jl_db_table('orders');
    $order_items = jl_db_table('order_items');
    $expiry_minutes = max(5, min(1440, (int) jl_get_setting('order_expiry_minutes', 30)));

    return jl_db_transaction(static function () use ($wpdb, $orders, $order_items, $user_id, $order_type, $items, $extra, $expiry_minutes) {
        $resolved = [];
        $subtotal = 0.0;
        $points_total = 0;

        foreach ($items as $item) {
            $object_type = jl_clean_text($item['object_type'] ?? '', 40);
            $object_id = max(0, (int) ($item['object_id'] ?? 0));
            $quantity = max(1, min(999, (int) ($item['quantity'] ?? 1)));
            $item_extra = (array) ($item['extra'] ?? []);
            $pricing = jl_resolve_object_price($object_type, $object_id, $user_id, $item_extra);
            if (is_wp_error($pricing)) {
                return $pricing;
            }

            if ($object_type === 'product') {
                $variant_id = (int) ($item_extra['variant_id'] ?? 0);
                $reservation = $variant_id > 0
                    ? jl_reserve_variant_inventory($variant_id, $object_id, $quantity)
                    : jl_reserve_inventory($object_id, $quantity);
                if (is_wp_error($reservation)) return $reservation;
            }

            $unit_price = (float) $pricing['price'];
            $subtotal += $unit_price * $quantity;
            $points_total += (int) $pricing['points'] * $quantity;
            $resolved[] = [
                'item_type' => $object_type,
                'object_id' => $object_id,
                'title' => $pricing['title'],
                'quantity' => $quantity,
                'unit_price' => jl_money($unit_price),
                'points_price' => (int) $pricing['points'],
                'total' => jl_money($unit_price * $quantity),
                'extra' => array_merge((array) $pricing['extra'], $item_extra),
            ];
        }

        $shipping = max(0, (float) ($extra['shipping_fee'] ?? 0));
        $coupon_result = null;
        if (!empty($extra['coupon_code']) && function_exists('jl_validate_coupon')) {
            $coupon_result = jl_validate_coupon((string) $extra['coupon_code'], $user_id, $subtotal + $shipping, true);
            if (is_wp_error($coupon_result)) return $coupon_result;
            $extra['coupon_code'] = (string) $coupon_result['coupon']['code'];
            $extra['coupon_id'] = (int) $coupon_result['coupon']['id'];
            $extra['coupon_discount'] = (string) $coupon_result['discount'];
        }
        $requested_discount = $coupon_result ? (float) $coupon_result['discount'] : (float) ($extra['discount'] ?? 0);
        $discount = max(0, min($subtotal + $shipping, $requested_discount));
        $total = max(0, $subtotal + $shipping - $discount);
        $subject = count($resolved) === 1 ? $resolved[0]['title'] : '合并订单（' . count($resolved) . '项）';
        $order_no = jl_order_no();
        $now = jl_now_mysql();
        $expires_at = gmdate('Y-m-d H:i:s', time() + $expiry_minutes * MINUTE_IN_SECONDS);
        $first = $resolved[0];
        $currency_snapshot = function_exists('jl_order_currency_snapshot') ? jl_order_currency_snapshot() : ['base_currency'=>'CNY','settlement_currency'=>'CNY','rate'=>1.0,'source'=>'base','locked_at'=>$now];
        if (!empty($currency_snapshot['error']) && is_wp_error($currency_snapshot['error'])) return $currency_snapshot['error'];
        if ((float)($currency_snapshot['rate'] ?? 0) <= 0) return new WP_Error('jl_rate_missing', '订单结算汇率不可用。');

        $ok = $wpdb->insert($orders, [
            'order_no' => $order_no,
            'user_id' => $user_id,
            'order_type' => jl_clean_text($order_type, 30),
            'status' => 'pending',
            'currency' => (string) $currency_snapshot['base_currency'],
            'settlement_currency' => (string) $currency_snapshot['settlement_currency'],
            'exchange_rate' => (string) $currency_snapshot['rate'],
            'settlement_subtotal' => jl_money(($subtotal + $shipping) * (float) $currency_snapshot['rate']),
            'settlement_discount' => jl_money($discount * (float) $currency_snapshot['rate']),
            'settlement_total' => jl_money($total * (float) $currency_snapshot['rate']),
            'rate_source' => (string) $currency_snapshot['source'],
            'rate_locked_at' => (string) $currency_snapshot['locked_at'],
            'subtotal' => jl_money($subtotal + $shipping),
            'discount' => jl_money($discount),
            'total' => jl_money($total),
            'points_total' => $points_total,
            'subject' => jl_clean_text($subject),
            'object_type' => count($resolved) === 1 ? $first['item_type'] : 'cart',
            'object_id' => count($resolved) === 1 ? $first['object_id'] : 0,
            'extra' => jl_json_encode(array_merge($extra, ['shipping_fee' => jl_money($shipping), 'currency_snapshot'=>function_exists('jl_currency_config')?jl_currency_config():['code'=>'CNY','symbol'=>'¥','rate'=>1,'position'=>'before']])),
            'created_at' => $now,
            'expires_at' => $expires_at,
        ], ['%s','%d','%s','%s','%s','%s','%s','%s','%s','%s','%s','%s','%s','%s','%s','%s','%d','%s','%s','%d','%s','%s','%s']);
        if (!$ok) {
            return new WP_Error('jl_order_insert_failed', '订单创建失败。');
        }
        $order_id = (int) $wpdb->insert_id;

        foreach ($resolved as $item) {
            $ok = $wpdb->insert($order_items, [
                'order_id' => $order_id,
                'item_type' => $item['item_type'],
                'object_id' => $item['object_id'],
                'title' => jl_clean_text($item['title']),
                'quantity' => $item['quantity'],
                'unit_price' => $item['unit_price'],
                'points_price' => $item['points_price'],
                'total' => $item['total'],
                'extra' => jl_json_encode($item['extra']),
            ], ['%d','%s','%d','%s','%d','%s','%d','%s','%s']);
            if (!$ok) {
                return new WP_Error('jl_order_item_failed', '订单明细写入失败。');
            }
        }

        if ($coupon_result && function_exists('jl_record_coupon_usage')) {
            $claimed = jl_record_coupon_usage($coupon_result['coupon'], $user_id, $order_id, jl_money($discount));
            if (is_wp_error($claimed)) return $claimed;
        }
        do_action('jl_order_created', $order_id, $order_no, $user_id, $resolved);
        return jl_get_order($order_id);
    });
}

function jl_transition_order(int $order_id, string $to, array $fields = []): array|WP_Error
{
    global $wpdb;
    $table = jl_db_table('orders');
    $order = jl_get_order($order_id, true);
    if (!$order) {
        return new WP_Error('jl_order_not_found', '订单不存在。');
    }
    if ($order['status'] === $to) {
        return $order;
    }
    if (!jl_order_allowed_transition((string) $order['status'], $to)) {
        return new WP_Error('jl_invalid_transition', '订单状态不能从 ' . $order['status'] . ' 变更为 ' . $to . '。');
    }

    $data = array_merge(['status' => $to], $fields);
    $where = ['id' => $order_id, 'status' => $order['status']];
    $updated = $wpdb->update($table, $data, $where);
    if ($updated !== 1) {
        return new WP_Error('jl_order_race', '订单状态已发生变化，请刷新后重试。');
    }
    $new = jl_get_order($order_id);
    do_action('jl_order_status_changed', $order, $new, $to);
    return $new ?: new WP_Error('jl_order_reload_failed', '订单状态更新后读取失败。');
}

function jl_order_supports_payment_method(array $order, string $method): bool
{
    $items = jl_get_order_items((int) $order['id']);
    if (!$items) {
        return false;
    }
    if ($method === 'points') {
        foreach ($items as $item) {
            if (!in_array($item['item_type'], ['content', 'forum'], true) || (int) $item['points_price'] <= 0) {
                return false;
            }
        }
        return (int) $order['points_total'] > 0;
    }
    if ($method === 'balance') {
        // A points-only order with a zero cash total may not be bypassed by
        // selecting balance through a crafted request.
        return (float) $order['total'] > 0 || (int) $order['points_total'] === 0;
    }
    return false;
}

function jl_pay_order_with_balance(int $order_id, int $user_id): array|WP_Error
{
    return jl_db_transaction(static function () use ($order_id, $user_id) {
        $order = jl_get_order($order_id, true);
        if (!$order || (int) $order['user_id'] !== $user_id) {
            return new WP_Error('jl_order_not_found', '订单不存在。');
        }
        if ($order['status'] === 'paid' || $order['status'] === 'completed') {
            return $order;
        }
        if ($order['status'] !== 'pending') {
            return new WP_Error('jl_order_not_pending', '该订单不能支付。');
        }
        if (!jl_order_supports_payment_method($order, 'balance')) {
            return new WP_Error('jl_balance_not_available', '该订单不能使用余额支付。');
        }
        if (!empty($order['expires_at']) && strtotime($order['expires_at'] . ' UTC') <= time()) {
            jl_release_order_inventory($order_id);
            return jl_transition_order($order_id, 'closed', ['closed_at' => jl_now_mysql()]);
        }

        if ((float) $order['total'] > 0) {
            $charge = jl_adjust_account(
                $user_id,
                'balance',
                -(float) $order['total'],
                'order',
                $order_id,
                'order:balance:' . $order_id,
                '支付订单 ' . $order['order_no']
            );
            if (is_wp_error($charge)) {
                return $charge;
            }
        }

        return jl_mark_order_paid_locked($order_id, 'balance', '');
    });
}

function jl_pay_order_with_points(int $order_id, int $user_id): array|WP_Error
{
    return jl_db_transaction(static function () use ($order_id, $user_id) {
        $order = jl_get_order($order_id, true);
        if (!$order || (int) $order['user_id'] !== $user_id) {
            return new WP_Error('jl_order_not_found', '订单不存在。');
        }
        if ($order['status'] === 'paid' || $order['status'] === 'completed') {
            return $order;
        }
        if ($order['status'] !== 'pending' || !jl_order_supports_payment_method($order, 'points')) {
            return new WP_Error('jl_points_not_available', '该订单不能使用积分支付。');
        }

        $charge = jl_adjust_account(
            $user_id,
            'points',
            -(int) $order['points_total'],
            'order',
            $order_id,
            'order:points:' . $order_id,
            '积分支付订单 ' . $order['order_no']
        );
        if (is_wp_error($charge)) {
            return $charge;
        }

        return jl_mark_order_paid_locked($order_id, 'points', '');
    });
}

/**
 * Signed callback for a self-hosted/custom payment collector.
 * Alipay/WeChat/PayPal adapters should call jl_mark_order_paid after their own
 * official signature verification; this endpoint does not pretend to be them.
 */
function jl_verify_custom_gateway_signature(array $payload, string $secret): bool
{
    $provided = (string) ($payload['signature'] ?? '');
    unset($payload['signature']);
    ksort($payload);
    $expected = hash_hmac('sha256', http_build_query($payload, '', '&', PHP_QUERY_RFC3986), $secret);
    return $provided !== '' && hash_equals($expected, $provided);
}

function jl_mark_order_paid(int $order_id, string $pay_method, string $provider_order_id = ''): array|WP_Error
{
    return jl_db_transaction(static fn () => jl_mark_order_paid_locked($order_id, $pay_method, $provider_order_id));
}

function jl_mark_order_paid_locked(int $order_id, string $pay_method, string $provider_order_id): array|WP_Error
{
    $order = jl_get_order($order_id, true);
    if (!$order) {
        return new WP_Error('jl_order_not_found', '订单不存在。');
    }
    if (in_array($order['status'], ['paid', 'completed'], true)) {
        return $order;
    }
    if ($order['status'] !== 'pending') {
        return new WP_Error('jl_order_not_pending', '订单不是待支付状态。');
    }

    $changed = jl_transition_order($order_id, 'paid', [
        'pay_method' => jl_clean_text($pay_method, 30),
        'provider_order_id' => jl_clean_text($provider_order_id, 120),
        'paid_at' => jl_now_mysql(),
    ]);
    if (is_wp_error($changed)) {
        return $changed;
    }

    $granted = jl_fulfill_order($changed);
    if (is_wp_error($granted)) {
        return $granted;
    }

    jl_add_notification((int) $order['user_id'], 'order_paid', '订单支付成功', '订单 ' . $order['order_no'] . ' 已支付。', 'order', $order_id);
    do_action('jl_order_paid', $changed);
    return jl_get_order($order_id) ?: $changed;
}

function jl_fulfill_order(array $order): true|WP_Error
{
    $items = jl_get_order_items((int) $order['id']);
    foreach ($items as $item) {
        $type = (string) $item['item_type'];
        $object_id = (int) $item['object_id'];
        $extra = (array) $item['extra'];

        if ($type === 'membership') {
            $plan = (string) ($extra['plan'] ?? ($object_id === 2 ? 'permanent' : 'annual'));
            $result = jl_grant_membership((int) $order['user_id'], $plan, (int) ($extra['days'] ?? 365), (int) $order['id']);
            if (is_wp_error($result)) {
                return $result;
            }
        } elseif (in_array($type, ['content', 'forum', 'product'], true)) {
            $result = jl_grant_entitlement(
                (int) $order['user_id'],
                $type,
                $object_id,
                (int) $order['id'],
                'purchase',
                null,
                ['title' => $item['title']]
            );
            if (is_wp_error($result)) {
                return $result;
            }
        }

        if ($type === 'product') {
            $variant_id = (int) ($extra['variant_id'] ?? 0);
            $result = $variant_id > 0
                ? jl_commit_variant_inventory($variant_id, (int) $item['quantity'])
                : jl_commit_inventory_sale($object_id, (int) $item['quantity']);
            if (is_wp_error($result)) return $result;
        }
        if ($type === 'product' && function_exists('jl_fulfill_product_delivery')) {
            $delivery = jl_fulfill_product_delivery($order, $item);
            if (is_wp_error($delivery)) {
                return $delivery;
            }
        }
    }
    return true;
}

function jl_close_order(int $order_id, int $actor_user_id = 0): array|WP_Error
{
    return jl_db_transaction(static function () use ($order_id, $actor_user_id) {
        $order = jl_get_order($order_id, true);
        if (!$order) {
            return new WP_Error('jl_order_not_found', '订单不存在。');
        }
        if ($actor_user_id > 0 && (int) $order['user_id'] !== $actor_user_id && !current_user_can('manage_options')) {
            return new WP_Error('jl_forbidden', '无权关闭该订单。');
        }
        if ($order['status'] === 'closed') {
            return $order;
        }
        if ($order['status'] !== 'pending') {
            return new WP_Error('jl_order_not_pending', '只有待支付订单可以关闭。');
        }
        $released = jl_release_order_inventory($order_id);
        if (is_wp_error($released)) {
            return $released;
        }
        return jl_transition_order($order_id, 'closed', ['closed_at' => jl_now_mysql()]);
    });
}

function jl_close_expired_orders(): void
{
    global $wpdb;
    $table = jl_db_table('orders');
    $ids = $wpdb->get_col($wpdb->prepare(
        "SELECT id FROM {$table} WHERE status='pending' AND expires_at IS NOT NULL AND expires_at<%s ORDER BY id ASC LIMIT 100",
        jl_now_mysql()
    ));
    foreach ((array) $ids as $id) {
        jl_close_order((int) $id);
    }
}

function jl_request_refund(int $order_id, int $user_id, string $reason): array|WP_Error
{
    global $wpdb;
    $table = jl_db_table('refunds');
    $order = jl_get_order($order_id);
    if (!$order || (int) $order['user_id'] !== $user_id) {
        return new WP_Error('jl_order_not_found', '订单不存在。');
    }
    if (!in_array($order['status'], ['paid', 'completed'], true)) {
        return new WP_Error('jl_not_refundable', '当前订单状态不支持退款。');
    }
    $window_days = max(0, (int) jl_get_setting('refund_window_days', 7));
    if ($window_days > 0 && !empty($order['paid_at']) && strtotime($order['paid_at'] . ' UTC') < time() - $window_days * DAY_IN_SECONDS) {
        return new WP_Error('jl_refund_window_closed', '已超过退款申请期限。');
    }

    $existing = $wpdb->get_row($wpdb->prepare(
        "SELECT * FROM {$table} WHERE order_id=%d AND status IN ('requested','approved','processing') ORDER BY id DESC LIMIT 1",
        $order_id
    ), ARRAY_A);
    if (is_array($existing)) {
        return $existing;
    }

    $ok = $wpdb->insert($table, [
        'order_id' => $order_id,
        'user_id' => $user_id,
        'status' => 'requested',
        'amount' => $order['total'],
        'reason' => sanitize_textarea_field($reason),
        'created_at' => jl_now_mysql(),
    ], ['%d','%d','%s','%s','%s','%s']);
    if (!$ok) {
        return new WP_Error('jl_refund_request_failed', '退款申请提交失败。');
    }
    $refund_id = (int) $wpdb->insert_id;
    do_action('jl_refund_requested', $refund_id, $order);
    return $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE id=%d", $refund_id), ARRAY_A) ?: [];
}

function jl_finalize_external_refund(int $refund_id, string $provider_refund_id = '', array $provider_payload = []): array|WP_Error
{
    global $wpdb;
    $table = jl_db_table('refunds');
    return jl_db_transaction(static function () use ($wpdb, $table, $refund_id, $provider_refund_id, $provider_payload) {
        $refund = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE id=%d FOR UPDATE", $refund_id), ARRAY_A);
        if (!is_array($refund)) return new WP_Error('jl_refund_not_found', '退款申请不存在。');
        if ($refund['status'] === 'refunded') return $refund;
        if (!in_array($refund['status'], ['requested','approved','processing'], true)) return new WP_Error('jl_refund_state', '退款当前状态不能完成。');
        $order = jl_get_order((int) $refund['order_id'], true);
        if (!$order) return new WP_Error('jl_order_not_found', '关联订单不存在。');
        if (!in_array($order['status'], ['paid','completed','refunding'], true)) return new WP_Error('jl_not_refundable', '订单当前不能完成退款。');
        if ($order['status'] !== 'refunding') {
            $transition = jl_transition_order((int) $order['id'], 'refunding');
            if (is_wp_error($transition)) return $transition;
        }
        jl_revoke_order_entitlements((int) $order['id']);
        jl_restore_order_inventory((int) $order['id']);
        $transition = jl_transition_order((int) $order['id'], 'refunded', ['refunded_at' => jl_now_mysql()]);
        if (is_wp_error($transition)) return $transition;
        $wpdb->update($table, [
            'status'=>'refunded',
            'provider_refund_id'=>jl_clean_text($provider_refund_id ?: (string)($refund['provider_refund_id'] ?? ''), 191),
            'provider_payload'=>jl_json_encode($provider_payload ?: jl_json_decode((string)($refund['provider_payload'] ?? ''))),
            'processed_at'=>jl_now_mysql(),
        ], ['id'=>$refund_id]);
        jl_add_notification((int) $refund['user_id'], 'refund_completed', '退款已完成', '订单 ' . $order['order_no'] . ' 已退款。', 'order', (int) $order['id']);
        do_action('jl_order_refunded', $order, $refund);
        return array_merge($refund, ['status'=>'refunded','provider_refund_id'=>$provider_refund_id]);
    });
}

function jl_get_refund_by_provider(string $provider, string $provider_refund_id): ?array
{
    global $wpdb;
    $row = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . jl_db_table('refunds') . ' WHERE provider=%s AND provider_refund_id=%s ORDER BY id DESC LIMIT 1', $provider, $provider_refund_id), ARRAY_A);
    return is_array($row) ? $row : null;
}

function jl_process_refund(int $refund_id, string $decision, string $admin_note = ''): array|WP_Error
{
    if (!current_user_can('manage_options')) {
        return new WP_Error('jl_forbidden', '没有退款处理权限。');
    }
    if (!in_array($decision, ['approve', 'reject'], true)) {
        return new WP_Error('jl_invalid_decision', '退款处理决定无效。');
    }

    global $wpdb;
    $table = jl_db_table('refunds');
    return jl_db_transaction(static function () use ($wpdb, $table, $refund_id, $decision, $admin_note) {
        $refund = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE id=%d FOR UPDATE", $refund_id), ARRAY_A);
        if (!is_array($refund)) {
            return new WP_Error('jl_refund_not_found', '退款申请不存在。');
        }
        if ($refund['status'] !== 'requested') {
            return new WP_Error('jl_refund_processed', '该退款申请已处理。');
        }
        $order = jl_get_order((int) $refund['order_id'], true);
        if (!$order) {
            return new WP_Error('jl_order_not_found', '关联订单不存在。');
        }

        if ($decision === 'reject') {
            $wpdb->update($table, [
                'status' => 'rejected',
                'admin_note' => sanitize_textarea_field($admin_note),
                'processed_at' => jl_now_mysql(),
            ], ['id' => $refund_id]);
            jl_add_notification((int) $refund['user_id'], 'refund_rejected', '退款申请未通过', $admin_note ?: '管理员未批准该退款申请。', 'order', (int) $order['id']);
            return array_merge($refund, ['status' => 'rejected']);
        }

        if (!in_array($order['status'], ['paid', 'completed', 'refunding'], true)) {
            return new WP_Error('jl_not_refundable', '订单当前不能退款。');
        }
        if ($order['status'] !== 'refunding') {
            $transition = jl_transition_order((int) $order['id'], 'refunding');
            if (is_wp_error($transition)) {
                return $transition;
            }
        }

        // Balance/points payments can be refunded automatically. External
        // gateways require a provider adapter through this filter.
        if ($order['pay_method'] === 'balance') {
            $credit = jl_adjust_account(
                (int) $order['user_id'],
                'balance',
                $refund['amount'],
                'refund',
                $refund_id,
                'refund:balance:' . $refund_id,
                '订单退款 ' . $order['order_no']
            );
            if (is_wp_error($credit)) {
                return $credit;
            }
        } elseif ($order['pay_method'] === 'points') {
            $credit = jl_adjust_account(
                (int) $order['user_id'],
                'points',
                (int) $order['points_total'],
                'refund',
                $refund_id,
                'refund:points:' . $refund_id,
                '积分订单退款 ' . $order['order_no']
            );
            if (is_wp_error($credit)) {
                return $credit;
            }
        } else {
            $external = apply_filters('jl_external_refund', new WP_Error('jl_gateway_refund_missing', '外部支付渠道尚未配置退款适配器。'), $order, $refund);
            if (is_wp_error($external)) return $external;
            if (is_array($external) && !empty($external['pending'])) {
                $wpdb->update($table, [
                    'status'=>'processing',
                    'provider'=>(string)$order['pay_method'],
                    'provider_refund_id'=>jl_clean_text((string)($external['provider_refund_id'] ?? ''),191),
                    'provider_payload'=>jl_json_encode((array)($external['payload'] ?? [])),
                    'admin_note'=>sanitize_textarea_field($admin_note),
                ], ['id'=>$refund_id]);
                jl_add_notification((int)$refund['user_id'],'refund_processing','退款处理中','订单 '.$order['order_no'].' 已提交到支付渠道，等待渠道确认。','order',(int)$order['id']);
                do_action('jl_external_refund_processing',$refund_id,$order,$external);
                return array_merge($refund,['status'=>'processing','provider_refund_id'=>(string)($external['provider_refund_id']??'')]);
            }
        }

        jl_revoke_order_entitlements((int) $order['id']);
        jl_restore_order_inventory((int) $order['id']);
        $transition = jl_transition_order((int) $order['id'], 'refunded', ['refunded_at' => jl_now_mysql()]);
        if (is_wp_error($transition)) {
            return $transition;
        }
        $wpdb->update($table, [
            'status' => 'refunded',
            'admin_note' => sanitize_textarea_field($admin_note),
            'provider' => in_array($order['pay_method'], ['balance','points'], true) ? '' : (string)$order['pay_method'],
            'processed_at' => jl_now_mysql(),
        ], ['id' => $refund_id]);
        jl_add_notification((int) $refund['user_id'], 'refund_completed', '退款已完成', '订单 ' . $order['order_no'] . ' 已退款。', 'order', (int) $order['id']);
        do_action('jl_order_refunded', $order, $refund);
        return array_merge($refund, ['status' => 'refunded']);
    });
}
