<?php get_header(); ?>
<div class="jl-container jl-page-wrap">
<?php if (!is_user_logged_in()) : ?>
<section class="jl-auth"><h1>登录</h1><?php wp_login_form(['redirect' => home_url('/user/')]); ?><p><a href="<?php echo esc_url(wp_registration_url()); ?>">注册账号</a> · <a href="<?php echo esc_url(wp_lostpassword_url()); ?>">忘记密码</a></p></section>
<?php else :
$user = wp_get_current_user();
$tab = sanitize_key((string) ($_GET['tab'] ?? 'dashboard'));
$allowed_tabs = ['dashboard','orders','wallet','membership','favorites','downloads'];
if (!in_array($tab, $allowed_tabs, true)) $tab = 'dashboard';
$account = jl_get_account($user->ID);
$membership = jl_get_membership($user->ID);
$counts = jl_follow_counts($user->ID);
?>
<header class="jl-profile"><div><?php echo get_avatar($user->ID, 96); ?></div><div><h1><?php echo esc_html($user->display_name); ?></h1><p><?php echo esc_html($user->user_email); ?></p><div class="jl-muted"><?php echo esc_html(jl_membership_label($membership)); ?> · <?php echo esc_html((string) $counts['followers']); ?> 粉丝 · <?php echo esc_html((string) $counts['following']); ?> 关注</div><a href="<?php echo esc_url(wp_logout_url(home_url('/'))); ?>">退出登录</a></div></header>
<nav class="jl-account-nav"><?php foreach (['dashboard'=>'概览','orders'=>'订单','wallet'=>'资产流水','membership'=>'会员','favorites'=>'收藏','downloads'=>'下载记录'] as $key=>$label) : ?><a class="<?php echo $tab === $key ? 'is-active' : ''; ?>" href="<?php echo esc_url(add_query_arg('tab', $key, home_url('/user/'))); ?>"><?php echo esc_html($label); ?></a><?php endforeach; ?></nav>

<?php if ($tab === 'dashboard') : ?>
<section class="jl-card jl-panel"><h2>账户概览</h2><?php echo do_shortcode('[jl_account]'); ?><div class="jl-dashboard-actions"><?php echo do_shortcode('[jl_signin]'); ?><a class="jl-button jl-button--ghost" href="<?php echo esc_url(home_url('/message/')); ?>">消息中心（<?php echo esc_html((string) jl_notification_unread_count($user->ID)); ?>）</a><a class="jl-button jl-button--ghost" href="<?php echo esc_url(home_url('/cart/')); ?>">购物车（<?php echo esc_html((string) jl_cart_count($user->ID)); ?>）</a></div><p class="jl-action-message" aria-live="polite"></p></section>

<?php elseif ($tab === 'orders') : $orders = jl_get_user_orders($user->ID); ?>
<section class="jl-card jl-panel"><h2>我的订单</h2><?php if (!$orders) : ?><p>暂无新系统订单。</p><?php else : ?><div class="jl-order-list"><?php foreach ($orders as $order) : ?><article class="jl-order"><div><strong><?php echo esc_html($order['subject']); ?></strong><small><?php echo esc_html($order['order_no']); ?> · <?php echo esc_html($order['created_at']); ?></small></div><div><span class="jl-order-status"><?php echo esc_html($order['status']); ?></span><strong>¥<?php echo esc_html($order['total']); ?></strong></div><div class="jl-order-actions"><?php if ($order['status'] === 'pending') : ?><button class="jl-button" data-jl-pay-order data-order-id="<?php echo esc_attr((string) $order['id']); ?>" data-pay="balance">余额支付</button><?php if ((int) $order['points_total'] > 0) : ?><button class="jl-button jl-button--secondary" data-jl-pay-order data-order-id="<?php echo esc_attr((string) $order['id']); ?>" data-pay="points">积分支付</button><?php endif; ?><button data-jl-close-order data-order-id="<?php echo esc_attr((string) $order['id']); ?>">关闭</button><?php elseif (in_array($order['status'], ['paid','completed'], true)) : ?><button data-jl-refund data-order-id="<?php echo esc_attr((string) $order['id']); ?>">申请退款</button><?php endif; ?></div></article><?php endforeach; ?></div><?php endif; ?><p class="jl-action-message" aria-live="polite"></p>
<?php $legacy_orders = jl_get_current_user_orders(10); if ($legacy_orders) : ?><details><summary>旧子比订单只读数据</summary><pre><?php echo esc_html(jl_json_encode($legacy_orders)); ?></pre></details><?php endif; ?></section>

<?php elseif ($tab === 'wallet') : $ledger = jl_get_account_ledger($user->ID); ?>
<section class="jl-card jl-panel"><h2>资产与流水</h2><?php echo do_shortcode('[jl_account]'); ?><?php if (!$ledger) : ?><p>暂无流水。</p><?php else : ?><div class="jl-table-wrap"><table class="jl-table"><thead><tr><th>时间</th><th>资产</th><th>变动</th><th>变动后</th><th>说明</th></tr></thead><tbody><?php foreach ($ledger as $row) : ?><tr><td><?php echo esc_html($row['created_at']); ?></td><td><?php echo esc_html($row['asset']); ?></td><td><?php echo esc_html($row['amount']); ?></td><td><?php echo esc_html($row['balance_after']); ?></td><td><?php echo esc_html($row['note']); ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?></section>

<?php elseif ($tab === 'membership') : ?>
<section class="jl-card jl-panel"><h2>会员中心</h2><p>当前：<strong><?php echo esc_html(jl_membership_label($membership)); ?></strong><?php if ($membership['expires_at']) : ?>，到期时间 <?php echo esc_html(get_date_from_gmt($membership['expires_at'], 'Y-m-d H:i:s')); ?><?php endif; ?></p><?php echo do_shortcode('[jl_membership]'); ?></section>

<?php elseif ($tab === 'favorites') : ?>
<section class="jl-card jl-panel"><h2>我的收藏</h2><?php $all = array_merge(jl_get_favorites($user->ID, 'post'), jl_get_favorites($user->ID, 'forum_post'), jl_get_favorites($user->ID, 'shop_product')); if (!$all) : ?><p>暂无收藏。</p><?php else : ?><ul class="jl-favorite-list"><?php foreach ($all as $post_id) : if (!get_post($post_id)) continue; ?><li><a href="<?php echo esc_url(get_permalink($post_id)); ?>"><?php echo esc_html(get_the_title($post_id)); ?></a><small><?php echo esc_html(get_post_type($post_id)); ?></small></li><?php endforeach; ?></ul><?php endif; ?></section>

<?php elseif ($tab === 'downloads') : global $wpdb; $logs = $wpdb->get_results($wpdb->prepare('SELECT * FROM ' . jl_db_table('download_logs') . ' WHERE user_id=%d ORDER BY id DESC LIMIT 50', $user->ID), ARRAY_A); ?>
<section class="jl-card jl-panel"><h2>下载记录</h2><?php if (!$logs) : ?><p>暂无下载记录。</p><?php else : ?><div class="jl-table-wrap"><table class="jl-table"><thead><tr><th>资源</th><th>附件序号</th><th>时间</th></tr></thead><tbody><?php foreach ($logs as $row) : ?><tr><td><a href="<?php echo esc_url(get_permalink((int) $row['post_id'])); ?>"><?php echo esc_html(get_the_title((int) $row['post_id'])); ?></a></td><td><?php echo esc_html((string) ((int) $row['attachment_index'] + 1)); ?></td><td><?php echo esc_html($row['created_at']); ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?></section>
<?php endif; ?>
<?php endif; ?>
</div>
<?php get_footer(); ?>
