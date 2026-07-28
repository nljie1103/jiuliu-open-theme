<?php

defined('ABSPATH') || exit;

add_action('admin_notices', static function (): void {
    if (!current_user_can('manage_options')) {
        return;
    }
    echo '<div class="notice notice-warning"><p><strong>九流开放主题 0.1.0：</strong>这是兼容工程骨架，不应直接替换生产主题。商城、论坛、会员、订单和支付模块尚未实现。</p></div>';
});
