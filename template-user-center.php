<?php get_header(); ?>
<div class="jl-container jl-page-wrap jl-user-page">
<?php if (!is_user_logged_in()) : ?>
<section class="jl-auth jl-card">
    <h1>登录</h1>
    <?php wp_login_form(['redirect' => home_url('/user/')]); ?>
    <?php echo do_shortcode('[jl_social_login]'); ?>
    <p><a href="<?php echo esc_url(wp_registration_url()); ?>">注册账号</a> · <a href="<?php echo esc_url(wp_lostpassword_url()); ?>">忘记密码</a></p>
</section>
<?php else :
$user = wp_get_current_user();
$tab = sanitize_key((string) ($_GET['tab'] ?? 'dashboard'));
$allowed_tabs = ['dashboard','orders','wallet','membership','favorites','social','connections','identity','submissions','rankings','affiliate','after_sales','downloads'];
if (!in_array($tab, $allowed_tabs, true)) $tab = 'dashboard';
$account = jl_get_account($user->ID);
$membership = jl_get_membership($user->ID);
$counts = jl_follow_counts($user->ID);
$nav = [
    'dashboard'=>'概览','orders'=>'订单','wallet'=>'资产流水','membership'=>'会员','favorites'=>'收藏',
    'social'=>'社交关系','connections'=>'登录与绑定','identity'=>'徽章与认证','submissions'=>'我的投稿','rankings'=>'排行榜','after_sales'=>'售后','downloads'=>'下载记录',
];
if (jl_value_enabled(jl_get_setting('affiliate_enabled', false))) $nav['affiliate'] = '推广与提现';
?>
<?php
$tab_icons = ['dashboard'=>'home','orders'=>'package','wallet'=>'wallet','membership'=>'verified','favorites'=>'heart','social'=>'user','connections'=>'shield','identity'=>'verified','submissions'=>'edit','rankings'=>'trend','affiliate'=>'trend','after_sales'=>'reply','downloads'=>'download'];
?>
<div class="jl-user-shell">
<aside class="jl-user-sidebar">
  <div class="jl-user-summary"><?php echo get_avatar($user->ID, 96); ?><div><h2><?php echo esc_html($user->display_name); ?></h2><p><?php echo esc_html(jl_membership_label($membership)); ?> · <?php echo esc_html((string) $counts['followers']); ?> 粉丝</p><?php echo do_shortcode('[jl_badges user_id="'.$user->ID.'"]'); ?></div></div>
  <nav class="jl-user-nav"><?php foreach ($nav as $key=>$label) : ?><a class="<?php echo $tab === $key ? 'is-active' : ''; ?>" href="<?php echo esc_url(add_query_arg('tab', $key, home_url('/user/'))); ?>"><?php echo jl_ui_icon($tab_icons[$key] ?? 'more', 16); ?><span><?php echo esc_html($label); ?></span></a><?php endforeach; ?><a href="<?php echo esc_url(wp_logout_url(home_url('/'))); ?>"><?php echo jl_ui_icon('external',16); ?><span>退出登录</span></a></nav>
</aside>
<div class="jl-user-content">
<?php if ($tab === 'dashboard') : ?>
<section class="jl-panel"><div class="jl-section-heading"><div><h2>账户概览</h2><p>欢迎回来，查看你的账户资产与社区动态</p></div></div>
  <div class="jl-dashboard-grid">
    <div class="jl-dashboard-card"><span class="jl-dashboard-card__icon"><?php echo jl_ui_icon('wallet',18); ?></span><strong>¥<?php echo esc_html((string)$account['balance']); ?></strong><span>账户余额</span></div>
    <div class="jl-dashboard-card"><span class="jl-dashboard-card__icon"><?php echo jl_ui_icon('star',18); ?></span><strong><?php echo esc_html((string)$account['points']); ?></strong><span>可用积分</span></div>
    <div class="jl-dashboard-card"><span class="jl-dashboard-card__icon"><?php echo jl_ui_icon('trend',18); ?></span><strong><?php echo esc_html((string)$account['experience']); ?></strong><span>成长经验</span></div>
    <div class="jl-dashboard-card"><span class="jl-dashboard-card__icon"><?php echo jl_ui_icon('bell',18); ?></span><strong><?php echo esc_html((string)jl_notification_unread_count($user->ID)); ?></strong><span>未读消息</span></div>
  </div>
  <div class="jl-dashboard-actions"><?php echo do_shortcode('[jl_signin]'); ?><a class="jl-button jl-button--ghost" href="<?php echo esc_url(home_url('/message/')); ?>"><?php echo jl_ui_icon('bell',15); ?>消息中心</a><a class="jl-button jl-button--ghost" href="<?php echo esc_url(home_url('/cart/')); ?>"><?php echo jl_ui_icon('cart',15); ?>购物车（<?php echo esc_html((string) jl_cart_count($user->ID)); ?>）</a></div>
  <p class="jl-action-message" aria-live="polite"></p>
</section>

<?php elseif ($tab === 'orders') : $orders = jl_get_user_orders($user->ID); $gateways = jl_enabled_payment_gateways(); ?>
<section class="jl-panel"><h2>我的订单</h2>
<?php if (!$orders) : ?><?php echo jl_ui_empty('暂无订单', '购买内容或商品后，订单会显示在这里。', 'package'); ?><?php else : ?><div class="jl-order-list">
<?php foreach ($orders as $order) : $order_items = jl_get_order_items((int)$order['id']); ?>
<article class="jl-order-card">
    <div class="jl-order-card__head"><div><strong><?php echo esc_html($order['subject']); ?></strong><div class="jl-order-card__meta"><span><?php echo esc_html($order['order_no']); ?></span><span><?php echo esc_html($order['created_at']); ?></span><?php echo jl_ui_status_label((string)$order['status']); ?></div></div><div class="jl-order-card__total"><?php echo esc_html(function_exists('jl_format_order_total') ? jl_format_order_total($order) : strtoupper((string)$order['currency']).' '.$order['total']); ?></div></div>
    <div class="jl-order-actions">
    <?php if ($order['status'] === 'pending') : ?>
        <button class="jl-button" data-jl-pay-order data-order-id="<?php echo (int)$order['id']; ?>" data-pay="balance">余额支付</button>
        <?php if ((int) $order['points_total'] > 0) : ?><button class="jl-button jl-button--secondary" data-jl-pay-order data-order-id="<?php echo (int)$order['id']; ?>" data-pay="points">积分支付</button><?php endif; ?>
        <?php foreach ($gateways as $gateway=>$info) : ?><button class="jl-button jl-button--ghost" data-jl-pay-order data-order-id="<?php echo (int)$order['id']; ?>" data-pay="<?php echo esc_attr($gateway); ?>"><?php echo esc_html($info['label']); ?></button><?php endforeach; ?>
        <button data-jl-close-order data-order-id="<?php echo (int)$order['id']; ?>">关闭</button>
    <?php elseif (in_array($order['status'], ['paid','completed'], true)) : ?>
        <button data-jl-refund data-order-id="<?php echo (int)$order['id']; ?>">整单退款</button>
        <details class="jl-after-sale-inline"><summary>部分退款 / 换货 / 维修</summary><form data-jl-after-sale-form><input type="hidden" name="order_id" value="<?php echo (int)$order['id']; ?>"><select name="type"><option value="refund">部分退款</option><option value="exchange">换货</option><option value="repair">维修</option></select><div class="jl-after-sale-items"><?php foreach($order_items as $order_item): ?><label><span><?php echo esc_html($order_item['title']); ?>（购买 <?php echo (int)$order_item['quantity']; ?>）</span><input type="number" name="items[<?php echo (int)$order_item['id']; ?>]" min="0" max="<?php echo (int)$order_item['quantity']; ?>" value="0" aria-label="申请数量"></label><?php endforeach; ?></div><textarea name="reason" required placeholder="说明问题、申请数量和希望的处理方式"></textarea><button class="jl-button" type="submit">提交售后</button><p class="jl-action-message" aria-live="polite"></p></form></details>
        <?php if (jl_value_enabled(jl_get_setting('invoice_enabled', false))) : ?><details class="jl-invoice-inline"><summary>申请发票</summary><form data-jl-invoice-form><input type="hidden" name="order_id" value="<?php echo (int)$order['id']; ?>"><select name="type"><option value="personal">个人</option><option value="company">企业</option></select><input name="title" required placeholder="发票抬头"><input name="tax_no" placeholder="企业税号"><input type="email" name="email" required value="<?php echo esc_attr($user->user_email); ?>" placeholder="接收邮箱"><button class="jl-button" type="submit">提交申请</button><p class="jl-action-message" aria-live="polite"></p></form></details><?php endif; ?>
    <?php endif; ?>
    <?php if (!empty($order['extra']['shipping_status'])) : ?><small class="jl-shipping-line">物流：<?php echo esc_html((string)($order['extra']['shipping_company'] ?? '')); ?> <?php echo esc_html((string)($order['extra']['tracking_no'] ?? '')); ?></small><?php endif; ?>
    <?php echo jl_render_order_deliveries($order); ?>
    </div>
</article>
<?php endforeach; ?></div><?php endif; ?>
<p class="jl-action-message" aria-live="polite"></p>

</section>

<?php elseif ($tab === 'wallet') : $ledger = jl_get_account_ledger($user->ID); ?>
<section class="jl-card jl-panel"><h2>资产与流水</h2><?php echo do_shortcode('[jl_account]'); ?><?php if (!$ledger) : ?><?php echo jl_ui_empty('暂无账户流水', '资产发生变化后会显示详细记录。', 'wallet'); ?><?php else : ?><div class="jl-table-wrap"><table class="jl-table"><thead><tr><th>时间</th><th>资产</th><th>变动</th><th>变动后</th><th>说明</th></tr></thead><tbody><?php foreach ($ledger as $row) : ?><tr><td><?php echo esc_html($row['created_at']); ?></td><td><?php echo esc_html($row['asset']); ?></td><td><?php echo esc_html($row['amount']); ?></td><td><?php echo esc_html($row['balance_after']); ?></td><td><?php echo esc_html($row['note']); ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?></section>

<?php elseif ($tab === 'membership') : ?>
<section class="jl-card jl-panel"><h2>会员中心</h2><p>当前：<strong><?php echo esc_html(jl_membership_label($membership)); ?></strong><?php if ($membership['expires_at']) : ?>，到期时间 <?php echo esc_html(get_date_from_gmt($membership['expires_at'], 'Y-m-d H:i:s')); ?><?php endif; ?></p><?php echo do_shortcode('[jl_membership]'); ?></section>

<?php elseif ($tab === 'favorites') : ?>
<section class="jl-card jl-panel"><h2>我的收藏</h2><?php $all = array_merge(jl_get_favorites($user->ID, 'post'), jl_get_favorites($user->ID, 'forum_post'), jl_get_favorites($user->ID, 'shop_product')); if (!$all) : ?><p>暂无收藏。</p><?php else : ?><ul class="jl-favorite-list"><?php foreach ($all as $post_id) : if (!get_post($post_id)) continue; ?><li><a href="<?php echo esc_url(get_permalink($post_id)); ?>"><?php echo esc_html(get_the_title($post_id)); ?></a><small><?php echo esc_html(get_post_type($post_id)); ?></small></li><?php endforeach; ?></ul><?php endif; ?></section>

<?php elseif ($tab === 'social') : $following = jl_get_following($user->ID); $followers = jl_get_followers($user->ID); ?>
<section class="jl-card jl-panel"><h2>社交关系</h2><div class="jl-social-columns"><div><h3>我的关注（<?php echo count($following); ?>）</h3><?php if (!$following) : ?><p>暂未关注其他用户。</p><?php else : ?><ul class="jl-user-list"><?php foreach ($following as $uid) : $u=get_userdata($uid); if(!$u)continue; ?><li><?php echo get_avatar($uid,40); ?><a href="<?php echo esc_url(get_author_posts_url($uid)); ?>"><?php echo esc_html($u->display_name); ?></a><?php echo do_shortcode('[jl_follow_button user_id="'.$uid.'"]'); ?></li><?php endforeach; ?></ul><?php endif; ?></div><div><h3>我的粉丝（<?php echo count($followers); ?>）</h3><?php if (!$followers) : ?><p>暂时还没有粉丝。</p><?php else : ?><ul class="jl-user-list"><?php foreach ($followers as $uid) : $u=get_userdata($uid); if(!$u)continue; ?><li><?php echo get_avatar($uid,40); ?><a href="<?php echo esc_url(get_author_posts_url($uid)); ?>"><?php echo esc_html($u->display_name); ?></a><a class="jl-button jl-button--ghost" href="<?php echo esc_url(add_query_arg('with',$uid,home_url('/message/'))); ?>">私信</a></li><?php endforeach; ?></ul><?php endif; ?></div></div></section>

<?php elseif ($tab === 'connections') : $connections = jl_get_user_social_accounts($user->ID); ?>
<section class="jl-card jl-panel"><h2>登录方式与账号绑定</h2><p class="jl-muted">绑定新的社交账号前，请确认当前浏览器仍处于你的账号登录状态。系统使用一次性 state 与 PKCE（平台支持时）校验回调。</p><?php echo do_shortcode('[jl_social_login]'); ?>
<?php if (!$connections) : ?><p>尚未绑定第三方账号。</p><?php else : ?><div class="jl-connection-list"><?php foreach ($connections as $connection) : ?><article><div><strong><?php echo esc_html(ucfirst((string)$connection['provider'])); ?></strong><small><?php echo esc_html((string)($connection['display_name'] ?: $connection['email'] ?: $connection['provider_user_id'])); ?></small></div><button type="button" data-jl-unbind-social data-provider="<?php echo esc_attr($connection['provider']); ?>">解绑</button></article><?php endforeach; ?></div><?php endif; ?><p class="jl-action-message" aria-live="polite"></p></section>

<?php elseif ($tab === 'identity') : ?>
<section class="jl-card jl-panel"><h2>徽章与认证</h2><h3>我的徽章</h3><?php echo do_shortcode('[jl_badges user_id="'.$user->ID.'"]'); ?><h3>认证申请</h3><?php echo do_shortcode('[jl_certification_form]'); ?></section>

<?php elseif ($tab === 'submissions') : $my_posts=get_posts(['post_type'=>'post','author'=>$user->ID,'post_status'=>['publish','pending','draft'],'numberposts'=>100,'orderby'=>'date','order'=>'DESC']); ?>
<section class="jl-card jl-panel"><div class="jl-section-heading"><h2>我的投稿</h2><a class="jl-button" href="<?php echo esc_url(home_url('/submit/')); ?>">新建投稿</a></div><?php if(!$my_posts):?><?php echo jl_ui_empty('暂无投稿', '发布你的第一篇内容。', 'edit'); ?><?php else:?><div class="jl-table-wrap"><table class="jl-table"><thead><tr><th>标题</th><th>状态</th><th>时间</th><th></th></tr></thead><tbody><?php foreach($my_posts as $item):?><tr><td><?php echo esc_html($item->post_title);?></td><td><?php echo esc_html($item->post_status);?></td><td><?php echo esc_html($item->post_date);?></td><td><a href="<?php echo esc_url(home_url('/submit/edit/'.$item->ID.'/'));?>">编辑</a><?php if($item->post_status==='publish'):?> · <a href="<?php echo esc_url(get_permalink($item));?>">查看</a><?php endif;?></td></tr><?php endforeach;?></tbody></table></div><?php endif;?></section>

<?php elseif ($tab === 'rankings') : ?>
<section class="jl-card jl-panel"><h2>用户排行榜</h2><h3>经验排行</h3><?php echo do_shortcode('[jl_ranking metric="experience" limit="20"]');?><h3>粉丝排行</h3><?php echo do_shortcode('[jl_ranking metric="followers" limit="20"]');?></section>

<?php elseif ($tab === 'affiliate') : ?>
<section class="jl-card jl-panel"><?php echo do_shortcode('[jl_affiliate_center]'); ?></section>

<?php elseif ($tab === 'after_sales') : $sales = jl_get_user_after_sales($user->ID); ?>
<section class="jl-card jl-panel"><h2>我的售后</h2><?php if (!$sales) : ?><p>暂无售后申请。可在“订单”中按商品数量发起退款、换货或维修。</p><?php else : ?><div class="jl-after-sale-list"><?php foreach($sales as $row): $messages=jl_get_after_sale_messages((int)$row['id'],$user->ID); $shipping=jl_get_shipping_events((int)$row['order_id'],(int)$row['id']); ?><article class="jl-after-sale-card"><header><div><strong>售后单 #<?php echo (int)$row['id']; ?></strong><small>订单 #<?php echo (int)$row['order_id']; ?> · <?php echo esc_html($row['type']); ?></small></div><?php echo jl_ui_status_label((string)$row['status']); ?></header><p><?php echo esc_html($row['reason']); ?></p><ul><?php foreach((array)$row['items'] as $item): ?><li><?php echo esc_html((string)($item['title']??'')); ?> × <?php echo (int)($item['quantity']??0); ?></li><?php endforeach; ?></ul><?php if(!empty($row['requested_amount'])):?><p><strong>申请退款金额：</strong><?php echo esc_html(jl_format_money($row['requested_amount'])); ?></p><?php endif; ?><?php if($row['admin_note']):?><div class="jl-notice"><?php echo esc_html($row['admin_note']); ?></div><?php endif; ?><div class="jl-after-sale-thread"><?php foreach($messages as $message): ?><div class="<?php echo (int)$message['user_id']===$user->ID?'is-user':'is-admin'; ?>"><small><?php echo (int)$message['user_id']===$user->ID?'我':'客服'; ?> · <?php echo esc_html($message['created_at']); ?></small><p><?php echo nl2br(esc_html($message['message'])); ?></p></div><?php endforeach; ?></div><form data-jl-after-sale-message><input type="hidden" name="after_sale_id" value="<?php echo (int)$row['id']; ?>"><textarea name="message" required placeholder="补充说明或回复客服"></textarea><button class="jl-button jl-button--ghost" type="submit">发送消息</button><p class="jl-action-message" aria-live="polite"></p></form><?php if(in_array($row['status'],['approved','awaiting_return'],true)): ?><form data-jl-after-sale-return><input type="hidden" name="after_sale_id" value="<?php echo (int)$row['id']; ?>"><input name="company" placeholder="快递公司"><input name="tracking_no" required placeholder="退货物流单号"><button class="jl-button" type="submit">提交退货物流</button><p class="jl-action-message" aria-live="polite"></p></form><?php endif; ?><?php if($shipping):?><details><summary>物流记录</summary><ul><?php foreach($shipping as $event):?><li><?php echo esc_html($event['direction'].' · '.$event['company'].' · '.$event['tracking_no']); ?></li><?php endforeach;?></ul></details><?php endif; ?></article><?php endforeach; ?></div><?php endif; ?></section>

<?php elseif ($tab === 'downloads') : global $wpdb; $logs = $wpdb->get_results($wpdb->prepare('SELECT * FROM ' . jl_db_table('download_logs') . ' WHERE user_id=%d ORDER BY id DESC LIMIT 50', $user->ID), ARRAY_A); ?>
<section class="jl-card jl-panel"><h2>下载记录</h2><?php if (!$logs) : ?><?php echo jl_ui_empty('暂无下载记录', '下载资源后会显示在这里。', 'download'); ?><?php else : ?><div class="jl-table-wrap"><table class="jl-table"><thead><tr><th>资源</th><th>附件</th><th>状态</th><th>传输</th><th>时间</th></tr></thead><tbody><?php foreach ($logs as $row) : ?><tr><td><a href="<?php echo esc_url(get_permalink((int) $row['post_id'])); ?>"><?php echo esc_html(get_the_title((int) $row['post_id'])); ?></a></td><td><?php echo esc_html((string) ((int) $row['attachment_index'] + 1)); ?></td><td><?php echo esc_html((string)($row['status']??'completed')); ?></td><td><?php echo esc_html(size_format((int)($row['bytes_sent']??0))); ?> / <?php echo esc_html(size_format((int)($row['file_size']??0))); ?></td><td><?php echo esc_html($row['created_at']); ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?></section>
<?php endif; ?>
</div></div>
<?php endif; ?>
</div>
<?php get_footer(); ?>
