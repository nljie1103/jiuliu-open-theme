</main>
<?php if (!jl_should_hide_footer() && jl_value_enabled(jl_get_theme_value('footer_enabled', true))) : ?>
<footer class="jl-footer jl-footer--<?php echo esc_attr((string) jl_get_theme_value('footer_layout', 'columns')); ?>">
  <div class="jl-container jl-footer__grid jl-cols-<?php echo (int) jl_get_theme_value('footer_columns', 4); ?>">
    <div class="jl-footer-brand"><strong><?php bloginfo('name'); ?></strong><p><?php echo wp_kses_post((string) jl_get_theme_value('footer_text', get_bloginfo('description'))); ?></p></div>
    <?php for ($i = 1; $i <= 4; $i++) if (is_active_sidebar('footer-' . $i)) dynamic_sidebar('footer-' . $i); ?>
  </div>
  <div class="jl-container jl-footer__bottom">
    <span><?php $copyright = (string) jl_get_theme_value('footer_copyright', ''); echo esc_html($copyright ?: ('© ' . wp_date('Y') . ' ' . get_bloginfo('name'))); ?></span>
    <?php $icp = (string) jl_get_theme_value('footer_icp', ''); if ($icp) : ?><a href="<?php echo esc_url((string) jl_get_theme_value('footer_icp_url', 'https://beian.miit.gov.cn/')); ?>" rel="nofollow"><?php echo esc_html($icp); ?></a><?php endif; ?>
    <?php if (jl_value_enabled(jl_get_theme_value('footer_menu', true))) wp_nav_menu(['theme_location' => 'footer', 'container' => false, 'fallback_cb' => false]); ?>
  </div>
</footer>
<?php endif; ?>
<?php if (!jl_should_hide_mobile_nav() && jl_value_enabled(jl_get_theme_value('mobile_bottom_nav', true))) : ?>
<nav class="jl-mobile-bottom" aria-label="手机快捷导航">
  <a class="<?php echo is_front_page() ? 'is-current' : ''; ?>" href="<?php echo esc_url(home_url('/')); ?>"><?php echo jl_ui_icon('home', 20); ?><em>首页</em></a>
  <a class="<?php echo is_post_type_archive('forum_post') ? 'is-current' : ''; ?>" href="<?php echo esc_url(get_post_type_archive_link('forum_post') ?: home_url('/')); ?>"><?php echo jl_ui_icon('forum', 20); ?><em>社区</em></a>
  <a class="jl-mobile-publish" href="<?php echo esc_url(home_url('/submit/')); ?>"><span><?php echo jl_ui_icon('plus', 22); ?></span><em>发布</em></a>
  <a class="<?php echo is_post_type_archive('shop_product') ? 'is-current' : ''; ?>" href="<?php echo esc_url(get_post_type_archive_link('shop_product') ?: home_url('/cart/')); ?>"><?php echo jl_ui_icon('store', 20); ?><em>商城</em></a>
  <a class="<?php echo is_page_template('template-user-center.php') ? 'is-current' : ''; ?>" href="<?php echo esc_url(home_url('/user/')); ?>"><?php echo jl_ui_icon('user', 20); ?><em>我的</em></a>
</nav>
<?php endif; ?>
<?php if (jl_value_enabled(jl_get_theme_value('back_to_top', true))) : ?><button class="jl-back-top" type="button" data-jl-back-top aria-label="返回顶部"><?php echo jl_ui_icon('arrow', 18); ?></button><?php endif; ?>
<div class="jl-payment-modal" data-jl-payment-modal hidden><div class="jl-payment-dialog" role="dialog" aria-modal="true" aria-labelledby="jl-payment-title"><button type="button" class="jl-payment-close" data-jl-payment-close aria-label="关闭"><?php echo jl_ui_icon('close', 18); ?></button><h2 id="jl-payment-title">扫码支付</h2><div class="jl-payment-qr" data-jl-payment-qr></div><p class="jl-muted">请使用对应支付 App 扫码。付款后页面会自动检查订单状态。</p><code class="jl-payment-code" data-jl-payment-code></code><p class="jl-action-message" aria-live="polite"></p></div></div>
<?php wp_footer(); ?>
</body></html>
