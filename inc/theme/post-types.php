<?php
/**
 * Registers data types used by existing forum/shop records when no other
 * implementation already registered them.
 */

defined('ABSPATH') || exit;

add_action('init', static function (): void {
    if (!post_type_exists('plate')) {
        register_post_type('plate', [
            'labels' => ['name' => '论坛版块', 'singular_name' => '版块'],
            'public' => true,
            'show_ui' => true,
            'show_in_rest' => true,
            'hierarchical' => true,
            'supports' => ['title', 'excerpt', 'author', 'thumbnail'],
            'rewrite' => ['slug' => 'forum', 'with_front' => false],
            'has_archive' => 'forums',
            'menu_icon' => 'dashicons-buddicons-forums',
        ]);
    }

    if (!taxonomy_exists('plate_cat')) {
        register_taxonomy('plate_cat', ['plate'], [
            'labels' => ['name' => '版块分类', 'singular_name' => '版块分类'],
            'public' => true,
            'hierarchical' => true,
            'show_ui' => true,
            'show_in_rest' => true,
            'rewrite' => ['slug' => 'forum-category', 'with_front' => false],
        ]);
    }

    if (!post_type_exists('forum_post')) {
        register_post_type('forum_post', [
            'labels' => ['name' => '论坛帖子', 'singular_name' => '帖子'],
            'public' => true,
            'show_ui' => true,
            'show_in_rest' => true,
            'supports' => ['title', 'editor', 'excerpt', 'comments', 'author', 'thumbnail'],
            'rewrite' => ['slug' => 'forum-post', 'with_front' => false],
            'has_archive' => 'forum-posts',
            'menu_icon' => 'dashicons-buddicons-topics',
        ]);
    }

    foreach ([
        'forum_topic' => ['话题', false],
        'forum_tag'   => ['论坛标签', false],
    ] as $taxonomy => [$label, $hierarchical]) {
        if (!taxonomy_exists($taxonomy)) {
            register_taxonomy($taxonomy, ['forum_post'], [
                'labels' => ['name' => $label, 'singular_name' => $label],
                'public' => true,
                'hierarchical' => $hierarchical,
                'show_ui' => true,
                'show_in_rest' => true,
            ]);
        }
    }

    if (!post_type_exists('shop_product')) {
        register_post_type('shop_product', [
            'labels' => ['name' => '商城商品', 'singular_name' => '商品'],
            'public' => true,
            'show_ui' => true,
            'show_in_rest' => true,
            'supports' => ['title', 'editor', 'comments', 'author', 'thumbnail', 'excerpt'],
            'rewrite' => ['slug' => 'shop', 'with_front' => false],
            'has_archive' => 'shop',
            'menu_icon' => 'dashicons-store',
        ]);
    }

    foreach ([
        'shop_cat'      => ['商品分类', true],
        'shop_discount' => ['优惠活动', false],
        'shop_tag'      => ['商品标签', false],
    ] as $taxonomy => [$label, $hierarchical]) {
        if (!taxonomy_exists($taxonomy)) {
            register_taxonomy($taxonomy, ['shop_product'], [
                'labels' => ['name' => $label, 'singular_name' => $label],
                'public' => true,
                'hierarchical' => $hierarchical,
                'show_ui' => true,
                'show_in_rest' => true,
            ]);
        }
    }
}, 20);
