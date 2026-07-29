<?php
/**
 * Front-end AJAX and callback endpoints.
 */

defined('ABSPATH') || exit;

function jl_send_result(mixed $result, string $success_message = '操作成功。', int $success_status = 200): never
{
    if (is_wp_error($result)) {
        wp_send_json_error([
            'code' => $result->get_error_code(),
            'message' => $result->get_error_message(),
        ], 400);
    }
    wp_send_json_success(['message' => $success_message, 'data' => $result], $success_status);
}

add_action('wp_ajax_jl_daily_signin', static function (): void {
    jl_verify_ajax_nonce();
    jl_require_login_json();
    jl_send_result(jl_daily_signin(get_current_user_id()), '签到成功。');
});

add_action('wp_ajax_jl_create_and_pay_order', static function (): void {
    jl_verify_ajax_nonce();
    jl_require_login_json();

    $object_type = jl_clean_text($_POST['object_type'] ?? '', 40);
    $object_id = max(0, (int) ($_POST['object_id'] ?? 0));
    $pay_method = jl_clean_text($_POST['pay_method'] ?? 'balance', 30);
    $variant_id = max(0, (int) ($_POST['variant_id'] ?? 0));
    if (!in_array($object_type, ['content', 'forum', 'product', 'membership'], true)) {
        wp_send_json_error(['message' => '订单对象无效。'], 400);
    }
    if (!array_key_exists($pay_method, jl_payment_method_choices(true))) {
        wp_send_json_error(['message' => '支付方式无效或尚未启用。'], 400);
    }

    $user_id = get_current_user_id();
    if ($object_type === 'product' && function_exists('jl_product_delivery_config') && jl_product_delivery_config($object_id)['email_mode'] === 'required') {
        wp_send_json_error(['message' => '该商品要求填写发货邮箱，请加入购物车后结算。'], 400);
    }
    if (in_array($object_type, ['content', 'forum'], true) && jl_user_can_access($object_id, $user_id)) {
        wp_send_json_error(['message' => '你已经拥有该内容的访问权限。'], 409);
    }
    if ($object_type === 'membership' && $object_id === 1 && jl_get_membership($user_id)['type'] === 'permanent') {
        wp_send_json_error(['message' => '永久会员无需再购买年费会员。'], 409);
    }
    $order_type = $object_type === 'membership' ? 'membership' : ($object_type === 'product' ? 'product' : 'content');
    $order = jl_create_order($user_id, $order_type, [[
        'object_type' => $object_type,
        'object_id' => $object_id,
        'quantity' => max(1, (int) ($_POST['quantity'] ?? 1)),
        'extra' => $object_type === 'product' ? ['variant_id'=>$variant_id] : [],
    ]]);
    if (is_wp_error($order)) {
        jl_send_result($order);
    }

    if (jl_is_external_payment_method($pay_method)) {
        $payment = jl_gateway_start_payment((int) $order['id'], $user_id, $pay_method);
        jl_send_result(is_wp_error($payment) ? $payment : ['order'=>$order,'payment'=>$payment], '订单已创建，请完成外部支付。');
    }
    $paid = $pay_method === 'points'
        ? jl_pay_order_with_points((int) $order['id'], $user_id)
        : jl_pay_order_with_balance((int) $order['id'], $user_id);
    jl_send_result($paid, '支付成功，权益已经生效。');
});

add_action('wp_ajax_jl_pay_existing_order', static function (): void {
    jl_verify_ajax_nonce();
    jl_require_login_json();
    $order_id = max(0, (int) ($_POST['order_id'] ?? 0));
    $method = jl_clean_text($_POST['pay_method'] ?? 'balance', 30);
    if (!array_key_exists($method, jl_payment_method_choices(true))) {
        wp_send_json_error(['message'=>'支付方式无效或尚未启用。'], 400);
    }
    if (jl_is_external_payment_method($method)) {
        $payment = jl_gateway_start_payment($order_id, get_current_user_id(), $method);
        jl_send_result($payment, '支付请求已创建。');
    }
    $result = $method === 'points'
        ? jl_pay_order_with_points($order_id, get_current_user_id())
        : jl_pay_order_with_balance($order_id, get_current_user_id());
    jl_send_result($result, '订单支付成功。');
});

add_action('wp_ajax_jl_order_status', static function (): void {
    jl_verify_ajax_nonce();
    jl_require_login_json();
    $order = jl_get_order(max(0, (int) ($_POST['order_id'] ?? 0)));
    if (!$order || (int) $order['user_id'] !== get_current_user_id()) {
        jl_send_result(new WP_Error('jl_order_not_found', '订单不存在。'));
    }
    jl_send_result(['id'=>(int)$order['id'],'status'=>(string)$order['status'],'pay_method'=>(string)$order['pay_method']], '订单状态已更新。');
});

add_action('wp_ajax_jl_close_order', static function (): void {
    jl_verify_ajax_nonce();
    jl_require_login_json();
    jl_send_result(jl_close_order((int) ($_POST['order_id'] ?? 0), get_current_user_id()), '订单已关闭。');
});

add_action('wp_ajax_jl_request_download', static function (): void {
    jl_verify_ajax_nonce();
    jl_require_login_json();
    $post_id = max(0, (int) ($_POST['post_id'] ?? 0));
    $index = max(0, (int) ($_POST['index'] ?? 0));
    $token = jl_create_download_token(get_current_user_id(), $post_id, $index);
    if (is_wp_error($token)) {
        jl_send_result($token);
    }
    jl_send_result(['url' => home_url('/jl-download/' . rawurlencode($token) . '/')], '下载链接已生成。');
});

add_action('wp_ajax_jl_toggle_favorite', static function (): void {
    jl_verify_ajax_nonce();
    jl_require_login_json();
    $type = jl_clean_text($_POST['object_type'] ?? 'post', 40);
    $object_id = max(0, (int) ($_POST['object_id'] ?? 0));
    $result = jl_toggle_favorite(get_current_user_id(), $type, $object_id);
    jl_send_result($result, $result ? '已收藏。' : '已取消收藏。');
});

add_action('wp_ajax_jl_toggle_follow', static function (): void {
    jl_verify_ajax_nonce();
    jl_require_login_json();
    $result = jl_toggle_follow(get_current_user_id(), max(0, (int) ($_POST['user_id'] ?? 0)));
    jl_send_result($result, $result ? '已关注。' : '已取消关注。');
});

add_action('wp_ajax_jl_poll_vote', static function (): void {
    jl_verify_ajax_nonce();
    jl_require_login_json();
    jl_send_result(jl_vote_poll(
        max(0, (int) ($_POST['post_id'] ?? 0)),
        max(0, (int) ($_POST['option'] ?? 0)),
        get_current_user_id()
    ), '投票成功。');
});

add_action('wp_ajax_jl_cart_update', static function (): void {
    jl_verify_ajax_nonce();
    jl_require_login_json();
    $result = jl_update_cart(
        get_current_user_id(),
        max(0, (int) ($_POST['product_id'] ?? 0)),
        (int) ($_POST['quantity'] ?? 1),
        max(0, (int) ($_POST['variant_id'] ?? 0))
    );
    jl_send_result($result, '购物车已更新。');
});

add_action('wp_ajax_jl_cart_checkout', static function (): void {
    jl_verify_ajax_nonce();
    jl_require_login_json();
    $order = jl_create_cart_order(get_current_user_id(), [
        'name' => $_POST['name'] ?? '',
        'phone' => $_POST['phone'] ?? '',
        'email' => $_POST['email'] ?? '',
        'address' => $_POST['address'] ?? '',
        'coupon_code' => $_POST['coupon_code'] ?? '',
    ]);
    if (is_wp_error($order)) {
        jl_send_result($order);
    }
    $method = jl_clean_text($_POST['pay_method'] ?? 'balance', 30);
    if (!array_key_exists($method, jl_payment_method_choices(false))) {
        jl_send_result(new WP_Error('jl_payment_method', '支付方式无效或尚未启用。'));
    }
    if (jl_is_external_payment_method($method)) {
        $payment = jl_gateway_start_payment((int) $order['id'], get_current_user_id(), $method);
        jl_send_result(is_wp_error($payment) ? $payment : ['order'=>$order,'payment'=>$payment], '订单已创建，请完成外部支付。');
    }
    $paid = jl_pay_order_with_balance((int) $order['id'], get_current_user_id());
    jl_send_result($paid, '订单已创建并支付。');
});

add_action('wp_ajax_jl_request_refund', static function (): void {
    jl_verify_ajax_nonce();
    jl_require_login_json();
    jl_send_result(jl_request_refund(
        max(0, (int) ($_POST['order_id'] ?? 0)),
        get_current_user_id(),
        sanitize_textarea_field((string) ($_POST['reason'] ?? ''))
    ), '退款申请已提交。');
});

add_action('wp_ajax_jl_mark_notifications_read', static function (): void {
    jl_verify_ajax_nonce();
    jl_require_login_json();
    jl_mark_notifications_read(get_current_user_id());
    jl_send_result(true, '消息已标记为已读。');
});

add_action('wp_ajax_jl_forum_moderate', static function (): void {
    jl_verify_ajax_nonce();
    jl_require_login_json();
    jl_send_result(jl_moderate_forum_post(
        max(0, (int) ($_POST['post_id'] ?? 0)),
        jl_clean_text($_POST['moderation'] ?? '', 30)
    ), '帖子状态已更新。');
});

add_action('rest_api_init', static function (): void {
    register_rest_route('jiuliu/v1', '/payment/custom/callback', [
        'methods' => 'POST',
        'permission_callback' => '__return_true',
        'callback' => static function (WP_REST_Request $request): WP_REST_Response|WP_Error {
            $payload = $request->get_json_params();
            if (!is_array($payload)) {
                return new WP_Error('jl_invalid_payload', '回调数据格式无效。', ['status' => 400]);
            }
            $secret = (string) jl_get_setting('custom_gateway_secret', '');
            if ($secret === '' || !jl_verify_custom_gateway_signature($payload, $secret)) {
                return new WP_Error('jl_invalid_signature', '支付回调签名无效。', ['status' => 403]);
            }
            if (($payload['status'] ?? '') !== 'paid') {
                return new WP_Error('jl_payment_not_successful', '回调不是支付成功事件。', ['status' => 400]);
            }
            $timestamp = (int) ($payload['timestamp'] ?? 0);
            $window = max(60, min(3600, (int) jl_get_setting('custom_gateway_callback_window', 600)));
            if ($timestamp <= 0 || abs(time() - $timestamp) > $window) {
                return new WP_Error('jl_callback_expired', '支付回调时间戳无效或已过期。', ['status' => 400]);
            }
            $order = jl_get_order((string) ($payload['order_no'] ?? ''));
            if (!$order) {
                return new WP_Error('jl_order_not_found', '订单不存在。', ['status' => 404]);
            }
            if (jl_money($payload['amount'] ?? 0) !== jl_money($order['total'])) {
                return new WP_Error('jl_amount_mismatch', '支付金额不匹配。', ['status' => 400]);
            }
            $result = jl_mark_order_paid((int) $order['id'], 'custom', jl_clean_text($payload['provider_order_id'] ?? '', 120));
            if (is_wp_error($result)) {
                return $result;
            }
            return new WP_REST_Response(['success' => true, 'order_no' => $order['order_no']], 200);
        },
    ]);
});

add_action('template_redirect', static function (): void {
    $token = (string) get_query_var('jl_download_token');
    if ($token === '') {
        return;
    }
    if (!is_user_logged_in()) {
        auth_redirect();
    }
    $download = jl_consume_download_token($token);
    if (is_wp_error($download)) {
        wp_die(esc_html($download->get_error_message()), '下载失败', ['response' => 403]);
    }
    nocache_headers();
    wp_redirect((string) $download['url'], 302, 'Jiuliu Open Theme');
    exit;
});
