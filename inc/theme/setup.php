<?php

defined('ABSPATH') || exit;

add_action('after_setup_theme', static function (): void {
    load_theme_textdomain('jiuliu-open', JL_THEME_PATH . '/languages');
    add_theme_support('title-tag');
    add_theme_support('post-thumbnails');
    add_theme_support('automatic-feed-links');
    add_theme_support('html5', ['search-form', 'comment-form', 'comment-list', 'gallery', 'caption', 'style', 'script']);
    add_theme_support('custom-logo');
    add_theme_support('responsive-embeds');

    register_nav_menus([
        'primary' => __('主导航', 'jiuliu-open'),
        'footer'  => __('底部导航', 'jiuliu-open'),
    ]);
});

add_action('widgets_init', static function (): void {
    register_sidebar([
        'name'          => __('主侧边栏', 'jiuliu-open'),
        'id'            => 'primary-sidebar',
        'before_widget' => '<section id="%1$s" class="jl-widget %2$s">',
        'after_widget'  => '</section>',
        'before_title'  => '<h2 class="jl-widget__title">',
        'after_title'   => '</h2>',
    ]);
});
