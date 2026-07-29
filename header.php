<!doctype html>
<html <?php language_attributes(); ?>>
<head><meta charset="<?php bloginfo('charset'); ?>"><meta name="viewport" content="width=device-width, initial-scale=1"><?php wp_head(); ?></head>
<body <?php body_class(); ?>><?php wp_body_open(); ?>
<header class="jl-header <?php echo jl_value_enabled(jl_get_theme_value('nav_fixed',true))?'is-fixed':''; ?>">
  <div class="jl-container jl-header__inner">
    <a class="jl-brand" href="<?php echo esc_url(home_url('/')); ?>"><?php $logo=jl_get_logo_url();if($logo):?><img src="<?php echo esc_url($logo);?>" alt="<?php echo esc_attr(get_bloginfo('name'));?>"><?php else:?><span><?php bloginfo('name');?></span><?php endif;?></a>
    <button class="jl-menu-toggle" type="button" aria-expanded="false" aria-controls="jl-primary-menu">☰</button>
    <nav id="jl-primary-menu" class="jl-nav" aria-label="主导航"><?php wp_nav_menu(['theme_location'=>'primary','container'=>false,'fallback_cb'=>'wp_page_menu']);?></nav>
    <div class="jl-actions">
      <?php if(jl_value_enabled(jl_get_theme_value('header_search',true))):?><button class="jl-icon-btn" data-jl-search type="button" aria-label="搜索">⌕</button><?php endif;?>
      <?php if(jl_value_enabled(jl_get_theme_value('dark_toggle',true))):?><button class="jl-icon-btn" data-jl-dark type="button" aria-label="切换深色模式">◐</button><?php endif;?>
      <?php if(is_user_logged_in()&&jl_value_enabled(jl_get_theme_value('header_cart',true))):?><a class="jl-icon-link" href="<?php echo esc_url(home_url('/cart/'));?>">购物车<sup><?php echo (int)jl_cart_count();?></sup></a><?php endif;?>
      <?php if(is_user_logged_in()&&jl_value_enabled(jl_get_theme_value('header_messages',true))):?><a class="jl-icon-link" href="<?php echo esc_url(home_url('/message/'));?>">消息<sup><?php echo (int)jl_notification_unread_count(get_current_user_id());?></sup></a><?php endif;?>
      <?php if(jl_value_enabled(jl_get_theme_value('header_user',true))):?><a class="jl-user-link" href="<?php echo esc_url(home_url('/user/'));?>"><?php echo is_user_logged_in()?'个人中心':'登录';?></a><?php endif;?>
    </div>
  </div>
</header>
<?php if(jl_value_enabled(jl_get_theme_value('header_search',true))):?><div class="jl-search-panel" hidden><div class="jl-container"><?php get_search_form();?></div></div><?php endif;?>
<main class="jl-main">
