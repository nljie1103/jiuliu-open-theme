<?php
/**
 * Minimal independent settings and compatibility diagnostics.
 */

defined('ABSPATH') || exit;

add_action('admin_menu', static function (): void {
    add_theme_page(
        '九流主题设置',
        '九流主题设置',
        'manage_options',
        'jiuliu-theme-settings',
        'jl_render_theme_settings_page'
    );
});

add_action('admin_post_jl_theme_save', static function (): void {
    if (!current_user_can('manage_options')) {
        wp_die('没有权限。');
    }
    check_admin_referer('jl_theme_save');

    $map = [
        'nav_fixed'       => 'checkbox',
        'header_slider_s' => 'checkbox',
        'footer_text'     => 'textarea',
    ];

    foreach ($map as $key => $type) {
        $raw = $_POST[$key] ?? null;
        if ($type === 'checkbox') {
            jl_update_legacy_option($key, $raw ? '1' : '');
        } else {
            jl_update_legacy_option($key, wp_kses_post((string) $raw));
        }
    }

    wp_safe_redirect(add_query_arg(['page' => 'jiuliu-theme-settings', 'updated' => '1'], admin_url('themes.php')));
    exit;
});

function jl_render_theme_settings_page(): void
{
    if (!current_user_can('manage_options')) {
        return;
    }

    $options = jl_get_legacy_options();
    $tables  = [
        'zibpay_order'   => jl_table_exists('zibpay_order'),
        'zibpay_payment' => jl_table_exists('zibpay_payment'),
        'zib_message'    => jl_table_exists('zib_message'),
    ];
    ?>
    <div class="wrap">
        <h1>九流开放主题 0.2.0</h1>
        <?php if (!empty($_GET['updated'])) : ?><div class="notice notice-success"><p>设置已保存。</p></div><?php endif; ?>
        <p><strong>状态：</strong>可运行预览版。已兼容首页幻灯片、文章、基础论坛/商城数据和旧设置读取；交易、会员、付费权限及完整主题设置仍未完成。</p>

        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
            <input type="hidden" name="action" value="jl_theme_save">
            <?php wp_nonce_field('jl_theme_save'); ?>
            <table class="form-table" role="presentation">
                <tr><th scope="row">固定导航</th><td><label><input type="checkbox" name="nav_fixed" value="1" <?php checked(jl_option_enabled('nav_fixed')); ?>> 开启</label></td></tr>
                <tr><th scope="row">首页幻灯片</th><td><label><input type="checkbox" name="header_slider_s" value="1" <?php checked(!empty(jl_get_legacy_slides())); ?>> 使用旧站 header_slider 数据</label></td></tr>
                <tr><th scope="row">底部文字</th><td><textarea name="footer_text" rows="4" class="large-text"><?php echo esc_textarea((string) jl_get_option('footer_text', '')); ?></textarea></td></tr>
            </table>
            <?php submit_button('保存'); ?>
        </form>

        <hr>
        <h2>兼容性诊断</h2>
        <table class="widefat striped" style="max-width:900px">
            <tbody>
                <tr><td>zibll_options 顶级设置数</td><td><?php echo esc_html((string) count($options)); ?></td></tr>
                <tr><td>可读取幻灯片</td><td><?php echo esc_html((string) count(jl_get_legacy_slides())); ?></td></tr>
                <?php foreach ($tables as $table => $exists) : ?>
                    <tr><td><?php echo esc_html($table); ?></td><td><?php echo $exists ? '已找到' : '未找到'; ?></td></tr>
                <?php endforeach; ?>
                <tr><td>论坛版块</td><td><?php echo esc_html((string) wp_count_posts('plate')->publish); ?></td></tr>
                <tr><td>论坛帖子</td><td><?php echo esc_html((string) wp_count_posts('forum_post')->publish); ?></td></tr>
                <tr><td>商城商品</td><td><?php echo esc_html((string) wp_count_posts('shop_product')->publish); ?></td></tr>
            </tbody>
        </table>
    </div>
    <?php
}
