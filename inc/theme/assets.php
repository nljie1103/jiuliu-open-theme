<?php

defined('ABSPATH') || exit;

add_action('wp_enqueue_scripts', static function (): void {
    wp_enqueue_style('jiuliu-open', JL_THEME_URL . '/assets/css/main.css', [], JL_THEME_VERSION);
    wp_enqueue_style('jiuliu-ui2', JL_THEME_URL . '/assets/css/ui2.css', ['jiuliu-open'], JL_THEME_VERSION);
    wp_add_inline_style('jiuliu-ui2', jl_theme_css_variables());
    wp_enqueue_script('jiuliu-qrcode', JL_THEME_URL . '/assets/js/vendor/qrcode.min.js', [], '1.0.0', true);
    wp_enqueue_script('jiuliu-open', JL_THEME_URL . '/assets/js/main.js', ['jiuliu-qrcode'], JL_THEME_VERSION, true);
    wp_enqueue_script('jiuliu-ui2', JL_THEME_URL . '/assets/js/ui2.js', ['jiuliu-open'], JL_THEME_VERSION, true);
    wp_localize_script('jiuliu-open', 'JLTheme', [
        'sliderInterval' => jl_get_slider_interval(), 'darkStorageKey' => 'jl-theme-dark',
        'darkDefault' => jl_value_enabled(jl_get_theme_value('dark_default', false)),
        'ajaxUrl' => admin_url('admin-ajax.php'), 'nonce' => wp_create_nonce('jl_frontend'),
        'loginUrl' => wp_login_url(jl_current_url()), 'cartUrl' => home_url('/cart/'),
        'messages' => ['working'=>'正在处理…','networkError'=>'网络请求失败，请稍后重试。','confirmRefund'=>'确认提交退款申请吗？'],
    ]);
});

add_action('wp_head', static function(): void {
    $code=(string)jl_get_theme_value('header_code',''); if($code!=='') echo "\n<!-- Jiuliu header code -->\n".$code."\n";
}, 99);
add_action('wp_footer', static function(): void {
    $code=(string)jl_get_theme_value('footer_code',''); if($code!=='') echo "\n<!-- Jiuliu footer code -->\n".$code."\n";
}, 99);
