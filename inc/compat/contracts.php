<?php
/**
 * Public compatibility contracts whose argument shapes are observable.
 * Unknown/high-risk endpoints are deliberately listed but not registered.
 */

defined('ABSPATH') || exit;

function jl_compatibility_registry(): array
{
    return [
        'hooks' => [
            'order_created'=>['status'=>'implemented','args'=>1],
            'payment_order_success'=>['status'=>'implemented','args'=>1],
            'order_closed'=>['status'=>'implemented','args'=>3],
            'order_refunded'=>['status'=>'implemented','args'=>1],
            'user_checkined'=>['status'=>'implemented','args'=>2],
            'favorite-posts'=>['status'=>'implemented','args'=>3],
            'follow-user'=>['status'=>'implemented','args'=>3],
            'answer_adopted'=>['status'=>'implemented','args'=>3],
            'bbs_posts_essence_set'=>['status'=>'planned','args'=>2],
            'withdraw_process'=>['status'=>'implemented','args'=>2],
        ],
        'ajax' => [
            'user_checkin'=>['status'=>'implemented','risk'=>'low'],
            'favorite_posts'=>['status'=>'implemented','risk'=>'low'],
            'author_follow'=>['status'=>'implemented','risk'=>'low'],
            'cart_add'=>['status'=>'implemented','risk'=>'medium'],
            'update_cart'=>['status'=>'implemented','risk'=>'medium'],
            'submit_vote'=>['status'=>'implemented','risk'=>'low'],
            'initiate_pay'=>['status'=>'blocked','risk'=>'high','reason'=>'原支付响应和签名参数尚未完成沙箱契约验证'],
            'submit_order'=>['status'=>'blocked','risk'=>'high','reason'=>'原订单字段与返回结构尚未完成参数级验证'],
            'admin_payment_submit'=>['status'=>'blocked','risk'=>'high','reason'=>'管理端支付写操作禁止猜测'],
        ],
    ];
}

function jl_legacy_order_object(int|object|array $order): object
{
    if (is_object($order)) return $order;
    if (is_array($order)) return (object) $order;
    $row = jl_get_order((int) $order);
    return (object) ($row ?: ['id'=>(int)$order]);
}

add_action('jl_order_created', static function(int $order_id, string $order_no='', int $user_id=0, array $items=[]): void {
    do_action('order_created', jl_legacy_order_object($order_id));
}, 20, 4);
add_action('jl_order_paid', static function($order): void {
    do_action('payment_order_success', jl_legacy_order_object($order));
}, 20, 1);
add_action('jl_order_status_changed', static function(array $old, array $new, string $to): void {
    if (in_array($to, ['cancelled','closed','expired'], true)) {
        do_action('order_closed', (int)($new['id'] ?? 0), $to, (string)($new['close_reason'] ?? ''));
    }
}, 20, 3);
add_action('jl_order_refunded', static function(array $order, array $refund=[]): void {
    do_action('order_refunded', (int)($order['id'] ?? 0));
}, 20, 2);
add_action('jl_user_signed_in', static function(int $user_id, int $signin_id=0, int $points=0, int $experience=0): void {
    do_action('user_checkined', $user_id, ['signin_id'=>$signin_id,'points'=>$points,'experience'=>$experience]);
}, 20, 4);
foreach (['jl_favorite_added','jl_favorite_removed'] as $hook) {
    add_action($hook, static function(int $user_id, string $object_type, int $object_id): void {
        do_action('favorite-posts', $user_id, $object_type, $object_id);
    }, 20, 3);
}
add_action('jl_user_followed', static function(int $follower_id, int $followed_id): void {
    do_action('follow-user', $follower_id, $followed_id, true);
}, 20, 2);
add_action('jl_user_unfollowed', static function(int $follower_id, int $followed_id): void {
    do_action('follow-user', $follower_id, $followed_id, false);
}, 20, 2);
add_action('jl_withdrawal_processed', static function(int $withdrawal_id, string $status, array $withdrawal=[]): void {
    do_action('withdraw_process', $withdrawal_id, $status);
}, 20, 3);

function jl_legacy_ajax_response(mixed $result, string $success='操作成功'): void
{
    if (is_wp_error($result)) wp_send_json_error(['error'=>1,'msg'=>$result->get_error_message(),'message'=>$result->get_error_message()]);
    wp_send_json_success(['error'=>0,'msg'=>$success,'message'=>$success,'data'=>$result]);
}

function jl_legacy_ajax_guard(): void
{
    if (!is_user_logged_in()) jl_legacy_ajax_response(new WP_Error('login_required','请先登录。'));
    check_ajax_referer('jl_frontend','nonce');
}

add_action('wp_ajax_user_checkin', static function(): void {
    jl_legacy_ajax_guard(); jl_legacy_ajax_response(jl_daily_signin(get_current_user_id()), '签到成功');
});
add_action('wp_ajax_favorite_posts', static function(): void {
    jl_legacy_ajax_guard();
    $id=max(1,(int)($_POST['post_id'] ?? $_POST['id'] ?? 0));
    jl_legacy_ajax_response(jl_toggle_favorite(get_current_user_id(),'post',$id),'收藏状态已更新');
});
add_action('wp_ajax_author_follow', static function(): void {
    jl_legacy_ajax_guard();
    $id=max(1,(int)($_POST['user_id'] ?? $_POST['id'] ?? 0));
    jl_legacy_ajax_response(jl_toggle_follow(get_current_user_id(),$id),'关注状态已更新');
});
add_action('wp_ajax_cart_add', static function(): void {
    jl_legacy_ajax_guard();
    jl_legacy_ajax_response(jl_update_cart(get_current_user_id(), max(1,(int)($_POST['product_id']??$_POST['id']??0)),max(1,(int)($_POST['quantity']??1))),'已加入购物车');
});
add_action('wp_ajax_update_cart', static function(): void {
    jl_legacy_ajax_guard();
    jl_legacy_ajax_response(jl_update_cart(get_current_user_id(), max(1,(int)($_POST['product_id']??$_POST['id']??0)),max(0,(int)($_POST['quantity']??0))),'购物车已更新');
});
add_action('wp_ajax_submit_vote', static function(): void {
    jl_legacy_ajax_guard();
    jl_legacy_ajax_response(jl_vote_poll(max(1,(int)($_POST['post_id']??0)),max(0,(int)($_POST['option']??0)),get_current_user_id()),'投票成功');
});
