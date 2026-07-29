<?php

defined('ABSPATH') || exit;

add_action('after_setup_theme', static function (): void {
    load_theme_textdomain('jiuliu-open', JL_THEME_PATH . '/languages');
    add_theme_support('title-tag');
    add_theme_support('post-thumbnails');
    add_theme_support('automatic-feed-links');
    add_theme_support('responsive-embeds');
    add_theme_support('custom-logo', ['height' => 120, 'width' => 500, 'flex-height' => true, 'flex-width' => true]);
    add_theme_support('html5', ['search-form', 'comment-form', 'comment-list', 'gallery', 'caption', 'style', 'script']);
    register_nav_menus(['primary' => __('主导航', 'jiuliu-open'), 'mobile' => __('移动端导航', 'jiuliu-open'), 'footer' => __('底部导航', 'jiuliu-open')]);
});

add_action('widgets_init', static function (): void {
    foreach (['primary-sidebar' => __('主侧边栏', 'jiuliu-open'), 'footer-1' => __('底部区域一', 'jiuliu-open'), 'footer-2' => __('底部区域二', 'jiuliu-open'), 'footer-3' => __('底部区域三', 'jiuliu-open'), 'footer-4' => __('底部区域四', 'jiuliu-open')] as $id => $name) {
        register_sidebar(['name' => $name, 'id' => $id, 'before_widget' => '<section id="%1$s" class="jl-widget %2$s">', 'after_widget' => '</section>', 'before_title' => '<h2 class="jl-widget__title">', 'after_title' => '</h2>']);
    }
});

add_filter('excerpt_length', static fn (): int => 90, 999);
add_filter('excerpt_more', static fn (): string => '…');

add_action('after_switch_theme', static function (): void {
    $role = get_role('administrator');
    if ($role) $role->add_cap('jl_moderate_forum');
});
