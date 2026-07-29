<!doctype html>
<html <?php language_attributes(); ?>>
<head><meta charset="<?php bloginfo('charset'); ?>"><meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover"><?php wp_head(); ?></head>
<body <?php body_class(); ?>><?php wp_body_open(); ?>
<?php if((string)jl_get_theme_value('topbar_position','above')==='above')jl_render_topbar(); ?>
<header class="jl-header jl-header--<?php echo esc_attr(jl_current_header_layout());?> <?php echo jl_value_enabled(jl_get_theme_value('nav_fixed',true))?'is-fixed':'';?> <?php echo jl_value_enabled(jl_get_theme_value('header_hide_on_scroll',false))?'is-auto-hide':'';?>" data-jl-header>
  <div class="jl-container jl-header__inner">
    <a class="jl-brand" href="<?php echo esc_url(home_url('/')); ?>">
      <?php $logo=jl_get_logo_url();if($logo):?><img src="<?php echo esc_url($logo);?>" alt="<?php echo esc_attr(get_bloginfo('name'));?>"><?php endif;?>
      <?php if(!$logo||jl_value_enabled(jl_get_theme_value('brand_text_enabled',false))):?><span class="jl-brand__text"><strong><?php bloginfo('name');?></strong><?php if(jl_value_enabled(jl_get_theme_value('brand_tagline_enabled',false))):?><small><?php bloginfo('description');?></small><?php endif;?></span><?php endif;?>
    </a>
    <button class="jl-menu-toggle" type="button" aria-expanded="false" aria-controls="jl-primary-menu">☰</button>
    <nav id="jl-primary-menu" class="jl-nav" aria-label="主导航"><?php wp_nav_menu(['theme_location'=>'primary','container'=>false,'fallback_cb'=>'wp_page_menu']);?></nav>
    <div class="jl-actions">
      <?php if(jl_value_enabled(jl_get_theme_value('header_search',true))):?><button class="jl-icon-btn" data-jl-search type="button" aria-label="搜索">⌕</button><?php endif;?>
      <?php if(jl_value_enabled(jl_get_theme_value('dark_toggle',true))):?><button class="jl-icon-btn" data-jl-dark type="button" aria-label="切换深色模式">◐</button><?php endif;?>
      <?php if(is_user_logged_in()&&jl_value_enabled(jl_get_theme_value('header_cart',true))):?><a class="jl-icon-link" href="<?php echo esc_url(home_url('/cart/'));?>">购物车<sup><?php echo (int)jl_cart_count();?></sup></a><?php endif;?>
      <?php if(is_user_logged_in()&&jl_value_enabled(jl_get_theme_value('header_messages',true))):?><a class="jl-icon-link" href="<?php echo esc_url(home_url('/message/'));?>">消息<sup><?php echo (int)jl_notification_unread_count(get_current_user_id());?></sup></a><?php endif;?>
      <?php if(jl_value_enabled(jl_get_theme_value('header_user',true))):?><a class="jl-user-link" href="<?php echo esc_url(home_url('/user/'));?>"><?php echo is_user_logged_in()?'个人中心':esc_html((string)jl_get_theme_value('header_login_text','登录'));?></a><?php endif;?>
      <?php if(jl_value_enabled(jl_get_theme_value('header_cta_enabled',false))):?><a class="jl-button jl-header-cta" href="<?php echo esc_url(is_user_logged_in()?home_url('/submit/'):wp_login_url(home_url('/submit/')));?>"><?php echo esc_html((string)jl_get_theme_value('header_cta_text','发布内容'));?></a><?php endif;?>
    </div>
  </div>
</header>
<?php if((string)jl_get_theme_value('topbar_position','above')==='below')jl_render_topbar(); ?>
<?php if(jl_value_enabled(jl_get_theme_value('header_search',true))):?><div class="jl-search-panel jl-search-panel--<?php echo esc_attr((string)jl_get_theme_value('search_style','overlay'));?>" hidden><button type="button" class="jl-search-close" data-jl-search-close aria-label="关闭">×</button><div class="jl-container"><h2>搜索</h2><?php get_search_form();?></div></div><?php endif;?>
<main class="jl-main">
