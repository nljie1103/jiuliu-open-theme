<?php

defined('ABSPATH') || exit;

function jl_asset_url(string $value): string
{
    $value = trim($value);
    if ($value === '') {
        return '';
    }
    if (str_starts_with($value, '//')) {
        return (is_ssl() ? 'https:' : 'http:') . $value;
    }
    if (str_starts_with($value, '/')) {
        return home_url($value);
    }
    return $value;
}

function jl_get_logo_url(): string
{
    $configured=(string)jl_get_theme_value('site_logo','');
    if($configured!=='')return jl_asset_url($configured);
    $custom_logo_id=(int)get_theme_mod('custom_logo');
    if($custom_logo_id){$url=wp_get_attachment_image_url($custom_logo_id,'full');if($url)return $url;}
    return '';
}

function jl_get_legacy_slides(): array
{
    $slides = jl_get_option('header_slider', []);
    if (!is_array($slides)) {
        return [];
    }

    $result = [];
    foreach ($slides as $slide) {
        if (!is_array($slide) || !empty($slide['hide'])) {
            continue;
        }
        $background = jl_asset_url((string) ($slide['background'] ?? ''));
        if ($background === '') {
            continue;
        }

        $text = is_array($slide['text'] ?? null) ? $slide['text'] : [];
        $link = is_array($slide['link'] ?? null) ? $slide['link'] : [];
        $result[] = [
            'background' => $background,
            'title'      => sanitize_text_field((string) ($text['title'] ?? '')),
            'desc'       => sanitize_text_field((string) ($text['desc'] ?? '')),
            'url'        => jl_asset_url((string) ($link['url'] ?? '')),
            'target'     => !empty($link['target']) ? '_blank' : '_self',
        ];
    }
    return $result;
}

function jl_get_slider_interval(): int
{
    $seconds = (int) jl_get_theme_value('hero_interval', 6);
    return max(2, min(60, $seconds)) * 1000;
}

function jl_render_post_card(?WP_Post $post = null, string $layout = ''): void
{
    $post = $post ?: get_post();
    if (!$post) {
        return;
    }
    setup_postdata($post);
    if ($layout === '') $layout = (string) jl_get_theme_value('archive_layout', 'grid');
    get_template_part('template-parts/post', 'card', ['layout'=>$layout]);
    wp_reset_postdata();
}

function jl_get_product_price(int $post_id): string
{
    foreach (['_jl_price', 'shop_price', 'price', 'product_price', 'zibpay_price'] as $key) {
        $value = get_post_meta($post_id, $key, true);
        if ($value !== '' && is_numeric($value)) {
            return number_format_i18n((float) $value, 2);
        }
    }
    return '';
}


function jl_reading_time(int $post_id=0): int
{
    $post=get_post($post_id?:get_the_ID()); if(!$post)return 1;
    $text=wp_strip_all_tags(strip_shortcodes($post->post_content));
    return max(1,(int)ceil(mb_strlen($text)/500));
}

function jl_should_show_sidebar(string $context='archive'): bool
{
    if(!jl_value_enabled(jl_get_theme_value('sidebar_enabled',true)))return false;
    if(is_singular()){ $appearance=jl_get_page_appearance(); if(($appearance['sidebar']??'inherit')==='none')return false; if(in_array(($appearance['sidebar']??'inherit'),['left','right'],true))return is_active_sidebar('primary-sidebar'); }
    $key=match($context){'home'=>'sidebar_home','search'=>'sidebar_search','single'=>'single_sidebar','page'=>'sidebar_page','forum'=>'sidebar_forum','shop'=>'sidebar_shop',default=>'sidebar_archive'};
    return jl_value_enabled(jl_get_theme_value($key,true))&&is_active_sidebar('primary-sidebar');
}

function jl_layout_classes(string $context='archive'): string
{
    $classes=['jl-layout'];
    if(!jl_should_show_sidebar($context))$classes[]='jl-layout--full';
    if((string)jl_get_theme_value('sidebar_position','right')==='left')$classes[]='jl-layout--sidebar-left';
    return implode(' ',$classes);
}
