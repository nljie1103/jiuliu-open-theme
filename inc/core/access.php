<?php
/**
 * Paid content, membership access, and entitlements.
 */

defined('ABSPATH') || exit;

function jl_get_access_config(int $post_id): array
{
    $mode = (string) jl_get_first_post_meta($post_id, ['_jl_access_mode'], 'free');
    if (!in_array($mode, ['free', 'paid', 'membership', 'paid_or_membership', 'points'], true)) {
        $legacy_price = jl_get_first_post_meta($post_id, ['zibpay_price', 'pay_price'], '');
        $mode = $legacy_price !== '' ? 'paid' : 'free';
    }
    $free_for = get_post_meta($post_id, '_jl_membership_free', true);
    if (!is_array($free_for)) {
        $free_for = [];
    }
    return [
        'mode' => $mode,
        'price' => jl_money(jl_get_first_post_meta($post_id, ['_jl_price', 'zibpay_price', 'pay_price'], 0)),
        'annual_price' => jl_get_first_post_meta($post_id, ['_jl_annual_price', 'vip_1_price', 'vip_price'], ''),
        'permanent_price' => jl_get_first_post_meta($post_id, ['_jl_permanent_price', 'vip_2_price'], ''),
        'points_price' => max(0, (int) jl_get_first_post_meta($post_id, ['_jl_points_price', 'points_price'], 0)),
        'membership_free' => array_values(array_intersect($free_for, ['annual', 'permanent'])),
        'preview' => (string) get_post_meta($post_id, '_jl_preview', true),
    ];
}

function jl_grant_entitlement(
    int $user_id,
    string $object_type,
    int $object_id,
    int $order_id,
    string $access_type = 'purchase',
    ?string $expires_at = null,
    array $extra = []
): array|WP_Error {
    global $wpdb;
    $table = jl_db_table('entitlements');
    $existing = $wpdb->get_row($wpdb->prepare(
        "SELECT * FROM {$table} WHERE user_id=%d AND object_type=%s AND object_id=%d AND order_id=%d LIMIT 1",
        $user_id,
        $object_type,
        $object_id,
        $order_id
    ), ARRAY_A);
    if (is_array($existing)) {
        return $existing;
    }
    $ok = $wpdb->insert($table, [
        'user_id' => $user_id,
        'object_type' => jl_clean_text($object_type, 40),
        'object_id' => $object_id,
        'order_id' => $order_id,
        'access_type' => jl_clean_text($access_type, 30),
        'starts_at' => jl_now_mysql(),
        'expires_at' => $expires_at,
        'extra' => jl_json_encode($extra),
    ], ['%d','%s','%d','%d','%s','%s','%s','%s']);
    if (!$ok) {
        return new WP_Error('jl_entitlement_failed', '权益写入失败。');
    }
    do_action('jl_entitlement_granted', $user_id, $object_type, $object_id, $order_id);
    return $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE id=%d", (int) $wpdb->insert_id), ARRAY_A) ?: [];
}

function jl_has_entitlement(int $user_id, string $object_type, int $object_id): bool
{
    if ($user_id <= 0) {
        return false;
    }
    global $wpdb;
    $table = jl_db_table('entitlements');
    $now = jl_now_mysql();
    $id = $wpdb->get_var($wpdb->prepare(
        "SELECT id FROM {$table}
         WHERE user_id=%d AND object_type=%s AND object_id=%d AND revoked_at IS NULL
         AND (expires_at IS NULL OR expires_at>%s)
         ORDER BY id DESC LIMIT 1",
        $user_id,
        $object_type,
        $object_id,
        $now
    ));
    return (bool) $id;
}

function jl_revoke_order_entitlements(int $order_id): void
{
    global $wpdb;
    $table = jl_db_table('entitlements');
    $wpdb->query($wpdb->prepare(
        "UPDATE {$table} SET revoked_at=%s WHERE order_id=%d AND revoked_at IS NULL",
        jl_now_mysql(),
        $order_id
    ));
}

function jl_user_can_access(int $post_id, int $user_id = 0): bool
{
    $user_id = $user_id ?: get_current_user_id();
    if ($user_id > 0 && user_can($user_id, 'edit_post', $post_id)) {
        return true;
    }
    if (function_exists('jl_user_can_access_category_rule')) {
        $category_access = jl_user_can_access_category_rule($post_id, $user_id);
        if ($category_access === false) return false;
    }
    $config = jl_get_access_config($post_id);
    if ($config['mode'] === 'free') {
        return true;
    }
    if ($user_id <= 0) {
        return false;
    }

    $membership = jl_get_membership($user_id);
    if ($membership['active']) {
        if ($config['mode'] === 'membership') {
            return true;
        }
        if (in_array($membership['type'], $config['membership_free'], true)) {
            return true;
        }
        if ($config['mode'] === 'paid_or_membership') {
            return true;
        }
    }

    $object_type = get_post_type($post_id) === 'forum_post' ? 'forum' : (get_post_type($post_id) === 'shop_product' ? 'product' : 'content');
    if (jl_has_entitlement($user_id, $object_type, $post_id)) {
        return true;
    }
    if (jl_legacy_user_has_purchase($user_id, $post_id)) {
        return true;
    }

    return (bool) apply_filters('jl_user_can_access', false, $post_id, $user_id, $config);
}

function jl_render_paywall(int $post_id): string
{
    $config = jl_get_access_config($post_id);
    $user_id = get_current_user_id();
    $pricing = jl_resolve_object_price(get_post_type($post_id) === 'forum_post' ? 'forum' : 'content', $post_id, $user_id);
    $price = is_wp_error($pricing) ? $config['price'] : $pricing['price'];
    $points = is_wp_error($pricing) ? $config['points_price'] : (int) $pricing['points'];
    $membership = jl_get_membership($user_id);

    ob_start();
    ?>
    <section class="jl-paywall" data-jl-paywall="<?php echo esc_attr((string) $post_id); ?>">
        <h3>此内容需要权限</h3>
        <?php if (!is_user_logged_in()) : ?>
            <p>登录后可购买、使用会员权益或积分解锁。</p>
            <a class="jl-button" href="<?php echo esc_url(wp_login_url(jl_current_url())); ?>">登录后继续</a>
        <?php else : ?>
            <p>当前身份：<?php echo esc_html(jl_membership_label($membership)); ?></p>
            <div class="jl-paywall__actions">
                <?php if ((float) $price > 0) : ?><button class="jl-button" type="button" data-jl-buy data-object-type="<?php echo get_post_type($post_id) === 'forum_post' ? 'forum' : 'content'; ?>" data-object-id="<?php echo esc_attr((string) $post_id); ?>" data-pay="balance">余额支付 ¥<?php echo esc_html($price); ?></button><?php endif; ?>
                <?php if ($points > 0) : ?><button class="jl-button jl-button--secondary" type="button" data-jl-buy data-object-type="<?php echo get_post_type($post_id) === 'forum_post' ? 'forum' : 'content'; ?>" data-object-id="<?php echo esc_attr((string) $post_id); ?>" data-pay="points"><?php echo esc_html((string) $points); ?> 积分解锁</button><?php endif; ?>
                <?php if (in_array($config['mode'], ['membership', 'paid_or_membership'], true)) : ?><a class="jl-button jl-button--ghost" href="<?php echo esc_url(home_url('/user/?tab=membership')); ?>">开通会员</a><?php endif; ?>
            </div>
            <p class="jl-action-message" aria-live="polite"></p>
        <?php endif; ?>
    </section>
    <?php
    return (string) ob_get_clean();
}

add_filter('the_content', static function (string $content): string {
    if (!is_singular(['post', 'page', 'forum_post']) || !in_the_loop() || !is_main_query()) {
        return $content;
    }
    $post_id = get_the_ID();
    $config = jl_get_access_config($post_id);
    if ($config['mode'] === 'free' || jl_user_can_access($post_id)) {
        return $content;
    }
    $post = get_post($post_id);
    $manual_excerpt = $post ? trim((string) $post->post_excerpt) : '';
    if ($config['preview'] !== '') {
        $preview = wpautop(wp_kses_post($config['preview']));
    } elseif ($manual_excerpt !== '') {
        $preview = wpautop(wp_kses_post($manual_excerpt));
    } else {
        $preview = '<p>付费内容已隐藏，请登录并取得访问权限后查看。</p>';
    }
    return '<div class="jl-paid-preview">' . $preview . '</div>' . jl_render_paywall($post_id);
}, 30);

function jl_paid_shortcode(array $atts, string $content = ''): string
{
    $atts = shortcode_atts(['post_id' => get_the_ID()], $atts, 'jl_paid');
    $post_id = (int) $atts['post_id'];
    if (jl_user_can_access($post_id)) {
        return do_shortcode($content);
    }
    return jl_render_paywall($post_id);
}
add_shortcode('jl_paid', 'jl_paid_shortcode');
