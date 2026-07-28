<?php get_header(); ?>
<div class="jl-container jl-page-wrap">
<?php if (!is_user_logged_in()) : ?>
<section class="jl-auth"><h1>登录</h1><?php wp_login_form(['redirect' => home_url('/user/')]); ?><p><a href="<?php echo esc_url(wp_registration_url()); ?>">注册账号</a> · <a href="<?php echo esc_url(wp_lostpassword_url()); ?>">忘记密码</a></p></section>
<?php else : $user = wp_get_current_user(); $orders = jl_get_current_user_orders(); ?>
<header class="jl-profile"><div><?php echo get_avatar($user->ID, 96); ?></div><div><h1><?php echo esc_html($user->display_name); ?></h1><p><?php echo esc_html($user->user_email); ?></p><a href="<?php echo esc_url(wp_logout_url(home_url('/'))); ?>">退出登录</a></div></header>
<section class="jl-card"><h2>我的订单</h2><?php if (!$orders) : ?><p>没有可显示的订单，或现有订单表结构尚未完成适配。</p><?php else : ?><div class="jl-table-wrap"><table class="jl-table"><thead><tr><?php foreach (array_keys($orders[0]) as $column) : ?><th><?php echo esc_html($column); ?></th><?php endforeach; ?></tr></thead><tbody><?php foreach ($orders as $order) : ?><tr><?php foreach ($order as $value) : ?><td><?php echo esc_html(is_scalar($value) ? (string) $value : wp_json_encode($value)); ?></td><?php endforeach; ?></tr><?php endforeach; ?></tbody></table></div><?php endif; ?></section>
<?php endif; ?>
</div>
<?php get_footer(); ?>
