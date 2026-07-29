<?php
/**
 * Typed theme settings schema and rendering helpers.
 *
 * The schema is intentionally independent. Legacy zibll_options values are
 * read as fallbacks where the public setting meaning is known.
 */

defined('ABSPATH') || exit;

function jl_settings_schema(): array
{
    $schema = [
        'general' => [
            'title' => '全局',
            'fields' => [
                'site_layout' => ['label'=>'网站布局','type'=>'select','default'=>'wide','options'=>['wide'=>'通栏','boxed'=>'盒状']],
                'max_width' => ['label'=>'内容最大宽度','type'=>'number','default'=>1180,'min'=>900,'max'=>1800,'step'=>10,'unit'=>'px'],
                'accent_color' => ['label'=>'主题色','type'=>'color','default'=>'#2563eb','preview'=>true],
                'accent_color_2' => ['label'=>'辅助主题色','type'=>'color','default'=>'#7c3aed','preview'=>true],
                'body_bg' => ['label'=>'浅色背景','type'=>'color','default'=>'#f5f7fb','preview'=>true],
                'card_bg' => ['label'=>'浅色卡片','type'=>'color','default'=>'#ffffff','preview'=>true],
                'text_color' => ['label'=>'浅色文字','type'=>'color','default'=>'#18202b','preview'=>true],
                'border_color' => ['label'=>'浅色边框','type'=>'color','default'=>'#e5e7eb','preview'=>true],
                'card_radius' => ['label'=>'卡片圆角','type'=>'number','default'=>18,'min'=>0,'max'=>48,'step'=>1,'unit'=>'px','preview'=>true],
                'base_font_size' => ['label'=>'基础字号','type'=>'number','default'=>16,'min'=>13,'max'=>22,'step'=>1,'unit'=>'px','preview'=>true],
                'dark_default' => ['label'=>'默认深色模式','type'=>'checkbox','default'=>false],
                'dark_toggle' => ['label'=>'显示深色切换按钮','type'=>'checkbox','default'=>true],
                'back_to_top' => ['label'=>'显示返回顶部','type'=>'checkbox','default'=>true],
            ],
        ],
        'header' => [
            'title' => '页眉与导航',
            'fields' => [
                'header_layout' => ['label'=>'页眉布局','type'=>'select','default'=>'classic','options'=>['classic'=>'Logo 左 / 菜单中 / 用户右','centered'=>'Logo 居中','compact'=>'紧凑']],
                'nav_fixed' => ['label'=>'固定导航','type'=>'checkbox','default'=>true,'legacy'=>'nav_fixed'],
                'header_height' => ['label'=>'页眉高度','type'=>'number','default'=>70,'min'=>52,'max'=>120,'unit'=>'px','preview'=>true],
                'logo_width' => ['label'=>'Logo 最大宽度','type'=>'number','default'=>190,'min'=>80,'max'=>420,'unit'=>'px','preview'=>true],
                'header_search' => ['label'=>'显示搜索按钮','type'=>'checkbox','default'=>true],
                'header_cart' => ['label'=>'显示购物车','type'=>'checkbox','default'=>true],
                'header_messages' => ['label'=>'显示消息入口','type'=>'checkbox','default'=>true],
                'header_user' => ['label'=>'显示用户入口','type'=>'checkbox','default'=>true],
                'mobile_bottom_nav' => ['label'=>'手机底部导航','type'=>'checkbox','default'=>true],
            ],
        ],
        'content' => [
            'title' => '内容与卡片',
            'fields' => [
                'archive_layout' => ['label'=>'归档布局','type'=>'select','default'=>'grid','options'=>['grid'=>'网格','list'=>'列表','compact'=>'紧凑列表','minimal'=>'极简']],
                'archive_columns' => ['label'=>'桌面端列数','type'=>'select','default'=>'2','options'=>['1'=>'1 列','2'=>'2 列','3'=>'3 列','4'=>'4 列'],'depends'=>['archive_layout'=>'grid']],
                'tablet_columns' => ['label'=>'平板端列数','type'=>'select','default'=>'2','options'=>['1'=>'1 列','2'=>'2 列','3'=>'3 列'],'depends'=>['archive_layout'=>'grid']],
                'card_show_excerpt' => ['label'=>'显示摘要','type'=>'checkbox','default'=>true],
                'card_excerpt_length' => ['label'=>'摘要长度','type'=>'number','default'=>90,'min'=>20,'max'=>300,'depends'=>['card_show_excerpt'=>true]],
                'card_show_author' => ['label'=>'显示作者','type'=>'checkbox','default'=>true],
                'card_show_date' => ['label'=>'显示日期','type'=>'checkbox','default'=>true],
                'card_show_category' => ['label'=>'显示分类','type'=>'checkbox','default'=>true],
                'card_show_reading_time' => ['label'=>'显示阅读时长','type'=>'checkbox','default'=>true],
                'thumbnail_ratio' => ['label'=>'缩略图比例','type'=>'select','default'=>'16/10','options'=>['16/9'=>'16:9','16/10'=>'16:10','4/3'=>'4:3','1/1'=>'1:1'],'preview'=>true],
                'single_sidebar' => ['label'=>'文章页侧边栏','type'=>'checkbox','default'=>true],
                'single_show_author_box' => ['label'=>'文章底部作者卡片','type'=>'checkbox','default'=>true],
                'single_related_posts' => ['label'=>'相关文章数量','type'=>'number','default'=>6,'min'=>0,'max'=>18],
            ],
        ],
        'sidebar' => [
            'title' => '侧边栏',
            'fields' => [
                'sidebar_enabled' => ['label'=>'启用侧边栏','type'=>'checkbox','default'=>true],
                'sidebar_position' => ['label'=>'侧边栏位置','type'=>'select','default'=>'right','options'=>['right'=>'右侧','left'=>'左侧'],'depends'=>['sidebar_enabled'=>true]],
                'sidebar_width' => ['label'=>'侧边栏宽度','type'=>'number','default'=>320,'min'=>240,'max'=>480,'unit'=>'px','depends'=>['sidebar_enabled'=>true],'preview'=>true],
                'sidebar_home' => ['label'=>'首页显示','type'=>'checkbox','default'=>true,'depends'=>['sidebar_enabled'=>true]],
                'sidebar_archive' => ['label'=>'归档显示','type'=>'checkbox','default'=>true,'depends'=>['sidebar_enabled'=>true]],
                'sidebar_search' => ['label'=>'搜索页显示','type'=>'checkbox','default'=>true,'depends'=>['sidebar_enabled'=>true]],
                'sidebar_sticky' => ['label'=>'侧边栏吸顶','type'=>'checkbox','default'=>true,'depends'=>['sidebar_enabled'=>true]],
            ],
        ],
        'footer' => [
            'title' => '页脚',
            'fields' => [
                'footer_layout' => ['label'=>'页脚布局','type'=>'select','default'=>'columns','options'=>['columns'=>'多栏','centered'=>'居中','minimal'=>'极简']],
                'footer_text' => ['label'=>'页脚说明','type'=>'textarea','default'=>'','legacy'=>'footer_text'],
                'footer_copyright' => ['label'=>'版权文字','type'=>'text','default'=>''],
                'footer_icp' => ['label'=>'备案号','type'=>'text','default'=>''],
                'footer_icp_url' => ['label'=>'备案链接','type'=>'url','default'=>'https://beian.miit.gov.cn/','depends'=>['footer_icp'=>'*']],
            ],
        ],
        'user' => [
            'title' => '用户与会员',
            'fields' => [
                'annual_membership_price' => ['label'=>'年费会员价格','type'=>'number','default'=>99,'min'=>0,'max'=>999999,'step'=>0.01,'unit'=>'元'],
                'permanent_membership_price' => ['label'=>'永久会员价格','type'=>'number','default'=>299,'min'=>0,'max'=>999999,'step'=>0.01,'unit'=>'元'],
                'signin_points' => ['label'=>'签到积分','type'=>'number','default'=>10,'min'=>0,'max'=>100000],
                'signin_experience' => ['label'=>'签到经验','type'=>'number','default'=>5,'min'=>0,'max'=>100000],
                'profile_cover' => ['label'=>'个人主页封面','type'=>'checkbox','default'=>true],
                'private_messages' => ['label'=>'启用私信','type'=>'checkbox','default'=>true],
                'social_follow' => ['label'=>'启用关注关系','type'=>'checkbox','default'=>true],
            ],
        ],
        'forum' => [
            'title' => '论坛',
            'fields' => [
                'forum_enabled' => ['label'=>'启用论坛','type'=>'checkbox','default'=>true],
                'forum_require_moderation' => ['label'=>'普通用户发帖先审核','type'=>'checkbox','default'=>true,'depends'=>['forum_enabled'=>true]],
                'forum_allow_poll' => ['label'=>'允许投票','type'=>'checkbox','default'=>true,'depends'=>['forum_enabled'=>true]],
                'forum_allow_bounty' => ['label'=>'允许悬赏','type'=>'checkbox','default'=>true,'depends'=>['forum_enabled'=>true]],
                'forum_allow_paid' => ['label'=>'允许付费帖子','type'=>'checkbox','default'=>true,'depends'=>['forum_enabled'=>true]],
                'forum_moderator_apply' => ['label'=>'允许申请版主','type'=>'checkbox','default'=>true,'depends'=>['forum_enabled'=>true]],
            ],
        ],
        'shop' => [
            'title' => '商城',
            'fields' => [
                'shop_enabled' => ['label'=>'启用商城','type'=>'checkbox','default'=>true],
                'shop_coupons' => ['label'=>'启用优惠券','type'=>'checkbox','default'=>true,'depends'=>['shop_enabled'=>true]],
                'shop_shipping' => ['label'=>'启用物流','type'=>'checkbox','default'=>true,'depends'=>['shop_enabled'=>true]],
                'shop_after_sale' => ['label'=>'启用售后','type'=>'checkbox','default'=>true,'depends'=>['shop_enabled'=>true]],
                'refund_window_days' => ['label'=>'退款申请期限','type'=>'number','default'=>7,'min'=>0,'max'=>365,'unit'=>'天','depends'=>['shop_after_sale'=>true]],
                'order_expiry_minutes' => ['label'=>'待支付有效期','type'=>'number','default'=>30,'min'=>5,'max'=>1440,'unit'=>'分钟'],
            ],
        ],
        'payment' => [
            'title' => '支付与下载',
            'fields' => [
                'pay_balance' => ['label'=>'余额支付','type'=>'checkbox','default'=>true],
                'pay_points' => ['label'=>'积分支付','type'=>'checkbox','default'=>true],
                'pay_alipay' => ['label'=>'支付宝官方','type'=>'checkbox','default'=>false],
                'pay_wechat' => ['label'=>'微信支付官方','type'=>'checkbox','default'=>false],
                'pay_paypal' => ['label'=>'PayPal','type'=>'checkbox','default'=>false],
                'custom_gateway_secret' => ['label'=>'自建网关 HMAC 密钥','type'=>'password','default'=>''],
                'download_token_ttl' => ['label'=>'下载令牌有效期','type'=>'number','default'=>600,'min'=>60,'max'=>3600,'unit'=>'秒'],
                'download_limit_5min' => ['label'=>'5 分钟下载上限','type'=>'number','default'=>10,'min'=>1,'max'=>100,'unit'=>'次'],
            ],
        ],
        'advanced' => [
            'title' => '高级',
            'fields' => [
                'custom_css' => ['label'=>'自定义 CSS','type'=>'code','default'=>''],
                'header_code' => ['label'=>'页头代码','type'=>'code','default'=>''],
                'footer_code' => ['label'=>'页脚代码','type'=>'code','default'=>''],
                'debug_contracts' => ['label'=>'记录兼容接口调用','type'=>'checkbox','default'=>false],
            ],
        ],
    ];
    return apply_filters('jl_theme_settings_schema', $schema);
}

function jl_settings_defaults(): array
{
    $defaults = [];
    foreach (jl_settings_schema() as $section) {
        foreach (($section['fields'] ?? []) as $key => $field) {
            $defaults[$key] = $field['default'] ?? '';
        }
    }
    return $defaults;
}

function jl_get_theme_value(string $key, mixed $default = null): mixed
{
    $settings = jl_get_settings();
    if (array_key_exists($key, $settings)) {
        return $settings[$key];
    }
    foreach (jl_settings_schema() as $section) {
        if (!isset($section['fields'][$key])) continue;
        $field = $section['fields'][$key];
        if (!empty($field['legacy'])) {
            $legacy = jl_get_option((string) $field['legacy'], null);
            if ($legacy !== null && $legacy !== '') return $field['type'] === 'checkbox' ? jl_value_enabled($legacy) : $legacy;
        }
        return $default ?? ($field['default'] ?? null);
    }
    return $default;
}

function jl_value_enabled(mixed $value): bool
{
    return in_array($value, [true, 1, '1', 'true', 'on', 'yes', 'enabled'], true);
}

function jl_sanitize_setting_value(array $field, mixed $value): mixed
{
    $type = (string) ($field['type'] ?? 'text');
    if ($type === 'checkbox') return jl_value_enabled($value);
    if ($type === 'number') {
        $number = is_numeric($value) ? (float) $value : (float) ($field['default'] ?? 0);
        $number = max((float) ($field['min'] ?? -PHP_FLOAT_MAX), min((float) ($field['max'] ?? PHP_FLOAT_MAX), $number));
        return ((float) ($field['step'] ?? 1) < 1) ? round($number, 2) : (int) round($number);
    }
    if ($type === 'color') {
        $color = sanitize_hex_color((string) $value);
        return $color ?: (string) ($field['default'] ?? '#000000');
    }
    if ($type === 'select') {
        $value = sanitize_key((string) $value);
        return array_key_exists($value, (array) ($field['options'] ?? [])) ? $value : (string) ($field['default'] ?? '');
    }
    if ($type === 'url') return esc_url_raw((string) $value);
    if ($type === 'textarea') return wp_kses_post((string) $value);
    if ($type === 'secret_textarea') return trim((string) $value);
    if ($type === 'code') return current_user_can('unfiltered_html') ? (string) $value : wp_kses_post((string) $value);
    if ($type === 'password') return trim((string) $value);
    return sanitize_text_field((string) $value);
}

function jl_sanitize_theme_settings(array $input): array
{
    $clean = [];
    $existing = jl_get_settings();
    foreach (jl_settings_schema() as $section) {
        foreach (($section['fields'] ?? []) as $key => $field) {
            $type = (string) ($field['type'] ?? 'text');
            if (in_array($type, ['password', 'secret_textarea'], true)) {
                $submitted = trim((string) ($input[$key] ?? ''));
                $clean[$key] = $submitted === '' ? (string) ($existing[$key] ?? '') : jl_sanitize_setting_value($field, $submitted);
                continue;
            }
            $value = $type === 'checkbox' ? !empty($input[$key]) : ($input[$key] ?? ($field['default'] ?? ''));
            $clean[$key] = jl_sanitize_setting_value($field, $value);
        }
    }
    return apply_filters('jl_sanitized_theme_settings', $clean, $input);
}

function jl_redact_secret_settings(array $settings): array
{
    foreach (jl_settings_schema() as $section) {
        foreach (($section['fields'] ?? []) as $key => $field) {
            if (in_array((string) ($field['type'] ?? ''), ['password', 'secret_textarea'], true)) {
                unset($settings[$key]);
            }
        }
    }
    return $settings;
}

function jl_update_theme_settings(array $input): bool
{
    if (!current_user_can('manage_options')) return false;
    $old = jl_get_settings();
    update_option('jl_theme_settings_backup', ['time'=>time(), 'settings'=>$old], false);
    $clean = jl_sanitize_theme_settings($input);
    $updated = update_option('jl_theme_settings', $clean, false);
    jl_get_settings(true);
    foreach (jl_settings_schema() as $section) {
        foreach (($section['fields'] ?? []) as $key => $field) {
            if (!empty($field['legacy']) && array_key_exists($key, $clean)) jl_update_legacy_option((string) $field['legacy'], $clean[$key]);
        }
    }
    do_action('jl_theme_settings_saved', $clean, $old);
    return $updated;
}

function jl_setting_dependencies_json(array $field): string
{
    return !empty($field['depends']) ? wp_json_encode($field['depends'], JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES) : '';
}

function jl_theme_css_variables(): string
{
    $vars = [
        '--jl-bg' => jl_get_theme_value('body_bg', '#f5f7fb'),
        '--jl-card' => jl_get_theme_value('card_bg', '#ffffff'),
        '--jl-text' => jl_get_theme_value('text_color', '#18202b'),
        '--jl-line' => jl_get_theme_value('border_color', '#e5e7eb'),
        '--jl-accent' => jl_get_theme_value('accent_color', '#2563eb'),
        '--jl-accent-2' => jl_get_theme_value('accent_color_2', '#7c3aed'),
        '--jl-radius' => (int) jl_get_theme_value('card_radius', 18) . 'px',
        '--jl-max-width' => (int) jl_get_theme_value('max_width', 1180) . 'px',
        '--jl-sidebar-width' => (int) jl_get_theme_value('sidebar_width', 320) . 'px',
        '--jl-header-height' => (int) jl_get_theme_value('header_height', 70) . 'px',
        '--jl-logo-width' => (int) jl_get_theme_value('logo_width', 190) . 'px',
        '--jl-thumb-ratio' => str_replace('/', ' / ', (string) jl_get_theme_value('thumbnail_ratio', '16/10')),
    ];
    $css = ':root{';
    foreach ($vars as $key=>$value) $css .= $key . ':' . preg_replace('/[{};]/', '', (string) $value) . ';';
    $css .= 'font-size:' . (int) jl_get_theme_value('base_font_size', 16) . 'px;}';
    $custom = (string) jl_get_theme_value('custom_css', '');
    return $css . "\n" . $custom;
}

add_filter('body_class', static function(array $classes): array {
    $classes[] = 'jl-site-' . sanitize_html_class((string) jl_get_theme_value('site_layout','wide'));
    $classes[] = 'jl-header-' . sanitize_html_class((string) jl_get_theme_value('header_layout','classic'));
    $classes[] = 'jl-sidebar-' . sanitize_html_class((string) jl_get_theme_value('sidebar_position','right'));
    if (jl_value_enabled(jl_get_theme_value('dark_default', false))) $classes[] = 'jl-dark-default';
    return $classes;
});

add_filter('excerpt_length', static fn(): int => (int) jl_get_theme_value('card_excerpt_length', 90), 1000);
