<!doctype html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo('charset'); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<?php wp_head(); ?>
</head>
<body <?php body_class(); ?>><?php wp_body_open(); ?>
<?php if ((string) jl_get_theme_value('topbar_position', 'above') === 'above') jl_render_topbar(); ?>
<header class="jl-header jl-header--<?php echo esc_attr(jl_current_header_layout()); ?> <?php echo jl_value_enabled(jl_get_theme_value('nav_fixed', true)) ? 'is-fixed' : ''; ?> <?php echo jl_value_enabled(jl_get_theme_value('header_hide_on_scroll', false)) ? 'is-auto-hide' : ''; ?>" data-jl-header>
  <div class="jl-container jl-header__inner">
    <a class="jl-brand" href="<?php echo esc_url(home_url('/')); ?>" aria-label="<?php echo esc_attr(get_bloginfo('name')); ?>">
      <?php $logo = jl_get_logo_url(); if ($logo) : ?>
        <img src="<?php echo esc_url($logo); ?>" alt="<?php echo esc_attr(get_bloginfo('name')); ?>">
      <?php else : ?>
        <span class="jl-brand__mark">九</span>
      <?php endif; ?>
      <?php if (!$logo || jl_value_enabled(jl_get_theme_value('brand_text_enabled', false))) : ?>
        <span class="jl-brand__text"><strong><?php bloginfo('name'); ?></strong><?php if (jl_value_enabled(jl_get_theme_value('brand_tagline_enabled', false))) : ?><small><?php bloginfo('description'); ?></small><?php endif; ?></span>
      <?php endif; ?>
    </a>
    <nav id="jl-primary-menu" class="jl-nav" aria-label="主导航"><?php wp_nav_menu(['theme_location' => 'primary', 'container' => false, 'fallback_cb' => 'wp_page_menu']); ?></nav>
    <div class="jl-actions">
      <?php if (jl_value_enabled(jl_get_theme_value('header_search', true))) : ?><button class="jl-icon-btn" data-jl-search data-jl-ripple type="button" aria-label="搜索"><?php echo jl_ui_icon('search', 19); ?></button><?php endif; ?>
      <?php if (jl_value_enabled(jl_get_theme_value('dark_toggle', true))) : ?><button class="jl-icon-btn" data-jl-dark data-jl-ripple type="button" aria-label="切换深色模式"><span class="jl-dark-icon"><?php echo jl_ui_icon('moon', 19); ?></span></button><?php endif; ?>
      <?php if (is_user_logged_in() && jl_value_enabled(jl_get_theme_value('header_cart', true))) : ?><a class="jl-action-icon" href="<?php echo esc_url(home_url('/cart/')); ?>" aria-label="购物车"><?php echo jl_ui_icon('cart', 19); ?><sup><?php echo (int) jl_cart_count(); ?></sup></a><?php endif; ?>
      <?php if (is_user_logged_in() && jl_value_enabled(jl_get_theme_value('header_messages', true))) : ?><a class="jl-action-icon" href="<?php echo esc_url(home_url('/message/')); ?>" aria-label="消息"><?php echo jl_ui_icon('bell', 19); ?><sup><?php echo (int) jl_notification_unread_count(get_current_user_id()); ?></sup></a><?php endif; ?>
      <?php if (jl_value_enabled(jl_get_theme_value('header_user', true))) : ?>
        <a class="jl-user-link" href="<?php echo esc_url(home_url('/user/')); ?>">
          <?php if (is_user_logged_in()) : echo get_avatar(get_current_user_id(), 28); ?><span><?php echo esc_html(wp_get_current_user()->display_name); ?></span><?php else : echo jl_ui_icon('user', 18); ?><span><?php echo esc_html((string) jl_get_theme_value('header_login_text', '登录')); ?></span><?php endif; ?>
        </a>
      <?php endif; ?>
      <?php if (jl_value_enabled(jl_get_theme_value('header_cta_enabled', false))) : ?><a class="jl-button jl-header-cta" data-jl-ripple href="<?php echo esc_url(is_user_logged_in() ? home_url('/submit/') : wp_login_url(home_url('/submit/'))); ?>"><?php echo jl_ui_icon('plus', 16); ?><?php echo esc_html((string) jl_get_theme_value('header_cta_text', '发布内容')); ?></a><?php endif; ?>
      <button class="jl-menu-toggle" type="button" aria-expanded="false" aria-controls="jl-primary-menu" aria-label="打开导航"><?php echo jl_ui_icon('menu', 20); ?></button>
    </div>
  </div>
</header>
<?php if ((string) jl_get_theme_value('topbar_position', 'above') === 'below') jl_render_topbar(); ?>
<?php if (jl_value_enabled(jl_get_theme_value('header_search', true))) : ?>
<div class="jl-search-panel jl-search-panel--<?php echo esc_attr((string) jl_get_theme_value('search_style', 'overlay')); ?>" hidden>
  <div class="jl-container"><button type="button" class="jl-search-close" data-jl-search-close aria-label="关闭"><?php echo jl_ui_icon('close', 18); ?></button><h2>搜索站内内容</h2><?php get_search_form(); ?></div>
</div>
<?php endif; ?>
<main class="jl-main">
