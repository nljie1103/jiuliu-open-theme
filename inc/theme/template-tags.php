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
    $custom_logo_id = (int) get_theme_mod('custom_logo');
    if ($custom_logo_id) {
        $url = wp_get_attachment_image_url($custom_logo_id, 'full');
        if ($url) {
            return $url;
        }
    }

    return jl_asset_url((string) jl_get_option('logo_src', ''));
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
    $seconds = (int) jl_get_nested_option('header_slider_option', ['interval'], 6);
    return max(2, min(60, $seconds)) * 1000;
}

function jl_render_post_card(?WP_Post $post = null): void
{
    $post = $post ?: get_post();
    if (!$post) {
        return;
    }
    setup_postdata($post);
    get_template_part('template-parts/post', 'card');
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
