<?php
/**
 * Jiuliu UI 2.0 presentation helpers.
 *
 * All icons and markup in this file are independently authored and released
 * with the theme under GPL-2.0-or-later.
 */
defined('ABSPATH') || exit;

function jl_ui_icon(string $name, int $size = 20, string $class = ''): string
{
    $paths = [
        'search' => '<circle cx="11" cy="11" r="7"></circle><path d="m20 20-3.8-3.8"></path>',
        'moon' => '<path d="M20.4 15.2A8.7 8.7 0 0 1 8.8 3.6a8.8 8.8 0 1 0 11.6 11.6Z"></path>',
        'sun' => '<circle cx="12" cy="12" r="4"></circle><path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"></path>',
        'menu' => '<path d="M4 7h16M4 12h16M4 17h16"></path>',
        'close' => '<path d="m6 6 12 12M18 6 6 18"></path>',
        'user' => '<circle cx="12" cy="8" r="4"></circle><path d="M4.5 21a7.5 7.5 0 0 1 15 0"></path>',
        'cart' => '<path d="M3 4h2l2.2 10.2a2 2 0 0 0 2 1.6h7.6a2 2 0 0 0 2-1.6L20 7H6"></path><circle cx="10" cy="20" r="1"></circle><circle cx="18" cy="20" r="1"></circle>',
        'bell' => '<path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9"></path><path d="M10 21h4"></path>',
        'plus' => '<path d="M12 5v14M5 12h14"></path>',
        'home' => '<path d="m3 11 9-8 9 8"></path><path d="M5 10v11h14V10M9 21v-7h6v7"></path>',
        'forum' => '<path d="M4 5h16v11H8l-4 4V5Z"></path><path d="M8 9h8M8 12h5"></path>',
        'store' => '<path d="M4 10v10h16V10"></path><path d="M3 10 5 4h14l2 6"></path><path d="M8 20v-6h8v6"></path><path d="M3 10c0 2 3 2 3 0 0 2 3 2 3 0 0 2 3 2 3 0 0 2 3 2 3 0 0 2 3 2 3 0"></path>',
        'edit' => '<path d="M4 20h4L19 9a2.8 2.8 0 0 0-4-4L4 16v4Z"></path><path d="m13.5 6.5 4 4"></path>',
        'heart' => '<path d="M20.8 5.8a5.5 5.5 0 0 0-7.8 0L12 6.9l-1.1-1.1a5.5 5.5 0 0 0-7.8 7.8L12 21l8.8-7.4a5.5 5.5 0 0 0 0-7.8Z"></path>',
        'bookmark' => '<path d="M6 3h12v18l-6-4-6 4V3Z"></path>',
        'comment' => '<path d="M21 15a4 4 0 0 1-4 4H8l-5 3V7a4 4 0 0 1 4-4h10a4 4 0 0 1 4 4v8Z"></path>',
        'eye' => '<path d="M2.5 12s3.5-7 9.5-7 9.5 7 9.5 7-3.5 7-9.5 7-9.5-7-9.5-7Z"></path><circle cx="12" cy="12" r="3"></circle>',
        'clock' => '<circle cx="12" cy="12" r="9"></circle><path d="M12 7v5l3 2"></path>',
        'calendar' => '<rect x="3" y="5" width="18" height="16" rx="2"></rect><path d="M16 3v4M8 3v4M3 10h18"></path>',
        'arrow' => '<path d="M5 12h14M14 7l5 5-5 5"></path>',
        'chevron' => '<path d="m9 18 6-6-6-6"></path>',
        'tag' => '<path d="M20 13 13 20 4 11V4h7l9 9Z"></path><circle cx="8.5" cy="8.5" r="1.5"></circle>',
        'fire' => '<path d="M12 22c4.4 0 8-3.3 8-7.8 0-3.4-2.2-6.5-5.4-9.2.2 3-1 4.8-2.6 5.8.2-3.8-1.6-6.7-4.5-8.8.2 4.4-3.5 7.1-3.5 11.7C4 18.4 7.6 22 12 22Z"></path>',
        'star' => '<path d="m12 2.5 3 6.1 6.7 1-4.9 4.7 1.2 6.7-6-3.2-6 3.2 1.2-6.7-4.9-4.7 6.7-1 3-6.1Z"></path>',
        'check' => '<path d="m5 12 4 4L19 6"></path>',
        'shield' => '<path d="M12 22s8-4 8-11V5l-8-3-8 3v6c0 7 8 11 8 11Z"></path><path d="m9 12 2 2 4-5"></path>',
        'wallet' => '<path d="M3 6h16a2 2 0 0 1 2 2v11H5a2 2 0 0 1-2-2V6Z"></path><path d="M3 6a3 3 0 0 1 3-3h12v3M16 11h5v4h-5a2 2 0 0 1 0-4Z"></path>',
        'download' => '<path d="M12 3v12M7 10l5 5 5-5M4 21h16"></path>',
        'package' => '<path d="m12 3 9 5-9 5-9-5 9-5Z"></path><path d="m3 8 9 5 9-5M3 8v9l9 5 9-5V8M12 13v9"></path>',
        'trend' => '<path d="m3 17 6-6 4 4 8-9"></path><path d="M15 6h6v6"></path>',
        'verified' => '<path d="m12 2 2.2 2.2 3.1-.4.9 3 2.8 1.5-1.4 2.8 1.4 2.8-2.8 1.5-.9 3-3.1-.4L12 22l-2.2-2.2-3.1.4-.9-3L3 15.7l1.4-2.8L3 10.1l2.8-1.5.9-3 3.1.4L12 2Z"></path><path d="m8.5 12 2.2 2.2 4.8-5"></path>',
        'more' => '<circle cx="5" cy="12" r="1"></circle><circle cx="12" cy="12" r="1"></circle><circle cx="19" cy="12" r="1"></circle>',
        'reply' => '<path d="m9 17-5-5 5-5"></path><path d="M4 12h9a7 7 0 0 1 7 7"></path>',
        'external' => '<path d="M14 3h7v7M10 14 21 3"></path><path d="M21 14v6a1 1 0 0 1-1 1H4a1 1 0 0 1-1-1V4a1 1 0 0 1 1-1h6"></path>',
    ];
    $path = $paths[$name] ?? $paths['more'];
    return sprintf(
        '<svg class="jl-i %s" width="%d" height="%d" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">%s</svg>',
        esc_attr($class),
        max(12, $size),
        max(12, $size),
        $path
    );
}

function jl_ui_count(int $value): string
{
    if ($value >= 10000) {
        return rtrim(rtrim(number_format($value / 10000, 1), '0'), '.') . '万';
    }
    if ($value >= 1000) {
        return rtrim(rtrim(number_format($value / 1000, 1), '0'), '.') . 'k';
    }
    return (string) $value;
}

function jl_ui_post_views(int $post_id = 0): int
{
    $post_id = $post_id ?: (int) get_the_ID();
    foreach (['_jl_views', 'views', 'post_views_count'] as $key) {
        $value = get_post_meta($post_id, $key, true);
        if ($value !== '') {
            return max(0, (int) $value);
        }
    }
    return 0;
}

function jl_ui_primary_category(int $post_id = 0): ?WP_Term
{
    $terms = get_the_category($post_id ?: false);
    return $terms ? $terms[0] : null;
}

function jl_ui_post_badges(int $post_id = 0): string
{
    $post_id = $post_id ?: (int) get_the_ID();
    $badges = [];
    if (is_sticky($post_id) || get_post_meta($post_id, '_jl_sticky', true)) {
        $badges[] = '<span class="jl-badge jl-badge--danger">' . jl_ui_icon('fire', 13) . '置顶</span>';
    }
    if (get_post_meta($post_id, '_jl_featured', true)) {
        $badges[] = '<span class="jl-badge jl-badge--warning">' . jl_ui_icon('star', 13) . '精选</span>';
    }
    $access = (string) get_post_meta($post_id, '_jl_access_mode', true);
    if ($access !== '' && $access !== 'public') {
        $badges[] = '<span class="jl-badge jl-badge--violet">' . jl_ui_icon('shield', 13) . '专享</span>';
    }
    return implode('', $badges);
}

function jl_ui_author_chip(int $user_id = 0, int $avatar_size = 28): string
{
    $user_id = $user_id ?: (int) get_the_author_meta('ID');
    $user = get_userdata($user_id);
    if (!$user) {
        return '';
    }
    $url = get_author_posts_url($user_id);
    return '<a class="jl-author-chip" href="' . esc_url($url) . '">' . get_avatar($user_id, $avatar_size) . '<span>' . esc_html($user->display_name) . '</span></a>';
}

function jl_ui_status_label(string $status): string
{
    $map = [
        'pending' => ['待处理', 'warning'], 'paid' => ['已支付', 'success'], 'completed' => ['已完成', 'success'],
        'closed' => ['已关闭', 'muted'], 'refunding' => ['退款中', 'info'], 'refunded' => ['已退款', 'muted'],
        'publish' => ['已发布', 'success'], 'draft' => ['草稿', 'muted'], 'approved' => ['已通过', 'success'],
        'rejected' => ['已驳回', 'danger'], 'processing' => ['处理中', 'info'], 'shipped' => ['已发货', 'info'],
    ];
    [$label, $tone] = $map[$status] ?? [$status ?: '未知', 'muted'];
    return '<span class="jl-status jl-status--' . esc_attr($tone) . '"><i></i>' . esc_html($label) . '</span>';
}

function jl_ui_empty(string $title, string $description = '', string $icon = 'package'): string
{
    return '<div class="jl-empty-state"><span class="jl-empty-state__icon">' . jl_ui_icon($icon, 34) . '</span><strong>' . esc_html($title) . '</strong>' . ($description !== '' ? '<p>' . esc_html($description) . '</p>' : '') . '</div>';
}
