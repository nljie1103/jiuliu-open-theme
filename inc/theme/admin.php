<?php
/** Settings, diagnostics, orders, and refund administration. */

defined('ABSPATH') || exit;

add_action('admin_menu', static function (): void {
    add_theme_page('九流主题设置', '九流主题设置', 'manage_options', 'jiuliu-theme-settings', 'jl_render_theme_settings_page');
    add_menu_page('九流业务中心', '九流业务', 'manage_options', 'jiuliu-business', 'jl_render_business_page', 'dashicons-money-alt', 58);
});

add_action('admin_post_jl_theme_save', static function (): void {
    if (!current_user_can('manage_options')) wp_die('没有权限。');
    check_admin_referer('jl_theme_save');
    jl_update_legacy_option('nav_fixed', !empty($_POST['nav_fixed']) ? '1' : '');
    jl_update_legacy_option('footer_text', wp_kses_post((string) ($_POST['footer_text'] ?? '')));

    $numeric = [
        'annual_membership_price' => [0, 999999, 99], 'permanent_membership_price' => [0, 999999, 299],
        'signin_points' => [0, 100000, 10], 'signin_experience' => [0, 100000, 5],
        'order_expiry_minutes' => [5, 1440, 30], 'refund_window_days' => [0, 365, 7],
        'download_token_ttl' => [60, 3600, 600], 'download_limit_5min' => [1, 100, 10],
    ];
    foreach ($numeric as $key => [$min,$max,$default]) {
        $value = isset($_POST[$key]) ? (float) $_POST[$key] : $default;
        jl_update_setting($key, max($min, min($max, $value)));
    }
    jl_update_setting('forum_require_moderation', !empty($_POST['forum_require_moderation']));
    if (isset($_POST['custom_gateway_secret'])) jl_update_setting('custom_gateway_secret', jl_clean_text($_POST['custom_gateway_secret'], 200));
    wp_safe_redirect(add_query_arg(['page'=>'jiuliu-theme-settings','updated'=>'1'], admin_url('themes.php'))); exit;
});


add_action('admin_post_jl_adjust_account', static function (): void {
    if (!current_user_can('manage_options')) wp_die('没有权限。');
    check_admin_referer('jl_adjust_account');
    $user_id = max(1, (int) ($_POST['user_id'] ?? 0));
    $asset = sanitize_key((string) ($_POST['asset'] ?? 'balance'));
    $amount = (float) ($_POST['amount'] ?? 0);
    $note = jl_clean_text($_POST['note'] ?? '管理员调整');
    $request_key = preg_replace('/[^a-f0-9]/', '', strtolower((string) ($_POST['request_key'] ?? '')));
    if (strlen($request_key) < 16) $request_key = jl_random_token(16);
    $result = jl_credit_account($user_id, $asset, max(0, $amount), 'admin', get_current_user_id(), 'admin:' . $request_key, $note);
    $args = ['page'=>'jiuliu-business','tab'=>'accounts'];
    $args[is_wp_error($result) ? 'error' : 'updated'] = is_wp_error($result) ? $result->get_error_message() : '1';
    wp_safe_redirect(add_query_arg($args, admin_url('admin.php'))); exit;
});

add_action('admin_post_jl_process_refund', static function (): void {
    if (!current_user_can('manage_options')) wp_die('没有权限。');
    $refund_id = (int) ($_POST['refund_id'] ?? 0);
    check_admin_referer('jl_refund_' . $refund_id);
    $result = jl_process_refund($refund_id, sanitize_key((string) ($_POST['decision'] ?? '')), sanitize_textarea_field((string) ($_POST['admin_note'] ?? '')));
    $args = ['page'=>'jiuliu-business','tab'=>'refunds'];
    $args[is_wp_error($result) ? 'error' : 'updated'] = is_wp_error($result) ? $result->get_error_message() : '1';
    wp_safe_redirect(add_query_arg($args, admin_url('admin.php'))); exit;
});

function jl_render_theme_settings_page(): void
{
    if (!current_user_can('manage_options')) return;
    $settings = jl_get_settings(); $options = jl_get_legacy_options();
    ?>
    <div class="wrap"><h1>九流开放主题 0.3.1</h1><?php if (!empty($_GET['updated'])) : ?><div class="notice notice-success"><p>设置已保存。</p></div><?php endif; ?>
    <p><strong>定位：</strong>功能型开发里程碑。核心账户、会员、订单、内容权限、下载、购物车、库存、退款、论坛和通知已独立实现；外部支付官方适配与完整视觉兼容仍需继续。</p>
    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>"><input type="hidden" name="action" value="jl_theme_save"><?php wp_nonce_field('jl_theme_save'); ?>
    <h2>外观兼容</h2><table class="form-table"><tr><th>固定导航</th><td><input type="checkbox" name="nav_fixed" value="1" <?php checked(jl_option_enabled('nav_fixed')); ?>></td></tr><tr><th>底部文字</th><td><textarea class="large-text" rows="3" name="footer_text"><?php echo esc_textarea((string) jl_get_option('footer_text', '')); ?></textarea></td></tr></table>
    <h2>会员与资产</h2><table class="form-table"><tr><th>年费会员价格</th><td><input type="number" min="0" step="0.01" name="annual_membership_price" value="<?php echo esc_attr((string) ($settings['annual_membership_price'] ?? 99)); ?>"> 元</td></tr><tr><th>永久会员价格</th><td><input type="number" min="0" step="0.01" name="permanent_membership_price" value="<?php echo esc_attr((string) ($settings['permanent_membership_price'] ?? 299)); ?>"> 元</td></tr><tr><th>每日签到</th><td><input type="number" name="signin_points" value="<?php echo esc_attr((string) ($settings['signin_points'] ?? 10)); ?>"> 积分　<input type="number" name="signin_experience" value="<?php echo esc_attr((string) ($settings['signin_experience'] ?? 5)); ?>"> 经验</td></tr></table>
    <h2>订单与下载</h2><table class="form-table"><tr><th>待支付有效期</th><td><input type="number" name="order_expiry_minutes" value="<?php echo esc_attr((string) ($settings['order_expiry_minutes'] ?? 30)); ?>"> 分钟</td></tr><tr><th>退款申请期限</th><td><input type="number" name="refund_window_days" value="<?php echo esc_attr((string) ($settings['refund_window_days'] ?? 7)); ?>"> 天，0 表示不限</td></tr><tr><th>下载令牌</th><td><input type="number" name="download_token_ttl" value="<?php echo esc_attr((string) ($settings['download_token_ttl'] ?? 600)); ?>"> 秒；5分钟最多 <input type="number" name="download_limit_5min" value="<?php echo esc_attr((string) ($settings['download_limit_5min'] ?? 10)); ?>"> 次</td></tr></table>
    <h2>论坛与自定义支付</h2><table class="form-table"><tr><th>发帖审核</th><td><label><input type="checkbox" name="forum_require_moderation" value="1" <?php checked((bool) ($settings['forum_require_moderation'] ?? true)); ?>> 普通用户发帖先进入待审</label></td></tr><tr><th>自定义网关 HMAC 密钥</th><td><input class="regular-text" type="password" autocomplete="new-password" name="custom_gateway_secret" value="<?php echo esc_attr((string) ($settings['custom_gateway_secret'] ?? '')); ?>"><p class="description">仅供自建支付收款器回调；不等同于支付宝、微信或 PayPal 官方适配。</p></td></tr></table><?php submit_button('保存设置'); ?></form>
    <hr><h2>兼容与运行诊断</h2><table class="widefat striped" style="max-width:1000px"><tbody><tr><td>数据库版本</td><td><?php echo esc_html((string) get_option('jl_db_version', '未安装')); ?></td></tr><tr><td>zibll_options 顶级设置</td><td><?php echo esc_html((string) count($options)); ?></td></tr><tr><td>旧幻灯片</td><td><?php echo esc_html((string) count(jl_get_legacy_slides())); ?></td></tr><?php foreach (['accounts','orders','entitlements','inventory','refunds','notifications'] as $name) : ?><tr><td><?php echo esc_html(jl_db_table($name)); ?></td><td><?php global $wpdb; echo $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like(jl_db_table($name)))) ? '已找到' : '缺失'; ?></td></tr><?php endforeach; ?></tbody></table></div><?php
}

function jl_render_business_page(): void
{
    if (!current_user_can('manage_options')) return;
    global $wpdb; $tab = sanitize_key((string) ($_GET['tab'] ?? 'orders'));
    if (!empty($_GET['error'])) echo '<div class="notice notice-error"><p>' . esc_html((string) $_GET['error']) . '</p></div>';
    if (!empty($_GET['updated'])) echo '<div class="notice notice-success"><p>操作完成。</p></div>';
    echo '<div class="wrap"><h1>九流业务中心</h1><nav class="nav-tab-wrapper"><a class="nav-tab ' . ($tab==='orders'?'nav-tab-active':'') . '" href="' . esc_url(admin_url('admin.php?page=jiuliu-business&tab=orders')) . '">订单</a><a class="nav-tab ' . ($tab==='refunds'?'nav-tab-active':'') . '" href="' . esc_url(admin_url('admin.php?page=jiuliu-business&tab=refunds')) . '">退款</a><a class="nav-tab ' . ($tab==='accounts'?'nav-tab-active':'') . '" href="' . esc_url(admin_url('admin.php?page=jiuliu-business&tab=accounts')) . '">账户入账</a></nav>';
    if ($tab === 'accounts') {
        echo '<h2>为测试或人工结算入账</h2><p>所有入账都会写入不可重复的账户流水。扣款请通过订单、退款或后续专用审核流程完成，避免后台随意产生负数。</p><form method="post" action="' . esc_url(admin_url('admin-post.php')) . '"><input type="hidden" name="action" value="jl_adjust_account"><input type="hidden" name="request_key" value="' . esc_attr(jl_random_token(16)) . '">'; wp_nonce_field('jl_adjust_account'); echo '<table class="form-table"><tr><th>用户 ID</th><td><input type="number" min="1" name="user_id" required></td></tr><tr><th>资产</th><td><select name="asset"><option value="balance">余额（元）</option><option value="points">积分</option><option value="experience">经验</option></select></td></tr><tr><th>入账数量</th><td><input type="number" min="0" step="0.01" name="amount" required></td></tr><tr><th>说明</th><td><input class="regular-text" name="note" value="管理员入账"></td></tr></table><button class="button button-primary">确认入账</button></form>';
    } elseif ($tab === 'refunds') {
        $rows = $wpdb->get_results('SELECT * FROM ' . jl_db_table('refunds') . ' ORDER BY id DESC LIMIT 100', ARRAY_A);
        echo '<table class="widefat striped"><thead><tr><th>ID</th><th>订单</th><th>用户</th><th>金额</th><th>状态</th><th>原因</th><th>处理</th></tr></thead><tbody>';
        foreach ((array) $rows as $row) { echo '<tr><td>' . (int) $row['id'] . '</td><td>' . (int) $row['order_id'] . '</td><td>' . (int) $row['user_id'] . '</td><td>¥' . esc_html($row['amount']) . '</td><td>' . esc_html($row['status']) . '</td><td>' . esc_html($row['reason']) . '</td><td>'; if ($row['status']==='requested') { echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '"><input type="hidden" name="action" value="jl_process_refund"><input type="hidden" name="refund_id" value="' . (int) $row['id'] . '">'; wp_nonce_field('jl_refund_' . (int) $row['id']); echo '<textarea name="admin_note" placeholder="处理说明"></textarea><button class="button button-primary" name="decision" value="approve">批准</button> <button class="button" name="decision" value="reject">驳回</button></form>'; } echo '</td></tr>'; }
        echo '</tbody></table>';
    } else {
        $rows = $wpdb->get_results('SELECT * FROM ' . jl_db_table('orders') . ' ORDER BY id DESC LIMIT 100', ARRAY_A);
        echo '<table class="widefat striped"><thead><tr><th>订单号</th><th>用户</th><th>内容</th><th>金额</th><th>支付方式</th><th>状态</th><th>创建时间</th></tr></thead><tbody>';
        foreach ((array) $rows as $row) echo '<tr><td>' . esc_html($row['order_no']) . '</td><td>' . (int) $row['user_id'] . '</td><td>' . esc_html($row['subject']) . '</td><td>¥' . esc_html($row['total']) . '</td><td>' . esc_html($row['pay_method']) . '</td><td>' . esc_html($row['status']) . '</td><td>' . esc_html($row['created_at']) . '</td></tr>';
        echo '</tbody></table>';
    }
    echo '</div>';
}
